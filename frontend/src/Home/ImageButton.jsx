import { useEffect, useRef, useState } from 'react';

const ALPHA_HIT_THRESHOLD = 64;
const RELEASE_DURATION_MS = 120;

export default function ImageButton({
  src,
  label,
  showLabel = false,
  hitSlop = 0,
  className = '',
  rotation = 0,
  onActivate,
  ariaPressed,
  style = {},
}) {
  const alphaMap = useRef(null);
  const labelRef = useRef(null);
  const activationTimer = useRef(null);
  const [isPressing, setIsPressing] = useState(false);

  useEffect(() => () => window.clearTimeout(activationTimer.current), []);

  function buildAlphaMap(event) {
    const image = event.currentTarget;
    const canvas = document.createElement('canvas');
    canvas.width = image.naturalWidth;
    canvas.height = image.naturalHeight;

    const context = canvas.getContext('2d', { willReadFrequently: true });
    if (!context) return;

    context.drawImage(image, 0, 0);
    const pixels = context.getImageData(0, 0, canvas.width, canvas.height).data;
    const alpha = new Uint8Array(canvas.width * canvas.height);

    for (let pixel = 0, index = 3; pixel < alpha.length; pixel += 1, index += 4) {
      alpha[pixel] = pixels[index];
    }

    alphaMap.current = { alpha, width: canvas.width, height: canvas.height };
  }

  function isOpaque(event, allowKeyboard = false) {
    if (allowKeyboard && event.detail === 0) return true;
    const labelBounds = labelRef.current?.getBoundingClientRect();
    if (labelBounds && event.clientX >= labelBounds.left && event.clientX <= labelBounds.right
      && event.clientY >= labelBounds.top && event.clientY <= labelBounds.bottom) return true;

    const map = alphaMap.current;
    if (!map) return false;

    const button = event.currentTarget;
    const bounds = button.getBoundingClientRect();
    const dx = event.clientX - (bounds.left + bounds.width / 2);
    const dy = event.clientY - (bounds.top + bounds.height / 2);
    const radians = (rotation * Math.PI) / 180;
    const cosine = Math.cos(radians);
    const sine = Math.sin(radians);
    const localX = cosine * dx + sine * dy + button.offsetWidth / 2;
    const localY = -sine * dx + cosine * dy + button.offsetHeight / 2;
    const x = Math.floor((localX / button.offsetWidth) * map.width);
    const y = Math.floor((localY / button.offsetHeight) * map.height);

    function isOpaquePixel(pixelX, pixelY) {
      return pixelX >= 0 && pixelY >= 0 && pixelX < map.width && pixelY < map.height
        && map.alpha[pixelY * map.width + pixelX] >= ALPHA_HIT_THRESHOLD;
    }

    if (isOpaquePixel(x, y)) return true;
    if (hitSlop <= 0) return false;

    const radiusX = Math.ceil((hitSlop / button.offsetWidth) * map.width);
    const radiusY = Math.ceil((hitSlop / button.offsetHeight) * map.height);
    return isOpaquePixel(x - radiusX, y) || isOpaquePixel(x + radiusX, y)
      || isOpaquePixel(x, y - radiusY) || isOpaquePixel(x, y + radiusY);
  }

  function handlePointerDown(event) {
    if (!isOpaque(event)) {
      event.preventDefault();
      event.stopPropagation();
      return;
    }
    event.currentTarget.setPointerCapture(event.pointerId);
    setIsPressing(true);
  }

  function updatePointerCursor(event) {
    event.currentTarget.style.cursor = isOpaque(event) ? 'pointer' : 'default';
  }

  function handleClick(event) {
    if (!isOpaque(event, true)) {
      event.preventDefault();
      event.stopPropagation();
      return;
    }
    setIsPressing(false);
    if (activationTimer.current !== null) return;
    if (event.detail === 0 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
      onActivate?.(event);
      return;
    }

    activationTimer.current = window.setTimeout(() => {
      activationTimer.current = null;
      onActivate?.(event);
    }, RELEASE_DURATION_MS);
  }

  return (
    <button
      className={`island-object ${className}${isPressing ? ' is-pressing' : ''}`}
      type="button"
      aria-label={label}
      aria-pressed={ariaPressed}
      onPointerDown={handlePointerDown}
      onPointerUp={() => setIsPressing(false)}
      onPointerCancel={() => setIsPressing(false)}
      onLostPointerCapture={() => setIsPressing(false)}
      onPointerMove={updatePointerCursor}
      onPointerLeave={(event) => {
        event.currentTarget.style.cursor = '';
      }}
      onKeyDown={(event) => {
        if (!event.repeat && (event.key === ' ' || event.key === 'Enter')) setIsPressing(true);
      }}
      onKeyUp={() => setIsPressing(false)}
      onBlur={() => setIsPressing(false)}
      onClick={handleClick}
      style={{ ...style, ...(rotation ? { '--rotation': `${rotation}deg` } : {}) }}
    >
      <img src={src} alt="" draggable="false" onLoad={buildAlphaMap} />
      {showLabel && (
        <span ref={labelRef} className="island-object-label" aria-hidden="true">
          {label}
        </span>
      )}
    </button>
  );
}
