'use client';

import { useState } from 'react';
import { useRouter } from 'next/navigation';
import { useQuery } from '@tanstack/react-query';
import { Plus, Trash2 } from 'lucide-react';
import { api, API_BASE_URL, getAuthToken } from '@/lib/api/client';
import { GalaxyButton } from '@/components/galaxy-button';
import type { Organisation } from '@/lib/api/types';

const STEPS = ['Basics', 'Divisions & Fees', 'Registration & Payment', 'Venue & Uploads', 'Preview & Publish'];

const SPORTS = [
  { slug: 'cricket', label: 'Cricket' },
  { slug: 'badminton', label: 'Badminton' },
  { slug: 'football', label: 'Football' },
  { slug: 'tennis', label: 'Tennis' },
  { slug: 'pickleball', label: 'Pickleball' },
  { slug: 'table-tennis', label: 'Table Tennis' },
  { slug: 'squash', label: 'Squash' },
  { slug: 'kabaddi', label: 'Kabaddi' },
  { slug: 'padel', label: 'Padel' },
  { slug: 'carrom', label: 'Carrom' },
  { slug: 'volleyball', label: 'Volleyball' },
  { slug: 'basketball', label: 'Basketball' },
  { slug: 'chess', label: 'Chess' },
  { slug: 'race-sports', label: 'Race Sports' },
];

const DIVISION_PRESETS = ['U9', 'U11', 'U13', 'U15', 'U17', 'U19', 'U21', 'Open', '35+', '45+', "Women's", 'Mixed'];
const COUNTRIES = ['India', 'United Arab Emirates', 'Singapore', 'United Kingdom', 'United States', 'Other'];

const SPORT_SQUAD_RULES: Record<string, { min: number; max: number; defaultSize: number; teamSport: boolean }> = {
  cricket: { min: 11, max: 18, defaultSize: 11, teamSport: true },
  football: { min: 5, max: 18, defaultSize: 11, teamSport: true },
  kabaddi: { min: 7, max: 14, defaultSize: 7, teamSport: true },
  volleyball: { min: 6, max: 14, defaultSize: 6, teamSport: true },
  basketball: { min: 5, max: 15, defaultSize: 5, teamSport: true },
};

function formatLabel(fmt: string): string {
  if (fmt === 'round_robin') return 'Round Robin';
  if (fmt === 'group_knockout') return 'Group + Knockout';
  return 'Knockout';
}

const PAYMENT_METHODS = [
  { value: 'free', label: 'Free' },
  { value: 'upi', label: 'UPI' },
  { value: 'bank', label: 'Bank' },
  { value: 'upi_and_bank', label: 'UPI and bank' },
  { value: 'cash', label: 'Cash' },
  { value: 'contact_organiser', label: 'Contact organiser' },
  { value: 'razorpay', label: 'Razorpay Online Checkout' },
];

export interface CustomQuestion {
  label: string;
  type: 'text' | 'number' | 'date_of_birth' | 'dropdown';
  options?: string[];
  required?: boolean;
}

