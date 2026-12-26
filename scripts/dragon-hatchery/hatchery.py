"""Build the Dragon Hatchery diorama in Blender 4.5 and pack the joint meshes.
Run from plugin root: blender -b --factory-startup --python-exit-code 1 -P scripts/dragon-hatchery/hatchery.py
Blender Z up, faces -Y. Each exported joint is a parented, editable Blender empty.
"""
import bpy
import json
import random
import runpy
import struct
from math import sin, cos, pi, tau, sqrt
from mathutils import Vector, Euler
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
bpy.ops.wm.read_factory_settings(use_empty=True)
scene = bpy.context.scene
parts = {}
materials = {}
rng = random.Random(708)
plum, ivory, pink, gold, orange = '341d44', 'fff4c7', 'ff8995', 'ffc545', 'ff8836'
skin, shade, glow, spot, belly = '19d4a8', '048589', 'a8ffe3', '078681', 'fff0ae'
palette = [skin, shade, glow, spot, belly]


def joint(name, xyz=(0, 0, 0), parent=None):
    obj = bpy.data.objects.new(name, None)
    obj.empty_display_type = 'SPHERE'
    obj.empty_display_size = .05
    obj.location = xyz
    scene.collection.objects.link(obj)
    if parent:
        obj.parent = parts[parent]
    parts[name] = obj
    return name


def mesh(parent, color, points, faces):
    if color not in materials:
        material = bpy.data.materials.new(color)
        material.diffuse_color = [pow(int(color[i:i+2], 16)/255, 2.2) for i in (0, 2, 4)] + [1]
        materials[color] = material
    data = bpy.data.meshes.new(parent)
    data.from_pydata(points, [], faces)
    data.update()
    for f in data.polygons:
        f.use_smooth = True
    obj = bpy.data.objects.new(parent+' detail', data)
    obj.data.materials.append(materials[color])
    scene.collection.objects.link(obj)
    obj.parent = parts[parent]


def grid(parent, color, rows, closed=True, flip=False):
    n = len(rows[0])
    faces = []
    for k in range(0, n*(len(rows)-1), n):
        for i in range(n if closed else n-1):
            j = (i+1) % n
            face = (k+i, k+j, k+n+j, k+n+i)
            faces.append(face[::-1] if flip else face)
    mesh(parent, color, [p for r in rows for p in r], faces)


