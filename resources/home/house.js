import {
  AmbientLight, BackSide, BoxGeometry, BufferAttribute, BufferGeometry, CanvasTexture, CircleGeometry, Color, CylinderGeometry,
  DirectionalLight, DoubleSide, EdgesGeometry, ExtrudeGeometry, Group, Matrix4, Mesh, MeshBasicMaterial, MeshLambertMaterial,
  OrthographicCamera, PCFShadowMap, PlaneGeometry, Raycaster, Scene, ShaderMaterial, Shape, SphereGeometry, SRGBColorSpace, Vector2, Vector3, WebGLRenderer,
} from 'three';
import { LineSegments2 } from 'three/addons/lines/LineSegments2.js';
import { LineSegmentsGeometry } from 'three/addons/lines/LineSegmentsGeometry.js';
import { LineMaterial } from 'three/addons/lines/LineMaterial.js';

const RW = 4.2, RD = 3.7, W = 3 * RW, YF = RD, YB = RD + 1.9, D = YB + RD, T = .16, LOW = .5, HIGH = 2.2;
const X0 = -1.3, X1 = W + 5.3, Y0 = -1.3, Y1 = D + 1.3, MID = (YF + YB) / 2, DOOR = [MID - .55, MID + .55], PHONE = [W + 3.5, MID];
const TONE = { wall: '#FFFFFF', cap: '#EFE8DD', plate: '#F4EEE5', lawn: '#EFE9DE', stone: '#FBF8F3', object: '#FFFFFF', soft: '#F6F0E7', dark: '#D9D0C3', leaf: '#ECE7DB' };
const INK = '#4A453F', FOLD = '#7F776D', DETAIL = '#BDB3A6', ACCENT = '#C2410C';
const P = (x, y, z) => new Vector3(x - W / 2, z, D / 2 - y);
const SHORT = { Documentation: 'Docs' };
const clamp = (t, a = 0, b = 1) => Math.min(b, Math.max(a, t));
const smooth = t => { t = clamp(t); return t * t * (3 - 2 * t); };

