/* Frog Pond. Blender meshes are in Z-up metres. One projection drives both
 * the camera and the positions of the accessible HTML answer buttons. */
const {sin, cos, PI, min, max, abs} = Math;
const clamp = v => min(1, max(0, v));
const ease = v => (v = clamp(v), v * v * (3 - 2 * v));
const pitch = .65, depth = .76, k = .062, horizon = .852, stride = 6.1;

const vertex = String.raw`
attribute vec3 position, normal, paint;
uniform mat4 model;
uniform vec3 view;
uniform float light;
varying vec3 color;
void main() {
    vec3 p = (model * vec4(position / 8192., 1.)).xyz;
    float d = p.y * .76 - p.z * .65;
    float w = 1. + d * .062;
    gl_Position = vec4(p.x * view.x, (p.y * .65 + p.z * .76) * .2 - .704 * w,
                       d * .068, w);
    mat3 basis = mat3(model);
    vec3 n = normalize(basis * (normal / vec3(dot(basis[0], basis[0]),
                    dot(basis[1], basis[1]), dot(basis[2], basis[2]))));
    vec3 sun = normalize(vec3(-.54, -.4, .86));
    float lambert = dot(n,sun);
    float facing = max(0.,dot(n,vec3(0.,-.76,.65)));
    float spec = pow(max(0.,dot(n,normalize(sun + vec3(0.,-.76,.65)))), 24.);
    float rim = pow(1. - min(1.,facing), 3.);
    vec3 tint = mix(vec3(.49,.62,.77),vec3(1.12,1.065,1.0),smoothstep(-.68,.94,lambert));
    color = paint * tint * light + vec3(.11,.1,.08)*spec
          + rim * max(0.,.28+n.z) * vec3(.25,.24,.11);
    color = mix(color,vec3(.65,.92,.86),smoothstep(9.,43.,d)*.85);
}`;
const fragment = `
precision mediump float;
varying vec3 color;
uniform float alpha;
void main() { gl_FragColor = vec4(color, alpha); }`;

// The water, moving caustics, bank shadows and spreading wavelets share one pass.
const water = `
precision highp float;
uniform vec3 view;
uniform vec4 stream;
uniform vec4 waves[4];
uniform vec4 splash;
float hash(vec2 p) {
    vec3 r=fract(p.xyx * vec3(.1031,.11369,.13787));
    r+=dot(r,r.yzx+19.19);
    return fract((r.x+r.y)*r.z);
}
float noise(vec2 p) {
    vec2 i=floor(p), f=fract(p);
    f=f*f*(3.-2.*f);
    return mix(mix(hash(i),hash(i+vec2(1,0)),f.x),
               mix(hash(i+vec2(0,1)),hash(i+vec2(1,1)),f.x),f.y);
}
void main() {
    float t=stream.x;
    vec2 screen=gl_FragCoord.xy/view.yz;
    float y=(screen.y-.148)*10.;
    y=y/(.65-.04712*y);
    float x=(screen.x-.5)*2./view.x*(1.+y*.04712);
    vec2 p=vec2(x+stream.z,y+stream.y);
    float ripple=noise(p*vec2(1.2,3.8)+vec2(.24*t,.3*sin(t*.37+p.x)));
    float light=noise(p*.45+vec2(0,t*.09)+ripple*.24);
    vec3 col=mix(vec3(.024,.54,.68),vec3(.23,.86,.82),clamp(.41+light*.58-.045*y,0.,1.));
    col += (ripple-.45)*.047 + light*.042;
    float edge=abs(x)/stream.w - ripple*.08 - light*.09;
    col=mix(col,vec3(.025,.41,.46),smoothstep(.64,1.06,edge)*.76);
    col=mix(col,vec3(.45,.92,.86),smoothstep(5.,19.,y)*.76);
    col+=smoothstep(.8,1.,ripple)*smoothstep(.53,.8,light)*.29;
    vec2 cell=p*vec2(.63,1.5);
    float seed=hash(floor(cell));
    vec2 f=abs(fract(cell)-.5);
    float sparkle=(1.-smoothstep(.15,.56,sqrt(f.x)+sqrt(f.y)));
    col+=sparkle*pow(max(0.,sin(2.*t+seed*143.)),6.)*.92;
    for(int i=0;i<4;i++) {
        vec2 q=(vec2(x,y)-waves[i].xy)/waves[i].zw;
        float r=length(q);
        float a=fract(t*.52+float(i)*.29);
        col*=1.-.29*(1.-smoothstep(.71,1.17,length(q-vec2(.09,.07))));
        float ring=abs(r-1.02-.24*a-.014*ripple);
        col+=vec3(.38,.33,.19)*(1.-smoothstep(.004,.021,ring))*(1.-a);
        col+=.17*(1.-smoothstep(.005,.018,abs(r-1.022)))*smoothstep(-.3,.6,q.y);
    }
    float radius=length(vec2(x,y)-splash.xy);
    col+=.64*(1.-smoothstep(.01,.06,abs(radius-splash.z)))*splash.w;
    gl_FragColor=vec4(col,1.);
}`;

