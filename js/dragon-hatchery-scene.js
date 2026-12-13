/* The Blender file uses Z up, the hatchlings face -Y. Keep those coordinates
 * through the whole joint hierarchy. Only the camera changes between devices. */
import * as THREE from './vendor/three-0.180.0.module.js';

const {PI, sin, cos, max, min} = Math;
const clamp = n => max(0,min(1,n));
const smooth = n => (n=clamp(n), n*n*(3-2*n));
const palettes = [
    [0x19d4a8,0x048589,0xa8ffe3,0x078681,0xffed9f],
    [0xba70fa,0x6931b7,0xffb8f4,0x893abe,0xffeeb0],
    [0xff8728,0xa13f2b,0xffdfa2,0xe24a32,0xfff2a8],
    [0x4fb9ff,0x3656bb,0xaceefe,0x2570d9,0xfff1af]
].map(row => row.map(value => new THREE.Color(value)));

// Reuse one set of signed positions, normals and indices. Recolour the marked
// surfaces once per dragon, leaving its eyes, horns and environment unchanged.
function library(bytes, material) {
    const view = new DataView(bytes);
    const length = view.getUint32(0,true);
    const [count, parts] = JSON.parse(new TextDecoder().decode(new Uint8Array(bytes,4,length)));
    const xyz = new Float32Array(count*3), normals = new Int8Array(count*3);
    const paint = palettes.map(() => new Uint8Array(count*3));
    const tint = new THREE.Color();
    let offset = 4 + length;
    for (let i=0;i<count;i++,offset+=13) {
        for (let j=0;j<3;j++) {
            xyz[i*3+j] = view.getInt16(offset+2*j,true)/8192;
            normals[i*3+j] = view.getInt8(offset+6+j);
        }
        const slot = view.getUint8(offset+12);
        tint.setRGB(view.getUint8(offset+9)/255, view.getUint8(offset+10)/255, view.getUint8(offset+11)/255, THREE.SRGBColorSpace);
        paint.forEach((colors,k) => {
            const color = slot ? palettes[k][slot-1] : tint;
            colors[i*3] = Math.round(255*color.r);
            colors[i*3+1] = Math.round(255*color.g);
            colors[i*3+2] = Math.round(255*color.b);
        });
    }
    const index = new THREE.BufferAttribute(new Uint16Array(bytes.slice(offset)),1);
    const position = new THREE.BufferAttribute(xyz,3);
    const normal = new THREE.BufferAttribute(normals,3,true);
    const colors = paint.map(row => new THREE.BufferAttribute(row,3,true));
    const geometries = new Map();
    function mesh(name, parent, k=0) {
        const [start,size,pivot] = parts[name];
        const key = name+k;
        if (!geometries.has(key)) {
            const geo = new THREE.BufferGeometry();
            geo.setAttribute('position',position);
            geo.setAttribute('normal',normal);
            geo.setAttribute('color',colors[k]);
            geo.setIndex(index);
            geo.setDrawRange(start,size);
            geometries.set(key,geo);
        }
        const item = new THREE.Mesh(geometries.get(key),material);
        item.position.fromArray(pivot);
        item.castShadow = item.receiveShadow = true;
        parent.add(item);
        return item;
    }
    function dragon(parent,k) {
        const rig = {};
        for (const [name,part] of Object.entries(parts)) {
            if (name==='body' || part[3]) rig[name] = mesh(name,rig[part[3]] || parent,k);
        }
        return rig;
    }
    return {mesh,dragon,dispose:()=>geometries.forEach(geo=>geo.dispose())};
}

function valley(lib,group) {
    const props = [];
    function add(key,x,y,z,scale) {
        const item = lib.mesh(key,group);
        item.castShadow = item.receiveShadow = false;
        item.position.set(x,y,z);
        item.scale.setScalar(scale);
        props.push({item,x});
    }
    for (let i=-4;i<=4;i++) {
        add('peak',i*4.1,13,-5.2,1.94+.8*sin(i*2+1.2));
        add('peak',i*3.8-1.5,10,-5.9,2.25+.7*cos(i*3));
        add('cloud',i*4.72,8.5,-3.52+.48*sin(i*2),2.19);
        add('cloud',i*3.78+1.8,5,-3.47+.35*cos(i),1.7);
        add('cloud',i*5.1-2.3,13,2.43+.7*cos(i*3),.92+.54*sin(i*3));
    }
    for (const s of [-1,1]) {
        add('cloud',s*6.2,7,-2.14,1.64);
        for (let i=0;i<6;i++) add('fir',s*(3.6+i*.61),4.5,-4.4+.12*i,1.04+.35*cos(i*2));
    }
    return (t,flight) => {
        for (const {item,x} of props) item.position.x = x+.23*sin(.15*t+x);
        group.position.set(.11*sin(t*.29),0,-flight*1.64);
    };
}

