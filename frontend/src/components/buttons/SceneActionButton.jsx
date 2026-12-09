import ActionButton from './ActionButton.jsx';
import '../../styles/sceneButtons.css';

export default function SceneActionButton({ className = '', ...props }) {
  return <ActionButton size="large" className={`scene-action-button ${className}`.trim()} {...props} />;
}