function program(gl, vs, fs) {
    const id = gl.createProgram();
    for (const [type, source] of [[gl.VERTEX_SHADER, vs], [gl.FRAGMENT_SHADER, fs]]) {
        const shader = gl.createShader(type);
        gl.shaderSource(shader, source);
        gl.compileShader(shader);
        if (!gl.getShaderParameter(shader, gl.COMPILE_STATUS)) throw Error(gl.getShaderInfoLog(shader));
        gl.attachShader(id, shader);
        gl.deleteShader(shader);
    }
    ['position', 'normal', 'paint'].forEach((name, i) => gl.bindAttribLocation(id, i, name));
    gl.linkProgram(id);
    if (!gl.getProgramParameter(id, gl.LINK_STATUS)) throw Error(gl.getProgramInfoLog(id));
    const uniforms = {id};
    for (const key of ['model','view','light','alpha','stream','waves','splash']) {
        uniforms[key] = gl.getUniformLocation(id, key);
    }
    return uniforms;
}

// Column-major transforms. Rotate around X to pitch the head or open a knee,
// then around Z to face the destination. Parent motion carries the toes and eyes.
function pose(x, y, z, sx=1, sy=sx, sz=sx, yaw=0, tilt=0, parent) {
    const c = cos(yaw), s = sin(yaw), a = cos(tilt), b = sin(tilt);
    const m = [sx*c,sx*s,0,0, -sy*s*a,sy*c*a,sy*b,0, sz*s*b,-sz*c*b,sz*a,0, x,y,z,1];
    if (parent) {
        for (let j=0; j<16; j+=4) {
            const [u,v,w] = [m[j], m[j+1], m[j+2]];
            for (let i=0; i<3; ++i) {
                m[j+i] = parent[i]*u + parent[4+i]*v + parent[8+i]*w + (j === 12 ? parent[12+i] : 0);
            }
        }
    }
    return m;
}

function frog(draw, root, time, flight, crouch, cheer) {
    const blink = max(.038, 1 - 1.22 * max(0, 1-abs((time+1.7)%3.68-1.84)*9));
    const breath = sin(3.08*time);
    const body = pose(0,0,0,1+.07*crouch,1,1-.18*crouch+.045*flight,0,0,root);
    const head = pose(0,-.07,1.15+.019*breath,1,1,1,.046*sin(1.66*time),-.46+.03*breath-.24*cheer,body);
    draw('body',body);
    draw('face',head);
    for (const s of [-1,1]) {
        draw('eye'+s,pose(.525*s,-.318,.439,1,1,blink,0,0,head));
        const knee = pose(.52*s,.02+.27*flight,.394,.99,1+.52*flight,1,-s*.12*flight,-.26*flight,body);
        draw('thigh'+s,knee);
        const dy = .95*flight-.13, dz = .29+.33*flight;
        draw('shin'+s,pose(.72*s,-.025+.625*flight,.248-.165*flight,1,1,Math.hypot(dy,dz),0,Math.atan2(dy,dz),body));
        draw('foot'+s,pose(.72*s,-.09+1.1*flight,.103-.33*flight,1,1,1,
            s*2.58*flight,-.6*flight,body));
        const arm = pose(.412*s,-.47,.655,1,1,1,s*(.24*flight+.8*cheer),-1.15*flight-2.48*cheer,body);
        draw('arm'+s,arm);
        draw('hand'+s,pose(0,-.13,-.545,1,1,1,0,.53*flight,arm));
    }
}