export function TournamentForm({
  mode,
  initialOrgId,
  initial,
  initialStep = 0,
}: {
  mode: 'create' | 'edit';
  initialOrgId?: string;
  initial?: any;
  initialStep?: number;
}) {
  const router = useRouter();
  const [step, setStep] = useState(Math.max(0, Math.min(4, initialStep)));
  const [err, setErr] = useState<string | null>(null);

  const { data: myOrgs } = useQuery({
    queryKey: ['wizard-orgs'],
    queryFn: () => api.get<{ data: Organisation[] }>('/my/organisations'),
    retry: false,
  });

  const [organisationId, setOrganisationId] = useState<string>(
    initial?.organisation_id ? String(initial.organisation_id) : initialOrgId || ''
  );

  const { data: venuesRes } = useQuery({
    queryKey: ['saved-venues', organisationId],
    queryFn: () =>
      api.get<{ data: { id: number; name: string; city: string; address: string }[] }>(
        `/venues?organisation_id=${encodeURIComponent(organisationId)}`
      ),
    enabled: Boolean(organisationId),
    retry: false,
  });
  const [title, setTitle] = useState(initial?.title || '');
  const [slug, setSlug] = useState(initial?.slug || '');
  const [sport, setSport] = useState(initial?.sport || 'cricket');
  const [format, setFormat] = useState(initial?.format || 'knockout');
  const [startDate, setStartDate] = useState(initial?.start_date ? String(initial.start_date).slice(0, 10) : '');
  const [endDate, setEndDate] = useState(initial?.end_date ? String(initial.end_date).slice(0, 10) : '');
  const [description, setDescription] = useState(initial?.description || '');

  const [categories, setCategories] = useState<{ id?: number; name: string; entry_type: string; entry_fee: number }[]>(
    initial?.categories ?? []
  );
  const [customDivName, setCustomDivName] = useState('');

  // Accept registrations OFF by default on create
  const [acceptRegistrations, setAcceptRegistrations] = useState<boolean>(
    mode === 'edit' ? Boolean(initial?.accept_registrations) : false
  );
  const [regOpensAt, setRegOpensAt] = useState(
    initial?.registration_opens_at ? String(initial.registration_opens_at).slice(0, 16) : ''
  );
  const [regClosesAt, setRegClosesAt] = useState(
    initial?.registration_deadline ? String(initial.registration_deadline).slice(0, 16) : ''
  );
  const [squadSize, setSquadSize] = useState(initial?.squad_size || 11);
  const [currency, setCurrency] = useState(initial?.currency || 'INR');
  const [feeNote, setFeeNote] = useState(initial?.fee_note || '');
  const [prizePool, setPrizePool] = useState(initial?.prize_pool || '');
  const [paymentMethod, setPaymentMethod] = useState(initial?.payment_method || 'free');
  const [paymentNotes, setPaymentNotes] = useState(initial?.payment_notes || '');

  const [questions, setQuestions] = useState<CustomQuestion[]>(
    Array.isArray(initial?.custom_questions)
      ? initial.custom_questions.map((q: any) => (typeof q === 'string' ? { label: q, type: 'text' } : q))
      : []
  );

  const [country, setCountry] = useState(initial?.country || 'India');
  const [city, setCity] = useState(initial?.city || '');
  const [savedVenueId, setSavedVenueId] = useState('custom');
  const [venue, setVenue] = useState(initial?.venue || '');
  const [mapUrl, setMapUrl] = useState(initial?.map_url || '');
  const [posters, setPosters] = useState<string[]>(
    Array.isArray(initial?.posters) ? initial.posters : initial?.cover_url ? [initial.cover_url] : []
  );
  const [rulebookUrl, setRulebookUrl] = useState(initial?.rulebook_url || '');
  const [whatsappUrl, setWhatsappUrl] = useState(initial?.whatsapp_url || '');
  const [contact, setContact] = useState(initial?.contact || '');
  const [uploading, setUploading] = useState(false);

  async function uploadFile(file: File | null, folder: 'posters' | 'rulebooks', onDone: (url: string) => void) {
    if (!file) return;
    setUploading(true);
    setErr(null);
    try {
      const fd = new FormData();
      fd.append('file', file);
      fd.append('folder', folder);
      const token = getAuthToken();
      const res = await fetch(`${API_BASE_URL}/uploads`, {
        method: 'POST',
        headers: token ? { Authorization: `Bearer ${token}` } : {},
        body: fd,
      });
      if (!res.ok) throw new Error('File upload failed');
      const json = await res.json();
      onDone(json.url);
    } catch (e: any) {
      setErr(e?.message || 'Could not upload file.');
    } finally {
      setUploading(false);
    }
  }

  function validateStep(idx: number): boolean {
    setErr(null);
    if (idx === 0) {
      if (!title.trim() || !startDate || !endDate) {
        setErr('Tournament name, start date, and end date are required.');
        return false;
      }
      if (endDate < startDate) {
        setErr('End date cannot be before start date.');
        return false;
      }
    }
    if (idx === 1) {
      if (categories.length === 0 || categories.some((c) => !c.name.trim())) {
        setErr('Add at least one named division/category.');
        return false;
      }
    }
    if (idx === 2) {
      const rule = SPORT_SQUAD_RULES[sport];
      const hasTeamCat = categories.some((c) => c.entry_type === 'team');
      if (rule?.teamSport || hasTeamCat) {
        const min = rule?.min ?? 5;
        const max = rule?.max ?? 18;
        if (Number(squadSize) < min || Number(squadSize) > max) {
          setErr(`Players per team must be between ${min} and ${max} for ${sport}.`);
          return false;
        }
      }
    }
    if (idx === 3) {
      if (!city.trim() || !venue.trim()) {
        setErr('City and venue are required.');
        return false;
      }
    }
    return true;
  }

  function handleStepClick(targetIdx: number) {
    if (targetIdx <= step) {
      setErr(null);
      setStep(targetIdx);
      return;
    }
    for (let s = step; s < targetIdx; s++) {
      if (!validateStep(s)) return;
    }
    setStep(targetIdx);
  }

  const isWizardValid =
    Boolean(title.trim() && startDate && endDate && endDate >= startDate && city.trim() && venue.trim()) &&
    Number(squadSize) >= 5 &&
    Number(squadSize) <= 15 &&
    categories.length > 0 &&
    categories.every((c) => c.name.trim().length > 0);

  async function save() {
    if (!validateStep(0) || !validateStep(1) || !validateStep(2) || !validateStep(3)) return;
    setErr(null);

    const payload = {
      organisation_id: organisationId ? Number(organisationId) : undefined,
      title,
      slug: slug || undefined,
      sport,
      format,
      start_date: startDate,
      end_date: endDate,
      description,
      accept_registrations: acceptRegistrations,
      registration_opens_at: regOpensAt || null,
      registration_deadline: regClosesAt || null,
      squad_size: Number(squadSize),
      custom_questions: questions,
      currency,
      fee_note: feeNote || undefined,
      prize_pool: prizePool || undefined,
      payment_method: paymentMethod,
      payment_notes: paymentNotes || undefined,
      country,
      city,
      venue,
      map_url: mapUrl || undefined,
      cover_url: posters[0] || null,
      posters,
      rulebook_url: rulebookUrl || null,
      whatsapp_url: whatsappUrl || undefined,
      contact: contact || undefined,
      categories,
    };

    try {
      if (mode === 'create') {
        const res = await api.post<{ data: { slug: string } }>('/tournaments', payload);
        router.push(`/tournaments/${res.data.slug}`);
      } else {
        const res = await api.patch<{ data: { slug: string } }>(`/tournaments/${initial.slug}`, payload);
        router.push(`/tournaments/${res.data.slug}`);
      }
    } catch (e: any) {
      setErr(e?.message || 'Sign in as an organisation Admin/Owner to save.');
    }
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap gap-2">
        {STEPS.map((s, i) => (
          <button
            key={s}
            type="button"
            onClick={() => handleStepClick(i)}
            className={`rounded-full px-3.5 py-1.5 text-xs font-semibold ${
              step === i ? 'bg-[#0F172A] text-white' : 'bg-white border border-[#DDE3EE] text-[#64748B]'
            }`}
          >
            {i + 1}. {s}
          </button>
        ))}
      </div>

      {err && <div className="rounded-xl border border-rose-200 bg-rose-50 p-3.5 text-sm text-[#E11D48]">{err}</div>}

      <div className="rounded-2xl border border-[#DDE3EE] bg-white p-6 sm:p-8 shadow-sm space-y-4">
        {step === 0 && (
          <>
            <div>
              <label htmlFor="wiz-org" className="block text-xs font-semibold text-[#0F172A]">
                Organisation <span className="text-[#E11D48]">*</span>
              </label>
              <select id="wiz-org" value={organisationId} onChange={(e) => setOrganisationId(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                <option value="">Select your organisation</option>
                {(myOrgs?.data ?? []).map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
              </select>
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="wiz-title" className="block text-xs font-semibold text-[#0F172A]">
                  Tournament Name <span className="text-[#E11D48]">*</span>
                </label>
                <input id="wiz-title" required value={title} onChange={(e) => setTitle(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
              </div>
              <div>
                <label htmlFor="wiz-slug" className="block text-xs font-semibold text-[#0F172A]">URL Slug</label>
                <input id="wiz-slug" value={slug} onChange={(e) => setSlug(e.target.value)} placeholder="auto-generated-if-empty" className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
              </div>
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="wiz-sport" className="block text-xs font-semibold text-[#0F172A]">Sport <span className="text-[#E11D48]">*</span></label>
                <select id="wiz-sport" value={sport} onChange={(e) => setSport(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                  {SPORTS.map((s) => <option key={s.slug} value={s.slug}>{s.label}</option>)}
                </select>
              </div>
              <div>
                <label htmlFor="wiz-format" className="block text-xs font-semibold text-[#0F172A]">Format <span className="text-[#E11D48]">*</span></label>
                <select id="wiz-format" value={format} onChange={(e) => setFormat(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                  <option value="knockout">Knockout</option>
                  <option value="round_robin">Round Robin</option>
                  <option value="group_knockout">Group + Knockout</option>
                </select>
              </div>
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="wiz-start" className="block text-xs font-semibold text-[#0F172A]">Start Date <span className="text-[#E11D48]">*</span></label>
                <input id="wiz-start" type="date" required value={startDate} onChange={(e) => setStartDate(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
              </div>
              <div>
                <label htmlFor="wiz-end" className="block text-xs font-semibold text-[#0F172A]">End Date <span className="text-[#E11D48]">*</span></label>
                <input id="wiz-end" type="date" required value={endDate} onChange={(e) => setEndDate(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] px-3.5 text-sm" />
              </div>
            </div>
            <div>
              <label htmlFor="wiz-desc" className="block text-xs font-semibold text-[#0F172A]">Description</label>
              <textarea id="wiz-desc" rows={3} value={description} onChange={(e) => setDescription(e.target.value)} className="mt-1 w-full rounded-xl border border-[#8190A7] p-3.5 text-sm" />
            </div>
          </>
        )}

        {step === 1 && (
          <div className="space-y-4">
            <div>
              <span className="block text-xs font-semibold text-[#0F172A]">Quick-Add Standard Divisions</span>
              <div className="mt-2 flex flex-wrap gap-2">
                {DIVISION_PRESETS.map((div) => (
                  <button
                    key={div}
                    type="button"
                    onClick={() => setCategories((c) => [...c, { name: div, entry_type: 'individual', entry_fee: 0 }])}
                    className="rounded-full border border-[#DDE3EE] bg-[#F8FAFC] px-3 py-1 text-xs font-semibold text-[#0F172A] hover:border-[#1D4ED8]"
                  >
                    + {div}
                  </button>
                ))}
              </div>
            </div>

            <div className="flex gap-2 items-end">
              <div className="flex-1">
                <label htmlFor="wiz-cdiv" className="block text-xs font-semibold">Custom Division Name</label>
                <input id="wiz-cdiv" value={customDivName} onChange={(e) => setCustomDivName(e.target.value)} placeholder="e.g. Men's Corporate 7s" className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
              </div>
              <GalaxyButton
                type="button"
                variant="white-gradient"
                size="sm"
                onClick={() => {
                  if (!customDivName.trim()) return;
                  setCategories((c) => [...c, { name: customDivName.trim(), entry_type: 'team', entry_fee: 0 }]);
                  setCustomDivName('');
                }}
              >
                <Plus className="h-4 w-4 mr-1" /> Add
              </GalaxyButton>
            </div>

            {categories.map((cat, idx) => (
              <div key={idx} className="rounded-xl border border-[#DDE3EE] p-4 space-y-3">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-semibold uppercase text-[#1D4ED8]">Division #{idx + 1}</span>
                  <button type="button" onClick={() => setCategories((c) => c.filter((_, i) => i !== idx))} className="text-[#E11D48]">
                    <Trash2 className="h-4 w-4" />
                  </button>
                </div>
                <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                  <div>
                    <label className="block text-xs font-semibold">Name <span className="text-[#E11D48]">*</span></label>
                    <input value={cat.name} onChange={(e) => setCategories((prev) => prev.map((c, i) => (i === idx ? { ...c, name: e.target.value } : c)))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                  </div>
                  <div>
                    <label className="block text-xs font-semibold">Entry Type</label>
                    <select value={cat.entry_type} onChange={(e) => setCategories((prev) => prev.map((c, i) => (i === idx ? { ...c, entry_type: e.target.value } : c)))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                      <option value="individual">Individual</option>
                      <option value="doubles">Doubles</option>
                      <option value="team">Team</option>
                    </select>
                  </div>
                  <div>
                    <label className="block text-xs font-semibold">Fee ({currency})</label>
                    <input type="number" min={0} value={cat.entry_fee} onChange={(e) => setCategories((prev) => prev.map((c, i) => (i === idx ? { ...c, entry_fee: Number(e.target.value) } : c)))} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
                  </div>
                </div>
              </div>
            ))}
          </div>
        )}

        {step === 2 && (
          <div className="space-y-4">
            <label className="flex items-center gap-2 text-sm font-medium text-[#0F172A]">
              <input type="checkbox" checked={acceptRegistrations} onChange={(e) => setAcceptRegistrations(e.target.checked)} className="h-4 w-4" />
              Accept Registrations (off by default)
            </label>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="wiz-opens" className="block text-xs font-semibold">Registration Opens At (optional)</label>
                <input id="wiz-opens" type="datetime-local" value={regOpensAt} onChange={(e) => setRegOpensAt(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
              </div>
              <div>
                <label htmlFor="wiz-closes" className="block text-xs font-semibold">Registration Closes At (optional, enforced)</label>
                <input id="wiz-closes" type="datetime-local" value={regClosesAt} onChange={(e) => setRegClosesAt(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
              </div>
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              {(SPORT_SQUAD_RULES[sport]?.teamSport || categories.some((c) => c.entry_type === 'team')) && (
                <div>
                  <label htmlFor="wiz-squad" className="block text-xs font-semibold">
                    Players per Team ({SPORT_SQUAD_RULES[sport]?.min ?? 5}–{SPORT_SQUAD_RULES[sport]?.max ?? 18}) <span className="text-[#E11D48]">*</span>
                  </label>
                  <input
                    id="wiz-squad"
                    type="number"
                    min={SPORT_SQUAD_RULES[sport]?.min ?? 5}
                    max={SPORT_SQUAD_RULES[sport]?.max ?? 18}
                    value={squadSize}
                    onChange={(e) => setSquadSize(e.target.value === '' ? 0 : Number(e.target.value))}
                    className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm"
                  />
                </div>
              )}
              <div>
                <label htmlFor="wiz-curr" className="block text-xs font-semibold">Currency</label>
                <input id="wiz-curr" value={currency} onChange={(e) => setCurrency(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
              </div>
              <div>
                <label htmlFor="wiz-prize" className="block text-xs font-semibold">Prize Pool</label>
                <input id="wiz-prize" value={prizePool} onChange={(e) => setPrizePool(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
              </div>
            </div>
            <label className="flex items-center gap-2 text-xs font-medium text-[#0F172A] pt-1">
              <input
                type="checkbox"
                checked={acceptRegistrations}
                onChange={(e) => setAcceptRegistrations(e.target.checked)}
              />
              Open registrations immediately on publish
            </label>

            <div>
              <label htmlFor="wiz-pm" className="block text-xs font-semibold">Payment Method</label>
              <select id="wiz-pm" value={paymentMethod} onChange={(e) => setPaymentMethod(e.target.value)} className="mt-1 h-12 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                {PAYMENT_METHODS.map((m) => <option key={m.value} value={m.value}>{m.label}</option>)}
              </select>
            </div>
            <div>
              <label htmlFor="wiz-pnotes" className="block text-xs font-semibold">Payment Notes / UPI / Bank Details</label>
              <textarea id="wiz-pnotes" rows={2} value={paymentNotes} onChange={(e) => setPaymentNotes(e.target.value)} className="mt-1 w-full rounded-xl border border-[#8190A7] p-3 text-sm" />
            </div>
            <div>
              <label htmlFor="wiz-feenote" className="block text-xs font-semibold">Fee Note</label>
              <input id="wiz-feenote" value={feeNote} onChange={(e) => setFeeNote(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
            </div>

            <div className="space-y-3 pt-2 border-t border-[#E2E8F0]">
              <div className="flex items-center justify-between">
                <span className="text-xs font-semibold text-[#0F172A]">Custom Registration Questions</span>
                <button
                  type="button"
                  onClick={() => setQuestions((q) => [...q, { label: '', type: 'text', options: [] }])}
                  className="text-xs font-semibold text-[#1D4ED8]"
                >
                  + Add Question
                </button>
              </div>
              {questions.map((q, idx) => (
                <div key={idx} className="rounded-xl border border-[#DDE3EE] p-3 space-y-2">
                  <div className="grid grid-cols-1 gap-2 sm:grid-cols-12">
                    <input
                      value={q.label}
                      onChange={(e) => setQuestions((prev) => prev.map((x, i) => (i === idx ? { ...x, label: e.target.value } : x)))}
                      placeholder="Question label (e.g. Date of Birth)"
                      className="sm:col-span-6 h-10 rounded-lg border border-[#8190A7] px-3 text-xs"
                    />
                    <select
                      value={q.type}
                      onChange={(e) => setQuestions((prev) => prev.map((x, i) => (i === idx ? { ...x, type: e.target.value as CustomQuestion['type'] } : x)))}
                      className="sm:col-span-5 h-10 rounded-lg border border-[#8190A7] bg-white px-2 text-xs"
                    >
                      <option value="text">Text</option>
                      <option value="number">Number</option>
                      <option value="date_of_birth">Date of Birth (Age Rule)</option>
                      <option value="dropdown">Dropdown Options</option>
                    </select>
                    <button type="button" onClick={() => setQuestions((prev) => prev.filter((_, i) => i !== idx))} className="sm:col-span-1 text-[#E11D48]">
                      <Trash2 className="h-4 w-4 mx-auto" />
                    </button>
                  </div>
                  {q.type === 'dropdown' && (
                    <input
                      value={(q.options ?? []).join(', ')}
                      onChange={(e) =>
                        setQuestions((prev) =>
                          prev.map((x, i) =>
                            i === idx ? { ...x, options: e.target.value.split(',').map((o) => o.trim()).filter(Boolean) } : x
                          )
                        )
                      }
                      placeholder="Dropdown options (comma separated, e.g. S, M, L, XL)"
                      className="h-10 w-full rounded-lg border border-[#8190A7] px-3 text-xs"
                    />
                  )}
                </div>
              ))}
            </div>
          </div>
        )}

        {step === 3 && (
          <div className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="wiz-country" className="block text-xs font-semibold">Country <span className="text-[#E11D48]">*</span></label>
                <select id="wiz-country" value={country} onChange={(e) => setCountry(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm">
                  {COUNTRIES.map((c) => <option key={c} value={c}>{c}</option>)}
                </select>
              </div>
              <div>
                <label htmlFor="wiz-city" className="block text-xs font-semibold">City <span className="text-[#E11D48]">*</span></label>
                <input id="wiz-city" required value={city} onChange={(e) => setCity(e.target.value)} placeholder="Search or enter city" className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
              </div>
            </div>

            <div>
              <label htmlFor="wiz-saved-venue" className="block text-xs font-semibold">Pick Saved Venue or Add New</label>
              <select
                id="wiz-saved-venue"
                value={savedVenueId}
                onChange={(e) => {
                  const val = e.target.value;
                  setSavedVenueId(val);
                  const found = (venuesRes?.data ?? []).find((v) => String(v.id) === val);
                  if (found) {
                    setVenue(`${found.name}, ${found.address}`);
                    if (!city) setCity(found.city);
                  }
                }}
                className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] bg-white px-3 text-sm"
              >
                <option value="custom">+ Add new venue below</option>
                {(venuesRes?.data ?? []).map((v) => (
                  <option key={v.id} value={v.id}>{v.name} ({v.city})</option>
                ))}
              </select>
            </div>

            <div>
              <label htmlFor="wiz-venue" className="block text-xs font-semibold">Venue Name &amp; Address <span className="text-[#E11D48]">*</span></label>
              <input id="wiz-venue" required value={venue} onChange={(e) => setVenue(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
            </div>

            <div>
              <label htmlFor="wiz-map" className="block text-xs font-semibold">Google Maps Link</label>
              <input id="wiz-map" type="url" value={mapUrl} onChange={(e) => setMapUrl(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="wiz-poster" className="block text-xs font-semibold">Poster Upload (4:5 portrait image)</label>
                <input
                  id="wiz-poster"
                  type="file"
                  accept="image/*"
                  onChange={(e) => uploadFile(e.target.files?.[0] ?? null, 'posters', (url) => setPosters((p) => [...p, url]))}
                  className="mt-1 block w-full text-xs text-[#64748B] file:mr-3 file:rounded-full file:border-0 file:bg-[#F1F5F9] file:px-4 file:py-2 file:text-xs file:font-semibold"
                />
                {posters.length > 0 && (
                  <div className="mt-2 space-y-1">
                    {posters.map((p, idx) => (
                      <div key={idx} className="flex items-center justify-between text-xs bg-[#F8FAFC] px-2.5 py-1 rounded">
                        <span className="truncate">{p}</span>
                        <button type="button" onClick={() => setPosters((prev) => prev.filter((_, i) => i !== idx))} className="text-[#E11D48] ml-2">
                          Remove
                        </button>
                      </div>
                    ))}
                  </div>
                )}
              </div>
              <div>
                <label htmlFor="wiz-rb" className="block text-xs font-semibold">Rulebook PDF Upload</label>
                <input
                  id="wiz-rb"
                  type="file"
                  accept="application/pdf"
                  onChange={(e) => uploadFile(e.target.files?.[0] ?? null, 'rulebooks', (url) => setRulebookUrl(url))}
                  className="mt-1 block w-full text-xs text-[#64748B] file:mr-3 file:rounded-full file:border-0 file:bg-[#F1F5F9] file:px-4 file:py-2 file:text-xs file:font-semibold"
                />
                {rulebookUrl && <p className="mt-1 text-xs text-emerald-700 truncate">Uploaded: {rulebookUrl}</p>}
              </div>
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="wiz-wa" className="block text-xs font-semibold">WhatsApp Group Link</label>
                <input id="wiz-wa" type="url" value={whatsappUrl} onChange={(e) => setWhatsappUrl(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
              </div>
              <div>
                <label htmlFor="wiz-ct" className="block text-xs font-semibold">Organiser Contact</label>
                <input id="wiz-ct" value={contact} onChange={(e) => setContact(e.target.value)} className="mt-1 h-11 w-full rounded-xl border border-[#8190A7] px-3 text-sm" />
              </div>
            </div>
          </div>
        )}

        {step === 4 && (
          <div className="space-y-2 text-sm text-[#0F172A]">
            <h2 className="text-lg font-semibold">Preview Before Saving</h2>
            <div><strong>Name:</strong> {title || '—'}</div>
            <div><strong>Sport &amp; Format:</strong> {SPORTS.find((s) => s.slug === sport)?.label || sport} · {formatLabel(format)}</div>
            <div><strong>Dates:</strong> {startDate} to {endDate}</div>
            <div><strong>Venue:</strong> {venue.toLowerCase().includes(city.toLowerCase()) ? `${venue}, ${country}` : `${venue}, ${city}, ${country}`}</div>
            {(SPORT_SQUAD_RULES[sport]?.teamSport || categories.some((c) => c.entry_type === 'team')) && (
              <div><strong>Players per Team:</strong> {squadSize}</div>
            )}
            <div><strong>Registrations:</strong> {acceptRegistrations ? 'Open on publish' : 'Closed initially (can open anytime)'}</div>
            <div><strong>Payment Method:</strong> {PAYMENT_METHODS.find((m) => m.value === paymentMethod)?.label || paymentMethod}</div>
            <div><strong>Divisions:</strong> {categories.map((c) => `${c.name} (${c.entry_type} · ${currency} ${c.entry_fee})`).join(', ')}</div>
          </div>
        )}

        <div className="flex justify-between pt-4 border-t border-[#E2E8F0]">
          <button
            type="button"
            disabled={step === 0}
            onClick={() => setStep((s) => Math.max(0, s - 1))}
            className="text-sm font-medium text-[#64748B] disabled:opacity-40"
          >
            Back
          </button>
          {step < STEPS.length - 1 ? (
            <GalaxyButton type="button" variant="gradient" size="sm" onClick={() => validateStep(step) && setStep((s) => s + 1)}>
              Next Step
            </GalaxyButton>
          ) : (
            <GalaxyButton type="button" variant="gradient" size="sm" disabled={!isWizardValid || uploading} onClick={save}>
              {mode === 'edit' ? 'Save Tournament' : 'Publish Tournament'}
            </GalaxyButton>
          )}
        </div>
      </div>
    </div>
  );
}
