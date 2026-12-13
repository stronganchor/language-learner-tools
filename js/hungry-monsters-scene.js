import * as THREE from './vendor/three-0.180.0.module.js';

const {sin, cos, min, max, exp, PI} = Math;
const clamp = x => min(1, max(0, x));
const ease = x => (x = clamp(x), x*x*(3-2*x));
const directions = [-1, 1];

// A small mesh bank with shared parts for the scenery. Only the lips and
// mouth lining carry a second set of positions and normals (Blender shape key).
function meshes(bytes) {
    const view = new DataView(bytes);
    const length = view.getUint32(0, true);
    const index = JSON.parse(new TextDecoder().decode(new Uint8Array(bytes, 4, length)));
    const bank = {};
    function read(offset, xyz, normals, v) {
        for (let j=0; j<3; j++) {
            xyz[v*3+j] = view.getInt16(offset+2*j, true)/4096;
            normals[v*3+j] = view.getInt8(offset+6+j)/127;
        }
    }
    for (const [name,[start,count,triangles,keyCount]] of Object.entries(index)) {
        let offset = 4 + length + start;
        const geo = new THREE.BufferGeometry();
        const positions = new Float32Array(count*3), normals = new Float32Array(count*3);
        const colors = new Uint8Array(count*3);
        for (let i=0; i<count; i++,offset+=12) {
            read(offset,positions,normals,i);
            for (let j=0;j<3;j++) colors[3*i+j] = view.getUint8(offset+9+j);
        }
        geo.setAttribute('position',new THREE.BufferAttribute(positions,3));
        geo.setAttribute('normal',new THREE.BufferAttribute(normals,3));
        geo.setAttribute('paint',new THREE.BufferAttribute(colors,3,true));
        geo.setIndex(new THREE.BufferAttribute(new Uint16Array(bytes,offset,triangles),1));
        offset += 2*triangles;
        if (keyCount) {
            const closed = positions.slice(), rotated = normals.slice();
            // Blender exports the lower lip, upper lip and lining first, then
            // rigid details (moustache, nose, etc.). The upper lip is between
            // the two keyed surfaces and needs to move with their shared rim.
            let skinCount = 0;
            for (let i=0; i<keyCount; i++,offset+=11) {
                const v = view.getUint16(offset,true);
                read(offset+2,closed,rotated,v);
                skinCount = max(skinCount, v+1);
            }
            const jaw = new Uint8Array(count).fill(1,0,skinCount);
            geo.setAttribute('jaw',new THREE.BufferAttribute(jaw,1));
            geo.setAttribute('closed',new THREE.BufferAttribute(closed,3));
            geo.setAttribute('rotated',new THREE.BufferAttribute(rotated,3));
        }
        bank[name] = geo;
    }
    return bank;
}

// Soft key, cool bounced sky and warm grazing light for the moulded toy
// finish. The compact palette in the file and final framebuffer are sRGB.
const vertex = `
    attribute vec3 paint;
    varying vec3 tint, norm, eye;
    #ifdef JAW
        attribute vec3 closed, rotated;
        attribute float jaw;
        uniform float flex, roundness;
    #endif
    void main() {
        vec3 p = position, n = normal;
        #ifdef JAW
            p = mix(position,closed,flex);
            n = mix(normal,rotated,flex);
            // Pull the corners of the blue smile inward and down for "oh".
            // Apply the same deformation to the lips and the mouth lining.
            float rim = jaw * roundness * smoothstep(.15,.48,-p.y)
                * (1.-smoothstep(.46,.61,abs(p.z-.94)))
                * (1.-smoothstep(.73,1.08,abs(p.x)));
            p.y -= rim * (.04+.30*p.x*p.x);
            p.z -= .23 * rim * smoothstep(.12,.78,abs(p.x));
            p.x *= 1.-.48*rim;
        #endif
        vec4 v = modelViewMatrix*vec4(p,1.);
        eye = -v.xyz;
        norm = normalMatrix*n;
        tint = paint;
        gl_Position = projectionMatrix*v;
    }`;
