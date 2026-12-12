/* Frog Pond. Blender meshes are in Z-up metres. One projection drives both
 * the camera and the positions of the accessible HTML answer buttons. */
const {sin, cos, PI, min, max, abs} = Math;
const clamp = v => min(1, max(0, v));
const ease = v => (v = clamp(v), v * v * (3 - 2 * v));
const pitch = .76, depth = Math.sqrt(1-pitch*pitch), k = .072, horizon = .872;
const mix = (a,b,t) => a+(b-a)*t;
const groundY = top => (horizon-top)*10/(pitch-(horizon-top)*10*k*depth);
const scaleAt = y => 1+k*y*depth;
const stride = groundY(.556);

// Use one camera for every rigid part, the inverse water projection, and the
// accessible answer buttons. Coordinates on the surface are measured from
// the frog, with positive Y toward the goal.
const camera = `
const float pitch = ${pitch};
const float depth = ${depth};
const float lens = ${k};
const float horizon = ${horizon};
`;

const vertex = String.raw`
${camera}
attribute vec3 position, normal, paint;
uniform mat4 model;
uniform vec3 view;
uniform float light;
varying vec3 color;
void main() {
    vec3 p = (model * vec4(position / 8192., 1.)).xyz;
    float d = p.y * depth - p.z * pitch;
    float w = 1. + d * lens;
    gl_Position = vec4(p.x * view.x, (p.y * pitch + p.z * depth) * .2 + (1. - 2.*horizon) * w,
                       d * .068, w);
    mat3 basis = mat3(model);
    vec3 n = normalize(basis * (normal / vec3(dot(basis[0], basis[0]),
                    dot(basis[1], basis[1]), dot(basis[2], basis[2]))));
    vec3 sun = normalize(vec3(-.54, -.4, .86));
    float lambert = dot(n,sun);
    float facing = max(0.,dot(n,vec3(0.,-depth,pitch)));
    float spec = pow(max(0.,dot(n,normalize(sun + vec3(0.,-depth,pitch)))), 24.);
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
${camera}
uniform vec3 view;
uniform vec3 shore;
uniform vec3 stream;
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
    float top = 1.-screen.y;
    float y=(horizon-top)*10.;
    y=y/(pitch-lens*depth*y);
    float x=(screen.x-.5)*2./view.x* (1.+y*lens*depth);
    vec2 ground=vec2((screen.x-.5)*2./view.x, (top-shore.y)*10.);
    vec2 radial=ground/shore.xz;
    float edge=length(radial);
    // The projected round bank includes a low grassy lip, a shaded cut
    // beneath it and a thin moving highlight on the water side.
    float bank=(edge-1.)*min(shore.x,shore.z);
    if (bank>0.) {
        float grassNoise=noise(ground*1.3)*.65+noise(ground*3.1)*.35;
        vec3 turf=mix(vec3(.47,.76,.18),vec3(.76,.93,.30),grassNoise);
        float wall=(1.-radial.y)*.074;
        vec3 sod=mix(vec3(.16,.48,.25),vec3(.39,.69,.24),clamp(bank*7.,0.,1.));
        turf=mix(sod,turf,smoothstep(wall,wall+.09,bank));
        turf+=.085*(1.-smoothstep(.01,.074,abs(bank-wall-.105)));
        turf*=1.-.19*smoothstep(.28,2.1,bank);
        gl_FragColor=vec4(turf,1.);
        return;
    }
    vec2 p=vec2(x+stream.z,y+stream.y);
    float ripple=noise(p*vec2(1.2,3.8)+vec2(.24*t,.3*sin(t*.37+p.x)));
    float light=noise(p*.45+vec2(0,t*.09)+ripple*.24);
    vec3 col=mix(vec3(.024,.54,.68),vec3(.23,.86,.82),clamp(.41+light*.58-.045*y,0.,1.));
    col += (ripple-.45)*.047 + light*.042;
    col=mix(col,vec3(.45,.92,.86),smoothstep(5.,19.,y)*.65);
    col=mix(col,vec3(.005,.36,.42),smoothstep(-.68,0.,bank+ripple*.12)*.72);
    col+=vec3(.36,.42,.31)*(1.-smoothstep(.0,.022,abs(bank+.086+ripple*.055)))*light;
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
    for (const key of ['model','view','light','alpha','stream','waves','splash','shore']) {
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
    const head = pose(0,-.07,1.15+.019*breath,1,1,1,.046*sin(1.66*time),-.61+.03*breath-.24*cheer,body);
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

// Reuse the same angular locations as the camera moves. The water shader
// and all of the Blender props share this one continuous shoreline.
function garden(draw, layout) {
    const {w,shore,t} = layout;
    const {cy,rx,ry} = shore;
    const portrait=ease((12-w)/6);
    const random = n => (sin(n*727.77)*837.033 % 1 + 1) % 1;
    function spot(angle, offset) {
        const x=sin(angle)*(rx+offset);
        const top=cy+cos(angle)*(ry+offset)/10;
        if (top<-.08 || top>1.29 || abs(x)>w*.5+1.2) return null;
        const y=groundY(top);
        const scale=scaleAt(y);
        return {x:x*scale,y,scale};
    }
    for (let i=0;i<44;i++) {
        const a=random(i+4), b=random(i+26), angle=(i+.21*a)*Math.PI/22;
        const rim=spot(angle,.25+.16*b);
        if (!rim) continue;
        const {x,y,scale}=rim;
        const size=(.45+a*.5)*scale*(1-.32*portrait);
        const landing = abs(sin(angle))<.28 || (i===19 || i===20);
        if (!landing) {
            if (b<.42) draw('stone',pose(x,y,.01,.59*size,.5*size,.36*size,angle*.8));
            else draw('rush',pose(x,y,0,size,size,size,angle+.036*sin(t+b*6)));
            if (a>.57 && b>.42) draw('cattail',pose(x+.23*scale,y,.05,size*.85,size*.85,size,angle));
            if (b>.55) {
                draw('daisy',pose(x-.27*scale,y-.27*scale,.05,.38*scale*(1-.24*portrait)));
            }
        }
        const outer=spot(angle,1.72+.4*b);
        if (outer && (cos(angle)<.2 || abs(sin(angle))>.6)) {
            const d=outer.scale;
            draw('moss',pose(outer.x,outer.y,.11,d*1.36,d*1.48,d*(1.08+a*.69)),.85+b*.15);
            draw('moss',pose(outer.x+.52*d,outer.y-.34*d,.05,d*.85,d*.9,d*(.68+a*.6)));
        }
        if (i%3===1 && abs(sin(angle))>.46 && cos(angle)<.44) {
            const water=spot(angle,-.49);
            if (water && abs(water.x/water.scale)>min(.45*w,4.75)) {
                const d=water.scale*(.44+.11*b);
                draw('pad',pose(water.x,water.y,.01,d,d,.55,angle),.83);
                draw('lotus',pose(water.x,water.y,.073,d*.85,d*.85,d*.85,a*4));
            }
        }
    }
    // Bring the goal toward the landing spot as the final row passes.
    const flag=spot(Math.PI-mix(.39,.20,ease((cy-.62)/.49)),.29);
    if (flag) {
        const size=flag.scale*min(.79,.18+cy*.38)*mix(.76,1,ease((cy-.44)/.16));
        draw('flag',pose(flag.x,flag.y,0,size,size,size,0,.018*sin(t*4)));
    }
}

// Compress the distant rows in perspective. The row just ahead is always
// the only playable one. Its three pads stay large enough for the pictures.
// Each leap carries every farther row forward by exactly one slot.
function slot(index, w, mobile) {
    const top = [horizon,.556,.316,.25,.204,.168,.14][index];
    const span = min(.305*w,3.33);
    const radius = min(span*.443,1.43);
    const factor = [1,1,.48,.35,.27,.209,.161][index];
    return {
        top:top + mobile*[0,0,.046,.062,.07,.073,.075][index],
        span:span*[1,1,.77,.599,.47,.36,.27][index],
        radius:radius*factor,
        halfHeight:[1.12,.68,.29,.195,.149,.113,.084][index]*(1-.19*mobile)
    };
}

export function frame(width, height, state, time) {
    const w=10*width/height;
    const mobile=ease((12-w)/3);
    const {step,count,lane,jump,shore:finish,miss,wrong} = state;
    const leap=finish || jump;
    const travel=ease((leap-.17)/.54), pan=ease((leap-.34)/.64);
    const distance=step+pan;
    const remaining=max(0,count-step);
    const farEdge = n => n===0 ? .485 : n<0 ? .964 :
        slot(n,w,mobile).top-[0,.205,.12,.075,.057,.043,.034][n];
    const far=mix(farEdge(count-step),farEdge(count-step-1),pan);
    const near=.805+.51*(1-Math.exp(-.9*distance))+.48*ease((distance-count+1)/2);
    const shore={
        cy:(near+far)/2,
        rx:min(w*(.49+.043*mobile),5.82)*(1+.23*ease(distance/1.8)+.24*ease((distance-count+2)/2)),
        ry:(near-far)*5
    };
    const active=slot(1,w,mobile);
    const span=active.span*scaleAt(stride);
    const rx=active.radius*scaleAt(stride);
    const ry=active.halfHeight*scaleAt(stride)**2/pitch;
    const rows=[];
    for (let n=1;n<=remaining;n++) {
        const from=slot(n,w,mobile), to=slot(n-1,w,mobile);
        const next=n===1;
        const y=next ? stride*(1-pan) : groundY(mix(from.top,to.top,pan));
        const scale=scaleAt(y);
        const gap=mix(from.span,to.span,pan)*scale;
        const padWidth=mix(from.radius,to.radius,pan)*scale;
        const padDepth=mix(from.halfHeight,to.halfHeight,pan)*scale*scale/pitch;
        const pads=[-1,0,1].map((i,index)=>{
            const selected = next && lane===i;
            const x=next ? (i-lane*pan)*span : i*gap;
            const lift=(.04*sin(time*2.1+i*2+n) - (next && index===wrong ? .64*sin(PI*miss) : 0))*
                (next ? 1-pan : .48);
            return {
                x,y,lift,
                rx:selected ? mix(rx,max(rx,1.53),pan) : next ? rx : padWidth,
                ry:selected ? mix(ry,max(ry,1.34),pan) : next ? ry : padDepth,
                yaw:mix([.53,-.51,.61][index],.56,selected ? pan : 0),
                left:.5+x/(scale*w),top:horizon-y*pitch*.1/scale
            };
        });
        rows.push(pads);
    }
    return {w,span,rx,ry,rows,lanes:rows[0] || [],travel,pan,scroll:distance*stride,leap,t:time,shore};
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
        const {w,span,rx,ry,lanes,rows,travel,pan,scroll,leap,t,shore} = layout;
        const {step,lane,miss,wrong,won,drift,reduced} = state;
        const width = canvas.width, height = canvas.height;
        const toBank = step>=state.count || won || layout.cover;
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
        gl.uniform3f(pond.stream,t,scroll,flow);
        gl.uniform3f(pond.shore,shore.rx,shore.cy,shore.ry);
        const waves = [0,1,2].map(i=>toBank ? [45,0,1,1] : [lanes[i].x,lanes[i].y,lanes[i].rx,lanes[i].ry]);
        waves.push([step && !won ? current.x : 45, current.y, max(rx,1.53),max(ry,1.34)]);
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
        garden(draw,layout);
        if (step && !won) {
            draw('pad',pose(current.x,current.y,.025,max(rx,1.53),max(ry,1.34),1,.56));
        }
        if (!toBank) rows.forEach((row,n) => row.forEach((p,i) => {
            const sinking=n===0 && i===wrong;
            const tilt=.011*sin(t*2+i)+(sinking ? -.29*sin(PI*miss) : 0);
            const brightness=n===0 ? 1 : mix(.81,1,n===1 ? pan : 0);
            const shrink=n===0 && i!==lane+1 ? 1-ease((pan-.12)/.68) : 1;
            if (!shrink) return;
            // Rotate the notch within the leaf before projecting its width
            // and depth, keeping the far rows separated on narrow screens.
            const base=pose(p.x,p.y,.033+p.lift,p.rx,p.ry,min(1,p.rx),0,tilt);
            draw('pad',pose(0,0,0,shrink,shrink,shrink,p.yaw,0,base),sinking ? .72 : brightness);
        }));
        // Contact shade. A tight core and wider translucent rim ground the feet.
        const base = won ? 0 : step===0 ? .11*travel : .11*(toBank ? 1-travel : 1);
        const size = layout.cover ? 2.52 : min(1.055,w*.214)*(won?1.13:1);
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
