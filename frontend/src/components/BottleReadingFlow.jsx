import { useState } from 'react';
import useEscapeKey from '../hooks/useEscapeKey.js';
import BottleOpening from './BottleOpening.jsx';
import DecorationGetModal from './DecorationGetModal.jsx';
import BottleMessageModal from './BottleMessageModal.jsx';

// 拾う → 開栓 → デコ獲得 → 手紙 → 流し返す、を一つの状態で管理する。
export default function BottleReadingFlow({ bottle, onClose, onRelease, allowEscape = false }) {
  const [step, setStep] = useState('opening');

  useEscapeKey(() => {
    if (step === 'opening') setStep('decoration');
    else if (step === 'decoration') setStep('message');
    else onClose();
  }, allowEscape);

  if (step === 'opening') {
    return <BottleOpening {...bottle} onComplete={() => setStep('decoration')} />;
  }

  if (step === 'decoration') {
    return <DecorationGetModal onClose={() => setStep('message')} />;
  }

  return <BottleMessageModal {...bottle} onClose={onRelease} />;
}
