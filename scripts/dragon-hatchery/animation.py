"""One editable Blender timeline, sampled at 24 fps for the browser.

Each recall plays the transition between two seamless loops. Frame numbers
are inclusive, so the last pose of each loop repeats its first.
"""
from math import cos, sin, tau

LOOPS = [
    ('Incubating', 1, 49),
    ('Cracked', 73, 121),
    ('Peeking', 151, 199),
    ('Hatched', 235, 283),
    ('Flying', 319, 343),
]


def animate(scene, parts):
    scene.frame_start, scene.frame_end = 1, LOOPS[-1][2]
    scene.render.fps = 24
    for label, start, end in LOOPS:
        scene.timeline_markers.new(label, frame=start)
    for label, frame in [('First knock', 50), ('Lift the lid', 122), ('Break out', 200), ('Take off', 284)]:
        scene.timeline_markers.new(label, frame=frame)

    def keys(name, axis, poses, factor=1):
        obj = parts[name]
        # Rotation in radians, translation in Blender units, uniform scale for visibility.
        path = {'r':'rotation_euler', 'p':'location', 's':'scale'}[axis[0]]
        index = 'xyz'.index(axis[1]) if len(axis) == 2 else -1
        for frame, value in poses:
            if index == -1:
                obj.scale = (value,)*3
            else:
                getattr(obj, path)[index] = value*factor
            obj.keyframe_insert(data_path=path, index=index, frame=frame, group=name)

    # The shell rolls around its contact point with the nest. Two short
    # taps build up to the first hop, then the cracked lid rattles on its rim.
    keys('shell','ry',[(1,0),(8,-.05),(15,.09),(21,-.13),(27,.085),(36,-.025),(49,0),
         (52,-.19),(56,.2),(59,-.14),(63,.08),(68,-.05),(73,0),
         (79,-.105),(84,.13),(90,-.12),(98,.075),(104,-.045),(110,.1),(117,-.058),(121,0),
         (124,-.14),(127,.115),(132,0)])
    keys('shell','rz',[(1,0),(16,-.23),(32,.23),(49,0),(59,.28),(73,0),
                       (87,.22),(104,-.24),(121,0),(129,.04),(134,0)])
    keys('shell','pz',[(1,0),(52,0),(58,.168),(63,0),(67,.052),(70,0),(121,0),
                       (126,.093),(131,0),(143,-.09),(199,-.09),(204,0)])
    keys('whole','s',[(1,1),(53,1),(54,0)])
    keys('cap','pz',[(1,0),(54,0),(59,.31),(64,.055),(69,.165),(73,.115),
                     (86,.085),(91,.195),(95,.085),(99,.158),(104,.085),(121,.115),
                     (125,.04),(131,.45),(137,1.04),(144,.185),(148,-.8)])
    keys('cap','ry',[(1,0),(54,0),(60,-.13),(65,.057),(73,0),(85,.067),(92,-.079),
                     (101,.047),(121,0),(125,-.07),(133,.29),(140,1.27),(148,2.7)])
    keys('cap','px',[(1,0),(125,0),(133,-.2),(141,.25),(148,.96)])
    keys('cap','py',[(1,0),(125,0),(134,.82),(148,2.21)])
    keys('cap','s',[(1,0),(53,0),(54,1),(129,1),(138,.77),(147,0)])

    # The baby pushes the shell into five curved segments. Each pivots
    # about its foot before sliding over the nest and tumbling out of sight.
    for i in range(5):
        name = 'cup'+str(i)
        start = 201 + (i*3) % 5
        angle = tau*(i+.5)/5
        roll = [(start,0),(start+6,.79),(start+12,1.64),(start+20,2.58)]
        outward = [(start,0),(start+6,.13),(start+12,.54),(start+20,1.42)]
        keys(name,'rx',roll,cos(angle))
        keys(name,'ry',roll,sin(angle))
        keys(name,'px',outward,sin(angle))
        keys(name,'py',outward,-cos(angle))
        keys(name,'pz',[(start,0),(start+6,.29),(start+12,.11),(start+20,-.85)])
        keys(name,'s',[(1,0),(53,0),(54,1),(start,1),(start+10,.84),(start+20,0)])

    # Nose first. The head follows the cap, peeks left and right, dips
    # to gather momentum and springs free, with a smaller landing bounce.
    keys('body','s',[(1,0),(125,0),(130,.49),(138,.83),(144,.76),(151,.79),(199,.79),
                     (205,.7),(213,.94),(220,.97),(229,1),(283,1),(306,.91),(343,.91)])
    keys('body','pz',[(1,.15),(125,.15),(131,.04),(138,.37),(145,.117),(151,.19),
                      (162,.095),(172,.281),(181,.168),(191,.26),(199,.19),
                      (205,.022),(213,.462),(221,.102),(226,.2),(232,.143),(235,.143),
                      (283,.143),(289,.053),(299,.71),(310,.182),(319,.28),
                      (322,.352),(328,.226),(334,.352),(340,.226),(343,.28)])
    keys('body','py',[(1,0),(199,0),(212,-.24),(222,0),(283,0),(302,-.28),(319,0)])
    keys('body','rx',[(1,0),(203,.112),(213,-.105),(222,.054),(235,0),(283,0),
                      (290,.075),(302,-.38),(313,-.145),(319,-.22),(331,-.15),(343,-.22)])
    keys('body','rz',[(1,0),(152,0),(168,-.145),(183,.141),(199,0),(211,-.21),(222,.13),(235,0),
                      (248,-.16),(269,.16),(283,0),(301,.31),(312,-.18),(319,0),(325,-.16),(337,.16),(343,0)])
    keys('body','ry',[(1,0),(235,0),(249,-.048),(273,.045),(283,0),(301,-.23),(313,.182),
                      (319,0),(325,-.13),(337,.13),(343,0)])
    keys('head','rx',[(1,-.105),(128,-.105),(136,-.41),(142,.055),(151,-.105),
                      (165,-.018),(174,-.25),(187,-.041),(199,-.105),(204,.189),(212,-.365),
                      (222,.122),(229,-.248),(235,-.105),(248,-.162),(261,.002),(272,-.198),(283,-.105),
                      (290,.102),(301,-.14),(319,.09),(331,.013),(343,.09)])
    keys('head','rz',[(1,0),(134,0),(143,-.26),(151,0),(163,-.36),(178,.37),(192,-.17),(199,0),
                      (219,0),(235,0),(247,-.21),(262,.25),(276,-.12),(283,0),(298,-.2),(319,0)])
    keys('head','ry',[(1,0),(151,0),(163,.189),(181,-.18),(199,0),(211,-.23),(224,.1),(235,0),
                      (246,.15),(264,-.17),(283,0),(319,0)])
    keys('jaw','rx',[(1,.14),(130,.14),(138,.61),(148,.085),(151,.14),(169,.075),(176,.46),
                     (185,.031),(199,.14),(204,0),(212,.66),(224,.11),(235,.14),(248,.42),(262,.042),
                     (274,.23),(283,.14),(298,.58),(319,.28),(331,.12),(343,.28)])
    keys('tail','rz',[(1,0),(235,0),(245,.38),(256,-.29),(266,.35),(277,-.23),(283,0),
                      (304,.34),(319,0),(325,-.34),(337,.34),(343,0)])
    keys('tail','ry',[(1,0),(235,0),(249,-.19),(272,.143),(283,0),(302,.217),(319,.05),(331,-.104),(343,.05)])
    keys('tail','s',[(1,0),(205,0),(216,1)])

    for s in (-1,1):
        def side(name, axis, poses, mirror=False):
            keys(name+str(s), axis, poses, s if mirror else 1)
        side('eye','sz',[(1,1),(130,.08),(137,1),(151,1),(161,1),(163,.045),(165,1),(199,1),
                         (204,.06),(209,1),(235,1),(257,1),(259,.055),(261,1),(283,1)])
        side('ear','ry',[(1,0),(134,.26),(140,-.21),(151,0),(166,.15),(174,-.14),(199,0),
                         (205,.22),(213,-.37),(224,.14),(235,0),(249,-.24),(255,.093),(266,-.16),(283,0),(319,-.08)],True)
        side('foot','rx',[(1,0),(204,0),(212,.48),(221,0),(283,0),(296,.96),(319,.71),(331,.9),(343,.71)])
        # Paws on the rim, then a short greeting after the landing.
        side('hand','rx',[(1,0),(133,0),(143,-.98),(151,-.84),(168,-1.04),(186,-.76),(199,-.84),
                          (205,-.15),(212,-1.4),(223,-.17),(235,-.17),
                          (245,-1.72 if s==1 else -.37),(258,-1.63 if s==1 else -.46),(271,-.32),(283,-.17),
                          (296,-.58),(319,.11),(331,-.1),(343,.11)])
        side('hand','ry',[(1,0),(208,0),(213,-.77),(228,-.04),(235,-.07),(249,-.42),
                          (264,-.24),(283,-.07),(302,-.77),(319,-.52),(331,-.37),(343,-.52)],True)
        if s==1:
            side('hand','rz',[(1,0),(237,0),(244,1.28),(249,.48),(254,1.25),(259,.46),(264,1.04),(272,0),(283,0)])
        side('wing','s',[(1,0),(205,0),(213,1)])
        side('wing','rz',[(1,1.53),(204,1.53),(212,.084),(223,.59),(235,.37),
                          (247,.075),(258,.48),(271,.19),(283,.37),(289,.17),(296,.094),(304,.275),(319,.13)],True)
        # Rise quickly on the power stroke, fold the wings on recovery.
        beats = [(1,0),(206,0),(211,-.53),(216,.58),(221,-.32),(228,.43),(235,.11),
                 (245,-.37),(252,.46),(260,-.22),(268,.54),(277,-.18),(283,.11),
                 (289,-.69),(295,.74),(300,-.58),(306,.68),(312,-.65),(318,.79),
                 (324,-.65),(330,.79),(336,-.65),(342,.79),(348,-.65)]
        side('wing','ry',beats,True)
        side('wing','rx',[(1,0),(283,0),(291,.24),(297,-.22),(303,.24),(309,-.22),
                          (315,.24),(321,-.22),(327,.24),(333,-.22),(339,.24),(345,-.22)],True)

    # Export the evaluated Blender F-curves rather than a second copy of
    # the easing code. Constant leading and trailing samples are implicit.
    tracks = []
    for name, obj in parts.items():
        if not obj.animation_data:
            continue
        for curve in obj.animation_data.action.fcurves:
            channel = {'rotation_euler':'rotation', 'location':'position', 'scale':'scale'}[curve.data_path]
            axis = 'xyz'[curve.array_index]
            if channel == 'scale' and name not in ('eye-1','eye1'):
                if axis != 'x':
                    continue
                axis = '*'
            for key in curve.keyframe_points:
                key.handle_left_type = key.handle_right_type = 'AUTO_CLAMPED'
            curve.update()
            values = [round(curve.evaluate(f),4) for f in range(1,scene.frame_end+1)]
            for _, first, last in LOOPS:
                values[last-1] = values[first-1]
            start, stop = 0, len(values)-1
            while start < stop and values[start] == values[start+1]:
                start += 1
            while stop > start and values[stop] == values[stop-1]:
                stop -= 1
            tracks.append([name,channel,axis,start+1,values[start:stop+1]])
    return {'fps':scene.render.fps,'loops':[(a,b) for _,a,b in LOOPS], 'tracks':tracks}
