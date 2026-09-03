import React from 'react';

function CargoIcon({ size = 40 }) {
  return (
    <svg width={size} height={size} viewBox="0 0 56 56" fill="none" xmlns="http://www.w3.org/2000/svg">
      <rect width="56" height="56" rx="14" fill="#0B1A2E" />
      {/* White C arc opening to the right */}
      <path d="M 20 17 A 11 11 0 1 0 20 39" stroke="white" strokeWidth="7" strokeLinecap="round" fill="none" />
      {/* Blue right-pointing arrow inside C */}
      <path d="M 32 22 L 44 28 L 32 34 Z" fill="#00B4D8" />
    </svg>
  );
}

export default function CargoBrandLogo({ size = 'md', theme = 'dark' }) {
  const iconSize   = size === 'lg' ? 52 : size === 'sm' ? 30 : 40;
  const cargoSize  = size === 'lg' ? '1.5rem' : size === 'sm' ? '0.85rem' : '1.1rem';
  const bookingSize= size === 'lg' ? '0.72rem' : size === 'sm' ? '0.5rem' : '0.62rem';
  const cargoColor = theme === 'dark' ? '#ffffff' : '#0B1A2E';

  return (
    <div style={{ display: 'flex', alignItems: 'center', gap: '0.55rem' }}>
      <CargoIcon size={iconSize} />
      <div style={{ lineHeight: 1.15 }}>
        <div style={{ fontWeight: 800, fontSize: cargoSize, color: cargoColor, letterSpacing: '0.06em' }}>
          CARGO
        </div>
        <div style={{ fontWeight: 700, fontSize: bookingSize, color: '#00B4D8', letterSpacing: '0.2em' }}>
          BOOKING
        </div>
      </div>
    </div>
  );
}
