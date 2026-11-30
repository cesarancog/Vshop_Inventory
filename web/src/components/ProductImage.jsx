import { useState } from 'react';
import { cx } from './ui';

// Simple line drawings used until a product photo is uploaded.
const drawings = {
  device: (
    <>
      <rect x="36" y="30" width="28" height="54" rx="7" />
      <rect x="42" y="18" width="16" height="12" rx="2" />
      <rect x="46" y="10" width="8" height="8" rx="2" />
      <rect x="43" y="40" width="14" height="18" rx="2" />
      <circle cx="50" cy="69" r="4" />
    </>
  ),
  kit: (
    <>
      <rect x="18" y="38" width="64" height="46" rx="6" />
      <path d="M18 52h64" />
      <rect x="28" y="16" width="14" height="22" rx="4" />
      <rect x="52" y="24" width="20" height="14" rx="3" />
      <path d="M44 60h12" />
    </>
  ),
  pod: (
    <>
      <path d="M35 40h30v36a8 8 0 0 1-8 8H43a8 8 0 0 1-8-8z" />
      <path d="M40 40V26a6 6 0 0 1 6-6h8a6 6 0 0 1 6 6v14" />
      <path d="M35 60h30" />
      <circle cx="45" cy="72" r="2" />
      <circle cx="55" cy="72" r="2" />
    </>
  ),
  coil: (
    <>
      <rect x="34" y="20" width="32" height="10" rx="3" />
      <rect x="34" y="70" width="32" height="10" rx="3" />
      <path d="M38 30l24 8-24 8 24 8-24 8 24 8" />
      <path d="M50 10v10M50 80v10" />
    </>
  ),
  accessory: (
    <>
      <rect x="32" y="22" width="16" height="58" rx="5" />
      <rect x="36" y="15" width="8" height="7" rx="1" />
      <rect x="56" y="30" width="16" height="50" rx="5" />
      <rect x="60" y="23" width="8" height="7" rx="1" />
      <path d="M40 40v12M34 46h12M58 55h12" />
    </>
  ),
  other: (
    <>
      <path d="M50 16l30 16v36L50 84 20 68V32z" />
      <path d="M20 32l30 16 30-16M50 48v36" />
    </>
  ),
};

const kindFor = (category = '') => {
  const name = category.toLowerCase();
  if (name.includes('kit')) return 'kit';
  if (name.includes('pod') || name.includes('cartridge')) return 'pod';
  if (name.includes('coil')) return 'coil';
  if (name.includes('device')) return 'device';
  if (name.includes('accessor')) return 'accessory';
  return 'other';
};

export function ProductImage({ src, name, category, className }) {
  const [broken, setBroken] = useState(null);

  return (
    <div className={cx('flex items-center justify-center overflow-hidden bg-gradient-to-br from-raised to-canvas', className)}>
      {src && broken !== src ? (
        <img src={src} alt={name} loading="lazy" className="size-full object-contain" onError={() => setBroken(src)} />
      ) : (
        <svg viewBox="0 0 100 100" className="size-3/4 text-accent-soft/60" fill="none" stroke="currentColor" strokeWidth="2.5" strokeLinecap="round" strokeLinejoin="round" role="img" aria-label={`Illustration for ${name}`}>
          {drawings[kindFor(category)]}
        </svg>
      )}
    </div>
  );
}