export function createHouse(canvas, { names, onRoom, onPhone, onPhase }) {
  const renderer = new WebGLRenderer({ canvas, antialias: true, alpha: true, powerPreference: 'low-power' });
  renderer.outputColorSpace = SRGBColorSpace;
  renderer.shadowMap.enabled = true;
  renderer.shadowMap.type = PCFShadowMap;
  renderer.shadowMap.autoUpdate = false;
  const scene = new Scene(), camera = new OrthographicCamera(-1, 1, 1, -1, 1, 120), accent = new Color(ACCENT), black = new Color('#000000');
  scene.add(new AmbientLight('#FFF6EA', 2.05));
  const sun = new DirectionalLight('#FFF4E4', 1.5);
  sun.position.set(-3, 13, 9);
  sun.castShadow = true;
  sun.shadow.mapSize.set(2048, 2048);
  sun.shadow.radius = 3;
  sun.shadow.normalBias = .03;
  Object.assign(sun.shadow.camera, { left: -13, right: 13, top: 11, bottom: -11, near: 1, far: 40 });
  scene.add(sun);

  const resolution = new Vector2(1, 1), lineMaterials = [];
  const line = (color, width) => { const m = new LineMaterial({ color, linewidth: width, resolution, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -6 }); m.userData.width = width; lineMaterials.push(m); return m; };
  const lines = { ink: line(INK, 1.15), fold: line(FOLD, 1), detail: line(DETAIL, 1), accent: line(ACCENT, 2.6), rim: line(ACCENT, 2) };
  const paper = new MeshLambertMaterial({ vertexColors: true, side: DoubleSide, polygonOffset: true, polygonOffsetFactor: 1, polygonOffsetUnits: 1 });
  const outline = new ShaderMaterial({
    side: BackSide, uniforms: { color: { value: new Color(INK) }, res: { value: resolution }, width: { value: 1 } },
    vertexShader: 'uniform vec2 res; uniform float width; void main(){ vec4 p = projectionMatrix * modelViewMatrix * vec4(position, 1.); vec2 d = (projectionMatrix * vec4(normalize(normalMatrix * normal), 0.)).xy; p.xy += (length(d) > 1e-5 ? normalize(d) : vec2(0.)) * width * 2. / res; gl_Position = p; }',
    fragmentShader: 'uniform vec3 color; void main(){ gl_FragColor = vec4(color, 1.); #include <colorspace_fragment>\n }'.replace('#include', '\n#include'),
  });

  const batch = () => ({ solids: [], round: [], ink: [], fold: [], detail: [] });
  const still = batch();
  const place = (geometry, x, y, z, turn = 0) => geometry.applyMatrix4(new Matrix4().makeRotationY(turn)).translate(...P(x, y, z).toArray());
  const addSolid = (into, geometry, tone, edge, angle = 30, isRound = false) => {
    geometry = geometry.index ? geometry.toNonIndexed() : geometry;
    const c = new Color(TONE[tone] || tone), n = geometry.attributes.position.count, colors = new Float32Array(n * 3);
    for (let i = 0; i < n; i++) colors.set([c.r, c.g, c.b], i * 3);
    geometry.setAttribute('color', new BufferAttribute(colors, 3));
    into.solids.push(geometry);
    if (isRound) into.round.push(geometry);
    if (edge) into[edge].push(...new EdgesGeometry(geometry, angle).attributes.position.array);
  };
  const box = (x0, x1, y0, y1, z0, z1, tone = 'object', edge = 'fold', into = still, turn = 0) =>
    addSolid(into, place(new BoxGeometry(x1 - x0, z1 - z0, y1 - y0), (x0 + x1) / 2, (y0 + y1) / 2, (z0 + z1) / 2, turn), tone, edge);
  const slab = (x0, x1, y0, y1, z0, z1, r, tone = 'object', edge = 'fold', into = still) => {
    const w = x1 - x0, d = y1 - y0, s = new Shape();
    s.moveTo(-w / 2 + r, -d / 2);
    [[w / 2 - r, -d / 2, w / 2, -d / 2, w / 2, -d / 2 + r], [w / 2, d / 2 - r, w / 2, d / 2, w / 2 - r, d / 2], [-w / 2 + r, d / 2, -w / 2, d / 2, -w / 2, d / 2 - r], [-w / 2, -d / 2 + r, -w / 2, -d / 2, -w / 2 + r, -d / 2]].forEach(([a, b, c, e, f, g]) => { s.lineTo(a, b); s.quadraticCurveTo(c, e, f, g); });
    const g = new ExtrudeGeometry(s, { depth: z1 - z0, bevelEnabled: false, curveSegments: 6 }).rotateX(-Math.PI / 2);
    addSolid(into, g.translate(...P((x0 + x1) / 2, (y0 + y1) / 2, z0).toArray()), tone, edge);
  };
  const tube = (x, y, z0, z1, r, tone = 'object', edge = 'fold', into = still, top = r) => addSolid(into, place(new CylinderGeometry(top, r, z1 - z0, 28), x, y, (z0 + z1) / 2), tone, edge, 40, true);
  const ball = (x, y, z, r, tone = 'leaf', into = still) => addSolid(into, place(new SphereGeometry(r, 24, 16), x, y, z), tone, null, 30, true);
  const strokes = (list, edge = 'detail', into = still) => list.forEach(([a, b]) => into[edge].push(...P(...a).toArray(), ...P(...b).toArray()));
  const loop = (points, edge, into) => strokes(points.map((p, i) => [p, points[(i + 1) % points.length]]), edge, into);
  const dashed = (a, b, on = .16, off = .13) => { const n = Math.hypot(...a.map((v, i) => b[i] - v)), at = t => a.map((v, i) => v + (b[i] - v) * t / n); for (let t = 0; t < n; t += on + off) strokes([[at(t), at(Math.min(n, t + on))]], 'fold'); };
  const merge = geometries => {
    const g = new BufferGeometry();
    for (const [name, size] of [['position', 3], ['normal', 3], ['color', 3]]) {
      const all = new Float32Array(geometries.reduce((n, o) => n + o.attributes[name].array.length, 0));
      let at = 0;
      geometries.forEach(o => { all.set(o.attributes[name].array, at); at += o.attributes[name].array.length; });
      g.setAttribute(name, new BufferAttribute(all, size));
    }
    return g;
  };
  const build = (from, parent = scene, material = paper, shadow = true) => {
    const mesh = new Mesh(merge(from.solids), material);
    mesh.castShadow = shadow; mesh.receiveShadow = true; parent.add(mesh);
    if (from.round.length) parent.add(new Mesh(merge(from.round), outline));
    for (const k of ['detail', 'fold', 'ink']) if (from[k].length) parent.add(new LineSegments2(new LineSegmentsGeometry().setPositions(from[k]), lines[k]));
    return mesh;
  };
  const liveMaterial = tone => new MeshLambertMaterial({ color: TONE[tone], side: DoubleSide, polygonOffset: true, polygonOffsetFactor: 1, polygonOffsetUnits: 1, userData: { rest: new Color(TONE[tone]) } });
  const glow = (m, k) => { m.color.copy(m.userData.rest).lerp(black, k); m.emissive.copy(black).lerp(accent, k); };
  const moving = (x, y, z, make, tone) => {
    const g = new Group(), b = batch(), o = P(x, y, z), material = tone ? liveMaterial(tone) : paper;
    make(b);
    g.position.copy(o);
    const inner = new Group();
    inner.position.copy(o).negate();
    g.add(inner); scene.add(g);
    build(b, inner, material, false);
    return { g, o, material };
  };

  slab(X0, X1, Y0, Y1, -.42, -.06, .7, 'plate', 'ink');
  slab(X0 + .22, X1 - .22, Y0 + .22, Y1 - .22, -.06, -.05, .52, 'lawn', 'detail');
  for (const [x, y] of [[X0 + .55, Y0 + .55], [X1 - .55, Y0 + .55], [X0 + .55, Y1 - .55], [X1 - .55, Y1 - .55]]) tube(x, y, -.05, -.03, .11, 'stone', 'fold');
  slab(-T - .14, W + T + .14, -T - .14, D + T + .14, -.05, -.004, .1, 'stone', 'fold');
  for (let k = 0; k < 6; k++) slab(W + T + .35 + k * .5, W + T + .75 + k * .5, MID - .5, MID + .5, -.05, -.01, .06, 'stone', 'fold');
  const grass = [[13.6, 1.2], [14.6, 2.2], [16.2, .4], [15.2, -.4], [16.9, 2.4], [14.1, 7.4], [15.6, 8.6], [16.7, 7.3], [14.4, 9.6], [2.3, -.85], [6.4, -.75], [10.7, -.85], [16.9, 9.4], [13.7, -.6]];
  grass.forEach(([x, y]) => strokes([-.12, 0, .12].map(o => [[x + o, y, -.05], [x + o * 1.7, y, .14 - Math.abs(o) * .4]]), 'fold'));

  const walls = (x0, x1, y0, y1, h) => box(x0, x1, y0, y1, 0, h, 'wall', 'ink');
  const pierced = (alongX, from, to, c, holes) => {
    const b = (p, q, z0, z1, tone, edge, grow = 0) => alongX ? box(p, q, c - grow, c + T + grow, z0, z1, tone, edge) : box(c - grow, c + T + grow, p, q, z0, z1, tone, edge);
    let at = from;
    holes.forEach(([p, q]) => {
      b(at, p, 0, HIGH, 'wall', null); b(p, q, 0, .8, 'wall', null); b(p, q, 1.85, HIGH, 'wall', null);
      b(p - .06, q + .06, .74, .8, 'cap', 'fold', .05); b((p + q) / 2 - .03, (p + q) / 2 + .03, .8, 1.85, 'cap', 'detail', -.05);
      const f = v => alongX ? [v[0], c, v[1]] : [c + T, v[0], v[1]];
      loop([[p, .8], [q, .8], [q, 1.85], [p, 1.85]].map(f), 'fold');
      at = q;
    });
    b(at, to, 0, HIGH, 'wall', null);
    const [a0, a1, b0, b1] = alongX ? [from, to, c, c + T] : [c, c + T, from, to];
    for (const z of [0, HIGH]) loop([[a0, b0, z], [a1, b0, z], [a1, b1, z], [a0, b1, z]], 'ink');
    strokes([[a0, b0], [a1, b0], [a1, b1], [a0, b1]].map(([x, y]) => [[x, y, 0], [x, y, HIGH]]), 'ink');
  };
  pierced(true, -T, W + T, D, [[1.25, 2.95], [9.0, 10.1]]);
  pierced(false, 0, D, -T, [[1.0, 2.7], [YB + 1, YB + 2.7]]);
  walls(-T, W + T, -T, 0, LOW);
  walls(W, W + T, 0, DOOR[0], LOW); walls(W, W + T, DOOR[1], D, LOW);
  const GAP = [1.55, 2.65];
  for (const y of [YF - T, YB]) { let at = 0; for (let i = 0; i < 3; i++) { walls(at, i * RW + GAP[0], y, y + T, LOW); at = i * RW + GAP[1]; } walls(at, W, y, y + T, LOW); }
  for (const x of [RW, 2 * RW]) { walls(x - T / 2, x + T / 2, 0, YF - T, LOW); walls(x - T / 2, x + T / 2, YB + T, D, LOW); }
  box(W - .03, W + T + .03, DOOR[0] - .1, DOOR[0], 0, 2.2, 'wall', 'ink');
  box(W - .03, W + T + .03, DOOR[1], DOOR[1] + .1, 0, 2.2, 'wall', 'ink');
  box(W - .03, W + T + .03, DOOR[0] - .1, DOOR[1] + .1, 2.2, 2.32, 'wall', 'ink');
  slab(W - .95, W - .15, MID - .42, MID + .42, 0, .03, .06, 'soft', 'fold');
  strokes([-.24, -.12, 0, .12, .24].map(o => [[W - .85, MID + o, .035], [W - .25, MID + o, .035]]));
  [[W - 1.5, .02], [W - 1.75, -.02], [W - 2.3, .03], [W - 2.52, 0]].forEach(([x, o]) => { slab(x - .07, x + .07, YF + .12 + o, YF + .42 + o, 0, .06, .06, 'object', 'fold'); slab(x - .065, x + .065, YF + .12 + o, YF + .27 + o, .06, .13, .05, 'dark', 'fold'); });

  const legs = (x0, x1, y0, y1, h, r = .035) => [[x0, y0], [x1, y0], [x0, y1], [x1, y1]].forEach(([x, y]) => box(x - r, x + r, y - r, y + r, 0, h, 'dark', 'fold'));
  const table = (x, y, w, d, h) => { legs(x - w / 2 + .08, x + w / 2 - .08, y - d / 2 + .08, y + d / 2 - .08, h - .06); slab(x - w / 2, x + w / 2, y - d / 2, y + d / 2, h - .06, h, .06, 'object', 'fold'); };
  const chair = (x, y, side) => { legs(x - .18, x + .18, y - .18, y + .18, .42, .022); slab(x - .23, x + .23, y - .23, y + .23, .42, .49, .06, 'soft', 'fold'); const [a, b] = side; box(x + a * .2 - (a ? .03 : .22), x + a * .2 + (a ? .03 : .22), y + b * .2 - (b ? .03 : .22), y + b * .2 + (b ? .03 : .22), .55, .95, 'soft', 'fold'); };
  const sofa = (x0, x1, y0, y1, back) => {
    slab(x0, x1, y0, y1, .1, .36, .1, 'soft', 'fold');
    const n = Math.max(1, Math.round((x1 - x0) / .8)), [a, b] = back, s = .2;
    if (b) { slab(x0, x1, b > 0 ? y1 - s : y0, b > 0 ? y1 : y0 + s, .36, .82, .09, 'soft', 'fold'); for (const x of [x0, x1 - s]) slab(x, x + s, y0, y1 - s, .36, .58, .09, 'soft', 'fold'); const w = (x1 - x0 - 2 * s) / n; for (let k = 0; k < n; k++) slab(x0 + s + k * w + .01, x0 + s + (k + 1) * w - .01, y0 + .02, y1 - s - .01, .36, .47, .07, 'object', 'fold'); }
    else { slab(a > 0 ? x1 - s : x0, a > 0 ? x1 : x0 + s, y0, y1, .36, .8, .09, 'soft', 'fold'); for (const y of [y0, y1 - .16]) slab(a > 0 ? x0 : x0 + s, a > 0 ? x1 - s : x1, y, y + .16, .36, .56, .07, 'soft', 'fold'); slab((a > 0 ? x0 : x0 + s) + .02, (a > 0 ? x1 - s : x1) - .02, y0 + .17, y1 - .17, .36, .47, .07, 'object', 'fold'); }
  };
  const plant = (x, y, h) => { tube(x, y, 0, h * .32, .13, 'object', 'fold', still, .18); [[0, 0, .62, .2], [-.13, .05, .5, .14], [.14, -.04, .52, .14], [.02, .02, .84, .14]].forEach(([a, b, z, r]) => ball(x + a, y + b, h * z, r * h)); };
  const lampStand = (x, y) => { tube(x, y, 0, .03, .16, 'dark'); tube(x, y, .03, 1.3, .015, 'dark', null); const m = moving(x, y, 1.45, b => addSolid(b, place(new CylinderGeometry(.13, .23, .3, 28), x, y, 1.42), 'object', 'fold', 40, true), 'object'); return m; };
  const tree = (x, y, h, r) => { tube(x, y, -.05, h, .06, 'dark'); ball(x, y, h + r * .55, r); ball(x + r * .55, y - r * .35, h + r * .2, r * .55); ball(x - r * .5, y - r * .3, h + r * .25, r * .5); };
  const hut = (x, y, z, w, d, h, r, into) => {
    box(x - w / 2, x + w / 2, y - d / 2, y + d / 2, z, z + h, 'object', 'fold', into);
    const s = new Shape(); s.moveTo(-d / 2 - .05, 0); s.lineTo(d / 2 + .05, 0); s.lineTo(0, r); s.closePath();
    addSolid(into, place(new ExtrudeGeometry(s, { depth: w + .08, bevelEnabled: false }).translate(0, 0, -(w + .08) / 2).rotateY(Math.PI / 2), x, y, z + h), 'soft', 'fold');
  };

  const ROOMS = [];
  const room = (name, x, y, furnish) => {
    const floor = liveMaterial('object'), slabFloor = new Mesh(new PlaneGeometry(RW - T, RD - T).rotateX(-Math.PI / 2), floor);
    const cx = x + RW / 2 + (x === 0 ? T / 4 : x > RW ? -T / 4 : 0), cy = y + RD / 2 + (y ? T / 2 : -T / 2);
    slabFloor.position.copy(P(cx, cy, .012)); slabFloor.receiveShadow = true; scene.add(slabFloor);
    const texture = document.createElement('canvas'); texture.width = 1024; texture.height = 160;
    const map = new CanvasTexture(texture); map.colorSpace = SRGBColorSpace; map.anisotropy = 8;
    const print = new Mesh(new PlaneGeometry(3.84, .6).rotateX(-Math.PI / 2), new MeshBasicMaterial({ map, transparent: true, depthWrite: false, polygonOffset: true, polygonOffsetFactor: -1, polygonOffsetUnits: -2 }));
    print.position.copy(P(x + RW / 2 + .02, y + (y ? 1.02 : .95), .02)); scene.add(print);
    const write = on => { const c = texture.getContext('2d'); c.clearRect(0, 0, 1024, 160); c.fillStyle = on ? '#FFFFFF' : '#1A1A17'; c.font = '600 116px Montserrat, sans-serif'; c.textBaseline = 'middle'; c.letterSpacing = '-2px'; c.fillText(SHORT[name] || name, 8, 84); map.needsUpdate = true; };
    const r = { name, x, y, floor, write, k: 0, printed: null, hit: slabFloor, ...furnish(x, y) };
    slabFloor.userData.room = ROOMS.length;
    ROOMS.push(r);
  };
  const lift = (part, dz, dx = 0, dy = 0) => k => part.g.position.set(part.o.x + dx * k, part.o.y + dz * k, part.o.z - dy * k);
  const pop = part => k => { part.g.visible = k > .01; part.g.scale.setScalar(Math.max(.001, k + Math.sin(k * Math.PI) * .12)); };
  const wave = (k, i, n) => smooth(k * (1 + n * .22) - i * .22);

  room(names[0], 0, YB, (x, y) => {
    table(x + 2.1, y + 2.15, 2.7, 1.15, .72);
    const homes = [[1.25, .5, .46, .26, .22], [2.05, .56, .5, .42, .26], [2.9, .5, .46, .3, .22]].map(([a, w, d, h, r]) => moving(x + a, y + 2.15, .72, b => hut(x + a, y + 2.15, .72, w, d, h, r, b), 'object'));
    const lamp = lampStand(x + .45, y + 3.2);
    plant(x + 3.75, y + 3.2, 1.0);
    box(x + 3.1, x + 3.85, D - .05, D, 1.05, 1.75, 'object', 'fold'); strokes([[[x + 3.2, D - .06, 1.15], [x + 3.45, D - .06, 1.5]], [[x + 3.45, D - .06, 1.5], [x + 3.75, D - .06, 1.15]]], 'fold');
    return { act: k => homes.forEach((h, i) => { const w = wave(k, i, 3); lift(h, .42)(w); }), lamp };
  });
  room(names[1], RW, YB, (x, y) => {
    const cx = x + 1.2;
    box(cx, cx + 1.9, D - .06, D, .72, 2.02, 'object', 'ink'); box(cx, cx + 1.9, D - .08, D, 1.78, 2.02, 'dark', 'fold');
    const day = (c, r) => [cx + .1 + c * .245, cx + .3 + c * .245, 1.52 - r * .24, 1.7 - r * .24], picks = [];
    for (let r = 0; r < 4; r++) for (let c = 0; c < 7; c++) { const [a, b, z0, z1] = day(c, r); if ((c === 4 && r === 1) || (c === 2 && r === 2)) picks.push(moving(a, D - .08, z0, q => box(a, b, D - .1, D - .06, z0, z1, 'object', 'fold', q), 'soft')); else loop([[a, D - .065, z0], [b, D - .065, z0], [b, D - .065, z1], [a, D - .065, z1]], 'detail'); }
    slab(x + 1.0, x + 3.2, y + 2.75, y + 3.2, .36, .44, .05, 'object', 'fold'); legs(x + 1.12, x + 3.08, y + 2.83, y + 3.12, .36);
    table(x + 2.1, y + 1.75, 1.15, .7, .44);
    const keys = moving(x + 2.1, y + 1.75, .44, b => { addSolid(b, place(new CylinderGeometry(.13, .13, .04, 24), x + 1.92, y + 1.75, .5), 'object', 'fold', 40, true); box(x + 2.04, x + 2.42, y + 1.72, y + 1.78, .48, .52, 'object', 'fold', b); box(x + 2.3, x + 2.35, y + 1.62, y + 1.72, .48, .52, 'object', 'fold', b); box(x + 2.37, x + 2.42, y + 1.62, y + 1.72, .48, .52, 'object', 'fold', b); }, 'object');
    chair(x + .95, y + 1.75, [-1, 0]); chair(x + 3.25, y + 1.75, [1, 0]);
    const lamp = lampStand(x + 3.75, y + 3.2); plant(x + .5, y + 3.15, 1.1);
    return { act: k => { picks.forEach((p, i) => { const w = wave(k, i, 2); lift(p, 0, 0, -.06)(w); }); lift(keys, .5)(smooth(k)); keys.g.rotation.y = k * Math.PI * 2; }, extra: [...picks, keys], lamp };
  });
  room(names[2], 2 * RW, 0, (x, y) => {
    sofa(x + .75, x + 3.0, y + 2.45, y + 3.35, [0, 1]); sofa(x + 3.05, x + 3.95, y + 1.25, y + 2.15, [1, 0]);
    tube(x + 1.9, y + 1.8, .06, .36, .06, 'dark'); tube(x + 1.9, y + 1.8, 0, .04, .26, 'dark'); tube(x + 1.9, y + 1.8, .34, .4, .46, 'object'); tube(x + 2.12, y + 1.7, .4, .5, .055, 'object');
    const lamp = lampStand(x + 3.75, y + 3.2); plant(x + .42, y + 3.1, 1.05);
    const bubble = (bx, by, z, w, dir) => moving(bx, by, z, b => { const h = .5, s = new Shape(), r = .16; s.moveTo(-w / 2 + r, 0); s.lineTo(dir * w * .1 - .1, 0); s.lineTo(dir * w * .3, -.24); s.lineTo(dir * w * .1 + .14, 0); s.lineTo(w / 2 - r, 0); s.quadraticCurveTo(w / 2, 0, w / 2, r); s.lineTo(w / 2, h - r); s.quadraticCurveTo(w / 2, h, w / 2 - r, h); s.lineTo(-w / 2 + r, h); s.quadraticCurveTo(-w / 2, h, -w / 2, h - r); s.lineTo(-w / 2, r); s.quadraticCurveTo(-w / 2, 0, -w / 2 + r, 0); addSolid(b, place(new ExtrudeGeometry(s, { depth: .1, bevelEnabled: false, curveSegments: 6 }), bx, by, z), 'object', 'ink'); strokes([[[bx - w / 2 + .18, by - .11, z + .33], [bx + w / 2 - .18, by - .11, z + .33]], [[bx - w / 2 + .18, by - .11, z + .18], [bx + w / 4 - .1, by - .11, z + .18]]], 'fold', b); });
    const talk = [bubble(x + 1.15, y + 2.3, 1.15, 1.15, -1), bubble(x + 3.0, y + 2.3, 1.75, 1.0, 1)];
    return { act: k => talk.forEach((b, i) => pop(b)(wave(k, i * 1.6, 3))), lamp };
  });
  room(names[3], 0, 0, (x, y) => {
    const drawers = [];
    slab(x + .55, x + 2.95, y + 2.95, y + 3.45, .08, .9, .04, 'object', 'ink');
    for (let c = 0; c < 4; c++) for (let r = 0; r < 2; r++) { const a = x + .6 + c * .58, z = .13 + r * .38; if (c === 2 && r === 1) drawers.push(moving(a, y + 2.95, z, b => { box(a, a + .54, y + 2.9, y + 2.95, z, z + .34, 'object', 'fold', b); box(a + .04, a + .5, y + 2.95, y + 3.38, z + .02, z + .24, 'object', 'fold', b); }, 'object')); else { box(a, a + .54, y + 2.92, y + 2.95, z, z + .34, 'soft', 'fold'); box(a + .2, a + .34, y + 2.89, y + 2.92, z + .2, z + .23, 'dark', null); } }
    table(x + 2.2, y + 1.85, 1.7, .72, .74);
    const screen = moving(x + 2.2, y + 1.98, .84, b => box(x + 1.75, x + 2.65, y + 1.95, y + 2.0, .88, 1.42, 'object', 'ink', b), 'object');
    tube(x + 2.2, y + 1.98, .74, .88, .04, 'dark'); slab(x + 1.95, x + 2.45, y + 1.58, y + 1.75, .74, .765, .03, 'soft', 'fold'); tube(x + 2.8, y + 1.75, .74, .84, .05, 'object');
    const badge = document.createElement('canvas'); badge.width = 180; badge.height = 108; const c = badge.getContext('2d'); c.strokeStyle = c.fillStyle = '#4A453F'; c.lineWidth = 5; c.beginPath(); c.arc(90, 38, 17, 0, 7); c.stroke(); c.beginPath(); c.arc(90, 98, 34, Math.PI, 0); c.stroke();
    const map = new CanvasTexture(badge); map.colorSpace = SRGBColorSpace; const face = new Mesh(new PlaneGeometry(.86, .5), new MeshBasicMaterial({ map, transparent: true, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -4 })); face.position.copy(P(x + 2.2, y + 1.945, 1.15)); scene.add(face);
    chair(x + 3.45, y + 1.75, [1, 0]);
    const lamp = lampStand(x + 3.7, y + 3.15); plant(x + .45, y + 2.2, .9);
    return { act: k => drawers.forEach(d => lift(d, 0, 0, -.36)(smooth(k))), extra: [screen], lamp };
  });
  room(names[4], RW, 0, (x, y) => {
    tube(x + 2.1, y + 1.95, 0, .05, .36, 'dark'); tube(x + 2.1, y + 1.95, .05, .68, .055, 'dark'); tube(x + 2.1, y + 1.95, .68, .75, .82, 'object');
    const coins = [];
    [[-.4, .18, 3], [-.12, .36, 5], [.2, .2, 4]].forEach(([a, b, n]) => { for (let i = 0; i < n; i++) { const m = moving(x + 2.1 + a, y + 1.95 + b, .75 + i * .07, q => tube(x + 2.1 + a, y + 1.95 + b, .75 + i * .07, .81 + i * .07, .12, 'object', 'fold', q), 'soft'); coins.push(m); } });
    slab(x + 2.2, x + 2.48, y + 1.38, y + 1.78, .75, .83, .05, 'dark', 'fold');
    const card = moving(x + 2.0, y + 1.5, .8, b => slab(x + 1.7, x + 2.12, y + 1.42, y + 1.7, .78, .8, .04, 'object', 'fold', b), 'object');
    chair(x + .95, y + 1.95, [-1, 0]); chair(x + 3.25, y + 1.95, [1, 0]);
    slab(x + .5, x + 1.45, y + 3.02, y + 3.45, .08, .72, .04, 'object', 'ink'); strokes([[[x + .97, y + 3.015, .12], [x + .97, y + 3.015, .68]]], 'fold'); plant(x + 3.75, y + 3.1, 1.05);
    const lamp = lampStand(x + 3.1, y + 3.2);
    return { act: k => { coins.forEach((m, i) => { const w = wave(k, i * .5, 7); m.g.visible = w > .02; lift(m, .9 * (1 - w))(1); }); lift(card, .03, .32)(smooth(k * 1.6)); }, extra: [card], lamp };
  });
  room(names[5], 2 * RW, YB, (x, y) => {
    const a0 = x + .3, a1 = x + 2.55, y0 = D - .42; let seed = 7; const rnd = () => (seed = seed * 16807 % 2147483647) / 2147483647, out = [];
    box(a0, a1, D - .03, D, 0, 1.9, 'dark', null); for (let k = 0; k < 4; k++) box(a0 + k * .735, a0 + .045 + k * .735, y0, D, 0, 1.9, 'object', 'fold'); for (let r = 0; r < 5; r++) box(a0, a1, y0, D, r * .465, r * .465 + .04, 'object', 'fold');
    for (let r = 0; r < 4; r++) for (let k = 0; k < 3; k++) { let a = a0 + .06 + k * .735; const end = a + .66 - rnd() * .22; while (a < end) { const w = .05 + rnd() * .045, h = .26 + rnd() * .12, z = r * .465 + .04, make = q => box(a, a + w, y0 + .05, D - .05, z, z + h, rnd() > .7 ? 'dark' : 'soft', 'fold', q); if ((r === 2 || r === 3) && k === 1 && out.length < 3 && a > a0 + .9 && a < a0 + 1.3) out.push(moving(a, y0, z, make, 'soft')); else make(still); a += w + .004; } }
    table(x + 1.75, y + 1.95, 1.5, .75, .74);
    const pages = [-1, 1].map(s => moving(x + 1.75, y + 1.95, .78, b => box(Math.min(x + 1.75, x + 1.75 + s * .36), Math.max(x + 1.75, x + 1.75 + s * .36), y + 1.72, y + 2.18, .77, .79, 'object', 'fold', b), 'object'));
    chair(x + .7, y + 1.9, [-1, 0]); sofa(x + 2.95, x + 3.85, y + 1.6, y + 2.5, [1, 0]);
    const lamp = lampStand(x + 3.75, y + 3.2);
    return { act: k => { out.forEach((b, i) => lift(b, 0, 0, -.3)(wave(k, i, 3))); pages.forEach((p, i) => { p.g.rotation.z = (i ? 1 : -1) * .5 * smooth(k); }); }, extra: pages, lamp };
  });

  tree(W + 2.4, D + .1, 1.4, .95); tree(W + 3.9, .1, 1.1, .75); tree(-.75, -.6, .6, .45);
  [[W + .9, .3, .34], [W + 1.45, -.1, .26], [W + .85, D - .7, .36], [4.6, -.75, .26], [5.1, -.8, .2], [9.0, -.75, .28]].forEach(([x, y, r]) => { ball(x, y, r * .6, r); ball(x + r * .8, y - r * .2, r * .4, r * .65); });

  const doorMaterial = liveMaterial('soft'), door = new Group(), hinge = P(W + T / 2, DOOR[1], 0), leaf = batch();
  box(W + T / 2 - .035, W + T / 2 + .035, DOOR[0] + .02, DOOR[1] - .02, .03, 2.16, 'object', 'ink', leaf);
  for (const z of [.25, 1.25]) loop([[W + T / 2 + .04, DOOR[0] + .2, z], [W + T / 2 + .04, DOOR[1] - .2, z], [W + T / 2 + .04, DOOR[1] - .2, z + .7], [W + T / 2 + .04, DOOR[0] + .2, z + .7]], 'fold', leaf);
  ball(W + T / 2 + .09, DOOR[0] + .12, 1.08, .045, 'dark', leaf);
  door.position.copy(hinge); const inner = new Group(); inner.position.copy(hinge).negate(); door.add(inner); scene.add(door); build(leaf, inner, doorMaterial, false);
  const frame = new LineSegments2(new LineSegmentsGeometry(), lines.rim), hot = [], q = W + T + .035;
  [[[q, DOOR[0] - .1, 0], [q, DOOR[0] - .1, 2.32]], [[q, DOOR[0] - .1, 2.32], [q, DOOR[1] + .1, 2.32]], [[q, DOOR[1] + .1, 2.32], [q, DOOR[1] + .1, 0]], [[q, DOOR[0], 0], [q, DOOR[0], 2.2]], [[q, DOOR[0], 2.2], [q, DOOR[1], 2.2]], [[q, DOOR[1], 2.2], [q, DOOR[1], 0]]].forEach(([a, b]) => hot.push(...P(...a).toArray(), ...P(...b).toArray()));
  frame.geometry.setPositions(hot); scene.add(frame);

  const [px, py] = PHONE, phoneMaterial = liveMaterial('object');
  const phone = moving(px, py, 0, b => slab(px - .62, px + .62, py - 1.12, py + 1.12, -.01, .2, .22, 'object', 'ink', b));
  const face = document.createElement('canvas'); face.width = 300; face.height = 560;
  const faceMap = new CanvasTexture(face); faceMap.colorSpace = SRGBColorSpace; faceMap.anisotropy = 8;
  const faceMesh = new Mesh(new PlaneGeometry(1.12, 2.1).rotateX(-Math.PI / 2).rotateY(Math.PI / 2 * 0), new MeshBasicMaterial({ map: faceMap, transparent: true, polygonOffset: true, polygonOffsetFactor: -2, polygonOffsetUnits: -4 }));
  faceMesh.position.set(0, .206, 0); phone.g.add(faceMesh); faceMesh.userData.phone = true; phoneMaterial.dispose();
  const drawFace = state => {
    const c = face.getContext('2d'), on = state === 'answer', sent = state === 'sent';
    c.clearRect(0, 0, 300, 560); c.beginPath(); c.roundRect(6, 6, 288, 548, 46); c.fillStyle = on ? ACCENT : '#FAF7F2'; c.fill(); c.lineWidth = 3; c.strokeStyle = on ? ACCENT : FOLD; c.stroke();
    c.lineCap = c.lineJoin = 'round'; c.strokeStyle = on ? '#FFFFFF' : INK; c.lineWidth = on ? 20 : 9; c.beginPath();
    if (on) { c.moveTo(84, 270); c.lineTo(130, 320); c.lineTo(218, 214); } else { c.moveTo(70, 196); c.lineTo(150, 122); c.lineTo(230, 196); c.moveTo(92, 180); c.lineTo(92, 274); c.lineTo(208, 274); c.lineTo(208, 180); c.moveTo(134, 274); c.lineTo(134, 220); c.lineTo(166, 220); c.lineTo(166, 274); }
    c.stroke(); c.lineWidth = 3;
    if (!on) { [[330, 200], [362, 140]].forEach(([y, w]) => { c.fillStyle = DETAIL; c.beginPath(); c.roundRect(50, y, w, 14, 7); c.fill(); }); }
    c.beginPath(); c.roundRect(50, 434, 200, 64, 18); c.fillStyle = on ? '#FFFFFF' : sent ? ACCENT : '#FFFFFF'; c.fill(); if (!on) { c.strokeStyle = sent ? ACCENT : INK; c.stroke(); }
    faceMap.needsUpdate = true;
  };

  build(still);
  const curve = (points, r = .32) => { const out = [points[0]]; for (let i = 1; i < points.length - 1; i++) { const [a, b, c] = [points[i - 1], points[i], points[i + 1]], u = (p, s) => { const n = Math.hypot(p[0] - s[0], p[1] - s[1]); return [(p[0] - s[0]) / n, (p[1] - s[1]) / n]; }, f = u(a, b), g = u(c, b); for (let t = 0; t <= 8; t++) { const k = t / 8; out.push([b[0] + f[0] * r * (1 - k) ** 2 + g[0] * r * k ** 2, b[1] + f[1] * r * (1 - k) ** 2 + g[1] * r * k ** 2]); } } out.push(points.at(-1)); return out; };
  const WIRE = .055, routes = ROOMS.map(r => {
    const doorX = r.x + (GAP[0] + GAP[1]) / 2, end = r.y ? YB + .42 : YF - .42, points = curve([[px - .62, MID], [doorX, MID], [doorX, end]]).map(([x, y]) => P(x, y, WIRE)), sum = [0];
    points.forEach((p, i) => { if (i) sum.push(sum[i - 1] + p.distanceTo(points[i - 1])); });
    return { points, sum, length: sum.at(-1) };
  });
  const flat = points => points.slice(1).flatMap((p, i) => [...points[i].toArray(), ...p.toArray()]);
  scene.add(new LineSegments2(new LineSegmentsGeometry().setPositions(routes.flatMap(r => flat(r.points))), lines.ink));
  ROOMS.forEach((r, i) => { const e = routes[i].points.at(-1), s = new Mesh(new CircleGeometry(.07, 20).rotateX(-Math.PI / 2), new MeshBasicMaterial({ color: FOLD })); s.position.copy(e); scene.add(s); r.socket = s.material; });
  const wires = routes.map(r => { const l = new LineSegments2(new LineSegmentsGeometry().setPositions(flat(r.points)), lines.accent); l.visible = false; scene.add(l); return l; });
  const beads = [0, 1, 2, 3, 4, 5].map(k => { const m = new Mesh(new SphereGeometry(.17 - k * .022, 20, 14), new MeshBasicMaterial({ color: ACCENT, transparent: true, opacity: 1 - k * .16, depthWrite: k === 0 })); m.visible = false; scene.add(m); return m; });
  const along = (route, t) => { const d = clamp(t) * route.length; let i = 1; while (i < route.sum.length - 1 && route.sum[i] < d) i++; return route.points[i - 1].clone().lerp(route.points[i], (d - route.sum[i - 1]) / (route.sum[i] - route.sum[i - 1] || 1)); };

  const TIME = { travel: 1300, door: 420, work: 1300, reply: 3500, answer: 4600, rest: 5600, end: 6200 };
  const state = { room: -1, start: -1e9, phase: '', turn: 0, goal: 0, held: null };
  let frameId = 0, seen = true, width = 1, height = 1, faceState = '';
  const phases = [[TIME.door, 'sent'], [TIME.work, 'door'], [TIME.reply, 'work'], [TIME.answer, 'reply'], [TIME.rest, 'answer'], [Infinity, 'rest']];
  function pose(ms) {
    const i = state.room, route = routes[i], going = ms < TIME.travel, back = ms >= TIME.reply && ms < TIME.answer;
    const press = ms < 260 ? Math.sin(clamp(ms / 260) * Math.PI) : 0, open = smooth((ms - TIME.door) / 420) * (1 - smooth((ms - TIME.answer - 300) / 500));
    phone.g.position.y = phone.o.y - press * .09;
    glow(doorMaterial, open); door.rotation.y = -open * 1.35; frame.visible = open > .3;
    wires.forEach((w, k) => { w.visible = k === i && (going || back); });
    beads.forEach((b, k) => { const lag = k * .022, t = going ? ms / TIME.travel - lag : 1 - ((ms - TIME.reply) / (TIME.answer - TIME.reply) - lag); b.visible = i >= 0 && (going || back) && t >= 0 && t <= 1; if (b.visible) b.position.copy(along(route, smooth(t))).setY(.17); });
    ROOMS.forEach((r, k) => {
      const live = k === i ? smooth((ms - TIME.work) / 160) * (1 - smooth((ms - TIME.answer - 200) / 420)) : 0, act = k === i ? clamp((ms - TIME.work - 80) / 1100) * (1 - smooth((ms - TIME.answer - 200) / 420)) : 0;
      if (live === r.k && act === r.a) return;
      r.k = live; r.a = act; glow(r.floor, live); glow(r.lamp.material, live); (r.extra || []).forEach(e => e.material !== paper && glow(e.material, live)); r.act(act); r.socket.color.set(live > .5 ? '#FFFFFF' : FOLD);
      if ((live > .5) !== r.printed) { r.printed = live > .5; r.write(r.printed); }
    });
    const next = ms >= TIME.answer && ms < TIME.rest ? 'answer' : i >= 0 && ms < TIME.answer ? 'sent' : 'rest';
    if (next !== faceState) { faceState = next; drawFace(next); }
    const phase = i < 0 ? 'rest' : phases.find(([t]) => ms < t)[1];
    if (phase !== state.phase) { state.phase = phase; onPhase?.(phase, i); }
  }

  const iso = Math.atan(1 / Math.SQRT2), corners = [[X0, Y0, -.42], [X1, Y0, -.42], [X1, Y1, -.42], [X0, Y1, 0], [-T, D, HIGH], [W, D, HIGH], [W + 2.4, D + .1, 2.95], [-T, 0, HIGH]].map(p => P(...p));
  function aim() {
    const a = Math.PI / 4 + state.turn, d = 50;
    camera.position.set(Math.sin(a) * Math.cos(iso) * d, Math.sin(iso) * d, Math.cos(a) * Math.cos(iso) * d); camera.lookAt(0, 0, 0); camera.updateMatrixWorld();
    const inverse = camera.matrixWorldInverse, v = corners.map(c => c.clone().applyMatrix4(inverse)), xs = v.map(p => p.x), ys = v.map(p => p.y);
    const cx = (Math.min(...xs) + Math.max(...xs)) / 2, cy = (Math.min(...ys) + Math.max(...ys)) / 2, need = Math.max((Math.max(...xs) - Math.min(...xs)) / width, (Math.max(...ys) - Math.min(...ys)) / height) * 1.02;
    Object.assign(camera, { left: cx - need * width / 2, right: cx + need * width / 2, top: cy + need * height / 2, bottom: cy - need * height / 2 }); camera.updateProjectionMatrix();
  }
  function draw(now) {
    frameId = 0;
    const ms = state.held ?? now - state.start, busy = state.held === null && state.room >= 0 && ms < TIME.end, swing = Math.abs(state.goal - state.turn) > .001;
    if (swing) { state.turn += (state.goal - state.turn) * .16; aim(); }
    pose(Math.max(0, ms));
    renderer.render(scene, camera);
    if (seen && (busy || swing)) request();
  }
  const request = () => { if (!frameId) frameId = requestAnimationFrame(draw); };
  function resize() {
    const box = canvas.parentElement.getBoundingClientRect(), dpr = Math.min(devicePixelRatio || 1, 2);
    width = Math.max(1, box.width); height = Math.max(1, box.height);
    renderer.setPixelRatio(dpr); renderer.setSize(width, height, false); resolution.set(width * dpr, height * dpr);
    lineMaterials.forEach(m => { m.resolution.copy(resolution); m.linewidth = m.userData.width * dpr * clamp(width / 700, .62, 1); }); outline.uniforms.width.value = .55 * dpr;
    aim(); request();
  }
  const ray = new Raycaster(), targets = [...ROOMS.map(r => r.hit), faceMesh];
  const pickAt = e => { const b = canvas.getBoundingClientRect(); ray.setFromCamera(new Vector2((e.clientX - b.left) / b.width * 2 - 1, 1 - (e.clientY - b.top) / b.height * 2), camera); return ray.intersectObjects(targets)[0]?.object.userData; };
  let grab = null;
  canvas.style.touchAction = 'pan-y';
  canvas.addEventListener('pointerdown', e => { grab = { x: e.clientX, moved: false, from: state.goal }; });
  canvas.addEventListener('pointermove', e => { if (!grab) { const h = pickAt(e); canvas.style.cursor = h ? 'pointer' : 'grab'; return; } const dx = e.clientX - grab.x; if (Math.abs(dx) > 6) { grab.moved = true; canvas.setPointerCapture(e.pointerId); } if (grab.moved) { state.goal = clamp(grab.from - dx * .004, -.5, .5); request(); } });
  const drop = e => { if (grab && !grab.moved && e.type === 'pointerup') { const h = pickAt(e); if (h?.phone) onPhone?.(); else if (h?.room !== undefined) onRoom?.(h.room); } if (grab) { grab = null; state.goal = 0; request(); } };
  canvas.addEventListener('pointerup', drop); canvas.addEventListener('pointercancel', drop);
  new ResizeObserver(resize).observe(canvas.parentElement);
  new IntersectionObserver(([e]) => { seen = e.isIntersecting; if (seen) request(); }).observe(canvas);

  ROOMS.forEach(r => r.write(false)); drawFace('rest'); renderer.shadowMap.needsUpdate = true; resize();
  document.fonts?.load('600 116px Montserrat').then(() => { ROOMS.forEach(r => r.write(r.printed === true)); request(); });
  return {
    duration: TIME.end,
    send(i) { state.room = i; state.phase = ''; state.held = null; state.start = performance.now(); request(); },
    hold(i, ms = 2700) { state.room = i; state.phase = ''; state.held = ms; cancelAnimationFrame(frameId); draw(0); },
    info: () => ({ calls: renderer.info.render.calls, triangles: renderer.info.render.triangles }),
  };
}
