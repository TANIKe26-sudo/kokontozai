import { useState } from 'react';
import BottleButton from '../components/BottleButton.jsx';
import BottlePreviewBubble from '../components/BottlePreviewBubble.jsx';
import BottleReadingFlow from '../components/BottleReadingFlow.jsx';
import ReleaseNotice from '../components/ReleaseNotice.jsx';
import useReleaseNotice from '../hooks/useReleaseNotice.js';
import OceanBackground from '../components/backgrounds/OceanBackground.jsx';
import BackButton from '../components/buttons/BackButton.jsx';
import SceneActionButton from '../components/buttons/SceneActionButton.jsx';
import useDismissBottleSelection from '../hooks/useDismissBottleSelection.js';
import useEscapeKey from '../hooks/useEscapeKey.js';
import { SAMPLE_BOTTLES, SAMPLE_MESSAGE_PREVIEW } from '../data/bottles.js';
import './PierScene.css';

const BOTTLES = [
  { ...SAMPLE_BOTTLES.white, label: '白いメッセージボトル', top: 60, left: 12, size: 56 },
  { ...SAMPLE_BOTTLES.blue, label: '青いメッセージボトル', top: 18, left: 21, size: 24 },
  { ...SAMPLE_BOTTLES.pink, label: 'ピンクのメッセージボトル', top: 23, left: 76, size: 25 },
  { ...SAMPLE_BOTTLES.yellow, label: '黄色いメッセージボトル', top: 48, left: 82, size: 44 },
];

export default function PierScene({ onBack }) {
  const [bottleRotations] = useState(() =>
    Object.fromEntries(BOTTLES.map(({ color }) => [color, Math.random() * 360])),
  );
  const [selectedBottle, setSelectedBottle] = useState(null);
  const [readingBottle, setReadingBottle] = useState(null);
  const { noticeId, showReleaseNotice } = useReleaseNotice();
  const selectedBottleLayout = BOTTLES.find(({ color }) => color === selectedBottle);

  useDismissBottleSelection(selectedBottle, setSelectedBottle);
  useEscapeKey(onBack, !readingBottle);

  function catchBottle() {
    const bottle = selectedBottleLayout || BOTTLES[Math.floor(Math.random() * BOTTLES.length)];
    setReadingBottle(bottle);
    setSelectedBottle(null);
  }

  function releaseBottle() {
    setReadingBottle(null);
    showReleaseNotice();
  }

  return (
    <main className="pier-scene" aria-label="桟橋">
      <OceanBackground withSky={false} />
      <div className="pier-artboard">
        <img className="pier-art pier-bridge" src="/images/bridge.png" alt="" />
        <img className="pier-art pier-fishing-rod" src="/images/fishingRod.png" alt="" />
        {BOTTLES.map(({ color, ribbonColor, label, top, left, size }) => (
          <BottleButton
            key={color}
            className={`pier-art pier-bottle pier-bottle-${color}`}
            color={color}
            ribbonColor={ribbonColor}
            label={label}
            rotation={bottleRotations[color]}
            ariaPressed={selectedBottle === color}
            style={{ top: `${top}%`, left: `${left}%`, width: `${size}%` }}
            onActivate={() => setSelectedBottle((selected) => (selected === color ? null : color))}
          />
        ))}
        {selectedBottleLayout && (
          <BottlePreviewBubble
            bottle={selectedBottleLayout}
            rotation={bottleRotations[selectedBottle]}
            widthPercent={selectedBottleLayout.size}
            below={selectedBottleLayout.top <= 25}
            overlapPx={8}
          >
            {SAMPLE_MESSAGE_PREVIEW}
          </BottlePreviewBubble>
        )}
      </div>
      {noticeId !== null && <ReleaseNotice key={noticeId} />}
      {!readingBottle && (
        <>
          <BackButton onClick={onBack} />
          <SceneActionButton data-bottle-action="" onClick={catchBottle}>
            {selectedBottle ? 'このボトルを釣る' : 'ランダムで釣る'}
          </SceneActionButton>
        </>
      )}
      {readingBottle && (
        <BottleReadingFlow
          bottle={readingBottle}
          allowEscape
          onClose={() => setReadingBottle(null)}
          onRelease={releaseBottle}
        />
      )}
    </main>
  );
}
