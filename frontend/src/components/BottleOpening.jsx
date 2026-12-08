import BottleSvg from './svg/bottles/BottleSvg.jsx';
import './BottleOpening.css';

export default function BottleOpening({ color, ribbonColor, onComplete }) {
  return (
    <div
      className="bottle-opening"
      role="dialog"
      aria-modal="true"
      aria-label="ボトルを開ける"
    >
      <div
        className="bottle-opening-art"
        aria-hidden="true"
        onAnimationEnd={(event) => {
          if (event.target === event.currentTarget && event.animationName === 'bottle-opening-wiggle') {
            onComplete();
          }
        }}
      >
        <BottleSvg
          className="bottle-opening-svg"
          color={color}
          ribbonColor={ribbonColor}
          withMessage
          upright
          viewBox="650 70 800 1250"
          preserveAspectRatio="xMidYMid meet"
        />
      </div>
    </div>
  );
}