function nest(lib,scene,k) {
    const root = new THREE.Group(), base = new THREE.Group();
    scene.add(root);
    root.add(base);
    lib.mesh('island',base);
    const shell = new THREE.Group();
    base.add(shell);
    const cap = lib.mesh('cap',shell,k), cup = lib.mesh('cup',shell,k), whole = lib.mesh('whole',shell,k);
    const rig = lib.dragon(root,k);
    const shards = Array.from({length:11},(_,i)=>{
        const m = lib.mesh(i%2 ? 'spark' : 'shard',root,k);
        m.castShadow = false;
        return m;
    });
    return {root,base,shell,cap,cup,whole,rig,shards};
}

function pose(slot,egg,k,t,flight,still) {
    const {root,base,shell,cap,cup,whole,rig,shards} = slot;
    const stage = egg.hits;
    const age = egg.age;
    const bob = still ? 0 : sin(t*2.9+k*2);
    const flying = smooth(flight/1.25);
    const start = smooth((age-.09)/.41);
    const peek = stage===2 ? start : stage===3 ? 1 : 0;
    const hatch = stage===3 ? smooth(age/.55) : 0;
    const bounce = stage===3 ? sin(PI*clamp(age/.76)) : 0;
    const wiggle = still ? 0 : egg.intro ? sin(t*8)*.09 : egg.missed ? sin(t*24)*.1 : .024*sin(t*1.75+k);
    base.visible = flying<1;
    base.position.z = -flying*3.45;
    shell.rotation.y = wiggle+(stage===1 ? sin(age*29)*.135*max(0,1-age/.7) : 0);
    whole.visible = stage===0;
    cap.visible = stage<2 || (stage===2 && age<.74);
    cup.visible = hatch<1;
    // The cap leaves on a ballistic arc. The cup drops out as the dragon
    // pushes off the nest. This preserves their matching, toothed rims.
    if (stage===2) {
        const p = clamp(age/.74);
        cap.rotation.y = p*3.6;
        cap.position.set(-sin(p*3.6)*1.32+p*.92,p*2,1.32*(1-cos(p*3.6))+2.1*p-4.4*p*p);
        cap.scale.setScalar(1-.94*smooth((p-.41)/.59));
    } else {
        cap.rotation.y=stage===1 ? .042+.019*bob : 0;
        cap.position.set(0,0,stage===1 ? .095+.198*sin(clamp(age/.62)*PI) : 0);
        cap.scale.setScalar(1);
    }
    cup.position.z = -.11*peek-.5*hatch;
    cup.scale.setScalar(1-.79*hatch);
    const dragon = rig.body;
    dragon.visible = peek>0;
    if (dragon.visible) {
        const growth = (.53+.31*peek+.16*hatch)*(1-.08*flying);
        const pulse = still ? 0 : .022*sin(t*3+k);
        const jump = sin(PI*clamp(flight/.85));
        dragon.scale.set(growth,growth,growth*(1+pulse));
        dragon.position.set(0,-.02-.17*bounce,.142+.068*(1-hatch)-.48*(1-peek)+.416*bounce+.26*jump+.065*bob*flying);
        dragon.rotation.set(-.19*flying+.045*bounce,.09*bob*flying,still ? 0 : .13*sin(t*1.35+k)+.15*flying*cos(t*1.9));
        rig.head.rotation.set(-.105-.052*bob+.17*flying,.088*bob,still ? 0 : .118*cos(t*1.58+k));
        rig.jaw.rotation.x = .14+.06*bob+.24*bounce;
        rig.tail.visible = hatch>.63;
        rig.tail.rotation.z = .19*bob;
        const blink = still ? 1 : 1-.955*max(0,1-Math.abs((t+k*.63)%3.94-3.6)/.096);
        for (const s of [-1,1]) {
            rig['eye'+s].scale.z = blink;
            rig['ear'+s].rotation.y = s*(.092*bob-.14*bounce);
            rig['hand'+s].rotation.x = -.17-.063*bob+.36*flying;
            rig['hand'+s].rotation.y = -s*(.07+.32*bounce+.4*flying);
            rig['foot'+s].rotation.x = .05+.83*flying+.33*bounce;
            const wing = rig['wing'+s];
            wing.visible = hatch>0;
            const beat = still ? 0 : sin((flying>0 ? 13 : 6)*t+k);
            wing.rotation.z = s*(1.55*(1-hatch)+.31+.18*beat);
            wing.rotation.y = s*(.11+.096*beat+flying*(.16+.48*beat)-.25*bounce);
        }
    }
    const p = age/.78;
    shards.forEach((m,i)=>{
        m.visible = stage>0 && p<1 && !still;
        if (!m.visible) return;
        const a = 2*PI*i/shards.length;
        const radius = .43+p*1.23;
        m.position.set(radius*cos(a),radius*.69*sin(a)-.39,.92+(.75+.25*sin(a*3))*4.3*p-3.72*p*p);
        m.scale.setScalar((i%2 ? .117 : .87)*(1-p*p));
        m.rotation.set(p*4,a+p*5,p*3);
    });
    root.rotation.x = .146-.12*flying;
}

