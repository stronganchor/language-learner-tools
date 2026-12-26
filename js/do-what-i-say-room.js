import { makeSeatedBoy } from './do-what-i-say-emir.js';
// The foreground stays part of the room, including while choosing a different
// object. Keep the keys separate from the cabinet so they can travel under
// Emir's fingers. Static painted parts share one draw per piece of furniture.
export function makeRoomExtras(env) {
    const {T,world,group,shape,block,shadow,clock,entrance,light,chest,v,phase,mix,reach,bounds,camera}=env;
    const {sin,cos,PI}=Math;
    const roomSet=group(world);
    const child=makeSeatedBoy(env,roomSet);
    const table=group(roomSet);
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

    // An open apron leaves space under the table for the cushion and knees.
    for(const x of [-.721,.721])for(const z of [-.719,.719]) {
        block(table,.123,1.2,.123,walnut,x,.607,z);
        block(table,.139,.081,.139,brass,x,.086,z);
        block(table,.141,.136,.141,0xb76832,x,1.028,z);
    }
    block(table,1.588,.069,1.581,walnut,0,1.106,0);
    block(table,1.75,.106,1.816,0xb6652d,0,1.19,0);
    block(table,1.77,.044,1.842,brass,0,1.246,0);
    block(table,1.793,.06,1.866,0xe99b4c,0,1.293,0);
    for(const [i,color] of [0x164e59,0xbb3420].entries()) {
        const y=1.35+i*.105;
        for(const a of [-1,1])block(table,.601,.023,.756,color,-.39,y+.038*a,-.24);
        block(table,.574,.059,.716,ivory,-.382,y,-.244);
        block(table,.597,.09,.042,color,-.39,y,-.607);
    }
    block(table,.69,.021,.90,ivory,.31,1.343,.186);
    for(let i=0;i<4;i++)block(table,.46,.008,.014,0x99b1a3,.31,1.357,.116+.105*i);
    bake(table);
    shadow(table,0,.011,0,3.525,3.07,.57);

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
    // Lower the seat to Emir's knee height but keep the back rail in reach.
    for(const piece of chair.children) {
        const y=piece.position.y;
        if(y<1.11) {
            piece.position.y*=.632;
            piece.scale.y*=.632;
        } else {
            piece.position.y=.703+(y-1.11)*1.18;
            piece.scale.y*=1.18;
        }
    }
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
    const center=id=>objects[id].localToWorld(v(0,({piano:1,chair:1.006,clock:.707,flower:1.29})[id],0));
    function pose({room,lean,distant,compressed:c,view,tilt,action,state,reduced,drag,time,ratio}) {
        roomSet.visible=room;
        if(!room)return tilt;
        const {id,verb,t=0}=action||{};
        const play=verb==='play',find=verb==='find',pull=verb==='pull';
        const sit=verb==='sit',stand=verb==='stand';
        const pulling=drag||action?.drag;
        const start=pulling?.id==='chair'?pulling.distance*.40:0;
        const chairOut=pull?mix(start,1,phase(t,.333,.677)):state.chair?1:start;
        const scale=1-.28*c;
        const level=.062, station=1.055+.694*c;
        piano.position.set(-2.36*scale,level,.68+.472*c);
        piano.rotation.y=-.094;
        piano.scale.setScalar(.889*scale);
        table.scale.setScalar(scale);
        table.position.set(-.156*scale,level,station);
        chair.rotation.y=-1.33;
        chair.scale.setScalar(scale);
        chair.position.set((1.02+.97*chairOut)*scale,level,station+(.091-.236*chairOut)*scale);
        flower.position.set((3.48-.18*c)*scale,level,.72+.096*c);
        flower.scale.setScalar(.704*scale);
        flower.rotation.y=-.188;
        roomSet.updateMatrixWorld();

        // Cut to the open side of the table for the two body commands.
        // Keep the lens and floor still so the change in posture is visible.
        const sideView=state.chair==='pull'||state.chair==='sit';
        const home=v(0,4.39+1.07*c,8.21+.12*c);
        const move=distant&&!reduced?lean:0;
        view.lerp(home,1-move);
        tilt=mix(.233+.084*c,tilt,move);
        let seat=null, weight=0;
        if(sideView) {
            const lower=phase(t,.177,.777),rise=phase(t,.215,.821);
            seat=sit?lower+.027*sin(PI*phase(t,.744,.944)):stand?1-rise:Number(state.chair==='sit');
            weight=sit?phase(t,.05,.493)*(1-phase(t,.517,.907)):
                stand?phase(t,.03,.303)*(1-phase(t,.335,.844)):0;
            if(reduced)weight=0;
            view.set(1.018*scale,level+2.32*scale,station+6.19*scale);
            camera.fov=Math.max(48,360/PI*Math.atan(.39/ratio));
            camera.updateProjectionMatrix();
            tilt=.098;
        }
        child.pose(chair,scale,seat,.047*(seat||0)+.398*weight,weight,reduced?0:time);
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
        } else if(pull&&!reduced) {
            const touch=phase(t,.104,.306)*(1-phase(t,.714,.873));
            const grip=phase(t,.22,.32)*(1-phase(t,.68,.78));
            const aim=chair.position.clone().add(v(-.056-.61*chairOut,2.425,3.76+.642*c).multiplyScalar(scale));
            view.lerp(aim,lean);
            tilt=mix(tilt,.312,lean);
            const target=chair.localToWorld(v(-.025,1.617+.098*(1-grip),-.389));
            reach(1,view,target,v(-.096,-.075,-.19),v(-.57,1.03,.91),
                touch,.96*grip,5,1.31*scale,1.35*scale);
        } else if(find||(reduced&&action&&!sideView)) {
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
        const boy=child.target();
        if(boy)hits.boy=boy;
        for(const [id,w,h] of [['clock',1.49,1.49],['piano',2.87,1.85],['chair',1.36,2.17],['flower',1.29,2.42]]) {
            const s=objects[id].scale.x;
            hits[id]=bounds(center(id),w*s,h*s);
        }
        if(boy) {
            // Keep the seat/back and torso separately tappable on narrow phones.
            const r=hits.chair;
            r.x+=r.w*.163;
            r.w=Math.min(r.w,(r.x-boy.x)*1.52);
            boy.w=Math.min(boy.w,(r.x-boy.x)*1.52);
        } else {
            // The chair back overlaps the cupboard in projection after a
            // pull. Leave a finger-width area around the cupboard knobs.
            const r=hits.chair, cab=hits.cupboard;
            if(Math.abs(r.x-cab.x)<(r.w+cab.w)/2) {
                const trim=Math.min(r.h*.24,Math.max(0,cab.y+Math.min(23,cab.h*.3)-(r.y-r.h/2)));
                r.y+=trim/2;
                r.h-=trim;
            }
        }
    }
    return {pose,targets};
}