// Deterministic scenery keeps flowers and stones in the same place on resize.
function garden(draw, width, scroll, drift, target, t) {
    const random = n => (sin(n*727.77)*837.033 % 1 + 1) % 1;
    for (const side of [-1,1]) {
        const first = Math.floor((scroll-4)/2.16);
        for (let i=first; i<first+14; i++) {
            const seed = i*14+side*83, a = random(seed), b = random(seed+2);
            const y = i*2.16-scroll;
            const x = side*(width*(1+.014*y) + .78*(a-.42) - .12*max(0,y-9)) -  .12*Math.max(-4,Math.min(4,drift));
            const scale = .85 + .53*b;
            draw('turf',pose(x+side*2.13,y,-.13,2.55,2.08,1.35,a*.24));
            draw('moss',pose(x+side*1.04,y+.3,.29,1.33,1.28,.77+a*.83));
            draw('moss',pose(x+side*2.4,y+1.2,.4,1.91,1.9,1.3+b*1.94),.82);
            draw('rush',pose(x,y+.1,.14,scale,scale,scale,a*4+.031*sin(t+a*6)));
            if (a < .45) draw('cattail',pose(x+side*.41,y,.13,scale,scale,scale,side*.66));
            if (b > .4) draw('stone',pose(x-side*.18,y-.91,.036,.65,.58,.36,a*4));
            if (b < .49) draw('daisy',pose(x+side*.51,y-.64,.45,.38,.38,.38,b*7));
            if (a < .53 && y<target-scroll-2 && (y<2 || y>8.8) && (width>4 || y>8.8)) {
                const lx=x-side*1.36, ly=y+.18*sin(t*.6+a*2);
                draw('pad',pose(lx,ly,.009,.5+b*.38,.56+b*.5,.61,side*2.7),.86);
                if (b>.24) draw('lotus',pose(lx,ly,.054,.62,.62,.62,a*4));
            }
        }
    }
    // The far shore and its finish flag come into view as the camera advances.
    const far = target-scroll < 12 ? target-scroll : 12 + 8*(1-Math.exp((12-target+scroll)/14));
    if (far >= 0) {
        draw('turf',pose(0,far+3,0,12,5.38,1.35));
        draw('flag',pose(1.46+min(3.35,(far-1)*.22),far+.51,.424,1.01,1.01,1.01,0,.018*sin(t*4)));
        for (let i=-7;i<=7;i++) {
            const x=i*1.95;
            draw('moss',pose(x,far+4.15,.4,1.94,1.84,1.6+random(i+4)*2.4));
            draw('moss',pose(x+1,far+2.4,.36,1.52,1.18,.91+random(i+7)));
            const r=random(i+18);
            if (abs(i)>0) draw('rush',pose(x,far+.58+r,.3,.6+r));
            if (abs(i)<6) draw('daisy',pose(x-.4,far+.6+r,.48,.31+.25*r));
            if (abs(i)>=1 && r>.57) draw('lotus',pose(x-.14,far-.25-r,.36,.62));
            if (abs(i)>=1 && r>.21) draw('stone',pose(x-.91,far-2.45+r*.29,.045,.42+r*.34,.6,.26+r*.34));
        }
    }
    if (scroll<5) {
        draw('turf',pose(0,-2.67-scroll,0,9.5,4.15,1.24));
        for (let i=0;i<18;i++) {
            const a=random(i+91), x=(i%2 ? 1:-1)*(1.98+i*.48);
            draw('rush',pose(x,-1.53+a*1.85-scroll,.27,.55+a*.73));
            draw('daisy',pose(x+.28,-1.86+a*1.69-scroll,.4,.34+.32*a));
            if (a>.71) draw('cattail',pose(x-.48,-1.93-scroll,.18,1.25));
        }
    }
}