const fragment = `
    varying vec3 tint, norm, eye;
    uniform float farPlane;
    void main() {
        vec3 n = normalize(norm);
        vec3 v = normalize(eye);
        vec3 light = normalize(vec3(-.53,.87,.54));
        float power = dot(n,light);
        float rim = pow(1.-max(0.,dot(n,v)),3.);
        float gloss = max(0.,dot(n,normalize(v+light)));
        vec3 base = tint * mix(vec3(.55,.63,.81),vec3(1.12,1.08,1.02),smoothstep(-.62,.89,power));
        base += vec3(.055,.046,.028)*max(0.,-n.y);
        base += vec3(.19,.17,.15)*(pow(gloss,35.)+.36*pow(gloss,9.));
        base += rim*(.18+max(0.,n.y)) * vec3(.42,.44,.45);
        base += vec3(.02,.035,.045)*max(0.,n.x);
        vec3 mist = vec3(.76,.951,.98);
        gl_FragColor = vec4(mix(base,mist,.79*smoothstep(2.,17.,eye.z-farPlane)),1.);
    }`;

const fieldVertex = `
    varying vec3 point;
    void main() {
        point = position;
        gl_Position = projectionMatrix * modelViewMatrix * vec4(position,1.);
    }`;
const fieldFragment = `
    varying vec3 point;
    uniform float spread;
    uniform vec2 leap;
    uniform sampler2D meadowAO;
    float shade(vec2 p,vec2 size) {
        vec2 q = p/size;
        return exp(-dot(q,q));
    }
    float shadow(vec2 p, float h) {
        float feet = shade(vec2(abs(p.x)-.48,p.y+.19),vec2(.32,.46));
        float contact = shade(p-vec2(.09,.16),vec2(1.,.75));
        float ground = shade(p-vec2(.64,.46),vec2(1.26,1.02));
        return .5*feet*max(0.,1.-h*6.)+.4*contact/(1.+h*5.)+.26*ground;
    }
    void main() {
        vec2 p = point.xy;
        vec3 green = mix(vec3(.36,.71,.25),vec3(.78,.916,.36),.48+.48*cos(.74*p.x+.36*p.y)*cos(.47*p.y));
        green = mix(green,vec3(.53,.833,.296),.46*smoothstep(-3.,.4,p.y));
        green *= 1. + .026*sin(p.x*4.+sin(p.y*3.))*sin(p.y*4.) + .012*sin(87.*p.y)*sin(63.*p.x);
        float occlusion = shadow(p+vec2(spread,0),leap.x)+shadow(p-vec2(spread,0),leap.y);
        float grassAO = texture2D(meadowAO,p/16.+.5).r;
        green *= vec3(1.)-vec3(.75,.68,.47)*occlusion;
        green *= mix(vec3(.43,.62,.59),vec3(1.),grassAO);
        gl_FragColor=vec4(mix(green,vec3(.72,.98,.89),smoothstep(2.,16.,p.y)),1.);
    }`;

