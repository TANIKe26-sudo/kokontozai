import { useLayoutEffect, useRef, useState } from 'react';
import { getBottleBubbleTop } from '../utils/bottleBubblePosition.js';
import './BottlePreviewBubble.css';

export default function BottlePreviewBubble({
  bottle,
  rotation,
  widthPercent,
  below = false,
  overlapPx = 0,
  children,
}) {
  const bubbleRef = useRef(null);
  const [artboardAspectRatio, setArtboardAspectRatio] = useState(4 / 3);

  useLayoutEffect(() => {
    const artboard = bubbleRef.current.parentElement;
    function updateAspectRatio() {
      setArtboardAspectRatio(artboard.clientWidth / artboard.clientHeight);
    }
    updateAspectRatio();
    const observer = new ResizeObserver(updateAspectRatio);
    observer.observe(artboard);
    return () => observer.disconnect();
  }, []);

  return (
    <div
      ref={bubbleRef}
      className={`bottle-preview-bubble${below ? ' bottle-preview-bubble--below' : ''}`}
      role="status"
      style={{
        left: `${bottle.left}%`,
        top: getBottleBubbleTop({
          centerTop: bottle.top,
          rotationDegrees: rotation,
          widthPercent,
          side: below ? 'below' : 'above',
          arrowHeight: 'var(--bubble-arrow-height)',
          overlapPx,
          artboardAspectRatio,
        }),
      }}
    >
      {children}
    </div>
  );
}
