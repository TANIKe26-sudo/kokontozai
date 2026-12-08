const DEFAULT_ARTBOARD_ASPECT_RATIO = 4 / 3;
const BOTTLE_ASPECT_RATIO = 4 / 3;
const BOTTLE_VIEWBOX = { width: 2048, height: 1536 };
// BottleSvgの外形パスの範囲。viewBoxの透明な余白は含めない。
const BOTTLE_VISIBLE_BOUNDS = { left: 759, right: 1336, top: 242, bottom: 1225 };
const BOTTLE_VISIBLE_CENTER_X_RATIO = (
  (BOTTLE_VISIBLE_BOUNDS.left + BOTTLE_VISIBLE_BOUNDS.right) / 2
  - BOTTLE_VIEWBOX.width / 2
) / BOTTLE_VIEWBOX.width;
const BOTTLE_VISIBLE_CENTER_Y_RATIO = (
  (BOTTLE_VISIBLE_BOUNDS.top + BOTTLE_VISIBLE_BOUNDS.bottom) / 2
  - BOTTLE_VIEWBOX.height / 2
) / BOTTLE_VIEWBOX.height;
const BOTTLE_VISIBLE_HALF_WIDTH_RATIO = (
  BOTTLE_VISIBLE_BOUNDS.right - BOTTLE_VISIBLE_BOUNDS.left
) / (2 * BOTTLE_VIEWBOX.width);
const BOTTLE_VISIBLE_HALF_HEIGHT_RATIO = (
  BOTTLE_VISIBLE_BOUNDS.bottom - BOTTLE_VISIBLE_BOUNDS.top
) / (2 * BOTTLE_VIEWBOX.height);

export function getRotatedBottleVerticalBoundsPercent(
  widthPercent,
  rotationDegrees,
  artboardAspectRatio = DEFAULT_ARTBOARD_ASPECT_RATIO,
) {
  const radians = (rotationDegrees * Math.PI) / 180;
  const sin = Math.sin(radians);
  const cos = Math.cos(radians);
  const bottleHeightPercent = widthPercent * artboardAspectRatio / BOTTLE_ASPECT_RATIO;
  const halfWidthPercent = widthPercent * artboardAspectRatio * BOTTLE_VISIBLE_HALF_WIDTH_RATIO;
  const halfHeightPercent = bottleHeightPercent * BOTTLE_VISIBLE_HALF_HEIGHT_RATIO;
  const centerOffsetXPercent = widthPercent * artboardAspectRatio * BOTTLE_VISIBLE_CENTER_X_RATIO;
  const centerOffsetYPercent = bottleHeightPercent * BOTTLE_VISIBLE_CENTER_Y_RATIO;
  const rotatedCenterOffsetYPercent = sin * centerOffsetXPercent + cos * centerOffsetYPercent;
  const verticalExtentPercent = Math.abs(sin) * halfWidthPercent + Math.abs(cos) * halfHeightPercent;

  return {
    top: rotatedCenterOffsetYPercent - verticalExtentPercent,
    bottom: rotatedCenterOffsetYPercent + verticalExtentPercent,
  };
}

export function getBottleBubbleTop({
  centerTop,
  rotationDegrees,
  widthPercent,
  side = 'above',
  arrowHeight,
  overlapPx = 0,
  artboardAspectRatio = DEFAULT_ARTBOARD_ASPECT_RATIO,
}) {
  const bounds = getRotatedBottleVerticalBoundsPercent(
    widthPercent,
    rotationDegrees,
    artboardAspectRatio,
  );
  const isBelow = side === 'below';
  const edgeOffsetPercent = isBelow ? bounds.bottom : bounds.top;
  const edgeSign = edgeOffsetPercent < 0 ? '-' : '+';
  const edgeOffset = Math.abs(edgeOffsetPercent).toFixed(2);

  return isBelow
    ? `calc(${centerTop}% ${edgeSign} ${edgeOffset}% + ${arrowHeight} - ${overlapPx}px)`
    : `calc(${centerTop}% ${edgeSign} ${edgeOffset}% - ${arrowHeight} + ${overlapPx}px)`;
}
