import { useEffect, useState } from 'react';
import ReactionIcon from './svg/reactions/ReactionIcon.jsx';
import BottleSvg from './svg/bottles/BottleSvg.jsx';
import { MESSAGE_REACTIONS } from '../data/reactions.js';
import './BottleMessageModal.css';

export const BOTTLE_MESSAGE_TEXT = "最初から、pngで画像を使うんじゃなく、画像をsvgにしとくべきだったテストねぇ。";

const BOTTLE_NAMES = {
  white: '白い',
  blue: '青い',
  pink: 'ピンクの',
  yellow: '黄色い',
};

export default function BottleMessageModal({ color, ribbonColor = null, onClose }) {
  const [selectedReactionId, setSelectedReactionId] = useState(null);
  const [isClosing, setIsClosing] = useState(false);
  const selectedReaction = MESSAGE_REACTIONS.find(({ id }) => id === selectedReactionId);

  useEffect(() => {
    if (!isClosing) return undefined;
    const duration = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : 220;
    const timeoutId = window.setTimeout(onClose, duration);
    return () => window.clearTimeout(timeoutId);
  }, [isClosing, onClose]);

  return (
    <section
      className={`caught-bottle-overlay${isClosing ? ' is-closing' : ''}`}
      role="dialog"
      aria-modal="true"
      aria-label="釣ったボトルの手紙"
    >
      <div className="caught-bottle-content">
        <aside className="reaction-rail" aria-label="リアクションを選ぶ">
          <div className="reaction-list">
            {MESSAGE_REACTIONS.map(({ id, label }) => (
              <button
                key={id}
                className={`reaction-button${selectedReactionId === id ? ' is-selected' : ''}`}
                type="button"
                aria-label={label}
                aria-pressed={selectedReactionId === id}
                onClick={() => setSelectedReactionId((selected) => (selected === id ? null : id))}
              >
                <ReactionIcon reactionId={id} />
              </button>
            ))}
          </div>
        </aside>

        <article className="letter-paper" aria-label="ボトルの中の手紙">
          <img
            className="letter-paper-image"
            src="/images/paper.png"
            alt=""
          />
          {selectedReaction && (
            <ReactionIcon
              key={selectedReaction.id}
              className="letter-reaction-sticker"
              reactionId={selectedReaction.id}
              title={selectedReaction.label}
            />
          )}
          <div className="letter-copy">
            <p className="letter-message">
              {BOTTLE_MESSAGE_TEXT}
            </p>
          </div>
        </article>

        <BottleSvg
          className={`caught-empty-bottle caught-empty-bottle-${color}`}
          color={color}
          ribbonColor={ribbonColor}
          corkOpen
          title={`${BOTTLE_NAMES[color]}開いた空のボトル`}
        />
      </div>

      <button
        className="release-bottle-button primary-action-button primary-action-button--large"
        type="button"
        disabled={isClosing}
        onClick={() => setIsClosing(true)}
      >
        海に流す
      </button>
    </section>
  );
}
