import { useEffect } from 'react';

export default function useDismissBottleSelection(selectedBottle, setSelectedBottle) {
  const hasSelection = selectedBottle !== null;

  useEffect(() => {
    if (!hasSelection) return undefined;

    function handleClick(event) {
      const target = event.target;
      // Let bottle buttons switch/toggle selection, and let the action consume it.
      if (target instanceof Element && target.closest('[data-bottle-button], [data-bottle-action]')) return;
      setSelectedBottle(null);
    }

    // Capture also catches clicks on objects that stop propagation themselves.
    document.addEventListener('click', handleClick, true);
    return () => document.removeEventListener('click', handleClick, true);
  }, [hasSelection, setSelectedBottle]);
}
