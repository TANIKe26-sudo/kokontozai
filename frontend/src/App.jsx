import Home from './Home/Home.jsx';
import { useState } from 'react';
import Login from './Login/Login.jsx';

export default function App() {
  const [isLoggedIn, setIsLoggedIn] = useState(false);

  if (!isLoggedIn) {
    return <Login onLogin={() => setIsLoggedIn(true)} />;
  }

  return <Home />;
}