def ball(parent, color, center, radii, n=14, rot=(0, 0, 0), power=1, taper=0):
    matrix = Euler(rot).to_matrix()
    rows = []
    for j in range(n//2+1):
        a = (j/(n//2)-.5)*(pi-.001)
        z = sin(a)
        ring = []
        for i in range(n):
            b = tau*i/n
            unit = [cos(b)*cos(a)*(1-taper*z), sin(b)*cos(a)*(1-taper*z), z]
            ring.append(Vector(center) + matrix @ Vector([
                r*abs(t)**power*(1 if t > 0 else -1) for t, r in zip(unit, radii)
            ]))
        rows.append(ring)
    grid(parent, color, rows)


def tube(parent, color, pts, radii, n=9):
    rows, right = [], Vector((1, 0, 0))
    for i, p in enumerate(pts):
        tangent = (Vector(pts[min(len(pts)-1, i+1)]) - Vector(pts[max(i-1, 0)])).normalized()
        if abs(right.dot(tangent)) > .98:
            right = Vector((0, 1, 0))
        up = tangent.cross(right).normalized()
        right = up.cross(tangent)
        rows.append([Vector(p) + radii[i]*(right*cos(tau*j/n) + up*sin(tau*j/n)) for j in range(n)])
    grid(parent, color, rows)


def curve(parent, color, pts, widths, n=10, count=14):
    # A cubic Bézier centreline and varying section for horns, tails and leaves.
    centers, radii = [], []
    for i in range(count+1):
        t = i/count
        coeff = [(1-t)**3, 3*t*(1-t)**2, 3*t*t*(1-t), t**3]
        centers.append([sum(v*c for v,c in zip(values,coeff)) for values in zip(*pts)])
        radii.append(sum(w*c for w,c in zip(widths,coeff)))
    tube(parent, color, centers, radii, n)


# A plump hatchling with separately articulated limbs, jaw, eyes, wings, head and tail.
body = joint('body')
ball(body, skin, (0, .035, .65), (.535, .45, .612), 28, taper=.13)
ball(body, belly, (0, -.222, .616), (.399, .283, .513), 26, taper=.15)
for z in (.43, .59, .75):
    ts = [i/10 for i in range(-9,10)]
    tube(body, 'efaf57', [(.26*t, -.50+.071*t*t+.69*(z-.607)**2, z+.051*t*t) for t in ts],
         [.012*(1-t*t) for t in ts], 7)
tail = joint('tail', (0,.23,.435), body)
curve(tail, skin, [(0,0,0), (.8,.79,-.27), (1.38,.27,-.39), (1.15,-.32,.32)], [.26,.209,.11,.043], 16)
ball(tail, gold, (1.14,-.32,.34), (.102,.082,.17), 14, (.15,-.33,0), taper=.23)
for x,y,z in ((.52,.34,.07),(.73,.37,.025),(.93,.24,0)):
    ball(tail, orange, (x,y,z), (.095,.087,.136), 12, (0,.31,0), taper=.26)
head = joint('head', (0,-.052,1.411), body)
ball(head, skin, (0,0,0), (.756,.574,.637), 44, power=.91, taper=.054)
# Chin, open smile and rounded muzzle with upward-facing nostrils.
jaw = joint('jaw', (0,-.462,-.284), head)
ball(jaw, glow, (0,-.054,-.04), (.393,.28,.164), 24)
ball(jaw, '512243', (0,-.104,.002), (.324,.275,.132), 26)
ball(jaw, 'ff607d', (0,-.274,-.042), (.175,.108,.07), 20)
ball(head, glow, (0,-.56,-.144), (.433,.298,.191), 32, power=.87)
ball(head, skin, (0,-.55,-.085), (.409,.303,.173), 32, power=.84)
for i in range(3):
    ball(head, gold if i == 0 else orange, (0,.06+i*.22,.572-i*i*.057), (.12-i*.017,.146,.19-i*.022), 16, (-.45,0,0), taper=.26)
for s in (-1,1):
    ball(head, ivory, (.213*s,-.771,-.281), (.036,.034,.068), 14, (0,.1*s,0), taper=-.32)
    ball(head, shade, (.155*s,-.814,-.021), (.041,.023,.047), 16, (-.38,0,.24*s))
    ball(head, plum, (.155*s,-.832,-.013), (.025,.009,.028), 12, (-.38,0,.24*s))
    # Curled golden horns, inner ears and raised pearl scales.
    curve(head, gold, [(.452*s,.011,.355),(.64*s,.014,.462),(.684*s,.131,.713),(.613*s,.204,.87)], [.175,.139,.063,.002], 18)
    ball(head, orange, (.474*s,.018,.402), (.159,.139,.098), 18, (0,.44*s,0))
    ear = joint('ear'+str(s), (.56*s,.08,.071), head)
    ball(ear, skin, (.23*s,.031,.112), (.134,.103,.344), 18, (-.21,1.10*s,0), taper=.32)
    ball(ear, glow, (.247*s,-.029,.111), (.083,.055,.236), 16, (-.14,1.10*s,0), taper=.36)
    for x,y,z,r in ((.138,-.505,.301,.042),(.072,-.467,.383,.038),(.027,-.529,.291,.025)):
        ball(head, glow, (x*s,y,z), (r,.036,r*1.18), 12, (-.48,0,.2*s))
    ball(head, pink, (.565*s,-.385,-.17), (.121,.038,.064), 18, (0,0,.68*s))
    for x,y,z in ((.54,-.444,-.154),(.598,-.403,-.164)):
        ball(head, 'ffc294', (x*s,y,z), (.021,.013,.017), 10)
    eye = joint('eye'+str(s), (.353*s,-.465,.08), head)
    ball(eye, shade, (0,.025,.009), (.242,.147,.265), 24)
    ball(eye, 'fffcf7', (0,-.013,-.011), (.23,.162,.259), 28)
    ball(eye, '302140', (-s*.008,-.065,.003), (.201,.154,.237), 28)
    ball(eye, '446ba7', (-s*.012,-.085,-.002), (.182,.146,.21), 24)
    ball(eye, '15112a', (-s*.017,-.101,.021), (.168,.152,.181), 28)
    ball(eye, 'ffffff', (-.076,-.226,.105), (.056,.034,.058), 16)
    ball(eye, 'fbfeff', (.053,-.232,-.035), (.027,.018,.028), 14)
    ball(eye, 'a9ecff', (-.051,-.196,-.116), (.015,.016,.018), 10)
    curve(head, shade, [(.272*s,-.45,.371),(.348*s,-.444,.415),(.425*s,-.38,.408),(.481*s,-.338,.351)], [.008,.034,.033,.004])
    foot = joint('foot'+str(s), (.326*s,.014,.376), body)
    ball(foot, skin, (.106*s,0,0), (.223,.269,.25), 20)
    ball(foot, skin, (.091*s,-.248,-.17), (.221,.319,.155), 20, (-.07,0,.26*s))
    hand = joint('hand'+str(s), (.341*s,-.254,.879), body)
    ball(hand, skin, (.052*s,-.112,-.161), (.129,.151,.256), 18, (-.59,-.16*s,0))
    ball(hand, skin, (.013*s,-.221,-.31), (.148,.13,.114), 16)
    for j in (-1,0,1):
        ball(foot, ivory, (.143*s+j*.098,-.535+.036*j*j,-.187), (.041,.077,.045), 12, (0,0,.17*s))
        ball(hand, ivory, (.01*s+j*.074,-.31,-.366), (.028,.041,.042), 10)
    wing = joint('wing'+str(s), (.306*s,.174,.855), body)
    # Three curved membranes stretched between the primary wing fingers.
    for k in range(3):
        def wingtip(u):
            return Vector((s*(1.19-.214*u), .12+.077*u, .567-.283*u+.115*sin(pi*(u-k))))
        def rib(u, t):
            a = Vector((.382*s,.027,.531))
            b = wingtip(u)
            return a.lerp(b,t) + Vector((.098*s,-.22,.13))*(4*t*(1-t))
        grid(wing, 'ffb348' if k%2==0 else 'ff9937',
             [[rib(k+j/10,i/11) for j in range(11)] for i in range(1,12)],False,s<0)
        tube(wing, gold, [rib(k+j/10,1) for j in range(11)], [.019]*11, 6)
    for k in range(4):
        tube(wing, skin if k == 0 else orange, [rib(k,i/12) for i in range(13)], [(.062 if k==0 else .027)*(1-i/14) for i in range(13)], 9)
    curve(wing, skin, [(0,0,0),(.196*s,-.053,.068),(.151*s,.042,.434),(.382*s,.027,.531)], [.094,.067,.087,.061], 12)
    ball(wing, gold, (.382*s,.027,.555), (.069,.06,.116), 12, (0,.46*s,0), taper=.32)

# A hollow, two-piece shell with matching zigzag rims and raised golden markings.
def surface(a,h):
    r = .765*sqrt(max(0,1-h*h))*(1-.18*h)
    return Vector((r*sin(a),-r*cos(a),1.102+1.04*h))


shell = joint('shell')
ball(joint('whole', parent=shell), skin, (0,0,1.102), (.765,.765,1.04),60,taper=.18)
for top in (False,True):
    # Split along the zigzag rim so five curved panels peel away separately.
    pieces = [joint('cap', parent=shell)] if top else [joint('cup'+str(i), parent=shell) for i in range(5)]
    rim = []
    for j in range(61):
        a = tau*j/60
        rim.append((a, .022+.116*cos(10*a)))
    rows = []
    for i in range(17):
        t = sin(i*pi/32)
        rows.append([surface(a,h*(1-t)+(.99999 if top else -.99999)*t) for a,h in rim])
    inner = [[Vector((p.x*.945,p.y*.945,1.102+(p.z-1.102)*.953)) for p in row] for row in rows]
    for n, piece in enumerate(pieces):
        section = slice(None) if top else slice(n*12, n*12+13)
        outside, inside = [[row[section] for row in grid_rows] for grid_rows in (rows, inner)]
        grid(piece, skin, outside, False, not top)
        grid(piece, 'ecab6a', inside, False, top)
        grid(piece, ivory, [outside[0],inside[0]], False, top)
        if not top:
            for j in (0,-1):
                grid(piece, ivory, [[p[j] for p in outside],[p[j] for p in inside]], False, j==0)
    for h,n,offset,r,color in ((-.45,9,.33,.107,spot),(-.63,9,.72,.048,gold),(.305,11,.13,.062,glow),(.565,8,-.24,.127,spot),(.776,8,.03,.048,gold)):
        if (h>0)!=top:
            continue
        for j in range(n):
            a = tau*j/n+offset
            point = surface(a,h)
            normal = (surface(a+.01,h)-point).cross(surface(a,h+.01)-point).normalized()
            piece = pieces[int((a % tau) / tau * len(pieces))]
            for parent in (piece, 'whole'):
                ball(parent, color, point-normal*.014, (r,r*.93,.038), 12, normal.to_track_quat('Z','Y').to_euler())
    if top:
        for parent in ('cap', 'whole'):
            ball(parent, gold, (0,0,2.113), (.103,.103,.054), 16)

# Woven branch nest above moss, wildflowers and facets of a suspended island.
island = joint('island')
ball(island, '84526b', (0,.03,-.253), (1.18,.856,.456), 16, power=.73, taper=-.29)
ball(island, '2a9254', (0,0,-.149), (1.282,.984,.248), 24)
ball(island, '9bdd44', (0,0,-.072), (1.26,.936,.214), 28)
for i in range(17):
    a = tau*i/17
    ball(island, rng.choice(['915c63','684665','774369','996572']),
         (.921*sin(a),.672*cos(a),-.311), (.281,.198,.14+rng.random()*.17), 8,(.2,0,-a),taper=-.47)
    ball(island, rng.choice(['6ece35','49b53a','a9df4a']),
         (1.11*sin(a),.819*cos(a),-.087), (.205,.184,.072+rng.random()*.112), 12)
ball(island, '723934', (0,0,.092), (1.015,.836,.144), 24)
for i in range(6):
    ts = [tau*j/60 for j in range(61)]
    r = .901+.018*i
    tube(island, ('af5536','e38b38','fac260')[i%3],
         [(r*sin(t), -.835*r*cos(t), .102+.029*i+.049*sin(t*4+i*1.86)) for t in ts], [.047]*61,7)
for s in (-1,1):
    for i in range(6):
        a = -1.05 + .42*i
        x, y = s*(1.22-.24*a*a),a*.541
        curve(island, rng.choice(['8cdb3a','3fc574','5ddd76']),
              [(x*.8,y,.059),(x*.87,y,.122),(x*.93,y,.337),(x+.126*s,y,.328+rng.random()*.055)],
              [.045,.091,.095,.002], 7, 6)
    for i in range(2):
        x,y,z=s*(.92+.19*i),-.462+.224*i,.212+.044*i
        ball(island, gold, (x,y,z), (.057,.055,.061), 10)
        for j in range(5):
            a = tau*j/5
            ball(island, 'fff4fc' if i else 'ff98a8', (x+.077*sin(a),y+.046*cos(a),z+.058*cos(a)), (.05,.045,.049),8)

# Reusable mountain, fir and drifting cloud for the distant horizon.
joint('peak')
for j in range(10):
    a = j*tau/10
    b = (j+1)*tau/10
    def mt(t, d):
        return (sin(t)*d,cos(t)*d,1.95*(1-d))
    da,db = (.16,.33) if j%2==0 else (.33,.16)
    mesh('peak', ('74b5cd','6199c3','8dbfd2','5196b2')[j%4], [mt(a,da),mt(b,db),mt(b,1),mt(a,1)], [(0,1,2,3)])
    mesh('peak', 'fff0dd' if j%2==0 else 'e4f3ff', [mt(a,0),mt(b,db),mt(a,da)], [(0,1,2)])
joint('fir')
for j in range(3):
    r = .425-.082*j
    ball('fir', ['147473','1d9883','3bb995'][j], (0,0,.444+j*.38),(r,r,.495),10,taper=.53)
joint('cloud')
for x,y,z,w,h in ((0,0,0,1.62,.34),(.37,.1,.22,.72,.49),(-.27,0,.32,.6,.61),(-.96,0,.11,.48,.36),(1.12,.08,.075,.43,.29)):
    ball('cloud','fff9ed',(x,y,z),(w,.46,h),16)
joint('shard')
ball('shard', glow, (0,0,0), (.088,.052,.154), 7, taper=.28)
joint('spark')
for i in range(5):
    a = tau*i/5
    ball('spark', gold, (.44*sin(a),0,.44*cos(a)), (.31,.26,.579),10,(0,a,0),taper=.38)

# One interleaved buffer per library. The colour slot makes four hatchling
# palettes from the same joint geometry without duplicating their meshes.
points, faces, chunks = bytearray(), [], {}
for name,pivot in parts.items():
    first = len(faces)
    for obj in pivot.children:
        if obj.type != 'MESH':
            continue
        data = obj.data
        color = obj.data.materials[0].name
        slot = palette.index(color)+1 if color in palette else 0
        data.calc_loop_triangles()
        start = len(points)//13
        for vertex in data.vertices:
            points += struct.pack('<hhhbbb3sB', *(round(c*8192) for c in vertex.co),
                                  *(round(c*127) for c in vertex.normal), bytes.fromhex(color),slot)
        for triangle in data.loop_triangles:
            faces.extend(start+i for i in triangle.vertices)
    chunks[name] = [first,len(faces)-first,list(pivot.location),pivot.parent.name if pivot.parent else None]
assert len(points)//13 < 65536
animate = runpy.run_path(str(Path(__file__).with_name('animation.py')))['animate']
motion = animate(scene, parts)
header = json.dumps([len(points)//13,chunks,motion],separators=(',',':')).encode()
header += b' ' * (-len(header)%4)
assets = ROOT/'media/dragon-hatchery'
assets.mkdir(exist_ok=True, parents=True)
with (assets/'hatchery.bin').open('wb') as out:
    out.write(struct.pack('<I',len(header))+header+points+struct.pack('<%dH'%len(faces),*faces))
print('Hatchery:',len(points)//13,'vertices',len(faces)//3,'triangles')
for i,key in enumerate(('peak','fir','cloud','shard','spark')):
    parts[key].hide_set(True)
    parts[key].hide_render = True
scene.frame_set(1)
scene.world = bpy.data.worlds.new('Alpine sky')
scene.world.color = (.74,.91,1)
folder = ROOT/'test-results/dragon-hatchery'
folder.mkdir(exist_ok=True,parents=True)
bpy.context.preferences.filepaths.save_version=0
bpy.ops.wm.save_as_mainfile(filepath=str(folder/'Dragon Hatchery.blend'),compress=True)
