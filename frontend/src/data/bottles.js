// API連携前の表示用データ。色と装飾を同じボトルの情報として渡します。
export const SAMPLE_MESSAGE_TEXT = 'せっかくの三連休だったのに、ちょっとバイトしてスマホ見てたら終わってた。やりたいことあったはずなのに...。もったいことしちゃった。';
export const SAMPLE_MESSAGE_PREVIEW = `${SAMPLE_MESSAGE_TEXT.slice(0, 30).trim()}…`;

export const SAMPLE_BOTTLES = {
  pink: { color: 'pink', ribbonColor: 'red' },
  white: { color: 'white', ribbonColor: null },
  yellow: { color: 'yellow', ribbonColor: null },
  blue: { color: 'blue', ribbonColor: 'blue' },
};
