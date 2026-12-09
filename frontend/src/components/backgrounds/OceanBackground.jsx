import SeaWavesSvg from '../svg/waves/SeaWavesSvg.jsx';
import CloudsSvg from '../svg/clouds/CloudsSvg.jsx';
import './OceanBackground.css';

export default function OceanBackground({ withSky = true }) {
  return (
    <div className={`ocean-background${withSky ? '' : ' ocean-background--sea-only'}`} aria-hidden="true">
      <SeaWavesSvg layout={withSky ? 'home' : 'full'} />
      {withSky && <CloudsSvg />}
    </div>
  );
}