function makeMeadow(scene, model, bank, materials) {
    // Static tuft, mushroom and tree contact shadows in ground coordinates.
    const map = document.createElement('canvas');
    map.width = map.height = 512;
    const ctx = map.getContext('2d');
    ctx.fillStyle = 'white';
    ctx.fillRect(0,0,512,512);
    ctx.setTransform(32,0,0,32,256,256);
    function shade(x,y,w,h) {
        ctx.save();
        ctx.translate(x,y);
        ctx.scale(w,h);
        const grad=ctx.createRadialGradient(0,0,0,0,0,1);
        grad.addColorStop(0,'#000000cf');
        grad.addColorStop(.55,'#00000041');
        grad.addColorStop(1,'#00000000');
        ctx.fillStyle=grad;
        ctx.fillRect(-1,-1,2,2);
        ctx.restore();
    }
    const texture = new THREE.CanvasTexture(map);
    texture.flipY = false;
    const field = new THREE.ShaderMaterial({
        vertexShader:fieldVertex,fragmentShader:fieldFragment,
        uniforms:{spread:{value:2.5},leap:{value:new THREE.Vector2()},meadowAO:{value:texture}}
    });
    const sky = new THREE.ShaderMaterial({
        vertexShader:`varying float y;
            void main(){ y=.5+.5*position.y; gl_Position=vec4(position.xy,.9999,1.); }`,
        fragmentShader:`varying float y;
            void main(){gl_FragColor=vec4(mix(vec3(.96,1.,.87),vec3(.25,.76,1.),smoothstep(.3,1.09,y)),1.);}`,
        depthWrite:false
    });
    materials.push(field,sky);
    bank.floor = new THREE.PlaneGeometry(150,22);
    bank.sky = new THREE.PlaneGeometry(2,2);
    const backdrop = new THREE.Mesh(bank.sky,sky);
    backdrop.frustumCulled = false;
    backdrop.renderOrder = -2;
    scene.add(backdrop, new THREE.Mesh(bank.floor,field));
    let seed = 8543;
    const random = () => ((seed = seed*16807%2147483647)/2147483647);
    const clouds = [];
    for (let i=-5;i<=5;i++) {
        const x = i*3.65;
        model('far',scene,[x,13+random()*3,-1.1],[4.1,3.5,(i===0 ? 3 : 3+random()*1.52)]);
        model('hill',scene,[x+.4,9+random()*2,-1],[3.8,2.9,2.1+random()*1.49]);
        if (i!==0) {
            const cloud = model('cloud',scene,[x,9+random()*3,3.54+random()*.89],1+random()*.66);
            clouds.push({cloud,x});
            model('tree',scene,[x+Math.sign(x)*1.65,5.7+random(),-.18],.64+random()*.6);
        }
    }
    for (let i=-9;i<=9;i++) {
        const x = i*1.32, scale = .48+random()*.5;
        model('bush',scene,[x,3.66+random(),-.1],[.92,.68,scale]);
        shade(x,3.5,1.4,1.2);
        if(i%2) {
            model('mushroom',scene,[x+.06,2.86,0],.89+random()*.42);
            shade(x+.14,2.83,.46,.34);
        }
    }
    // Keep an unobstructed strip in front of both mouths, even when the
    // portrait camera comes closer. Clumps move with the edge of the frame.
    const clumps = new THREE.Group();
    scene.add(clumps);
    for (const s of directions) {
        for (let j=0;j<10;j++) {
            const x=(.55+j*.42)*s;
            const y=-2.28-random()*1.04;
            const flower=['poppy','daisy','aster'][j%3];
            const scale = .48+random()*.59;
            model('grass',clumps,[x,y,0],scale*.8);
            shade(x+.056,y+.04,.34*scale,.26*scale);
            if(j%3) model(flower,clumps,[x,y,0],scale).rotation.y = s*(random()-.5);
        }
        model('mushroom',clumps,[s*3.47,-1.23,0],.73);
        model('mushroom',clumps,[s*3.83,-1.23,0],1.08);
        shade(s*3.65,-1.23,.51,.31);
    }
    for(let i=0;i<32;i++) {
        const x=(random()-.5)*14, y=1.5+2*random();
        model(i%3===0 ? 'daisy' : 'grass',scene,[x,y,0],.37+.56*random());
        shade(x,y,.23,.19);
    }
    return {
        field:field.uniforms, texture,
        animate(t) {
            for (const {cloud,x} of clouds) cloud.position.x=x+.44*sin(t*.23+x);
        }
    };
}

