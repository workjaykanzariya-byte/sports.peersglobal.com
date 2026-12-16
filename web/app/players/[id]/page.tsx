'use client';

import { use } from 'react';
import Link from 'next/link';
import { useQuery } from '@tanstack/react-query';
import { api } from '@/lib/api/client';
import { ErrorRetry } from '@/components/ui/StateViews';

export default function PlayerProfilePage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = use(params);
  const { data, isLoading, isError, refetch } = useQuery({
    queryKey: ['player-profile', id],
    queryFn: () => api.get<{ data: { player: any; teams: any[]; stats: any[] } }>(`/players/${id}`),
  });

  if (isLoading) return <div className="shell py-12"><div className="h-48 animate-pulse rounded-2xl bg-slate-100" /></div>;
  if (isError || !data?.data?.player) return <div className="shell py-12"><ErrorRetry onRetry={() => refetch()} /></div>;

  const { player, teams, stats } = data.data;

  return (
    <div className="bg-[#F8FAFC] min-h-screen py-10 px-4">
      <div className="mx-auto max-w-3xl space-y-6">
        <div className="rounded-2xl border border-[#DDE3EE] bg-white p-6 shadow-sm space-y-2">
          <h1 className="text-2xl font-semibold text-[#0F172A]">{player.full_name}</h1>
          <div className="text-xs text-[#64748B] flex flex-wrap gap-3">
            {player.user?.handle && <span>@{player.user.handle}</span>}
            {player.user?.athlete_id && <span>Athlete ID: {player.user.athlete_id}</span>}
          </div>
        </div>

        <div className="rounded-2xl border border-[#DDE3EE] bg-white p-6 shadow-sm space-y-3">
          <h2 className="text-base font-semibold text-[#0F172A]">Teams &amp; Tournaments</h2>
          {teams.length === 0 ? (
            <p className="text-sm text-[#64748B]">No team appearances yet.</p>
          ) : (
            <ul className="divide-y divide-[#F1F5F9] text-sm">
              {teams.map((tm, i) => (
                <li key={i} className="py-2 flex items-center justify-between gap-2">
                  <div>
                    <div className="font-semibold text-[#0F172A]">{tm.team_name}</div>
                    <Link href={`/tournaments/${tm.tournament_slug}`} className="text-xs text-[#1D4ED8] hover:underline">
                      {tm.tournament_title} ({tm.sport})
                    </Link>
                  </div>
                  <span className="text-xs text-[#64748B]">
                    {tm.jersey_no != null ? `#${tm.jersey_no} ` : ''}{tm.role || ''}
                  </span>
                </li>
              ))}
            </ul>
          )}
        </div>

        <div className="rounded-2xl border border-[#DDE3EE] bg-white p-6 shadow-sm space-y-3">
          <h2 className="text-base font-semibold text-[#0F172A]">Career Stats</h2>
          {stats.length === 0 ? (
            <p className="text-sm text-[#64748B]">Stats will populate as matches are scored.</p>
          ) : (
            <pre className="rounded-xl bg-[#F8FAFC] p-3 text-xs overflow-x-auto">{JSON.stringify(stats, null, 2)}</pre>
          )}
        </div>
      </div>
    </div>
  );
}
