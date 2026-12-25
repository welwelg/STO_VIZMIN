import { Canvas, useFrame } from '@react-three/fiber';
import { useLayoutEffect, useMemo, useRef } from 'react';
import type { RefObject } from 'react';
import {
    BoxGeometry,
    BufferAttribute,
    BufferGeometry,
    Color,
    MathUtils,
    MeshLambertMaterial,
    Object3D,
    PlaneGeometry,
} from 'three';
import type { DirectionalLight, Fog, Group, InstancedMesh, Mesh } from 'three';
import { mergeGeometries } from 'three/examples/jsm/utils/BufferGeometryUtils.js';
import { useThemeToken } from '@/hooks/use-theme-token';

type Props = {
    sectionRef: RefObject<HTMLElement | null>;
    isPlaying: boolean;
    onReady: () => void;
    onContextLost: () => void;
};

type Palette = {
    hull: string;
    cargo: string;
    green: string;
    water: string;
    haze: string;
};

/** Shared by every part of the scene, and changed on each frame. */
type Voyage = {
    time: number;
    /** From 0 at the top of the section to 1 at its end. */
    progress: number;
    /** How fast the progress changes, per second. */
    pace: number;
    /** How far the sea has moved past the camera. */
    travel: number;
    /** From 0 when still to 1 at full speed. */
    speed: number;
    shipX: number;
};

type VoyageRef = RefObject<Voyage>;

const VOYAGE_LENGTH = 85;
/** How closely the ship follows the scrolling. Higher is more direct. */
const FOLLOW = 16;
const SEA_WIDTH = 104;
const SEA_DEPTH = 88;
const SEA_CELL = 0.8;
const WHITE = '#f4f7f5';
const GLASS = '#12343b';

export default function ShipVoyageScene({
    sectionRef,
    isPlaying,
    onReady,
    onContextLost,
}: Props) {
    const voyage = useRef<Voyage>({
        time: 0,
        progress: 0,
        pace: 0,
        travel: 0,
        speed: 0,
        shipX: 0,
    });
    const palette: Palette = {
        hull: useThemeToken('--logo-ship') ?? '#14532d',
        cargo: useThemeToken('--logo-cargo') ?? '#f07f23',
        green: useThemeToken('--logo-sea') ?? '#43a047',
        water: useThemeToken('--vessel') ?? '#0b5b68',
        haze: useThemeToken('--vessel-soft') ?? '#cfe5e9',
    };

    return (
        <Canvas
            flat
            shadows="percentage"
            dpr={[1, 1.25]}
            // The canvas stays in place, so scrolling needs no new measurements.
            resize={{ scroll: false }}
            frameloop={isPlaying ? 'always' : 'never'}
            camera={{ fov: 32, near: 1, far: 140 }}
            onCreated={({ gl }) => {
                gl.domElement.addEventListener(
                    'webglcontextlost',
                    onContextLost,
                );
                gl.domElement.addEventListener('webglcontextrestored', onReady);
            }}
        >
            <fog attach="fog" args={[palette.haze, 20, 60]} />
            <hemisphereLight args={['#ffffff', palette.water, 1.7]} />
            <Sun />
            <Helm voyage={voyage} sectionRef={sectionRef} onReady={onReady} />
            <Sea voyage={voyage} palette={palette} />
            <Ship voyage={voyage} palette={palette} />
            <Landmarks voyage={voyage} palette={palette} />
        </Canvas>
    );
}

/** Each wave: height, frequency along x and z, and speed. */
const WAVES = [
    [0.26, 0.5, 0, 1.1],
    [0.15, 0.35, 0.85, 0.8],
    [0.09, 1.25, -0.7, 1.7],
    [0.045, 1.9, 1.6, 2.3],
];

/** The height of the water. The ship floats on the same waves that are drawn. */
function waveHeight(x: number, z: number, time: number): number {
    let height = 0;

    for (const [size, alongX, alongZ, pace] of WAVES) {
        height += size * Math.sin(alongX * x + alongZ * z + pace * time);
    }

    return height;
}

