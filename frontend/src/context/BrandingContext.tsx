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
}

const DEFAULT_BRANDING: PlatformBranding = {
  platform_name: 'TaleemERP',
  tagline: 'Complete School & Academy Management ERP',
  logo_url: null,
  logo_version: 1,
  favicon_url: null,
  favicon_version: 1,
  primary_color: '#2563EB',
  secondary_color: '#6D28D9',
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

    if (branding.favicon_url) {
      let link = document.querySelector<HTMLLinkElement>("link[rel~='icon']");
      if (!link) {
        link = document.createElement('link');
        link.rel = 'icon';
        document.head.appendChild(link);
      }
      link.href = branding.favicon_url;
    }
  }, [branding.platform_name, branding.favicon_url]);

  return (
    <BrandingContext.Provider value={{ branding, isLoading }}>
      {children}
    </BrandingContext.Provider>
  );
};

export const useBranding = () => useContext(BrandingContext);
