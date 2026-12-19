/** URL helpers (kept explicit instead of generated route helpers). */
export const tenantUrl = (slug: string, path = '') => `/app/${slug}${path ? `/${path.replace(/^\//, '')}` : ''}`;
export const adminUrl = (path = '') => `/admin${path ? `/${path.replace(/^\//, '')}` : ''}`;