/** Turns the scroll position into the voyage, and moves the camera with it. */
function Helm({
    voyage,
    sectionRef,
    onReady,
}: {
    voyage: VoyageRef;
    sectionRef: Props['sectionRef'];
    onReady: () => void;
}) {
    const frames = useRef(0);

    useFrame(({ camera, scene, size }, frameTime) => {
        const state = voyage.current;
        // A tab that was in the background reports one very long frame.
        const delta = Math.min(frameTime, 0.05);
        const section = sectionRef.current?.getBoundingClientRect();
        const scrollable = section ? section.height - size.height : 0;
        const target =
            section && scrollable > 0
                ? MathUtils.clamp(-section.top / scrollable, 0, 1)
                : 0;

        if (frames.current === 0) {
            // Start where the page already is.
            state.progress = target;
        } else {
            // A spring without bounce. It has no sudden changes in speed, so the
            // steps of a mouse wheel do not show.
            const gap = state.progress - target;
            const push = (state.pace + FOLLOW * gap) * delta;
            const decay = Math.exp(-FOLLOW * delta);

            state.pace = (state.pace - FOLLOW * push) * decay;
            state.progress = target + (gap + push) * decay;
        }

        state.time += delta;
        state.travel = state.progress * VOYAGE_LENGTH;
        state.speed = MathUtils.damp(
            state.speed,
            Math.min(1, (Math.abs(state.pace) * VOYAGE_LENGTH) / 14),
            4,
            delta,
        );

        const aspect = size.width / size.height;
        const distance = 21 * Math.max(1, (1.25 / aspect) ** 0.92);
        const angle = MathUtils.lerp(0.72, -0.5, state.progress);

        state.shipX =
            MathUtils.lerp(-3.4, 3.4, state.progress) * Math.min(1, aspect);

        camera.position.set(
            Math.sin(angle) * distance,
            distance * 0.26,
            Math.cos(angle) * distance,
        );
        camera.lookAt(0, 1.6, 0);

        const fog = scene.fog as Fog;

        fog.near = distance + 2;
        fog.far = distance + 34;

        frames.current += 1;

        if (frames.current === 2) {
            onReady();
        }
    });

    return null;
}

function Sun() {
    const light = useRef<DirectionalLight>(null);

    return (
        <directionalLight
            ref={light}
            position={[9, 14, 10]}
            intensity={2.2}
            castShadow
            shadow-mapSize={[1024, 1024]}
            shadow-normalBias={0.04}
            shadow-camera-left={-11}
            shadow-camera-right={11}
            shadow-camera-top={9}
            shadow-camera-bottom={-9}
            shadow-camera-far={40}
        />
    );
}

function Sea({ voyage, palette }: { voyage: VoyageRef; palette: Palette }) {
    const mesh = useRef<Mesh<PlaneGeometry, MeshLambertMaterial>>(null);
    const geometry = useMemo(() => {
        const plane = new PlaneGeometry(
            SEA_WIDTH,
            SEA_DEPTH,
            SEA_WIDTH / SEA_CELL,
            SEA_DEPTH / SEA_CELL,
        );

        plane.rotateX(-Math.PI / 2);
        plane.translate(0, 0, -12);

        return plane;
    }, []);
    const material = useMemo(() => createWater(palette.water), [palette.water]);

    useFrame(() => {
        if (!mesh.current) {
            return;
        }

        const { time, travel, speed, shipX } = voyage.current;
        const uniforms = mesh.current.material.userData as WaterUniforms;

        // Moving by less than one cell keeps each point fixed to the water.
        mesh.current.position.x = -(travel % SEA_CELL);
        uniforms.uTime.value = time;
        uniforms.uTravel.value = travel;
        uniforms.uSpeed.value = speed;
        uniforms.uShipX.value = shipX;
        uniforms.uShift.value = mesh.current.position.x;
    });

    return (
        <mesh
            ref={mesh}
            geometry={geometry}
            material={material}
            frustumCulled={false}
            receiveShadow
        />
    );
}

