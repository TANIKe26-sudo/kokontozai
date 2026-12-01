import { useCallback, useEffect, useRef, useState } from 'react';
import GenreSettings from './GenreSettings.jsx';
import ReturnTimeSettings from './ReturnTimeSettings.jsx';
import AccountSettings from './AccountSettings.jsx';
import './SettingsModal.css';

const CLOSE_ANIMATION_MS = 220;
const SETTINGS_SECTIONS = [
  { id: 'genres', label: '興味のあるジャンル' },
  { id: 'return-time', label: '流す時間' },
  { id: 'account', label: 'アカウント管理' },
];
export default function SettingsModal({
  selectedGenres,
  onToggleGenre,
  returnHours,
  onReturnHoursChange,
  onClose,
}) {
  const dialogRef = useRef(null);
  const closeTimerRef = useRef(null);
  const closingRef = useRef(false);
  const [isClosing, setIsClosing] = useState(false);
  const [activeSection, setActiveSection] = useState('genres');

  const closeWithAnimation = useCallback(() => {
    if (closingRef.current) return;
    closingRef.current = true;
    setIsClosing(true);
    const duration = window.matchMedia('(prefers-reduced-motion: reduce)').matches
      ? 0
      : CLOSE_ANIMATION_MS;
    closeTimerRef.current = window.setTimeout(onClose, duration);
  }, [onClose]);

  useEffect(() => {
    const dialog = dialogRef.current;
    dialog.showModal();
    return () => {
      window.clearTimeout(closeTimerRef.current);
      dialog.close();
    };
  }, []);

  function handleBackdropClick(event) {
    if (event.target !== event.currentTarget) return;
    const bounds = event.currentTarget.getBoundingClientRect();
    if (
      event.clientX < bounds.left || event.clientX > bounds.right ||
      event.clientY < bounds.top || event.clientY > bounds.bottom
    ) {
      closeWithAnimation();
    }
  }

  return (
    <dialog
      ref={dialogRef}
      id="home-settings-dialog"
      className={`settings-dialog${isClosing ? ' is-closing' : ''}`}
      aria-labelledby="settings-title"
      onCancel={(event) => {
        event.preventDefault();
        closeWithAnimation();
      }}
      onClick={handleBackdropClick}
    >
      <header className="settings-header">
        <h1 id="settings-title">設定</h1>
        <button
          className="settings-close"
          type="button"
          aria-label="設定を閉じる"
          onClick={closeWithAnimation}
          autoFocus
        >
          <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
            <path d="m6 6 12 12M18 6 6 18" />
          </svg>
        </button>
      </header>
      <div className="settings-layout">
        <nav className="settings-sidebar" aria-label="設定項目">
          {SETTINGS_SECTIONS.map((section) => (
            <button
              className="settings-section-button"
              key={section.id}
              type="button"
              aria-current={activeSection === section.id ? 'page' : undefined}
              onClick={() => setActiveSection(section.id)}
            >
              <span>{section.label}</span>
            </button>
          ))}
        </nav>
        <div className="settings-content">
          {activeSection === 'genres' && (
            <GenreSettings selectedGenres={selectedGenres} onToggleGenre={onToggleGenre} />
          )}
          {activeSection === 'return-time' && (
            <ReturnTimeSettings returnHours={returnHours} onReturnHoursChange={onReturnHoursChange} />
          )}
          {activeSection === 'account' && <AccountSettings onClose={closeWithAnimation} />}
        </div>
      </div>
    </dialog>
  );
}