// The shoulder follows the turning body. Aim along the line from that joint
// to the card and stop just before its edge. Keep the wrist and index finger
// at their natural proportions as the plate moves from beside to above.
function pointingArm(tag,side,scene,model) {
    const pivot = new THREE.Group();
    scene.add(pivot);
    const arm = model(tag+'Reach',pivot,[0,0,0]);
    const hand = model(tag+'Point',pivot,[1,0,0]);
    const screen = new THREE.Vector3();
    return (body,picture,camera,width,height,tall,amount,t) => {
        pivot.visible = amount > 0;
        if (!pivot.visible) return;
        pivot.position.set(-side*(tall ? .951 : .758),-.604,1.01);
        body.localToWorld(pivot.position);
        screen.copy(pivot.position).applyMatrix4(camera.matrixWorldInverse);
        const pixels = -.5*height*camera.projectionMatrix.elements[5]/screen.z;
        screen.applyMatrix4(camera.projectionMatrix);
        const dx = (picture?.x ?? .5*width)-.5*(1+screen.x)*width;
        const dy = .5*(1-screen.y)*height-(picture?.y ?? (tall ? .32 : .54)*height);
        const w = picture?.width || (tall ? min(width*.48,height*.28) : min(width*.21,height*.31));
        const h = picture?.height || w;
        const edge = .5/max(Math.abs(dx)/w, Math.abs(dy)/h, .5);
        const gap = Math.hypot(dx,dy)*(1-edge)/pixels;
        const size = max(.71,min(1.08,gap/1.06));
        const extension = max(.105,min(tall ? 1.08 : .64,gap-.7*size-.079));
        const angle = Math.atan2(dy,-side*dx)-.097-.69*(1-amount);
        pivot.quaternion.copy(camera.quaternion);
        pivot.rotateX(-PI/2);
        pivot.rotateY(side*angle);
        pivot.scale.set(-side,1,1);
        const wrist = .107+(extension-.107)*amount*(.94+.06*sin(t*8.4));
        arm.scale.set(wrist,size,size);
        hand.position.x = wrist;
        hand.scale.setScalar(size*(.78+.22*amount));
        hand.rotation.x = .088*sin(t*6)-.12;
    };
}

