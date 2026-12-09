import { useCallback, useEffect, useRef, useState } from 'react';

export const RELEASE_NOTICE_DURATION_MS = 2000;

export default function useReleaseNotice() {
  const [noticeId, setNoticeId] = useState(null);
  const nextId = useRef(0);
  const showReleaseNotice = useCallback(() => {
    nextId.current += 1;
    setNoticeId(nextId.current);
  }, []);

  useEffect(() => {
    if (noticeId === null) return undefined;
    const timeoutId = window.setTimeout(() => setNoticeId(null), RELEASE_NOTICE_DURATION_MS);
    return () => window.clearTimeout(timeoutId);
  }, [noticeId]);

  return { noticeId, showReleaseNotice };
}