export function createScene(canvas,bytes,transparent=false) {
    const gl = canvas.getContext('webgl2',{alpha:true,antialias:true,powerPreference:'low-power'});
    if (!gl) throw Error('webgl2');
    const renderer = new THREE.WebGLRenderer({canvas,context:gl,alpha:true,antialias:true});
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFShadowMap;
    const scene = new THREE.Scene();
    scene.fog = new THREE.Fog(0xfff4dc,22.1,39);
    const camera = new THREE.PerspectiveCamera(17,1,.5,70);
    camera.position.set(0,-20,0);
    camera.up.set(0,0,1);
    camera.lookAt(0,0,0);
    const span = 40*Math.tan(17*PI/360);
    const sun = new THREE.DirectionalLight(0xffedce,2.79);
    sun.position.set(-5,-7,10);
    sun.castShadow = true;
    sun.shadow.mapSize.set(1024,1024);
    Object.assign(sun.shadow.camera,{left:-8,right:8,bottom:-6,top:6,near:1,far:26});
    sun.shadow.camera.updateProjectionMatrix();
    sun.shadow.normalBias=.011;
    sun.shadow.bias=-.00034;
    sun.shadow.radius=2.1;
    const edge = new THREE.DirectionalLight(0xffebca,2.35);
    edge.position.set(4,4,5);
    scene.add(sun,edge,new THREE.HemisphereLight(0xfffbef,0xd3d9ff,1.77));
    const material = new THREE.MeshPhongMaterial({
        vertexColors:true,side:THREE.DoubleSide,specular:0x505055,shininess:36
    });
    const lib = library(bytes,material);
    const horizon = new THREE.Group();
    scene.add(horizon);
    const sky = valley(lib,horizon);
    horizon.visible=!transparent;
    const slots = palettes.map((_,k)=>nest(lib,scene,k));
    function draw(width,height,items,t,flight,still=false) {
        if (canvas.width!==width || canvas.height!==height) {
            renderer.setSize(width,height,false);
            camera.aspect = width/height;
            camera.updateProjectionMatrix();
        }
        sky(t,smooth(flight/1.9));
        slots.forEach((slot,i)=>{
            const {root} = slot;
            const item = items[i];
            root.visible = !!item;
            if (!item) return;
            const lag = max(0,flight-.108*i);
            const fly = smooth(lag/1.25);
            const scale = item.width*span/3.35;
            const yaw = (item.x-.5)*camera.aspect;
            const wobble = still ? 0 : .031*sin(t*1.96+i*1.13);
            root.position.set(yaw*span, -1.53*fly, (.5-item.y)*span+scale*(wobble-.791)+item.lift*span*fly);
            root.scale.setScalar(scale);
            root.rotation.z=-yaw*.248+.061*sin(i*2.74);
            pose(slot,item,i,t,lag,still);
        });
        renderer.render(scene,camera);
    }
    function dispose() {
        lib.dispose();
        material.dispose();
        sun.shadow.dispose();
        renderer.dispose();
        if (!gl.isContextLost()) renderer.forceContextLoss();
    }
    // Software renderers can spend most of the frame drawing the same
    // geometry into the shadow buffer. Retain direct and ambient lighting.
    function reduceLoad() {
        renderer.shadowMap.enabled = false;
        sun.castShadow = false;
        material.needsUpdate = true;
    }
    return {draw,dispose,reduceLoad};
}
