'use client';

import { use, useEffect, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2 } from 'lucide-react';
import { api } from '@/lib/api/client';
import { GalaxyButton } from '@/components/galaxy-button';
import { ErrorRetry } from '@/components/ui/StateViews';
import type { Tournament } from '@/lib/api/types';

export default function TournamentRegisterPage({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = use(params);
  const router = useRouter();
  const [categoryId, setCategoryId] = useState<number | ''>('');
  const [participantName, setParticipantName] = useState('');
  const [partnerName, setPartnerName] = useState('');
  const [teamName, setTeamName] = useState('');
  const [rosterText, setRosterText] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [answers, setAnswers] = useState<Record<string, string>>({});
  const [proofUrl, setProofUrl] = useState('');
  const [doneMsg, setDoneMsg] = useState<string | null>(null);
  const [errMsg, setErrMsg] = useState<string | null>(null);
  const [submitting, setSubmitting] = useState(false);

  const meQuery = useQuery({
    queryKey: ['reg-me'],
    queryFn: () =>
      api.get<{ user: { name: string; email: string; phone?: string; profile_complete?: boolean } }>('/auth/me'),
    retry: false,
  });

  useEffect(() => {
    if (meQuery.isLoading) return;
    const returnUrl = `/tournaments/${slug}/register`;
    if (meQuery.isError || !meQuery.data?.user) {
      router.replace(`/sign-in?redirect=${encodeURIComponent(returnUrl)}`);
      return;
    }
    if (meQuery.data.user.profile_complete === false) {
      router.replace(`/profile?redirect=${encodeURIComponent(returnUrl)}`);
      return;
    }
    const u = meQuery.data.user;
    setParticipantName((prev) => prev || u.name || '');
    setEmail((prev) => prev || u.email || '');
    setPhone((prev) => prev || u.phone || '');
  }, [meQuery.isLoading, meQuery.isError, meQuery.data, router, slug]);

  const tQuery = useQuery({
    queryKey: ['reg-tournament', slug],
    queryFn: () =>
      api.get<{
        data: Tournament & {
          payment_method?: string;
          payment_notes?: string | null;
          registration_open?: boolean;
          accept_registrations?: boolean;
          custom_questions?: (string | { label: string; type: string; options?: string[]; required?: boolean })[] | null;
        };
      }>(`/tournaments/${slug}`),
  });

  if (tQuery.isLoading) return <div className="shell py-12"><div className="h-64 max-w-2xl animate-pulse rounded-2xl bg-slate-100" /></div>;
  if (tQuery.isError || !tQuery.data?.data) return <div className="shell max-w-2xl py-12"><ErrorRetry onRetry={() => tQuery.refetch()} /></div>;

  const tournament = tQuery.data.data;
  const categories = tournament.categories ?? [];
  const selectedCat = categories.find((c) => c.id === Number(categoryId)) ?? categories[0];
  const isFreeTournament = tournament.payment_method === 'free' || !selectedCat || Number(selectedCat.entry_fee) === 0;
  const isManual = !isFreeTournament;

  async function submit(e: React.FormEvent) {
    e.preventDefault();
    if (!selectedCat) return;
    setErrMsg(null);
    setDoneMsg(null);
    setSubmitting(true);

    try {
      const roster = rosterText
        .split('\n')
        .map((s) => s.trim())
        .filter(Boolean);

      const minSquad = (tournament as any).squad_size || 5;
      const maxSquad = Math.max(minSquad, 18);
      if (selectedCat.entry_type === 'team' && (roster.length < minSquad || roster.length > maxSquad)) {
        setErrMsg(`Team squad must have between ${minSquad} and ${maxSquad} players (you entered ${roster.length}).`);
        setSubmitting(false);
        return;
      }

      const res = await api.post<{
        data: { id: number; pass_code: string; status: string };
        requires_razorpay: boolean;
        is_manual_payment: boolean;
      }>(`/tournaments/${tournament.slug}/register`, {
        category_id: selectedCat.id,
        participant_name: participantName,
        partner_name: partnerName || undefined,
        team_name: teamName || undefined,
        roster: roster.length ? roster : undefined,
        email,
        phone,
        answers,
        payment_proof_url: proofUrl || undefined,
      });

      setDoneMsg(
        res.data.status === 'confirmed'
          ? `Registration confirmed! Your Pass Code is ${res.data.pass_code}.`
          : res.is_manual_payment
            ? `Registration submitted (Pass Code: ${res.data.pass_code}). Organiser will verify your payment.`
            : `Registration submitted (Pass Code: ${res.data.pass_code}). Pending organiser approval.`
      );
      setParticipantName('');
      setPartnerName('');
      setTeamName('');
      setRosterText('');
      setAnswers({});
      setProofUrl('');
    } catch (err: any) {
      setErrMsg(err?.message || 'Registration failed.');
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="bg-[#F8FAFC] min-h-screen py-10 px-4">
      <div className="mx-auto max-w-2xl space-y-6">
        <div>
          <Link href={`/tournaments/${slug}`} className="text-xs font-semibold text-[#1D4ED8] hover:underline">
            ← Back to {tournament.title}
          </Link>
          <h1 className="mt-2 text-2xl font-semibold text-[#0F172A] sm:text-3xl">
            Register for {tournament.title}
          </h1>
        </div>

        {meQuery.data?.user && meQuery.data.user.profile_complete === false && (
          <div className="rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            Complete your Athlete Profile (name, email, unique handle) before registering.{' '}
            <Link href={`/profile?redirect=${encodeURIComponent(`/tournaments/${slug}/register`)}`} className="font-semibold underline">
              Go to Profile →
            </Link>
          </div>
        )}

        {doneMsg ? (
          <div className="rounded-2xl border border-emerald-200 bg-emerald-50 p-6 space-y-4">
            <div className="flex items-start gap-3 text-emerald-900">
              <CheckCircle2 className="h-6 w-6 shrink-0 text-emerald-600" />
              <div>
                <h2 className="text-lg font-semibold">Registration Received</h2>
                <p className="mt-1 text-sm">{doneMsg}</p>
              </div>
            </div>
            <div className="flex flex-wrap gap-3">
              <GalaxyButton href={`/tournaments/${slug}`} variant="gradient" size="sm">
                Back to Tournament
              </GalaxyButton>
              <button
                type="button"
                onClick={() => setDoneMsg(null)}
                className="rounded-full border border-[#DDE3EE] bg-white px-4 py-2 text-xs font-semibold text-[#0F172A]"
              >
                Register Another Entry
              </button>
            </div>
          </div>
        ) : (
        <>
        {errMsg && (
          <div className="rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-[#E11D48]">
            {errMsg}
          </div>
        )}

        {!(tournament.registration_open ?? tournament.accept_registrations ?? true) ? (
          <div className="rounded-2xl border border-rose-200 bg-rose-50 p-6 text-center space-y-3">
            <h2 className="text-lg font-semibold text-[#0F172A]">Registrations Closed</h2>
            <p className="text-sm text-[#64748B]">
              This tournament is no longer accepting registrations.
            </p>
            <GalaxyButton href={`/tournaments/${slug}`} variant="gradient" size="sm">
              Back to Tournament
            </GalaxyButton>
          </div>
        ) : (
        <form onSubmit={submit} className="rounded-2xl border border-[#DDE3EE] bg-white p-6 sm:p-8 shadow-sm space-y-4">
          <div>
            <label htmlFor="reg-cat" className="block text-xs font-semibold text-[#0F172A]">
              Category <span className="text-[#E11D48]">*</span>
            </label>
            <select
              id="reg-cat"
              value={selectedCat?.id ?? ''}
              onChange={(e) => setCategoryId(Number(e.target.value))}
              className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm"
            >
              {categories.map((c) => (
                <option key={c.id} value={c.id}>
                  {c.name} ({c.entry_type} · {tournament.payment_method === 'free' || c.entry_fee === 0 ? 'Free' : `₹${c.entry_fee}`})
                </option>
              ))}
            </select>
          </div>

          <div>
            <label htmlFor="reg-name" className="block text-xs font-semibold text-[#0F172A]">
              Player / Captain Name <span className="text-[#E11D48]">*</span>
            </label>
            <input id="reg-name" autoComplete="name" required value={participantName} onChange={(e) => setParticipantName(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
          </div>

          {selectedCat?.entry_type === 'doubles' && (
            <div>
              <label htmlFor="reg-partner" className="block text-xs font-semibold text-[#0F172A]">
                Partner Name <span className="text-[#E11D48]">*</span>
              </label>
              <input id="reg-partner" autoComplete="off" required value={partnerName} onChange={(e) => setPartnerName(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
            </div>
          )}

          {selectedCat?.entry_type === 'team' && (
            <>
              <div>
                <label htmlFor="reg-team" className="block text-xs font-semibold text-[#0F172A]">
                  Team Name <span className="text-[#E11D48]">*</span>
                </label>
                <input id="reg-team" autoComplete="off" required value={teamName} onChange={(e) => setTeamName(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
              </div>
              <div>
                <div className="flex items-center justify-between">
                  <label htmlFor="reg-roster" className="block text-xs font-semibold text-[#0F172A]">
                    Squad Players (one name per line) <span className="text-[#E11D48]">*</span>
                  </label>
                  <span className="text-[11px] text-[#64748B]">
                    {rosterText.split('\n').map((s) => s.trim()).filter(Boolean).length} / {(tournament as any).squad_size || 5} required
                  </span>
                </div>
                <textarea id="reg-roster" autoComplete="off" rows={5} value={rosterText} onChange={(e) => setRosterText(e.target.value)} className="mt-1 w-full rounded-xl border border-[#8190A7] p-3 text-sm" />
              </div>
            </>
          )}

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <div>
              <label htmlFor="reg-email" className="block text-xs font-semibold text-[#0F172A]">
                Email <span className="text-[#E11D48]">*</span>
              </label>
              <input id="reg-email" autoComplete="email" required type="email" value={email} onChange={(e) => setEmail(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
            </div>
            <div>
              <label htmlFor="reg-phone" className="block text-xs font-semibold text-[#0F172A]">
                Phone <span className="text-[#E11D48]">*</span>
              </label>
              <input id="reg-phone" autoComplete="tel" required value={phone} onChange={(e) => setPhone(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
            </div>
          </div>

          {(tournament.custom_questions ?? []).map((rawQ, idx) => {
            const q = typeof rawQ === 'string' ? { label: rawQ, type: 'text', options: [], required: false } : rawQ;
            return (
              <div key={idx}>
                <label className="block text-xs font-semibold text-[#0F172A]">
                  {q.label} {q.required && <span className="text-[#E11D48]">*</span>}
                </label>
                {q.type === 'dropdown' ? (
                  <select
                    required={Boolean(q.required)}
                    value={answers[q.label] || ''}
                    onChange={(e) => setAnswers((prev) => ({ ...prev, [q.label]: e.target.value }))}
                    className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm"
                  >
                    <option value="">Select...</option>
                    {(q.options ?? []).map((opt) => (
                      <option key={opt} value={opt}>{opt}</option>
                    ))}
                  </select>
                ) : (
                  <input
                    required={Boolean(q.required)}
                    type={q.type === 'date_of_birth' || q.type === 'date' ? 'date' : q.type === 'number' ? 'number' : 'text'}
                    value={answers[q.label] || ''}
                    onChange={(e) => setAnswers((prev) => ({ ...prev, [q.label]: e.target.value }))}
                    className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm"
                  />
                )}
              </div>
            );
          })}

          {isManual && selectedCat && (
            <div className="rounded-xl border border-[#DDE3EE] bg-[#F8FAFC] p-4 space-y-3">
              <div className="text-xs font-semibold uppercase text-[#1D4ED8]">
                Payment Instructions ({tournament.payment_method?.replaceAll('_', ' ') || 'Organiser'})
              </div>
              <p className="text-xs text-[#64748B] whitespace-pre-line">
                {tournament.payment_notes || 'Pay the entry fee using the organiser payment details and enter your payment reference or proof URL below.'}
              </p>
              <div>
                <label htmlFor="reg-proof" className="block text-xs font-semibold text-[#0F172A]">
                  Payment Submitted Reference / Proof URL
                </label>
                <input
                  id="reg-proof"
                  value={proofUrl}
                  onChange={(e) => setProofUrl(e.target.value)}
                  placeholder="UTR / transaction reference or screenshot URL"
                  className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm"
                />
              </div>
            </div>
          )}

          <GalaxyButton type="submit" variant="gradient" size="default" className="w-full" disabled={submitting}>
            {submitting
              ? 'Submitting...'
              : isFreeTournament
                ? 'Confirm Free Registration'
                : `Submit Registration (₹${selectedCat.entry_fee})`}
          </GalaxyButton>
        </form>
        )}
        </>
        )}
      </div>
    </div>
  );
}
