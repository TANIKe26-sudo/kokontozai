import { useState } from 'react';
import ActionButton from '../components/buttons/ActionButton.jsx';
import CloseButton from '../components/buttons/CloseButton.jsx';
import './TutorialModal.css';

const PAGE_COUNT = 3;

export default function TutorialModal({ onClose }) {
  const [page, setPage] = useState(0);

  function goNext() {
    if (page === PAGE_COUNT - 1) {
      onClose();
      return;
    }
    setPage((current) => current + 1);
  }

  return (
    <div className="tutorial-backdrop" onClick={onClose}>
      <section
        className="tutorial-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="tutorial-title"
        onClick={(event) => event.stopPropagation()}
      >
        <CloseButton className="tutorial-close" onClick={onClose} />

        <div className="tutorial-page" aria-live="polite">
          <h1 id="tutorial-title">チュートリアル</h1>
          <p>説明内容はここに追加します。</p>
        </div>

        <footer className="tutorial-navigation">
          <ActionButton
            className="tutorial-nav-button tutorial-previous"
            type="button"
            onClick={() => setPage((current) => Math.max(0, current - 1))}
            disabled={page === 0}
          >
            前へ
          </ActionButton>
          <span className="tutorial-page-count">{page + 1} / {PAGE_COUNT}</span>
          <ActionButton className="tutorial-nav-button tutorial-next" type="button" onClick={goNext}>
            {page === PAGE_COUNT - 1 ? '完了' : '次へ'}
          </ActionButton>
        </footer>
      </section>
    </div>
  );
}
