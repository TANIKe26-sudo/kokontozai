import BottleSvg from './svg/bottles/BottleSvg.jsx';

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
      className={`island-object ${className}`}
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
