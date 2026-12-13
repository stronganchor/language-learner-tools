/* Frog Pond. Blender meshes are in Z-up metres. One projection drives both
 * the camera and the positions of the accessible HTML answer buttons. */
const {sin, cos, PI, min, max, abs} = Math;
const clamp = v => min(1, max(0, v));
const ease = v => (v = clamp(v), v * v * (3 - 2 * v));
const pitch = .785, depth = Math.sqrt(1-pitch*pitch), k = .051, horizon = .872;
const mix = (a,b,t) => a+(b-a)*t;
const groundY = top => (horizon-top)*10/(pitch-(horizon-top)*10*k*depth);
const scaleAt = y => 1+k*y*depth;
const stride = groundY(.556);

// Use one camera for every rigid part, the inverse water projection, and the
// accessible answer buttons. Coordinates on the surface are measured from
// the camera's ground anchor, with positive Y toward the goal.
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
uniform float light, mirrorZ;
varying float surface;
varying vec3 color;
void main() {
    vec3 p = (model * vec4(position / 8192., 1.)).xyz;
    surface = p.z;
    p.z *= mirrorZ;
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
varying float surface;
void main() {
    if (surface < -.045) discard;
    vec3 wet = mix(color,vec3(.12,.66,.72),.48*(1.-smoothstep(-.045,.015,surface)));
    gl_FragColor = vec4(wet, alpha);
}`;

// Unproject the water surface once. Sample the mirrored scene through
// moving normals, so reflections and shoreline detail stay fixed to the pond.
const water = `
precision highp float;
${camera}
uniform vec3 view;
uniform vec3 stream;
uniform vec2 shore;
uniform vec4 waves[6];
uniform vec3 immersions;
uniform vec4 splash;
uniform sampler2D reflection;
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
    float y=(horizon-1.+screen.y)*10.;
    y=y/(pitch-lens*depth*y);
    float x=(screen.x-.5)*2./view.x* (1.+y*lens*depth);
    vec2 local=vec2(x,y);
    vec2 p=local+stream.yz;
    vec2 radial=p-vec2(0.,shore.x);
    float bank=length(radial)-shore.y;
    float broad=noise(p*.67);
    bank+=.21*(broad-.5);
    if (bank>0.) {
        float grassNoise=broad*.65+noise(p*3.1)*.35;
        vec3 turf=mix(vec3(.47,.76,.18),vec3(.76,.93,.30),grassNoise);
        float wall=(1.+radial.y/shore.y)*.123;
        vec3 sod=mix(vec3(.16,.48,.25),vec3(.39,.69,.24),clamp(bank*6.,0.,1.));
        turf=mix(sod,turf,smoothstep(wall,wall+.09,bank));
        turf+=.085*(1.-smoothstep(.01,.074,abs(bank-wall-.105)));
        turf*=1.-.19*smoothstep(.28,2.1,bank);
        gl_FragColor=vec4(turf,1.);
        return;
    }
    // Small wind waves ride across broader swells in two directions.
    float swell=noise(.74*p+vec2(-.23,.09)*t);
    vec2 uv=p*vec2(1.32,3.45)+swell*.92;
    float a=noise(uv+vec2(.37,-.48)*t);
    float b=noise(uv.yx*vec2(1.94,1.48)+vec2(.75,.29)*t+a*.73);
    vec2 slope=vec2(a-.5,b-.5)*.32+vec2(swell-.5,a-.5)*.23;
    vec2 delta=local-splash.xy;
    float crest=length(delta)-splash.z+.05*(b-.5);
    float wake=exp(-abs(crest)*3.2)*splash.w;
    slope+=delta/max(.01,length(delta))*(cos(crest*17.)*wake*.28);
    vec3 n=normalize(vec3(slope,1.));
    vec3 eye=normalize(vec3(-x,-depth/lens-y,pitch/lens));
    vec3 reflected=reflect(-eye,n);
    float fresnel=.13+.71*pow(1.-max(0.,dot(eye,n)),3.);
    // Sunlight on the shallow bottom, sky above, and a cooler deep channel.
    float shallows=clamp(exp(bank*.35)*.91+broad*.19+.12*swell,0.,1.);
    vec3 bed=mix(vec3(.013,.39,.49),vec3(.116,.84,.685),shallows);
    float caustic=abs(a*.56+b*.22+swell*.22-.53);
    bed+=vec3(.107,.155,.111)*(1.-smoothstep(.0,.062,caustic))*shallows*shallows;
    bed+=vec3(.04,.12,.13)*swell;
    vec3 sky=mix(vec3(.79,.97,1.),vec3(.27,.67,.93),clamp(reflected.z,0.,1.));
    vec3 col=mix(bed,sky,fresnel);
    col+=vec3(.11,.18,.14)*(.46-reflected.z);
    col*=1.-.29*smoothstep(-.75,0.,bank);
    // At grazing angles the mirrored silhouettes become more distinct.
    vec4 mirror=texture2D(reflection,screen+slope*vec2(view.x*.155,.043));
    col=mix(col,mirror.rgb/max(.01,mirror.a),mirror.a*(.29+fresnel*.61));
    vec3 sun=normalize(vec3(-.32,.84,.51));
    float glint=max(0.,dot(reflected,sun));
    col+=vec3(1.,.99,.85)*(.125*pow(glint,56.)+.63*pow(glint,930.));
    col+=vec3(.57,.81,.86)*smoothstep(.86,.985,b)*smoothstep(.57,.81,a);
    col+=vec3(.37,.48,.41)*(1.-smoothstep(.0,.032,abs(bank+.096+a*.087)))*swell;
    for(int i=0;i<6;i++) {
        vec2 q=(local-waves[i].xy)/waves[i].zw;
        float r=length(q)+.029*(b-.5);
        float age=fract(t*.48+float(i)*.31);
        float fall=0.;
        if(i<3) fall=immersions[i];
        float afloat=1.-smoothstep(.09,.53,fall);
        col*=1.-.38*afloat*(1.-smoothstep(.64,1.24,length(q-vec2(.09,.08))));
        float ring=abs(r-1.03-.23*age);
        col+=vec3(.34,.32,.24)*(1.-smoothstep(.003,.025,ring))*(1.-age)*(.46+a)*afloat;
        // Each leaf displaces its own water, even when two sink at once.
        float trail=r-.73-.96*fall;
        float foam=smoothstep(.0,.19,fall)*(1.-smoothstep(.32,1.,fall));
        float crest1=1.-smoothstep(.0,.065,abs(trail+.047*(b-.5)));
        float crest2=1.-smoothstep(.0,.045,abs(trail+.25+.036*a));
        col+=vec3(.53,.65,.63)*(crest1+.49*crest2)*foam*(.37+.65*a);
    }
    col+=vec3(.66,.86,.88)*wake*(.35+.65*cos(crest*18.));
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
    for (const key of ['model','view','light','alpha','stream','waves','splash','shore','reflection','mirrorZ','immersions']) {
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

// The rim, flag and floating flowers stay in the same place during the crossing.
function garden(draw, layout) {
    const {w,shore,t,track,scroll,rx,span} = layout;
    const {center,radius} = shore;
    const random = n => (sin(n*727.77)*837.033 % 1 + 1) % 1;
    const visible = (x,y,margin) => y>-2.1-margin && y<groundY(0)+margin && abs(x)<w*.5*scaleAt(y)+margin;
    const spots=Math.ceil(PI*radius)*2;
    for (let i=0;i<spots;i++) {
        const a=random(i+4), b=random(i+26), angle=(i+.21*a)*2*PI/spots;
        const r=radius+.21+.18*b;
        const u=sin(angle), v=-cos(angle);
        const x=u*r-track, y=center+v*r-scroll;
        if (!visible(x,y,3)) continue;
        const size=.47+a*.51;
        if (abs(x+track)>1.49) {
            if (b<.37) draw('stone',pose(x,y,.01,.59*size,.5*size,.35*size,angle*.8));
            else {
                draw('rush',pose(x,y,0,size,size,size,angle+.048*sin(t+b*6)));
                if (a>.48) draw('cattail',pose(x+.23,y,.05,size*.85,size*.85,size,angle));
                if (b>.52) draw('daisy',pose(x-.27,y-.24,.05,.39));
            }
        }
        if ((v>0 && i%3!==1) || abs(x+track)>4.5) {
            const spread=1.15+b*.59, offset=1.57+.67*a;
            draw('moss',pose(x+u*offset,y+v*offset,.11,spread,1.36,.71+b*1.4),.79+a*.21);
            draw('moss',pose(x+u*1.36+.52,y+v*1.36,.05,.9,.9,.51+a*.75));
        }
        if (v>0 && i%2===0) {
            // A meadow behind the flag stays visible after the final leap.
            for (let j=0;j<4;j++) {
                const bx=x+(j-1)*.72, by=y+4.4+j*3.32+1.6*random(i+j*13);
                if (!visible(bx,by,2)) continue;
                if ((i+j)%3) {
                    draw('daisy',pose(bx,by,.03,.44+a*.18));
                    draw('rush',pose(bx+.34,by+.21,0,.41,.41,.32,b*6));
                } else draw('moss',pose(bx,by,.05,1.79,1.43,.92+a*1.3),.89);
            }
        }
    }
    const goalX=min(w*.265,2.18)-track, goalY=center*2-scroll-.39;
    if (visible(goalX,goalY,1)) draw('flag',pose(goalX,goalY,0,.86,.86,.86,0,.018*sin(t*4)));
    for (const side of [-1,1]) {
        for (let i=0;i*2.95<center*2;i++) {
            const f=random(7*i+side);
            const worldY=2.7+i*2.95+.85*side;
            const radiusHere=Math.sqrt(max(0,radius*radius-(worldY-center)**2));
            const narrow=ease((10-w)/5);
            const gap=mix(1.16+2.65*f,.46+f*.65,narrow);
            const worldX=min(radiusHere-.96,span+rx+gap);
            if (worldX<span+rx+.35) continue;
            const x=side*worldX-track, y=worldY-scroll;
            if (!visible(x,y,1.3)) continue;
            const d=(.54+.31*f)*(1-.53*narrow), z=.02+.026*sin(t*1.75+i);
            draw('pad',pose(x,y,z,d,d,.68,f*6),.83);
            if (f<.82) draw('lotus',pose(x,y,z+.08,d*.93,d*.93,d*.93,f*6));
            if (narrow<.7) draw('pad',pose(x+.62*side,y+.78,z,.32,.32,.4,-f*4),.76);
        }
    }
}

// The card, the leaf and its wake use a single clock. The rim dips first,
// then rolls as water runs across the leaf. The wake outlasts the leaf.
function immersion(phase, side) {
    const sink=ease((phase-.07)/.77);
    const tip=sin(PI*ease(phase/.86));
    return {phase,sink,tilt:.32*tip,roll:side*.18*tip,
        drop:.46*sink+.19*ease(phase/.36), card:ease((phase-.05)/.82)};
}

// All scenery uses fixed world metres. Only the camera moves between rows.
// Limit lateral tracking so all three choices fit even on a narrow phone.
export function frame(width, height, state, time) {
    const w=10*width/height;
    const {step,count,lane,standing=0,jump,shore:finish,miss,wrong,sinking,lost} = state;
    const leap=lost ? 1.65 : finish || jump;
    const travel=clamp((leap-.16)/.55);
    const reveal=state.reveal>=0;
    const follow=ease((leap-.19)/.8);
    // A little extra distance leaves all three lanes in view for the answer.
    const pan=follow*(reveal ? .62 : 1);
    const span=min(w*.326,count===1 ? 2.66 : count===2 ? 3.47 : 3.83), rx=span*(.44+.021*ease((9-w)/4)), ry=min(1.12,rx*1.2);
    const scroll=(step+pan)*stride;
    const track=mix(standing,reveal ? 0 : lane,follow)*span*.218;
    const center=(count+1)*stride/2;
    // Leave enough room around the side leaves in shorter games too.
    const shore={center,radius:center-(count<3 ? .61 : .98)};
    const impact=clamp((leap-.71)/.29);
    const plunge=sinking ? ease((leap-.76)/.68) : 0;
    const dip=.105*Math.exp(-impact*3.6)*sin(impact*PI*3);
    function row(n) {
        const y=n*stride-scroll;
        const scale=scaleAt(y);
        const top=horizon-y*pitch*.1/scale;
        const active=n===step+1;
        return [-1,0,1].map((i,index)=>{
            const x=i*span-track;
            const target=active && i===lane;
            const removed=active && state.missed?.has(index);
            let phase=removed || (n===step && i!==standing) ? 1 : 0;
            if (active && wrong===index) phase=miss;
            if (target && sinking) phase=clamp((leap-.71)/.86);
            if (active && !target && !removed) {
                if (!sinking) phase=clamp((jump-.075-.032*index)/.85);
                else if (reveal && index!==state.reveal) phase=clamp((leap-.52)/.89);
            }
            const motion=immersion(phase,i || -1);
            // The frog lands on top of the chosen picture. Let that picture
            // settle behind it, leaving the supporting leaf on a good jump.
            if (target && jump && !sinking) motion.card=ease((jump-.44)/.39);
            if (active && sinking && !reveal && !target && !removed) motion.card=ease((leap-.61)/.72);
            const lift=.065*sin(time*2.1+i*2+n) - (target ? dip : 0);
            const z=.06+lift-motion.drop;
            const projected=scale-k*z*pitch;
            return {
                x,y,z,rx,ry,...motion,yaw:[.53,-.51,.61][index],
                left:.5+x/(scale*w),top,
                bob:horizon-(y*pitch+z*depth)*.1/projected-top
            };
        });
    }
    const rows=[];
    for (let n=step+1;n<=count;n++) rows.push(row(n));
    const current=step && step<=count ? row(step) : [];
    const lanes=rows[0] || [];
    // Constant horizontal velocity between push-off and contact, with a
    // parabolic arc that reaches a little higher on longer diagonal jumps.
    const dx=(lane-standing)*span;
    const fx=standing*span+dx*travel-track, fy=(travel-pan)*stride;
    const arc=4*travel*(1-travel);
    const base=mix(current[standing+1]?.z ?? -.08,lanes[lane+1]?.z ?? -.08,travel)+.08;
    const z=base+(1.52+.085*abs(dx))*arc-2.14*plunge;
    return {w,span,rx,ry,rows,lanes,current,travel,pan,scroll,track,leap,t:time,shore,
        fx,fy,z,dx,arc,impact,plunge};
}

// Build one set of poses for both the visible scene and its reflection.
function objects(draw, foreground, layout, state) {
    const {w,rx,ry,lanes,rows,current,travel,leap,t,fx,fy,z,dx,arc,impact,plunge,cover} = layout;
    const {lane,miss,wrong,won,reduced,sinking,lost} = state;
    garden(draw,layout);
    function leaf(p,i) {
        if (p.sink===1 || p.y>groundY(0)+p.ry || p.y<-3.5) return;
        const tilt=.017*sin(t*2+i+p.y*.2)-p.tilt;
        const base=pose(p.x,p.y,p.z,p.rx,p.ry,min(1,p.rx),0,tilt);
        const brightness=1-.18*ease((p.y-stride)/stride)-.23*p.sink;
        draw('pad',pose(0,0,0,1,1,1,p.yaw+p.roll,0,base),brightness);
        if (p.phase>0 && p.phase<1) {
            // Air escapes along the submerged edge, then the last bubbles pop.
            for (let j=0;j<12;j++) {
                const age=(p.phase-.13-j*.044)/.34;
                if (age<=0 || age>=1) continue;
                const a=2.4*j+i, d=(.047+.026*sin(j))*sin(PI*age);
                foreground('bead',pose(p.x+cos(a)*p.rx*(.86-.24*age),
                    p.y+sin(a)*p.ry*(.86-.24*age),.04+.44*age,d,d,d*1.21));
            }
        }
    }
    if (cover) {
        draw('pad',pose(0,0,.02,rx,ry,1,.56));
    } else {
        current.forEach(leaf);
        rows.forEach(row=>row.forEach(leaf));
    }
    if (!lost && plunge<1) {
        const size=cover ? 2.52 : min(1.055,w*.172)*(won ? 1.13 : 1);
        // Rotate into the leap at push-off. Stretch on the ascent, reach for
        // the landing with the hands, then absorb impact in the knees.
        const direction=(dx<0 ? -1:1)*(PI-Math.atan2(abs(dx),stride));
        const yaw=direction*(ease(leap/.19)-ease((leap-.68)/.315));
        const squat=sin(PI*clamp(leap/.16))+.96*sin(PI*ease(impact));
        const extension=ease(travel/.25)*(1-ease((travel-.58)/.42));
        const cheer=won ? .92+.07*sin(7*t) : 0;
        const tilt=.41*arc*(2*travel-1)-.38*plunge;
        const heightZ=z+(won && !reduced ? .22*abs(sin(4*t)) : 0);
        const root=pose(fx,fy,heightZ,size,size,size,yaw,tilt);
        frog(foreground,root,t,extension,squat,cheer);
        if (arc<.96 && !plunge) {
            const ground=mix(current[state.standing+1]?.z ?? -.08,lanes[lane+1]?.z ?? -.08,travel)+.10;
            for (const spread of [.72,.92,1.08]) {
                draw('moss',pose(fx,fy,ground,spread*size,.61*spread*size,.048),.12,.23-.18*arc);
            }
        }
    }
    if (won) {
        for(let i=0;i<14;i++) {
            const a=t*.83+i*2.4, r=1.78+i%3*.41;
            draw('star',pose(cos(a)*r,sin(a)*r+.3,1.83+sin(i*7+t*2)*1.26,.17,.17,.17,a,.35));
        }
    }
    const wave=miss || (sinking ? clamp((leap-.71)/.86) : impact);
    const wet=lanes[miss ? wrong : lane+1];
    if (!wet || !wave || wave>=1) return [0,0,0,0];
    const strength=miss || sinking ? 1.6 : 1;
    for (let j=0;j<18;j++) {
        const u=clamp(wave*(sinking ? 2 : 1.2)+.11*sin(j*7));
        if (!u || u===1) continue;
        const a=j*2.4, r=rx*(.69+.8*u);
        const height=4*u*(1-u)*strength*(.7+.3*sin(j*3));
        const d=.094*(1-u*.59);
        foreground('bead',pose(wet.x+cos(a)*r,wet.y+sin(a)*r,height,d,d,d*1.7,a));
    }
    if (sinking) {
        for (let j=0;j<14;j++) {
            const u=clamp((wave-.21-.036*j)*3.5);
            if (!u || u===1) continue;
            const d=(.095+.042*sin(j*4))*sin(PI*u);
            foreground('bead',pose(wet.x+.83*sin(j*5),wet.y+.59*cos(j*2),u*.57,d));
        }
    }
    return [wet.x,wet.y,rx*.71+wave*strength*1.73,1-wave];
}

export function createScene(canvas, bytes, backdrop) {
    const gl = canvas.getContext('webgl', {antialias:true,alpha:true,powerPreference:'low-power'});
    if (!gl) return null;
    const waterLayer=backdrop?.getContext('2d',{alpha:false});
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
    gl.blendFuncSeparate(gl.SRC_ALPHA,gl.ONE_MINUS_SRC_ALPHA,gl.ONE,gl.ONE_MINUS_SRC_ALPHA);
    function draw(name, matrix, light=1, alpha=1) {
        const [offset,count] = parts[name];
        gl.uniformMatrix4fv(solid.model,false,matrix);
        gl.uniform1f(solid.light,light);
        gl.uniform1f(solid.alpha,alpha);
        gl.drawElements(gl.TRIANGLES,count,gl.UNSIGNED_SHORT,offset*2);
    }
    // A low-resolution offscreen reflection keeps the second pass inexpensive.
    const mirror=gl.createFramebuffer();
    const texture=gl.createTexture();
    const depthBuffer=gl.createRenderbuffer();
    gl.bindTexture(gl.TEXTURE_2D,texture);
    gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_MIN_FILTER,gl.LINEAR);
    gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_WRAP_S,gl.CLAMP_TO_EDGE);
    gl.texParameteri(gl.TEXTURE_2D,gl.TEXTURE_WRAP_T,gl.CLAMP_TO_EDGE);
    let mw=0, mh=0;
    function render(layout, state) {
        const {w,lanes,current,scroll,track,t,shore,cover} = layout;
        const width=canvas.width, height=canvas.height;
        const opaque=[], shadows=[], foreground=[];
        const splash=objects((name,model,light,alpha)=>{
            (alpha===undefined ? opaque : shadows).push([name,model,light,alpha]);
        },(...args)=>foreground.push(args),layout,state);
        const tw=Math.ceil(width/3), th=Math.ceil(height/3);
        gl.bindFramebuffer(gl.FRAMEBUFFER,mirror);
        if (mw!==tw || mh!==th) {
            mw=tw;
            mh=th;
            gl.texImage2D(gl.TEXTURE_2D,0,gl.RGBA,mw,mh,0,gl.RGBA,gl.UNSIGNED_BYTE,null);
            gl.bindRenderbuffer(gl.RENDERBUFFER,depthBuffer);
            gl.renderbufferStorage(gl.RENDERBUFFER,gl.DEPTH_COMPONENT16,mw,mh);
            gl.framebufferTexture2D(gl.FRAMEBUFFER,gl.COLOR_ATTACHMENT0,gl.TEXTURE_2D,texture,0);
            gl.framebufferRenderbuffer(gl.FRAMEBUFFER,gl.DEPTH_ATTACHMENT,gl.RENDERBUFFER,depthBuffer);
        }
        function geometryPass(side) {
            gl.enable(gl.DEPTH_TEST);
            gl.useProgram(solid.id);
            gl.uniform1f(solid.mirrorZ,side);
            gl.uniform3f(solid.view,2/w,width,height);
            gl.bindBuffer(gl.ARRAY_BUFFER,geometry);
            gl.enableVertexAttribArray(1);
            gl.enableVertexAttribArray(2);
            gl.vertexAttribPointer(0,3,gl.SHORT,false,12,0);
            gl.vertexAttribPointer(1,3,gl.BYTE,true,12,6);
            gl.vertexAttribPointer(2,3,gl.UNSIGNED_BYTE,true,12,9);
            for (const item of opaque) draw(...item);
        }
        gl.viewport(0,0,mw,mh);
        gl.clear(gl.COLOR_BUFFER_BIT | gl.DEPTH_BUFFER_BIT);
        geometryPass(-1);
        for (const item of foreground) draw(...item);
        gl.bindFramebuffer(gl.FRAMEBUFFER,null);
        gl.viewport(0,0,width,height);
        gl.clear(gl.DEPTH_BUFFER_BIT);
        gl.disable(gl.DEPTH_TEST);
        gl.disableVertexAttribArray(1);
        gl.disableVertexAttribArray(2);
        gl.useProgram(pond.id);
        gl.bindBuffer(gl.ARRAY_BUFFER,full);
        gl.vertexAttribPointer(0,3,gl.FLOAT,false,0,0);
        gl.uniform1i(pond.reflection,0);
        gl.uniform3f(pond.view,2/w,width,height);
        gl.uniform3f(pond.stream,t,track,scroll);
        gl.uniform2f(pond.shore,shore.center,shore.radius);
        const waves=[];
        for (const p of cover ? [{x:0,y:0,rx:layout.rx,ry:layout.ry}] : [...lanes,...current.filter(p=>p.sink<1)]) {
            waves.push(p.x,p.y,p.rx,p.ry);
        }
        while (waves.length<24) waves.push(0,-50,1,1);
        gl.uniform3f(pond.immersions,...[0,1,2].map(i=>!cover && lanes[i] ? lanes[i].phase : 0));
        gl.uniform4fv(pond.waves,waves);
        gl.uniform4fv(pond.splash,splash);
        gl.drawArrays(gl.TRIANGLES,0,3);
        geometryPass(1);
        gl.enable(gl.BLEND);
        gl.depthMask(false);
        for (const item of shadows) draw(...item);
        gl.depthMask(true);
        gl.disable(gl.BLEND);
        // During a leap the HTML pictures belong between the pond and the
        // frog. Save the pond color only, retaining depth for the frog and
        // spray. The normal resting view needs no extra canvas copy.
        const layered=!!(waterLayer && state.jump && !state.reduced);
        if (layered) {
            if (backdrop.width!==width || backdrop.height!==height) {
                backdrop.width=width;
                backdrop.height=height;
            }
            waterLayer.drawImage(canvas,0,0);
            gl.clear(gl.COLOR_BUFFER_BIT);
        }
        canvas.classList.toggle('ll-frog__foreground',layered);
        for (const item of foreground) draw(...item);
    }
    return {
        render,
        dispose() {
            [geometry,indices,full].forEach(b=>gl.deleteBuffer(b));
            gl.deleteFramebuffer(mirror);
            gl.deleteTexture(texture);
            gl.deleteRenderbuffer(depthBuffer);
            gl.deleteProgram(solid.id);
            gl.deleteProgram(pond.id);
            gl.getExtension('WEBGL_lose_context')?.loseContext();
        }
    };
}