export function frame(width, height, state, time) {
    const w = 10*width/height, span = min(w*.312,4.05)*(1+stride*depth*k);
    const rx = min(2.12,span*.46), ry = max(1.09,rx*.8);
    const {step, count, lane, jump, shore, miss, wrong} = state;
    const leap = shore ? shore : jump;
    const travel = ease((leap-.17)/.54), pan = ease((leap-.34)/.64);
    const scroll = (step + pan)*stride;
    const t = time;
    const lanes = [-1,0,1].map((i,index) => {
        const x = (i-lane*pan)*span;
        const y = (1-pan)*stride + (i===0 ? -.37 : .04);
        const lift = .045*sin(t*2.1+i*2) - (index===wrong ? .64*sin(PI*miss) : 0);
        // Keep the hit area still while the water bobs beneath it.
        const f = 1/(1+k*y*depth);
        return {x,y,lift,left:.5+x*f/w,top:horizon-y*pitch*.1*f};
    });
    return {w, span, rx, ry, lanes, travel, pan, scroll, leap, t, goal:(count+1)*stride};
}

export function createScene(canvas, bytes) {
    const gl = canvas.getContext('webgl', {antialias:true,alpha:false,powerPreference:'low-power'});
    if (!gl) return null;
    const length = new DataView(bytes).getUint32(0,true);
    const [size, parts] = JSON.parse(new TextDecoder().decode(new Uint8Array(bytes,4,length)));
    const solid = program(gl,vertex,fragment);
    const pond = program(gl,'attribute vec3 position; void main(){gl_Position=vec4(position,1.);}',water);
    function buffer(type, data) {
        const id = gl.createBuffer();
        gl.bindBuffer(type,id);
        gl.bufferData(type,data,gl.STATIC_DRAW);
        return id;
    }
    const full = buffer(gl.ARRAY_BUFFER,new Float32Array([-1,-1,0, 3,-1,0, -1,3,0]));
    const geometry = buffer(gl.ARRAY_BUFFER,new Uint8Array(bytes,4+length,size));
    const indices = buffer(gl.ELEMENT_ARRAY_BUFFER,new Uint8Array(bytes,4+length+size));
    gl.enableVertexAttribArray(0);
    gl.blendFunc(gl.SRC_ALPHA, gl.ONE_MINUS_SRC_ALPHA);
    function draw(name, matrix, light=1, alpha=1) {
        const [offset,count] = parts[name];
        gl.uniformMatrix4fv(solid.model,false,matrix);
        gl.uniform1f(solid.light,light);
        gl.uniform1f(solid.alpha,alpha);
        gl.drawElements(gl.TRIANGLES,count,gl.UNSIGNED_SHORT,offset*2);
    }
    function render(layout, state) {
        const {w,span,rx,ry,lanes,travel,pan,scroll,leap,t,goal} = layout;
        const {step,lane,miss,wrong,shore,won,drift,reduced} = state;
        const bank = layout.portrait ? 6.4 : min(8.3,max(3.26,w*.57));
        const width = canvas.width, height = canvas.height;
        const toBank = step>=state.count || won || layout.portrait;
        const flow = (drift+lane*pan)*span;
        const fx = lane*(travel-pan)*span;
        const fy = (travel-pan)*stride;
        const bounce = sin(PI*clamp((leap-.17)/.54));
        const impact = clamp((leap-.71)/.29);
        const wave = miss ? miss : impact;
        const wet = miss ? lanes[wrong] : {x:fx,y:fy};
        const current = {x:-lane*pan*span, y:-pan*stride};
        gl.viewport(0,0,width,height);
        gl.clear(gl.DEPTH_BUFFER_BIT);
        gl.disable(gl.DEPTH_TEST);
        gl.disableVertexAttribArray(1);
        gl.disableVertexAttribArray(2);
        gl.useProgram(pond.id);
        gl.bindBuffer(gl.ARRAY_BUFFER,full);
        gl.vertexAttribPointer(0,3,gl.FLOAT,false,0,0);
        gl.uniform3f(pond.view,2/w,width,height);
        gl.uniform4f(pond.stream,t,scroll,flow,bank);
        const waves = lanes.map(p=>toBank ? [45,0,1,1] : [p.x,p.y,rx,ry]);
        waves.push([step && !won ? current.x : 45, current.y, max(rx,1.62),max(ry,1.41)]);
        gl.uniform4fv(pond.waves,waves.flat());
        gl.uniform4f(pond.splash,wet.x,wet.y,rx*.84+wave*1.82,wave ? 1-wave : 0);
        gl.drawArrays(gl.TRIANGLES,0,3);
        gl.enable(gl.DEPTH_TEST);
        gl.useProgram(solid.id);
        gl.uniform3f(solid.view,2/w,width,height);
        gl.bindBuffer(gl.ARRAY_BUFFER,geometry);
        gl.enableVertexAttribArray(1);
        gl.enableVertexAttribArray(2);
        gl.vertexAttribPointer(0,3,gl.SHORT,false,12,0);
        gl.vertexAttribPointer(1,3,gl.BYTE,true,12,6);
        gl.vertexAttribPointer(2,3,gl.UNSIGNED_BYTE,true,12,9);
        // Scenery and animated parts share the packed vertex and index buffers.
        garden(draw,bank,scroll,flow,goal,t);
        if (step && !won) {
            draw('pad',pose(current.x,current.y,.025,max(rx,1.62),max(ry,1.41),1,.56));
        }
        if (!toBank) lanes.forEach(({x,y,lift},i) => {
            const grow = (i===lane+1) ? pan : 0;
            draw('pad',pose(x,y,.033+lift,max(rx,1.62*grow),max(ry,1.41*grow),1,
                [.47,-.48,.58][i],.014*sin(t*2+i)+(i===wrong ? -.29*sin(PI*miss) : 0)),
                i===wrong ? .77 : 1);
        });
        // Contact shade. A tight core and wider translucent rim ground the feet.
        const base = (won ? .44 : step===0 ? .41 : .11) + (toBank ? travel*.33 : (step===0 ? -.31*travel : 0));
        const size = layout.portrait ? 2.75 : min(1.065,w*.214)*(won?1.13:1);
        gl.enable(gl.BLEND);
        gl.depthMask(false);
        for (const spread of [.72,.92,1.08]) {
            draw('moss',pose(fx,fy,base+.031,spread*size,.61*spread*size,.048),.14,.23-.18*bounce);
        }
        gl.depthMask(true);
        gl.disable(gl.BLEND);
        const yaw = (lane<0 ? -1:1)*(PI-Math.atan2(abs(lane*span),stride))*
            (ease(leap/.225)-ease((leap-.69)/.31));
        const squat = sin(PI*clamp(leap/.2))+.87*sin(PI*impact);
        const cheer = won ? .92+.07*sin(7*t) : 0;
        const heightZ = base + 2.43*bounce + (won && !reduced ? .22*abs(sin(4*t)) : 0);
        const root = pose(fx,fy,heightZ,size,size,size,yaw, .32*bounce*(1-2*travel));
        frog(draw,root,t,bounce,squat,cheer);
        if (wave && !toBank) {
            for (let j=0;j<15;j++) {
                const a = j*2.4, r=rx*(.67+.63*wave);
                const z = sin(PI*wave)*(miss ? 1.78 : 1.13)*(.74+.26*sin(j*7));
                draw('bead',pose(wet.x+cos(a)*r,wet.y+sin(a)*r,z,.098*(1-wave),.086*(1-wave),.176*(1-wave),a));
            }
        }
        if (won) {
            for(let i=0;i<14;i++) {
                const a=t*.83+i*2.4, r=1.78+i%3*.41;
                draw('star',pose(cos(a)*r,sin(a)*r+.3,1.83+sin(i*7+t*2)*1.26,.17,.17,.17,a, .35));
            }
        }
    }
    return {
        render,
        dispose() {
            [geometry,indices,full].forEach(b=>gl.deleteBuffer(b));
            gl.deleteProgram(solid.id);
            gl.deleteProgram(pond.id);
            gl.getExtension('WEBGL_lose_context')?.loseContext();
        }
    };
}
