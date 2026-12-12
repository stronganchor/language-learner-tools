"""Blender 4.5: blender -b -t 3 --factory-startup --python-exit-code 1 -P scripts/frog-pond/pond.py
Generate the editable, assembled diorama and a compact indexed mesh library.
Coordinates are Blender Z-up, with the frog looking down -Y toward the player.
"""
import bpy
import json
import struct
import random
from math import cos, sin, pi, radians
from mathutils import Vector, Euler
from pathlib import Path
from collections import defaultdict

ROOT = Path(__file__).resolve().parents[2]
bpy.ops.wm.read_factory_settings(use_empty=True)
scene = bpy.context.scene
rng = random.Random(12)
tau = 2 * pi
parts = defaultdict(list)
paints = {}


def mesh(name, color, points, faces):
    if color not in paints:
        paint = bpy.data.materials.new(color)
        paint.diffuse_color = [pow(int(color[i:i+2], 16) / 255, 2.2) for i in (0, 2, 4)] + [1]
        paints[color] = paint
    geo = bpy.data.meshes.new(name)
    geo.from_pydata(points, [], faces)
    geo.update()
    for face in geo.polygons:
        face.use_smooth = True
    obj = bpy.data.objects.new(name, geo)
    obj.data.materials.append(paints[color])
    scene.collection.objects.link(obj)
    parts[name].append((obj, color))


def surface(name, color, grid, cyclic=True):
    n = len(grid[0])
    faces = []
    for row in range(len(grid) - 1):
        for i in range(n if cyclic else n - 1):
            j = (i + 1) % n
            k = row * n
            faces.append((k+i, k+j, k+n+j, k+n+i))
    mesh(name, color, [p for row in grid for p in row], faces)


