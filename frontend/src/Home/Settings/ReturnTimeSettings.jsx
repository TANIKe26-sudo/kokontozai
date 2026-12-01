import { useRef, useState } from 'react';
import './ReturnTimeSettings.css';

const MIN_RETURN_HOURS = 12;
const MAX_RETURN_HOURS = 72;

export default function ReturnTimeSettings({ returnHours, onReturnHoursChange }) {
  const [isEditing, setIsEditing] = useState(false);
  const [draftDays, setDraftDays] = useState('0');
  const [draftHours, setDraftHours] = useState('0');
  const cancelEditRef = useRef(false);
  const days = Math.floor(returnHours / 24);
  const hours = returnHours % 24;
  const durationLabel = `${days ? `${days}日` : ''}${hours ? `${hours}時間` : ''}`;
  const progress = ((returnHours - MIN_RETURN_HOURS) / (MAX_RETURN_HOURS - MIN_RETURN_HOURS)) * 100;

  function commitTime(event) {
    if (event.currentTarget.contains(event.relatedTarget)) return;
    if (!cancelEditRef.current && (draftDays.trim() !== '' || draftHours.trim() !== '')) {
      const enteredDays = Number(draftDays.normalize('NFKC'));
      const enteredHours = Number(draftHours.normalize('NFKC'));
      if (Number.isFinite(enteredDays) && Number.isFinite(enteredHours)) {
        const totalHours = Math.round(enteredDays * 24 + enteredHours);
        onReturnHoursChange(Math.min(MAX_RETURN_HOURS, Math.max(MIN_RETURN_HOURS, totalHours)));
      }
    }
    cancelEditRef.current = false;
    setIsEditing(false);
  }

  return (
    <section aria-labelledby="settings-return-time-title">
      <div className="settings-page-heading">
        <h2 id="settings-return-time-title">流す時間</h2>
      </div>
      <p className="settings-description">
        自分が流したボトルメッセージが、自分のもとに戻ってくるまでの時間を選択できます。
      </p>
      <div className="settings-return-time-control">
        <div
          className="settings-return-time-value"
          role="group"
          aria-label="流す時間を日数と時間で入力"
          onFocus={(event) => {
            if (!event.currentTarget.contains(event.relatedTarget)) {
              setDraftDays(String(days));
              setDraftHours(String(hours));
              setIsEditing(true);
            }
            event.target.select();
          }}
          onBlur={commitTime}
          onKeyDown={(event) => {
            if (event.nativeEvent.isComposing) return;
            if (event.key === 'Enter') {
              event.preventDefault();
              event.target.blur();
            } else if (event.key === 'Escape') {
              event.preventDefault();
              event.stopPropagation();
              cancelEditRef.current = true;
              event.target.blur();
            }
          }}
        >
          <label className="settings-return-time-part">
            <input
              type="text"
              inputMode="numeric"
              aria-label="流す時間の日数（空欄は0日）"
              value={isEditing ? draftDays : String(days)}
              onChange={(event) => setDraftDays(event.target.value)}
            />
            <span aria-hidden="true">日</span>
          </label>
          <label className="settings-return-time-part">
            <input
              type="text"
              inputMode="numeric"
              aria-label="流す時間の時間（空欄は0時間）"
              value={isEditing ? draftHours : String(hours)}
              onChange={(event) => setDraftHours(event.target.value)}
            />
            <span aria-hidden="true">時間</span>
          </label>
        </div>
        <input
          className="settings-return-time-slider"
          id="bottle-return-hours"
          name="bottle-return-hours"
          type="range"
          min={MIN_RETURN_HOURS}
          max={MAX_RETURN_HOURS}
          step="1"
          value={returnHours}
          aria-label="戻ってくるまでの時間"
          aria-valuetext={durationLabel}
          style={{ '--return-time-progress': `${progress}%` }}
          onChange={(event) => onReturnHoursChange(event.target.valueAsNumber)}
        />
        <div className="settings-return-time-bounds" aria-hidden="true">
          <span>12時間</span>
          <span>3日</span>
        </div>
      </div>
    </section>
  );
}
