import * as T from './vendor/three-0.180.0.module.js';
import { makeToy } from './do-what-i-say-toys.js';
const { sin, cos, PI, min, max } = Math;
const clamp = t => max(0, min(1, t));
const ease = t => (t = clamp(t), t*t*(3-2*t));
const v = (x=0,y=0,z=0) => new T.Vector3(x,y,z);
const sides = [-1,1];
// Ev Eşyası, frame 1. One draw per articulated piece, with Blender's
// shape keys retained for speech, pointing and gripping.
async function unpack(file) {
    const res = await fetch(file);
    if (!res.ok) throw Error('Scene '+res.status);
    const raw = await res.arrayBuffer();
    const bytes = new Uint8Array(raw)[0] === 31
        ? await new Response(new Blob([raw]).stream().pipeThrough(new DecompressionStream('gzip'))).arrayBuffer() : raw;
    const size = new DataView(bytes).getUint32(0,true);
    const header = JSON.parse(new TextDecoder().decode(new Uint8Array(bytes,4,size)));
    let at = size+4;
    const bank = {};
    function take(type,n) {
        const start = at;
        at += n*type.BYTES_PER_ELEMENT;
        return new type(bytes.slice(start,at));
    }
    function attr(a,fn) {
        return new T.BufferAttribute(Float32Array.from(a,fn),3);
    }
    for (const [key,[n,count,poses]] of Object.entries(header)) {
        const geo = bank[key] = new T.BufferGeometry();
        for (let i=0;i<=poses;i++) {
            const p = attr(take(Int16Array,n*3),x=>x/4096);
            const normal = attr(take(Int8Array,n*3),x=>x/127);
            if (!i) {
                geo.setAttribute('position',p);
                geo.setAttribute('normal',normal);
            } else {
                (geo.morphAttributes.position ||= []).push(p);
                (geo.morphAttributes.normal ||= []).push(normal);
            }
        }
        geo.setAttribute('color',attr(take(Uint8Array,n*3),x=>(x/255)**2));
        geo.setIndex(new T.BufferAttribute(take(n<65536?Uint16Array:Uint32Array,count),1));
    }
    return bank;
}
function texture(w,h,draw) {
    const c=document.createElement('canvas');
    c.width=w; c.height=h;
    draw(c.getContext('2d'),w,h);
    const tex=new T.CanvasTexture(c);
    tex.colorSpace=T.SRGBColorSpace;
    tex.anisotropy=4;
    return tex;
}
function outdoors(c,w,h) {
    const sky=c.createLinearGradient(0,0,0,h);
    sky.addColorStop(0,'#78cbe4'); sky.addColorStop(.58,'#fdf3cc');
    c.fillStyle=sky; c.fillRect(0,0,w,h);
    for (let i=0;i<15;i++) {
        c.fillStyle='#fffcf1c0'; c.beginPath();
        c.ellipse(50+i*39,110+sin(i*1.76)*48,47,13,0,0,PI*2); c.fill();
    }
    for (let [i,color] of ['#84abb1','#578f96','#79a57c','#afc066','#779a46'].entries()) {
        c.fillStyle=color; c.beginPath(); c.moveTo(0,h);
        for (let x=0;x<=w;x++) c.lineTo(x,h*(.38+i*.107)+sin(x*.015+i*2)*32+cos(x*.022)*18);
        c.lineTo(w,h); c.fill();
    }
    for (let j=0;j<16;j++) {
        const x=(j*71)%w,y=h*(.67+.13*sin(j*27));
        c.fillStyle='#866039';c.fillRect(x-4,y,8,64);
        c.fillStyle=['#327567','#407d52','#69984d'][j%3];
        c.beginPath();c.ellipse(x,y,14+(j%4)*6,54+(j%3)*9,0,0,PI*2);c.fill();
    }
}
function oak(c,w,h) {
    const a=c.createLinearGradient(0,0,0,h);
    a.addColorStop(0,'#ffe2a7');a.addColorStop(.43,'#f0ba76');a.addColorStop(1,'#c27a40');
    c.fillStyle=a;c.fillRect(0,0,w,h);
    for (let i=0;i<470;i++) {
        const y=(i*53)%h;
        c.beginPath();c.moveTo(0,y);
        c.bezierCurveTo(390,y+16*cos(i*.07),600,y+12*sin(i*.3),w,y+5*sin(i));
        c.strokeStyle=['#8a3f1210','#ffefcd1c','#ab4e130d'][i%3];
        c.lineWidth=.8+i%4;c.stroke();
    }
    for (const y of [12,h-32]) {
        c.fillStyle='#83412c';c.fillRect(0,y,w,17);
        c.fillStyle='#fccb79';
        for(let j=0;j<w;j+=24) {
            c.save();c.translate(j,y+8);c.rotate(PI/4);c.fillRect(-5,-5,10,10);c.restore();
        }
    }
}
export async function createScene(canvas, file) {
    const bank=await unpack(file);
    const renderer=new T.WebGLRenderer({canvas, antialias:true, alpha:false, powerPreference:'low-power'});
    const world=new T.Scene(), camera=new T.PerspectiveCamera(52,1,.035,42);
    world.background=new T.Color(0xffe5b9);
    const hemi=new T.HemisphereLight(0xfff7ef,0xffd2ac,1.58);
    const main=new T.DirectionalLight(0xfff2de,1.86);
    main.position.set(-4,6,4);
    const rim=new T.DirectionalLight(0xe4f3ff,1.44);
    rim.position.set(4,3,-4);
    const fill=new T.DirectionalLight(0xfffdfb,.62);
    fill.position.set(2,2,5);
    world.add(hemi,main,rim,fill);
    const painted=new T.MeshStandardMaterial({vertexColors:true,roughness:.69,side:T.DoubleSide});
    function add(parent,o,x,y,z,scale=1) {
        parent.add(o);o.position.set(x||0,y||0,z||0);o.scale.setScalar(scale);return o;
    }
    const group=(p,...args)=>add(p,new T.Group(),...args);
    const model=(p,id,...args)=>add(p,new T.Mesh(bank[id],painted),...args);
    const mat=color=>color?.isMaterial?color:new T.MeshStandardMaterial({color});
    const shape=(p,geo,color,...args)=>add(p,new T.Mesh(geo,mat(color)),...args);
    const block=(p,w,h,d,col,...args)=>shape(p,new T.BoxGeometry(w,h,d),col,...args);
    const sheet=(p,w,h,col,...args)=>shape(p,new T.PlaneGeometry(w,h),col,...args);
    function oval(p,w,h,d,col,...args) {
        const o=shape(p,new T.SphereGeometry(1,32,20),col,...args);o.scale.set(w,h,d);return o;
    }
    const soft=texture(128,128,c=>{
        const g=c.createRadialGradient(64,64,0,64,64,64);
        g.addColorStop(0,'#fff');g.addColorStop(.45,'#ffffff95');g.addColorStop(1,'#ffffff00');
        c.fillStyle=g;c.fillRect(0,0,128,128);
    });
    function shadow(p,x,y,z,w,d,opacity=.44) {
        const o=sheet(p,w,d,new T.MeshBasicMaterial({map:soft,color:0x4e2012,transparent:true,opacity,depthWrite:false}),x,y,z);
        o.rotation.x=-PI/2;return o;
    }
    const vista=new T.MeshBasicMaterial({map:texture(512,640,outdoors)});
    function wallShadow(p,x,y,z,w,h,opacity) {
        return sheet(p,w,h,new T.MeshBasicMaterial({map:soft,color:0x421d0f,transparent:true,opacity,depthWrite:false}),x,y,z);
    }
    const back=group(world,0,0,-4.65);
    const plaster=texture(512,384,(c,w,h)=>{
        const sky=c.createLinearGradient(0,0,0,h);
        for(const [stop,color] of [[0,'#916046'],[.29,'#dca673'],[.36,'#a36642'],[.42,'#f6d3a0'],[.68,'#ffebce'],[.81,'#e5ba86'],[1,'#ad7452']])sky.addColorStop(stop,color);
        c.fillStyle=sky;c.fillRect(0,0,w,h);
        for(let i=0;i<9700;i++) {
            c.fillStyle=i%2?'#f4dbb411':'#aa6c4411';
            c.fillRect((i*47)%w,(i*59+12*sin(i))%h,1.8,2);
        }
    });
    block(back,36,12,.15,new T.MeshStandardMaterial({map:plaster}),0,4,-.18);
    block(back,36,1.62,.12,0x467777,0,.81,-.06);
    for(let i=-25;i<=25;i++) block(back,.018,1.56,.02,0x2b5350,i*.37,.8,0);
    for (const [y,h,c] of [[.1,.2,0x773c26],[1.58,.1,0xc4824b],[1.67,.055,0x80513a],[5.98,.11,0xb37339],[6.17,.29,0x7c4629],[6.34,.07,0xebb668]]) {
        block(back,36,h,.22,c,0,y,0);
    }
    block(world,36,.2,19,0xc18755,0,6.58,3.9);
    for(let j=0;j<10;j++)block(world,36,.16,.18,0x97522b,0,6.39,-4+j*1.29);
    for(const x of [-8.1,-1.39,1.4,8.1]) {
        block(back,.18,6,.28,0x904c2c,x,3,0);
        for(const y of [.28,5.66]) block(back,.27,.11,.33,0xc68345,x,y,.08);
    }
    const timber=new T.MeshStandardMaterial({map:texture(1024,512,oak)});
    for(let i=0;i<18;i++) block(world,32,.08,.833,i%2?0xb96b41:0xd5844f,0,-.041,-5+i*.84);
    const rug=model(world,'carpet',0,.01,-.89);rug.scale.set(1.25,1,1.1);
    for (const x of [-6.49,6.49]) {
        sheet(back,3.18,2.42,vista,x,3.62,.16);
        model(back,'window',x,2.38,.24,.91);
        model(back,'curtains',x,2.38,.24,.91);
        model(back,'bench',x,.03,1,1.38);
    }
    const teacher=group(world,0,.035,-1.88);
    const body=model(teacher,'body');
    const givingArm=model(teacher,'arm');
    const head=group(teacher,0,4.04,.042);
    model(head,'face');
    const mouth=model(head,'mouth');
    const lashes=model(head,'lashes');
    const eyes=sides.map(s=>{
        const socket=group(head,s*.181,.476,.346);
        socket.rotation.y=s*.244;
        oval(socket,.11,.069,.046,0xfff9ed);
        const iris=group(socket,-s*.008,-.005,.036);
        oval(iris,.065,.064,.014,0x361f1b);
        oval(iris,.055,.055,.013,0x87502a,0,0,.004);
        oval(iris,.041,.042,.012,0x210e19,0,.005,.009);
        const white=new T.MeshBasicMaterial({color:0xfffef5});
        oval(iris,.014,.014,.005,white,-.017,.022,.022);
        oval(iris,.006,.006,.004,white,.021,-.014,.021);
        return socket;
    });
    shadow(world,0,.045,-1.85,3.18,1.63,.66);
    shadow(world,0,.046,-2.15,2.53,.97,.6);
    const entrance=group(back,-3.15,.03,.3,.91);
    wallShadow(entrance,.07,2.85,-.14,5.47,8.72,.42);
    const leaf=model(entrance,'door',-1.352,0,0);
    model(entrance,'doorcase');
    sheet(entrance,2.71,5.68,vista,0,2.89,-.07);
    const chest=group(back,3.14,.02,1.12);
    chest.scale.set(.95,1.55,1.02);
    model(chest,'cabinet');
    const west=model(chest,'west',-1.56,.634,.53);
    const east=model(chest,'east',1.56,.634,.53);
    const cabShadow=shadow(back,3.14,.025,1.18,4.2,2.46,.67);
    const ambient=wallShadow(back,3.14,1.18,.148,5.78,6.42,.5);
    const light=group(back,3.14,1.898,1.07,1.44);
    const lamp=model(light,'lamp');
    // Stretch the pull chain while the boy tugs its porcelain end.
    const cord=lamp.geometry.attributes.position;
    const fixed=cord.array.slice(), links=[];
    for(let i=0;i<cord.count;i++) {
        if(cord.getX(i)>.31 && cord.getX(i)<.411 && cord.getY(i)<.819 && cord.getZ(i)>.13 && cord.getZ(i)<.23)
            links.push(i);
    }
    let pull=0;
    const shade=model(light,'shade');
    shade.material=painted.clone();
    const glow=sheet(light,3,3,new T.MeshBasicMaterial({map:soft,color:0xffcc65,blending:T.AdditiveBlending,transparent:true,depthWrite:false}),0,1.1,-.54);
    const bulb=add(light,new T.PointLight(0xffad46,0,4,1.7),0,1.19,-.64);
    shadow(light,0,.01,0,1.17,.88);
    const jug=model(back,'jug',4.14,1.90,1.19,.97);
    const clock=model(back,'clock',3.18,4.43,.22,.85);
    const table=group(world);
    const level=1.91;
    block(table,7,.22,3.42,0x92452d,0,level-.12,1.74);
    sheet(table,7,3.42,timber,0,level,1.74).rotation.x=-PI/2;
    const ids=['bird','lion','cow','ball'];
    const toys=ids.map((id,i)=>{
        const toy=add(table,makeToy(T,id));
        const pad=group(table);
        shape(pad,new T.CylinderGeometry(.5,.503,.019,56),0x99552f);
        shape(pad,new T.CylinderGeometry(.489,.49,.02,56),0xffe2a4,0,.004,0);
        shape(pad,new T.CylinderGeometry(.461,.462,.02,56),0x488580,0,.005,0);
        shape(pad,new T.CylinderGeometry(.437,.438,.02,56),0x326967,0,.006,0);
        const cast=shadow(pad,.015,.021,.01,1,.73,.8);
        return {id,i,toy,pad,cast,base:v(),size:.83};
    });
    // The same continuous hand mesh on each side, with the saffron jersey
    // and ribbed cuff following the line from Emir's elbow to his wrist.
    const arms=sides.map(side=>{
        const sleeve=group(world), palm=group(world);
        const hand=model(palm,'hand');
        hand.scale.x=side;
        const cloth=0xe86725, rib=0xb74515;
        shape(sleeve,new T.CylinderGeometry(.126,.168,1,24),cloth,0,-.605,0);
        for(let j=0;j<8;j++) {
            const r=.106+.009*sin(j/7*PI);
            shape(sleeve,new T.CylinderGeometry(r,r,.017,24),j%2?0xd4571c:rib,0,-.018-j*.015,0);
        }
        oval(sleeve,.135,.09,.135,cloth,0,-.176,0);
        return {sleeve,palm,hand,side};
    });
    function reach(side,at,elbow,grip,point,turn=0,scale=1) {
        const {sleeve,palm,hand}=arms[side>0?1:0];
        palm.visible=sleeve.visible=true;
        palm.scale.setScalar(scale);
        palm.position.copy(at);
        palm.rotation.set(-.03,turn,-side*(.1+point*1.14),'YXZ');
        hand.morphTargetInfluences[0]=point;
        hand.morphTargetInfluences[1]=grip;
        hand.morphTargetInfluences[2]=0;
        sleeve.position.copy(at);
        const line=at.clone().sub(elbow);
        sleeve.scale.set(scale,max(1,line.length()),scale);
        sleeve.quaternion.setFromUnitVectors(v(0,1,0),line.normalize());
    }
    let ratio=1,portrait=false,sw=1,sh=1;
    function resize() {
        sw=canvas.clientWidth;sh=canvas.clientHeight;
        if(!sw||!sh)return;
        ratio=sw/sh;
        portrait=ratio<.94;
        renderer.setPixelRatio(min(2,devicePixelRatio,Math.sqrt(1950000/(sw*sh))));
        renderer.setSize(sw,sh,false);
        camera.aspect=ratio;
    }
    resize();
    function projection(o) {
        const q=o.clone().project(camera);
        return {x:sw*(1+q.x)*.5,y:sh*(1-q.y)*.5};
    }
    function bounds(center,width,height) {
        const p=projection(center);
        const q=projection(center.clone().add(v(width/2,height/2)));
        return {...p,w:max(46,2*Math.abs(p.x-q.x)),h:max(46,2*Math.abs(p.y-q.y))};
    }
    function animateActor(time,voice,look,nod) {
        const blink=1-.97*max(0,1-Math.abs(time%4.26-3.91)*11);
        for(const eye of eyes)eye.scale.y=blink;
        lashes.scale.y=blink;
        lashes.position.y=.476*(1-blink);
        mouth.morphTargetInfluences[0]=voice;
        teacher.rotation.z=.009*sin(time*1.57);
        body.scale.y=1+.0025*sin(time*2.31);
        head.position.y=4.04*body.scale.y;
        head.rotation.set(.055+.009*sin(time*1.9)+.055*nod+.02*voice,look+.025*sin(time*1.27),.033*sin(1.44*time)+.036*voice);
    }
    function render({time,room,voice,state,action,reduced}) {
        const hits={};
        const a=action||{}, t=a.t||0;
        const object=a.id, verb=a.verb;
        const move=ease((t-.25)/.46);
        const lean=ease(t/.31)*(1-ease((t-.74)/.26));
        givingArm.morphTargetInfluences[0]=verb==='give'?ease(t/.52):(state.cow==='given'?1:0);
        const success=sin(PI*ease((t-.57)/.43));
        const narrow=clamp((1.27-ratio)/.39);
        table.visible=!room;
        for (const arm of arms)arm.sleeve.visible=arm.palm.visible=false;
        const compressed=room?clamp((1.29-ratio)/.78):0;
        const dx=3.14-.93*compressed;
        entrance.position.x=-dx;
        clock.position.x=cabShadow.position.x=ambient.position.x=dx;
        jug.position.x=dx+1-.42*compressed;
        jug.scale.setScalar(.97-.39*compressed);
        entrance.scale.set(.91-.35*compressed,.91-.17*compressed,.91-.24*compressed);
        chest.position.x=light.position.x=dx;
        chest.scale.x=.95-.42*compressed;
        light.scale.setScalar(1.44-.16*compressed);
        teacher.position.z=room?-2.27:-1.88;
        teacher.scale.setScalar(room?1-.12*compressed:1);
        const height=3.10;
        let forward=4.4;
        let fov=54;
        let tilt=.066;
        if(room) {
            forward=4.8+1.72*compressed;
            fov=max(46,2*Math.atan(4.97/(ratio*(forward+3.6))*(1-.296*compressed))*180/PI);
            tilt=.045;
        } else if(portrait) {
            tilt=.207;
            fov=max(73,2*Math.atan(.431/ratio)*180/PI);
        } else {
            fov=54+10*narrow;
            tilt=.066+.025*narrow;
        }
        const view=v(0,height,forward);
        camera.fov=fov;camera.updateProjectionMatrix();
        const progress=(id,positive)=>object===id?(verb===positive?move:1-move):Number(!!state[id]);
        const doorOpen=verb==='knock'?0:progress('door','open');
        const cabinetOpen=progress('cupboard','open');
        leaf.rotation.y=doorOpen*1.09;
        west.rotation.y=-cabinetOpen*1.27;east.rotation.y=cabinetOpen*1.27;
        const lit=progress('light','on');
        const drop=object==='light' ? .14*sin(move*PI) : 0;
        if(pull!==drop) {
            for(const i of links) {
                const y=fixed[i*3+1];
                cord.setY(i,y-drop*clamp((.82-y)/.21));
            }
            cord.needsUpdate=true;
            pull=drop;
        }
        shade.material.emissive.setRGB(1,.57,.19).multiplyScalar(lit*1.1);
        glow.material.opacity=.88*lit;
        bulb.intensity=lit*2.12;
        hemi.intensity=1.42+lit*.29;
        main.intensity=1.77+lit*.23;
        world.updateMatrixWorld();
        if(room && action) {
            const knock=verb==='knock';
            const pulse=knock ? .5+.5*cos(PI*6*move) : 0;
            const target=object==='light'?light.localToWorld(v(.36,.54-drop,.18)):
                object==='cupboard'?west.localToWorld(v(.97,0,.15)):
                leaf.localToWorld(knock?v(1.73,3.17,.15):v(2.37,2.75,.29));
            const side=object==='door'?-1:1;
            const follow=(object==='cupboard'?target.clone().setX(dx+.42):target.clone()).add(v(-side*.42,object==='cupboard' ? 0.89:.4,2.15+compressed*.76));
            view.lerp(follow,lean*(reduced ? 0.42:.93));
            tilt+=lean*(object==='cupboard' ? 0.31:.11)*(1-.26*compressed);
            const elbow=view.clone().add(v(.52*side,-1.37,-.34));
            const wrist=target.clone().add(v(.04*side,-.01,.33+pulse*.2));
            const start=view.clone().add(v(.48*side,-1.28,-.95));
            wrist.lerp(start,1-lean);
            reach(side,wrist,elbow,object==='light'?0:.92,object==='light'?1:0,side*.18,1.38);
            if(knock) {
                arms[0].hand.morphTargetInfluences[1]=0;
                arms[0].hand.morphTargetInfluences[2]=lean;
            }
            if(object==='cupboard') {
                const other=east.localToWorld(v(-.97,0,.15)).add(v(.02,-.01,.33));
                other.lerp(start,1-lean);
                const left=wrist.clone();
                reach(-1,left,view.clone().add(v(-.54,-1.25,-.36)),.8,0,-.1,1.35);
                reach(1,other,elbow,.8,0,.1,1.35);
            }
        }
        camera.position.copy(view);
        camera.rotation.x=-tilt;
        camera.updateMatrixWorld();
        let look=0;
        if(room) {
            hits.door=bounds(entrance.localToWorld(v(-.13*doorOpen,2.82,.22*doorOpen)),2.85*entrance.scale.x,5.22*entrance.scale.y);
            hits.light=bounds(light.localToWorld(v(0,.86,0)),1.68,1.99);
            hits.cupboard=bounds(chest.localToWorld(v(0,.62,.56)),3.3*chest.scale.x,1.78);
            if(action) look=(object==='door'?-.34:.34)*lean;
        } else {
            const spread=portrait?min(1,ratio/.57):1-.24*narrow;
            for(const {i,id,base,toy,pad,cast} of toys) {
                const column=portrait?(i%2)*2-1:i-1.5;
                const scale=portrait?(i<2 ? 0.74:.626)*spread:.82*spread;
                if(portrait) base.set(column*.475*spread,level+.021,i<2 ? 0.88:2.57);
                else base.set(column*1.023*spread,level+.021,1.69-.125*Math.abs(column));
                pad.position.copy(base);pad.position.y-=.016;
                pad.scale.setScalar(scale*1.14);
                const active=object===id;
                const giving=active && verb==='give';
                const lifted=active?(verb==='up'?move:verb==='down'?1-move:1):typeof state[id]==='number'?1:0;
                const rest=state[id]==='given';
                const handSide=active?a.side:state[id];
                const held=v(handSide*(portrait ? 0.49*spread:.965*spread),portrait?2.78:2.85,portrait?2.24:1.91);
                const gift=v(.748,2.916,-.75);
                const loc=base.clone();
                if(rest)loc.copy(gift);
                else if(lifted) loc.lerp(held,lifted);
                if(giving) loc.lerp(gift,move);
                const arc=active?sin(move*PI):0;
                loc.y+=.122*arc;
                toy.position.copy(loc);
                toy.scale.setScalar(scale);
                toy.rotation.set(0,-column*.098+arc*.22,arc*.063);
                cast.material.opacity=rest?0:.76-.59*lifted;
                if(active||lifted) {
                    const h=handSide;
                    const w=scale*(id==='ball' ? 0.445:.36);
                    const grip=active?(giving?1-ease((t-.67)/.18):verb==='up'?ease(t/.29):1-ease((t-.69)/.19)):1;
                    const wrist=loc.clone().add(v(h*(w-.042),scale*.319,.294));
                    const from=view.clone().add(v(h*.57,-1.54,-.73));
                    const contact=active?(verb==='up'?ease(t/.29):1-ease((t-.73)/.27)):1;
                    wrist.lerp(from,1-contact);
                    const elbow=view.clone().add(v(h*1.31,-1.04,-.33));
                    reach(h,wrist,elbow,grip*.76,0,h*.04,1.49);
                    if(active)look=column*.09*lean;
                }
                hits[id]=bounds(loc.clone().add(v(0,scale*.44,0)),scale*1.07,scale*1.12);
            }
        }
        animateActor(reduced?0:time,voice,look,success);
        renderer.render(world,camera);
        return hits;
    }
    function dispose() {
        const used=new Set();
        world.traverse(o=>{
            if(o.geometry)used.add(o.geometry);
            if(o.material) {
                used.add(o.material);
                if(o.material.map)used.add(o.material.map);
            }
        });
        for(const item of used)item.dispose();
        renderer.dispose();
    }
    return {render,resize,dispose};
}
