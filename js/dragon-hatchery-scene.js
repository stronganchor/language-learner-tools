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
    const [count, parts, motion] = JSON.parse(new TextDecoder().decode(new Uint8Array(bytes,4,length)));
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
            if (name==='shell') {
                rig.shell = new THREE.Group();
                parent.add(rig.shell);
            } else if (name==='body' || part[3]) {
                rig[name] = mesh(name,rig[part[3]] || parent,k);
            } else continue;
            // Blender XYZ uses the opposite multiplication order to Three.js.
            rig[name].rotation.order = 'ZYX';
        }
        return rig;
    }
    return {mesh,dragon,motion,dispose:()=>geometries.forEach(geo=>geo.dispose())};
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

// Each loop is a pair of Blender frame numbers. In between are the
// one-shot crack, peek, hatch and take-off actions. Blend out of whatever
// idle pose was on screen when a learner answered, without resetting time.
function animate(rig, motion) {
    const {fps,loops} = motion;
    const tracks = motion.tracks.map(([name,property,axis,start,samples]) => {
        const vector = rig[name][property];
        function at(frame) {
            // The seamless shell is swapped for the six fitted pieces on
            // a single Blender frame. Never interpolate their visibility.
            if (axis==='*' && (name==='whole' || name==='cap' || name.startsWith('cup')) && frame<54) {
                frame = Math.floor(frame);
            }
            const x = max(0,min(samples.length-1,frame-start));
            const i = Math.floor(x);
            return samples[i]+(x-i)*(samples[Math.ceil(x)]-samples[i]);
        }
        return (frame,other,weight) => {
            const value = weight ? at(frame)*(1-weight)+at(other)*weight : at(frame);
            if (axis==='*') {
                rig[name].visible = value>.001;
                vector.setScalar(value);
            } else vector[axis] = value;
        };
    });
    function loop(stage,time) {
        const [first,last] = loops[stage];
        return first+time*fps%(last-first);
    }
    return (stage,age,time,still) => {
        let frame = loops[stage][0], other, weight=0;
        if (!still) {
            const from = stage ? loops[stage-1][1] : frame;
            const elapsed = age*fps;
            if (stage && elapsed < frame-from) {
                frame = from+elapsed;
                if (elapsed<4) {
                    other = loop(stage-1,time);
                    weight = 1-smooth(elapsed/4);
                } else if (loops[stage][0]-frame<4) {
                    other = loop(stage,time);
                    weight = smooth(1-(loops[stage][0]-frame)/4);
                }
            } else frame = loop(stage,time);
        }
        for (const apply of tracks) apply(frame,other,weight);
    };
}

function nest(lib,scene,k) {
    const root = new THREE.Group();
    scene.add(root);
    const base = lib.mesh('island',root);
    const rig = lib.dragon(root,k);
    const play = animate(rig,lib.motion);
    const shards = Array.from({length:11},(_,i)=>{
        const m = lib.mesh(i%2 ? 'spark' : 'shard',root,k);
        m.castShadow = false;
        return m;
    });
    return {root,base,rig,shards,play};
}

function pose(slot,egg,k,t,flight,still) {
    const {root,base,rig,shards,play} = slot;
    const stage = flight>0 ? 4 : egg.hits;
    const age = flight>0 ? flight : egg.age;
    const time = t+.417*k;
    const flying = smooth((flight-.21)/1.28);
    play(stage,age,time,still);
    if (!still) {
        // Introductions and mistakes move only the relevant nest. During
        // recall the idle phases are independent of the requested word.
        if (egg.intro) rig.shell.rotation.y += .094*sin(4*PI*time);
        if (egg.missed) root.position.x += root.scale.x*.07*sin(8*PI*time);
    }
    base.visible = flying<1;
    base.position.z = -flying*3.45;
    // Short bursts coincide with the first knock, cap lift and shell break.
    const p = (age-.18)/.82;
    shards.forEach((m,i)=>{
        m.visible = stage>0 && stage<4 && p>=0 && p<1 && !still;
        if (!m.visible) return;
        const a = 2*PI*i/shards.length;
        const radius = .43+p*1.23;
        m.position.set(radius*cos(a),radius*.69*sin(a)-.39,.92+(.75+.25*sin(a*3))*4.3*p-3.72*p*p);
        m.scale.setScalar((i%2 ? .117 : .87)*(1-p*p));
        m.rotation.set(p*4,a+p*5,p*3);
    });
    root.rotation.x = .146-.12*flying;
}

export function createScene(canvas,bytes,transparent=false,backdrop=null) {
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
    // Keep one WebGL context. Copy the distant valley behind the HTML
    // pictures, then render the transparent nests and dragons above them.
    const landscape = backdrop?.getContext('2d');
    horizon.visible = !transparent && !backdrop;
    // After a WebGL resize WebKit can present the intermediate sky over
    // the cards instead of the final dragons. Keep a single bounded square
    // buffer there. Both layers fill the viewport and the camera corrects
    // the proportions for every orientation, as it does for a change of DPR.
    const stableBuffer = landscape && navigator.vendor === 'Apple Computer, Inc.';
    let viewWidth, viewHeight, lastSky = -Infinity, lastRise;
    const slots = palettes.map((_,k)=>nest(lib,scene,k));
    function draw(width,height,items,t,flight,still=false) {
        const resized = viewWidth!==width || viewHeight!==height;
        if (resized) {
            if (!stableBuffer) renderer.setSize(width,height,false);
            else if (!viewWidth) {
                const side = min(1024,max(width,height));
                renderer.setSize(side,side,false);
            }
            viewWidth = width;
            viewHeight = height;
            camera.aspect = width/height;
            camera.updateProjectionMatrix();
        }
        const rise = smooth(flight/1.9);
        // The clouds drift slowly, but take-off needs a fresh sky each frame.
        if (landscape && (resized || t-lastSky >= .125 || rise!==lastRise)) {
            if (backdrop.width!==canvas.width || backdrop.height!==canvas.height) {
                backdrop.width = canvas.width;
                backdrop.height = canvas.height;
            }
            sky(t,rise);
            horizon.visible = true;
            for (const slot of slots) slot.root.visible = false;
            renderer.render(scene,camera);
            landscape.globalCompositeOperation = 'copy';
            landscape.drawImage(canvas,0,0);
            horizon.visible = false;
            lastSky = t;
            lastRise = rise;
        } else if (horizon.visible) sky(t,rise);
        slots.forEach((slot,i)=>{
            const {root} = slot;
            const item = items[i];
            root.visible = !!item;
            if (!item) return;
            const lag = max(0,flight-.16*i);
            const fly = smooth((lag-.2)/1.3);
            const scale = item.width*span/3.35;
            const yaw = (item.x-.5)*camera.aspect;
            const wobble = still ? 0 : .031*sin(t*PI*(fly ? 2 : 1)+i*1.13);
            root.position.set(yaw*span, -1.53*fly, (.5-item.y)*span+scale*(wobble-.791)+item.lift*span*fly);
            if (fly && !still) {
                const swoop = sin(PI*clamp((lag-.21)/1.89));
                root.position.y -= 1.6*swoop;
                root.position.x += scale*(i%2 ? -1 : 1)*(.19*swoop+.07*fly*sin(t*2*PI+i));
            }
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
