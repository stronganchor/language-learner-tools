/* Small tabletop figures. Fold the details into one vertex-painted mesh per
 * toy so the whole set costs four draws and can be picked or carried as units.
 * Front is +Z. The pivot sits on the table below the centre of the figure. */
export function makeToy(THREE, id) {
    const position = [], normal = [], color = [], index = [];
    const { PI, sin, cos } = Math;
    const sides = [-1, 1], cream = 0xfff3d4, ink = 0x321f2b;
    const pose = new THREE.Matrix4();
    function add(geometry, paint) {
        geometry.applyMatrix4(pose);
        const { position: p, normal: n } = geometry.attributes;
        const offset = position.length / 3;
        const c = new THREE.Color(paint);
        for (let i = 0; i < p.count; i++) {
            const up = n.getY(i);
            // Warm bounce on the underside of each moulded part.
            const shade = 1 + Math.min(0, up) * .22;
            position.push(p.getX(i), p.getY(i), p.getZ(i));
            normal.push(n.getX(i), up, n.getZ(i));
            color.push(c.r * shade, c.g * shade ** 1.3, c.b * shade ** 1.7);
        }
        for (const i of geometry.index.array) index.push(i + offset);
        geometry.dispose();
    }
    function oval(paint, x, y, z, w, h = w, d = w, roll = 0) {
        const radius = Math.max(w, h, d);
        const res = radius >= 20 ? 24 : radius >= 5 ? 12 : 8;
        add(new THREE.SphereGeometry(1, res, Math.ceil(res * .52))
            .scale(w, h, d).rotateZ(roll).translate(x, y, z), paint);
    }
    function cord(paint, width, ...points) {
        const curve = new THREE.CatmullRomCurve3(points.map(p => new THREE.Vector3(...p)));
        add(new THREE.TubeGeometry(curve, points.length * 3, width, 7), paint);
        oval(paint, ...points[0], width);
        oval(paint, ...points[points.length - 1], width);
    }
    function eyes(side, x, y, z) {
        const a = side * x;
        oval(0x60332a, a, y - .6, z, 5, 6.1, 3.5);
        oval(0x221d29, a, y + .3, z + .5, 4.7, 5.5, 3.7);
        oval(0xffffff, a - 1.4, y + 2.1, z + 3.7, 1.65);
        oval(0xffebdc, a + 1.65, y - 1.65, z + 3.8, .7);
    }
    function bird() {
        const blue = 0x32bdf3, wing = 0x1778ce;
        oval(blue, 0, 33, -3, 34, 31, 31);
        oval(cream, 0, 31, 11, 27, 26, 21);
        for (const s of sides) {
            oval(0xff941c, s * 14, 6, 8, 12, 6, 17, -s * .12);
            for (let j = -1; j <= 1; j++) {
                oval(0xffac28, s * 14 + j * 6.7, 4.8, 19 - 2 * Math.abs(j), 5.6, 4.8, 8);
            }
            oval(wing, s * 31, 38, 0, 12, 22, 19, s * .36);
            for (let j = 0; j < 3; j++) {
                oval(j === 2 ? 0x148ee5 : 0x259fee, s * (29 + 4 * j), 34 + j * 4, 14 - j * 3, 5, 12, 6, s * .44);
            }
        }
        pose.makeRotationX(-.29).setPosition(0, 67, 5);
        oval(blue, 0, 0, 0, 38, 31, 32);
        oval(0x168adc, 7, 31, -3, 6, 13, 6, -.73);
        oval(blue, -5, 33, -2, 7.5, 15, 7, .38);
        for (const s of sides) {
            eyes(s, 15, 3, 29);
            oval(0xff9990, s * 22, -5, 25, 6.8, 3.8, 2.8, s * .16);
        }
        oval(0xe85d16, 0, -7, 35, 9.6, 5, 8);
        oval(0x84342a, 0, -4.6, 36, 10, 2.1, 9.3);
        oval(0xffb51d, 0, -2, 35, 11.6, 5.5, 11.6);
    }
    function lion() {
        const gold = 0xffbe32, mane = 0xc55320;
        cord(0xf8a928, 3, [15, 14, -7], [36, 8, -10], [50, 11, -10], [55, 27, -9]);
        oval(mane, 55, 29, -9, 6, 10, 6, -.28);
        oval(gold, 0, 30, -4, 28, 31, 25);
        oval(cream, 0, 26, 8, 19, 20, 15);
        for (const s of sides) {
            oval(0xf29913, s * 23, 15, -2, 15, 15, 16);
            oval(gold, s * 30, 9, 7, 11, 10, 14);
            oval(gold, s * 13, 23, 19, 9.4, 22, 9, s * .16);
            oval(0xffcd50, s * 11, 8, 24, 11, 8, 13);
            for (let j = -1; j <= 1; j++) oval(0xffdd7b, s * 11 + j * 6, 6, 32 - 2 * Math.abs(j), 4.2, 5, 6);
        }
        pose.makeRotationX(-.27).setPosition(0, 69, 5);
        oval(0xad4319, 0, 0, -4, 47, 46, 24);
        for (let i = 0; i < 14; i++) {
            const a = i * PI / 7;
            oval(i % 2 ? mane : 0xd85e1c, 39 * sin(a), 38 * cos(a), 0, 12, 15, 15, -a);
        }
        for (const s of sides) {
            oval(gold, s * 28, 26, 14, 12, 12, 8);
            oval(0xe47942, s * 28, 26, 19, 8, 8, 5);
        }
        oval(gold, 0, 0, 8, 36, 32, 27);
        oval(cream, 0, -12, 30, 19, 13, 7);
        for (const s of sides) {
            eyes(s, 15, 4, 32);
            oval(0x9b461f, s * 16, 14, 29.5, 4.6, 1.4, 1.4, -s * .25);
            oval(0xfc8351, s * 23, -5, 28, 6, 4, 2.6);
            oval(cream, s * 8, -8, 34, 12, 10, 8);
            cord(ink, .95, [0, -8, 41], [s * 4, -12, 41.3], [s * 8, -12, 41.5], [s * 11, -10, 41.6]);
        }
        oval(0x542530, 0, -4, 41, 7, 4.8, 4);
        oval(0x9f6257, -1, -2, 44.3, 3.1, 1.2, .7);
    }
    function cow() {
        const milk = 0xfff8e7, spot = 0x352e3c;
        oval(milk, 0, 35, -4, 32, 33, 27);
        for (const s of sides) {
            oval(spot, s * 23, 30, -4, 10, 16, 17, -s * .32);
            oval(milk, s * 23, 15, -14, 13, 16, 13);
            oval(spot, s * 23, 7, -14, 13.6, 7, 14);
            oval(milk, s * 14, 23, 16, 10.8, 22, 10);
            oval(spot, s * 14, 8, 18, 11.4, 8, 12);
        }
        oval(0xd43530, 0, 45, 5, 28, 6, 25);
        oval(0xffb51d, 0, 38, 30, 7.6, 8, 6);
        oval(0xffce46, 0, 34, 30, 9.5, 2.6, 8);
        oval(0xb96010, 0, 31, 30, 3.3);
        pose.makeRotationX(-.31).setPosition(0, 76, 6);
        for (const s of sides) {
            oval(0xffc562, s * 26, 29, -1, 7.1, 15.5, 7, -.32 * s);
            oval(spot, s * 41, 15, 2, 17, 9.5, 8.2, .39 * s);
            oval(0xffaa96, s * 41, 15, 7.7, 12, 6.1, 4, .39 * s);
        }
        oval(milk, 0, 0, 0, 39, 34, 31);
        oval(spot, -17, 10, 19, 15, 20, 10, -.48);
        for (const s of sides) {
            oval(milk, s * 4, 32, 8, 6, 10, 7, -.57 * s);
            eyes(s, 16, 7, 28);
            oval(0xffb198, s * 25, -3, 23, 6.1, 3.5, 3.2);
        }
        oval(0xffad9e, 0, -13.5, 24, 28, 16, 17);
        for (const s of sides) oval(0x9d4445, s * 13, -10, 38.5, 3, 4.1, 1.6, s * .35);
        cord(0x802f38, 1.1, [-8, -17, 40], [-4.2, -19.6, 39.5], [0, -20.4, 39], [4.2, -19.6, 39.5], [8, -17, 40]);
    }
    function ball() {
        pose.makeRotationFromEuler(new THREE.Euler(.41, .21, -.52));
        const panel = PI / 3, seam = .03;
        for (let i = 0; i < 6; i++) {
            const start = i * panel;
            add(new THREE.SphereGeometry(50, 8, 22, start, panel - seam), i % 2 ? cream : 0xef3136);
            add(new THREE.SphereGeometry(50, 1, 22, start - seam, seam), 0xffad23);
        }
        for (const s of sides) {
            oval(0xf39722, 0, s * 47.3, 0, 17, 3.4, 17);
            oval(0xffc22b, 0, s * 48.6, 0, 14.6, 2.6, 14.6);
        }
    }

    ({ bird, lion, cow, ball })[id]();
    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.Float32BufferAttribute(position, 3));
    geometry.setAttribute('normal', new THREE.Float32BufferAttribute(normal, 3));
    geometry.setAttribute('color', new THREE.Float32BufferAttribute(color, 3));
    geometry.setIndex(index);
    geometry.computeBoundingBox();
    const { min, max } = geometry.boundingBox;
    const scale = 1 / Math.max(max.x - min.x, max.y - min.y);
    geometry.translate(-(min.x + max.x) / 2, -min.y, -(min.z + max.z) / 2);
    geometry.scale(scale, scale, scale);
    const material = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: .61 });
    const mesh = new THREE.Mesh(geometry, material);
    mesh.castShadow = true;
    const group = new THREE.Group();
    group.add(mesh);
    return group;
}
