import { createApiClient } from '@/lib/api/types';

export const API_BASE_URL =
  process.env.NEXT_PUBLIC_API_URL || 'https://sports.peersglobal.com/api/v1';

export function getAuthToken(): string | null {
  if (typeof window === 'undefined') return null;
  return localStorage.getItem('ps_token');
}

export function setAuthToken(token: string | null) {
  if (typeof window === 'undefined') return;
  if (token) {
    localStorage.setItem('ps_token', token);
  } else {
    localStorage.removeItem('ps_token');
  }
}

export const api = createApiClient({
  baseUrl: API_BASE_URL,
  getToken: getAuthToken,
});
