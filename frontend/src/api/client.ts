import axios from 'axios';

export const apiClient = axios.create({
  baseURL: import.meta.env.VITE_API_BASE_URL || '/api/v1',
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  },
});

apiClient.interceptors.request.use((config) => {
  const token = localStorage.getItem('erp_auth_token');
  const branchId = localStorage.getItem('erp_active_branch_id');

  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }
  if (branchId) {
    config.headers['X-Branch-Id'] = branchId;
  }

  return config;
});

apiClient.interceptors.response.use(
  (response) => response,
  (error) => {
    const code = error?.response?.data?.code;
    if (code === 'SUBSCRIPTION_READ_ONLY') {
      window.dispatchEvent(
        new CustomEvent('erp:subscription-readonly', {
          detail: error.response.data.message,
        }),
      );
    }
    return Promise.reject(error);
  },
);