function actor(tag, side, scene, model) {
    const root = new THREE.Group();
    scene.add(root);
    const body = model(tag+'Skin',root,[0,0,0]);
    const tongue = model(tag+'Tongue',body,[0,-.67,.787]);
    const fangs = model(tag+'Fangs',body,[0,0,0]);
    const bow = tag==='pink' ? model('bow',body,[.579,-.484,2.419]) : null;
    const pairs = directions.map(s=>{
        const eye=model(tag+'Eye'+s,body,[.383*s,-.747,1.803]);
        const iris=new THREE.Group();
        eye.add(iris);
        model(tag+'Iris'+s,iris,[0,-.236,0]);
        const brow=model(tag+'Brow'+s,body,[.184*s,-.758,2.206]);
        const lid=model(tag+'Lid'+s,body,[.383*s,-.747,1.803]);
        const arm=model(tag+'Arm'+s,body,[.968*s,-.11,1.053]);
        const foot=model(tag+'Foot'+s,root,[.492*s,-.06,.155]);
        return {s,eye,iris,lid,brow,arm,foot};
    });
    const marker = new THREE.Vector3(0,-.96,.978);
    const point = pointingArm(tag,side,scene,model);
    const gender = side<0?'masculine':'feminine';
    const biteTimes = [.112,.290,.573];
    let previousPhase, start, lastTime=0, focus=0;
    function animate(now,state,tall,reduced,camera,width,height) {
        const t = reduced ? 0 : now/1000;
        const active = state.gender===gender;
        const lowering = state.phase==='store' && (previousPhase==='present-voice' || previousPhase==='store');
        const phase = active || lowering || state.phase==='won' ? state.phase : 'idle';
        if (previousPhase!==phase) {
            if (phase!=='present-voice' || previousPhase!=='present') start=t;
            previousPhase=phase;
        }
        const dt = max(0,t-start);
        const play = !reduced;
        const blink = play ? clamp(1-11*Math.abs((t+(side<0 ? .87 : 2.45))%4.22-2.1)) : 0;
        const breath = sin(t*2.43+side);
        const rocking = sin(t*1.69+side);
        const eating = phase==='eating' ? ease(dt/.25) : 0;
        // Follow the two sharp apple snaps and the softer final chew on the audio clock.
        let bite = 0;
        if (phase==='chew') {
            const seconds = state.voiceTime ?? dt;
            for (const beat of biteTimes) {
                const gap = (seconds-beat)/(beat===.573 ? .091 : .078);
                bite = max(bite, exp(-gap*gap));
            }
        }
        const wrong = phase==='spit';
        const won = phase==='won' && play;
        const jump = won ? (t*1.31+side*.17)%1 : 0;
        const hop = .405*jump*(1-jump)*4;
        const presenting = phase==='present' || phase==='present-voice';
        const eager = presenting ? (play ? ease(dt/.26) : 1) : lowering && play ? 1-ease(dt/.23) : 0;
        const voicing = phase==='voice' || phase==='present-voice';
        let pulse = 0;
        if (voicing && play) {
            // One sustained vowel. Open once and ease shut as the recording fades.
            const seconds = state.voiceTime || 0;
            const duration = Number.isFinite(state.voiceDuration) ? state.voiceDuration : .85;
            pulse = ease((seconds-(side<0 ? .01 : .05))/.13) * ease((duration-seconds-.055)/.20);
        }
        focus += ((state.hover===gender ? 1:0)-focus)*min(1,(t-lastTime)*9);
        lastTime=t;
        let flex = .2+.075*breath-.18*max(eating,focus);
        if (voicing) flex = .92-.91*pulse;
        if (phase==='present') flex = .05;
        if (state.phase==='intro') flex = .19;
        if (wrong) flex = .73+.21*cos(dt*15);
        if (phase==='chew') flex = bite;
        if (!play) flex = .04;
        body.material.uniforms.flex.value=flex;
        const roundness = side<0 ? pulse : 0;
        body.material.uniforms.roundness.value=roundness;
        tongue.position.set(0,-.612-.04*flex,.7+.4*flex);
        tongue.visible = flex<.66;
        tongue.scale.set((1-.42*flex)*(1-.48*roundness),1-.34*flex,1-.82*flex);
        fangs.scale.x = 1-.48*roundness;
        fangs.position.y = .02*roundness;
        fangs.scale.z = 1-.84*ease((flex-.2)/.8);
        fangs.position.z = 1.26*(1-fangs.scale.z)-.095*roundness;
        const lively = focus+.6*eating;
        root.position.z=hop;
        body.position.z=.018*breath+.064*pulse+.026*lively+eager*(.055+.044*sin(t*8.4));
        body.position.y=-.073*lively-.098*eager;
        body.rotation.set(.048*pulse+.08*lively-.047*bite-.046*hop-(tall ? .173 : .021)*eager,
            side*(.019*rocking+.09*eager)+.03*hop,wrong ? .125*sin(dt*33) : .022*rocking-side*.143*eager);
        body.scale.set(1-.014*breath-.024*pulse+.025*bite,1+.017*breath,1+.018*breath+.024*pulse-.029*bite);
        for(const {s,eye,iris,lid,brow,arm,foot} of pairs) {
            const squint = max(blink,wrong && play ? .89:0,.57*bite,.15*pulse);
            lid.visible = squint>.39;
            eye.visible = !lid.visible;
            eye.scale.z=1-.44*squint;
            eye.scale.y=1-.19*squint;
            // Swivel both eyes towards the offered picture, then track it down
            // as it reaches the lip. Keep pupils set into the eye spheres.
            const track = phase==='eating' ? sin(PI*clamp(dt/.41)) : 0;
            iris.rotation.z=-s*(.057+.047*eating)-side*(.051+focus*.044+.143*track+(tall ? .11 : .308)*eager)+.017*rocking;
            iris.rotation.x=(tall ? -.104 : .021)-.024*breath+.17*eating+(tall ? -.264 : .082)*eager;
            brow.position.z=2.207+.017*breath+.057*max(lively,pulse,eager)-.054*(wrong?1:0);
            brow.rotation.y=s*(wrong?-.38:.043*rocking);
            arm.visible = !eager || s===side;
            arm.rotation.y=-s*(.07*breath+.42*pulse+.5*lively+hop*1.14+eager*(.52+.18*sin(8.4*t)));
            arm.rotation.x=-.15*rocking-.36*pulse-.28*lively-1.1*hop;
            arm.rotation.z=s*(.03*rocking-.124*bite+.20*hop);
            foot.rotation.z=s*(.115+.1*hop);
            foot.rotation.x=s*hop*.62;
        }
        if (bow) bow.rotation.y=.38+.049*breath+.104*pulse;
        point(body,state.picture,camera,width,height,tall,eager,t);
        return hop;
    }
    return {root,body,gender,side,marker,animate};
}

