"""Extract a compact, grouped mesh bank from the approved Ev Esyalari scene.
Run with Blender 4.5 in background with Gecisler.blend open. Output argument = folder.
"""
from pathlib import Path
import bpy, numpy as np, sys, json, gzip, math, struct
from mathutils import Matrix
from mathutils.bvhtree import BVHTree
O=bpy.data.objects
s=bpy.context.scene
s.frame_set(1)
dest=Path(sys.argv[-1])
model=O['Teacher • woman around forty']
model.animation_data_clear()
for key in ['Yaw','Pitch','Tilt','Mouth','Blink','EyeDown','EyeRight']:
    model[key]=0.
model.update_tag()
boy=O['Emir • Right hand']
boy.data.shape_keys.animation_data_clear()
for k in boy.data.shape_keys.key_blocks:k.value=0.
# Additional curled pose for knocking, on the film's original connected cage.
from mathutils import Vector as V
lib=Path(bpy.data.filepath).parent
sys.path[:0]=[str(lib),str(lib.parent/'atelier'),str(lib.parent/'home')]
import hands,arms
src=(lib/'hands.py').read_text(encoding='utf8')
src=src[src.index('def form('):src.index('def sculpt(')]
# Keep the exact ring topology and warmth attributes from the film. Re-pose
# each digit at the three interphalangeal bends, including a separate thumb
# path for opposing a curved surface, a small pull bead, or a doorknob.
def fingers(name,angles,thumb):
    code=src.replace('angles=(17-3*j,1,-28)','angles='+angles)
    code=code.replace('digit(loop,list(map(V,knots[style]))','digit(loop,list(map(V,'+repr(thumb)+'))')
    scope=dict(vars(hands))
    exec(code,scope)
    pts=scope['form']('grip',True)[0]
    pose=boy.shape_key_add(name=name,from_mix=False)
    pose.data.foreach_set('co',[q for p in pts for q in (-p.x*.828,p.y*.922,p.z*.887)])
fingers('Knock','(-70+2*j,-130,-168)',[
    (.08,-.03,.08),(.10,-.056,.085),(.13,-.079,.071),(.15,-.095,.06),
    (.17,-.111,.039),(.181,-.119,.022),(.185,-.119,.005),(.187,-.117,-.005)])
fingers('Scoop','(-22+3*j,-48+3*j,-73+4*j)',[
    (.076,-.026,.089),(.083,-.045,.102),(.097,-.068,.116),(.109,-.096,.124),
    (.12,-.124,.122),(.128,-.15,.11),(.135,-.163,.097),(.14,-.167,.089)])
fingers('Pinch','[(-55,-112,-158),(-48,-95,-147),(-26,-69,-118),(-10,-57,-119)][j]',[
    (.085,-.018,.085),(.104,-.041,.104),(.13,-.065,.118),(.162,-.087,.127),
    (.194,-.109,.129),(.216,-.13,.119),(.232,-.142,.099),(.238,-.146,.085)])
fingers('Clasp','(-32+2*j,-93,-142)',[
    (.085,-.021,.082),(.106,-.047,.093),(.120,-.069,.097),(.142,-.095,.094),
    (.155,-.115,.088),(.165,-.13,.079),(.176,-.141,.065),(.189,-.144,.052)])
child=O['Emir • guide']
child_head=O['Look • head pivot']
for pivot in [O['Torso and head'],child_head]:
    pivot.animation_data_clear()
    pivot.rotation_euler=(0,0,0)