def ball(name, color, center, radii, n=12, rotation=(0, 0, 0), shape=1):
    # Shared poles, gently squared cheeks and bellies.
    def power(x):
        return abs(x)**shape * (1 if x >= 0 else -1)
    rot = Euler(rotation).to_matrix()
    points = []
    for j in range(n//2 + 1):
        phi = pi * (j / (n//2) - .5)
        for i in range(1 if j in (0, n//2) else n):
            theta = tau * i / n
            p = (cos(theta)*cos(phi), sin(theta)*cos(phi), sin(phi))
            points.append(Vector(center) + rot @ Vector([power(a)*b for a, b in zip(p, radii)]))
    faces = []
    for i in range(n):
        j = (i + 1) % n
        faces.append((0, 1+j, 1+i))
        for k in range(1, len(points)-1-n, n):
            faces.append((k+i, k+j, k+n+j, k+n+i))
        k = len(points)-1-n
        faces.append((k+i, k+j, len(points)-1))
    mesh(name, color, points, faces)


def tube(name, color, points, widths, n=8):
    grid = []
    axis = Vector((1, 0, 0))
    for i, point in enumerate(points):
        d = (Vector(points[min(len(points)-1, i+1)]) - Vector(points[max(i-1, 0)])).normalized()
        if abs(axis.dot(d)) > .97:
            axis = Vector((0, 1, 0))
        side = d.cross(axis).normalized()
        axis = side.cross(d)
        grid.append([Vector(point) + widths[i]*(axis*cos(j*tau/n) + side*sin(j*tau/n)) for j in range(n)])
    surface(name, color, grid)


lime, grass, cream, melon, ink = '8cd934', '50b633', 'fff2ac', 'ffae34', '372034'
ball('body', grass, (0, .1, .53), (.68, .64, .54), 28, shape=.93)
ball('body', cream, (0, -.24, .49), (.54, .45, .46), 24)
ball('face', lime, (0, 0, 0), (.99, .75, .595), 40, shape=.88)
ball('face', 'fff5bb', (0, -.154, -.255), (.91, .655, .354), 56, shape=.90)
# A tapered, upturned smile follows the rounded muzzle.
ts = [i/10 for i in range(-10, 11)]
tube('face', ink, [(.46*t, -.814 + .079*t*t, -.232 + .12*t*t + .03*t**6) for t in ts],
     [.029-.012*t*t for t in ts])
for s in (-1, 1):
    ball('face', ink, (.457*s, -.736, -.09), (.023, .023, .023))
    ball('face', '518524', (.115*s, -.756, .046), (.033, .024, .044), rotation=(0, s*.34, 0))
    ball('face', 'ff9365', (.638*s, -.622, -.063), (.166, .038, .086), 18, (0, 0, .61*s))
    ball('face', 'ffd19a', (.61*s, -.67, -.043), (.047, .018, .02), 10, (0, 0, .61*s))
    x = s*.525
    ball('face', lime, (x, -.119, .402), (.432, .443, .46), 26)
    eye = 'eye' + str(s)
    ball(eye, 'faffdc', (0, 0, 0), (.385, .296, .40), 32)
    ball(eye, '814228', (-s*.029, -.119, .016), (.302, .246, .321), 26)
    ball(eye, '251832', (-s*.034, -.158, .04), (.282, .231, .288), 26)
    ball(eye, '100f20', (-s*.036, -.204, .061), (.234, .196, .235), 26)
    ball(eye, 'ffffff', (-.104-s*.03, -.381, .166), (.086, .042, .087), 16)
    ball(eye, 'f5fff4', (.094-s*.03, -.384, .002), (.037, .025, .037), 12)
    for a, b, c, r in [(.61, .45, .13, .095), (.419, .589, .256, .063), (.80, .339, -.013, .055)]:
        ball('face', '56b831', (s*a, b, c), (r, r, r), 12)
    for a, b, c in [(.37,.57,.69),(.205,.657,.71),(.305,.69,.53)]:
        ball('body', 'b6e942', (s*a,b,c), (.08, .064, .078), 10)
    # Each leg's knee, foot and outstretched toes move as separate pieces.
    ball('thigh'+str(s), '77cc2e', (.13*s, .11, -.045), (.345, .454, .328), 22, (.15, -.19*s, -.27*s))
    ball('thigh'+str(s), 'ade63e', (.329*s, .052, .174), (.084,.105,.052), 12, (0, .48*s, 0))
    ball('shin'+str(s), '7aca28', (0,0,0), (.131,.13,.59), 14)
    for foot, reach in [('hand', .29), ('foot', .34)]:
        name = foot+str(s)
        ball(name, 'ff9f2d', (0, -.052, 0), (.185, .167, .073), 14)
        for toe in (-1, 0, 1):
            x, y = toe*.178, -reach + abs(toe)*.076
            tube(name, 'ffac31', [(0, 0, 0), (x*.63, y*.56, .025), (x, y, 0)], [.06,.067,.046])
            ball(name, 'ffb739', (x,y,0), (.078,.098,.062), 12)
    tube('arm'+str(s), '8cdd32', [(0,0,0),(.073*s,.03,-.16),(.045*s,-.06,-.32),(0,-.13,-.51)],
         [.152,.148,.124,.105], 14)
    ball('arm'+str(s), 'a2dd35', (0,-.13,-.5), (.119,.123,.106), 14)

# Lily with a rolled chartreuse rim, recessed cleft and radial veins.
angles = [.174 + (tau-.348)*i/52 for i in range(53)]
def padpoint(a, r, h):
    r *= (1+.032*sin(a*3)+.014*sin(a*7))
    return (sin(a)*r, -cos(a)*r, h+.026*cos(3*a)*r*r)
for color, profile in [('419b42', [(.01,-.065),(.94,-.038),(1,.026)]),
                       ('b8ed4c', [(1,.026),(1.008,.091),(.986,.127),(.94,.119)]),
                       ('83d532', [(.94,.119),(.8,.095),(.42,.066),(.008,.06)])]:
    surface('pad', color, [[padpoint(a,r,h) for a in angles] for r,h in profile], False)
for a in (angles[0],angles[-1]):
    mesh('pad','75c53e',[padpoint(a,r,h) for r,h in [(.008,.06),(.98,.12),(1,.02),(.94,-.038)]],[(0,1,2,3)])
for j in range(10):
    a = .35 + j*.607
    tube('pad','a7e842',[padpoint(a + r*.085, r, h) for r,h in [(.03,.067),(.46,.076),(.82,.104),(.938,.119)]],
         [.017, .014, .008, .001], 5)
for x,y,r in [(-.57,-.56,.055),(-.42,-.69,.027),(.82,.22,.043)]:
    ball('pad','ddffbc',(x,y,.114),(r,r,.76*r),10)
    ball('pad','ffffff',(x-.3*r,y-.24*r,.114+.66*r),(.32*r,.32*r,.2*r),8)

# Pond-side miniatures are reused around the bends and on both shorelines.
ball('turf','468f4b',(0,0,-.19),(1,.99,.405),28,shape=.68)
ball('turf','93d746',(0,0,.049),(1,1,.291),36,shape=.84)
ball('moss','52b74b',(0,0,.04),(1,1,.7),16)
ball('stone','9cabc4',(0,0,0),(1,.86,.71),12,shape=.73)
ball('bead','92efff',(0,0,0),(1,1,1),10)
ball('gold','ffce33',(0,0,0),(1,1,1),10)
for i in range(9):
    a = i*2.4
    length = rng.uniform(.45,1.17)
    h = rng.uniform(.38,.78)
    tube('rush', rng.choice(['a5dd3d','59bb3a','8bdb3e','39a94d']),
         [(0,0,0),(.19*cos(a),.19*sin(a),length*.56),(h*.6*cos(a),h*.6*sin(a),length*.87),
          (h*cos(a),h*sin(a),length)], [.062,.105,.074,.002], 6)
for i in range(3):
    x, y, z = [(-.26,.08,1.24),(.19,-.04,1.63),(.42,.1,1.04)][i]
    tube('cattail','589334',[(0,0,0),(x*.63,y*.63,z*.5),(x,y,z+.38)],[.043,.033,.02])
    ball('cattail','994b29',(x,y,z),(.098,.1,.299),12,(0,x*.47,0),.7)
    ball('cattail','ed9e43',(x*1.1,y,z+.27),(.075,.084,.056),10)
for name, outer, inner in [('lotus','f76398','ffbaca'),('daisy','fff7ca','fffaf1')]:
    for layer in range(2 if name == 'lotus' else 1):
        for i in range(9):
            a = tau*i/9 + layer*.32
            r = .39-layer*.16
            ball(name, outer if layer == 0 else inner, (-r*sin(a),r*cos(a),.23+layer*.16),
                 (.166,.406,.139),12,(.39+layer*.54,0,a),.95)
    ball(name,'ffb720',(0,0,.31),(.24,.24,.24),14)
    for i in range(6):
        a = tau*i/6
        ball(name,'ffdf45',(.116*sin(a),.116*cos(a),.497),(.066,.066,.072),8)
# A cheerful pennant marks the opposite bank.
tube('flag','944b32',[(0,0,0),(0,0,2.8)],[.069,.057],12)
ball('flag','fbbc29',(0,0,2.82),(.136,.136,.136))
surface('flag','ff5942',[[(i*.14, .105*sin(i*.82), 1.69+j*.96 + .042*sin(i*.82) +
                          (.5-j)*max(0,i-6)*.23) for i in range(11)] for j in (0,1)],False)
ball('flag','fff8cd',(.52,-.027,2.17),(.22,.05,.255),14)
for i in range(5):
    a = tau*i/5
    ball('star','ffcf38',(.38*sin(a),0,.38*cos(a)),(.33,.2,.574),10,(0,a,0))

# Store one index range per rigid part. Vertex = position, normal, sRGB.
vertices, indices, ranges = bytearray(), [], {}
for name, objects in parts.items():
    start = len(indices)
    for obj, color in objects:
        geo = obj.data
        geo.calc_loop_triangles()
        base = len(vertices)//12
        for v in geo.vertices:
            vertices += struct.pack('<hhhbbb3s', *(round(f*8192) for f in v.co),
                                    *(round(f*127) for f in v.normal), bytes.fromhex(color))
        for face in geo.loop_triangles:
            indices.extend(base + i for i in face.vertices)
    ranges[name] = [start, len(indices)-start]
header = json.dumps([len(vertices), ranges], separators=(',',':')).encode()
header += b' ' * (-len(header) % 4)
with (ROOT/'media/frog-pond/pond.bin').open('wb') as out:
    out.write(struct.pack('<I',len(header)) + header + vertices + struct.pack('<%dH'%len(indices), *indices))
print('pond.bin:', len(vertices)//12, 'vertices,', len(indices)//3, 'triangles')

# Assemble the resting pose in an editable .blend alongside the reusable props.
def group(name, pos, parent=None, tilt=0):
    pivot = bpy.data.objects.new(name+' Pivot', None)
    scene.collection.objects.link(pivot)
    pivot.parent = parent
    pivot.location = pos
    pivot.rotation_euler.x = tilt
    for obj, _ in parts[name]:
        obj.parent = pivot
    return pivot

group('body',(0,0,0))
head = group('face',(0,-.07,1.15),tilt=-.46)
for s in (-1,1):
    group('eye'+str(s),(.525*s,-.318,.439),head)
    group('thigh'+str(s),(.52*s,.02,.394))
    group('shin'+str(s),(.72*s,-.025,.238)).scale.z=.33
    group('foot'+str(s),(.72*s,-.09,.103))
    group('arm'+str(s),(.412*s,-.47,.655))
    group('hand'+str(s),(.412*s,-.6,.11))
for i, name in enumerate(('pad','turf','stone','cattail','rush','lotus','daisy','moss','flag','gold','bead','star')):
    group(name,((i%4-1.5)*2.8, 3+i//4*2.6,0))
scene.render.engine = 'CYCLES'
scene.world = bpy.data.worlds.new('Daylight')
scene.world.color = (.78,.88,1)
bpy.context.preferences.filepaths.save_version = 0
folder = ROOT/'test-results/frog'
folder.mkdir(exist_ok=True,parents=True)
bpy.ops.wm.save_as_mainfile(filepath=str(folder/'Frog Pond.blend'),compress=True)
