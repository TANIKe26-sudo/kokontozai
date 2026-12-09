import { useEffect, useRef, useState } from 'react';
import ActionButton from '../../components/buttons/ActionButton.jsx';
import './AccountSettings.css';

const ACCOUNT_ACTIONS = [
  {
    id: 'logout',
    label: 'ログアウト',
    question: 'ログアウトしますか？',
    confirmation: 'また利用するときは、ログインが必要です。',
    confirmLabel: 'ログアウトする',
    result: 'ログアウトしました',
  },
  {
    id: 'delete',
    label: 'アカウント削除',
    question: 'アカウントを削除しますか？',
    confirmation: '削除したアカウントは元に戻せません。',
    confirmLabel: '削除する',
    result: 'アカウントを削除しました',
    isDestructive: true,
  },
];

export default function AccountSettings({ onClose }) {
  const [pendingAction, setPendingAction] = useState(null);
  const [completedAction, setCompletedAction] = useState(null);
  const actionButtonRefs = useRef({});
  const cancelButtonRef = useRef(null);
  const resultButtonRef = useRef(null);

  useEffect(() => {
    if (pendingAction) cancelButtonRef.current?.focus();
  }, [pendingAction]);

  useEffect(() => {
    if (completedAction) resultButtonRef.current?.focus();
  }, [completedAction]);

  function cancelAction() {
    const action = pendingAction;
    setPendingAction(null);
    actionButtonRefs.current[action.id]?.focus();
  }

  function confirmAction() {
    // フロントの画面遷移のみ。セッションやアカウントデータの変更は行いません。
    setCompletedAction(pendingAction);
    setPendingAction(null);
  }

  return (
    <section
      aria-labelledby="settings-account-title"
      onKeyDown={(event) => {
        if (event.key === 'Escape' && pendingAction) {
          event.preventDefault();
          event.stopPropagation();
          cancelAction();
        }
      }}
    >
      <div className="settings-page-heading">
        <h2 id="settings-account-title">アカウント管理</h2>
      </div>
      {completedAction ? (
        <div className="settings-account-result">
          <p role="status">{completedAction.result}</p>
          <ActionButton
            ref={resultButtonRef}
            className="settings-account-button"
            type="button"
            onClick={onClose}
          >
            閉じる
          </ActionButton>
        </div>
      ) : (
        <>
          <div className="settings-account-actions">
            {ACCOUNT_ACTIONS.map((action) => (
              <ActionButton
                key={action.id}
                ref={(element) => { actionButtonRefs.current[action.id] = element; }}
                className={`settings-account-button${action.isDestructive ? ' is-danger' : ''}`}
                type="button"
                onClick={() => setPendingAction(action)}
              >
                {action.label}
              </ActionButton>
            ))}
          </div>
          {pendingAction && (
            <section
              className="settings-account-confirmation"
              role="group"
              aria-labelledby="settings-account-confirmation-title"
              aria-describedby="settings-account-confirmation-description"
            >
              <h3 id="settings-account-confirmation-title">{pendingAction.question}</h3>
              <p id="settings-account-confirmation-description">{pendingAction.confirmation}</p>
              <div className="settings-account-confirmation-buttons">
                <ActionButton
                  ref={cancelButtonRef}
                  className="settings-account-button is-secondary"
                  type="button"
                  onClick={cancelAction}
                >
                  キャンセル
                </ActionButton>
                <ActionButton
                  className={`settings-account-button${pendingAction.isDestructive ? ' is-danger' : ''}`}
                  type="button"
                  onClick={confirmAction}
                >
                  {pendingAction.confirmLabel}
                </ActionButton>
              </div>
            </section>
          )}
        </>
      )}
    </section>
  );
}