type WaterUniforms = Record<
    'uTime' | 'uTravel' | 'uSpeed' | 'uShipX' | 'uShift',
    { value: number }
>;

/** The same waves as waveHeight(), written out for the graphics card. */
const WAVES_GLSL = WAVES.map(
    ([size, alongX, alongZ, pace]) => `
        angle = ${alongX.toFixed(3)} * sea.x + ${alongZ.toFixed(3)} * sea.y + ${pace.toFixed(3)} * uTime;
        height += ${size.toFixed(3)} * sin(angle);
        slope += ${size.toFixed(3)} * cos(angle) * vec2(${alongX.toFixed(3)}, ${alongZ.toFixed(3)});`,
).join('');

/** Water that is moved and colored on the graphics card, to stay smooth on phones. */
function createWater(water: string): MeshLambertMaterial {
    const base = new Color(water);
    const uniforms: WaterUniforms = {
        uTime: { value: 0 },
        uTravel: { value: 0 },
        uSpeed: { value: 0 },
        uShipX: { value: 0 },
        uShift: { value: 0 },
    };
    const material = new MeshLambertMaterial();

    material.userData = uniforms;
    material.onBeforeCompile = (shader) => {
        Object.assign(shader.uniforms, uniforms, {
            uTrough: { value: base.clone().multiplyScalar(0.6) },
            uCrest: { value: base.clone().lerp(new Color('#4fc3c8'), 0.42) },
            uFoam: { value: new Color(WHITE) },
        });
        shader.vertexShader = shader.vertexShader
            .replace(
                '#include <common>',
                `#include <common>
                uniform float uTime, uTravel, uSpeed, uShipX, uShift;
                uniform vec3 uTrough, uCrest, uFoam;
                varying vec3 vWater;

                // White water along the hull and in a V behind it.
                float foamAt(float x, float side) {
                    if (x > 7.0 || x < -34.0) {
                        return 0.0;
                    }
                    if (x > -5.4) {
                        float edge = 1.5 - max(0.0, x - 3.0) * 0.3;
                        return max(0.0, 1.0 - abs(side - edge) / 0.8) * (0.2 + uSpeed);
                    }
                    float behind = -5.4 - x;
                    float arm = max(0.0, 1.0 - abs(side - 1.3 - behind * 0.26) / 0.9);
                    float churn = max(0.0, 1.0 - side / 1.4) * max(0.0, 1.0 - behind / 12.0);
                    return max(arm, churn) * (1.0 - behind / 29.0) * uSpeed;
                }`,
            )
            .replace(
                '#include <beginnormal_vertex>',
                `float localX = position.x + uShift;
                vec2 sea = vec2(localX + uTravel, position.z);
                vec2 slope = vec2(0.0);
                float height = 0.0;
                float angle;
                ${WAVES_GLSL}
                // Calm water far away gives a clean horizon.
                float calm = 1.0 - 0.85 * smoothstep(16.0, 34.0, length(vec2(localX, position.z)));
                height *= calm;
                slope *= calm;
                float light = smoothstep(-0.4, 0.45, height);
                float cap = 0.5 * smoothstep(0.36, 0.54, height);
                float wake = foamAt(localX - uShipX, abs(position.z)) * (0.6 + 0.4 * light);
                vWater = mix(mix(uTrough, uCrest, light), uFoam, clamp(max(cap, wake), 0.0, 1.0));
                vec3 objectNormal = normalize(vec3(-slope.x, 1.0, -slope.y));`,
            )
            .replace(
                '#include <begin_vertex>',
                'vec3 transformed = vec3(position.x, height + wake * 0.12, position.z);',
            );
        shader.fragmentShader = shader.fragmentShader
            .replace(
                '#include <common>',
                '#include <common>\nvarying vec3 vWater;',
            )
            .replace('#include <color_fragment>', 'diffuseColor.rgb = vWater;');
    };

    return material;
}

