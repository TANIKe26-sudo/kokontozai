import './DecorationPanel.css';

export default function DecorationPanel({ as: Element = 'div', className = '', ...props }) {
  return <Element className={`decoration-panel ${className}`.trim()} {...props} />;
}
