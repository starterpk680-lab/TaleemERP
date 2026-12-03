import React from 'react';
import { GraduationCap } from 'lucide-react';
import { useBranding } from '../../context/BrandingContext';

interface BrandLogoProps {
  size?: 'sm' | 'md' | 'lg';
  showName?: boolean;
  darkSurface?: boolean;
  className?: string;
}

const SIZE_CLASSES = {
  sm: 'h-8 max-w-[140px]',
  md: 'h-10 max-w-[180px]',
  lg: 'h-12 max-w-[220px]',
};

export const BrandLogo: React.FC<BrandLogoProps> = ({
  size = 'md',
  showName = true,
  darkSurface = false,
  className = '',
}) => {
  const { branding } = useBranding();

  return (
    <div className={`inline-flex items-center gap-2.5 select-none ${className}`}>
      {branding.logo_url ? (
        <img
          src={branding.logo_url}
          alt={branding.platform_name}
          className={`${SIZE_CLASSES[size]} w-auto object-contain`}
        />
      ) : (
        <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-blue-600 via-violet-600 to-cyan-500 text-white shadow-sm">
          <GraduationCap className="h-5 w-5" />
        </div>
      )}

      {showName && (
        <span
          className={`font-display text-lg font-bold tracking-tight ${
            darkSurface ? 'text-white' : 'text-slate-900'
          }`}
        >
          {branding.platform_name}
        </span>
      )}
    </div>
  );
};