O['Steps • Emir • guide'].data.pose_position='REST'
# Keep the top of the jeans inside the hoodie after the two surfaces are
# simplified independently, especially at the back as Emir turns to sit.
O['Hips'].scale.x=.375
O['Hips'].scale.y=.237
corneas={o for o in child_head.children_recursive if o.name.startswith('Eye.')}
for ob in s.objects:
    for mod in ob.modifiers:
        if mod.type=='SUBSURF':
            mod.levels=min(mod.levels,1)
    if ob in corneas:
        ob.modifiers.new('Iris detail','SUBSURF').levels=1
    elif ob.type=='CURVE':
        ob.data.bevel_resolution=0
        ob.data.resolution_u=min(ob.data.resolution_u,4)
    elif ob.type=='MESH' and not ob.name.startswith(('Yen •','Teacher •','Emir •')) and ob.name not in ('Cavity','Teeth','Lower lip','Upper lip') and len(ob.data.polygons)>80:
        if ob.name.startswith(('Hemming','Stepped','Raised','Carved','Cabinet','Casework')):continue
        r=ob.modifiers.new('Interactive detail','DECIMATE')
        r.ratio=.34 if len(ob.data.polygons)>900 else .55
bpy.context.view_layer.update()
dg=bpy.context.evaluated_depsgraph_get()
# Coordinates face the viewer, with +Y up. Emir's palm faces left.
up=Matrix(((1,0,0,0),(0,0,1,0),(0,-1,0,0),(0,0,0,1)))
palm=Matrix(((0,1,0,0),(0,0,1,0),(1,0,0,0),(0,0,0,1)))
def color(mat):
    if mat and mat.use_nodes:
        node=mat.node_tree.nodes.get('Principled BSDF')
        if node:
            c=node.inputs['Base Color'].default_value
            return c[:3]
    return mat.diffuse_color[:3] if mat else [.3,.3,.3]
def read(data,key,n=3,dtype=np.float32):
    vals=np.empty(len(data)*n,dtype)
    data.foreach_get(key,vals)
    return vals.reshape((-1,n))
def gather(objects,base):
    ps=[];ns=[];cs=[];ts=[];start=0
    for ob in objects:
        if ob.type not in ('CURVE','MESH'):continue
        e=ob.evaluated_get(dg)
        m=e.to_mesh()
        tr=(palm if ob==boy and base==boy else up@base.matrix_world.inverted()@e.matrix_world)
        if ob in corneas:
            # The film paints both irises in a shader. Sample its radial
            # colour ramp and two catchlights on the open, forward-facing eye.
            x,_,z=read(m.vertices,'co').T*np.array([[.128],[0],[.1035]])
            ramp=next(a.color_ramp for a in m.materials[0].node_tree.nodes if a.type=='VALTORGB')
            iris=np.array([ramp.evaluate(r)[:3] for r in np.hypot(x,z).tolist()])
            for u,w,r in [(-.025,.034,.018),(.029,-.019,.007)]:
                iris[np.hypot(x-u,z-w)<r]=[1,.991,.935]
        m.transform(tr)
        m.update()
        m.calc_loop_triangles()
        p=read(m.vertices,'co')
        n=read(m.vertices,'normal')
        t=read(m.loop_triangles,'vertices',3,np.int32)
        if len(t)==0:
            e.to_mesh_clear()
            continue
        if tr.to_3x3().determinant()<0:n*=-1;t=t[:,::-1]
        materials=np.array([color(mat) for mat in m.materials] or [[.2,.2,.2]])
        ids=np.zeros(len(p),int)
        ids[t]=read(m.loop_triangles,'material_index',1,np.int32)
        c=materials[ids]
        if ob in corneas:c=iris
        for attr in m.color_attributes:
            if attr.domain=='POINT' and attr.name in ('warmth','fingertips'):
                c=read(attr.data,'color',4)[:,:3]
        ps.append(p);ns.append(n);cs.append(c);ts.append(t+start)
        start+=len(p)
        e.to_mesh_clear()
    return [np.concatenate(a) for a in (ps,ns,cs,ts)]
def below(name):
    return list(O[name].children_recursive)
groups={}
def group(key,base,objects,ao=0):
    groups[key]=[gather(objects,O[base] if isinstance(base,str) else base),[],ao]
def morph(key,base,objects):
    bpy.context.view_layer.update()
    m=gather(objects,base)
    assert m[0].shape==groups[key][0][0].shape
    groups[key][1].append(m)
