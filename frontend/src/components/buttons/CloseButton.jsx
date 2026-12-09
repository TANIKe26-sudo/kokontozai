export default function CloseButton({ label = '閉じる', ...props }) {
  return (
    <button type="button" aria-label={label} {...props}>
      <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
        <path d="m6 6 12 12M18 6 6 18" />
      </svg>
    </button>
  );
}
