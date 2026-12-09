import '../../styles/sceneButtons.css';

export default function BackButton({ onClick, label = 'ホームに戻る' }) {
  return (
    <button className="scene-back-button" type="button" onClick={onClick} aria-label={label}>
      <span aria-hidden="true">←</span>
    </button>
  );
}
