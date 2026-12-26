"""Build Hungry Monsters in Blender 4.5. See README.md for the export steps.
Z up, -Y towards the audience, units in metres. Every face has a real
mouth cavity. The Closed jaw shape key deforms its lining and lower lip.
"""
import bpy
import struct
import json
from collections import defaultdict
from math import sin, cos, pi, tau, sqrt, exp
from mathutils import Vector, Euler
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
OUT = ROOT / 'media/hungry-monsters'
OUT.mkdir(parents=True, exist_ok=True)
bpy.ops.wm.read_factory_settings(use_empty=True)
scene = bpy.context.scene
parts, materials = defaultdict(list), {}


def make(name, paint, verts, faces, closed=None):
    geo = bpy.data.meshes.new(name)
    geo.from_pydata(verts, [], faces)
    geo.update()
    for poly in geo.polygons:
        poly.use_smooth = True
    obj = bpy.data.objects.new(name, geo)
    scene.collection.objects.link(obj)
    color = paint if isinstance(paint, str) else paint[0]
    if color not in materials:
        material = bpy.data.materials.new(color)
        material.diffuse_color = [pow(c / 255, 2.2) for c in bytes.fromhex(color)] + [1]
        materials[color] = material
    geo.materials.append(materials[color])
    if closed:
        obj.shape_key_add(name='Open')
        key = obj.shape_key_add(name='Closed jaw')
        for v, co in zip(key.data, closed):
            v.co = co
    parts[name].append((obj, paint))


def grid(name, paint, rows, closed=None, cyclic=True, flip=False):
    n = len(rows[0])
    faces = []
    for k in range(0, n*(len(rows)-1), n):
        for i in range(n if cyclic else n-1):
            a, b = k+i, k+(i+1)%n
            quad = [a, b, b+n, a+n]
            faces.append(quad[::-1] if flip else quad)
    make(name, paint, [p for row in rows for p in row], faces,
         [p for row in closed for p in row] if closed else None)


