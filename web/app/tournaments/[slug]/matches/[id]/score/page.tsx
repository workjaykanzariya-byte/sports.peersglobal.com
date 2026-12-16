'use client';

import { use, useState } from 'react';
import Link from 'next/link';
import { useQuery } from '@tanstack/react-query';
import { ArrowLeft, RotateCcw } from 'lucide-react';
import { api } from '@/lib/api/client';
import { RequireAuth } from '@/components/site/RequireAuth';
import { GalaxyButton } from '@/components/galaxy-button';
import { ErrorRetry } from '@/components/ui/StateViews';

function ScorerInner({ slug, id }: { slug: string; id: string }) {
  const [overs, setOvers] = useState(10);
  const [tossWinner, setTossWinner] = useState<'a' | 'b'>('a');
  const [tossDecision, setTossDecision] = useState<'bat' | 'bowl'>('bat');
  const [err, setErr] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const [newBatterName, setNewBatterName] = useState('');
  const [newBowlerName, setNewBowlerName] = useState('');
  const [wicketKind, setWicketKind] = useState('bowled');
  const [fielderName, setFielderName] = useState('');

  const matchQuery = useQuery({
    queryKey: ['scorer-match', id],
    queryFn: () => api.get<{ data: any }>(`/matches/${id}`),
  });

  if (matchQuery.isLoading) {
    return <div className="shell py-12"><div className="h-64 animate-pulse rounded-2xl bg-slate-100" /></div>;
  }
  if (matchQuery.isError || !matchQuery.data?.data) {
    return <div className="shell py-12"><ErrorRetry onRetry={() => matchQuery.refetch()} /></div>;
  }

  const m = matchQuery.data.data;
  const sport = String(m.sport || 'cricket').toLowerCase();
  const st = m.state ?? m.score_payload ?? {};
  const rev = Number(m.revision ?? 1);

  async function runAction(fn: () => Promise<any>) {
    setErr(null);
    setBusy(true);
    try {
      await fn();
      await matchQuery.refetch();
    } catch (e: any) {
      setErr(e?.message || 'Scoring action failed.');
      await matchQuery.refetch();
    } finally {
      setBusy(false);
    }
  }

  async function sendEvent(type: string, payload: Record<string, any>) {
    await runAction(() =>
      api.post(`/matches/${id}/events`, {
        type,
        payload,
        revision: rev,
        client_mutation_id: `web_${Date.now()}_${Math.random().toString(36).slice(2, 8)}`,
      })
    );
  }

  const inn = sport === 'cricket' && Array.isArray(st.innings) ? st.innings[st.current_innings ?? 0] : null;

  return (
    <div className="bg-[#F8FAFC] min-h-screen py-8 px-4">
      <div className="mx-auto max-w-3xl space-y-5">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <Link href={`/tournaments/${slug}/matches/${id}`} className="inline-flex items-center gap-1.5 text-xs font-semibold text-[#1D4ED8] hover:underline">
            <ArrowLeft className="h-3.5 w-3.5" /> Public Match Page
          </Link>
          <span className="rounded-full bg-[#0F172A] px-3 py-1 text-xs font-semibold text-white uppercase">
            {sport} · rev {rev} · {m.status}
          </span>
        </div>

        <div className="rounded-2xl border border-[#DDE3EE] bg-white p-5 shadow-sm flex items-center justify-between">
          <div>
            <div className="text-sm font-semibold text-[#0F172A]">{m.participant_a_name}</div>
            <div className="text-2xl font-bold text-[#1D4ED8]">{m.score_a ?? '0'}</div>
          </div>
          <div className="text-xs text-[#64748B] font-semibold uppercase">vs</div>
          <div className="text-right">
            <div className="text-sm font-semibold text-[#0F172A]">{m.participant_b_name}</div>
            <div className="text-2xl font-bold text-[#1D4ED8]">{m.score_b ?? '0'}</div>
          </div>
        </div>

        {err && (
          <div className="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-[#E11D48]">
            {err}
          </div>
        )}

        {m.status === 'scheduled' && (
          <div className="rounded-2xl border border-[#DDE3EE] bg-white p-6 space-y-4">
            <h2 className="text-lg font-semibold text-[#0F172A]">Start Match Setup</h2>
            {sport === 'cricket' && (
              <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div>
                  <label className="block text-xs font-semibold">Overs per Innings</label>
                  <input type="number" min={1} max={50} value={overs} onChange={(e) => setOvers(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                </div>
                <div>
                  <label className="block text-xs font-semibold">Toss Winner</label>
                  <select value={tossWinner} onChange={(e) => setTossWinner(e.target.value as 'a' | 'b')} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                    <option value="a">{m.participant_a_name}</option>
                    <option value="b">{m.participant_b_name}</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs font-semibold">Decision</label>
                  <select value={tossDecision} onChange={(e) => setTossDecision(e.target.value as 'bat' | 'bowl')} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                    <option value="bat">Bat first</option>
                    <option value="bowl">Bowl first</option>
                  </select>
                </div>
              </div>
            )}
            <GalaxyButton
              type="button"
              variant="gradient"
              size="sm"
              disabled={busy}
              onClick={() => runAction(() => api.post(`/matches/${id}/start`, { overs, toss_winner: tossWinner, toss_decision: tossDecision }))}
            >
              Start Match Live
            </GalaxyButton>
          </div>
        )}

        {m.status === 'live' && sport === 'cricket' && (
          <div className="rounded-2xl border border-[#DDE3EE] bg-white p-6 space-y-5">
            {inn && (
              <div className="flex flex-wrap items-center justify-between gap-2 text-xs text-[#64748B] border-b border-[#E2E8F0] pb-3">
                <span>
                  Batting: <strong className="text-[#0F172A]">{inn.batting_team}</strong>
                  {st.free_hit && <span className="ml-2 rounded bg-amber-100 px-2 py-0.5 font-bold text-amber-800">FREE HIT</span>}
                </span>
                <span>This over: {(inn.this_over ?? []).join(' · ') || '—'}</span>
              </div>
            )}

            <div className="grid grid-cols-3 sm:grid-cols-6 gap-2.5">
              {[0, 1, 2, 3, 4, 6].map((r) => (
                <button
                  key={r}
                  type="button"
                  disabled={busy}
                  onClick={() => sendEvent('ball', { runs_off_bat: r, extras: { type: 'none', runs: 0 } })}
                  className="h-14 rounded-xl border border-[#DDE3EE] bg-[#F8FAFC] text-lg font-bold text-[#0F172A] hover:bg-[#E2E8F0] active:scale-95"
                >
                  {r}
                </button>
              ))}
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
              <button type="button" disabled={busy} onClick={() => sendEvent('ball', { runs_off_bat: 0, extras: { type: 'wide', runs: 1 } })} className="h-12 rounded-xl border border-amber-200 bg-amber-50 text-xs font-bold text-amber-900">Wide</button>
              <button type="button" disabled={busy} onClick={() => sendEvent('ball', { runs_off_bat: 0, extras: { type: 'no_ball', runs: 1 } })} className="h-12 rounded-xl border border-amber-200 bg-amber-50 text-xs font-bold text-amber-900">No Ball</button>
              <button type="button" disabled={busy} onClick={() => sendEvent('ball', { runs_off_bat: 0, extras: { type: 'bye', runs: 1 } })} className="h-12 rounded-xl border border-[#DDE3EE] bg-white text-xs font-bold text-[#0F172A]">Bye (1)</button>
              <button type="button" disabled={busy} onClick={() => sendEvent('ball', { runs_off_bat: 0, extras: { type: 'leg_bye', runs: 1 } })} className="h-12 rounded-xl border border-[#DDE3EE] bg-white text-xs font-bold text-[#0F172A]">Leg Bye (1)</button>
            </div>

            <div className="flex flex-wrap items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 p-3">
              <select value={wicketKind} onChange={(e) => setWicketKind(e.target.value)} className="h-10 rounded-lg border border-[#8190A7] bg-white px-2 text-xs">
                <option value="bowled">Bowled</option>
                <option value="caught">Caught</option>
                <option value="lbw">LBW</option>
                <option value="run_out">Run Out</option>
                <option value="stumped">Stumped</option>
              </select>
              <input placeholder="Fielder name (optional)" value={fielderName} onChange={(e) => setFielderName(e.target.value)} className="h-10 flex-1 rounded-lg border border-[#8190A7] bg-white px-2.5 text-xs" />
              <button
                type="button"
                disabled={busy}
                onClick={() => sendEvent('ball', { runs_off_bat: 0, extras: { type: 'none', runs: 0 }, wicket: { kind: wicketKind, fielder_name: fielderName || undefined } })}
                className="h-10 rounded-lg bg-[#E11D48] px-4 text-xs font-bold text-white"
              >
                Wicket!
              </button>
            </div>

            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
              <div className="flex gap-2">
                <input placeholder="Next batter name" value={newBatterName} onChange={(e) => setNewBatterName(e.target.value)} className="h-10 flex-1 rounded-lg border border-[#8190A7] px-2.5 text-xs" />
                <button type="button" onClick={() => { if (!newBatterName.trim()) return; sendEvent('new_batter', { name: newBatterName.trim() }); setNewBatterName(''); }} className="rounded-lg bg-[#0F172A] px-3 text-xs font-semibold text-white">Set Batter</button>
              </div>
              <div className="flex gap-2">
                <input placeholder="Next bowler name" value={newBowlerName} onChange={(e) => setNewBowlerName(e.target.value)} className="h-10 flex-1 rounded-lg border border-[#8190A7] px-2.5 text-xs" />
                <button type="button" onClick={() => { if (!newBowlerName.trim()) return; sendEvent('new_bowler', { name: newBowlerName.trim() }); setNewBowlerName(''); }} className="rounded-lg bg-[#0F172A] px-3 text-xs font-semibold text-white">Set Bowler</button>
              </div>
            </div>

            <div className="flex flex-wrap gap-2 pt-2 border-t border-[#E2E8F0]">
              <button type="button" disabled={busy} onClick={() => sendEvent('swap_strike', {})} className="rounded-full border border-[#DDE3EE] px-4 py-2 text-xs font-semibold">Swap Strike</button>
              <button type="button" disabled={busy} onClick={() => runAction(() => api.post(`/matches/${id}/undo`, {}))} className="inline-flex items-center gap-1 rounded-full border border-[#DDE3EE] px-4 py-2 text-xs font-semibold"><RotateCcw className="h-3.5 w-3.5" /> Undo</button>
              <button type="button" disabled={busy} onClick={() => sendEvent('end_innings', { reason: 'declared' })} className="rounded-full border border-amber-300 px-4 py-2 text-xs font-semibold text-amber-900">End Innings</button>
              <button type="button" disabled={busy} onClick={() => runAction(() => api.post(`/matches/${id}/finish`, {}))} className="rounded-full bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white">Finish Match</button>
            </div>
          </div>
        )}

        {m.status === 'live' && sport !== 'cricket' && (
          <div className="rounded-2xl border border-[#DDE3EE] bg-white p-6 space-y-4">
            <div className="grid grid-cols-2 gap-3">
              {sport === 'football' ? (
                <>
                  <button type="button" disabled={busy} onClick={() => sendEvent('goal', { team: 'a' })} className="h-14 rounded-xl bg-[#1D4ED8] text-sm font-bold text-white">+ Goal {m.participant_a_name}</button>
                  <button type="button" disabled={busy} onClick={() => sendEvent('goal', { team: 'b' })} className="h-14 rounded-xl bg-[#0F172A] text-sm font-bold text-white">+ Goal {m.participant_b_name}</button>
                </>
              ) : sport === 'basketball' ? (
                <>
                  <div className="space-y-2">
                    {[1, 2, 3].map((v) => (
                      <button key={v} type="button" disabled={busy} onClick={() => sendEvent('points', { team: 'a', value: v })} className="w-full h-11 rounded-xl bg-[#1D4ED8] text-xs font-bold text-white">+{v} {m.participant_a_name}</button>
                    ))}
                  </div>
                  <div className="space-y-2">
                    {[1, 2, 3].map((v) => (
                      <button key={v} type="button" disabled={busy} onClick={() => sendEvent('points', { team: 'b', value: v })} className="w-full h-11 rounded-xl bg-[#0F172A] text-xs font-bold text-white">+{v} {m.participant_b_name}</button>
                    ))}
                  </div>
                </>
              ) : sport === 'chess' ? (
                <>
                  <button type="button" disabled={busy} onClick={() => sendEvent('result', { result: '1-0' })} className="h-12 rounded-xl bg-[#1D4ED8] text-xs font-bold text-white">1 - 0 ({m.participant_a_name})</button>
                  <button type="button" disabled={busy} onClick={() => sendEvent('result', { result: '0-1' })} className="h-12 rounded-xl bg-[#0F172A] text-xs font-bold text-white">0 - 1 ({m.participant_b_name})</button>
                </>
              ) : (
                <>
                  <button type="button" disabled={busy} onClick={() => sendEvent('point', { side: 'a' })} className="h-14 rounded-xl bg-[#1D4ED8] text-sm font-bold text-white">+1 Point {m.participant_a_name}</button>
                  <button type="button" disabled={busy} onClick={() => sendEvent('point', { side: 'b' })} className="h-14 rounded-xl bg-[#0F172A] text-sm font-bold text-white">+1 Point {m.participant_b_name}</button>
                </>
              )}
            </div>
            <div className="flex flex-wrap gap-2 pt-2 border-t border-[#E2E8F0]">
              <button type="button" disabled={busy} onClick={() => runAction(() => api.post(`/matches/${id}/undo`, {}))} className="inline-flex items-center gap-1 rounded-full border border-[#DDE3EE] px-4 py-2 text-xs font-semibold"><RotateCcw className="h-3.5 w-3.5" /> Undo</button>
              <button type="button" disabled={busy} onClick={() => runAction(() => api.post(`/matches/${id}/finish`, {}))} className="rounded-full bg-[#1D4ED8] px-4 py-2 text-xs font-semibold text-white">Finish Match</button>
            </div>
          </div>
        )}
      </div>
    </div>
  );
}

export default function MatchScorerPage({ params }: { params: Promise<{ slug: string; id: string }> }) {
  const { slug, id } = use(params);
  return (
    <RequireAuth>
      <ScorerInner slug={slug} id={id} />
    </RequireAuth>
  );
}
