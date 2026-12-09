import { useState } from 'react';
import ReactionIcon from './svg/reactions/ReactionIcon.jsx';
import BottleSvg from './svg/bottles/BottleSvg.jsx';
import { MESSAGE_REACTIONS } from '../data/reactions.js';
import useAnimatedClose from '../hooks/useAnimatedClose.js';
import SceneActionButton from './buttons/SceneActionButton.jsx';
import MessagePaper from './MessagePaper.jsx';
import { SAMPLE_MESSAGE_TEXT } from '../data/bottles.js';
import './BottleMessageModal.css';

const BOTTLE_NAMES = {
  white: '白い',
  blue: '青い',
  pink: 'ピンクの',
  yellow: '黄色い',
};

export default function BottleMessageModal({ color, ribbonColor = null, onClose }) {
  const [selectedReactionId, setSelectedReactionId] = useState(null);
  const { isClosing, closeWithAnimation } = useAnimatedClose(onClose);
  const selectedReaction = MESSAGE_REACTIONS.find(({ id }) => id === selectedReactionId);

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

        <MessagePaper className="letter-paper" aria-label="ボトルの中の手紙">
          {selectedReaction && (
            <ReactionIcon
              key={selectedReaction.id}
              className="letter-reaction-sticker"
              reactionId={selectedReaction.id}
              title={selectedReaction.label}
            />
          )}
          <div className="letter-copy">
            <p className="letter-message message-text">
              {SAMPLE_MESSAGE_TEXT}
            </p>
          </div>
        </MessagePaper>

        <BottleSvg
          className={`caught-empty-bottle caught-empty-bottle-${color}`}
          color={color}
          ribbonColor={ribbonColor}
          corkOpen
          title={`${BOTTLE_NAMES[color]}開いた空のボトル`}
        />
      </div>

      <SceneActionButton
        className="release-bottle-button"
        disabled={isClosing}
        onClick={closeWithAnimation}
      >
        海に流す
      </SceneActionButton>
    </section>
  );
}
