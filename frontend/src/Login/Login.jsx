import './Login.css';
import OceanBackground from '../components/backgrounds/OceanBackground.jsx';
import googleLoginButton from '../components/svg/buttons/GoogleSignIn.svg';

export default function Login({ onLogin }) {
  return (
    <main className="login-screen">
      <OceanBackground />
      <img
        className="login-logo"
        src="/images/moyattou_logo.png"
        alt="もやっ島"
      />

      <div className="login-island" aria-hidden="true">
        <div className="login-island-artboard">
          <img className="login-island-layer" src="/images/islandBase.png" alt="" />
          <img className="login-island-bridge" src="/images/islandBridge.png" alt="" />
          <img className="login-island-layer" src="/images/islandTree.png" alt="" />
          <img className="login-island-object login-deco-box" src="/images/decoBox.png" alt="" />
          <img className="login-island-object login-workspace" src="/images/workspace.png" alt="" />
        </div>
      </div>

      <button
        className="google-login-button"
        type="button"
        aria-label="Sign in with Google"
        onClick={onLogin}
      >
        <img src={googleLoginButton} alt="" />
      </button>
    </main>
  );
}
