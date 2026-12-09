import './ActionButton.css';

export default function ActionButton({ className = '', size, type = 'button', ...props }) {
  return (
    <button
      type={type}
      className={`primary-action-button${size === 'large' ? ' primary-action-button--large' : ''} ${className}`.trim()}
      {...props}
    />
  );
}
