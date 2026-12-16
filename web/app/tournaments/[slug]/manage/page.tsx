'use client';

import { use, useEffect, useState } from 'react';
import Link from 'next/link';
import { useQuery } from '@tanstack/react-query';
import { CheckCircle2, Download, Copy, Smartphone, Trash2, Users } from 'lucide-react';
import { api } from '@/lib/api/client';
import { GalaxyButton } from '@/components/galaxy-button';
import { RequireAuth } from '@/components/site/RequireAuth';
import { ErrorRetry } from '@/components/ui/StateViews';

const SECTIONS = [
  'Registration',
  'Categories',
  'Teams',
  'Check-in',
  'Draws',
  'Matches',
  'Schedule',
  'Areas',
  'Overlay',
  'Auction',
] as const;

type AuctionTab = 'Setup & Run' | 'Config' | 'Teams & Purse' | 'Players' | 'Conductors';

function OrganiserDeskInner({ slug }: { slug: string }) {
  const [section, setSection] = useState<(typeof SECTIONS)[number]>('Registration');
  const [regSubTab, setRegSubTab] = useState<'inbox' | 'settings' | 'emails'>('inbox');
  const [regFilter, setRegFilter] = useState('all');
  const [expandedSquadId, setExpandedSquadId] = useState<number | null>(null);
  const [editingRegId, setEditingRegId] = useState<number | null>(null);
  const [editRegName, setEditRegName] = useState('');
  const [msg, setMsg] = useState<string | null>(null);

  // Registration settings & email states
  const [passName, setPassName] = useState('Team Pass');
  const [passType, setPassType] = useState('team');
  const [passEnabled, setPassEnabled] = useState(true);
  const [passCapacity, setPassCapacity] = useState('');
  const [passFeeText, setPassFeeText] = useState('');
  const [passFood, setPassFood] = useState(false);
  const [passFee, setPassFee] = useState(0);

  const [passOpensAt, setPassOpensAt] = useState('');
  const [passClosesAt, setPassClosesAt] = useState('');
  const [autoApprove, setAutoApprove] = useState(false);
  const [emailOnSubmit, setEmailOnSubmit] = useState(true);
  const [qrOnApproval, setQrOnApproval] = useState(true);
  const [emailOnRejection, setEmailOnRejection] = useState(true);
  const [approvalNote, setApprovalNote] = useState('');

  // Categories & Teams
  const [catName, setCatName] = useState('');
  const [catType, setCatType] = useState('team');
  const [catFee, setCatFee] = useState(500);
  const [groupName, setGroupName] = useState('Group A');
  const [qualifiers, setQualifiers] = useState(2);
  const [teamName, setTeamName] = useState('');
  const [teamCode, setTeamCode] = useState('');
  const [teamClub, setTeamClub] = useState('');
  const [teamColour, setTeamColour] = useState('#1D4ED8');
  const [teamSquadText, setTeamSquadText] = useState('');
  const [selectedTeamId, setSelectedTeamId] = useState<number | null>(null);
  const [newPlayerName, setNewPlayerName] = useState('');
  const [newPlayerJersey, setNewPlayerJersey] = useState('');
  const [newPlayerRole, setNewPlayerRole] = useState('');
  const [newPlayerCaptain, setNewPlayerCaptain] = useState(false);
  const [newPlayerWk, setNewPlayerWk] = useState(false);
  const [bulkPlayersText, setBulkPlayersText] = useState('');

  const { data: realTeamsRes, refetch: refetchTeams } = useQuery({
    queryKey: ['tournament-teams', slug],
    queryFn: () => api.get<{ data: any[] }>(`/tournaments/${slug}/teams`),
    enabled: Boolean(slug),
  });

  // Check-in, Draws, Schedule, Areas
  const [checkCode, setCheckCode] = useState('');
  const [checkSearch, setCheckSearch] = useState('');
  const [drawFormat, setDrawFormat] = useState('knockout');
  const [venueInput, setVenueInput] = useState('');
  const [matchLength, setMatchLength] = useState(45);
  const [parallel, setParallel] = useState(2);
  const [schedulePreview, setSchedulePreview] = useState<any[] | null>(null);
  const [scheduleClashes, setScheduleClashes] = useState<string[]>([]);
  const [playDays, setPlayDays] = useState<{ date: string; start_time: string; end_time: string }[]>([
    { date: '', start_time: '09:00', end_time: '18:00' },
  ]);
  const [schedBreaks, setSchedBreaks] = useState<{ label: string; start_time: string; end_time: string }[]>([]);
  const [editingMatchId, setEditingMatchId] = useState<number | null>(null);
  const [editMatchA, setEditMatchA] = useState('');
  const [editMatchB, setEditMatchB] = useState('');
  const [editMatchCourt, setEditMatchCourt] = useState('');
  const [editMatchTime, setEditMatchTime] = useState('');
  const [courtName, setCourtName] = useState('');
  const [dragMatchId, setDragMatchId] = useState<number | null>(null);

  // Overlay settings
  const [ovSource, setOvSource] = useState('score_ticker');
  const [ovStyle, setOvStyle] = useState('classic_bar');
  const [ovPrimary, setOvPrimary] = useState('#1D4ED8');
  const [ovSecondary, setOvSecondary] = useState('#0F172A');
  const [ovAccent, setOvAccent] = useState('#E11D48');
  const [ovText, setOvText] = useState('#FFFFFF');
  const [ovScore, setOvScore] = useState('#38BDF8');
  const [ovPos, setOvPos] = useState('bottom');
  const [ovDelay, setOvDelay] = useState(0);
  const [ovSponsors, setOvSponsors] = useState('');
  const [ovSplash, setOvSplash] = useState(false);
  const [ovTLogo, setOvTLogo] = useState(true);
  const [ovTeamLogos, setOvTeamLogos] = useState(true);
  const [ovCommentary, setOvCommentary] = useState(false);
  const [ovLiveBadge, setOvLiveBadge] = useState(true);
  const [ovPowered, setOvPowered] = useState(true);
  const [ovIntro, setOvIntro] = useState(false);

  // Auction tab
  const [auctionTab, setAuctionTab] = useState<AuctionTab>('Setup & Run');
  const [aucTeamName, setAucTeamName] = useState('');
  const [aucTeamCode, setAucTeamCode] = useState('');
  const [aucTeamPurse, setAucTeamPurse] = useState(1000000);
  const [aucPlayerName, setAucPlayerName] = useState('');
  const [aucPlayerRole, setAucPlayerRole] = useState('All-Rounder');
  const [aucPlayerBase, setAucPlayerBase] = useState(10000);
  const [conductorEmail, setConductorEmail] = useState('');
  const [cfgPurse, setCfgPurse] = useState(1000000);
  const [cfgMinSquad, setCfgMinSquad] = useState(5);
  const [cfgMaxSquad, setCfgMaxSquad] = useState(15);
  const [cfgTimer, setCfgTimer] = useState(20);
  const [cfgSlabs, setCfgSlabs] = useState('5000, 10000, 25000');
  const [cfgRegFee, setCfgRegFee] = useState(0);

  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: ['manage-desk', slug],
    queryFn: () => api.get<any>(`/tournaments/${slug}/manage`),
    retry: false,
  });

  useEffect(() => {
    if (data?.tournament?.format) {
      setDrawFormat(data.tournament.format);
    }
    if (data?.tournament) {
      setVenueInput(data.tournament.venue || '');
      setAutoApprove(Boolean(data.tournament.auto_approve));
      setEmailOnSubmit(data.tournament.email_on_submit ?? true);
      setQrOnApproval(data.tournament.qr_pass_on_approval ?? true);
      setEmailOnRejection(data.tournament.email_on_rejection ?? true);
      setApprovalNote(data.tournament.approval_note || '');
      if (data.tournament.start_date && playDays[0] && !playDays[0].date) {
        setPlayDays([{ date: String(data.tournament.start_date).slice(0, 10), start_time: '09:00', end_time: '18:00' }]);
      }
    }
    if (data?.auction) {
      setCfgPurse(Number(data.auction.team_purse ?? 1000000));
      setCfgMinSquad(Number(data.auction.min_squad_size ?? 5));
      setCfgMaxSquad(Number(data.auction.max_squad_size ?? 15));
      setCfgTimer(Number(data.auction.bid_timer_seconds ?? 20));
      setCfgRegFee(Number(data.auction.player_registration_fee ?? 0));
      if (Array.isArray(data.auction.increment_slabs) && data.auction.increment_slabs.length) {
        setCfgSlabs(data.auction.increment_slabs.join(', '));
      }
    }
    if (data?.overlay) {
      const o = data.overlay;
      setOvSource(o.source || 'score_ticker');
      setOvStyle(o.cricket_style || 'classic_bar');
      setOvPrimary(o.primary_color || '#1D4ED8');
      setOvSecondary(o.secondary_color || '#0F172A');
      setOvAccent(o.accent_color || '#E11D48');
      setOvText(o.text_color || '#FFFFFF');
      setOvScore(o.score_color || '#38BDF8');
      setOvPos(o.position || 'bottom');
      setOvDelay(o.stream_delay_seconds || 0);
      setOvSplash(Boolean(o.cricket_splash));
      setOvTLogo(Boolean(o.show_tournament_logo ?? true));
      setOvTeamLogos(Boolean(o.show_team_logos ?? true));
      setOvCommentary(Boolean(o.show_commentary));
      setOvLiveBadge(Boolean(o.show_live_badge ?? true));
      setOvPowered(Boolean(o.show_powered_by ?? true));
      setOvIntro(Boolean(o.show_player_intro));
    }
  }, [data]);

  if (isLoading) return <div className="shell py-12"><div className="h-72 animate-pulse rounded-2xl bg-slate-100" /></div>;
  if (isError || !data?.tournament) {
    return (
      <div className="shell max-w-xl py-16 space-y-4">
        <ErrorRetry message="Sign in as tournament staff (Owner/Admin/Moderator/Scorer) to access Organiser Desk." onRetry={() => refetch()} />
      </div>
    );
  }

  const t = data.tournament;
  const regs: any[] = data.registrations ?? [];
  const filteredRegs = regs.filter((r) => {
    if (regFilter === 'pending') return r.status === 'pending_payment' && r.payment_status !== 'submitted';
    if (regFilter === 'submitted') return r.payment_status === 'submitted';
    if (regFilter === 'confirmed') return r.status === 'confirmed';
    return true;
  });

  function exportCsv() {
    const qLabels: string[] = (t.custom_questions ?? []).map((rawQ: any) =>
      typeof rawQ === 'string' ? rawQ : String(rawQ?.label || '')
    ).filter(Boolean);
    const header = ['ID', 'Name', 'Email', 'Phone', 'Category', 'Status', 'Payment', 'PassCode', ...qLabels];
    const rows = filteredRegs.map((r) => [
      r.id,
      r.participant_name,
      r.email,
      r.phone,
      r.category?.name || '',
      r.status,
      r.payment_status,
      r.pass_code || '',
      ...qLabels.map((lbl) => (r.answers && r.answers[lbl] !== undefined ? r.answers[lbl] : '')),
    ]);
    const csv = [header, ...rows].map((row) => row.map((v) => `"${String(v).replace(/"/g, '""')}"`).join(',')).join('\n');
    const blob = new Blob([csv], { type: 'text/csv' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `${slug}-registrations.csv`;
    a.click();
  }

  function copyTsv() {
    const rows = filteredRegs.map((r) => `${r.participant_name}\t${r.email}\t${r.phone}\t${r.status}\t${r.pass_code || ''}`).join('\n');
    navigator.clipboard?.writeText(rows);
    setMsg('Copied table rows for Google Sheets / Excel!');
  }

  const checklist = [
    { label: 'Categories configured', done: (t.categories?.length ?? 0) > 0 },
    { label: 'Teams added', done: (data.teams?.length ?? 0) > 0 || regs.some((r) => r.status === 'confirmed') },
    { label: 'Draws generated', done: (t.fixtures?.length ?? 0) > 0 },
    { label: 'Schedule & courts set', done: Boolean(data.schedule) || (data.courts?.length ?? 0) > 0 },
  ];

  const origin = typeof window !== 'undefined' ? window.location.origin : '';
  const courtsList = data.courts?.length ? data.courts : [{ id: 0, name: 'Court 1' }, { id: 1, name: 'Court 2' }];

  return (
    <div className="bg-[#F8FAFC] min-h-screen py-8 px-4">
      <div className="shell space-y-6">
        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
          <div>
            <Link href={`/tournaments/${slug}`} className="text-xs font-semibold text-[#1D4ED8] hover:underline">
              ← Public Tournament Page
            </Link>
            <h1 className="mt-1 text-2xl font-semibold text-[#0F172A]">Organiser Desk · {t.title}</h1>
          </div>
          <Link href={`/publish/tournament/edit?slug=${slug}`} className="rounded-full border border-[#DDE3EE] bg-white px-4 py-2 text-xs font-semibold text-[#0F172A] hover:border-[#1D4ED8]">
            Edit Public Listing
          </Link>
        </div>

        <div className="rounded-2xl border border-[#1D4ED8]/20 bg-blue-50 p-4 flex items-center gap-3 text-xs text-[#0F172A]">
          <Smartphone className="h-5 w-5 shrink-0 text-[#1D4ED8]" />
          <span>
            <strong>Note:</strong> Live ball-by-ball and point-by-point scoring happens in the <strong>Peers Sports mobile app</strong>.
          </span>
        </div>

        <div className="rounded-2xl border border-[#DDE3EE] bg-white p-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
          {checklist.map((item) => (
            <div key={item.label} className="flex items-center gap-2 text-xs font-medium">
              <CheckCircle2 className={`h-4 w-4 shrink-0 ${item.done ? 'text-emerald-600' : 'text-slate-300'}`} />
              <span className={item.done ? 'text-[#0F172A]' : 'text-[#64748B]'}>{item.label}</span>
            </div>
          ))}
        </div>

        {msg && <div className="rounded-xl border border-[#1D4ED8]/30 bg-blue-50 p-3 text-sm">{msg}</div>}

        {/* Mobile tabs */}
        <div className="flex lg:hidden gap-2 overflow-x-auto pb-2">
          {SECTIONS.map((s) => (
            <button
              key={s}
              type="button"
              onClick={() => setSection(s)}
              className={`shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold ${
                section === s ? 'bg-[#0F172A] text-white' : 'bg-white border border-[#DDE3EE] text-[#64748B]'
              }`}
            >
              {s}
            </button>
          ))}
        </div>

        <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
          {/* Desktop sidebar (10 sections) */}
          <aside className="hidden lg:block lg:col-span-3 space-y-1.5">
            {SECTIONS.map((s) => (
              <button
                key={s}
                type="button"
                onClick={() => setSection(s)}
                className={`w-full rounded-xl px-4 py-2.5 text-left text-sm font-medium transition ${
                  section === s ? 'bg-[#0F172A] text-white' : 'bg-white border border-[#DDE3EE] text-[#0F172A] hover:border-[#1D4ED8]'
                }`}
              >
                {s}
              </button>
            ))}
          </aside>

          <div className="lg:col-span-9 rounded-2xl border border-[#DDE3EE] bg-white p-6 shadow-sm space-y-5">
            {section === 'Registration' && (
              <div className="space-y-5">
                <div className="flex flex-wrap gap-2 border-b border-[#E2E8F0] pb-3">
                  {[
                    { k: 'inbox', l: 'Inbox' },
                    { k: 'settings', l: 'Registration Settings' },
                    { k: 'emails', l: 'Emails & Approval' },
                  ].map((st) => (
                    <button
                      key={st.k}
                      type="button"
                      onClick={() => setRegSubTab(st.k as any)}
                      className={`rounded-full px-3.5 py-1.5 text-xs font-semibold ${
                        regSubTab === st.k ? 'bg-[#0F172A] text-white' : 'bg-[#F1F5F9] text-[#64748B]'
                      }`}
                    >
                      {st.l}
                    </button>
                  ))}
                </div>

                {regSubTab === 'inbox' && (
                  <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <div className="flex flex-wrap gap-2">
                        {[
                          { k: 'all', l: 'All' },
                          { k: 'pending', l: 'Pending' },
                          { k: 'submitted', l: 'Payment submitted' },
                          { k: 'confirmed', l: 'Confirmed' },
                        ].map((f) => (
                          <button
                            key={f.k}
                            type="button"
                            onClick={() => setRegFilter(f.k)}
                            className={`rounded-full px-3 py-1 text-xs font-semibold ${
                              regFilter === f.k ? 'bg-[#1D4ED8] text-white' : 'bg-[#F1F5F9] text-[#64748B]'
                            }`}
                          >
                            {f.l}
                          </button>
                        ))}
                      </div>
                      <div className="flex gap-2">
                        <button type="button" onClick={exportCsv} className="inline-flex items-center gap-1 rounded-full border border-[#DDE3EE] px-3 py-1.5 text-xs font-semibold">
                          <Download className="h-3.5 w-3.5" /> CSV
                        </button>
                        <button type="button" onClick={copyTsv} className="inline-flex items-center gap-1 rounded-full border border-[#DDE3EE] px-3 py-1.5 text-xs font-semibold">
                          <Copy className="h-3.5 w-3.5" /> Copy for Sheets
                        </button>
                      </div>
                    </div>

                    <div className="divide-y divide-[#E2E8F0]">
                      {filteredRegs.map((r) => (
                        <div key={r.id} className="py-3 space-y-2 text-sm">
                          <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                              <div className="font-semibold text-[#0F172A]">
                                {r.participant_name} {r.team_name ? `(${r.team_name})` : ''}
                              </div>
                              <div className="text-xs text-[#64748B]">
                                {r.email} · {r.phone} · {r.status} · {r.payment_status}
                              </div>
                              {r.payment_proof_url && (
                                <a href={r.payment_proof_url} target="_blank" rel="noopener noreferrer" className="text-xs text-[#1D4ED8] underline">
                                  View payment proof
                                </a>
                              )}
                              {r.answers && Object.keys(r.answers).length > 0 && (
                                <div className="mt-1 flex flex-wrap gap-2 text-[11px] text-[#475569]">
                                  {Object.entries(r.answers).map(([k, v]) => (
                                    <span key={k} className="rounded bg-[#F1F5F9] px-2 py-0.5">
                                      <strong>{k}:</strong> {String(v)}
                                    </span>
                                  ))}
                                </div>
                              )}
                            </div>
                            <div className="flex flex-wrap gap-2 text-xs font-semibold">
                              <button
                                type="button"
                                onClick={() => setExpandedSquadId(expandedSquadId === r.id ? null : r.id)}
                                className="inline-flex items-center gap-1 rounded-full border border-[#DDE3EE] px-3 py-1"
                              >
                                <Users className="h-3 w-3" /> Squad
                              </button>
                              <button
                                type="button"
                                onClick={() => {
                                  setEditingRegId(r.id);
                                  setEditRegName(r.team_name || r.participant_name);
                                }}
                                className="rounded-full border border-[#DDE3EE] px-3 py-1"
                              >
                                Edit
                              </button>
                              {r.status !== 'confirmed' && (
                              <button
                                type="button"
                                onClick={async () => {
                                  await api.post(`/tournaments/${slug}/manage/registrations/${r.id}`, { action: 'approve' });
                                  refetch();
                                }}
                                className="rounded-full bg-emerald-600 px-3 py-1 text-white"
                              >
                                Approve
                              </button>
                              )}
                              <button
                                type="button"
                                onClick={async () => {
                                  await api.post(`/tournaments/${slug}/manage/registrations/${r.id}`, { action: 'reject' });
                                  refetch();
                                }}
                                className="rounded-full border border-rose-200 px-3 py-1 text-[#E11D48]"
                              >
                                Cancel
                              </button>
                            </div>
                          </div>

                          {expandedSquadId === r.id && (
                            <div className="rounded-xl bg-[#F8FAFC] p-3 text-xs text-[#64748B]">
                              <strong>Squad:</strong>{' '}
                              {Array.isArray(r.roster) && r.roster.length > 0 ? r.roster.join(', ') : 'No squad members listed.'}
                            </div>
                          )}

                          {editingRegId === r.id && (
                            <div className="flex gap-2 items-center">
                              <input
                                value={editRegName}
                                onChange={(e) => setEditRegName(e.target.value)}
                                className="h-9 rounded-lg border border-[#8190A7] px-2.5 text-xs"
                              />
                              <button
                                type="button"
                                onClick={async () => {
                                  await api.patch(`/tournaments/${slug}/manage/registrations/${r.id}`, {
                                    participant_name: editRegName,
                                  });
                                  setEditingRegId(null);
                                  refetch();
                                }}
                                className="rounded-full bg-[#0F172A] px-3 py-1 text-xs font-semibold text-white"
                              >
                                Save
                              </button>
                            </div>
                          )}
                        </div>
                      ))}
                    </div>
                  </div>
                )}

                {regSubTab === 'settings' && (
                  <div className="space-y-4">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                      <h2 className="text-base font-semibold">Pass Types (Team / Visitor / VIP)</h2>
                      <div className="flex gap-2">
                        <button
                          type="button"
                          onClick={async () => {
                            await api.post(`/tournaments/${slug}/toggle-registrations`);
                            refetch();
                          }}
                          className="rounded-full border border-[#DDE3EE] px-3 py-1.5 text-xs font-semibold text-[#1D4ED8]"
                        >
                          {t.accept_registrations ? 'Close Registration' : 'Open Registration'}
                        </button>
                        <Link href={`/publish/tournament/edit?slug=${slug}`} className="rounded-full border border-[#DDE3EE] px-3 py-1.5 text-xs font-semibold">
                          Edit Dates
                        </Link>
                      </div>
                    </div>

                    <form
                      onSubmit={async (e) => {
                        e.preventDefault();
                        await api.post(`/tournaments/${slug}/manage/pass-types`, {
                          name: passName,
                          type: passType,
                          enabled: passEnabled,
                          capacity: passCapacity ? Number(passCapacity) : null,
                          opens_at: passOpensAt || null,
                          closes_at: passClosesAt || null,
                          fee: Number(passFee),
                          fee_text: passFeeText || null,
                          includes_food: passFood,
                        });
                        setMsg('Pass type saved.');
                        refetch();
                      }}
                      className="grid grid-cols-1 gap-3 sm:grid-cols-3"
                    >
                      <div>
                        <label className="block text-xs font-semibold">Label <span className="text-[#E11D48]">*</span></label>
                        <input required value={passName} onChange={(e) => setPassName(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                      </div>
                      <div>
                        <label className="block text-xs font-semibold">Type</label>
                        <select value={passType} onChange={(e) => setPassType(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                          <option value="team">Team</option>
                          <option value="visitor">Visitor</option>
                          <option value="vip">VIP</option>
                        </select>
                      </div>
                      <div>
                        <label className="block text-xs font-semibold">Capacity</label>
                        <input type="number" min={1} value={passCapacity} onChange={(e) => setPassCapacity(e.target.value)} placeholder="Unlimited" className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                      </div>
                      <div>
                        <label className="block text-xs font-semibold">Fee (INR)</label>
                        <input type="number" min={0} value={passFee} onChange={(e) => setPassFee(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                      </div>
                      <div>
                        <label className="block text-xs font-semibold">Fee Text</label>
                        <input value={passFeeText} onChange={(e) => setPassFeeText(e.target.value)} placeholder="e.g. Early bird" className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                      </div>
                      <div>
                        <label className="block text-xs font-semibold">Opens At</label>
                        <input type="datetime-local" value={passOpensAt} onChange={(e) => setPassOpensAt(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                      </div>
                      <div>
                        <label className="block text-xs font-semibold">Closes At</label>
                        <input type="datetime-local" value={passClosesAt} onChange={(e) => setPassClosesAt(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                      </div>
                      <div className="flex items-center gap-4 pt-5 text-xs">
                        <label className="flex items-center gap-1.5">
                          <input type="checkbox" checked={passEnabled} onChange={(e) => setPassEnabled(e.target.checked)} /> Enabled
                        </label>
                        <label className="flex items-center gap-1.5">
                          <input type="checkbox" checked={passFood} onChange={(e) => setPassFood(e.target.checked)} /> Includes food
                        </label>
                      </div>
                      <div className="sm:col-span-3">
                        <GalaxyButton type="submit" variant="gradient" size="sm">Save Pass Type</GalaxyButton>
                      </div>
                    </form>
                  </div>
                )}

                {regSubTab === 'emails' && (
                  <form
                    onSubmit={async (e) => {
                      e.preventDefault();
                      await api.patch(`/tournaments/${slug}/manage/email-settings`, {
                        auto_approve: autoApprove,
                        email_on_submit: emailOnSubmit,
                        qr_pass_on_approval: qrOnApproval,
                        email_on_rejection: emailOnRejection,
                        approval_note: approvalNote,
                      });
                      setMsg('Email & approval settings saved.');
                      refetch();
                    }}
                    className="space-y-3 text-sm"
                  >
                    <label className="flex items-center gap-2"><input type="checkbox" checked={autoApprove} onChange={(e) => setAutoApprove(e.target.checked)} /> Auto-approve new registrations</label>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={emailOnSubmit} onChange={(e) => setEmailOnSubmit(e.target.checked)} /> Send confirmation email on submit</label>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={qrOnApproval} onChange={(e) => setQrOnApproval(e.target.checked)} /> Include QR pass on approval</label>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={emailOnRejection} onChange={(e) => setEmailOnRejection(e.target.checked)} /> Send email on rejection</label>
                    <div>
                      <label className="block text-xs font-semibold">Note on Approval Email</label>
                      <textarea rows={3} value={approvalNote} onChange={(e) => setApprovalNote(e.target.value)} className="mt-1 w-full rounded-xl border border-[#8190A7] p-3 text-sm" />
                    </div>
                    <GalaxyButton type="submit" variant="gradient" size="sm">Save Email Settings</GalaxyButton>
                  </form>
                )}
              </div>
            )}

            {section === 'Categories' && (
              <div className="space-y-4">
                <h2 className="text-lg font-semibold">Categories</h2>
                <form
                  onSubmit={async (e) => {
                    e.preventDefault();
                    await api.post(`/tournaments/${slug}/manage/categories`, { name: catName, entry_type: catType, entry_fee: Number(catFee) });
                    setCatName('');
                    refetch();
                  }}
                  className="grid grid-cols-1 gap-3 sm:grid-cols-4 sm:items-end"
                >
                  <div>
                    <label className="block text-xs font-semibold">Category Name <span className="text-[#E11D48]">*</span></label>
                    <input required value={catName} onChange={(e) => setCatName(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold">Type</label>
                    <select value={catType} onChange={(e) => setCatType(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                      <option value="individual">Individual</option>
                      <option value="doubles">Doubles</option>
                      <option value="team">Team</option>
                    </select>
                  </div>
                  <div>
                    <label className="block text-xs font-semibold">Fee</label>
                    <input type="number" min={0} value={catFee} onChange={(e) => setCatFee(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                  </div>
                  <GalaxyButton type="submit" variant="gradient" size="sm">Add Category</GalaxyButton>
                </form>
                <div className="divide-y divide-[#E2E8F0] text-sm">
                  {(t.categories ?? []).map((c: any) => (
                    <div key={c.id} className="py-2.5 flex items-center justify-between">
                      <span>{c.name} ({c.entry_type} · ₹{c.entry_fee})</span>
                      <button type="button" onClick={async () => { await api.del(`/tournaments/${slug}/manage/categories/${c.id}`); refetch(); }} className="text-[#E11D48]">
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </div>
                  ))}
                </div>
              </div>
            )}

            {section === 'Teams' && (
              <div className="space-y-5">
                <h2 className="text-lg font-semibold">Groups &amp; Teams</h2>
                <div className="flex flex-wrap gap-3 items-end">
                  <form
                    onSubmit={async (e) => {
                      e.preventDefault();
                      await api.post(`/tournaments/${slug}/manage/groups`, { name: groupName, qualifiers_count: Number(qualifiers) });
                      refetch();
                    }}
                    className="flex flex-wrap gap-3 items-end"
                  >
                    <div>
                      <label className="block text-xs font-semibold">Group Name</label>
                      <input value={groupName} onChange={(e) => setGroupName(e.target.value)} className="mt-1 h-11 rounded-xl border border-[#8190A7] px-3 text-sm" />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold">Qualifiers</label>
                      <input type="number" min={1} value={qualifiers} onChange={(e) => setQualifiers(Number(e.target.value))} className="mt-1 h-11 w-24 rounded-xl border border-[#8190A7] px-3 text-sm" />
                    </div>
                    <GalaxyButton type="submit" variant="white-gradient" size="sm">Add Group</GalaxyButton>
                  </form>
                  <button
                    type="button"
                    onClick={async () => {
                      await api.post(`/tournaments/${slug}/manage/teams/assign-evenly`);
                      setMsg('Assigned remaining teams evenly across groups!');
                      refetch();
                    }}
                    className="h-10 rounded-full border border-[#DDE3EE] px-4 text-xs font-semibold text-[#1D4ED8]"
                  >
                    Assign remaining evenly
                  </button>
                </div>

                <form
                  onSubmit={async (e) => {
                    e.preventDefault();
                    await api.post(`/tournaments/${slug}/teams`, {
                      name: teamName,
                      short_code: teamCode || undefined,
                      city: teamClub || undefined,
                      colour: teamColour,
                      squad: teamSquadText.split(/[\n,]/).map((s) => s.trim()).filter(Boolean),
                    });
                    setTeamName(''); setTeamCode(''); setTeamClub(''); setTeamSquadText('');
                    setMsg('Team created!');
                    refetchTeams();
                    refetch();
                  }}
                  className="grid grid-cols-1 gap-3 sm:grid-cols-2 rounded-xl border border-[#DDE3EE] bg-[#F8FAFC] p-4"
                >
                  <div>
                    <label className="block text-xs font-semibold">Team Name <span className="text-[#E11D48]">*</span></label>
                    <input required value={teamName} onChange={(e) => setTeamName(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm" />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold">Short Code &amp; Colour</label>
                    <div className="mt-1 flex gap-2">
                      <input value={teamCode} onChange={(e) => setTeamCode(e.target.value)} placeholder="e.g. LIO" className="h-11 flex-1 rounded-xl border border-[#8190A7] bg-white px-3 text-sm" />
                      <input type="color" value={teamColour} onChange={(e) => setTeamColour(e.target.value)} className="h-11 w-14 rounded-xl border border-[#8190A7] bg-white p-1" />
                    </div>
                  </div>
                  <div>
                    <label className="block text-xs font-semibold">City / Club</label>
                    <input value={teamClub} onChange={(e) => setTeamClub(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm" />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold">Initial Squad (comma or newline separated)</label>
                    <input value={teamSquadText} onChange={(e) => setTeamSquadText(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm" />
                  </div>
                  <div className="sm:col-span-2">
                    <GalaxyButton type="submit" variant="gradient" size="sm">Add Team</GalaxyButton>
                  </div>
                </form>

                <div className="space-y-3 text-sm">
                  {(realTeamsRes?.data ?? []).map((tm: any) => (
                    <div key={tm.id} className="rounded-xl border border-[#DDE3EE] bg-white p-4 space-y-3">
                      <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-2.5">
                          <span className="inline-flex h-8 w-8 items-center justify-center rounded-lg text-xs font-bold text-white" style={{ backgroundColor: tm.colour || '#1D4ED8' }}>
                            {tm.short_code || tm.name?.slice(0, 3).toUpperCase()}
                          </span>
                          <div>
                            <div className="font-semibold text-[#0F172A]">{tm.name}</div>
                            <div className="text-xs text-[#64748B]">
                              Squad: {tm.squad_count ?? (tm.team_players ?? []).length} / {tm.min_squad ?? 11} min
                              {tm.below_minimum && (
                                <span className="ml-2 rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-semibold text-[#E11D48]">
                                  Below minimum
                                </span>
                              )}
                            </div>
                          </div>
                        </div>
                        <div className="flex items-center gap-2">
                          <button
                            type="button"
                            onClick={async () => {
                              const inv = await api.post<{ invite_url: string }>(`/teams/${tm.id}/invites`, {});
                              await navigator.clipboard?.writeText(inv.invite_url);
                              setMsg(`Copied invite link: ${inv.invite_url}`);
                            }}
                            className="rounded-full border border-[#DDE3EE] px-3 py-1 text-xs font-semibold text-[#1D4ED8]"
                          >
                            Copy Invite Link
                          </button>
                          <button
                            type="button"
                            onClick={() => setSelectedTeamId(selectedTeamId === tm.id ? null : tm.id)}
                            className="rounded-full border border-[#DDE3EE] px-3 py-1 text-xs font-semibold text-[#0F172A]"
                          >
                            {selectedTeamId === tm.id ? 'Close Squad' : 'Manage Squad'}
                          </button>
                          <button
                            type="button"
                            onClick={async () => { await api.del(`/teams/${tm.id}`); refetchTeams(); refetch(); }}
                            className="text-[#E11D48] p-1"
                          >
                            <Trash2 className="h-4 w-4" />
                          </button>
                        </div>
                      </div>

                      {selectedTeamId === tm.id && (
                        <div className="border-t border-[#E2E8F0] pt-3 space-y-3">
                          <div className="divide-y divide-[#F1F5F9] text-xs">
                            {(tm.team_players ?? []).map((tp: any) => (
                              <div key={tp.id} className="py-1.5 flex flex-wrap items-center justify-between gap-2">
                                <span className="font-medium text-[#0F172A]">
                                  {tp.jersey_no != null ? `#${tp.jersey_no} ` : ''}{tp.player?.full_name}
                                  {tp.is_captain ? ' (C)' : ''}{tp.is_wicketkeeper ? ' (WK)' : ''}
                                  {tp.role ? ` · ${tp.role}` : ''}
                                </span>
                                <div className="flex items-center gap-2">
                                  <button
                                    type="button"
                                    onClick={async () => {
                                      await api.patch(`/teams/${tm.id}/players/${tp.player_id}`, {
                                        status: tp.status === 'bench' ? 'active' : 'bench',
                                      });
                                      refetchTeams();
                                    }}
                                    className="rounded-full border border-[#DDE3EE] px-2.5 py-0.5 text-[11px]"
                                  >
                                    {tp.status === 'bench' ? 'Bench → Playing' : 'Playing → Bench'}
                                  </button>
                                  <button
                                    type="button"
                                    onClick={async () => {
                                      await api.del(`/teams/${tm.id}/players/${tp.player_id}`);
                                      refetchTeams();
                                    }}
                                    className="text-[#E11D48]"
                                  >
                                    Remove
                                  </button>
                                </div>
                              </div>
                            ))}
                          </div>

                          <form
                            onSubmit={async (e) => {
                              e.preventDefault();
                              await api.post(`/teams/${tm.id}/players`, {
                                full_name: newPlayerName,
                                jersey_no: newPlayerJersey ? Number(newPlayerJersey) : undefined,
                                role: newPlayerRole || undefined,
                                is_captain: newPlayerCaptain,
                                is_wicketkeeper: newPlayerWk,
                              });
                              setNewPlayerName(''); setNewPlayerJersey(''); setNewPlayerRole('');
                              setNewPlayerCaptain(false); setNewPlayerWk(false);
                              refetchTeams();
                            }}
                            className="flex flex-wrap items-end gap-2"
                          >
                            <input required placeholder="Player name" value={newPlayerName} onChange={(e) => setNewPlayerName(e.target.value)} className="h-9 rounded-lg border border-[#8190A7] px-2.5 text-xs" />
                            <input placeholder="Jersey #" type="number" value={newPlayerJersey} onChange={(e) => setNewPlayerJersey(e.target.value)} className="h-9 w-20 rounded-lg border border-[#8190A7] px-2.5 text-xs" />
                            <input placeholder="Role (e.g. Batter)" value={newPlayerRole} onChange={(e) => setNewPlayerRole(e.target.value)} className="h-9 rounded-lg border border-[#8190A7] px-2.5 text-xs" />
                            <label className="text-xs flex items-center gap-1"><input type="checkbox" checked={newPlayerCaptain} onChange={(e) => setNewPlayerCaptain(e.target.checked)} /> C</label>
                            <label className="text-xs flex items-center gap-1"><input type="checkbox" checked={newPlayerWk} onChange={(e) => setNewPlayerWk(e.target.checked)} /> WK</label>
                            <GalaxyButton type="submit" variant="white-gradient" size="sm">Add Player</GalaxyButton>
                          </form>

                          <div className="space-y-1.5">
                            <label className="block text-[11px] font-semibold text-[#64748B]">Bulk paste (one per line: Name, jersey, role)</label>
                            <textarea rows={3} value={bulkPlayersText} onChange={(e) => setBulkPlayersText(e.target.value)} className="w-full rounded-lg border border-[#8190A7] p-2 text-xs" />
                            <button
                              type="button"
                              onClick={async () => {
                                const players = bulkPlayersText.split('\n').map((line) => {
                                  const [full_name, j, role] = line.split(',').map((x) => x.trim());
                                  return { full_name, jersey_no: j ? Number(j) : undefined, role: role || undefined };
                                }).filter((p) => p.full_name);
                                if (!players.length) return;
                                await api.post(`/teams/${tm.id}/players`, { players });
                                setBulkPlayersText('');
                                refetchTeams();
                              }}
                              className="rounded-full bg-[#0F172A] px-3 py-1 text-xs font-semibold text-white"
                            >
                              Import Bulk Squad
                            </button>
                          </div>
                        </div>
                      )}
                    </div>
                  ))}
                </div>
              </div>
            )}

            {section === 'Check-in' && (
              <div className="space-y-4">
                <h2 className="text-lg font-semibold">QR Pass Check-in</h2>
                <form
                  onSubmit={async (e) => {
                    e.preventDefault();
                    try {
                      await api.post(`/tournaments/${slug}/manage/check-in`, { pass_code: checkCode });
                      setMsg(`Checked in ${checkCode}!`);
                      setCheckCode('');
                      refetch();
                    } catch (err: any) {
                      setMsg(err?.message || 'Pass code not found.');
                    }
                  }}
                  className="flex flex-wrap gap-3 items-end"
                >
                  <div>
                    <label className="block text-xs font-semibold">Pass Code <span className="text-[#E11D48]">*</span></label>
                    <input required value={checkCode} onChange={(e) => setCheckCode(e.target.value)} placeholder="PS-XXXXXXXX" className="mt-1 h-11 rounded-xl border border-[#8190A7] px-3 text-sm" />
                  </div>
                  <GalaxyButton type="submit" variant="gradient" size="sm">Check In</GalaxyButton>
                </form>
                <input value={checkSearch} onChange={(e) => setCheckSearch(e.target.value)} placeholder="Search confirmed entries..." className="h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                <div className="divide-y divide-[#E2E8F0] text-sm">
                  {regs
                    .filter((r) => r.status === 'confirmed')
                    .filter((r) => `${r.participant_name} ${r.email} ${r.phone}`.toLowerCase().includes(checkSearch.toLowerCase()))
                    .map((r) => (
                      <div key={r.id} className="py-2.5 flex items-center justify-between gap-3">
                        <div>
                          <div className="font-semibold">{r.participant_name}</div>
                          <div className="text-xs text-[#64748B]">Pass: {r.pass_code || '—'}</div>
                        </div>
                        <span className={`text-xs font-semibold ${r.checked_in_at ? 'text-emerald-600' : 'text-[#64748B]'}`}>
                          {r.checked_in_at ? 'Checked In' : 'Not Checked In'}
                        </span>
                      </div>
                    ))}
                </div>
              </div>
            )}

            {section === 'Draws' && (
              <div className="space-y-4">
                <h2 className="text-lg font-semibold">Generate Draws (Minimum 2 Teams)</h2>
                <div className="flex flex-wrap gap-3 items-end">
                  <div>
                    <label className="block text-xs font-semibold">Draw Format</label>
                    <select value={drawFormat} onChange={(e) => setDrawFormat(e.target.value)} className="mt-1 h-11 rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                      <option value="knockout">Knockout</option>
                      <option value="round_robin">Round Robin</option>
                      <option value="group_knockout">Group + Knockout</option>
                    </select>
                  </div>
                  <GalaxyButton
                    variant="gradient"
                    size="sm"
                    onClick={async () => {
                      try {
                        await api.post(`/tournaments/${slug}/manage/draws`, {
                          category_id: t.categories?.[0]?.id,
                          draw_format: drawFormat,
                        });
                        setMsg('Draws generated!');
                        refetch();
                      } catch (err: any) {
                        setMsg(err?.message || 'Need at least 2 teams.');
                      }
                    }}
                  >
                    Generate Matches
                  </GalaxyButton>
                </div>
              </div>
            )}

            {section === 'Matches' && (
              <div className="space-y-3">
                <h2 className="text-lg font-semibold">Matches</h2>
                {(t.fixtures ?? []).map((m: any) => (
                  <div key={m.id} className="rounded-xl border border-[#DDE3EE] p-4 space-y-3 text-sm">
                    <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                      <div>
                        <div className="text-xs font-semibold text-[#1D4ED8]">
                          {m.round_name} · #{m.match_number} · {m.court_name || 'Unassigned'}
                          {m.scheduled_at ? ` · ${new Date(m.scheduled_at).toLocaleString()}` : ''}
                        </div>
                        <div className="font-semibold">{m.participant_a_name} vs {m.participant_b_name}</div>
                      </div>
                      <div className="flex items-center gap-2">
                        <Link
                          href={`/tournaments/${slug}/matches/${m.id}/score`}
                          className="rounded-full bg-[#1D4ED8] px-3 py-1 text-xs font-semibold text-white hover:opacity-90"
                        >
                          Score Live
                        </Link>
                        <button
                          type="button"
                          onClick={() => {
                            setEditingMatchId(editingMatchId === m.id ? null : m.id);
                            setEditMatchA(m.participant_a_name || '');
                            setEditMatchB(m.participant_b_name || '');
                            setEditMatchCourt(m.court_name || 'Court 1');
                            setEditMatchTime(m.scheduled_at ? String(m.scheduled_at).slice(0, 16) : '');
                          }}
                          className="rounded-full border border-[#DDE3EE] px-3 py-1 text-xs font-semibold hover:border-[#1D4ED8]"
                        >
                          {editingMatchId === m.id ? 'Close' : 'Edit Match'}
                        </button>
                      </div>
                    </div>
                    {editingMatchId === m.id && (
                      <form
                        onSubmit={async (e) => {
                          e.preventDefault();
                          await api.patch(`/tournaments/${slug}/manage/matches/${m.id}`, {
                            participant_a_name: editMatchA,
                            participant_b_name: editMatchB,
                            court_name: editMatchCourt,
                            scheduled_at: editMatchTime || null,
                          });
                          setEditingMatchId(null);
                          setMsg('Match updated!');
                          refetch();
                        }}
                        className="grid grid-cols-1 gap-3 border-t border-[#E2E8F0] pt-3 sm:grid-cols-4"
                      >
                        <input required value={editMatchA} onChange={(e) => setEditMatchA(e.target.value)} placeholder="Participant A" className="h-10 rounded-lg border border-[#8190A7] px-2.5 text-xs" />
                        <input required value={editMatchB} onChange={(e) => setEditMatchB(e.target.value)} placeholder="Participant B" className="h-10 rounded-lg border border-[#8190A7] px-2.5 text-xs" />
                        <input value={editMatchCourt} onChange={(e) => setEditMatchCourt(e.target.value)} placeholder="Court" className="h-10 rounded-lg border border-[#8190A7] px-2.5 text-xs" />
                        <input type="datetime-local" value={editMatchTime} onChange={(e) => setEditMatchTime(e.target.value)} className="h-10 rounded-lg border border-[#8190A7] px-2.5 text-xs" />
                        <div className="sm:col-span-4">
                          <GalaxyButton type="submit" variant="gradient" size="sm">Save Match</GalaxyButton>
                        </div>
                      </form>
                    )}
                  </div>
                ))}
              </div>
            )}

            {section === 'Schedule' && (
              <div className="space-y-4">
                <h2 className="text-lg font-semibold">Venue, Courts &amp; Schedule Builder</h2>
                <div>
                  <label className="block text-xs font-semibold">Tournament Venue</label>
                  <input value={venueInput} onChange={(e) => setVenueInput(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                </div>
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                  <div>
                    <label className="block text-xs font-semibold">Match Length (minutes)</label>
                    <input type="number" min={10} value={matchLength} onChange={(e) => setMatchLength(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold">Parallel Matches</label>
                    <input type="number" min={1} value={parallel} onChange={(e) => setParallel(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                  </div>
                </div>

                <div className="space-y-2 border-t border-[#E2E8F0] pt-3">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-semibold text-[#0F172A]">Playing Days</span>
                    <button
                      type="button"
                      onClick={() => setPlayDays((d) => [...d, { date: '', start_time: '09:00', end_time: '18:00' }])}
                      className="text-xs font-semibold text-[#1D4ED8]"
                    >
                      + Add Playing Day
                    </button>
                  </div>
                  {playDays.map((pd, i) => (
                    <div key={i} className="grid grid-cols-3 gap-2">
                      <input type="date" value={pd.date} onChange={(e) => setPlayDays((prev) => prev.map((x, idx) => idx === i ? { ...x, date: e.target.value } : x))} className="h-10 rounded-lg border border-[#8190A7] px-2 text-xs" />
                      <input type="time" value={pd.start_time} onChange={(e) => setPlayDays((prev) => prev.map((x, idx) => idx === i ? { ...x, start_time: e.target.value } : x))} className="h-10 rounded-lg border border-[#8190A7] px-2 text-xs" />
                      <input type="time" value={pd.end_time} onChange={(e) => setPlayDays((prev) => prev.map((x, idx) => idx === i ? { ...x, end_time: e.target.value } : x))} className="h-10 rounded-lg border border-[#8190A7] px-2 text-xs" />
                    </div>
                  ))}
                </div>

                <div className="space-y-2 border-t border-[#E2E8F0] pt-3">
                  <div className="flex items-center justify-between">
                    <span className="text-xs font-semibold text-[#0F172A]">Breaks (Lunch / Maintenance)</span>
                    <button
                      type="button"
                      onClick={() => setSchedBreaks((b) => [...b, { label: 'Lunch Break', start_time: '13:00', end_time: '14:00' }])}
                      className="text-xs font-semibold text-[#1D4ED8]"
                    >
                      + Add Break
                    </button>
                  </div>
                  {schedBreaks.map((br, i) => (
                    <div key={i} className="grid grid-cols-3 gap-2">
                      <input value={br.label} onChange={(e) => setSchedBreaks((prev) => prev.map((x, idx) => idx === i ? { ...x, label: e.target.value } : x))} placeholder="Break label" className="h-10 rounded-lg border border-[#8190A7] px-2 text-xs" />
                      <input type="time" value={br.start_time} onChange={(e) => setSchedBreaks((prev) => prev.map((x, idx) => idx === i ? { ...x, start_time: e.target.value } : x))} className="h-10 rounded-lg border border-[#8190A7] px-2 text-xs" />
                      <input type="time" value={br.end_time} onChange={(e) => setSchedBreaks((prev) => prev.map((x, idx) => idx === i ? { ...x, end_time: e.target.value } : x))} className="h-10 rounded-lg border border-[#8190A7] px-2 text-xs" />
                    </div>
                  ))}
                </div>

                <div className="flex gap-3">
                  <GalaxyButton
                    variant="white-gradient"
                    size="sm"
                    onClick={async () => {
                      const res = await api.post<{ preview: any[]; clashes?: string[] }>(`/tournaments/${slug}/manage/schedule`, {
                        venue: venueInput,
                        match_length_minutes: Number(matchLength),
                        parallel_matches: Number(parallel),
                        playing_days: playDays.filter((d) => d.date),
                        breaks: schedBreaks,
                        apply: false,
                      });
                      setSchedulePreview(res.preview);
                      setScheduleClashes(res.clashes ?? []);
                    }}
                  >
                    Preview Schedule
                  </GalaxyButton>
                  <GalaxyButton
                    variant="gradient"
                    size="sm"
                    onClick={async () => {
                      const res = await api.post<{ clashes?: string[] }>(`/tournaments/${slug}/manage/schedule`, {
                        venue: venueInput,
                        match_length_minutes: Number(matchLength),
                        parallel_matches: Number(parallel),
                        playing_days: playDays.filter((d) => d.date),
                        breaks: schedBreaks,
                        apply: true,
                      });
                      setScheduleClashes(res.clashes ?? []);
                      setMsg('Venue & schedule applied!');
                      refetch();
                    }}
                  >
                    Apply Schedule
                  </GalaxyButton>
                </div>
                {scheduleClashes.length > 0 && (
                  <div className="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                    {scheduleClashes.map((c, idx) => <div key={idx}>{c}</div>)}
                  </div>
                )}
                {schedulePreview && (
                  <div className="divide-y divide-[#E2E8F0] text-xs">
                    {schedulePreview.map((p) => (
                      <div key={p.id} className="py-2 flex justify-between">
                        <span>#{p.match_number}: {p.participant_a_name} vs {p.participant_b_name}</span>
                        <span>{p.court_name} · {new Date(p.scheduled_at).toLocaleString()}</span>
                      </div>
                    ))}
                  </div>
                )}
              </div>
            )}

            {section === 'Areas' && (
              <div className="space-y-4">
                <h2 className="text-lg font-semibold">Areas / Grounds (Drag match onto a ground)</h2>
                <form
                  onSubmit={async (e) => {
                    e.preventDefault();
                    await api.post(`/tournaments/${slug}/manage/courts`, { name: courtName });
                    setCourtName('');
                    refetch();
                  }}
                  className="flex gap-3 items-end"
                >
                  <div>
                    <label className="block text-xs font-semibold">New Ground / Court <span className="text-[#E11D48]">*</span></label>
                    <input required value={courtName} onChange={(e) => setCourtName(e.target.value)} placeholder="e.g. Center Court" className="mt-1 h-11 rounded-xl border border-[#8190A7] px-3 text-sm" />
                  </div>
                  <GalaxyButton type="submit" variant="gradient" size="sm">Add Ground</GalaxyButton>
                </form>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                  {courtsList.map((c: any) => (
                    <div
                      key={c.id}
                      onDragOver={(e) => e.preventDefault()}
                      onDrop={async () => {
                        if (!dragMatchId) return;
                        const m = (t.fixtures ?? []).find((x: any) => x.id === dragMatchId);
                        if (!m) return;
                        await api.patch(`/tournaments/${slug}/manage/matches/${m.id}`, {
                          court_name: c.name,
                          participant_a_name: m.participant_a_name,
                          participant_b_name: m.participant_b_name,
                        });
                        setDragMatchId(null);
                        refetch();
                      }}
                      className="rounded-xl border-2 border-dashed border-[#DDE3EE] p-4 space-y-2"
                    >
                      <div className="text-xs font-semibold uppercase text-[#1D4ED8]">{c.name}</div>
                      {(t.fixtures ?? [])
                        .filter((m: any) => (m.court_name || 'Court 1') === c.name)
                        .map((m: any) => (
                          <div
                            key={m.id}
                            draggable
                            onDragStart={() => setDragMatchId(m.id)}
                            className="cursor-move rounded-lg border border-[#DDE3EE] bg-[#F8FAFC] p-2.5 text-xs font-medium"
                          >
                            #{m.match_number}: {m.participant_a_name} vs {m.participant_b_name}
                          </div>
                        ))}
                    </div>
                  ))}
                </div>
              </div>
            )}

            {section === 'Overlay' && (
              <div className="space-y-5">
                <h2 className="text-lg font-semibold">OBS Broadcast Overlay Settings</h2>

                {/* Live Preview */}
                <div className="rounded-xl p-4 text-white" style={{ backgroundColor: ovSecondary, border: `2px solid ${ovPrimary}` }}>
                  <div className="flex justify-between text-[11px] font-semibold uppercase" style={{ color: ovText }}>
                    <span>{ovTLogo ? t.title : 'Match'}</span>
                    {ovLiveBadge && <span className="rounded px-2 py-0.5" style={{ backgroundColor: ovAccent }}>LIVE</span>}
                  </div>
                  <div className="mt-2 flex justify-between font-semibold" style={{ color: ovScore }}>
                    <span>Team A vs Team B</span>
                    <span>142 / 3 (16.4)</span>
                  </div>
                  {ovPowered && <div className="mt-2 text-[10px] opacity-75">Powered by Peers Sports</div>}
                </div>

                <form
                  onSubmit={async (e) => {
                    e.preventDefault();
                    await api.patch(`/tournaments/${slug}/overlay`, {
                      source: ovSource,
                      cricket_style: ovStyle,
                      primary_color: ovPrimary,
                      secondary_color: ovSecondary,
                      accent_color: ovAccent,
                      text_color: ovText,
                      score_color: ovScore,
                      position: ovPos,
                      stream_delay_seconds: Number(ovDelay),
                      sponsors: ovSponsors.split(',').map((s) => s.trim()).filter(Boolean),
                      cricket_splash: ovSplash,
                      show_tournament_logo: ovTLogo,
                      show_team_logos: ovTeamLogos,
                      show_commentary: ovCommentary,
                      show_live_badge: ovLiveBadge,
                      show_powered_by: ovPowered,
                      show_player_intro: ovIntro,
                    });
                    setMsg('Overlay settings saved!');
                  }}
                  className="space-y-4"
                >
                  <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                    <div>
                      <label className="block text-xs font-semibold">Source</label>
                      <select value={ovSource} onChange={(e) => setOvSource(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                        <option value="score_ticker">Score ticker</option>
                        <option value="standings">Standings</option>
                      </select>
                    </div>
                    <div>
                      <label className="block text-xs font-semibold">Scorecard Style</label>
                      <select value={ovStyle} onChange={(e) => setOvStyle(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                        <option value="classic_bar">Classic bar</option>
                        <option value="broadcast_bar">Broadcast bar</option>
                        <option value="maroon_tv">Maroon TV</option>
                      </select>
                    </div>
                    <div>
                      <label className="block text-xs font-semibold">Position</label>
                      <select value={ovPos} onChange={(e) => setOvPos(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                        <option value="bottom">Bottom</option>
                        <option value="top">Top</option>
                      </select>
                    </div>
                  </div>

                  <div className="grid grid-cols-2 gap-3 sm:grid-cols-5">
                    <div><label className="block text-xs font-semibold">Primary</label><input type="color" value={ovPrimary} onChange={(e) => setOvPrimary(e.target.value)} className="mt-1 h-10 w-full rounded border" /></div>
                    <div><label className="block text-xs font-semibold">Secondary</label><input type="color" value={ovSecondary} onChange={(e) => setOvSecondary(e.target.value)} className="mt-1 h-10 w-full rounded border" /></div>
                    <div><label className="block text-xs font-semibold">Accent</label><input type="color" value={ovAccent} onChange={(e) => setOvAccent(e.target.value)} className="mt-1 h-10 w-full rounded border" /></div>
                    <div><label className="block text-xs font-semibold">Text</label><input type="color" value={ovText} onChange={(e) => setOvText(e.target.value)} className="mt-1 h-10 w-full rounded border" /></div>
                    <div><label className="block text-xs font-semibold">Score</label><input type="color" value={ovScore} onChange={(e) => setOvScore(e.target.value)} className="mt-1 h-10 w-full rounded border" /></div>
                  </div>

                  <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                      <label className="block text-xs font-semibold">Stream Delay (seconds)</label>
                      <input type="number" min={0} value={ovDelay} onChange={(e) => setOvDelay(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                    </div>
                    <div>
                      <label className="block text-xs font-semibold">Sponsors (comma separated)</label>
                      <input value={ovSponsors} onChange={(e) => setOvSponsors(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                    </div>
                  </div>

                  <div className="grid grid-cols-2 gap-2 text-xs sm:grid-cols-3">
                    <label className="flex items-center gap-2"><input type="checkbox" checked={ovSplash} onChange={(e) => setOvSplash(e.target.checked)} /> Cricket splash</label>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={ovTLogo} onChange={(e) => setOvTLogo(e.target.checked)} /> Tournament logo</label>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={ovTeamLogos} onChange={(e) => setOvTeamLogos(e.target.checked)} /> Team logos</label>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={ovCommentary} onChange={(e) => setOvCommentary(e.target.checked)} /> Commentary</label>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={ovLiveBadge} onChange={(e) => setOvLiveBadge(e.target.checked)} /> Live / delay badge</label>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={ovPowered} onChange={(e) => setOvPowered(e.target.checked)} /> Powered-by line</label>
                    <label className="flex items-center gap-2"><input type="checkbox" checked={ovIntro} onChange={(e) => setOvIntro(e.target.checked)} /> Player intro cards</label>
                  </div>

                  <div className="flex flex-wrap gap-2">
                    <GalaxyButton type="submit" variant="gradient" size="sm">Save Overlay</GalaxyButton>
                    <button
                      type="button"
                      onClick={() => {
                        navigator.clipboard?.writeText(`${origin}/overlays/tournament/${slug}`);
                        setMsg('Copied tournament overlay URL!');
                      }}
                      className="rounded-full border border-[#DDE3EE] px-4 py-2 text-xs font-semibold"
                    >
                      Copy Tournament URL
                    </button>
                    <Link href={`/overlays/tournament/${slug}`} target="_blank" className="rounded-full bg-[#0F172A] px-4 py-2 text-xs font-semibold text-white">
                      Open Preview
                    </Link>
                  </div>
                </form>

                <div className="space-y-2 border-t border-[#E2E8F0] pt-4 text-xs">
                  <div className="font-semibold text-[#0F172A]">Per-Court OBS URLs</div>
                  {courtsList.map((c: any) => {
                    const url = `${origin}/overlays/tournament/${slug}/court/${encodeURIComponent(c.name)}`;
                    return (
                      <div key={c.id} className="flex items-center justify-between rounded-lg bg-[#F8FAFC] px-3 py-2">
                        <span className="truncate">{c.name}: {url}</span>
                        <button type="button" onClick={() => navigator.clipboard?.writeText(url)} className="font-semibold text-[#1D4ED8] ml-2">Copy</button>
                      </div>
                    );
                  })}
                </div>
              </div>
            )}

            {section === 'Auction' && (
              <div className="space-y-5">
                <div className="flex items-center justify-between">
                  <h2 className="text-lg font-semibold">Player Auction</h2>
                  {!data.auction && (
                    <GalaxyButton
                      variant="gradient"
                      size="sm"
                      onClick={async () => {
                        await api.post(`/tournaments/${slug}/manage/auction/enable`);
                        setMsg('Auction enabled for this tournament!');
                        refetch();
                      }}
                    >
                      Enable Auction
                    </GalaxyButton>
                  )}
                </div>

                {data.auction && (
                  <>
                    <div className="flex flex-wrap gap-2 border-b border-[#E2E8F0] pb-3">
                      {(['Setup & Run', 'Config', 'Teams & Purse', 'Players', 'Conductors'] as AuctionTab[]).map((at) => (
                        <button
                          key={at}
                          type="button"
                          onClick={() => setAuctionTab(at)}
                          className={`rounded-full px-3.5 py-1.5 text-xs font-semibold ${
                            auctionTab === at ? 'bg-[#0F172A] text-white' : 'bg-[#F1F5F9] text-[#64748B]'
                          }`}
                        >
                          {at}
                        </button>
                      ))}
                    </div>

                    {auctionTab === 'Setup & Run' && (
                      <div className="space-y-3 text-sm">
                        <p className="text-[#64748B]">Launch the live auctioneer &amp; team owner bidding room:</p>
                        <GalaxyButton href={`/auctions/${data.auction.slug}`} variant="gradient" size="sm">
                          Open Live Auction Desk →
                        </GalaxyButton>
                      </div>
                    )}

                    {auctionTab === 'Config' && (
                      <form
                        onSubmit={async (e) => {
                          e.preventDefault();
                          const slabs = cfgSlabs.split(',').map((s) => Number(s.trim())).filter((n) => n > 0);
                          await api.patch(`/tournaments/${slug}/manage/auction/config`, {
                            team_purse: Number(cfgPurse),
                            min_squad_size: Number(cfgMinSquad),
                            max_squad_size: Number(cfgMaxSquad),
                            bid_timer_seconds: Number(cfgTimer),
                            increment_slabs: slabs,
                            player_registration_fee: Number(cfgRegFee),
                          });
                          setMsg('Auction config updated!');
                          refetch();
                        }}
                        className="grid grid-cols-1 gap-3 sm:grid-cols-2 text-sm"
                      >
                        <div>
                          <label className="block text-xs font-semibold">Default Team Purse (INR)</label>
                          <input type="number" min={1000} required value={cfgPurse} onChange={(e) => setCfgPurse(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                        </div>
                        <div>
                          <label className="block text-xs font-semibold">Bid Timer (seconds)</label>
                          <input type="number" min={5} max={300} required value={cfgTimer} onChange={(e) => setCfgTimer(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                        </div>
                        <div>
                          <label className="block text-xs font-semibold">Min Squad Size</label>
                          <input type="number" min={1} required value={cfgMinSquad} onChange={(e) => setCfgMinSquad(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                        </div>
                        <div>
                          <label className="block text-xs font-semibold">Max Squad Size</label>
                          <input type="number" min={1} required value={cfgMaxSquad} onChange={(e) => setCfgMaxSquad(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                        </div>
                        <div>
                          <label className="block text-xs font-semibold">Increment Slabs (comma separated)</label>
                          <input value={cfgSlabs} onChange={(e) => setCfgSlabs(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                        </div>
                        <div>
                          <label className="block text-xs font-semibold">Player Registration Fee (INR)</label>
                          <input type="number" min={0} required value={cfgRegFee} onChange={(e) => setCfgRegFee(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                        </div>
                        <div className="sm:col-span-2">
                          <GalaxyButton type="submit" variant="gradient" size="sm">Save Auction Config</GalaxyButton>
                        </div>
                      </form>
                    )}

                    {auctionTab === 'Teams & Purse' && (
                      <div className="space-y-4">
                        <form
                          onSubmit={async (e) => {
                            e.preventDefault();
                            await api.post(`/tournaments/${slug}/manage/auction/teams`, {
                              name: aucTeamName,
                              short_code: aucTeamCode,
                              initial_purse: Number(aucTeamPurse),
                            });
                            setAucTeamName(''); setAucTeamCode('');
                            refetch();
                          }}
                          className="grid grid-cols-1 gap-3 sm:grid-cols-4 sm:items-end"
                        >
                          <div>
                            <label className="block text-xs font-semibold">Team Name <span className="text-[#E11D48]">*</span></label>
                            <input required value={aucTeamName} onChange={(e) => setAucTeamName(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                          </div>
                          <div>
                            <label className="block text-xs font-semibold">Code <span className="text-[#E11D48]">*</span></label>
                            <input required value={aucTeamCode} onChange={(e) => setAucTeamCode(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                          </div>
                          <div>
                            <label className="block text-xs font-semibold">Purse</label>
                            <input type="number" min={1000} value={aucTeamPurse} onChange={(e) => setAucTeamPurse(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                          </div>
                          <GalaxyButton type="submit" variant="gradient" size="sm">Add Team</GalaxyButton>
                        </form>
                        <div className="divide-y divide-[#E2E8F0] text-sm">
                          {(data.auction.teams ?? []).map((tm: any) => (
                            <div key={tm.id} className="py-2 flex justify-between">
                              <span>{tm.name} ({tm.short_code})</span>
                              <span className="font-semibold text-[#1D4ED8]">₹{tm.remaining_purse.toLocaleString('en-IN')}</span>
                            </div>
                          ))}
                        </div>
                      </div>
                    )}

                    {auctionTab === 'Players' && (
                      <div className="space-y-4">
                        <form
                          onSubmit={async (e) => {
                            e.preventDefault();
                            await api.post(`/tournaments/${slug}/manage/auction/players`, {
                              name: aucPlayerName,
                              role: aucPlayerRole,
                              base_price: Number(aucPlayerBase),
                            });
                            setAucPlayerName('');
                            refetch();
                          }}
                          className="grid grid-cols-1 gap-3 sm:grid-cols-4 sm:items-end"
                        >
                          <div>
                            <label className="block text-xs font-semibold">Player Name <span className="text-[#E11D48]">*</span></label>
                            <input required value={aucPlayerName} onChange={(e) => setAucPlayerName(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                          </div>
                          <div>
                            <label className="block text-xs font-semibold">Role</label>
                            <input required value={aucPlayerRole} onChange={(e) => setAucPlayerRole(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                          </div>
                          <div>
                            <label className="block text-xs font-semibold">Base Price</label>
                            <input type="number" min={100} value={aucPlayerBase} onChange={(e) => setAucPlayerBase(Number(e.target.value))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                          </div>
                          <GalaxyButton type="submit" variant="gradient" size="sm">Add Player</GalaxyButton>
                        </form>
                        <div className="divide-y divide-[#E2E8F0] text-sm">
                          {(data.auction.players ?? []).map((p: any) => (
                            <div key={p.id} className="py-2 flex justify-between">
                              <span>{p.name} ({p.role})</span>
                              <span className="text-xs font-semibold uppercase text-[#64748B]">{p.status} · ₹{p.base_price}</span>
                            </div>
                          ))}
                        </div>
                      </div>
                    )}

                    {auctionTab === 'Conductors' && (
                      <div className="space-y-4">
                        <form
                          onSubmit={async (e) => {
                            e.preventDefault();
                            await api.post(`/tournaments/${slug}/manage/auction/conductors`, { email: conductorEmail });
                            setConductorEmail('');
                            refetch();
                          }}
                          className="flex gap-3 items-end"
                        >
                          <div className="flex-1">
                            <label className="block text-xs font-semibold">Conductor Email <span className="text-[#E11D48]">*</span></label>
                            <input required type="email" value={conductorEmail} onChange={(e) => setConductorEmail(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                          </div>
                          <GalaxyButton type="submit" variant="gradient" size="sm">Add Conductor</GalaxyButton>
                        </form>
                        <div className="divide-y divide-[#E2E8F0] text-sm">
                          {(data.conductors ?? []).map((c: any) => (
                            <div key={c.id} className="py-2 flex justify-between">
                              <span>{c.name} ({c.email})</span>
                              <span className="text-xs uppercase text-[#1D4ED8]">{c.role}</span>
                            </div>
                          ))}
                        </div>
                      </div>
                    )}
                  </>
                )}
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}

export default function OrganiserDeskPage({ params }: { params: Promise<{ slug: string }> }) {
  const { slug } = use(params);
  return (
    <RequireAuth>
      <OrganiserDeskInner slug={slug} />
    </RequireAuth>
  );
}
