import BottleSvg from '../../components/svg/bottles/BottleSvg.jsx';
import './GenreSettings.css';

const GENRES = [
  { value: 'romance', label: '恋愛', bottleColor: 'pink' },
  { value: 'relationships', label: '人間関係', bottleColor: 'yellow' },
  { value: 'work-school', label: '仕事／学校', bottleColor: 'blue' },
  { value: 'other', label: 'その他', bottleColor: 'white' },
];

export default function GenreSettings({ selectedGenres, onToggleGenre }) {
  return (
    <section aria-labelledby="settings-genres-title">
      <div className="settings-page-heading">
        <h2 id="settings-genres-title">興味のあるジャンル</h2>
      </div>
      <p className="settings-description">砂浜に流れ着くボトルメッセージのジャンルを選択できます。</p>
      <fieldset className="settings-genres">
        <legend className="settings-visually-hidden">興味のあるジャンル</legend>
        {GENRES.map((genre) => (
          <label className="settings-genre-option" key={genre.value}>
            <span className="settings-genre-bottle">
              <BottleSvg
                color={genre.bottleColor}
                withMessage
                viewBox="750 230 600 1010"
                preserveAspectRatio="xMidYMid meet"
              />
            </span>
            <span>{genre.label}</span>
            <input
              type="checkbox"
              checked={selectedGenres.includes(genre.value)}
              onChange={() => onToggleGenre(genre.value)}
            />
          </label>
        ))}
      </fieldset>
    </section>
  );
}
