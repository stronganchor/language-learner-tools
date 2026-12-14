// The foreground stays part of the room, including while choosing a different
// object. Keep the keys separate from the cabinet so they can travel under
// Emir's fingers. Static painted parts share one draw per piece of furniture.
export function makeRoomExtras({T,world,group,shape,block,shadow,clock,entrance,light,chest,v,phase,mix,reach,bounds}) {
    const {sin,cos,PI}=Math;
    const roomSet=group(world);
    const piano=group(roomSet), chair=group(roomSet), flower=group(roomSet);
    const sides=[-1,1], brass=0xf3b252, walnut=0x8e421c, ivory=0xfff5d8;
    const painted=new T.MeshStandardMaterial({vertexColors:true,roughness:.62});
    function bake(parent) {
        const position=[],normal=[],color=[],index=[];
        for(const piece of parent.children) {
            piece.updateMatrix();
            const geo=piece.geometry.applyMatrix4(piece.matrix), start=position.length/3;
            const {position:p,normal:n}=geo.attributes;
            const rgb=piece.material.color;
            for(let i=0;i<p.count;i++) {
                position.push(p.getX(i),p.getY(i),p.getZ(i));
                normal.push(n.getX(i),n.getY(i),n.getZ(i));
                color.push(rgb.r,rgb.g,rgb.b);
            }
            for(const i of geo.index.array)index.push(start+i);
            geo.dispose();
            piece.material.dispose();
        }
        parent.clear();
        const geo=new T.BufferGeometry();
        for(const [key,values] of Object.entries({position,normal,color})) {
            geo.setAttribute(key,new T.Float32BufferAttribute(values,3));
        }
        geo.setIndex(index);
        shape(parent,geo,painted);
    }
    function bud(parent,color,x,y,z,w,h=w,d=w,roll=0) {
        const o=shape(parent,new T.SphereGeometry(1,14,9),color,x,y,z);
        o.scale.set(w,h,d);
        o.rotation.z=roll;
    }
    function drum(parent,color,y,h,top,base=top,x=0,z=0) {
        return shape(parent,new T.CylinderGeometry(top,base,h,24),color,x,y,z);
    }

    // Two-octave upright with an inset grille, raised keys and brass trim.
    const cherry=0xae2630, red=0xd93831, maroon=0x70182a;
    for(const s of sides) {
        for(const z of [-.25,.33]) {
            block(piano,.14,.74,.14,maroon,s*1.21,.39,z);
            block(piano,.16,.08,.16,brass,s*1.21,.07,z);
        }
        block(piano,.14,.41,.91,cherry,s*1.32,.955,.16);
        block(piano,.15,.055,.92,red,s*1.32,1.16,.16);
        block(piano,.096,.78,.12,red,s*1.27,1.36,-.16);
        block(piano,.034,.56,.04,brass,s*1.27,1.43,-.09);
    }
    block(piano,2.74,.98,.32,cherry,0,1.21,-.34);
    block(piano,2.53,.63,.05,maroon,0,1.39,-.17);
    block(piano,2.39,.49,.05,cherry,0,1.41,-.14);
    for(const s of sides) {
        for(let k=0;k<3;k++)block(piano,.85-.11*k,.021,.035,brass,s*.648,1.48-.079*k,-.11);
    }
    block(piano,.11,.11,.04,brass,0,1.41,-.104).rotation.z=.785;
    block(piano,2.82,.09,.51,red,0,1.77,-.32);
    block(piano,2.80,.033,.49,brass,0,1.707,-.32);
    block(piano,2.78,.18,.89,cherry,0,.806,.153);
    block(piano,2.81,.026,.91,brass,0,.755,.153);
    block(piano,2.53,.1,.76,0x30172b,0,.927,.218);
    const notes=[3,5,7,10], keys=[];
    for(let i=0;i<14;i++) {
        const x=(i-6.5)*.177;
        if(notes.includes(i))continue;
        block(piano,.171,.078,.72,ivory,x,1.011,.242);
    }
    for(let i=0;i<13;i++)if(![2,5,9,12].includes(i))
        block(piano,.107,.1,.414,0x171c2e,(i-6)*.177,1.093,.086);
    bake(piano);
    for(const i of notes)keys.push(block(piano,.171,.078,.72,ivory,(i-6.5)*.177,1.011,.242));
    shadow(piano,0,.011,.08,4.32,1.74,.74);

    // Spindle chair, with a clear rail to grip and a padded seat.
    for(const s of sides) {
        for(const z of [-.45,.45]) {
            drum(chair,walnut,.416,.81,.082,.059,s*.484,z);
            drum(chair,brass,.124,.055,.065,.065,s*.484,z);
        }
        drum(chair,walnut,1.38,1.27,.08,.082,s*.484,-.447);
        bud(chair,0xb7662c,s*.484,2.024,-.447,.112);
        drum(chair,brass,1.92,.06,.088,.088,s*.484,-.447);
        block(chair,.89,.084,.084,walnut,0,.477,.45*s);
        block(chair,.084,.084,.89,walnut,.484*s,.477,0);
    }
    for(const x of [-.245,0,.245])drum(chair,0xb5682f,1.501,.61,.041,.041,x,-.449);
    block(chair,1.12,.186,1.1,walnut,0,.85,0);
    block(chair,1.15,.051,1.14,brass,0,.932,0);
    block(chair,.96,.12,.14,walnut,0,1.21,-.45);
    block(chair,1,.185,.15,walnut,0,1.824,-.45);
    block(chair,.87,.028,.014,brass,0,1.83,-.368);
    block(chair,1.07,.094,1.018,0x13595e,0,.988,0);
    bud(chair,0x1c8885,0,1.026,0,.554,.092,.539);
    bake(chair);
    shadow(chair,0,.012,0,1.99,1.84,.69);

    // A single sunflower with a large face, readable at phone size.
    drum(flower,0xc2522a,.34,.63,.432,.307);
    drum(flower,0x92391e,.593,.055,.439);
    drum(flower,0xe6783a,.686,.15,.49);
    drum(flower,0x572d22,.762,.024,.432);
    drum(flower,0xffba5d,.134,.04,.346);
    drum(flower,0xffba5d,.226,.027,.356);
    drum(flower,0x307635,1.21,.91,.043);
    for(const s of sides) {
        const y=s<0?1:1.24;
        bud(flower,0x408b39,s*.261,y,0,.33,.13,.074,s*.486);
        bud(flower,0x84bb44,s*.255,y,.061,.295,.018,.018,s*.486);
    }
    for(let i=0;i<16;i++) {
        const a=i*PI/8;
        bud(flower,i%2?0xff9718:0xffd32a,.391*sin(a),1.807+.391*cos(a),i%2?0:.069,.114,.244,.071,-a);
    }
    bud(flower,0x7d351e,0,1.807,.069,.305,.305,.126);
    bud(flower,0xb55413,0,1.807,.098,.249,.249,.128);
    for(let i=0;i<10;i++) {
        const a=i*PI/5;
        bud(flower,0xffbf36,.185*cos(a),1.807+.185*sin(a),.181,.026);
    }
    bake(flower);
    shadow(flower,0,.014,.028,1.53,1.28,.8);

    const tip=v(.009,.07,-.312);
    const objects={piano,chair,clock,flower};
    const center=id=>objects[id].localToWorld(v(0,({piano:1,chair:1.12,clock:.707,flower:1.29})[id],0));
    function pose({room,lean,distant,compressed:c,view,tilt,action,state,reduced,drag}) {
        roomSet.visible=room;
        if(!room)return tilt;
        const {id,verb,t=0}=action||{};
        const play=verb==='play',find=verb==='find',pull=verb==='pull';
        const sit=verb==='sit',stand=verb==='stand';
        const seat=sit?phase(t,.23,.93):stand?1-phase(t,.07,.78):Number(state.chair==='sit');
        const pulling=drag||action?.drag;
        const start=pulling?.id==='chair'?pulling.distance*.26:0;
        const chairOut=pull?mix(start,1,phase(t,.36,.68)):state.chair?1:start;
        const scale=1-.28*c;
        piano.position.set(-1.942*scale,.062,.68+.472*c);
        piano.rotation.y=-.094;
        piano.scale.setScalar(scale);
        chair.position.set((.513+.187*chairOut)*scale,.062,.075+1.036*chairOut);
        chair.rotation.y=-.365+.567*chairOut;
        chair.scale.setScalar(scale);
        flower.position.set((3.166-.998*c)*scale,.062,1.29+.622*c);
        flower.scale.setScalar(.751*scale);
        flower.rotation.y=-.188;
        roomSet.updateMatrixWorld();

        const home=v(-.145*seat,4.32+1.04*c-1.45*seat,7.97+.11*c-.29*seat);
        const slope=.234+.081*c-.138*seat;
        const move=distant&&!reduced?lean:0;
        view.lerp(home,1-move);
        tilt=mix(slope,tilt,move);
        for(const [i,key] of keys.entries()) {
            const beat=.33+.12*i;
            const press=play?Math.max(0,1-Math.abs(beat-t)/.055):0;
            key.rotation.x=.061*press;
            key.position.y=1.011-.023*press;
        }
        if(play&&!reduced) {
            view.lerp(piano.localToWorld(v(.233,2.94,2.59+1.7*c)),lean);
            tilt=mix(tilt,.687-.261*c,lean);
            for(const s of sides) {
                const i=s<0?0:2;
                const beat=.33+.12*i;
                const leg=phase(t,beat+.036,beat+.104);
                const target=keys[i].localToWorld(v(0,.058,.213)).lerp(keys[i+1].localToWorld(v(0,.058,.213)),leg);
                target.y+=.139*scale*(1-Math.max(0,1-Math.abs(t-beat)/.079,1-Math.abs(t-beat-.12)/.079));
                const touch=phase(t,.114,.299)*(1-phase(t,.739,.91));
                reach(s,view,target,tip.clone(),v(-.628,.643*s-.093,2.434*s),touch,touch,0,1.42*scale,.63*scale);
            }
        } else if((pull||sit||stand)&&!reduced) {
            const touch=phase(t,.138,.342)*(1-phase(t,.702,.923));
            const grip=phase(t,.245,.366)*(1-phase(t,.679,.776));
            const aim=chair.localToWorld(v(.08,2.823,2.116+1.147*c));
            if(!pull) {
                aim.x-=(.46+.47*seat)*scale;
                aim.y-=(.235+1.043*seat)*scale;
                aim.z-=.272*seat*scale;
            }
            view.lerp(aim,.849*lean);
            tilt=mix(tilt,.415-.147*c+(pull?0:.11-.254*seat),lean);
            if(pull) {
                const target=chair.localToWorld(v(.259,1.893,-.424));
                reach(1,view,target,v(-.093,.024,-.181),v(-.245,.48+chair.rotation.y,1.042),touch,grip,5,1.523*scale,.82*scale);
            } else {
                // Brace on the seat while lowering or pushing up.
                for(const s of sides) {
                    const target=chair.localToWorld(v(.334*s,1.137,.267));
                    reach(s,view,target,v(-.024,.006,-.194),v(-.166,.063+s*.395,s*1.54),
                        touch,.194*grip,3,1.274*scale,.65*scale);
                }
            }
        } else if(find||(reduced&&action)) {
            // With reduced motion keep the broad view and point. Reaching
            // all the way across the room would send a sleeve through props.
            const s=id==='piano'||id==='door'?-1:1;
            const aim=id==='flower'?flower.localToWorld(v(0,1.81,.21)):
                id==='door'?entrance.localToWorld(v(0,2.82,.18)):
                id==='light'?light.localToWorld(v(0,.86,0)):
                id==='cupboard'?chest.localToWorld(v(0,.62,.56)):center(id);
            const point=view.clone().lerp(aim,.39);
            point.y-=.143;
            const dir=aim.sub(point);
            const touch=phase(t,.06,.334)*(1-phase(t,.702,.969));
            reach(s,view,point,tip.clone(),v(Math.atan2(dir.y,-dir.z)+.286,Math.atan2(-dir.x,-dir.z)+s*.219,s*.185),
                touch,touch,0,1.835,1.011);
        }
        return tilt;
    }
    function targets(hits) {
        // Preserve a full finger target for the handle without swallowing
        // knocks on the middle of the panel on phones narrower than 390px.
        const {door,handle}=hits;
        handle.x=Math.max(handle.x,door.x+handle.w/2+3);
        for(const [id,w,h] of [['clock',1.49,1.49],['piano',2.87,1.85],['chair',1.36,2.17],['flower',1.29,2.42]]) {
            const s=objects[id].scale.x;
            hits[id]=bounds(center(id),w*s,h*s);
        }
    }
    return {pose,targets};
}
