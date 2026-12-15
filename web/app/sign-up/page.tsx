'use client';

import { Suspense, useState } from 'react';
import Link from 'next/link';
import { useRouter, useSearchParams } from 'next/navigation';
import { useQueryClient } from '@tanstack/react-query';
import { api, setAuthToken } from '@/lib/api/client';
import { GalaxyButton } from '@/components/galaxy-button';
import { GoogleSignInButton } from '@/components/site/GoogleSignInButton';
import { PasswordInput } from '@/components/ui/PasswordInput';

function SignUpInner() {
  const router = useRouter();
  const params = useSearchParams();
  const qc = useQueryClient();
  const redirectTo = params.get('redirect') || '/profile';

  const [name, setName] = useState('');
  const [handle, setHandle] = useState('');
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [err, setErr] = useState<string | null>(null);

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    setErr(null);
    if (password.length < 8) return setErr('Password must be at least 8 characters.');
    if (password !== passwordConfirmation) return setErr('Passwords do not match.');
    try {
      const res = await api.post<{ token: string }>('/auth/register', {
        name,
        handle: handle || undefined,
        email,
        password,
        password_confirmation: passwordConfirmation,
      });
      setAuthToken(res.token);
      qc.invalidateQueries({ queryKey: ['auth-me'] });
      router.push(redirectTo);
    } catch (e: any) {
      setErr(e?.message || 'Registration failed');
    }
  }

  return (
    <div className="bg-[#F8FAFC] min-h-[80vh] py-12 px-4">
      <div className="mx-auto max-w-md rounded-2xl border border-[#DDE3EE] bg-white p-6 sm:p-8 shadow-sm space-y-5">
        <h1 className="text-2xl font-semibold text-[#0F172A]">Create your Peers Sports account</h1>
        {err && <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-[#E11D48]">{err}</div>}
        <form onSubmit={submit} className="space-y-4">
          <div>
            <label htmlFor="su-name" className="block text-xs font-semibold text-[#0F172A]">
              Full Name <span className="text-[#E11D48]">*</span>
            </label>
            <input id="su-name" required value={name} onChange={(e) => setName(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
          </div>
          <div>
            <label htmlFor="su-handle" className="block text-xs font-semibold text-[#0F172A]">
              Unique Handle (optional)
            </label>
            <input id="su-handle" value={handle} onChange={(e) => setHandle(e.target.value)} placeholder="e.g. aarav_mehta" className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
          </div>
          <div>
            <label htmlFor="su-email" className="block text-xs font-semibold text-[#0F172A]">
              Email <span className="text-[#E11D48]">*</span>
            </label>
            <input id="su-email" required type="email" value={email} onChange={(e) => setEmail(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
          </div>
          <div>
            <label htmlFor="su-pass" className="block text-xs font-semibold text-[#0F172A]">
              Password (min 8 chars) <span className="text-[#E11D48]">*</span>
            </label>
            <PasswordInput id="su-pass" required value={password} onChange={(e) => setPassword(e.target.value)} />
          </div>
          <div>
            <label htmlFor="su-pass2" className="block text-xs font-semibold text-[#0F172A]">
              Confirm Password <span className="text-[#E11D48]">*</span>
            </label>
            <PasswordInput id="su-pass2" required value={passwordConfirmation} onChange={(e) => setPasswordConfirmation(e.target.value)} />
          </div>
          <GalaxyButton type="submit" variant="gradient" size="default" className="w-full">
            Sign up
          </GalaxyButton>
        </form>
        <div className="border-t border-[#E2E8F0] pt-4">
          <GoogleSignInButton redirectTo={redirectTo} onError={setErr} />
        </div>
        <p className="text-xs text-[#64748B] text-center">
          Already have an account?{' '}
          <Link href={`/sign-in?redirect=${encodeURIComponent(redirectTo)}`} className="font-semibold text-[#1D4ED8]">
            Sign in
          </Link>
        </p>
      </div>
    </div>
  );
}

export default function SignUpPage() {
  return (
    <Suspense fallback={<div className="shell py-16 text-sm text-[#64748B]">Loading...</div>}>
      <SignUpInner />
    </Suspense>
  );
}