function Ship({ voyage, palette }: { voyage: VoyageRef; palette: Palette }) {
    const group = useRef<Group>(null);
    const hull = useMemo(
        () => createHull(palette.hull, palette.cargo),
        [palette.hull, palette.cargo],
    );

    useFrame((_, frameTime) => {
        if (!group.current) {
            return;
        }

        const delta = Math.min(frameTime, 0.05);
        const { time, travel, speed, shipX } = voyage.current;
        const at = (x: number, z: number) =>
            waveHeight(shipX + travel + x, z, time);
        const bow = at(4.5, 0);
        const stern = at(-4.5, 0);
        const roll = (at(0, 1.2) - at(0, -1.2)) / 2.4;
        const { position, rotation } = group.current;

        position.x = shipX;
        position.y = MathUtils.damp(
            position.y,
            (bow + stern + at(0, 0)) / 3 - 0.15,
            5,
            delta,
        );
        // The bow lifts a little as the ship picks up speed.
        rotation.z = MathUtils.damp(
            rotation.z,
            Math.atan2(bow - stern, 9) * 0.9 + speed * 0.035,
            4,
            delta,
        );
        rotation.x = MathUtils.damp(rotation.x, -roll * 0.35, 3, delta);
    });

    return (
        <group ref={group}>
            <mesh geometry={hull} castShadow receiveShadow>
                <meshStandardMaterial
                    vertexColors
                    flatShading
                    roughness={0.6}
                />
            </mesh>
            <Containers palette={palette} />
            <Bridge palette={palette} />
            <Block at={[5.3, 2.2, 0]} size={[0.1, 1.2, 0.1]} color={WHITE} />
        </group>
    );
}

/** The white tower at the stern, with its windows and funnel. */
function Bridge({ palette }: { palette: Palette }) {
    return (
        <group position={[-3.95, 1.1, 0]}>
            <Block at={[0, 1.2, 0]} size={[1.05, 2.4, 1.8]} color={WHITE} />
            <Block at={[0.05, 2.62, 0]} size={[1.15, 0.5, 2.5]} color={WHITE} />
            <Block
                at={[0.06, 2.66, 0]}
                size={[1.17, 0.2, 2.36]}
                color={GLASS}
            />
            {[0.75, 1.3, 1.85].map((y) => (
                <Block
                    key={y}
                    at={[0, y, 0]}
                    size={[1.07, 0.13, 1.45]}
                    color={GLASS}
                />
            ))}
            {[0.75, 1.3, 1.85].map((y) => (
                <Block
                    key={y}
                    at={[0, y, 0]}
                    size={[0.72, 0.13, 1.82]}
                    color={GLASS}
                />
            ))}
            <Block at={[0, 3.2, 0]} size={[0.08, 0.7, 0.08]} color={WHITE} />
            <Block at={[0, 3.56, 0]} size={[0.14, 0.12, 1]} color={WHITE} />
            <Block
                at={[-0.8, 1.2, 0]}
                size={[0.5, 2.4, 0.8]}
                color={palette.cargo}
            />
            <Block
                at={[-0.8, 2.45, 0]}
                size={[0.52, 0.2, 0.82]}
                color={GLASS}
            />
        </group>
    );
}

function Block({
    at,
    size,
    color,
}: {
    at: [number, number, number];
    size: [number, number, number];
    color: string;
}) {
    return (
        <mesh position={at} castShadow receiveShadow>
            <boxGeometry args={size} />
            <meshStandardMaterial color={color} roughness={0.6} />
        </mesh>
    );
}

/** Containers per stack, from the stern to the bow and from side to side. */
const STACKS = [
    [2, 3, 3, 2],
    [3, 3, 4, 3],
    [4, 4, 3, 4],
    [3, 4, 4, 3],
    [2, 3, 2, 2],
];

