'use client';

import { useEffect, useRef, useState } from 'react';
import Script from 'next/script';
import { useRouter } from 'next/navigation';
import { useQueryClient } from '@tanstack/react-query';
import { api, setAuthToken } from '@/lib/api/client';

interface GoogleSignInButtonProps {
  redirectTo: string;
  onError: (msg: string) => void;
}

declare global {
  interface Window {
    google?: {
      accounts?: {
        id?: {
          initialize: (cfg: {
            client_id: string;
            callback: (res: { credential?: string }) => void;
            auto_select?: boolean;
          }) => void;
          renderButton: (el: HTMLElement, opts: Record<string, unknown>) => void;
          prompt: () => void;
        };
      };
    };
  }
}

/** Real Google Identity Services button so any Chrome user can sign in with 1 click. */
export function GoogleSignInButton({ redirectTo, onError }: GoogleSignInButtonProps) {
  const clientId = process.env.NEXT_PUBLIC_GOOGLE_CLIENT_ID;
  const btnRef = useRef<HTMLDivElement | null>(null);
  const router = useRouter();
  const qc = useQueryClient();
  const [scriptLoaded, setScriptLoaded] = useState(false);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!clientId || !btnRef.current) return;
    const gsi = window.google?.accounts?.id;
    if (!gsi) return;

    gsi.initialize({
      client_id: clientId,
      auto_select: false,
      callback: async (response) => {
        if (!response?.credential) {
          onError('Google sign-in did not return a credential.');
          return;
        }
        setBusy(true);
        try {
          const res = await api.post<{ token: string }>('/auth/google', {
            id_token: response.credential,
            device_name: 'peers-sports-web',
          });
          setAuthToken(res.token);
          qc.invalidateQueries({ queryKey: ['auth-me'] });
          router.push(redirectTo);
        } catch (e: any) {
          onError(e?.message || 'Google sign-in failed.');
        } finally {
          setBusy(false);
        }
      },
    });

    btnRef.current.innerHTML = '';
    gsi.renderButton(btnRef.current, {
      theme: 'outline',
      size: 'large',
      shape: 'pill',
      width: btnRef.current.offsetWidth || 340,
      text: 'continue_with',
    });
  }, [clientId, scriptLoaded, redirectTo, onError, qc, router]);

  if (!clientId) {
    return (
      <p className="text-center text-xs text-[#64748B]">
        Google Sign-In is not configured yet (`NEXT_PUBLIC_GOOGLE_CLIENT_ID`).
      </p>
    );
  }

  return (
    <div className="space-y-2">
      <Script
        src="https://accounts.google.com/gsi/client"
        strategy="afterInteractive"
        onLoad={() => setScriptLoaded(true)}
      />
      <div ref={btnRef} className="flex justify-center min-h-[44px]" />
      {busy && <p className="text-center text-xs text-[#64748B]">Signing in with Google...</p>}
    </div>
  );
}
