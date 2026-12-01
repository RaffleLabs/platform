import { useState } from 'react';
import { symbolArt } from '../art/symbols';

/**
 * A symbol: the illustrated picture from the asset folder, or an operator's own image.
 * If the picture cannot be loaded the symbol falls back to its code-drawn version, so a missing
 * file or a blocked request never leaves a blank where a result should be.
 */
export function Sym({
  id,
  base,
  imageUrl,
  label,
  hidden,
}: {
  id: string;
  base: string;
  imageUrl?: string;
  label?: string;
  hidden?: boolean;
}) {
  const art = symbolArt(id);
  const [failed, setFailed] = useState(false);
  const name = label ?? art.label;
  if (failed) {
    const a11y = hidden ? { 'aria-hidden': true } : { role: 'img', 'aria-label': name };
    return (
      <svg className="iw-sym" viewBox="0 0 100 100" {...a11y} dangerouslySetInnerHTML={{ __html: art.svg }} />
    );
  }
  return (
    <img
      className="iw-sym"
      data-own={imageUrl ? 1 : undefined}
      src={imageUrl ?? `${base}symbols/${id}.webp`}
      alt={hidden ? '' : name}
      aria-hidden={hidden || undefined}
      draggable={false}
      decoding="async"
      onError={() => setFailed(true)}
    />
  );
}

const icons = {
  trophy:
    'M7 4h10v3a5 5 0 0 1-4 4.9V15h3v3H8v-3h3v-3.1A5 5 0 0 1 7 7V4Zm-4 1h3v2a6 6 0 0 0 .3 1.9A3.5 3.5 0 0 1 3 5.5V5Zm15 0h3v.5a3.5 3.5 0 0 1-3.3 3.4A6 6 0 0 0 18 7V5ZM7 20h10v1H7v-1Z',
  miss: 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18Zm0 2a7 7 0 1 1 0 14 7 7 0 0 1 0-14Zm-4 6h8v2H8v-2Z',
  soundOn:
    'M4 9v6h4l5 4V5L8 9H4Zm11.5 3a4 4 0 0 0-2-3.5v7a4 4 0 0 0 2-3.5Zm-2-8.3v2.1a7 7 0 0 1 0 12.4v2.1a9 9 0 0 0 0-16.6Z',
  soundOff:
    'M4 9v6h4l5 4V5L8 9H4Zm17.3-.3-1.4-1.4L17 10.2l-2.9-2.9-1.4 1.4 2.9 2.9-2.9 2.9 1.4 1.4 2.9-2.9 2.9 2.9 1.4-1.4-2.9-2.9 2.9-2.9Z',
} as const;

export function Icon({ name }: { name: keyof typeof icons }) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" fill="currentColor">
      <path d={icons[name]} />
    </svg>
  );
}
