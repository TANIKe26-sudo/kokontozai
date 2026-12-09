import { useCallback, useEffect, useRef, useState } from 'react';

export default function useAnimatedClose(onClose, durationMs = 220) {
  const [isClosing, setIsClosing] = useState(false);
  const closingRef = useRef(false);
  const timerRef = useRef(null);
  const onCloseRef = useRef(onClose);

  useEffect(() => {
    onCloseRef.current = onClose;
  }, [onClose]);

  useEffect(() => () => window.clearTimeout(timerRef.current), []);

  const closeWithAnimation = useCallback(() => {
    if (closingRef.current) return;
    closingRef.current = true;
    setIsClosing(true);
    const duration = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 0 : durationMs;
    timerRef.current = window.setTimeout(() => onCloseRef.current(), duration);
  }, [durationMs]);

  return { isClosing, closeWithAnimation };
}
