import './DecorationPanel.css';

export default function DecorationCard({ label, children, className = '', onClick, selected = false }) {
  const Element = onClick ? 'button' : 'li';
  const buttonProps = onClick ? { type: 'button', onClick, 'aria-label': label, 'aria-pressed': selected } : {};

  return (
    <Element
      className={`decoration-card ${className}${selected ? ' is-selected' : ''}`.trim()}
      {...buttonProps}
    >
      <span className="decoration-art">{children}</span>
      {!onClick && <span className="decoration-name">{label}</span>}
    </Element>
  );
}
