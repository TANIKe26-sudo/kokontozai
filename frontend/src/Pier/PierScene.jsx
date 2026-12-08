import { useEffect, useState } from 'react';
import BottleButton from '../components/BottleButton.jsx';
import useDismissBottleSelection from '../hooks/useDismissBottleSelection.js';
import SeaWavesSvg from '../components/svg/waves/SeaWavesSvg.jsx';
import BottleMessageModal from '../components/BottleMessageModal.jsx';
import BottleOpening from '../components/BottleOpening.jsx';
import DecorationGetModal from '../components/DecorationGetModal.jsx';
import { SAMPLE_BOTTLES } from '../data/bottles.js';
import { getBottleBubbleTop } from '../utils/bottleBubblePosition.js';
import '../styles/sceneButtons.css';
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
  useDismissBottleSelection(selectedBottle, setSelectedBottle);
  const [caughtBottle, setCaughtBottle] = useState(null);
  const [pendingBottle, setPendingBottle] = useState(null);
  const [bottleOpening, setBottleOpening] = useState(false);
  const [decorationGetOpen, setDecorationGetOpen] = useState(false);
  const [releaseNotice, setReleaseNotice] = useState(false);
  const selectedBottleLayout = BOTTLES.find(({ color }) => color === selectedBottle);
  const selectedBottleRotation = selectedBottleLayout ? bottleRotations[selectedBottleLayout.color] : 0;
  const artboardAspectRatio = typeof window === 'undefined'
    ? 4 / 3
    : Math.min(4 / 3, window.innerWidth / window.innerHeight);
  const showBubbleBelowBottle = selectedBottleLayout?.top <= 25;
  const selectedBottleBubbleTop = selectedBottleLayout
    ? getBottleBubbleTop({
      centerTop: selectedBottleLayout.top,
      rotationDegrees: selectedBottleRotation,
      widthPercent: selectedBottleLayout.size,
      side: showBubbleBelowBottle ? 'below' : 'above',
      arrowHeight: 'clamp(14px, 1.8vh, 36px)',
      overlapPx: 12,
      artboardAspectRatio,
    })
    : undefined;

  useEffect(() => {
    if (!releaseNotice) return undefined;
    const timeoutId = window.setTimeout(() => setReleaseNotice(false), 2000);
    return () => window.clearTimeout(timeoutId);
  }, [releaseNotice]);

  useEffect(() => {
    function handleKeyDown(event) {
      if (event.key !== 'Escape') return;
      if (bottleOpening) {
        setBottleOpening(false);
        setDecorationGetOpen(true);
        return;
      }
      if (decorationGetOpen) {
        setDecorationGetOpen(false);
        setCaughtBottle(pendingBottle);
        setPendingBottle(null);
        return;
      }
      if (caughtBottle) {
        setCaughtBottle(null);
      } else {
        onBack();
      }
    }

    window.addEventListener('keydown', handleKeyDown);
    return () => window.removeEventListener('keydown', handleKeyDown);
  }, [bottleOpening, caughtBottle, decorationGetOpen, onBack, pendingBottle]);

  function catchBottle() {
    const bottle = BOTTLES.find(({ color }) => color === selectedBottle)
      || BOTTLES[Math.floor(Math.random() * BOTTLES.length)];
    setPendingBottle(bottle);
    setSelectedBottle(null);
    setBottleOpening(true);
  }

  return (
    <main className="pier-scene" aria-label="桟橋">
      <SeaWavesSvg className="pier-sea-background" layout="full" />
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
          <div
            className={`pier-bottle-bubble${showBubbleBelowBottle ? ' pier-bottle-bubble-below' : ''}`}
            role="status"
            style={{
              left: `${selectedBottleLayout.left}%`,
              top: selectedBottleBubbleTop,
            }}
          >
            テスト
          </div>
        )}
      </div>
      {!caughtBottle && !bottleOpening && !decorationGetOpen && (
        <button className="scene-back-button" type="button" onClick={onBack} aria-label="ホームに戻る">
          <span aria-hidden="true">←</span>
        </button>
      )}
      {releaseNotice && (
        <p className="release-notice" role="status">
          ボトルを海に流しました
        </p>
      )}
      {!caughtBottle && !decorationGetOpen && !bottleOpening && (
        <button
          className="scene-action-button primary-action-button primary-action-button--large"
          data-bottle-action=""
          type="button"
          onClick={catchBottle}
        >
          {selectedBottle ? 'このボトルを釣る' : 'ランダムで釣る'}
        </button>
      )}
      {caughtBottle && (
        <BottleMessageModal
          color={caughtBottle.color}
          ribbonColor={caughtBottle.ribbonColor}
          onClose={() => {
            setCaughtBottle(null);
            setReleaseNotice(true);
          }}
        />
      )}
      {bottleOpening && pendingBottle && (
        <BottleOpening
          color={pendingBottle.color}
          ribbonColor={pendingBottle.ribbonColor}
          onComplete={() => {
            setBottleOpening(false);
            setDecorationGetOpen(true);
          }}
        />
      )}
      {decorationGetOpen && (
        <DecorationGetModal
          decorationName="ハート"
          onClose={() => {
            setDecorationGetOpen(false);
            setCaughtBottle(pendingBottle);
            setPendingBottle(null);
          }}
        />
      )}
    </main>
  );
}
