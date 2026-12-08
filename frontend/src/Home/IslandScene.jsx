import { useState } from 'react';
import ImageButton from './ImageButton.jsx';
import BottleButton from '../components/BottleButton.jsx';
import useDismissBottleSelection from '../hooks/useDismissBottleSelection.js';
import { getBottleBubbleTop } from '../utils/bottleBubblePosition.js';
import { BOTTLE_MESSAGE_TEXT } from '../components/BottleMessageModal.jsx';
import { SAMPLE_BOTTLES } from '../data/bottles.js';
import '../styles/sceneButtons.css';
import './IslandScene.css';

const ISLAND_BOTTLE_WIDTH_PERCENT = 17.6;

const BOTTLES = [
  { ...SAMPLE_BOTTLES.pink, label: 'Pink message bottle', top: 71.9, left: 24.8 },
  { ...SAMPLE_BOTTLES.white, label: 'White message bottle', top: 81.6, left: 37.1 },
  { ...SAMPLE_BOTTLES.yellow, label: 'Yellow message bottle', top: 80.4, left: 62.7 },
  { ...SAMPLE_BOTTLES.blue, label: 'Blue message bottle', top: 74.4, left: 73.5 },
];

export default function IslandScene({ onBridgeClick, onDecoBoxClick, onWorkspaceClick, onBottleClick }) {
  const [selectedBottle, setSelectedBottle] = useState(null);
  useDismissBottleSelection(selectedBottle, setSelectedBottle);
  const [bottleRotations] = useState(() =>
    Array.from({ length: BOTTLES.length }, () => Math.random() * 360),
  );
  const selectedBottleIndex = BOTTLES.findIndex(({ color }) => color === selectedBottle?.color);
  const selectedBottleLayout = BOTTLES[selectedBottleIndex];
  const selectedBottleBubbleTop = selectedBottleLayout
    ? getBottleBubbleTop({
      centerTop: selectedBottleLayout.top,
      rotationDegrees: bottleRotations[selectedBottleIndex],
      widthPercent: ISLAND_BOTTLE_WIDTH_PERCENT,
      arrowHeight: '15px',
      overlapPx: 8,
    })
    : undefined;
  const messagePreview = `${BOTTLE_MESSAGE_TEXT.slice(0, 30).trim()}…`;

  return (
    <div className="island-scene">
      <div className="island-artboard">
        <img className="island-layer island-base" src="/images/islandBase.png" alt="" />
        <ImageButton
          className="island-bridge"
          src="/images/islandBridge.png"
          label="桟橋"
          showLabel
          onActivate={onBridgeClick}
        />
        <img className="island-layer island-tree" src="/images/islandTree.png" alt="" />
        <ImageButton
          className="island-deco-box"
          src="/images/decoBox.png"
          label="ボックス"
          showLabel
          onActivate={onDecoBoxClick}
        />
        <ImageButton
          className="island-workspace"
          src="/images/workspace.png"
          label="作業台"
          showLabel
          hitSlop={6}
          onActivate={onWorkspaceClick}
        />
        {BOTTLES.map((bottle, index) => (
          <BottleButton
            key={bottle.color}
            className={`island-bottle bottle-${bottle.color}`}
            color={bottle.color}
            ribbonColor={bottle.ribbonColor}
            label={bottle.label}
            rotation={bottleRotations[index]}
            style={{ width: `${ISLAND_BOTTLE_WIDTH_PERCENT}%` }}
            ariaPressed={selectedBottle?.color === bottle.color}
            onActivate={() => setSelectedBottle((current) => (
              current?.color === bottle.color ? null : bottle
            ))}
          />
        ))}
        {selectedBottleLayout && (
          <div
            className="island-bottle-bubble"
            role="status"
            style={{
              left: `${selectedBottleLayout.left}%`,
              top: selectedBottleBubbleTop,
            }}
          >
            {messagePreview}
          </div>
        )}
      </div>
      {selectedBottle && (
        <button
          data-bottle-action=""
          className="scene-action-button primary-action-button primary-action-button--large"
          type="button"
          onClick={() => {
            onBottleClick(selectedBottle);
            setSelectedBottle(null);
          }}
        >
          このボトルを拾う
        </button>
      )}
    </div>
  );
}
