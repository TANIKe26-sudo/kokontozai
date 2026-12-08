import './SeaWavesSvg.css';

const WAVE_GROUPS = [
  { id: 'west-upper', x: 40, y: 455, tone: 'light', duration: 5.2, delay: -1.6, from: [-8, 2, 0.82], to: [8, -2, 1.18] },
  { id: 'left-center', x: 780, y: 575, tone: 'deep', duration: 4.8, delay: -4.2, from: [7, -2, 0.84], to: [-8, 2, 1.16] },
  { id: 'middle-open', x: 650, y: 490, tone: 'soft', duration: 5.8, delay: -2.8, from: [-7, 2, 0.84], to: [9, -2, 1.17] },
  { id: 'east-middle', x: 1240, y: 550, tone: 'light', duration: 4.9, delay: -5.4, from: [8, -2, 0.82], to: [-8, 2, 1.2] },
  { id: 'south-west', x: 300, y: 755, tone: 'soft', duration: 5.6, delay: -3.7, from: [-8, 2, 0.84], to: [8, -2, 1.18] },
  { id: 'northeast-water', x: 1100, y: 450, tone: 'deep', duration: 6.1, delay: -6.1, from: [-7, 2, 0.82], to: [8, -2, 1.2] },
  { id: 'northwest-shallows', x: 20, y: 665, tone: 'light', duration: 5.4, delay: -3.3, from: [-9, 1, 0.8], to: [9, -2, 1.22] },
  { id: 'open-eastern-water', x: 1030, y: 690, tone: 'deep', duration: 5.9, delay: -1.1, from: [8, -2, 0.82], to: [-9, 2, 1.2] },
  { id: 'lower-center-water', x: 1200, y: 765, tone: 'soft', duration: 4.7, delay: -2.6, from: [-8, 2, 0.8], to: [8, -1, 1.2] },
  { id: 'near-west', x: 220, y: 560, tone: 'light', duration: 5.7, delay: -2.4, from: [8, -1, 0.82], to: [-9, 2, 1.2] },
  { id: 'middle-east', x: 570, y: 635, tone: 'soft', duration: 5.1, delay: -4.9, from: [-9, 2, 0.8], to: [10, -2, 1.22] },
  { id: 'lower-left-open', x: 720, y: 735, tone: 'deep', duration: 6.2, delay: -1.7, from: [9, -1, 0.82], to: [-10, 2, 1.18] },
];

// Long, gently varying bands suggest the overlapping flow of the sea surface.
const WAVE_SHAPES = [
  'M 0 18 C 25 17 42 11 61 10 C 85 8 101 17 124 16 C 149 15 168 6 190 8 C 216 10 226 20 251 18 C 274 16 295 10 320 12 C 298 17 280 25 252 25 C 225 25 212 17 189 17 C 164 17 149 25 123 24 C 100 23 83 17 62 18 C 39 19 20 22 0 18 Z',
  'M 0 15 C 19 13 39 9 57 12 C 78 15 93 23 115 20 C 139 17 151 8 176 7 C 200 6 214 15 238 16 C 264 17 279 11 299 9 C 281 17 265 23 240 23 C 213 23 200 14 177 16 C 152 18 138 27 113 27 C 90 27 76 19 56 19 C 34 19 19 20 0 15 Z',
  'M 0 20 C 21 18 36 13 57 14 C 78 15 94 21 118 19 C 144 17 157 9 180 9 C 206 9 220 18 244 18 C 264 18 282 14 305 12 C 287 20 267 25 244 25 C 218 25 205 17 180 18 C 156 19 143 27 118 27 C 94 27 77 21 56 22 C 35 23 17 24 0 20 Z',
  'M 0 16 C 18 15 37 10 55 11 C 81 12 95 19 119 18 C 142 17 160 10 184 11 C 210 12 226 20 250 18 C 274 16 293 10 315 11 C 296 18 275 25 250 25 C 224 25 210 18 183 19 C 158 20 143 26 119 26 C 95 26 79 19 55 20 C 34 21 16 21 0 16 Z',
  'M 0 19 C 24 17 42 11 64 12 C 88 13 104 21 126 20 C 148 19 165 11 190 9 C 215 7 231 15 253 17 C 278 19 299 15 324 12 C 306 19 281 26 254 25 C 231 24 214 17 189 18 C 163 19 149 27 126 28 C 102 29 87 20 63 20 C 40 20 20 23 0 19 Z',
];

const FULL_SURFACE_LAYOUT = {
  'west-upper': { x: 80, y: 145 },
  'left-center': { x: 800, y: 270 },
  'middle-open': { x: 620, y: 115 },
  'east-middle': { x: 1250, y: 345 },
  'south-west': { x: 250, y: 700 },
  'northeast-water': { x: 1080, y: 165 },
  'northwest-shallows': { x: 25, y: 480 },
  'open-eastern-water': { x: 1030, y: 515 },
  'lower-center-water': { x: 1180, y: 730 },
  'near-west': { x: 250, y: 310 },
  'middle-east': { x: 580, y: 445 },
  'lower-left-open': { x: 680, y: 770 },
};

function WaveGroup({ wave, index }) {
  const shape = WAVE_SHAPES[index % WAVE_SHAPES.length];

  return (
    <g transform={`translate(${wave.x} ${wave.y})`}>
      <g
        className={`sea-waves-svg__group sea-waves-svg__group--${wave.tone}`}
        style={{
          '--wave-duration': `${wave.duration}s`,
          '--wave-delay': `${wave.delay}s`,
          '--wave-from': `translate(${wave.from[0]}px, ${wave.from[1]}px) rotate(-0.4deg) scale(0.98, ${wave.from[2]})`,
          '--wave-to': `translate(${wave.to[0]}px, ${wave.to[1]}px) rotate(0.4deg) scale(1.02, ${wave.to[2]})`,
        }}
      >
        <path className="sea-waves-svg__crest" d={shape} transform="scale(0.67 1)" />
      </g>
    </g>
  );
}

export default function SeaWavesSvg({ className = '', layout = 'home' }) {
  const svgClassName = ['sea-waves-svg', className].filter(Boolean).join(' ');
  const waveGroups = layout === 'full'
    ? WAVE_GROUPS.map((wave) => ({ ...wave, ...FULL_SURFACE_LAYOUT[wave.id] }))
    : WAVE_GROUPS;

  return (
    <svg
      className={svgClassName}
      xmlns="http://www.w3.org/2000/svg"
      viewBox="0 0 1440 900"
      preserveAspectRatio="xMidYMid slice"
      aria-hidden="true"
      focusable="false"
    >
      {waveGroups.map((wave, index) => <WaveGroup key={wave.id} wave={wave} index={index} />)}
    </svg>
  );
}
