import './CloudsSvg.css';

const CLOUDS = [
  {
    id: 'west-cloud',
    x: 120,
    y: 156,
    scale: 1.22,
    path: 'M 10 58 C 3 56 0 49 4 42 C 7 35 14 31 23 31 C 23 19 32 11 45 10 C 57 9 66 17 68 28 C 74 18 87 16 97 22 C 105 26 109 34 107 42 C 121 43 129 52 126 61 C 124 68 118 71 109 71 L 20 71 C 10 71 6 66 10 58 Z',
  },
  {
    id: 'high-cloud',
    x: 720,
    y: 84,
    scale: 0.82,
    path: 'M 0 40 C 0 31 7 25 16 25 C 19 11 32 5 45 10 C 54 0 68 1 76 11 C 91 8 105 18 104 31 C 116 32 123 38 122 47 C 121 54 115 58 106 58 L 18 58 C 8 58 1 51 0 40 Z',
  },
  {
    id: 'east-cloud',
    x: 1160,
    y: 196,
    scale: 1.16,
    path: 'M 10 58 C 3 54 1 47 5 40 C 9 33 17 30 27 32 C 27 18 39 10 52 12 C 64 13 71 22 73 33 C 80 23 93 22 103 28 C 111 33 115 41 113 49 C 127 49 136 58 134 68 C 132 76 125 80 115 80 L 20 80 C 9 80 3 72 6 64 C 7 61 8 59 10 58 Z',
  },
];

export default function CloudsSvg({ className = '' }) {
  const svgClassName = ['clouds-svg', className].filter(Boolean).join(' ');

  return (
    <svg
      className={svgClassName}
      xmlns="http://www.w3.org/2000/svg"
      viewBox="0 0 1440 900"
      preserveAspectRatio="xMidYMid slice"
      aria-hidden="true"
      focusable="false"
    >
      {CLOUDS.map((cloud) => (
        <path
          key={cloud.id}
          className="clouds-svg__cloud"
          d={cloud.path}
          transform={`translate(${cloud.x} ${cloud.y}) scale(${cloud.scale})`}
        />
      ))}
    </svg>
  );
}