const CARGO = STACKS.flatMap((rows, bay) =>
    rows.flatMap((count, row) =>
        Array.from({ length: count }, (_, tier) => ({
            x: -2.35 + bay * 1.38,
            y: 1.42 + tier * 0.53,
            z: -0.81 + row * 0.54,
            // An uneven step, so no color lines up in a row.
            shade: (bay * 5 + row * 3 + tier * 7 + bay * row) % 5,
        })),
    ),
);

function Containers({ palette }: { palette: Palette }) {
    const mesh = useRef<InstancedMesh>(null);
    const geometry = useMemo(createContainer, []);
    const { cargo, green, water } = palette;

    useLayoutEffect(() => {
        if (!mesh.current) {
            return;
        }

        const place = new Object3D();
        const colors = [cargo, green, WHITE, cargo, water].map(
            (color) => new Color(color),
        );

        CARGO.forEach(({ x, y, z, shade }, index) => {
            place.position.set(x, y, z);
            place.updateMatrix();
            mesh.current?.setMatrixAt(index, place.matrix);
            mesh.current?.setColorAt(index, colors[shade]);
        });

        mesh.current.instanceMatrix.needsUpdate = true;

        if (mesh.current.instanceColor) {
            mesh.current.instanceColor.needsUpdate = true;
        }

        mesh.current.computeBoundingSphere();
    }, [cargo, green, water]);

    return (
        <instancedMesh
            ref={mesh}
            args={[geometry, undefined, CARGO.length]}
            castShadow
            receiveShadow
        >
            <meshStandardMaterial roughness={0.65} />
        </instancedMesh>
    );
}

/** One container, with the ribs that make it read as corrugated steel. */
function createContainer(): BufferGeometry {
    const parts: BufferGeometry[] = [new BoxGeometry(1.3, 0.5, 0.48)];

    for (let i = 0; i < 9; i++) {
        const rib = new BoxGeometry(0.06, 0.4, 0.51);

        rib.translate(-0.56 + i * 0.14, 0, 0);
        parts.push(rib);
    }

    for (let i = 0; i < 3; i++) {
        const rib = new BoxGeometry(1.33, 0.4, 0.05);

        rib.translate(0, 0, -0.14 + i * 0.14);
        parts.push(rib);
    }

    return mergeGeometries(parts);
}

/** Slices of the hull from stern to bow: [deck x, keel x, half width, deck y]. */
const HULL_SLICES = [
    [-5.3, -4.9, 1.0, 1.25],
    [-4.7, -4.5, 1.22, 1.15],
    [3.9, 3.6, 1.22, 1.15],
    [4.8, 4.3, 0.92, 1.4],
    [5.6, 4.9, 0.48, 1.68],
    [6.3, 5.2, 0.04, 1.95],
];

function createHull(side: string, bottom: string): BufferGeometry {
    const rings = HULL_SLICES.map(([deckX, keelX, width, deckY]) => {
        const lineX = MathUtils.lerp(keelX, deckX, 0.45);

        return [
            [deckX, deckY, -width],
            [lineX, 0.3, -width * 0.94],
            [keelX, -0.9, -width * 0.6],
            [keelX, -0.9, width * 0.6],
            [lineX, 0.3, width * 0.94],
            [deckX, deckY, width],
        ];
    });
    const sideColor = new Color(side);
    const bottomColor = new Color(bottom);
    const deckColor = new Color('#7f9488');
    // The color of the face that starts at each point of a ring.
    const faces = [
        sideColor,
        bottomColor,
        bottomColor,
        bottomColor,
        sideColor,
        deckColor,
    ];
    const positions: number[] = [];
    const colors: number[] = [];
    const addTriangle = (points: number[][], color: Color) => {
        points.forEach((point) => {
            positions.push(...point);
            colors.push(color.r, color.g, color.b);
        });
    };

    for (let i = 0; i < rings.length - 1; i++) {
        faces.forEach((color, from) => {
            const to = (from + 1) % faces.length;
            const [a, b] = [rings[i][from], rings[i][to]];
            const [c, d] = [rings[i + 1][from], rings[i + 1][to]];

            addTriangle([a, c, b], color);
            addTriangle([b, c, d], color);
        });
    }

    const [stern] = rings;

    addTriangle([stern[0], stern[1], stern[4]], sideColor);
    addTriangle([stern[0], stern[4], stern[5]], sideColor);
    addTriangle([stern[1], stern[2], stern[3]], bottomColor);
    addTriangle([stern[1], stern[3], stern[4]], bottomColor);

    const geometry = new BufferGeometry();

    geometry.setAttribute(
        'position',
        new BufferAttribute(new Float32Array(positions), 3),
    );
    geometry.setAttribute(
        'color',
        new BufferAttribute(new Float32Array(colors), 3),
    );
    geometry.computeVertexNormals();

    return geometry;
}

