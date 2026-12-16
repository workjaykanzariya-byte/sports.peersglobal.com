'use client';

import { use, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useQuery } from '@tanstack/react-query';
import { Calendar, MapPin, Share2, Users, Smartphone } from 'lucide-react';
import { api } from '@/lib/api/client';
import { GalaxyButton } from '@/components/galaxy-button';
import { EmptyState, ErrorRetry } from '@/components/ui/StateViews';
import type { Tournament } from '@/lib/api/types';

const TABS = [
  'Overview',
  'Teams or Players',
  'Events',
  'Draws',
  'Matches',
  'Standings',
  'Winners',
] as const;

export default function TournamentDetailPage({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = use(params);
  const router = useRouter();
  const [tab, setTab] = useState<(typeof TABS)[number]>('Overview');
  const [copied, setCopied] = useState(false);

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: ['tournament', slug],
    queryFn: () =>
      api.get<{
        data: Tournament & {
          fixtures?: any[];
          registrations?: any[];
          teams?: any[];
          my_role?: string | null;
          prize_pool?: string | null;
          whatsapp_url?: string | null;
          rulebook_url?: string | null;
          payment_method?: string;
          accept_registrations?: boolean;
          registration_open?: boolean;
        };
      }>(`/tournaments/${slug}`),
  });

  const tournament = data?.data;

  if (isLoading) return <div className="shell py-12"><div className="h-64 animate-pulse rounded-2xl bg-slate-100" /></div>;
  if (isError) return <div className="shell py-12"><ErrorRetry message="Could not load tournament." onRetry={() => refetch()} /></div>;
  if (!tournament) return <div className="shell py-12"><EmptyState title="Tournament not found" ctaLabel="Browse Tournaments" ctaHref="/tournaments" /></div>;

  const isStaff = Boolean(tournament.my_role && ['owner', 'admin', 'moderator', 'scorer'].includes(tournament.my_role));
  const isOwner = tournament.my_role === 'owner';
  const regOpen = tournament.registration_open ?? Boolean(tournament.accept_registrations);
  const completedMatches = (tournament.fixtures ?? []).filter((m) => m.status === 'completed');

  async function toggleRegs() {
    await api.post(`/tournaments/${slug}/toggle-registrations`);
    refetch();
  }

  async function deleteTournament() {
    if (!confirm(`Delete "${tournament?.title}"?`)) return;
    await api.del(`/tournaments/${slug}`);
    router.push('/publish');
  }

  return (
    <div className="bg-[#F8FAFC] min-h-screen pb-14">
      <section className="bg-[#050B17] py-12 text-white">
        <div className="shell grid grid-cols-1 gap-6 lg:grid-cols-12 lg:items-center">
          <div className="lg:col-span-8 space-y-3">
            <div className="flex flex-wrap items-center gap-2">
              {tournament.organisation && (
                <Link href={`/c/${tournament.organisation.slug}`} className="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold text-[#38BDF8] hover:bg-white/20">
                  {tournament.organisation.name}
                </Link>
              )}
              <span
                className={`rounded-full px-3 py-1 text-xs font-semibold ${
                  regOpen ? 'bg-emerald-500/20 text-emerald-300' : 'bg-rose-500/20 text-rose-300'
                }`}
              >
                {regOpen ? 'Registrations Open' : 'Registrations Closed'}
              </span>
            </div>

            <h1 className="text-2xl font-semibold sm:text-4xl">{tournament.title}</h1>
            <div className="flex flex-wrap gap-4 text-sm text-[#CBD5E1]">
              <span className="uppercase text-xs font-semibold text-[#38BDF8] self-center">{tournament.sport}</span>
              <span className="inline-flex items-center gap-1.5">
                <Calendar className="h-4 w-4 text-[#38BDF8]" />
                {new Date(tournament.start_date).toLocaleDateString('en-IN')} –{' '}
                {new Date(tournament.end_date).toLocaleDateString('en-IN')}
              </span>
              <span className="inline-flex items-center gap-1.5">
                <MapPin className="h-4 w-4 text-[#FB7185]" />
                {tournament.venue}, {tournament.city}
              </span>
              <span className="inline-flex items-center gap-1.5">
                <Users className="h-4 w-4 text-[#38BDF8]" />
                {(tournament.registrations ?? []).length} entries
              </span>
            </div>

            <div className="flex flex-wrap items-center gap-3 pt-2">
              {regOpen && (
                <GalaxyButton href={`/tournaments/${tournament.slug}/register`} variant="gradient" size="sm">
                  Register
                </GalaxyButton>
              )}
              <button
                type="button"
                onClick={() => {
                  navigator.clipboard?.writeText(window.location.href);
                  setCopied(true);
                  setTimeout(() => setCopied(false), 2000);
                }}
                className="inline-flex h-10 items-center gap-2 rounded-full border border-white/20 px-4 text-xs font-semibold hover:bg-white/10"
              >
                <Share2 className="h-4 w-4" /> {copied ? 'Link Copied' : 'Share'}
              </button>
            </div>
          </div>

          <div className="lg:col-span-4 rounded-2xl border border-white/15 bg-white/5 p-5 space-y-3">
            <div className="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-[#38BDF8]">
              <Smartphone className="h-4 w-4" /> Live Scoring &amp; Updates
            </div>
            <p className="text-xs text-[#CBD5E1]">
              Follow ball-by-ball scores, QR passes, and instant match alerts in the Peers Sports app.
            </p>
            <GalaxyButton href="/download" variant="transparent-light" size="sm" className="w-full">
              Get the app
            </GalaxyButton>
          </div>
        </div>
      </section>

      <div className="shell mt-8 space-y-6">
        {isStaff && (
          <div className="rounded-2xl border border-[#1D4ED8]/30 bg-white p-5 shadow-sm space-y-3">
            <div className="text-xs font-semibold uppercase tracking-wider text-[#1D4ED8]">
              Organiser Controls ({tournament.my_role})
            </div>
            {!regOpen && (
              <div className="rounded-xl border border-amber-200 bg-amber-50 px-3.5 py-2.5 text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
                <span>Registrations are currently closed. Open them when you are ready to accept entries.</span>
                <button type="button" onClick={toggleRegs} className="font-semibold text-[#1D4ED8] underline">
                  Open registration now
                </button>
              </div>
            )}
            <div className="flex flex-wrap gap-2 text-xs font-semibold">
              <Link href={`/tournaments/${slug}/manage`} className="rounded-full bg-[#0F172A] px-3.5 py-2 text-white">
                Review registrations
              </Link>
              <Link href={`/tournaments/${slug}/manage`} className="rounded-full border border-[#DDE3EE] px-3.5 py-2 text-[#0F172A]">
                Draws, check-in &amp; matches
              </Link>
              <Link href={`/publish/tournament/edit?slug=${slug}&step=4`} className="rounded-full border border-[#DDE3EE] px-3.5 py-2 text-[#0F172A]">
                Edit posters
              </Link>
              <Link href={`/publish/tournament/edit?slug=${slug}`} className="rounded-full border border-[#DDE3EE] px-3.5 py-2 text-[#0F172A]">
                Edit public listing
              </Link>
              <button type="button" onClick={toggleRegs} className="rounded-full border border-[#DDE3EE] px-3.5 py-2 text-[#1D4ED8]">
                {tournament.accept_registrations ? 'Close registration' : 'Open registration'}
              </button>
              <Link href={`/publish/tournament/edit?slug=${slug}&step=3`} className="rounded-full border border-[#DDE3EE] px-3.5 py-2 text-[#0F172A]">
                Edit registration dates
              </Link>
              {isOwner && (
                <button type="button" onClick={deleteTournament} className="rounded-full border border-rose-200 px-3.5 py-2 text-[#E11D48] hover:bg-rose-50">
                  Delete tournament
                </button>
              )}
            </div>
          </div>
        )}

        <div className="flex flex-wrap gap-2 border-b border-[#E2E8F0] pb-3">
          {TABS.map((t) => (
            <button
              key={t}
              type="button"
              onClick={() => setTab(t)}
              className={`rounded-full px-4 py-1.5 text-xs sm:text-sm font-medium transition ${
                tab === t
                  ? 'bg-[#0F172A] text-white'
                  : 'bg-white text-[#64748B] border border-[#DDE3EE] hover:text-[#0F172A]'
              }`}
            >
              {t}
            </button>
          ))}
        </div>

        <div className="rounded-2xl border border-[#DDE3EE] bg-white p-6 shadow-sm">
          {tab === 'Overview' && (
            <div className="space-y-4">
              <h2 className="text-xl font-semibold text-[#0F172A]">Overview</h2>
              <p className="text-sm leading-relaxed text-[#64748B]">{tournament.description}</p>
              <div className="grid grid-cols-1 gap-4 sm:grid-cols-3 pt-2">
                {tournament.prize_pool && (
                  <div className="rounded-xl bg-[#F8FAFC] p-4 border border-[#DDE3EE]">
                    <div className="text-xs text-[#64748B]">Prize Pool</div>
                    <div className="font-semibold text-[#0F172A]">{tournament.prize_pool}</div>
                  </div>
                )}
                <div className="rounded-xl bg-[#F8FAFC] p-4 border border-[#DDE3EE]">
                  <div className="text-xs text-[#64748B]">Payment Method</div>
                  <div className="font-semibold uppercase text-[#1D4ED8]">{tournament.payment_method || 'free'}</div>
                </div>
                {tournament.organisation && (
                  <div className="rounded-xl bg-[#F8FAFC] p-4 border border-[#DDE3EE]">
                    <div className="text-xs text-[#64748B]">Organiser</div>
                    <Link href={`/c/${tournament.organisation.slug}`} className="font-semibold text-[#1D4ED8] hover:underline">
                      {tournament.organisation.name}
                    </Link>
                  </div>
                )}
              </div>
              <div className="flex flex-wrap gap-3 pt-2">
                {tournament.rulebook_url && (
                  <a href={tournament.rulebook_url} target="_blank" rel="noopener noreferrer" className="text-sm font-semibold text-[#1D4ED8] hover:underline">
                    Download Rulebook PDF →
                  </a>
                )}
                {tournament.whatsapp_url && (
                  <a href={tournament.whatsapp_url} target="_blank" rel="noopener noreferrer" className="text-sm font-semibold text-emerald-700 hover:underline">
                    Join WhatsApp Group →
                  </a>
                )}
              </div>
            </div>
          )}

          {tab === 'Teams or Players' && (
            <div className="space-y-4">
              <h2 className="text-xl font-semibold text-[#0F172A]">Confirmed Teams &amp; Players</h2>
              {((tournament as any).teams ?? []).length > 0 ? (
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  {((tournament as any).teams as any[]).map((tm) => (
                    <div key={tm.id} className="rounded-xl border border-[#DDE3EE] bg-white p-4 space-y-3">
                      <div className="flex items-center justify-between gap-2">
                        <div className="flex items-center gap-2.5">
                          <span
                            className="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-bold text-white"
                            style={{ backgroundColor: tm.colour || '#1D4ED8' }}
                          >
                            {tm.short_code || tm.name?.slice(0, 3).toUpperCase()}
                          </span>
                          <div>
                            <div className="font-semibold text-[#0F172A]">{tm.name}</div>
                            {tm.city && <div className="text-xs text-[#64748B]">{tm.city}</div>}
                          </div>
                        </div>
                        <span className="rounded-full bg-[#F8FAFC] border border-[#DDE3EE] px-2.5 py-0.5 text-[11px] font-semibold text-[#64748B]">
                          {(tm.team_players ?? []).length} players
                        </span>
                      </div>
                      {(tm.team_players ?? []).length > 0 && (
                        <ul className="divide-y divide-[#F1F5F9] text-xs">
                          {(tm.team_players as any[]).map((tp) => (
                            <li key={tp.id} className="py-1.5 flex items-center justify-between gap-2">
                              <Link href={`/players/${tp.player_id}`} className="font-medium text-[#0F172A] hover:text-[#1D4ED8] hover:underline">
                                {tp.jersey_no != null ? `#${tp.jersey_no} ` : ''}
                                {tp.player?.full_name || 'Player'}
                                {tp.is_captain ? ' (C)' : ''}
                                {tp.is_vice_captain ? ' (VC)' : ''}
                                {tp.is_wicketkeeper ? ' (WK)' : ''}
                              </Link>
                              <span className="text-[#64748B]">{tp.role || tp.position || (tp.status === 'bench' ? 'Bench' : '')}</span>
                            </li>
                          ))}
                        </ul>
                      )}
                    </div>
                  ))}
                </div>
              ) : (tournament.registrations ?? []).length === 0 ? (
                <p className="text-sm text-[#64748B]">No confirmed participants yet.</p>
              ) : (
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  {tournament.registrations!.map((r) => (
                    <div key={r.id} className="rounded-xl border border-[#DDE3EE] p-4 text-sm">
                      <div className="font-semibold text-[#0F172A]">{r.team_name || r.participant_name}</div>
                      {r.partner_name && <div className="text-xs text-[#64748B]">Partner: {r.partner_name}</div>}
                    </div>
                  ))}
                </div>
              )}
            </div>
          )}

          {tab === 'Events' && (
            <div className="space-y-3">
              <h2 className="text-xl font-semibold text-[#0F172A]">Divisions &amp; Entry Fees</h2>
              {(tournament.categories ?? []).map((cat) => (
                <div key={cat.id} className="flex items-center justify-between rounded-xl border border-[#DDE3EE] p-4">
                  <div>
                    <div className="font-semibold text-[#0F172A]">{cat.name}</div>
                    <div className="text-xs uppercase text-[#64748B]">{cat.entry_type}</div>
                  </div>
                  <div className="text-base font-semibold text-[#1D4ED8]">
                    {cat.entry_fee === 0 ? 'Free' : `₹${cat.entry_fee}`}
                  </div>
                </div>
              ))}
            </div>
          )}

          {(tab === 'Draws' || tab === 'Matches') && (
            <div className="space-y-3">
              <h2 className="text-xl font-semibold text-[#0F172A]">{tab}</h2>
              {(tournament.fixtures ?? []).length === 0 ? (
                <p className="text-sm text-[#64748B]">Draws and matches have not been published yet.</p>
              ) : (
                tournament.fixtures!.map((m) => (
                  <Link
                    key={m.id}
                    href={`/tournaments/${slug}/matches/${m.id}`}
                    className="rounded-xl border border-[#DDE3EE] p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-2 hover:border-[#1D4ED8] transition-colors"
                  >
                    <div>
                      <div className="text-xs font-semibold uppercase text-[#1D4ED8]">
                        {m.round_name} · {m.court_name || 'Court 1'}
                      </div>
                      <div className="font-semibold text-[#0F172A]">
                        {m.participant_a_name} vs {m.participant_b_name}
                      </div>
                    </div>
                    <div className="flex items-center gap-3 text-sm font-semibold text-[#0F172A]">
                      <span>{m.score_a ? `${m.score_a} | ${m.score_b}` : m.status.toUpperCase()}</span>
                      <span className="text-xs text-[#1D4ED8]">Scorecard →</span>
                    </div>
                  </Link>
                ))
              )}
            </div>
          )}

          {tab === 'Standings' && (
            <div className="space-y-4">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <h2 className="text-xl font-semibold text-[#0F172A]">Standings</h2>
                <span className="text-xs text-[#64748B]">
                  Live scoring happens in the Peers Sports mobile app.
                </span>
              </div>
              {(() => {
                const cats = tournament.categories?.length ? tournament.categories : [{ id: 0, name: 'General' }];
                const nonByeCompleted = completedMatches.filter(
                  (m) => m.participant_a_name !== 'BYE' && m.participant_b_name !== 'BYE'
                );
                if (nonByeCompleted.length === 0) {
                  return (
                    <p className="text-sm text-[#64748B]">
                      Standings will appear automatically once matches are completed in the Peers Sports mobile app.
                    </p>
                  );
                }
                return cats.map((cat) => {
                  const catMatches = nonByeCompleted.filter((m) => !m.category_id || m.category_id === cat.id || cat.id === 0);
                  if (catMatches.length === 0) return null;
                  const stats: Record<string, { team: string; played: number; won: number; lost: number; points: number; diff: number }> = {};
                  const ensure = (name: string) => {
                    if (!stats[name]) stats[name] = { team: name, played: 0, won: 0, lost: 0, points: 0, diff: 0 };
                    return stats[name];
                  };
                  for (const m of catMatches) {
                    const a = ensure(m.participant_a_name);
                    const b = ensure(m.participant_b_name);
                    a.played += 1;
                    b.played += 1;
                    const sa = Number.parseInt(String(m.score_a ?? '0'), 10) || 0;
                    const sb = Number.parseInt(String(m.score_b ?? '0'), 10) || 0;
                    a.diff += sa - sb;
                    b.diff += sb - sa;
                    if (m.winner_name === m.participant_a_name) {
                      a.won += 1;
                      a.points += 2;
                      b.lost += 1;
                    } else if (m.winner_name === m.participant_b_name) {
                      b.won += 1;
                      b.points += 2;
                      a.lost += 1;
                    } else {
                      a.points += 1;
                      b.points += 1;
                    }
                  }
                  const rows = Object.values(stats).sort((x, y) => y.points - x.points || y.diff - x.diff || y.won - x.won);
                  return (
                    <div key={cat.id} className="overflow-x-auto rounded-xl border border-[#DDE3EE]">
                      <div className="bg-[#F8FAFC] px-4 py-2 text-xs font-semibold uppercase text-[#1D4ED8] border-b border-[#DDE3EE]">
                        {cat.name}
                      </div>
                      <table className="w-full text-left text-xs">
                        <thead className="border-b border-[#E2E8F0] text-[#64748B]">
                          <tr>
                            <th className="px-4 py-2">Team / Player</th>
                            <th className="px-3 py-2 text-right">P</th>
                            <th className="px-3 py-2 text-right">W</th>
                            <th className="px-3 py-2 text-right">L</th>
                            <th className="px-3 py-2 text-right">Pts</th>
                            <th className="px-3 py-2 text-right">{tournament.sport === 'cricket' ? 'NRR' : 'Diff'}</th>
                          </tr>
                        </thead>
                        <tbody className="divide-y divide-[#E2E8F0]">
                          {rows.map((r) => (
                            <tr key={r.team}>
                              <td className="px-4 py-2.5 font-semibold text-[#0F172A]">{r.team}</td>
                              <td className="px-3 py-2.5 text-right">{r.played}</td>
                              <td className="px-3 py-2.5 text-right">{r.won}</td>
                              <td className="px-3 py-2.5 text-right">{r.lost}</td>
                              <td className="px-3 py-2.5 text-right font-semibold text-[#1D4ED8]">{r.points}</td>
                              <td className="px-3 py-2.5 text-right">{r.diff > 0 ? `+${r.diff}` : r.diff}</td>
                            </tr>
                          ))}
                        </tbody>
                      </table>
                    </div>
                  );
                });
              })()}
            </div>
          )}

          {tab === 'Winners' && (
            <div className="space-y-3">
              <h2 className="text-xl font-semibold text-[#0F172A]">Winners</h2>
              {(() => {
                const cats = tournament.categories?.length ? tournament.categories : [{ id: 0, name: 'Overall' }];
                const finals = cats
                  .map((cat) => {
                    const catFinals = completedMatches.filter(
                      (m) =>
                        m.winner_name &&
                        String(m.round_name || '').toLowerCase().includes('final') &&
                        !String(m.round_name || '').toLowerCase().includes('semi') &&
                        !String(m.round_name || '').toLowerCase().includes('quarter') &&
                        (!m.category_id || m.category_id === cat.id || cat.id === 0)
                    );
                    const finalMatch = catFinals[catFinals.length - 1];
                    if (!finalMatch) return null;
                    const runnerUp =
                      finalMatch.winner_name === finalMatch.participant_a_name
                        ? finalMatch.participant_b_name
                        : finalMatch.participant_a_name;
                    return { catName: cat.name, champion: finalMatch.winner_name, runnerUp };
                  })
                  .filter(Boolean) as { catName: string; champion: string; runnerUp: string }[];

                if (finals.length === 0) {
                  return <p className="text-sm text-[#64748B]">Champion and runner-up will appear once each category final is completed.</p>;
                }
                return (
                  <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    {finals.map((f) => (
                      <div key={f.catName} className="rounded-xl border border-[#DDE3EE] p-4 space-y-1.5 text-sm">
                        <div className="text-xs font-semibold uppercase text-[#1D4ED8]">{f.catName}</div>
                        <div>
                          <span className="text-xs text-[#64748B]">Champion:</span>{' '}
                          <span className="font-semibold text-[#0F172A]">{f.champion}</span>
                        </div>
                        {f.runnerUp && f.runnerUp !== 'BYE' && (
                          <div>
                            <span className="text-xs text-[#64748B]">Runner-up:</span>{' '}
                            <span className="font-medium text-[#0F172A]">{f.runnerUp}</span>
                          </div>
                        )}
                      </div>
                    ))}
                  </div>
                );
              })()}
            </div>
          )}
        </div>
      </div>
    </div>
  );
}