head=O['Head • look']
face=below(head.name)
eyes=[o for o in face if o.name.startswith(('Eye','Closed lash'))]
lips=[O[n] for n in ('Cavity','Lower lip','Upper lip','Teeth')]
scarf=[o for o in model.children_recursive if o.parent.name=='Shoulders' and o.name.startswith(('Crosswise','Diagonal','Fold over','Hand-rolled','Inner turn','Oya','Scalloped','Yazma'))]
group('face',head,[o for o in face if o not in eyes+lips]+scarf,.17)
group('mouth',head,lips)
group('lashes',head,[o for o in eyes if o.name.startswith('Eyelash')])
# A two-arm exchange. Solve a succession of elbow/wrist frames on the
# original clothing rig; do not interpolate straight through the torso.
receiving=[O[n] for n in ['Yen • left','Teacher • Left hand','Yen • right','Teacher • Right hand']]
group('body',model,[o for o in model.children_recursive if o not in face+scarf+receiving],.32)
group('arm',model,receiving,.105)
def prepare_arm(side):
    sleeve,hand=receiving[:2] if side>0 else receiving[2:]
    wrist=hand.parent
    rest_rot=wrist.rotation_quaternion.copy()
    wrist.animation_data_clear()
    sleeve.data.shape_keys.animation_data_clear()
    hand.data.shape_keys.animation_data_clear()
    for k in hand.data.shape_keys.key_blocks:k.value=0.
    shoulder=V((side*.531,0,3.492))
    rest=arms.frames(shoulder,*arms.simple(side)[:2])
    def pose(y,z,x,facing,grip):
        # Target, finger and knuckle vectors expressed in camera coordinates.
        aim=V((x,-y,z))
        delta=aim-shoulder
        length=min(delta.length,arms.UPPER+arms.LOWER-.002)
        axis=delta.normalized()
        h=(arms.UPPER**2-arms.LOWER**2+length**2)/(2*length)
        pole=V((side*.61,.56,-1))
        elbow=shoulder+axis*h+(pole-axis*pole.dot(axis)).normalized()*math.sqrt(max(0,arms.UPPER**2-h*h))
        end=shoulder+axis*length
        frame=arms.frames(shoulder,elbow,end)
        wrist.location=end
        finger=V((-side*.41,-.91,.17))
        knuckles=V((.46,.05,-side*.89))
        wrist.rotation_quaternion=rest_rot.slerp(arms.axes(finger,finger.cross(knuckles)),facing)
        hand.data.shape_keys.key_blocks['Swing'].value=grip
        for i,k in enumerate(list(sleeve.data.shape_keys.key_blocks)[1:]):
            k.value=frame[i//3][i%3]-rest[i//3][i%3]
    return pose
left=prepare_arm(1)
right=prepare_arm(-1)
# Lift from the hip, offer open palms, bear the weight, draw the toy in.
for l,r in [
    ((.64,2.43,.79,.32,.08),(.54,2.32,-.765,.21,.10)),
    ((.92,2.66,.54,.76,.04),(.86,2.59,-.63,.66,.05)),
    ((1.09,2.79,.322,1,0),(1.084,2.79,-.322,1,0)),
    ((1.06,2.755,.268,1,.47),(1.06,2.755,-.268,1,.45)),
    ((.78,2.88,.296,1,.56),(.78,2.88,-.236,1,.53)),
]:
    left(*l)
    right(*r)
    morph('arm',model,receiving)
model['Mouth']=1.
model.update_tag()
morph('mouth',head,lips)
group('hand',boy,[boy],.04)
for name in ['Point','Swing','Knock','Scoop','Pinch','Clasp']:
    k=boy.data.shape_keys.key_blocks[name];k.value=1.
    morph('hand',boy,[boy])
    k.value=0.
for k,obj in [('lamp','Çıla • porcelain and pleated linen'),('cabinet','Cherry • cupboards and two drawers'),('doorcase','Ber • carved wooden door'),('window','Pencıra • valley casement'),('curtains','Perde • gathered linen'),('carpet','Flatweave • 0'),('bench','Sedir • window seat'),('jug','İbrik • copper water jug'),('clock','Sâ’ât • wall clock')]:
    obs=below(obj)
    if k=='lamp':
        light=[o for o in obs if o.name.startswith(('Forty','Top diffuser'))]
        group('shade',obj,light)
        obs=[o for o in obs if o not in light]
    if k=='window':obs=[o for o in obs if not o.name.startswith('window |')]
    for part,sub in [('door','Door • left pivot'),('west','West • cupboard hinge'),('east','East • cupboard hinge')]:
        if O[sub] in obs:
            pieces=below(sub)
            if part=='door':
                handle=O['Handle']
                group('lever',sub,[handle],.06)
                pieces.remove(handle)
            group(part,sub,pieces,.15)
            obs=[o for o in obs if o not in below(sub)]
    group(k,obj,obs,.16 if k not in ('carpet','curtains') else 0)

# Keep the child's standing rest coordinates on every part. The room can
# flex the continuous denim and sleeves about the original knee and elbow,
# while each shoe and its cuff rotate together about the ankle.
bpy.context.view_layer.update()  # Release the last first-person clasp.
torso=O['Torso and head']
shoulders=[o for o in torso.children if o.name.startswith('Stride • shoulder')]
group('emirBody',child,[O['Hips']]+[o for o in torso.children if o not in shoulders+[child_head]],.16)
group('emirHead',child,[o for o in child_head.children_recursive if not o.name.startswith('Blink')],.095)
for shoulder in shoulders:
    side='L' if shoulder.location.x<0 else 'R'
    group('emirArm'+side,child,shoulder.children_recursive,.065)
for leg in child.children:
    if not leg.name.startswith('Leg.'):continue
    side='L' if leg.location.x<0 else 'R'
    ankle=next(o for o in leg.children if o.name.startswith('Ankle • contact'))
    group('emirLeg'+side,child,[o for o in leg.children if o!=ankle],.055)
    group('emirFoot'+side,child,ankle.children_recursive,.09)
floor=min(groups['emirFoot'+side][0][0][:,1].min() for side in 'LR')
for key,(mesh,_,_) in groups.items():
    if key.startswith('emir'):mesh[0][:,1]-=floor

def shade(p,n,c,t,r):
    if r==0:return c
    b=BVHTree.FromPolygons(p.tolist(),t.tolist(),all_triangles=True)
    # Deterministic hemisphere estimate of soft contact shadows.
    dirs=[]
    for j in range(32):
        a=j*2.39996323;y=j/16-.97;u=math.sqrt(1-y*y)
        dirs.append((math.cos(a)*u,y,math.sin(a)*u))
    values=[]
    for pt,(x,y,z) in zip((p+n*.003).tolist(),n.tolist()):
        d=0.
        for u,v,w in dirs:
            dot=x*u+y*v+z*w
            if dot>.06:
                dist=b.ray_cast(pt,(u,v,w),r)[3]
                if dist is not None:d+=dot*(1-dist/r)
        values.append(max(.43,1-d*.082))
    return c*np.asarray(values)[:,None]
idx={};data=bytearray()
for name,((p,n,c,t),morphs,ao) in groups.items():
    print(name,len(p),len(t),p.min(0).round(3),p.max(0).round(3),'color',c.mean(0).round(2),flush=True)
    c=shade(p,n,c,t,ao)
    assert abs(p).max()<7.999
    idx[name]=[len(p),t.size,len(morphs)]
    for a,b in [(p,n)]+[(x[0],x[1]) for x in morphs]:
        data+=np.rint(a*4096).astype('<i2').tobytes()
        data+=np.rint(b.clip(-1,1)*127).astype('i1').tobytes()
    data+=np.rint(np.sqrt(c.clip(0,1))*255).astype('u1').tobytes()
    data+=t.astype('<u2' if len(p)<65536 else '<u4').tobytes()
meta=json.dumps(idx,separators=(',',':')).encode()
buf=struct.pack('<I',len(meta))+meta+data
packed=gzip.compress(buf,compresslevel=7,mtime=0)
(dest/'ev.bin').write_bytes(packed)
print('bytes',len(packed))
