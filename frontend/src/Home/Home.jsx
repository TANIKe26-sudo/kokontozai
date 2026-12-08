import { useEffect, useState } from 'react';
import './Home.css';
import SeaWavesSvg from '../components/svg/waves/SeaWavesSvg.jsx';
import CloudsSvg from '../components/svg/clouds/CloudsSvg.jsx';
import SettingsButton from './Settings/SettingsButton.jsx';
import IslandScene from './IslandScene.jsx';
import PierScene from '../Pier/PierScene.jsx';
import WorkspaceScene from '../Workspace/WorkspaceScene.jsx';
import TutorialModal from './TutorialModal.jsx';
import DecorationInventoryModal from './DecorationInventoryModal.jsx';
import BottleMessageModal from '../components/BottleMessageModal.jsx';
import BottleOpening from '../components/BottleOpening.jsx';
import DecorationGetModal from '../components/DecorationGetModal.jsx';

export default function Home() {
  const [tutorialOpen, setTutorialOpen] = useState(false);
  const [decorationOpen, setDecorationOpen] = useState(false);
  const [pierOpen, setPierOpen] = useState(false);
  const [workspaceOpen, setWorkspaceOpen] = useState(false);
  const [openBottle, setOpenBottle] = useState(null);
  const [pendingBottle, setPendingBottle] = useState(null);
  const [bottleOpening, setBottleOpening] = useState(false);
  const [decorationGetOpen, setDecorationGetOpen] = useState(false);
  const [releaseNotice, setReleaseNotice] = useState(false);
  const [bottleReturnHours, setBottleReturnHours] = useState(24);

  useEffect(() => {
    if (!releaseNotice) return undefined;
    const timeoutId = window.setTimeout(() => setReleaseNotice(false), 2000);
    return () => window.clearTimeout(timeoutId);
  }, [releaseNotice]);

  function handleIslandBottleClick(bottle) {
    setPendingBottle(bottle);
    setBottleOpening(true);
  }

  function handleDecorationGetClose() {
    setDecorationGetOpen(false);
    if (pendingBottle) {
      setOpenBottle(pendingBottle);
      setPendingBottle(null);
    }
  }

  if (pierOpen) {
    return <PierScene onBack={() => setPierOpen(false)} />;
  }

  if (workspaceOpen) {
    return (
      <WorkspaceScene
        onBack={() => setWorkspaceOpen(false)}
        onRelease={() => {
          setWorkspaceOpen(false);
          setReleaseNotice(true);
        }}
      />
    );
  }

  return (
    <main className="home-screen" aria-label="Island home screen">
      <SeaWavesSvg className="home-sea-background" />
      <CloudsSvg className="home-sky-clouds" />
      <IslandScene
        onBridgeClick={() => setPierOpen(true)}
        onDecoBoxClick={() => setDecorationOpen(true)}
        onWorkspaceClick={() => setWorkspaceOpen(true)}
        onBottleClick={handleIslandBottleClick}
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
      {releaseNotice && (
        <p className="release-notice" role="status">
          ボトルを海に流しました
        </p>
      )}
      {tutorialOpen && <TutorialModal onClose={() => setTutorialOpen(false)} />}
      {decorationOpen && (
        <DecorationInventoryModal onClose={() => setDecorationOpen(false)} />
      )}
      {openBottle && (
        <BottleMessageModal
          color={openBottle.color}
          ribbonColor={openBottle.ribbonColor}
          onClose={() => {
            setOpenBottle(null);
            setReleaseNotice(true);
          }}
        />
      )}
      {bottleOpening && pendingBottle && (
        <BottleOpening
          color={pendingBottle.color}
          ribbonColor={pendingBottle.ribbonColor}
          onComplete={() => {
            setBottleOpening(false);
            setDecorationGetOpen(true);
          }}
        />
      )}
      {decorationGetOpen && (
        <DecorationGetModal
          decorationName="ハート"
          onClose={handleDecorationGetClose}
        />
      )}
    </main>
  );
}
