import * as THREE from 'three';
import { RoundedBoxGeometry } from 'three/addons/geometries/RoundedBoxGeometry.js';

const types = ['Renault Master - van', 'Ducato - van', 'Ford 608 - leve', 'Mercedes - médio', 'Volvo - pesado', 'Ônibus'];
const dimensions = [[2.1, 5.9, 2.65], [2.05, 5.4, 2.5], [2.2, 5.8, 2.9], [2.5, 8, 3.5], [2.55, 10.5, 3.9], [2.55, 11, 3.4]];
const exitDuration = 11000;
const clearanceDuration = 500;
const approachDuration = 9000;
const stopDuration = 550;
const reverseDuration = 8500;
const entryStart = exitDuration + clearanceDuration;
const reverseStart = entryStart + approachDuration + stopDuration;
const slotDuration = reverseStart + reverseDuration;
const loadingDuration = slotDuration * 4;
const firstDeparture = 9000;
const initialTypes = [0, 1, 4, 5];

export function createSimulation(root, { infographic = false } = {}) {
    const canvas = root.querySelector('canvas');
    const button = root.querySelector('[data-yard-playback]');
    const labels = [...root.querySelectorAll('[data-vehicle-status]')];
    const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
    const renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
    renderer.setPixelRatio(Math.min(devicePixelRatio, 1.65));
    renderer.shadowMap.enabled = true;
    renderer.shadowMap.type = THREE.PCFShadowMap;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;

    const scene = new THREE.Scene();
    renderer.setClearColor(infographic ? '#b9e4e8' : '#c7d6df', 1);
    if (!infographic) scene.fog = new THREE.Fog('#c7d6df', 90, 190);
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.toneMappingExposure = 1.05;
    const camera = infographic
        ? new THREE.OrthographicCamera(-43.5, 43.5, 29, -29, .1, 250)
        : new THREE.PerspectiveCamera(36, 1.5, .1, 220);
    camera.position.set(40, 36, 56);
    camera.lookAt(-1, 0, 0);
    camera.updateMatrixWorld();

    scene.add(new THREE.HemisphereLight('#eaf3ff', '#7d8184', 1.55));
    const sun = new THREE.DirectionalLight('#fff1dd', 2.9);
    sun.position.set(-25, 44, 22);
    sun.castShadow = true;
    Object.assign(sun.shadow.camera, { left: -42, right: 42, top: 35, bottom: -35, far: 110 });
    sun.shadow.mapSize.set(2048, 2048);
    sun.shadow.normalBias = .045;
    sun.shadow.radius = 2;
    scene.add(sun);

    const materials = new Map();
    function box(parent, color, width, height, length, x, y, z, radius = 0) {
        if (infographic && parent === scene) {
            color = ({ '#26343d': '#637c89', '#dadcda': '#f3f5ed',
                '#8e9ba0': '#689aa9', '#25323a': '#91bdc4', '#325969': '#e8ede7',
                '#416673': '#6c9ba9', '#c4ccce': '#eff3ec' })[color] || color;
        }
        if (!materials.has(color)) materials.set(color, new THREE.MeshStandardMaterial({ color, roughness: .54, metalness: .16 }));
        const geometry = radius
            ? new RoundedBoxGeometry(width, height, length, 2, radius)
            : new THREE.BoxGeometry(width, height, length);
        const mesh = new THREE.Mesh(geometry, materials.get(color));
        mesh.position.set(x, y, z);
        mesh.castShadow = height > .15;
        mesh.receiveShadow = true;
        parent.add(mesh);
        return mesh;
    }

    const ground = new THREE.Mesh(new THREE.PlaneGeometry(230, 230),
        new THREE.MeshStandardMaterial({ color: '#66716f', roughness: .96 }));
    ground.rotation.x = -Math.PI / 2;
    ground.receiveShadow = true;
    scene.add(ground);
    if (infographic) ground.material.color.set('#b9e4e8');
    const asphaltCanvas = document.createElement('canvas');
    asphaltCanvas.width = asphaltCanvas.height = 128;
    const asphaltContext = asphaltCanvas.getContext('2d');
    const pixels = asphaltContext.createImageData(128, 128);
    let seed = 71;
    for (let i = 0; i < pixels.data.length; i += 4) {
        seed = (seed * 1664525 + 1013904223) >>> 0;
        const grain = 106 + (seed % 29);
        pixels.data.set([grain, grain + 3, grain + 4, 255], i);
    }
    asphaltContext.putImageData(pixels, 0, 0);
    const asphalt = new THREE.CanvasTexture(asphaltCanvas);
    asphalt.wrapS = asphalt.wrapT = THREE.RepeatWrapping;
    asphalt.repeat.set(48, 48);
    asphalt.colorSpace = THREE.SRGBColorSpace;
    if (!infographic) ground.material.map = asphalt;

    // Geometry, light, vehicles and road markings share the same world space.
    box(scene, '#8b9294', 64, .16, 29, 0, -.04, -10);
    box(scene, '#25323a', 50, .12, 16, 0, .02, 17);
    box(scene, '#c4c8c5', 53, .28, 1.1, 0, .10, -23);
    box(scene, '#dadcda', 49, 10, .45, 0, 5, -21);
    box(scene, '#8e9ba0', 49, .4, 15, 0, 10.2, -14);
    box(scene, '#c4ccce', .45, 10, 15, -24.5, 5, -14);
    box(scene, '#c4ccce', .45, 10, 15, 24.5, 5, -14);
    const bayCenters = [12, 4, -4, -16];
    for (const [index, x] of bayCenters.entries()) {
        box(scene, '#26343d', 6.5, 6.6, .2, x, 3.3, -14);
        box(scene, '#9ea9ae', 7, 2.9, .5, x, 8.3, -14);
        for (let y = 6.8; y < 9.5; y += .28) box(scene, '#707f88', 6.8, .025, .08, x, y, -13.7);
        for (const side of [-1, 1]) {
            box(scene, '#d1d6d5', .45, 7, .65, x + side * 3.6, 3.5, -14);
            box(scene, '#edb743', .18, 1.25, .18, x + side * 3.1, .64, -11.8, .06);
            box(scene, '#f1c85e', .07, .025, 16, x + side * 3.25, .18, -4);
        }
        box(scene, index === 3 ? '#f3b34c' : '#50b7b0', 5.8, .12, .08, x, 7.15, -13.6);
        box(scene, '#f1c85e', 6.5, .025, .08, x, .18, 4);
        box(scene, '#fff2d1', 3, .06, .25, x, 6.3, -13.4);
    }
    for (let x = -45; x < 48; x += 5) box(scene, '#d8dedc', 2.8, .025, .12, x, .10, 19);
    for (const x of [-13, 12]) {
        const arrow = new THREE.Shape();
        arrow.moveTo(-1.4, 0); arrow.lineTo(.1, .8); arrow.lineTo(.1, .3);
        arrow.lineTo(1.6, .3); arrow.lineTo(1.6, -.3); arrow.lineTo(.1, -.3);
        arrow.lineTo(.1, -.8); arrow.closePath();
        const marking = new THREE.Mesh(new THREE.ShapeGeometry(arrow), new THREE.MeshBasicMaterial({ color: '#e2e6e3', side: THREE.DoubleSide }));
        marking.rotation.x = -Math.PI / 2;
        marking.position.set(x, .11, 15);
        scene.add(marking);
    }
    // Workshop equipment remains inside the maintenance bay.
    for (const x of [-18, -14]) {
        box(scene, '#34768c', .3, 3.3, .35, x, 1.65, -8);
        box(scene, '#34768c', 1.8, .15, .3, x, .35, -8);
    }
    for (const x of [-22, 22]) {
        box(scene, '#4f6069', .14, 9, .14, x, 4.5, 7);
        box(scene, '#d8e0e2', 1.2, .14, .45, x - .4, 9, 7, .06);
    }
    box(scene, '#325969', 4, 7.8, 11, 20, 3.9, -7);
    for (const y of [2.7, 5.5]) box(scene, '#416673', 4.04, 1.9, 8.5, 20, y, -6);
    for (let i = 0; i < 5; i++) {
        box(scene, '#a98b60', 1.3, .8, 1.1, 22, .48, i * 1.3 - 7, .04);
    }
    const cladding = new THREE.InstancedMesh(
        new THREE.BoxGeometry(.035, 2.7, .06),
        new THREE.MeshStandardMaterial({ color: '#a7b4ba', metalness: .35, roughness: .62 }),
        164,
    );
    for (let i = 0; i < 164; i++) {
        cladding.setMatrixAt(i, new THREE.Matrix4().makeTranslation(-24.4 + i * .3, 8.4, -13.7));
    }
    scene.add(cladding);
    if (infographic) {
        box(scene, '#ef993d', 49, 1, .18, 0, 5.8, -13.5);
        for (const [rackX, rackZ] of [[-32, -18], [-32, -25], [30, -18], [30, -25]]) {
            for (const side of [-1, 1]) {
                box(scene, '#ed993b', .12, 5.6, .12, rackX + side * 2, 2.8, rackZ);
            }
            for (const y of [.3, 2.8, 5.3]) {
                box(scene, '#d7b786', 4.2, .15, 2.1, rackX, y, rackZ);
                for (const side of [-1, 1]) {
                    box(scene, '#cfaa73', 1.5, 1.3, 1.5, rackX + side * 1, y + .73, rackZ, .035);
                    box(scene, '#edcc9a', .12, 1.32, 1.52, rackX + side * 1, y + .73, rackZ);
                }
            }
        }
        const forklift = new THREE.Group();
        forklift.position.set(-29, 0, -5);
        box(forklift, '#efb734', 1.7, 1, 2.4, 0, .8, 0, .14);
        box(forklift, '#f2c846', 1.8, .15, 1.6, 0, 2.55, -.35, .05);
        for (const side of [-1, 1]) {
            box(forklift, '#405867', .10, 2.4, .12, side * .75, 1.4, .85);
            box(forklift, '#405867', .12, 3.1, .18, side * .6, 1.55, 1.3);
            box(forklift, '#e8b342', .15, .10, 1.9, side * .6, .2, 2);
            for (const z of [-.7, .7]) {
                const wheel = new THREE.Mesh(new THREE.CylinderGeometry(.35, .35, .23, 16), materials.get('#405867'));
                wheel.rotation.z = Math.PI / 2;
                wheel.position.set(side * .85, .35, z);
                forklift.add(wheel);
            }
        }
        scene.add(forklift);
    }

    const ribGeometry = new THREE.BoxGeometry(1, 1, 1);
    const ribMaterial = new THREE.MeshStandardMaterial({ color: '#b0bbc2', metalness: .35, roughness: .52 });

    function vanBody(group, width, length, height, axles, passenger) {
        const half = length / 2;
        const roofFront = length * (passenger ? .17 : .13);
        const glassBottom = length * .34;
        const shape = new THREE.Shape();
        shape.moveTo(-half, .57);
        for (const axle of axles) {
            const center = axle * length;
            shape.lineTo(center - .48, .57);
            shape.bezierCurveTo(center - .44, 1.15, center + .44, 1.15, center + .48, .57);
        }
        shape.lineTo(half - .12, .57);
        shape.quadraticCurveTo(half, .67, half, .89);
        shape.quadraticCurveTo(half, 1.16, half - .19, 1.24);
        shape.lineTo(glassBottom, 1.48);
        shape.lineTo(roofFront, height - .12);
        shape.quadraticCurveTo(roofFront - .14, height, roofFront - .36, height);
        shape.lineTo(-half + .25, height);
        shape.quadraticCurveTo(-half, height, -half, height - .25);
        shape.closePath();
        const shell = new THREE.Mesh(
            new THREE.ExtrudeGeometry(shape, { depth: width - .12, bevelSize: .055, bevelThickness: .06, bevelSegments: 3, curveSegments: 12 }),
            new THREE.MeshPhysicalMaterial({ color: '#e9edf0', roughness: .48, clearcoat: .45 }),
        );
        shell.rotation.y = -Math.PI / 2;
        shell.position.x = (width - .12) / 2;
        shell.castShadow = shell.receiveShadow = true;
        group.add(shell);

        const rise = height - .12 - 1.48;
        const run = glassBottom - roofFront;
        const windshield = box(group, '#304656', width * .85, Math.hypot(rise, run) * .88, .04,
            0, 1.48 + rise / 2, roofFront + run / 2 + .075, .018);
        windshield.rotation.x = -Math.atan2(run, rise);
        box(group, '#35434e', width * .96, .2, .16, 0, .73, half - .04, .065);
        box(group, '#26323b', width * .58, .16, .055, 0, 1.06, half + .035, .023);
        box(group, '#3a4750', width * .93, .17, .13, 0, .69, -half - .035, .045);
        for (const side of [-1, 1]) {
            box(group, '#3c4d58', .04, .44, length * .16, side * width * .508, height - .52, roofFront - .12, .017);
            box(group, '#263640', .22, .21, .16, side * width * .58, 1.65, glassBottom - .04, .055);
            box(group, '#53616b', .045, .085, length * .42, side * width * .505, .72, 0);
            box(group, '#b0bcc4', .035, height - .91, .023, side * width * .507, height / 2 + .1, length * .04);
            box(group, '#40505c', .035, .045, .16, side * width * .509, 1.39, length * .08);
            box(group, '#a23736', .14, .37, .058, side * width * .44, 1.33, -half - .055, .025);
            if (passenger) {
                for (const z of [-length * .32, -length * .12]) {
                    box(group, '#415664', .04, .54, length * .17, side * width * .509, height - .56, z, .018);
                }
            }
        }
    }

    function vehicle(type, bayIndex) {
        const passenger = type === 1;
        const [width, length, height] = dimensions[type];
        const group = new THREE.Group();
        const paint = '#e9edf0';
        const truck = type >= 2 && type <= 4;
        const axlePositions = type === 4 ? [-.34, -.21, .34] : [-.31, .31];
        box(group, '#28323b', width * .76, .22, length * .92, 0, .48, 0);
        if (truck) {
            box(group, paint, width, height - .8, length * .66, 0, (height + .8) / 2, -length * .16, .1);
            const nose = length / 2;
            const cabLength = Math.min(2.4, length * .3);
            const cabCenter = nose - cabLength / 2;
            const glassHeight = .69;
            const sill = type === 2 ? 1.55 : 1.86;
            const cabWidth = width * .94;
            box(group, '#d8e1e6', cabWidth, sill - .48, cabLength, 0, (sill + .48) / 2, cabCenter, .19);
            const glass = box(group, '#293e4b', cabWidth * .96, glassHeight + .14, cabLength - .27,
                0, sill + glassHeight / 2, cabCenter - .06, .15);
            glass.rotation.x = -.15;
            box(group, '#dce4e7', cabWidth * .98, .28, cabLength - .33,
                0, sill + glassHeight + .095, cabCenter - .11, .12);
            box(group, '#28333a', cabWidth * .62, .43, .09, 0, 1.12, nose - .005, .04);
            for (const y of [.98, 1.09, 1.2]) {
                box(group, '#96a3ab', cabWidth * .54, .027, .035, 0, y, nose + .046);
            }
            box(group, '#53616a', cabWidth * .96, .2, .2, 0, .63, nose - .08, .07);
            box(group, '#eef1e9', .39, .10, .04, 0, .76, nose + .025);
            box(group, '#58646b', .035, height - 1.12, .06, 0, (height + .8) / 2, -length * .491);
            const ribs = new THREE.InstancedMesh(ribGeometry, ribMaterial, 30);
            group.add(ribs);
            let ribIndex = 0;
            for (const side of [-1, 1]) {
                const edge = side * cabWidth * .47;
                box(group, '#cad5db', .14, glassHeight + .14, .16, edge, sill + glassHeight / 2, nose - .23, .05).rotation.x = -.16;
                box(group, '#c7d2d9', .14, glassHeight + .17, .40, edge, sill + glassHeight / 2, nose - cabLength + .25, .06);
                box(group, '#37434a', .055, .065, .20, side * cabWidth * .50, sill - .14, nose - cabLength + .46);
                box(group, '#445765', .12, .075, .26, side * cabWidth * .51, sill + .18, nose - .4);
                box(group, '#263a48', .18, .29, .15, side * cabWidth * .55, sill + .31, nose - .31, .055);
                box(group, '#eef1d9', cabWidth * .20, .20, .1, side * cabWidth * .362, 1.05, nose - .04, .045);
                for (let rib = 1; rib < 16; rib++) {
                    const matrix = new THREE.Matrix4().makeScale(.035, height - 1.2, .035);
                    matrix.setPosition(side * width * .5, (height + .85) / 2, -length * .48 + rib * length * .04);
                    ribs.setMatrixAt(ribIndex++, matrix);
                }
                box(group, '#acb8c1', .055, .075, length * .64, side * width * .50, height - .12, -length * .16);
                box(group, '#96a6b0', .055, .08, length * .61, side * width * .505, .95, -length * .16);
            }
        } else if (type === 5) {
            box(group, '#e1e5e4', width, 2.7, length, 0, 1.95, 0, .28);
            box(group, '#273f49', width * .94, 1.10, .07, 0, 2.44, length / 2 + .02, .08);
            for (const side of [-1, 1]) {
                for (let z = -4.4; z < 4.5; z += 1.15) {
                    box(group, '#29414d', .055, 1.05, 1.04, side * width * .503, 2.45, z, .07);
                }
                box(group, '#286e7c', .06, .21, length * .93, side * width * .505, 1.1, 0);
            }
        } else {
            vanBody(group, width, length, height, axlePositions, passenger);
        }
        for (const side of [-1, 1]) {
            if (!truck) box(group, '#faf4da', .32, .18, .06, side * width * .34, 1.08, length * .5, .025);
            box(group, '#943331', .25, .15, .05, side * width * .34, .91, -length * .505);
        }
        const wheelMaterial = new THREE.MeshStandardMaterial({ color: '#20272c', roughness: .9 });
        const rimMaterial = new THREE.MeshStandardMaterial({ color: '#9aa3ab', metalness: .55, roughness: .5 });
        const wheels = [];
        for (const z of axlePositions) for (const side of [-1, 1]) {
            const steering = new THREE.Group();
            steering.position.set(side * width * .48, .43, length * z);
            steering.userData.front = z > 0;
            const hub = new THREE.Group();
            steering.add(hub);
            for (const [radius, depth, material] of [[.43, .27, wheelMaterial], [.23, .285, rimMaterial]]) {
                const mesh = new THREE.Mesh(new THREE.CylinderGeometry(radius, radius, depth, 16), material);
                mesh.rotation.z = Math.PI / 2;
                mesh.castShadow = true;
                hub.add(mesh);
            }
            group.add(steering);
            wheels.push(hub);
        }
        scene.add(group);
        return { group, wheels, height, length };
    }

    const bays = bayCenters.map((x, index) => {
        const dock = new THREE.Vector3(x, 0, -4);
        const forward = new THREE.Vector3(0, 0, 1);
        // A radius of eight metres keeps the rear axle clear of the next bay.
        const maneuver = new THREE.CurvePath();
        maneuver.add(new THREE.LineCurve3(dock, new THREE.Vector3(x, 0, 6)));
        maneuver.add(new THREE.CubicBezierCurve3(
            new THREE.Vector3(x, 0, 6), new THREE.Vector3(x, 0, 10.42),
            new THREE.Vector3(x - 3.58, 0, 14), new THREE.Vector3(x - 8, 0, 14),
        ));
        const staging = new THREE.Vector3(x - 8, 0, 14);
        const departure = new THREE.CurvePath();
        for (const segment of maneuver.curves) departure.add(segment);
        departure.add(new THREE.LineCurve3(staging, new THREE.Vector3(-65, 0, 14)));
        const approach = new THREE.LineCurve3(new THREE.Vector3(65, 0, 14), staging);
        return { index, dock, forward, departure, approach, maneuver,
            occupants: types.map((_, type) => vehicle(type, index)) };
    });
    const screen = new THREE.Vector3();

    function label(element, status, progress, name, x, y) {
        element.hidden = x < .04 || x > .96 || y < .06 || y > .94;
        element.style.left = (x * 100) + '%';
        element.style.top = (y * 100) + '%';
        element.dataset.state = status;
        element.querySelector('[data-kind]').textContent = name;
        element.querySelector('[data-status]').textContent = status;
        const meter = element.querySelector('progress');
        meter.value = progress;
        meter.setAttribute('aria-label', name + ': ' + status);
    }

    function draw(time) {
        for (const bay of bays) {
            const offset = firstDeparture + bay.index * slotDuration;
            const active = time >= offset;
            const cycle = active ? Math.floor((time - offset) / loadingDuration) : 0;
            const local = active ? (time - offset) % loadingDuration : 0;
            const changing = active && local < slotDuration;
            const entering = changing && local >= entryStart;
            const clearing = changing && local >= exitDuration && local < entryStart;
            const incoming = entering || (active && !changing);
            const turn = incoming ? cycle : cycle - 1;
            const type = turn < 0 ? initialTypes[bay.index] : (turn * bays.length + bay.index + 2) % types.length;
            const instance = bay.occupants[type];
            let heading = bay.forward;
            let path;
            let phase;
            const reversing = entering && local >= reverseStart;
            if (changing && !entering) {
                path = bay.departure;
                phase = local / exitDuration;
            } else if (reversing) {
                path = bay.maneuver;
                phase = (local - reverseStart) / reverseDuration;
            } else if (entering) {
                path = bay.approach;
                phase = (local - entryStart) / approachDuration;
            }
            instance.group.position.copy(bay.dock);
            if (path) {
                const progress = THREE.MathUtils.clamp(phase, 0, 1);
                const fraction = progress * progress * progress * (progress * (progress * 6 - 15) + 10);
                // The cab keeps its orientation when the driver selects reverse.
                const distanceFraction = reversing ? 1 - fraction : fraction;
                instance.group.position.copy(path.getPointAt(distanceFraction));
                heading = path.getTangentAt(distanceFraction);
                const spin = fraction * path.getLength() / .43 * (reversing ? -1 : 1);
                const before = path.getTangentAt(Math.max(0, distanceFraction - .003));
                const after = path.getTangentAt(Math.min(1, distanceFraction + .003));
                const bend = Math.atan2(before.z * after.x - before.x * after.z, before.dot(after));
                const steering = THREE.MathUtils.clamp(Math.atan(bend * instance.length / (path.getLength() * .006)), -.55, .55);
                for (const wheel of instance.wheels) {
                    wheel.rotation.x = spin;
                    wheel.parent.rotation.y = wheel.parent.userData.front ? steering : 0;
                }
            } else {
                for (const wheel of instance.wheels) wheel.parent.rotation.y = 0;
            }
            instance.group.rotation.y = Math.atan2(heading.x, heading.z);
            for (const [index, candidate] of bay.occupants.entries()) candidate.group.visible = !clearing && index === type;
            const status = changing ? (reversing ? 'Estacionando' : entering ? 'Entrando' : 'Saindo') : bay.index === 3 ? 'Manutenção' : 'Carregando';
            const progress = changing ? Number(!entering)
                : active ? (local - slotDuration) / (loadingDuration - slotDuration)
                : .15 + .85 * time / offset;
            screen.copy(instance.group.position);
            screen.y += instance.height + .35;
            screen.project(camera);
            label(labels[bay.index], status, Math.max(0, progress) * 100, types[type], (screen.x + 1) / 2, (1 - screen.y) / 2);
            if (clearing) labels[bay.index].hidden = true;
        }
        labels[4].hidden = true;
        renderer.render(scene, camera);
    }

    let elapsed = 0;
    let lastTime;
    let frame;
    let playing = false;
    function tick(now) {
        if (lastTime !== undefined) elapsed += Math.min(now - lastTime, 75);
        lastTime = now;
        draw(elapsed);
        frame = requestAnimationFrame(tick);
    }
    function setPlaying(value) {
        playing = value;
        lastTime = undefined;
        cancelAnimationFrame(frame);
        button.textContent = playing ? 'Pausar simulação' : 'Reproduzir simulação';
        if (playing) frame = requestAnimationFrame(tick);
    }
    function sizeCanvas() {
        const { width, height } = canvas.getBoundingClientRect();
        if (!width || !height) return;
        if (infographic) {
            const halfHeight = Math.max(29, 43.5 * height / width);
            camera.top = halfHeight;
            camera.bottom = -halfHeight;
            camera.left = -halfHeight * width / height;
            camera.right = halfHeight * width / height;
        } else camera.aspect = width / height;
        camera.updateProjectionMatrix();
        renderer.setSize(width, height, false);
        draw(elapsed);
    }
    const resize = new ResizeObserver(sizeCanvas);
    resize.observe(canvas);
    button.addEventListener('click', () => setPlaying(!playing));
    reducedMotion.addEventListener('change', event => { if (event.matches) setPlaying(false); });
    canvas.addEventListener('webglcontextlost', event => {
        event.preventDefault();
        setPlaying(false);
        root.dataset.ready = 'false';
    });
    canvas.addEventListener('webglcontextrestored', () => {
        draw(elapsed);
        root.dataset.ready = 'true';
    });
    sizeCanvas();
    root.dataset.ready = 'true';
    setPlaying(!reducedMotion.matches);
}
