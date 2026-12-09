import { RELEASE_NOTICE_DURATION_MS } from '../hooks/useReleaseNotice.js';
import './ReleaseNotice.css';

export default function ReleaseNotice() {
  return (
    <p className="release-notice" role="status" style={{ '--notice-duration': `${RELEASE_NOTICE_DURATION_MS}ms` }}>
      ボトルを海に流しました
    </p>
  );
}
