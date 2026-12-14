// The classroom table sits in front of the same actor and uses Emir's original hands.
// A separate layout for narrow screens keeps the pencil clear of the page and the meter.
export function makeDesk({T, world, group, shape, block, sheet, oval, shadow, timber,
    v, phase, mix, reach, receive, bounds}) {
    const {PI,sin,cos,min,max}=Math;
    const deskTop=group(world), level=2.04;
    const porcelain=0xfffce3, blue=0x147b94, cream=0xffeda8;
    block(deskTop,8,.16,3.65,0x8d462c,0,level-.09,1.81);
    sheet(deskTop,8,3.65,timber,0,level,1.81).rotation.x=-PI/2;

    const base={};
    for(const key of ['hands','apple','water','paper','cloth','pen'])base[key]=group(deskTop);
    function cylinder(parent,top,bottom,h,color,x,y,z,n=32) {
        return shape(parent,new T.CylinderGeometry(top,bottom,h,n),color,x,y,z);
    }
    function ring(parent,r,thickness,color,x,y,z) {
        const rim=shape(parent,new T.TorusGeometry(r,thickness,7,40),color,x,y,z);
        rim.rotation.x=-PI/2;
        return rim;
    }
    function tube(parent,points,diameter,color) {
        const curve=new T.CatmullRomCurve3(points.map(p=>v(...p)));
        return shape(parent,new T.TubeGeometry(curve,points.length*4,diameter/2,9),color);
    }
    function surface(parent,width,depth,height,paint) {
        const canvas=document.createElement('canvas');
        canvas.width=512;canvas.height=320;
        paint(canvas.getContext('2d'));
        const map=new T.CanvasTexture(canvas);
        map.colorSpace=T.SRGBColorSpace;
        map.anisotropy=4;
        const material=new T.MeshStandardMaterial({map});
        const plane=sheet(parent,width,depth,material,0,height,0);
        plane.rotation.x=-PI/2;
        return plane;
    }
    // A glazed bowl with a brass gooseneck tap.
    const sink=base.hands;
    shadow(sink,.035,.004,.03,1.6,1.4,.77);
    const basin=[[0,.012],[.32,.012],[.36,.047],[.43,.089],[.52,.26],[.52,.295],
        [.48,.31],[.45,.29],[.38,.164],[.28,.12],[0,.12]];
    shape(sink,new T.LatheGeometry(basin.map(p=>new T.Vector2(...p)),42),porcelain);
    ring(sink,.511,.018,blue,0,.245,0);
    ring(sink,.478,.017,0x3cc3cb,0,.3,0);
    cylinder(sink,.408,.367,.052,0x60cfe8,0,.197,0);
    const bronze=new T.MeshStandardMaterial({color:0xb97738,roughness:.34,metalness:.22});
    const brass=new T.MeshStandardMaterial({color:0xf8c069,roughness:.27,metalness:.25});
    cylinder(sink,.097,.125,.32,bronze,0,.165,-.519);
    tube(sink,[[0,.24,-.52],[0,.65,-.52],[0,.867,-.443],[0,.892,-.218],[0,.774,-.079]],.108,brass);
    cylinder(sink,.08,.085,.093,bronze,0,.758,-.076);
    cylinder(sink,.17,.17,.047,brass,0,.472,-.48).scale.z=.49;
    for(const side of [-1,1])oval(sink,.069,.05,.055,side<0?0xe4573b:blue,.16*side,.47,-.48);
    const stream=cylinder(sink,.025,.044,.506,0x89e8fe,0,.466,-.075,12);
    const drops=Array.from({length:11},(_,i)=>shape(sink,new T.SphereGeometry(.016+(i%3)*.008,8,5),i%2?0xe1ffff:0x7ddfff));

    // Make the bite by carving overlapping spherical scoops into the apple.
    // The exposed flesh uses a separate colour, so the indentation reads at phone size.
    const plate=base.apple, apple=group(deskTop);
    shadow(plate,0,.004,.01,1.02,.95,.74);
    cylinder(plate,.412,.318,.047,porcelain,0,.03,0);
    ring(plate,.393,.021,0xe17b48,0,.057,0);
    const appleShade=shadow(plate,.01,.06,.025,.77,.65,.84);
    function skin(bit) {
        const geo=new T.SphereGeometry(.308,60,40);
        const vertices=geo.attributes.position, colors=[];
        for(let i=0;i<vertices.count;i++) {
            const p=v().fromBufferAttribute(vertices,i), a=Math.atan2(p.x,p.z);
            const r=Math.hypot(p.x,p.z);
            const c=new T.Color(0xd51e2d).lerp(new T.Color(0xff6037),.4+p.y+.11*cos(a*6));
            p.y*=.93-.31*Math.exp(-320*r*r);
            p.multiplyScalar(1+.038*cos(5*a)*r/.31+.18*p.y);
            if(bit) {
                for(const [x,y,z] of [[.08,.15,.25],[-.04,.193,.236],[-.15,.151,.23]]) {
                    const center=v(x,y,z);
                    if(p.distanceTo(center)<.126) {
                        const ray=p.clone().normalize(), along=center.dot(ray);
                        p.setLength(along-Math.sqrt(along*along-center.lengthSq()+.126*.126));
                        c.setHex(0xffebaa);
                    }
                }
            }
            vertices.setXYZ(i,p.x,p.y,p.z);colors.push(...c.toArray());
        }
        geo.setAttribute('color',new T.Float32BufferAttribute(colors,3));
        geo.computeVertexNormals();
        return shape(apple,geo,new T.MeshStandardMaterial({vertexColors:true,roughness:.42,side:T.DoubleSide}));
    }
    const whole=skin(false), bitten=skin(true);
    tube(apple,[[0,.16,0],[.006,.292,0],[.073,.416,0]],.042,0x784124);
    oval(apple,.144,.048,.071,0x71b937,-.094,.373,.024).rotation.z=-.38;
    const glint=oval(apple,.037,.053,.011,0xff9f87,-.203,.10,.226);
    glint.rotation.y=-.6;

    const glass=group(deskTop);
    shadow(base.water,0,.003,0,.84,.78,.68);
    cylinder(base.water,.323,.329,.024,blue,0,.015,0);
    ring(base.water,.285,.011,cream,0,.027,0);
    const glassWall=new T.MeshStandardMaterial({color:0xa2ecfc,transparent:true,opacity:.29,
        roughness:.12,side:T.DoubleSide,depthWrite:false});
    shape(glass,new T.CylinderGeometry(.218,.184,.625,40,1,true),glassWall,0,.33,0);
    cylinder(glass,.19,.188,.044,0x9dd5e6,0,.029,0);
    ring(glass,.219,.016,0xe7ffff,0,.646,0);
    ring(glass,.188,.007,porcelain,0,.064,0);
    // Shear the top vertices in cup space so the surface stays level
    // as the glass tilts. The base of the water stays on the glass bottom.
    const liquid=cylinder(glass,.202,.179,.472,0xffffff,0,.281,0);
    const water=liquid.geometry.attributes.position, tint=[];
    for(let i=0;i<water.count;i++) {
        const top=liquid.geometry.attributes.normal.getY(i)>.9;
        tint.push(...new T.Color(top?0x9beefa:0x39b6dc).toArray());
    }
    liquid.geometry.setAttribute('color',new T.Float32BufferAttribute(tint,3));
    liquid.material.vertexColors=true;
    const resting=water.array.slice();
    let depth=1, angle=0;
    function fill(fraction,rotation) {
        if(depth===fraction&&angle===rotation)return;
        angle=rotation;depth=fraction;
        for(let i=0;i<water.count;i++) {
            if(resting[3*i+1]<0)continue;
            const h=.472*fraction+resting[3*i+2]*Math.tan(rotation);
            const scale=(.179+.048*h)/.202;
            water.setXYZ(i,resting[3*i]*scale,h-.236,resting[3*i+2]*scale);
        }
        water.needsUpdate=true;
        liquid.geometry.computeVertexNormals();
    }
    for(const side of [-1,1]) {
        const highlight=block(glass,.028,.402,.012,0xd8fffc,side*.144,.383,.158);
        highlight.rotation.z=-side*.035;
        highlight.rotation.x=.036;
    }

    // A fringed kilim, a coffee stain and a striped cleaning cloth.
    const rug=base.cloth;
    shadow(rug,.03,.004,.023,1.55,1.28,.53);
    block(rug,1.02,.027,.86,0x982f29,0,.019,0);
    surface(rug,1.02,.86,.034,c=>{
        c.fillStyle='#a32f20';c.fillRect(0,0,512,320);
        for(const [i,color] of ['#f9c657','#235865','#fff1b1','#bf4d24','#ffb940'].entries()) {
            c.fillStyle=color;c.fillRect(10+i*8,10+i*8,492-i*16,300-i*16);
        }
        for(let i=0;i<18;i++)for(const y of [21,299]){
            c.save();c.translate(30+i*26.5,y);c.rotate(PI/4);c.fillStyle='#f9df88';
            c.fillRect(-5,-5,10,10);c.restore();
        }
        c.fillStyle='#fff7db20';
        for(let y=0;y<320;y+=5)c.fillRect(0,y,512,2);
    });
    for(let i=0;i<10;i++)block(rug,1.12,.014,.034,cream,0,.014,-.377+.084*i);
    const stain=group(rug,-.129,.041,.034);
    for(const [x,z,r] of [[0,0,.177],[-.137,-.078,.083],[.04,.102,.095],[.121,-.113,.061],[.179,.097,.038],[-.198,.093,.028]])
        oval(stain,r,.005,r*.93,0x803b27,x,0,z);
    const cloth=group(rug);
    for(let i=0;i<2;i++)block(cloth,.303,.048,.412,i?0x50d7ce:0x139d9a,0,.048*i,0);
    for(const x of [-.12,-.091,.091,.12])block(cloth,.014,.015,.416,porcelain,x,.068,0);

    // A lined spiral notebook. Reveal the written stroke at the moving pencil tip.
    const book=base.paper;
    shadow(book,.027,.003,.05,1.62,1.31,.6);
    block(book,1.023,.043,.9,0x226493,0,.03,0);
    block(book,.955,.063,.838,porcelain,0,.081,0);
    surface(book,.954,.839,.114,c=>{
        c.fillStyle='#fffdf4';c.fillRect(0,0,512,320);
        c.fillStyle='#7cb1db';
        for(let y=72;y<320;y+=48)c.fillRect(0,y,512,3);
        c.fillStyle='#ee8377';c.fillRect(65,0,4,320);
    });
    for(let k=0;k<7;k++)ring(book,.067,.014,0x264266,-.469,.084,-.33+k*.11).rotation.x=0;
    const lines=[-.11,.13].map((z,row)=>{
        const points=Array.from({length:66},(_,i)=>v(-.284+i*.0097,.127,z+.055*sin(i*.62+row)));
        return tube(book,points.map(p=>p.toArray()),.022,0x344f88);
    });
    const tray=base.pen, pencil=group(deskTop);
    shadow(tray,0,.003,0,1.25,.57,.55);
    block(tray,.97,.038,.291,0x156867,0,.026,0);
    for(const side of [-1,1])block(tray,.97,.046,.03,0x36afac,0,.063,side*.131);
    // Pencil origin is the tip. +Y extends toward the eraser.
    cylinder(pencil,.046,.006,.121,0xffd894,0,.075,0,10);
    cylinder(pencil,.015,.001,.039,0x242040,0,.02,0,10);
    cylinder(pencil,.049,.049,.526,0xffb51c,0,.39,0,6);
    cylinder(pencil,.053,.053,.076,0xb9d5c6,0,.672,0,12);
    cylinder(pencil,.046,.046,.099,0xf3696e,0,.753,0,12);

    let layoutRatio=0;
    function layout(portrait,ratio) {
        if(ratio===layoutRatio)return;
        layoutRatio=ratio;
        const size=portrait ? min(.863,max(.8,ratio*1.8)):min(1.115,.425+ratio*.416);
        function put(id,x,z,scale,angle=0) {
            const slot=base[id];
            slot.position.set(x,level,z);slot.scale.setScalar(scale);slot.rotation.y=angle;
        }
        if(portrait) {
            put('hands',-.914,.855,size*.916);
            put('apple',.074,.91,size*.94);
            put('water',.969,.915,size*1.065);
            put('cloth',-.47,2.25,size*.928,.075);
            put('paper',.47,2.25,size*.928,-.087);
            put('pen',.206,2.944,size*.938,-.05);
        } else {
            put('hands',-1.424*size,.585,size*1.19);
            put('apple',-.172*size,.546,size);
            put('water',1.273*size,.578,size*1.146);
            put('cloth',-1.14*size,1.862,size*.906,.064);
            put('paper',0,1.833,size*.92,-.047);
            put('pen',1.141*size,1.838,size*.92,-.34);
        }
        deskTop.updateMatrixWorld();
    }
    function position(slot,...xyz) {
        return slot.localToWorld(v(...xyz));
    }
    function pose({desk,view,tilt,action,state,reduced,drag,portrait,ratio}) {
        deskTop.visible=desk;
        if(!desk)return tilt;
        layout(portrait,ratio);
        const {id,verb,t=0}=action||{};
        const giving=verb==='give', tossing=verb==='toss', writing=verb==='write';
        const p=(a,b)=>phase(t,a,b);
        const motion=(a,b,c,d)=>p(a,b)*(1-p(c,d));
        const active=motion(.02,.275,.76,1);
        const approach=action?.drag||drag;
        const dragging=key=>approach?.id===key ? (approach.extend||0)*(1-p(0,.34)):0;
        const lean=reduced?0:active;
        const focus=writing?book:base[id];
        tilt=portrait ? .247:.102;
        if(focus) {
            const close=verb==='wash'||verb==='wipe'||writing;
            view.x+=focus.position.x*(giving||tossing ? .14:close ? .74:.27)*lean;
            view.z-=(close ? .604:giving ? .67:.26)*lean;
            tilt+=(close ? .18:giving||tossing?-.056:0)*lean;
        }
        // Enter from beyond the front of the table. Lift the elbow so the wrist
        // and the sleeve clear the spiral binding and the other objects.
        const shoulder=view.clone().add(v(0,.731,.467));
        const lifted=motion(.24,.475,.615,.833);
        const touch=motion(.008,.233,.829,.989);
        const grip=motion(.118,.246,.796,.877);
        const handSize=portrait?1.12:1.3;

        // Bring both palms together under the water. Slightly offset the
        // wrists so that the hands slide past rather than through each other.
        const washing=id==='hands';
        const run=washing?motion(.168,.267,.753,.864):0;
        stream.visible=run>0;
        stream.scale.set(run,run,run);stream.position.y=.716-.253*run;
        for(const [i,drop] of drops.entries()) {
            drop.visible=run>0;
            const u=(i*.617+t*5)%1, r=.101+u*.28;
            drop.position.set(r*cos(i*2.43),.27+sin(PI*u)*.205,r*sin(i*2.43));
            drop.scale.setScalar(run*(1-u*u));
        }
        if(washing)for(const side of [-1,1]) {
            const scrub=sin(PI*8*t)*run;
            const target=position(sink,side*(.21-.134*run),.412+side*.059*scrub,.011+side*.079*scrub);
            reach(side,shoulder,target,v(-.038,-.016,-.228),
                v(-.126,side*.53,side*(.5+.51*scrub)),touch,.28*run,3,handSize,.73);
        }

        const wiping=id==='cloth', sweep=wiping?p(.251,.747):0;
        const wiped=state.cloth?1:sweep;
        stain.scale.setScalar(1-wiped);
        const swab=dragging('cloth');
        const sweepX=.285-.572*sin(PI*3*sweep)**2;
        const x=mix(sweepX,max(-.31,min(.3,.285+(approach?.dx||0)*.006)),swab);
        cloth.position.set(x,.067,.041-.155*sin(PI*2*sweep));
        cloth.rotation.y=.21-.24*sin(PI*6*sweep);
        if(wiping||swab) {
            reach(-1,shoulder,position(rug,x,.16,cloth.position.z),v(-.026,-.017,-.196),
                v(-.115,-.22,1.19),max(touch,swab),.31,1,handSize,.97);
        }

        const eaten=state.apple||id==='apple'&&t>.55;
        whole.visible=glint.visible=!eaten;bitten.visible=!!eaten;
        const sip=id==='water'&&verb==='drink', biting=id==='apple';
        const inHand=state.water==='give';
        const carry=inHand?1:giving?p(.205,.56):0;
        const cradle=inHand?1:giving?p(.696,.964):0;
        const weight=inHand?1:giving?p(.56,.674):0;
        const angle=sip ? .766*lifted*p(.424,.588):0;
        fill(state.water ? .496:sip?1-.504*p(.48,.6):1,angle);
        for(const [key,prop,left] of [['apple',apple,true],['water',glass,false]]) {
            const slot=base[key], side=left?-1:1;
            const lift=(left?biting:sip)?lifted:0;
            const handoff=!left&&(giving||inHand), amount=dragging(key);
            const scale=slot.scale.x;
            const pos=position(slot,0,left ? .323:.037,0);
            const center=view.clone().add(v(side*.056,left?-.43:-.644,left?-1.143:-1.336));
            pos.lerp(center,lift);
            if(amount) {
                pos.x+=max(-.68,min(.68,approach.dx*.003))*amount;
                pos.y+=max(.04,min(.52,-approach.dy*.003))*amount;
            }
            if(handoff) {
                pos.lerp(v(.032*cradle,2.925-.055*weight+.125*cradle,-.578-.283*cradle),carry);
                pos.y+=.169*sin(carry*PI);
            }
            pos.y+=.056*sin(lift*PI);
            prop.position.copy(pos);
            prop.scale.setScalar(mix(scale,1.235,handoff?carry:0));
            prop.rotation.set(left ? .101*lift:angle,left ? .31*lift:0,side*.114*sin(PI*lift));
            if(left)appleShade.material.opacity=.84*(1-lift);
            if(id===key||amount) {
                const where=position(prop,side*(left ? .263:.203),left ? .014:.291,left ? .048:.074);
                const final=handoff?1-p(.645,.92):1;
                const fingers=handoff?1-p(.594,.713):1;
                reach(side,shoulder,where,v(-.049,0,-.151),
                    v(.16+.19*lift,side*(.23+.13*lift),side*(-.183-.27*lift)),
                    max(touch,amount)*final,.836*max(grip,amount)*fingers,3,handSize,.91);
            }
        }

        const penDrag=dragging('pen');
        const start=position(tray,-.394,.102,0);
        const write=writing?p(.302,.707):0;
        // A dragged pencil is already in Emir's hand. Continue from the
        // learner's drop point instead of picking it up a second time.
        const held=approach?.id==='pen'?approach.extend||0:0;
        const pageProgress=held*(approach?.paper||0);
        const toPaper=writing?mix(pageProgress,1,p(.075,.306))*(1-p(.707,.86)):
            pageProgress*(1-p(0,.28));
        const flight=tossing?p(.322,.667):0;
        const catchPen=tossing?p(.67,.75):0;
        const putAway=tossing?p(.788,.988):0;
        const send=tossing?p(.172,.322):0;
        pencil.visible=!state.pen&&putAway<.997;
        for(const [i,line] of lines.entries()) {
            const fraction=state.paper?1:phase(write,i*.54,.46+i*.54);
            const steps=line.geometry.parameters.tubularSegments;
            line.geometry.setDrawRange(0,line.geometry.index.count*Math.floor(fraction*steps)/steps);
        }
        if(writing||toPaper) {
            const row=phase(write,.46,.54);
            const u=phase(write,0,.46)-row+phase(write,.54,1);
            const tip=position(book,-.284+u*.63,.133+.095*sin(PI*row),-.11+.24*row+.055*sin(65*u*.62+row));
            start.lerp(tip,toPaper);
            start.y+=.229*sin(PI*toPaper);
        }
        if(penDrag) {
            const free=penDrag*(1-toPaper);
            start.x+=max(-.64,min(.28,approach.dx*.003))*free;
            start.y+=max(.04,min(.63,-approach.dy*.003))*free;
        }
        if(tossing) {
            receive((3*p(.131,.599)+catchPen)*(1-putAway));
            start.y+=.446*send;
            start.z-=.19*send;
            start.lerp(v(-.42,2.965-.077*catchPen,-.541),flight);
            start.y+=.56*sin(PI*flight)-.728*putAway;
            start.x+=.46*putAway;
            start.z-=.695*putAway;
        }
        pencil.position.copy(start);
        pencil.scale.setScalar(mix(tray.scale.x,1.066,flight));
        pencil.rotation.order='YXZ';
        pencil.rotation.set(.163*toPaper,tray.rotation.y*(1-flight)*(1-toPaper),
            -PI*.5+.977*toPaper+.123*sin(PI*flight));
        if(writing||tossing||penDrag) {
            const grasp=position(pencil,0,writing||toPaper ? .369-.144*toPaper:.424,0);
            if(tossing) {
                grasp.lerp(position(tray,.057,.665,-.44),p(.296,.427));
            }
            const contact=writing?motion(.01,.17,.873,.983):motion(.01,.169,.405,.632);
            reach(1,shoulder,grasp,v(-.088,.031,-.207),v(.126-.22*toPaper,.35,-.475-.114*toPaper),
                max(contact,penDrag),.97*(1-p(.311,.375)*Number(tossing)),4,handSize,.76);
        }
        return tilt;
    }
    function targets(hits) {
        const dims={hands:[.421,1.09,.96],apple:[.35,.816,.78],water:[.352,.678,.81],
            cloth:[.058,1.086,.46],paper:[.083,1.088,.45],pen:[.106,.97,.332]};
        for(const [key,[height,w,h]] of Object.entries(dims)) {
            const slot=base[key];
            hits[key]=bounds(position(slot,0,height,0),w*slot.scale.x,h*slot.scale.x);
        }
        hits.teacher=bounds(v(0,4.08,-1.63),1.85,2.018);
    }
    return {pose,targets};
}
