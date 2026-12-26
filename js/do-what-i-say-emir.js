// The movie's neutral pose uses +Y up and +Z forward. Keep the shoes fixed
// while shifting weight over them. Only the two short joint bands blend.
export function makeSeatedBoy({T,group,model,shadow,v,mix,phase,bounds},room) {
    const root=group(room);
    const body=model(root,'emirBody'), head=model(root,'emirHead');
    const sides=[-1,1];
    const hip=v(0,1.394,-.0068), neck=v(0,2.635,.052);
    const restAnkle=v(0,.289,-.0109), restKnee=v(0,.794,.0278);
    const thigh=restKnee.distanceTo(hip), shin=restKnee.distanceTo(restAnkle);
    const shadowBody=shadow(root,0,.014,.14,1.96,1.42,.52);
    for(const side of sides)shadow(root,side*.245,.016,.101,.65,.996,.82);

    // Preserve the original mesh and shading. Bind each sleeve and trouser
    // to its two moving segments in the same space as the exported figure.
    function limb(name,centre,width) {
        const mesh=model(root,name);
        mesh.frustumCulled=false;
        const {position,normal}=mesh.geometry.attributes;
        const p=position.clone(), n=normal.clone();
        const weights=Float32Array.from({length:p.count},(_,i)=>phase(p.getY(i),centre-width,centre+width));
        const a=v(), b=v();
        return (proximal,distal)=>{
            for(let i=0;i<p.count;i++) {
                const amount=weights[i];
                a.fromBufferAttribute(p,i);
                b.copy(a).applyMatrix4(proximal);
                a.applyMatrix4(distal).lerp(b,amount);
                position.setXYZ(i,a.x,a.y,a.z);
                a.fromBufferAttribute(n,i);
                b.copy(a).transformDirection(proximal);
                a.transformDirection(distal).lerp(b,amount).normalize();
                normal.setXYZ(i,a.x,a.y,a.z);
            }
            position.needsUpdate=normal.needsUpdate=true;
        };
    }
    const limbs=sides.map(s=>{
        const suffix=s<0?'L':'R';
        model(root,'emirFoot'+suffix);
        return {s,leg:limb('emirLeg'+suffix,.794,.125),arm:limb('emirArm'+suffix,1.819,.123),
            shoulder:v(.327*s,2.298,-.004),elbow:v(.403*s,1.819,.0785)};
    });
    function pivot(src,dst,pitch,roll=0,yaw=0) {
        const matrix=new T.Matrix4().makeRotationFromEuler(new T.Euler(pitch,yaw,roll,'YXZ'));
        return matrix.setPosition(dst.clone().sub(src.clone().applyMatrix4(matrix)));
    }
    function direction(a,b) {
        return Math.atan2(b.z-a.z,b.y-a.y);
    }
    let previous, height;
    function pose(chair,scale,seat,angle,weight,time) {
        root.visible=seat!==null;
        if(!root.visible)return;
        root.position.copy(chair.position);
        root.quaternion.copy(chair.quaternion);
        root.scale.setScalar(.92*scale);
        root.translateZ(.704*root.scale.x);
        const key=seat+':'+angle+':'+weight;
        if(key!==previous) {
            previous=key;
            const pelvis=v(0,mix(hip.y,.955,seat),hip.z-.627*seat);
            shadowBody.position.z=pelvis.z;
            const torso=pivot(hip,pelvis,angle);
            torso.decompose(body.position,body.quaternion,body.scale);
            const d=pelvis.distanceTo(restAnkle);
            const projection=(thigh*thigh-shin*shin+d*d)/(2*d);
            const bend=Math.sqrt(Math.max(0,thigh*thigh-projection*projection));
            const axis=restAnkle.clone().sub(pelvis).normalize();
            const knee=pelvis.clone().addScaledVector(axis,projection).addScaledVector(v(0,axis.z,-axis.y),bend);
            const upper=pivot(hip,pelvis,direction(pelvis,knee)-direction(hip,restKnee));
            const lower=pivot(restAnkle,restAnkle,direction(restAnkle,knee)-direction(restAnkle,restKnee));
            for(const {s,leg,arm,shoulder,elbow} of limbs) {
                leg(upper,lower);
                const armTop=pivot(shoulder,shoulder.clone().applyMatrix4(torso),
                    -.038*seat+.465*weight,-s*.135*seat);
                const armBase=pivot(elbow,elbow.clone().applyMatrix4(armTop),
                    -.738*seat+.103*weight,-s*.237*seat);
                arm(armTop,armBase);
            }
            height=pelvis.y+.857;
            neckPosition.copy(neck).applyMatrix4(torso);
        }
        const gaze=.019*Math.sin(2.48*time);
        pivot(neck,neckPosition,.039+weight*.173+gaze,.027*seat,.193+.112*seat)
            .decompose(head.position,head.quaternion,head.scale);
        root.updateMatrixWorld();
    }
    const neckPosition=v();
    function target() {
        if(root.visible)return bounds(root.localToWorld(v(0,height,.072)),1.05*root.scale.x,2.82*root.scale.x);
    }
    return {pose,target};
}
