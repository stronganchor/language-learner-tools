// A miniature set for the recorded descriptions. Either chair works for a
// singular description. The two gaps distinguish the two "between" prompts.
export function makePlaces({T,world,group,shape,block,oval,shadow,timber,v,phase,mix,bounds,camera}) {
    const table=group(world), wood=0x99462c, gold=0xffbf53;
    const {sin,PI,abs,max,min}=Math;
    const base=1.04;
    block(table,7.9,.27,5.6,wood,0,base-.146,1.32);
    block(table,7.9,.02,5.6,timber,0,base-.013,1.32);
    block(table,7.40,.016,5.28,gold,0,base,1.32);
    block(table,7.32,.021,5.20,0x22575a,0,base,1.32);
    block(table,7.03,.027,4.93,0x408588,0,base,1.32);

    function pole(parent,x,y,z,h,r,paint) {
        return shape(parent,new T.CylinderGeometry(r,r*.91,h,16),paint,x,y,z);
    }
    const marks={};
    function spot(id,x,y,z) {
        const centre=v(x,base+y+.022,z);
        const ring=group(table,centre.x,centre.y,centre.z);
        pole(ring,0,0,0,.01,.283,0x286265);
        shape(ring,new T.TorusGeometry(.26,.021,6,36),0xffe6a6,0,.012,0).rotation.x=PI/2;
        marks[id]=centre;
    }
    for(const [x,suffix] of [[-2.15,''],[.04,'2']]) {
        const chair=group(table,x,base,1.37);
        chair.rotation.y=-.48;
        shadow(chair,0,.028,0,1.73,1.44,.47);
        for(const s of [-1,1]) {
            for(const end of [-1,1]) {
                const h=end<0?1.67:.94;
                pole(chair,.393*s,h/2,.36*end,h,.064,wood);
                pole(chair,.393*s,.088,.36*end,.106,.071,gold);
            }
            oval(chair,.08,.08,.08,gold,.393*s,1.68,-.36);
            block(chair,.064,.07,.756,wood,.393*s,.335,0);
        }
        block(chair,1.014,.123,.928,wood,0,.961,0);
        block(chair,1.046,.09,.96,gold,0,1.043,0);
        block(chair,.88,.252,.08,wood,0,1.507,-.36);
        block(chair,.91,.054,.104,gold,0,1.64,-.36);
        oval(chair,.09,.09,.022,gold,0,1.509,-.308);
        spot('on'+suffix,x,1.08,1.37);
        spot('under'+suffix,x-.09,0,1.575);
        spot('front'+suffix,x-.253,0,2.89);
        spot('behind'+suffix,x+1.127,0,-.753);
    }
    spot('between',-1.062,0,1.37);
    spot('beside',1.087,0,1.37);
    const box=group(table,2.28,base,1.37);
    shadow(box,0,.022,0,2.13,1.71,.62);
    block(box,1.24,.13,1.08,0x712930,0,.084,0);
    for(const s of [-1,1]) {
        block(box,1.32,.59,.078,0xc84128,0,.313,s*.54);
        block(box,.08,.59,1.1,0x98282b,.62*s,.313,0);
        block(box,1.37,.077,.11,gold,0,.627,s*.54);
        block(box,.109,.077,1.08,gold,.628*s,.627,0);
        block(box,.097,.53,.055,0xff8550,.565*s,.33,.588);
    }
    block(box,.27,.115,.075,gold,0,.469,.592);
    spot('inside',2.28,.145,1.37);
    const home=v(1.853,base+.093,2.995);
    shadow(table,home.x,base+.023,home.z,1.32,1,.58);
    pole(table,home.x,base+.055,home.z,.055,.46,0xffeac1);
    shape(table,new T.TorusGeometry(.427,.042,9,40),0xf2a337,home.x,base+.083,home.z).rotation.x=-PI/2;
    const fruit=group(world);
    const appleRed=new T.MeshStandardMaterial({color:0xe52519,roughness:.32});
    for(const s of [-1,1])oval(fruit,.195,.232,.242,appleRed,s*.094,.251,0).rotation.z=-s*.18;
    pole(fruit,.016,.478,0,.208,.025,0x5c361e).rotation.z=-.27;
    oval(fruit,.131,.059,.071,0x96ce28,-.074,.534,.012).rotation.z=-.474;
    oval(fruit,.025,.044,.012,0xffd990,-.155,.365,.189).rotation.z=-.22;
    const fruitShadow=shadow(world,0,0,0,.804,.552,.66);
    const centre=v(0,.24,0);
    function clearSeat(spot,point) {
        // A low placement slides in through the opening between the front legs.
        return spot?.startsWith('under')?point.clone().add(v(-.34,0,.63)):point;
    }
    function pose({places,view,tilt,action,state,reduced,drag,ratio,sw,sh}) {
        table.visible=fruit.visible=fruitShadow.visible=places;
        if(!places)return tilt;
        const narrow=max(0,min(1,(1.32-ratio)/.74));
        view.set(0,4.62+narrow*.56,6.68+.07*narrow);
        camera.fov=max(63,360/PI*Math.atan(.548/ratio));
        camera.updateProjectionMatrix();
        const start=marks[state.apple]||home;
        const target=marks[action?.spot];
        const a=fruit.position.copy(start);
        const hold=action?.drag||drag;
        const carried=hold?.id==='apple';
        let scale=1;
        if(carried) {
            // Project the fruit onto a plane in front of the set. Keep it the
            // same apparent size while the learner carries it across the props.
            const p=a.clone().add(centre).project(camera);
            p.x+=hold.dx*2/sw;
            p.y-=hold.dy*2/sh;
            const dest=p.unproject(camera);
            scale=mix(1,.45,hold.extend);
            a.copy(view).lerp(dest,scale).addScaledVector(centre,-scale);
        }
        if(target) {
            const u=phase(action.t,.012,.816);
            const exit=carried?a.clone():clearSeat(state.apple,start);
            const enter=clearSeat(action.spot,target);
            const from=exit===start||carried?0:.22;
            const to=enter===target?1:.78;
            const flight=phase(u,from,to);
            if(u<from)a.lerp(exit,u/from);
            else if(u>to)a.copy(enter).lerp(target,(u-to)/(1-to));
            else {
                a.copy(exit).lerp(enter,flight);
                // Leave enough clearance above the backrests on long moves.
                const lift=sin(flight*PI);
                a.y+=lift*(carried?.56:reduced?.42:1.73);
            }
            scale=mix(scale,1,flight);
            fruit.rotation.z=.19*sin(u*PI);
        } else fruit.rotation.z=0;
        fruit.scale.setScalar(scale);
        fruitShadow.position.copy(a);
        fruitShadow.position.y=target&&action.t>.43?target.y+.022:start.y+.022;
        fruitShadow.material.opacity=max(0,.67-.51*abs(a.y-fruitShadow.position.y));
        return .434+.036*narrow;
    }
    function targets(hits) {
        for(const [id,point] of Object.entries(marks)) {
            hits[id]=bounds(point.clone().add(v(0,id==='inside'?.29:.038,0)),.77,.51);
        }
        hits.apple=bounds(fruit.position.clone().add(v(0,.25,0)),.661,.70);
    }
    return {pose,targets};
}
