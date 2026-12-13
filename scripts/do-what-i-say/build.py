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
src=src.replace('angles=(17-3*j,1,-28)','angles=(-66,-124,-172)')
exec(src,hands.__dict__)
fist=boy.shape_key_add(name='Knock',from_mix=False)
fist.data.foreach_set('co',[q for p in hands.form('grip',True)[0] for q in (-p.x*.828,p.y*.922,p.z*.887)])
for ob in s.objects:
    for mod in ob.modifiers:
        if mod.type=='SUBSURF':
            mod.levels=min(mod.levels,1)
    if ob.type=='CURVE':
        ob.data.bevel_resolution=0
        ob.data.resolution_u=min(ob.data.resolution_u,4)
    elif ob.type=='MESH' and ob!=boy and ob.name not in ('Yen • left','Teacher • Left hand') and ob.name not in ('Cavity','Teeth','Lower lip','Upper lip') and len(ob.data.polygons)>80:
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
        tr=(palm if ob==boy else up@base.matrix_world.inverted()@e.matrix_world)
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
receiving=[O['Yen • left'],O['Teacher • Left hand']]
group('body',model,[o for o in model.children_recursive if o not in face+scarf+receiving],.32)
group('arm',model,receiving,.12)
sleeve,hand=receiving
wrist=hand.parent
wrist.animation_data_clear()
sleeve.data.shape_keys.animation_data_clear()
hand.data.shape_keys.animation_data_clear()
for k in hand.data.shape_keys.key_blocks:k.value=0.
shoulder=V((.531,0,3.492))
rest=arms.frames(shoulder,*arms.simple(1)[:2])
e,w=arms.solve(shoulder,V((.78,-.92,2.79)))
frame=arms.frames(shoulder,e,w)
wrist.location=w
wrist.rotation_quaternion=arms.axes(V((-.29,-1,.12)),V((0,0,-1)))
for i,k in enumerate(list(sleeve.data.shape_keys.key_blocks)[1:]):
    k.value=frame[i//3][i%3]-rest[i//3][i%3]
morph('arm',model,receiving)
model['Mouth']=1.
model.update_tag()
morph('mouth',head,lips)
group('hand',boy,[boy],.04)
for name in ['Point','Swing','Knock']:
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
            group(part,sub,below(sub),.15)
            obs=[o for o in obs if o not in below(sub)]
    group(k,obj,obs,.16 if k not in ('carpet','curtains') else 0)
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
