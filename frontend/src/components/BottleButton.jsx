import BottleSvg from './svg/bottles/BottleSvg.jsx';
import './BottleButton.css';

export default function BottleButton({
  color = 'white',
  ribbonColor = null,
  label,
  className = '',
  rotation = 0,
  onActivate,
  ariaPressed,
  style = {},
}) {
  return (
    <button
      data-bottle-button=""
      className={`bottle-button ${className}`.trim()}
      type="button"
      aria-label={label}
      aria-pressed={ariaPressed}
      onClick={onActivate}
      style={{ ...style, ...(rotation ? { '--rotation': `${rotation}deg` } : {}) }}
    >
      <BottleSvg
        color={color}
        ribbonColor={ribbonColor}
        withMessage
        outlined={ariaPressed === true}
      />
    </button>
  );
}
