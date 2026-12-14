import * as T from './vendor/three-0.180.0.module.js';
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
    // Propagate the launcher's version to the scene modules too. A cached
    // layout must not supply targets for a different set of actions.
    const version=new URL(import.meta.url).search;
    const [bank,{makeToy},{makeRoomExtras},{makeDesk},{makePlaces}]=await Promise.all([
        unpack(file),import('./do-what-i-say-toys.js'+version),
        import('./do-what-i-say-room.js'+version),import('./do-what-i-say-desk.js'+version),
        import('./do-what-i-say-places.js'+version)
    ]);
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
    const pivot=group(leaf,2.55,2.75,.28);
    model(pivot,'lever',-2.55,-2.75,-.28);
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
    // Build the jersey around a bent forearm. The cuff is measured in wrist
    // space, not stretched between the camera and the target. Transport the
    // sleeve cross-section along the curve so a turning wrist cannot twist it.
    const steps = 28;
    const profile = [
        [0,.075,0],[.012,.091,0],[.022,.093,1],[.03,.091,0],[.044,.092,0],
        [.052,.094,1],[.061,.092,0],[.078,.094,0],[.088,.092,0],[.099,.095,1],
        [.106,.104,2],[.122,.117,2],[.145,.123,2],[.166,.119,2],[.19,.114,2],
        [.217,.118,2],[.252,.127,2],[.280,.125,2],[.31,.121,2],[.347,.125,2],
        [.40,.129,2],[.47,.134,2],[.54,.141,2],[.62,.144,2],[.71,.148,2],
        [.80,.152,2],[.90,.153,2],[1,.157,2]
    ];
    function sleeveMesh() {
        const geo=new T.BufferGeometry(), colors=[], indices=[];
        const dye=[0xc45220,0xa23e15,0xeb6929].map(c=>new T.Color(c));
        for(const [i,[, ,band]] of profile.entries()) {
            for(let k=0;k<steps;k++) {
                const j=i*steps+k, next=i*steps+(k+1)%steps;
                const weave=band===2 ? .98+.024*cos(k*1.35+i*.41) : .93+.07*cos(PI*k);
                colors.push(...dye[band].clone().multiplyScalar(weave).toArray());
                if(i)indices.push(j-steps,next-steps,j, j,next-steps,next);
            }
        }
        const attr=new T.BufferAttribute(new Float32Array(colors.length),3);
        geo.setAttribute('position',attr.setUsage(T.DynamicDrawUsage));
        geo.setAttribute('color',new T.Float32BufferAttribute(colors,3));
        geo.setIndex(indices);
        const mesh=add(world,new T.Mesh(geo,painted));
        mesh.frustumCulled=false;
        return mesh;
    }
    const arms=sides.map(side=>{
        const palm=group(world), hand=model(palm,'hand');
        hand.scale.x=side;
        hand.frustumCulled=false;
        return {sleeve:sleeveMesh(),palm,hand};
    });
    const mix=(a,b,t)=>a+(b-a)*t;
    const phase=(t,start,end)=>ease((t-start)/(end-start));
    function bend(sleeve,wrist,elbow,rotation,scale) {
        const geo=sleeve.geometry, attr=geo.attributes.position;
        const line=elbow.clone().sub(wrist);
        const length=max(.58,line.length()/scale);
        const along=line.normalize();
        const start=v(0,0,1).applyQuaternion(rotation).lerp(along,.42).normalize();
        const across=v(1,0,0).applyQuaternion(rotation);
        const center=v(), axis=v(), vertical=v();
        for(const [i,[at,r]] of profile.entries()) {
            const d=at<=.25 ? at : .25+(at-.25)*(length-.25)/.75;
            const fall=Math.exp(-d/.27);
            center.copy(wrist).addScaledVector(along,scale*d)
                .addScaledVector(start,.27*scale*(1-fall)).addScaledVector(along,-.27*scale*(1-fall));
            // The elbow is lower than the hand. Keep its bend out of
            // the fitted cuff and distribute it over the jersey.
            const u=clamp((d-.16)/(length-.16));
            center.y-=.12*sin(PI*u)*u;
            axis.copy(along).lerp(start,fall);
            axis.y-=.12*(sin(PI*u)+u*PI*cos(PI*u))/(scale*(length-.16));
            axis.normalize();
            across.addScaledVector(axis,-across.dot(axis)).normalize();
            vertical.crossVectors(axis,across);
            for(let k=0;k<steps;k++) {
                const angle=2*PI*k/steps;
                const cloth=at>.102 ? .004*sin(angle*5+at*14)+.002*sin(angle*3-at*20) : .0013*cos(k*PI);
                const x=(r+cloth)*cos(angle)*scale, y=(r+cloth)*sin(angle)*scale;
                attr.setXYZ(i*steps+k,center.x+x*across.x+y*vertical.x,
                    center.y+x*across.y+y*vertical.y,center.z+x*across.z+y*vertical.z);
            }
        }
        attr.needsUpdate=true;
        geo.computeVertexNormals();
    }
    // Contact is a point *inside* the fingers. Rotating the wrist about it
    // keeps the knuckles on the panel and the fingertips on the handle.
    function reach(side,view,contact,anchor,angles,amount,curl,shape,scale,spread,tableReach) {
        if(amount<.003)return;
        const {sleeve,palm,hand}=arms[side>0?1:0];
        sleeve.visible=palm.visible=true;
        palm.scale.setScalar(scale);
        palm.rotation.set(mix(.48,angles.x,amount),mix(side*.23,angles.y,amount),
            mix(side*.5,angles.z,amount),'YXZ');
        anchor.x*=side;
        const wrist=contact.clone().sub(anchor.multiplyScalar(scale).applyQuaternion(palm.quaternion));
        // Swing around the front row when reaching for a back toy.
        // Keep the elbow high until the hand clears the table on its way back.
        const {back,handoff=0}=tableReach||{};
        const rest=view.clone().add(tableReach
            ? v(side*(back ? 1.01:.54),-1.34,-.30)
            : v(side*.54,-1.79,-.74));
        const arc=sin(amount*PI);
        palm.position.copy(rest).lerp(wrist,amount);
        palm.position.x+=side*.105*arc;
        palm.position.y+=(tableReach ? .35+.18*handoff:.19)*arc;
        palm.position.z+=.12*arc;
        const weights=hand.morphTargetInfluences;
        weights.fill(0);
        weights[1]=.42*(1-amount);
        weights[shape]+=curl;
        const elbow=view.clone().add(v(side*spread,-1.1,-.18));
        if(tableReach)elbow.y+=.47+.41*phase(amount,0,.48)*handoff;
        if(back) {
            elbow.x+=side*.66;
            elbow.y+=.42;
        }
        elbow.x+=.13*(palm.position.x-view.x)+side*.06*arc;
        elbow.y+=.16*(palm.position.y-view.y)-.19;
        bend(sleeve,palm.position,elbow,palm.quaternion,scale);
    }
    function receive(pose) {
        const weights=givingArm.morphTargetInfluences;
        for(let i=0;i<weights.length;i++)weights[i]=max(0,1-Math.abs(pose-i-1));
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
    function animateActor(time,voice,look,nod,attention) {
        const blink=1-.97*max(0,1-Math.abs(time%4.26-3.91)*11);
        for(const eye of eyes) {
            eye.scale.y=blink;
            eye.children[1].position.y=-.005-.018*attention;
        }
        lashes.scale.y=blink;
        lashes.position.y=.476*(1-blink);
        mouth.morphTargetInfluences[0]=voice;
        teacher.rotation.z=.009*sin(time*1.57);
        body.scale.y=1+.0025*sin(time*2.31);
        head.position.y=4.04*body.scale.y;
        head.rotation.set(.055+.146*attention+.009*sin(time*1.9)+.055*nod+.02*voice,look+.025*sin(time*1.27),.033*sin(1.44*time)+.036*voice);
    }
    const tools={T,world,group,model,mat,shape,block,sheet,oval,shadow,wallShadow,clock,
        timber,v,phase,mix,reach,receive,bounds,teacher,camera,entrance,light,chest};
    const extras=makeRoomExtras(tools), deskTop=makeDesk(tools), placesSet=makePlaces(tools);
    function render({time,room,desk=false,places=false,voice,state,action,reduced,drag}) {
        const hits={};
        const a=action||{}, t=a.t||0;
        const object=a.id, verb=a.verb;
        const move=phase(t,.36,.695);
        const distant=room&&['door','light','cupboard'].includes(object);
        const lean=distant ? phase(t,.012,.251)*(1-phase(t,.818,1)) :
            phase(t,.012,.343)*(1-phase(t,.712,1));
        const exchange=verb==='give', delivered=state.cow==='given'||state.water==='give';
        const ready=exchange?phase(t,.04,.48):0;
        const attention=delivered ? 0.45:exchange?phase(t,0,.318)*(1-.55*phase(t,.75,1)):0;
        receive(delivered?5:exchange?ready*3+phase(t,.56,.674)+phase(t,.696,.964):0);
        const success=sin(PI*phase(t,.625,1));
        const narrow=clamp((1.27-ratio)/.39);
        table.visible=!room&&!desk&&!places;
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
        function progress(id,positive) {
            const start=Number(!!state[id]);
            const pull=(a.drag||drag);
            const begin=pull?.id===id?mix(start,1-start,pull.distance*.42):start;
            return object===id?mix(begin,verb===positive?1:0,move):begin;
        }
        const doorOpen=verb==='knock'?0:progress('door','open');
        const cabinetOpen=progress('cupboard','open');
        // The door opens toward Emir. The lever turns around its own
        // spindle before the leaf follows the pull.
        leaf.rotation.y=-doorOpen*.98;
        const unlatch=object==='door'&&verb!=='knock'?
            phase(t,.305,.379)*(1-phase(t,.59,.711)):0;
        pivot.rotation.z=.325*unlatch;
        west.rotation.y=-cabinetOpen*1.27;east.rotation.y=cabinetOpen*1.27;
        const lit=object==='light'?mix(Number(!!state.light),verb==='on'?1:0,phase(t,.48,.522)):Number(!!state.light);
        const tension=(a.drag||drag);
        const partial=tension?.id==='light' ? 0.086*tension.distance:0;
        const drop=object==='light'?mix(partial,.128,phase(t,.38,.51))*(1-phase(t,.53,.695)):partial;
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
        if(distant && !reduced) {
            const knock=verb==='knock', cupboard=object==='cupboard', cordPull=object==='light';
            // Reach after passing the piano and plant, then fold the arms
            // before stepping back between the foreground furniture.
            const touch=phase(t,.241,.342)*(1-phase(t,.73,.819));
            const grasp=phase(t,.224,.341)*(1-phase(t,.688,.769));
            const side=object==='door'?-1:1;
            const aim=cupboard?chest.localToWorld(v(0,.62,.85)):
                cordPull?light.localToWorld(v(.14,.65,.23)):
                entrance.localToWorld(v(knock ? 0.51:.66,knock?3.14:2.79,.32));
            // The body steps forward first. Keep the camera independent of
            // the swinging panel and the three quick impacts.
            const follow=aim.clone().add(v(-side*(cupboard?0:.19),cupboard ? 0.82:.44,
                cupboard?2.63+compressed*.55:2.25+compressed*.72));
            if(!knock&&side<0) {
                follow.x-=(1.24-.47*compressed)*doorOpen;
                follow.z+=doorOpen*1.39;
            }
            view.lerp(follow,lean*.944);
            view.y-=.074*sin(lean*PI);
            tilt+=lean*(cupboard ? 0.208:.111)*(1-compressed*.23);
            if(cupboard) {
                for(const s of sides) {
                    const part=s<0?west:east;
                    const turn=s<0?west.rotation.y:-east.rotation.y;
                    const delay=s<0?0:.021;
                    const knob=part.localToWorld(v(-s*.97,0,.113));
                    reach(s,view,knob,v(-.10,.019,-.193),
                        v(.003,s*(.10+.31*turn),s*(.29+.34*grasp)),
                        phase(t,.239+delay,.34+delay)*(1-phase(t,.732+delay,.809+delay)),
                        .92*grasp,5,1.42,.81);
                }
            } else if(cordPull) {
                reach(1,view,light.localToWorld(v(.36,.54-drop,.18)),
                    v(-.096,.064,-.205),v(.31-.35*drop,.23,.17+.13*grasp),
                    touch,grasp,4,1.34,.73);
            } else if(knock) {
                const stroke=phase(t,.30,.693);
                const impact=Math.pow(.5-.5*cos(6*PI*stroke),1.36);
                const panel=leaf.localToWorld(v(1.79,3.14,.143));
                panel.z+=.224*(1-impact);
                panel.y+=.095*(1-impact);
                reach(-1,view,panel,v(-.023,.045,-.21),v(.48-.36*impact,-.18,-.55-.13*impact),
                    touch,.96*phase(t,.135,.31)*(1-phase(t,.75,.895)),2,1.56,.65);
            } else {
                const handle=pivot.localToWorld(v(-.213,-.004,.019));
                reach(-1,view,handle,v(-.087,.006,-.184),
                    v(.42-.105*grasp,-.41+.83*doorOpen,-.24-.76*grasp+.18*unlatch),
                    touch,.91*grasp,5,1.49,1.17);
            }
        }
        if(table.visible && !reduced) {
            if(verb==='give') {
                const step=phase(t,0,.465)*(1-phase(t,.79,1));
                view.z-=step*(portrait ? .69:1.31);
                tilt-=.034*step;
            } else if(action) {
                view.z-=.065*lean;
                tilt+=.024*lean;
            }
        }
        const frame={room,desk,places,sw,sh,compressed,view,tilt,action,state,reduced,drag,time,portrait,ratio};
        tilt=extras.pose({...frame,lean,distant});
        tilt=deskTop.pose({...frame,tilt});
        tilt=placesSet.pose({...frame,tilt});
        camera.position.copy(view);
        camera.rotation.x=-tilt;
        camera.updateMatrixWorld();
        let look=0;
        if(room) {
            hits.door=bounds(entrance.localToWorld(v(-.13*doorOpen,2.82,.22*doorOpen)),2.85*entrance.scale.x,5.22*entrance.scale.y);
            hits.handle=bounds(leaf.localToWorld(v(2.345,2.745,.28)),.69*entrance.scale.x,.64*entrance.scale.y);
            hits.light=bounds(light.localToWorld(v(0,.86,0)),1.68,1.99);
            hits.cupboard=bounds(chest.localToWorld(v(0,.62,.56)),3.3*chest.scale.x,1.78);
            extras.targets(hits);
            if(action) look=Math.sign(hits[object].x-sw/2)*.34*lean;
        } else if(desk) {
            deskTop.targets(hits);
        } else if(places) {
            placesSet.targets(hits);
        } else {
            const spread=portrait?min(1,ratio/.57):1-.24*narrow;
            const teacherArea=bounds(v(0,3.56,-1.63),1.85,2.96);
            hits.teacher=teacherArea;
            for(const {i,id,base,toy,pad,cast} of toys) {
                const column=portrait?(i%2)*2-1:i-1.5;
                const scale=portrait?(i<2 ? .74:.626)*spread:.82*spread;
                if(portrait) base.set(column*.475*spread,level+.021,i<2 ? .88:2.57);
                else base.set(column*1.023*spread,level+.021,1.69-.125*Math.abs(column));
                pad.position.copy(base);pad.position.y-=.016;
                pad.scale.setScalar(scale*1.14);
                const rear=portrait && i<2;
                const active=object===id, dragging=drag?.id===id;
                const giving=active && verb==='give';
                const taking=active && verb==='up';
                const down=active && verb==='down';
                const wasHeld=typeof state[id]==='number';
                // The inner two toys swap sides if the phone turns mid-round.
                const handSide=Math.sign(column);
                const given=state[id]==='given';
                const hold=v(handSide*(portrait ? 0.49:.965)*spread,portrait?2.78:2.85,portrait?2.24:1.91);
                const loc=(wasHeld?hold:base).clone();
                const initial=active?a.drag:dragging?drag:null;
                const settle=giving?phase(t,.08,.558):taking?phase(t,initial ? 0.045:.34,.855):phase(t,.08,.63);
                let lift=wasHeld?1:0;
                if(initial) {
                    // Project the grabbed point back into the room. Ease into
                    // depth when carrying the cow toward the teacher; a screen
                    // drag to her face should not cover her with a giant toy.
                    const units=(forward-loc.z)*2*Math.tan(fov*PI/360)/sh;
                    loc.x+=initial.dx*units;
                    loc.y=max(level+.021,loc.y-initial.dy*units);
                    if(wasHeld&&id==='cow') {
                        const near=1-phase(Math.abs(loc.x),.12,Math.abs(hold.x));
                        const toward=near*phase(loc.y,hold.y-.32,hold.y+.06);
                        loc.lerp(v(0,2.96,.23),.79*toward);
                    }
                    lift=clamp((loc.y-base.y)/(hold.y-base.y));
                    // Keep a low toy over its own mat. Let it move sideways
                    // once clear of the others and retrace the lane on release.
                    const clear=phase(lift,.37,.98);
                    const sideways=loc.x-base.x;
                    const lane=base.x+.046*spread*Math.tanh(sideways/.15);
                    const limit=wasHeld&&id==='cow' ? -.12:.24*spread;
                    loc.x=mix(lane,handSide*max(limit,loc.x*handSide),clear);
                    if(wasHeld)loc.z=mix(base.z,loc.z,clear);
                }
                if(taking) {
                    loc.lerp(hold,settle);
                    lift=mix(lift,1,settle);
                } else if(down) {
                    loc.lerp(base,settle);
                    lift*=1-settle;
                } else if(giving||given) {
                    // Hold through the overlap. Her palms take the weight
                    // before his fingers open and before she draws it in.
                    const weight=given?1:phase(t,.56,.674);
                    const cradle=given?1:phase(t,.696,.964);
                    const contact=v(.032*cradle,2.925-.055*weight+.125*cradle,-.578-.283*cradle);
                    loc.lerp(contact,given?1:settle);
                    lift=1;
                }
                const arc=active?sin(settle*PI):0;
                const rest=active?(taking?phase(t,.85,1):down?phase(t,.64,.78):0):0;
                loc.y+=arc*(giving ? 0.104:.14)-.019*sin(rest*PI);
                loc.z+=.1*arc;
                if(!reduced && !given) {
                    const sway=lift*(giving?1-settle:1);
                    loc.y+=.011*sin(time*2.38+handSide*.51)*sway;
                    loc.x+=.006*sin(time*1.73)*sway;
                }
                const roll=-column*.094*(1-lift);
                toy.rotation.set(-.052*lift+.09*arc,roll+handSide*.14*arc,handSide*(-.075*arc+.023*sin(rest*PI)));
                toy.position.copy(loc);
                toy.scale.setScalar(scale);
                cast.material.opacity=.76-.63*lift;
                cast.scale.setScalar(1+.22*lift);
                if(active||wasHeld||dragging) {
                    const s=handSide;
                    const at=dragging?drag.extend:initial?.extend||0;
                    const amount=wasHeld?1:mix(at,1,phase(t,0,.304));
                    const release=giving?phase(t,.661,.905):down?phase(t,.726,.989):0;
                    const curl=wasHeld?1:mix(at,1,phase(t,.19,.35));
                    const open=giving?phase(t,.599,.712):down?phase(t,.642,.77):0;
                    const grip=curl*(1-open);
                    const radius={ball:.54,lion:.32,bird:.37,cow:.316}[id];
                    const y={ball:.44,lion:.278,bird:.349,cow:.313}[id];
                    const contact=v(s*radius,y,0).multiplyScalar(scale).applyQuaternion(toy.quaternion).add(loc);
                    contact.x+=s*(.11*(1-grip)+.09*arc*(1-grip));
                    contact.z+=scale*(id==='ball' ? 0.096:.04);
                    contact.y+=.056*(1-grip);
                    const wristTurn=.18+.14*arc;
                    // Pronate on approach, ease back with the weight and
                    // let the fingers straighten ahead of the wrist.
                    const relaxing=1-grip;
                    reach(s,view,contact,v(-.046,.01,-.124),
                        v(.16+.18*lift-.062*arc+.14*relaxing,s*(.31-.17*arc+.17*relaxing),s*(.46*relaxing-wristTurn)),
                        amount*(1-release),grip*(id==='ball' ? 0.56:.93),3,1.39*min(1,.56+scale*.65),
                        mix(.79,1.16,lift)+.12*arc,{back:rear,handoff:giving ? phase(t,0,.35):0});
                    if(active)look=column*.108*lean*(giving?1-settle:1);
                }
                hits[id]=bounds(loc.clone().add(v(0,scale*.44,0)),scale*1.07,scale*1.12);
                hits[id+'Pad']=bounds(base.clone(),scale*1.12,scale*.48);
            }
        }
        animateActor(reduced?0:time,voice,look,success,attention);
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
