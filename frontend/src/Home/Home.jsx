import { useState } from 'react';
import './Home.css';
import OceanBackground from '../components/backgrounds/OceanBackground.jsx';
import SettingsButton from './Settings/SettingsButton.jsx';
import IslandScene from './IslandScene.jsx';
import PierScene from '../Pier/PierScene.jsx';
import WorkspaceScene from '../Workspace/WorkspaceScene.jsx';
import TutorialModal from './TutorialModal.jsx';
import DecorationInventoryModal from './DecorationInventoryModal.jsx';
import BottleReadingFlow from '../components/BottleReadingFlow.jsx';
import ReleaseNotice from '../components/ReleaseNotice.jsx';
import useReleaseNotice from '../hooks/useReleaseNotice.js';

export default function Home() {
  const [tutorialOpen, setTutorialOpen] = useState(false);
  const [decorationOpen, setDecorationOpen] = useState(false);
  const [scene, setScene] = useState('home');
  const [readingBottle, setReadingBottle] = useState(null);
  const { noticeId, showReleaseNotice } = useReleaseNotice();
  const [bottleReturnHours, setBottleReturnHours] = useState(24);

  function releaseBottle() {
    setScene('home');
    setReadingBottle(null);
    showReleaseNotice();
  }

  if (scene === 'pier') {
    return <PierScene onBack={() => setScene('home')} />;
  }

  if (scene === 'workspace') {
    return <WorkspaceScene onBack={() => setScene('home')} onRelease={releaseBottle} />;
  }

  return (
    <main className="home-screen" aria-label="Island home screen">
      <OceanBackground />
      <IslandScene
        onBridgeClick={() => setScene('pier')}
        onDecoBoxClick={() => setDecorationOpen(true)}
        onWorkspaceClick={() => setScene('workspace')}
        onBottleClick={setReadingBottle}
      />
      <button
        className="home-icon-button help-button"
        type="button"
        aria-label="Open tutorial"
        onClick={() => setTutorialOpen(true)}
      >
        ?
      </button>
      <SettingsButton
        returnHours={bottleReturnHours}
        onReturnHoursChange={setBottleReturnHours}
      />
      {noticeId !== null && <ReleaseNotice key={noticeId} />}
      {tutorialOpen && <TutorialModal onClose={() => setTutorialOpen(false)} />}
      {decorationOpen && (
        <DecorationInventoryModal onClose={() => setDecorationOpen(false)} />
      )}
      {readingBottle && (
        <BottleReadingFlow
          bottle={readingBottle}
          onClose={() => setReadingBottle(null)}
          onRelease={releaseBottle}
        />
      )}
    </main>
  );
}
