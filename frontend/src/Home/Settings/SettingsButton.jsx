import { useCallback, useState } from 'react';
import SettingsModal from './SettingsModal.jsx';
import './SettingsButton.css';

export default function SettingsButton({ returnHours, onReturnHoursChange }) {
  const [isOpen, setIsOpen] = useState(false);
  const [selectedGenres, setSelectedGenres] = useState(['work-school']);
  const closeSettings = useCallback(() => setIsOpen(false), []);

  function toggleGenre(genre) {
    setSelectedGenres((current) =>
      current.includes(genre)
        ? current.filter((item) => item !== genre)
        : [...current, genre],
    );
  }

  return (
    <div className="home-settings">
      <button
        className="home-icon-button settings-button"
        type="button"
        aria-label="設定"
        aria-haspopup="dialog"
        aria-expanded={isOpen}
        aria-controls="home-settings-dialog"
        onClick={() => setIsOpen(true)}
      >
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
          <path
            fillRule="evenodd"
            d="M19.43 12.98c.04-.32.07-.65.07-.98s-.03-.66-.08-.98l2.11-1.65a.5.5 0 0 0 .12-.64l-2-3.46a.5.5 0 0 0-.61-.22l-2.49 1a7.31 7.31 0 0 0-1.69-.98l-.38-2.65A.49.49 0 0 0 14 2h-4a.49.49 0 0 0-.49.42l-.38 2.65c-.61.25-1.17.59-1.69.98l-2.49-1a.49.49 0 0 0-.61.22l-2 3.46c-.13.22-.08.49.12.64l2.11 1.65c-.04.32-.08.66-.08.98s.03.66.08.98l-2.11 1.65a.5.5 0 0 0-.12.64l2 3.46c.13.22.39.31.61.22l2.49-1c.52.4 1.08.73 1.69.98l.38 2.65c.05.24.25.42.49.42h4c.25 0 .45-.18.49-.42l.38-2.65c.61-.25 1.17-.58 1.69-.98l2.49 1c.23.09.49 0 .61-.22l2-3.46a.49.49 0 0 0-.12-.64l-2.11-1.65ZM12 15.5a3.5 3.5 0 1 1 0-7 3.5 3.5 0 0 1 0 7Z"
          />
        </svg>
      </button>
      {isOpen && (
        <SettingsModal
          selectedGenres={selectedGenres}
          onToggleGenre={toggleGenre}
          returnHours={returnHours}
          onReturnHoursChange={onReturnHoursChange}
          onClose={closeSettings}
        />
      )}
    </div>
  );
}