export async function createScene(canvas,{assets,signal,reduced=false}) {
    const url=assets+'media/hungry-monsters/meadow.bin'+new URL(import.meta.url).search;
    const response=await fetch(url,{signal});
    if (!response.ok) throw Error('meadow.bin');
    const bank=meshes(await response.arrayBuffer());
    signal?.throwIfAborted?.();
    const renderer=new THREE.WebGLRenderer({canvas,antialias:true,alpha:false,powerPreference:'low-power'});
    const scene=new THREE.Scene();
    const camera=new THREE.PerspectiveCamera(25,1,.1,110);
    camera.up.set(0,0,1);
    const materials=[];
    const distance={value:15};
    function material(flex) {
        const mat=new THREE.ShaderMaterial({
            defines:flex?{JAW:1}:{},uniforms:{farPlane:distance,flex:{value:0},roundness:{value:0}},
            vertexShader:vertex,fragmentShader:fragment,side:THREE.DoubleSide
        });
        materials.push(mat);
        return mat;
    }
    const common=material(false);
    function model(name,parent,coords,size=1) {
        const mesh=new THREE.Mesh(bank[name],bank[name].attributes.closed?material(true):common);
        mesh.position.set(...coords);
        if (Array.isArray(size)) mesh.scale.set(...size);
        else mesh.scale.setScalar(size);
        parent.add(mesh);
        return mesh;
    }
    const meadow=makeMeadow(scene,model,bank,materials);
    const actors=[actor('blue',-1,scene,model),actor('pink',1,scene,model)];
    const boxes={masculine:{},feminine:{}};
    const point=new THREE.Vector3();
    let width,height,tall,scale,lastPose;
    function resize() {
        lastPose=null;
        width=max(1,canvas.clientWidth);
        height=max(1,canvas.clientHeight);
        const ratio=min(2,window.devicePixelRatio||1,Math.sqrt(1450000/(width*height)));
        renderer.setPixelRatio(ratio);
        renderer.setSize(width,height,false);
        tall=width<=1.1*height;
        const targetY = tall ? .706 : .54;
        scale=tall ? min(width*.482,height*.399) : min(width*.365,height*.58);
        const pixels=scale/3.02;
        const spread=tall ? min(width*.252,scale*.61)/pixels : min(width*.295,scale*.913)/pixels;
        const d=distance.value=max(13,height*.94/pixels);
        const pitch = tall ? .18 : .173;
        camera.position.set(0,-d*cos(pitch),1.45+d*sin(pitch));
        camera.lookAt(0,0,1.45);
        camera.fov=360/PI*Math.atan(.5*height/pixels/d);
        camera.setViewOffset(width,height,0,height*(.5-targetY),width,height);
        camera.updateProjectionMatrix();
        camera.updateMatrixWorld();
        meadow.field.spread.value=spread;
        for(const {root,side} of actors) {
            root.position.x=side*spread;
            root.rotation.z=-side*(Math.atan(spread/d)+.046);
        }
    }
    function render(time,state) {
        if (!width) resize();
        if (reduced) {
            const pose=width+'x'+height+'/'+state.phase+'/'+state.gender;
            if (pose===lastPose) return;
            lastPose=pose;
        }
        meadow.animate(reduced ? 0:time*.001);
        for(const actor of actors) {
            const {side,gender,root,body,marker}=actor;
            const hop=actor.animate(time,state,tall,reduced,camera,width,height);
            meadow.field.leap.value[side<0?'x':'y']=hop;
            root.updateMatrixWorld();
            point.set(0,0,1.45).applyMatrix4(root.matrixWorld).project(camera);
            const bounds=boxes[gender];
            bounds.left=(1+point.x)*width*.5-scale*.491;
            bounds.top=(1-point.y)*height*.5-scale*.49;
            bounds.width=scale*.982;
            bounds.height=scale*.999;
            point.copy(marker).applyMatrix4(body.matrixWorld).project(camera);
            bounds.mouthX=(1+point.x)*width*.5;
            bounds.mouthY=(1-point.y)*height*.5;
        }
        renderer.render(scene,camera);
    }
    return {
        resize, render, bounds:gender=>boxes[gender],
        dispose() {
            for(const geo of Object.values(bank)) geo.dispose();
            for(const mat of materials) mat.dispose();
            meadow.texture.dispose();
            renderer.dispose();
        }
    };
}
