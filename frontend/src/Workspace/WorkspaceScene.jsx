import { useState } from 'react';
import WorkspaceTable from '../components/backgrounds/WorkspaceTable.jsx';
import BottleSvg from '../components/svg/bottles/BottleSvg.jsx';
import RibbonSvg from '../components/svg/ribbons/RibbonSvg.jsx';
import BackButton from '../components/buttons/BackButton.jsx';
import SceneActionButton from '../components/buttons/SceneActionButton.jsx';
import MessagePaper from '../components/MessagePaper.jsx';
import DecorationPanel from '../components/decorations/DecorationPanel.jsx';
import DecorationCard from '../components/decorations/DecorationCard.jsx';
import useEscapeKey from '../hooks/useEscapeKey.js';
import { GENRES } from '../data/genres.js';
import { RIBBONS } from '../data/ribbons.js';
import './WorkspaceScene.css';

export default function WorkspaceScene({ onBack, onRelease }) {
  const [message, setMessage] = useState('');
  const [step, setStep] = useState('write');
  const [genre, setGenre] = useState('');
  const [selectedRibbon, setSelectedRibbon] = useState(null);

  function goBack() {
    if (step === 'customize') setStep('write');
    else onBack();
  }

  useEscapeKey(goBack);

  function handleMessageSubmit(event) {
    event.preventDefault();
    if (!message.trim()) return;
    setStep('customize');
  }

  return (
    <main
      className="workspace-scene"
      aria-label={step === 'write' ? 'ボトルメッセージ作成' : 'ジャンルとボトルのデコ選択'}
    >
      <WorkspaceTable />
      <div className="workspace-artboard">
        {step === 'write' ? (
          <>
            <MessagePaper as="div" className="workspace-paper-layer">
              <form id="workspace-message-form" className="workspace-form" onSubmit={handleMessageSubmit}>
                <textarea
                  id="bottle-message"
                  className="workspace-message-input message-text"
                  aria-label="ボトルメッセージ"
                  placeholder="モヤモヤを入力"
                  value={message}
                  onChange={(event) => setMessage(event.target.value)}
                />
              </form>
            </MessagePaper>
            <img className="workspace-art workspace-feather" src="/images/workSpaceFeather.png" alt="" />
          </>
        ) : (
          <>
            <div
              className="workspace-bottle-preview"
              role="img"
              aria-label={selectedRibbon ? `メッセージ入りボトル、${selectedRibbon.label}付き` : 'メッセージ入りボトル'}
            >
              <BottleSvg
                className="workspace-bottle-image"
                color={GENRES.find(({ value }) => value === genre)?.bottleColor ?? 'white'}
                ribbonColor={selectedRibbon?.id ?? null}
                withMessage
              />
            </div>

            <section className="workspace-genre-section" aria-labelledby="workspace-genre-title">
              <h1 id="workspace-genre-title" className="workspace-customize-heading">
                ジャンル選択
              </h1>
              <fieldset className="workspace-genre-options">
                <legend className="visually-hidden">メッセージのジャンル</legend>
                {GENRES.map((option) => (
                  <label className="workspace-genre-option" key={option.value}>
                    <input
                      type="radio"
                      name="message-genre"
                      value={option.value}
                      checked={genre === option.value}
                      onChange={() => setGenre(option.value)}
                    />
                    <span>{option.label}</span>
                  </label>
                ))}
              </fieldset>
            </section>

            <section className="workspace-ribbon-section" aria-labelledby="workspace-ribbon-title">
              <h2 id="workspace-ribbon-title" className="workspace-customize-heading">
                ボトルをデコる
              </h2>
              <DecorationPanel
                className="workspace-ribbon-box"
                role="group"
                aria-label="ボトルのリボン"
              >
                {RIBBONS.map((ribbon) => (
                  <DecorationCard
                    className="workspace-ribbon-card"
                    key={ribbon.id}
                    label={ribbon.label}
                    selected={selectedRibbon?.id === ribbon.id}
                    onClick={() =>
                      setSelectedRibbon((current) => (current?.id === ribbon.id ? null : ribbon))
                    }
                  >
                    <RibbonSvg color={ribbon.id} />
                  </DecorationCard>
                ))}
              </DecorationPanel>
            </section>
          </>
        )}
      </div>

      {step === 'write' ? (
        <SceneActionButton type="submit" form="workspace-message-form">
          決定
        </SceneActionButton>
      ) : (
        <SceneActionButton onClick={onRelease}>
          海に流す
        </SceneActionButton>
      )}
      <BackButton
        onClick={goBack}
        label={step === 'write' ? 'ホームに戻る' : 'メッセージ入力に戻る'}
      />
    </main>
  );
}
