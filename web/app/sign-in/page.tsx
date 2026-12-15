'use client';

import { Suspense, useState } from 'react';
import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';
import { useQueryClient } from '@tanstack/react-query';
import { api, setAuthToken } from '@/lib/api/client';
import { GalaxyButton } from '@/components/galaxy-button';
import { GoogleSignInButton } from '@/components/site/GoogleSignInButton';
import { PasswordInput } from '@/components/ui/PasswordInput';

function SignInInner() {
  const router = useRouter();
  const params = useSearchParams();
  const qc = useQueryClient();
  const redirectTo = params.get('redirect') || '/publish';

  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [err, setErr] = useState<string | null>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setErr(null);
    if (!email.trim()) return setErr('Email is required.');
    if (!password) return setErr('Password is required.');
    try {
      const res = await api.post<{ token: string }>('/auth/login', { email, password });
      setAuthToken(res.token);
      qc.invalidateQueries({ queryKey: ['auth-me'] });
      router.push(redirectTo);
    } catch (e: any) {
      setErr(e?.message || 'Invalid credentials');
    }
  }

  return (
    <div className="relative min-h-screen flex items-center justify-center overflow-hidden bg-[#060e1e] pt-24 pb-12 px-4">
      <video
        muted
        autoPlay
        loop
        playsInline
        preload="auto"
        poster="/hero/hero-poster.jpg"
        aria-hidden="true"
        className="pointer-events-none absolute inset-0 h-full w-full object-cover object-center"
      >
        <source src="/hero/hero.mp4" type="video/mp4" />
      </video>
      <div
        aria-hidden="true"
        className="pointer-events-none absolute inset-0"
        style={{
          background:
            'linear-gradient(180deg, rgba(6,14,30,0.55) 0%, rgba(6,14,30,0.72) 60%, #060e1e 100%)',
        }}
      />
      <div className="relative z-10 mx-auto w-full max-w-md rounded-2xl border border-white/20 bg-white/95 p-6 sm:p-8 shadow-2xl backdrop-blur-md space-y-5">
        <div>
          <h1 className="text-2xl font-semibold text-[#0F172A]">Sign in to Peers Sports</h1>
          <p className="mt-1 text-xs text-[#64748B]">You will be returned to {redirectTo} after signing in.</p>
        </div>

        {err && <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-[#E11D48]">{err}</div>}

        <form onSubmit={submit} className="space-y-4">
          <div>
            <label htmlFor="signin-email" className="block text-xs font-semibold text-[#0F172A]">
              Email <span className="text-[#E11D48]">*</span>
            </label>
            <input
              id="signin-email"
              required
              type="email"
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="you@example.com"
              className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm text-[#0F172A] focus:ring-2 focus:ring-[#1D4ED8]"
            />
          </div>

          <div>
            <div className="flex items-center justify-between">
              <label htmlFor="signin-password" className="block text-xs font-semibold text-[#0F172A]">
                Password <span className="text-[#E11D48]">*</span>
              </label>
              <Link href="/forgot-password" className="text-xs font-medium text-[#1D4ED8] hover:underline">
                Forgot password?
              </Link>
            </div>
            <PasswordInput
              id="signin-password"
              required
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="Enter your password"
            />
          </div>

          <GalaxyButton type="submit" variant="gradient" size="default" className="w-full">
            Sign in
          </GalaxyButton>
        </form>

        <div className="border-t border-[#E2E8F0] pt-4">
          <GoogleSignInButton redirectTo={redirectTo} onError={setErr} />
        </div>

        <p className="text-xs text-[#64748B] text-center">
          New here?{' '}
          <Link href={`/sign-up?redirect=${encodeURIComponent(redirectTo)}`} className="font-semibold text-[#1D4ED8]">
            Create an account
          </Link>
        </p>
      </div>
    </div>
  );
}

export default function SignInPage() {
  return (
    <Suspense fallback={<div className="shell py-16 text-sm text-[#64748B]">Loading...</div>}>
      <SignInInner />
    </Suspense>
  );
}