/** The distance after which the same islands and buoys come past again. */
const LANDMARK_LOOP = 96;

const ISLANDS = [
    { x: -30, z: -27, size: 3.4 },
    { x: -25.5, z: -29, size: 2.3 },
    { x: 4, z: -30, size: 2.7 },
    { x: 33, z: -26, size: 3.8 },
    { x: 38, z: -28, size: 2.4 },
];

const BUOYS = [
    { x: -38, z: 5 },
    { x: -14, z: -6 },
    { x: 10, z: 5.5 },
    { x: 34, z: -5.5 },
];

/**
 * Islands and buoys. Passing them is what makes the speed visible. They are
 * never culled, because preparing them on first sight would stop the scrolling.
 */
function Landmarks({
    voyage,
    palette,
}: {
    voyage: VoyageRef;
    palette: Palette;
}) {
    const islands = useRef<Group>(null);
    const buoys = useRef<Group>(null);

    useFrame(() => {
        const { time, travel } = voyage.current;
        const passing = (x: number) =>
            MathUtils.euclideanModulo(
                x - travel + LANDMARK_LOOP / 2,
                LANDMARK_LOOP,
            ) -
            LANDMARK_LOOP / 2;

        islands.current?.children.forEach((island, index) => {
            island.position.x = passing(ISLANDS[index].x);
        });
        buoys.current?.children.forEach((buoy, index) => {
            const { x, z } = BUOYS[index];

            buoy.position.x = passing(x);
            buoy.position.y = waveHeight(buoy.position.x + travel, z, time);
            buoy.rotation.z = Math.sin(time * 1.3 + index) * 0.16;
        });
    });

    return (
        <>
            <group ref={islands}>
                {ISLANDS.map(({ x, z, size }) => (
                    <mesh
                        frustumCulled={false}
                        key={x}
                        position={[x, -size * 0.15, z]}
                        scale={[size * 1.9, size, size * 1.3]}
                    >
                        <icosahedronGeometry args={[1, 1]} />
                        <meshStandardMaterial
                            color={palette.green}
                            flatShading
                            roughness={1}
                        />
                    </mesh>
                ))}
            </group>
            <group ref={buoys}>
                {BUOYS.map(({ x, z }) => (
                    <group key={x} position={[x, 0, z]}>
                        <mesh frustumCulled={false}>
                            <cylinderGeometry args={[0.34, 0.4, 0.4, 10]} />
                            <meshStandardMaterial color={palette.cargo} />
                        </mesh>
                        <mesh frustumCulled={false} position={[0, 0.6, 0]}>
                            <coneGeometry args={[0.24, 0.9, 10]} />
                            <meshStandardMaterial color={palette.cargo} />
                        </mesh>
                        <mesh frustumCulled={false} position={[0, 1.1, 0]}>
                            <sphereGeometry args={[0.11, 10, 8]} />
                            <meshStandardMaterial color={WHITE} />
                        </mesh>
                    </group>
                ))}
            </group>
        </>
    );
}
