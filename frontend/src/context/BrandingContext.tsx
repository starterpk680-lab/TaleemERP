import React, { createContext, useContext, useEffect } from 'react';
import { useQuery } from '@tanstack/react-query';
import { apiClient } from '../api/client';

export interface PlatformBranding {
  platform_name: string;
  tagline: string;
  logo_url: string | null;
  logo_version: number;
  favicon_url: string | null;
  favicon_version: number;
  primary_color: string;
  secondary_color: string;
  appearance_settings: AppearanceSettings;
}

export interface AppearanceSettings {
  body_font: string;
  heading_font: string;
  base_font_size: number;
  heading_weight: number;
  line_height: number;
}

export const DEFAULT_APPEARANCE: AppearanceSettings = {
  body_font: 'Inter',
  heading_font: 'Inter',
  base_font_size: 14,
  heading_weight: 700,
  line_height: 1.5,
};

const DEFAULT_BRANDING: PlatformBranding = {
  platform_name: 'TaleemERP',
  tagline: 'Complete School & Academy Management ERP',
  logo_url: null,
  logo_version: 1,
  favicon_url: null,
  favicon_version: 1,
  primary_color: '#2563EB',
  secondary_color: '#6D28D9',
  appearance_settings: DEFAULT_APPEARANCE,
};

const BrandingContext = createContext<{
  branding: PlatformBranding;
  isLoading: boolean;
}>({
  branding: DEFAULT_BRANDING,
  isLoading: false,
});

export const BrandingProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
  const { data, isLoading } = useQuery({
    queryKey: ['public-branding'],
    queryFn: async () => {
      const res = await apiClient.get<{ data: PlatformBranding }>('/public/branding');
      return res.data.data;
    },
    staleTime: 5 * 60 * 1000,
    retry: 1,
  });

  const branding = data ?? DEFAULT_BRANDING;

  useEffect(() => {
    document.title = branding.platform_name;

    const appearance = { ...DEFAULT_APPEARANCE, ...branding.appearance_settings };
    const fontStack = (font: string) => font === 'system-ui' ? 'system-ui, -apple-system, BlinkMacSystemFont, sans-serif' : `'${font}', system-ui, sans-serif`;
    document.documentElement.style.setProperty('--font-sans', fontStack(appearance.body_font));
    document.documentElement.style.setProperty('--font-display', fontStack(appearance.heading_font));
    document.documentElement.style.setProperty('--app-base-font-size', `${appearance.base_font_size}px`);
    document.documentElement.style.setProperty('--app-heading-weight', String(appearance.heading_weight));
    document.documentElement.style.setProperty('--app-line-height', String(appearance.line_height));

    if (branding.favicon_url) {
      let link = document.querySelector<HTMLLinkElement>("link[rel~='icon']");
      if (!link) {
        link = document.createElement('link');
        link.rel = 'icon';
        document.head.appendChild(link);
      }
      link.href = branding.favicon_url;
    }
  }, [branding]);

  return (
    <BrandingContext.Provider value={{ branding, isLoading }}>
      {children}
    </BrandingContext.Provider>
  );
};

export const useBranding = () => useContext(BrandingContext);
