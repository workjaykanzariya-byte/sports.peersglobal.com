'use client';

import { use, useEffect, useState } from 'react';
import Link from 'next/link';
import { useQuery } from '@tanstack/react-query';
import { Radio, ArrowLeft } from 'lucide-react';
import { api, API_BASE_URL } from '@/lib/api/client';
import { GalaxyButton } from '@/components/galaxy-button';
import { ErrorRetry } from '@/components/ui/StateViews';

const TABS = ['Summary', 'Scorecard', 'Commentary', 'Squads'] as const;

export default function MatchDetailPage({ params }: { params: Promise<{ slug: string; id: string }> }) {
  const { slug, id } = use(params);
  const [tab, setTab] = useState<(typeof TABS)[number]>('Scorecard');
  const [lastUpdated, setLastUpdated] = useState<string>('');

  const matchQuery = useQuery({
    queryKey: ['match-detail', id],
    queryFn: () => api.get<{ data: any }>(`/matches/${id}`),
    refetchInterval: 3000,
  });

  const eventsQuery = useQuery({
    queryKey: ['match-events', id],
    queryFn: () => api.get<{ events: any[] }>(`/matches/${id}/events`),
    refetchInterval: 3000,
  });

  useEffect(() => {
    const es = new EventSource(`${API_BASE_URL}/matches/${id}/stream`);
    es.addEventListener('match.updated', () => {
      setLastUpdated(new Date().toLocaleTimeString());
      matchQuery.refetch();
      eventsQuery.refetch();
    });
    return () => es.close();
  }, [id]);

  if (matchQuery.isLoading) {
    return <div className="shell py-12"><div className="h-64 animate-pulse rounded-2xl bg-slate-100" /></div>;
  }
  if (matchQuery.isError || !matchQuery.data?.data) {
    return <div className="shell py-12"><ErrorRetry message="Could not load match." onRetry={() => matchQuery.refetch()} /></div>;
  }

  const m = matchQuery.data.data;
  const st = m.state ?? m.score_payload ?? {};
  const sport = String(m.sport || 'cricket').toLowerCase();
  const events = eventsQuery.data?.events ?? [];
  const teams = m.teams ?? [];

  return (
    <div className="bg-[#F8FAFC] min-h-screen pb-14">
      <section className="bg-[#050B17] py-10 text-white">
        <div className="shell space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <Link href={`/tournaments/${slug}`} className="inline-flex items-center gap-1.5 text-xs font-semibold text-[#38BDF8] hover:underline">
              <ArrowLeft className="h-3.5 w-3.5" /> Back to Tournament
            </Link>
            <div className="flex items-center gap-2">
              {m.status === 'live' && (
                <span className="inline-flex items-center gap-1.5 rounded-full bg-rose-500/20 px-3 py-1 text-xs font-semibold text-rose-300">
                  <Radio className="h-3.5 w-3.5 animate-pulse" /> LIVE
                </span>
              )}
              <span className="rounded-full bg-white/10 px-3 py-1 text-xs uppercase text-[#CBD5E1]">{sport}</span>
              {lastUpdated && <span className="text-[11px] text-[#94A3B8]">Updated {lastUpdated}</span>}
              <GalaxyButton href={`/tournaments/${slug}/matches/${id}/score`} variant="gradient" size="sm">
                Scorer Console
              </GalaxyButton>
            </div>
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3 items-center rounded-2xl border border-white/10 bg-white/5 p-5">
            <div>
              <div className="text-lg font-semibold">{m.participant_a_name}</div>
              <div className="mt-1 text-2xl font-bold text-[#38BDF8]">{m.score_a ?? '0'}</div>
            </div>
            <div className="text-center text-xs text-[#94A3B8] space-y-1">
              <div className="uppercase font-semibold">{m.round_name || 'Match'}</div>
              <div>{m.court_name || ''}</div>
              <div className="text-white font-semibold uppercase">{m.status}</div>
              {st.result_text && <div className="text-emerald-300 font-semibold">{st.result_text}</div>}
              {!st.result_text && m.winner_name && <div className="text-emerald-300 font-semibold">Winner: {m.winner_name}</div>}
            </div>
            <div className="sm:text-right">
              <div className="text-lg font-semibold">{m.participant_b_name}</div>
              <div className="mt-1 text-2xl font-bold text-[#38BDF8]">{m.score_b ?? '0'}</div>
            </div>
          </div>
        </div>
      </section>

      <div className="shell mt-6 space-y-6">
        <div className="flex flex-wrap gap-2 border-b border-[#E2E8F0] pb-3">
          {TABS.map((t) => (
            <button
              key={t}
              type="button"
              onClick={() => setTab(t)}
              className={`rounded-full px-4 py-1.5 text-xs font-semibold ${
                tab === t ? 'bg-[#0F172A] text-white' : 'bg-white border border-[#DDE3EE] text-[#64748B]'
              }`}
            >
              {t}
            </button>
          ))}
        </div>

        <div className="rounded-2xl border border-[#DDE3EE] bg-white p-6 shadow-sm">
          {tab === 'Summary' && (
            <div className="space-y-3 text-sm">
              <h2 className="text-lg font-semibold text-[#0F172A]">Match Summary</h2>
              <p className="text-[#64748B]">
                {m.participant_a_name} ({m.score_a ?? '0'}) vs {m.participant_b_name} ({m.score_b ?? '0'})
              </p>
              {st.target && <p className="font-medium text-[#1D4ED8]">Target: {st.target} runs</p>}
              {st.result_text && <p className="font-semibold text-emerald-700">{st.result_text}</p>}
            </div>
          )}

          {tab === 'Scorecard' && (
            <div className="space-y-6">
              {sport === 'cricket' && Array.isArray(st.innings) ? (
                st.innings.map((inn: any, idx: number) => (
                  <div key={idx} className="space-y-4 border-b border-[#E2E8F0] pb-6 last:border-b-0">
                    <div className="flex items-center justify-between">
                      <h3 className="text-base font-semibold text-[#0F172A]">
                        {inn.batting_team} — {inn.runs}/{inn.wickets} ({inn.overs_text} ov)
                      </h3>
                      <span className="text-xs text-[#64748B]">
                        Extras: {inn.extras?.total ?? 0} (b {inn.extras?.b ?? 0}, lb {inn.extras?.lb ?? 0}, w {inn.extras?.w ?? 0}, nb {inn.extras?.nb ?? 0})
                      </span>
                    </div>

                    <div className="overflow-x-auto">
                      <table className="w-full text-left text-xs">
                        <thead className="border-b border-[#E2E8F0] text-[#64748B]">
                          <tr>
                            <th className="py-2 pr-3">Batter</th>
                            <th className="py-2 pr-3">Dismissal</th>
                            <th className="py-2 px-2 text-right">R</th>
                            <th className="py-2 px-2 text-right">B</th>
                            <th className="py-2 px-2 text-right">4s</th>
                            <th className="py-2 px-2 text-right">6s</th>
                            <th className="py-2 pl-2 text-right">SR</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-[#F1F5F9]">
                          {Object.values(inn.batters ?? {}).map((b: any) => (
                            <tr key={b.id}>
                              <td className="py-2 pr-3 font-semibold text-[#0F172A]">
                                {b.name}{String(b.id) === String(inn.striker_id) ? ' *' : ''}
                              </td>
                              <td className="py-2 pr-3 text-[#64748B]">{b.how_out}</td>
                              <td className="py-2 px-2 text-right font-semibold">{b.runs}</td>
                              <td className="py-2 px-2 text-right">{b.balls}</td>
                              <td className="py-2 px-2 text-right">{b.fours}</td>
                              <td className="py-2 px-2 text-right">{b.sixes}</td>
                              <td className="py-2 pl-2 text-right">{b.strike_rate}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>

                    <div className="overflow-x-auto">
                      <table className="w-full text-left text-xs">
                        <thead className="border-b border-[#E2E8F0] text-[#64748B]">
                          <tr>
                            <th className="py-2 pr-3">Bowler</th>
                            <th className="py-2 px-2 text-right">O</th>
                            <th className="py-2 px-2 text-right">R</th>
                            <th className="py-2 px-2 text-right">W</th>
                            <th className="py-2 pl-2 text-right">Econ</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-[#F1F5F9]">
                          {Object.values(inn.bowlers ?? {}).map((bw: any) => (
                            <tr key={bw.id}>
                              <td className="py-2 pr-3 font-semibold text-[#0F172A]">{bw.name}</td>
                              <td className="py-2 px-2 text-right">{bw.overs}</td>
                              <td className="py-2 px-2 text-right">{bw.runs}</td>
                              <td className="py-2 px-2 text-right font-semibold">{bw.wickets}</td>
                              <td className="py-2 pl-2 text-right">{bw.economy}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>

                    {(inn.fall_of_wickets ?? []).length > 0 && (
                      <div className="text-xs text-[#64748B]">
                        <strong>Fall of Wickets:</strong>{' '}
                        {inn.fall_of_wickets.map((f: any) => `${f.wicket}-${f.runs} (${f.batter}, ${f.over} ov)`).join(', ')}
                      </div>
                    )}
                  </div>
                ))
              ) : (
                <div className="space-y-3 text-sm">
                  <h3 className="font-semibold text-[#0F172A]">Scorecard ({sport})</h3>
                  <pre className="rounded-xl bg-[#F8FAFC] p-4 text-xs overflow-x-auto border border-[#DDE3EE]">
                    {JSON.stringify(st, null, 2)}
                  </pre>
                </div>
              )}
            </div>
          )}

          {tab === 'Commentary' && (
            <div className="space-y-2 text-xs">
              <h2 className="text-base font-semibold text-[#0F172A]">Ball-by-Ball / Event Log</h2>
              {events.length === 0 ? (
                <p className="text-[#64748B]">No events recorded yet.</p>
              ) : (
                <ul className="divide-y divide-[#F1F5F9]">
                  {[...events].reverse().map((ev: any) => (
                    <li key={ev.id} className="py-2 flex items-center justify-between gap-3">
                      <span className="font-semibold text-[#0F172A]">#{ev.seq} · {ev.type}</span>
                      <span className="text-[#64748B] truncate max-w-lg">{JSON.stringify(ev.payload)}</span>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}

          {tab === 'Squads' && (
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              {teams.length === 0 ? (
                <p className="text-sm text-[#64748B]">No linked team squads found for this fixture.</p>
              ) : (
                teams.map((tm: any) => (
                  <div key={tm.id} className="rounded-xl border border-[#DDE3EE] p-4 space-y-2">
                    <div className="font-semibold text-[#0F172A]">{tm.name}</div>
                    <ul className="divide-y divide-[#F1F5F9] text-xs">
                      {(tm.team_players ?? []).map((tp: any) => (
                        <li key={tp.id} className="py-1 flex justify-between">
                          <span>{tp.jersey_no != null ? `#${tp.jersey_no} ` : ''}{tp.player?.full_name}</span>
                          <span className="text-[#64748B]">{tp.role || ''}</span>
                        </li>
                      ))}
                    </ul>
                  </div>
                ))
              )}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