def orb(name, color, center, size, n=14, rot=(0,0,0), power=1):
    # Shared poles, with a superellipse option for plush limbs and bow loops.
    matrix = Euler(rot).to_matrix()
    points, faces = [], []
    for j in range(n//2+1):
        u = pi*(j/(n//2)-.5)
        for i in range(1 if j in (0,n//2) else n):
            v = tau*i/n
            xyz = (cos(v)*cos(u), sin(v)*cos(u), sin(u))
            points.append(Vector(center)+matrix @ Vector([(1 if x>0 else -1)*abs(x)**power*s for x,s in zip(xyz,size)]))
    for i in range(n):
        j = (i+1)%n
        faces.append((0,1+j,1+i))
        for k in range(1,len(points)-n-1,n):
            faces.append((k+i,k+j,k+j+n,k+i+n))
        k = len(points)-n-1
        faces.append((k+i,k+j,len(points)-1))
    make(name,color,points,faces)


def sweep(name, color, centers, radii, n=10):
    rows = []
    axis = Vector((1,0,0))
    for i,c in enumerate(centers):
        direction = (Vector(centers[min(i+1,len(centers)-1)])-Vector(centers[max(0,i-1)])).normalized()
        if abs(axis.dot(direction)) > .985:
            axis = Vector((0,1,0))
        side = direction.cross(axis).normalized()
        axis = side.cross(direction)
        rows.append([Vector(c)+radii[i]*(cos(j*tau/n)*axis+sin(j*tau/n)*side) for j in range(n)])
    grid(name,color,rows)


def blend(a,b,t):
    return bytes(round(x+(y-x)*max(0,min(1,t))) for x,y in zip(bytes.fromhex(a),bytes.fromhex(b))).hex()


def skin(tag, fur, light, dark):
    # Surface latitude bends around the smile. Both shells share the same
    # angular samples at each corner, preventing gaps as the jaw closes.
    count = 80
    angles = [(i-count//2)*tau/count for i in range(count)]
    edge = 9*tau/count
    def lips(a, closed):
        t = min(1,abs(a)/edge)
        top = 1.235 + .073*t*t
        gap = (.048 if closed else .602) * max(0,1-t*t)**.69
        return top-gap, top

    def surface(a,z,extension=0):
        latitude = (z-1.38)/1.17
        r = sqrt(max(.00001,1-latitude**2.45 if latitude >= 0 else 1-(-latitude)**2.45))
        return (sin(a)*r*(1.12-.045*latitude),-cos(a)*r*.94-extension,z)

    for upper in (False, True):
        steps = 19 if upper else 13
        def panel(closed):
            rows = []
            for j in range(steps+1):
                t = j/steps
                ring = []
                for a in angles:
                    lip = lips(a,closed)[int(upper)]
                    z = lip+(2.55-lip)*sin(t*pi/2) if upper else lip-(lip-.21)*sin((1-t)*pi/2)
                    distance = abs(z-lip)
                    rim = max(0,1-abs(a/edge)**6)
                    ring.append(surface(a,z,.047*exp(-(distance/.1)**2)*rim))
                rows.append(ring)
            return rows
        rest = panel(False)
        paint = []
        for j,row in enumerate(rest):
            for a,(x,y,z) in zip(angles,row):
                # Belly, snout, facial contact shading and side freckles.
                c = blend(fur,light,max(0,1-(x/.85)**2-(z/.94)**2)*2 if y<0 else 0)
                if y<0:
                    eye = ((abs(x)-.383)/.411)**2+((z-1.795)/.44)**2
                    c = blend(c,dark,.82*exp(-eye*.9))
                    for u,v,r in [(1.05,1.64,.105),(1.24,1.44,.075),(.97,1.47,.055),(1.35,1.86,.11)]:
                        c = blend(c,dark,.68*exp(-(((abs(a)-u)**2+(z-v)**2)/r**2)))
                    seam = j if upper else steps-j
                    c = blend(c,dark,.48*max(0,1-seam/1.2)*max(0,1-(a/edge)**8))
                paint.append(c)
        grid(tag+'Skin',paint,rest,None if upper else panel(True))

    def lining(closed):
        rows = []
        for j in range(13):
            t=j/12
            row=[]
            for i in range(-9,10):
                a=i*tau/count
                lo,hi=lips(a,closed)
                x,y,z=surface(a,lo+(hi-lo)*t,.047*max(0,1-abs(a/edge)**6))
                # Curved recessed throat, dark to give depth behind the teeth.
                row.append((x,y+.47*sin(pi*t)**.57*max(0,1-(a/edge)**2)**.6,z))
            rows.append(row)
        return rows
    colors = [blend('781841','270d28',min(j,12-j)/2.9) for j in range(13) for _ in range(19)]
    grid(tag+'Skin',colors,lining(False),lining(True),cyclic=False)
    orb(tag+'Tongue','f83766',(0,0,0),(.32,.185,.127),24)
    for s in (-1,1):
        orb(tag+'Tongue','ff6482',(.106*s,-.042,.029),(.182,.15,.104),20)
        sweep(tag+'Fangs','fffae3',[(.47*s,-.771,1.29),(.47*s,-.787,1.216),(.462*s,-.79,1.13),
                                    (.443*s,-.785,1.054),(.429*s,-.78,1.026),(.42*s,-.77,1.022)],
              [.09,.106,.076,.041,.021,.001],16)


def pointing_arm(tag, fur, light, dark):
    # Presentation pose. The curved arm joins a separate wrist at X=1 so
    # it can reach the plate without stretching the hand on narrower screens.
    arm, hand = tag+'Reach', tag+'Point'
    sweep(arm,fur,[(-.14,.095,.019),(.03,.04,0),(.24,.02,-.071),(.494,.005,-.093),
                   (.727,0,-.068),(.92,0,-.012),(1,0,0)],
          [.058,.169,.168,.151,.144,.139,.127],16)
    orb(hand,fur,(.138,0,0),(.247,.177,.214),22,power=.87)
    # The first digit is extended. Two rounded knuckles tuck into the palm.
    sweep(hand,fur,[(.164,0,.089),(.286,-.006,.12),(.399,-.006,.127),
                    (.592,-.012,.115),(.656,-.012,.116),(.687,-.011,.117),(.698,-.01,.117)],
          [.12,.113,.103,.098,.082,.045,.001],16)
    for k in range(2):
        orb(hand,dark,(.307-.069*k,-.032,-.013-.119*k),(.102,.163,.082),16)
        orb(hand,fur,(.332-.069*k,-.048,-.009-.122*k),(.109,.161,.076),18)
    orb(hand,light,(.122,-.155,-.016),(.124,.042,.115),16)
    orb(hand,fur,(.123,-.136,.103),(.096,.099,.172),18,(.31,-.63,0))


def character(tag, fur, light, dark, accent, pupil):
    male = tag=='blue'
    skin(tag,fur,light,dark)
    for s in (-1,1):
        side = str(s)
        # Golden striped, arcing horns, with softened tips.
        origin = (.707*s,-.008,2.287)
        horn = [(0,0,-.143),(.08*s,0,.036),(.185*s,.017,.146),(.249*s,.04,.25),(.281*s,.047,.343),
                (.284*s,.056,.411),(.275*s,.056,.467),(.264*s,.053,.488)]
        widths = [.23,.2,.164,.138,.099,.063,.035,.001]
        palette = ['ef8a32','ffa849','ffffbd','ffd35b','fff2af','fff8cd','fffed1','fff8cd']
        sweep(tag+'Skin',[c for c in palette for _ in range(18)],
              [Vector(origin)+Vector(q) for q in horn], widths,18)
        # Curved side locks and a tuft emerging from the crown.
        for k in range(2):
            z = 1.65-.21*k
            sweep(tag+'Skin',fur,[(.95*s,.02,z), (1.09*s,.025,z-.06), (1.216*s,.008,z-.04),
                                   (1.298*s,-.017,z+.035), (1.318*s,-.055,z+.086)],
                  [.156,.147,.10,.053,.001],12)
        # Puffy cheeks and freckles.
        orb(tag+'Skin',accent,(.774*s,-.674,1.341),(.148,.052,.079),16,(0,.12*s,.68*s))
        for x,y,z,r in [(.748,-.728,1.35,.021),(.8,-.69,1.37,.017)]:
            orb(tag+'Skin',light,(s*x,y,z),(r,r,r),10)
        # Each eye pivots around the socket. Its separate pupil follows food.
        eye=tag+'Eye'+side
        iris=tag+'Iris'+side
        orb(eye,dark,(0,.042,-.017),(.399,.277,.426),28)
        orb(eye,'fffdfa',(0,0,0),(.383,.333,.405),32)
        orb(iris,'1a1234',(0,0,0),(.258,.15,.284),32)
        orb(iris,pupil,(0,-.052,-.009),(.238,.122,.255),32)
        orb(iris,'1a132d',(0,-.084,.022),(.195,.124,.216),32)
        orb(iris,'ffffff',(-.077,-.186,.122),(.069,.038,.068),16)
        orb(iris,'ffffff',(.073,-.196,-.036),(.029,.02,.029),12)
        orb(tag+'Lid'+side,fur,(0,.047,-.023),(.375,.296,.348),26)
        sweep(tag+'Lid'+side,'2a143d',[(u*.276,-.249+.099*u*u,.046-.117*u*u) for u in [-1,-.75,-.5,-.25,0,.25,.5,.75,1]],
              [.001,.026,.033,.036,.037,.036,.033,.026,.001],10)
        if male:
            # Moustache and brows, curled into soft swoops.
            sweep(tag+'Skin','0f3162',[(0,-1.02,1.367),(.096*s,-1.03,1.358),(.197*s,-1.032,1.349),
                                       (.33*s,-1.008,1.32),(.445*s,-.98,1.305),(.54*s,-.956,1.34),
                                       (.589*s,-.94,1.394),(.588*s,-.93,1.43)],
                  [.055,.094,.101,.089,.062,.04,.019,.002],16)
            sweep(tag+'Brow'+side,'143059',[(.017*s,0,0),(.078*s,-.015,.04),(.184*s,-.008,.06),
                                           (.301*s,.009,.047),(.389*s,.035,-.013),(.414*s,.046,-.048)],
                  [.01,.054,.059,.05,.031,.002],14)
        else:
            # Three swept lashes on each eye.
            for i in range(3):
                x = .185+i*.074
                z = .303-i*.068
                sweep(eye,'351733',[(s*x,-.049,z),(s*(x+.069),-.055,z+.037),(s*(x+.118),-.064,z+.112),
                                    (s*(x+.134),-.085,z+.164-i*.02)],[.048,.046,.023,.001])
            sweep(tag+'Brow'+side,'bd2d71',[(0,0,0),(.08*s,0,.049),(.164*s,.02,.056),(.294*s,.05,-.01)],
                  [.005,.027,.029,.001],12)
        # Little kicking legs, splayed shoes and cream toe claws.
        foot=tag+'Foot'+side
        orb(foot,dark,(0,.025,.193),(.203,.214,.225),16)
        orb(foot,fur,(0,-.083,0),(.323,.378,.164),22,power=.82)
        for i in (-1,0,1):
            orb(foot,'fff0ca',(i*.132,-.4+.049*abs(i),.008),(.069,.11,.056),12,(.09,0,.15*i))
        # The arm's pivot is the shoulder. Wrist and fingers rotate with it.
        arm=tag+'Arm'+side
        sweep(arm,fur,[(0,0,.08),(.107*s,-.047,-.037),(.189*s,-.156,-.196),(.211*s,-.333,-.271),
                       (.161*s,-.506,-.278),(.068*s,-.592,-.213)],
              [.156,.187,.184,.172,.163,.143],16)
        orb(arm,fur,(.077*s,-.636,-.163),(.214,.17,.207),20)
        for i in (-1,0,1):
            orb(arm,fur,((.091+i*.105)*s,-.681,-.046-.044*abs(i)),(.081,.115,.138),14,(.34,.15*i*s,0))
        orb(arm,light,(.061*s,-.78,-.168),(.11,.036,.09),14)
        orb(arm,fur,(-.068*s,-.725,-.2),(.09,.086,.123),14,(-.2,-.61*s,0))
    pointing_arm(tag,fur,light,dark)
    orb(tag+'Skin',dark,(0,-1.036,1.434),(.131,.117,.092),22)
    orb(tag+'Skin',light,(-.035,-1.135,1.47),(.041,.016,.021),12)
    for i in (-1,0,1):
        z = 2.63-.074*abs(i)
        sweep(tag+'Skin',fur,[(.14*i,.03,2.37),(.143*i,-.007,2.445),(.17*i+.026,-.026,z-.028),
                             (.185*i+.078,-.019,z+.066),(.202*i+.141,.011,z+.099)],
              [.105,.121,.10,.045,.001],14)
    if not male:
        for s in (-1,1):
            orb('bow','ef1658',(.235*s,0,0),(.202,.101,.23),22,(0,-.18*s,.18*s),.73)
            for i in (-1,1):
                orb('bow','b30948',(.168*s,-.121,.061*i),(.127,.018,.025),14,(0,-i*s*.47,0))
        orb('bow','ff3464',(0,-.097,0),(.136,.118,.153),18,power=.83)

character('blue','169ffc','7be7ff','0753b8','60e3ff','31a9e7')
character('pink','ff68b3','ffbee0','d32368','fc3076','9e54ca')

# Miniatures used at multiple scales in the meadow.
orb('hill','89cc6b',(0,0,0),(1,1,1),30,power=.85)
orb('far','6acbbb',(0,0,0),(1,1,1),32,power=.88)
for i in range(5):
    orb('cloud','fffff8',((i-2)*.37,0,.15*cos(i*2.71)),(.54,.49,.49-.112*abs(i-2)),20)
for i,(x,z,r) in enumerate([(-.55,.18,.56),(.43,.25,.7),(0,.46,.69)]):
    orb('bush',['62be45','41b053','78ce46'][i],(x,0,z),(r,.62,r),14)
for i in range(9):
    a=i*2.39
    h= .31+.19*cos(2.112*i)
    w=.17+.13*sin(i*.75)
    sweep('grass',['98d82d','76bb24','6fb634'][i%3],
          [(0,0,-.085),(.25*w*cos(a),.25*w*sin(a),.47*h),(.55*w*cos(a),.55*w*sin(a),.85*h),
           (w*cos(a),w*sin(a),h)],[.026,.058,.031,.001],6)
for kind,petal in [('daisy','fff5cc'),('poppy','ff624d'),('aster','f5a8ff')]:
    sweep(kind,'489746',[(0,0,0),(.024,0,.21),(0,0,.386)],[.018,.023,.017],7)
    for s in (-1,1):
        orb(kind,'73c832',(.096*s,0,.112),(.143,.047,.056),10,(0,-.58*s,0))
    for i in range(7):
        a=i*tau/7
        orb(kind,petal,(.106*sin(a),0,.386+.104*cos(a)),(.056,.046,.101),10,(0,a,0))
    orb(kind,'ffad16',(0,-.047,.386),(.082,.053,.082),12)
orb('mushroom','ffeab3',(0,0,.165),(.132,.134,.208),12)
orb('mushroom','f83c36',(0,0,.38),(.33,.321,.212),18,power=.87)
for i in range(5):
    a=i*tau/5
    orb('mushroom','fffbd5',(.263*sin(a),-.264*cos(a),.492),(.055,.053,.046),10)
sweep('tree','a1592c',[(0,0,-.12),(0,0,.93),(.08,.09,1.89)],[.199,.138,.12],10)
for x,z,r,col in [(-.45,1.46,.62,'4fa345'),(.45,1.72,.68,'5bc24b'),(0,2.1,.75,'8ed139')]:
    orb('tree',col,(x,0,z),(r,r,r*1.37),16,power=.84)
for i in range(8):
    a=i*tau/8
    orb('tree','ff5837',(.655*sin(a),-.625-.071*cos(a),1.83+.5*cos(a)),(.129,.142,.133),14)

# Preserve the editable models in a local Blender source file.
def pivot(name,pos,parent=None,rot=(0,0,0)):
    group=bpy.data.objects.new(name+' joint',None)
    scene.collection.objects.link(group)
    group.parent=parent
    group.location=pos
    group.rotation_euler=rot
    for obj,_ in parts[name]:
        obj.parent=group
    return group

for side,tag in [(-1,'blue'),(1,'pink')]:
    body=pivot(tag+'Skin',(side*2.35,0,0),rot=(0,0,-side*.19))
    pivot(tag+'Tongue',(0,-.63,.705),body)
    pivot(tag+'Fangs',(0,0,0),body)
    for s in (-1,1):
        eye=pivot(tag+'Eye'+str(s),(.383*s,-.747,1.803),body)
        pivot(tag+'Iris'+str(s),(-s*.021,-.231,-.014),eye)
        lid=pivot(tag+'Lid'+str(s),(.383*s,-.747,1.803),body)
        for obj in lid.children:
            obj.hide_set(True)
            obj.hide_render=True
        pivot(tag+'Brow'+str(s),(.184*s,-.758,2.176),body)
        pivot(tag+'Arm'+str(s),(.968*s,-.11,1.053),body)
        pivot(tag+'Foot'+str(s),(.492*s,-.06,.155),body)
    if tag=='pink':
        pivot('bow',(.579,-.484,2.419),body,(0,.38,0))
    # Hide the alternate pose in the rest view. It shares the shoulder
    # with the inward arm in the game and is mirrored for the pink monster.
    reach=pivot(tag+'Reach',(-side*.82,-.61,1.012),body)
    reach.scale.x=-side
    hand=pivot(tag+'Point',(1,0,0),reach)
    for joint in [reach,hand]:
        for obj in joint.children:
            if obj.type == 'MESH':
                obj.hide_set(True)
                obj.hide_render=True
for i,name in enumerate(['daisy','poppy','aster','bush','mushroom','tree','hill','far','grass','cloud']):
    pivot(name,(((i%6)-2.5)*3,4+(i//6)*4,0))
scene.render.engine='CYCLES'
scene.world=bpy.data.worlds.new('Meadow daylight')
scene.world.color=(.92,.92,.94)
folder=ROOT/'test-results/hungry-monsters'
folder.mkdir(parents=True,exist_ok=True)
bpy.context.preferences.filepaths.save_version=0
bpy.ops.wm.save_as_mainfile(filepath=str(folder/'Hungry Monsters.blend'),compress=True)

# Bake contact shading into the vertex colours. The occlusion pass runs on
# the assembled Blender characters, not on separated joint-local meshes.
from mathutils.bvhtree import BVHTree

bpy.context.view_layer.update()
coords, facets = [], []
for name, objects in parts.items():
    if not name.startswith(('blue','pink','bow')) or 'Lid' in name or name.endswith(('Reach','Point')):
        continue
    for obj, _ in objects:
        base = len(coords)
        coords.extend(obj.matrix_world @ v.co for v in obj.data.vertices)
        facets.extend([base+i for i in f.vertices] for f in obj.data.polygons)
tree = BVHTree.FromPolygons(coords,facets)
rays = []
for i in range(32):
    z = (i+.5)/32
    r = sqrt(1-z*z)
    rays.append(Vector((cos(i*2.4)*r,sin(i*2.4)*r,z)))

def baked_color(v, obj, color):
    if obj.matrix_world.translation.y > 2 or color in {'ffffff','fffdfa','fff0ca','fffae3'}:
        return color
    point = obj.matrix_world @ v.co
    rotation = v.normal.to_track_quat('Z','Y')
    origin = point+v.normal*.012
    shadow = 0.
    for ray in rays:
        hit = tree.ray_cast(origin,rotation @ ray,.47)[3]
        if hit is not None:
            shadow += (1-hit/.47)/len(rays)
    return bytes(round(c*(1-k*shadow)) for c,k in zip(bytes.fromhex(color),(.59,.57,.4))).hex()

# Compact little-endian indexed mesh bank. Coordinates and normals use
# signed fixed-point values. Only moving surfaces store a second pose.
packed,index = bytearray(),{}
for name,items in parts.items():
    attrs,triangles,shapes = bytearray(),[],bytearray()
    for obj,paint in items:
        geo=obj.data
        geo.calc_loop_triangles()
        base=len(attrs)//12
        for face in geo.loop_triangles:
            triangles.extend(base+i for i in face.vertices)
        for v in geo.vertices:
            color=paint if isinstance(paint,str) else paint[v.index]
            if 'Lid' not in name and not name.endswith(('Reach','Point')):
                color=baked_color(v,obj,color)
            attrs.extend(struct.pack('<3h3b3s',*[round(x*4096) for x in v.co],*[round(x*127) for x in v.normal],bytes.fromhex(color)))
        if geo.shape_keys:
            # Store only the sparse facial pose, not the rigid features.
            key=geo.shape_keys.key_blocks[1]
            normals=key.normals_vertex_get()
            for i,v in enumerate(key.data):
                shapes.extend(struct.pack('<H3h3b',base+i,*[round(x*4096) for x in v.co],
                                          *[round(x*127) for x in normals[i*3:i*3+3]]))
    index[name]=[len(packed),len(attrs)//12,len(triangles),len(shapes)//11]
    packed+=attrs+struct.pack('<%dH'%len(triangles),*triangles)+shapes
    packed+=b' '*(-len(packed)%4)
header=json.dumps(index,separators=(',',':')).encode()
header+=b' '*(-len(header)%4)
(OUT/'meadow.bin').write_bytes(struct.pack('<I',len(header))+header+packed)
print('meadow.bin:', len(packed)+len(header)+4, 'bytes', sum(a[2] for a in index.values())//3,'triangles')
