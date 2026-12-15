<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Auction;
use App\Models\CrewBooking;
use App\Models\CrewProfile;
use App\Models\DeviceToken;
use App\Models\FixtureMatch;
use App\Models\Organisation;
use App\Models\Registration;
use App\Models\Tournament;
use App\Services\OrganisationPermission;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AppSyncController extends Controller
{
    /**
     * Unified bootstrap & incremental delta sync for Website + Mobile App.
     * Pass ?since=<ISO8601> to fetch only records updated since the last sync.
     */
    public function sync(Request $request): JsonResponse
    {
        $request->validate([
            'since' => 'nullable|date',
        ]);

        $user = $request->user();
        $since = $request->query('since') ? Carbon::parse((string) $request->query('since'))->utc() : null;
        $serverTime = now()->utc()->toIso8601String();

        $ownedOrgIds = Organisation::where('owner_id', $user->id)->pluck('id');
        $memberOrgIds = $user->organisations()->pluck('organisations.id');
        $allOrgIds = $ownedOrgIds->merge($memberOrgIds)->unique()->values();

        $memberRoles = DB::table('organisation_members')
            ->where('user_id', $user->id)
            ->pluck('role', 'organisation_id');

        $organisations = Organisation::whereIn('id', $allOrgIds)
            ->when($since, fn ($q) => $q->where('updated_at', '>=', $since))
            ->get()
            ->map(function (Organisation $org) use ($user, $memberRoles) {
                $myRole = (int) $org->owner_id === (int) $user->id
                    ? 'owner'
                    : ($memberRoles[$org->id] ?? 'member');
                $arr = $org->toArray();
                $arr['my_role'] = $myRole;
                $arr['can_create_tournament'] = in_array($myRole, ['owner', 'admin'], true);

                return $arr;
            })
            ->values();

        $registrations = Registration::with(['tournament:id,slug,title,sport,start_date,end_date,city,status', 'category:id,name'])
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id)
                    ->orWhere('email', $user->email);
            })
            ->when($since, fn ($q) => $q->where('updated_at', '>=', $since))
            ->orderByDesc('updated_at')
            ->get();

        $registeredTournamentIds = Registration::where('user_id', $user->id)
            ->orWhere('email', $user->email)
            ->pluck('tournament_id');

        $allTournamentIds = Tournament::whereIn('organisation_id', $allOrgIds)
            ->pluck('id')
            ->merge($registeredTournamentIds)
            ->unique()
            ->values();

        $tournaments = Tournament::with('organisation:id,slug,name,logo_url')
            ->whereIn('id', $allTournamentIds)
            ->when($since, fn ($q) => $q->where('updated_at', '>=', $since))
            ->orderByDesc('updated_at')
            ->get();

        $matches = FixtureMatch::with(['tournament.organisation', 'category:id,name'])
            ->whereIn('tournament_id', $allTournamentIds)
            ->when($since, fn ($q) => $q->where('updated_at', '>=', $since))
            ->orderBy('scheduled_at')
            ->limit(200)
            ->get()
            ->map(function (FixtureMatch $m) use ($user) {
                $org = $m->tournament?->organisation;
                $arr = $m->toArray();
                $arr['sport'] = $m->tournament?->sport;
                $arr['can_score'] = $org ? OrganisationPermission::hasAtLeast($org, $user, 'scorer') : false;
                $arr['revision'] = (int) ($m->revision ?? 1);
                $arr['score_payload'] = $m->score_payload ?? (object) [];
                $arr['updated_at'] = $m->updated_at?->utc()->toIso8601String();

                return $arr;
            })
            ->values();

        $conductorAuctionIds = DB::table('auction_conductors')
            ->where('user_id', $user->id)
            ->pluck('auction_id');

        $auctions = Auction::where(function ($q) use ($allTournamentIds, $conductorAuctionIds) {
            $q->whereIn('tournament_id', $allTournamentIds)
                ->orWhereIn('id', $conductorAuctionIds);
        })
            ->when($since, fn ($q) => $q->where('updated_at', '>=', $since))
            ->orderByDesc('updated_at')
            ->get();

        $crewProfile = CrewProfile::where('user_id', $user->id)->first();
        $crewBookings = CrewBooking::where(function ($q) use ($user, $crewProfile) {
            $q->where('organizer_id', $user->id);
            if ($crewProfile) {
                $q->orWhere('crew_profile_id', $crewProfile->id);
            }
        })
            ->when($since, fn ($q) => $q->where('updated_at', '>=', $since))
            ->orderByDesc('updated_at')
            ->get();

        return response()->json([
            'server_time' => $serverTime,
            'incremental' => (bool) $since,
            'user' => [
                ...$user->toArray(),
                'profile_complete' => $user->hasCompletedProfile(),
            ],
            'organisations' => $organisations,
            'tournaments' => $tournaments,
            'registrations' => $registrations,
            'matches' => $matches,
            'auctions' => $auctions,
            'crew_profile' => $crewProfile,
            'crew_bookings' => $crewBookings,
            'active_devices_count' => DeviceToken::where('user_id', $user->id)->count(),
            'lookups' => $this->getLookups(),
        ]);
    }

    public function lookups(): JsonResponse
    {
        return response()->json($this->getLookups());
    }

    private function getLookups(): array
    {
        $cities = Tournament::whereNotNull('city')
            ->distinct()
            ->pluck('city')
            ->merge(Organisation::whereNotNull('city')->distinct()->pluck('city'))
            ->map(fn ($c) => trim((string) $c))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $venues = Tournament::whereNotNull('venue')
            ->distinct()
            ->pluck('venue')
            ->merge(DB::table('venues')->whereNotNull('name')->distinct()->pluck('name'))
            ->map(fn ($v) => trim((string) $v))
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        return [
            'sports' => [
                ['value' => 'cricket', 'label' => 'Cricket', 'active' => true],
                ['value' => 'badminton', 'label' => 'Badminton', 'active' => true],
                ['value' => 'football', 'label' => 'Football', 'active' => true],
                ['value' => 'tennis', 'label' => 'Tennis', 'active' => true],
                ['value' => 'pickleball', 'label' => 'Pickleball', 'active' => true],
                ['value' => 'table_tennis', 'label' => 'Table tennis', 'active' => true],
                ['value' => 'squash', 'label' => 'Squash', 'active' => true],
                ['value' => 'kabaddi', 'label' => 'Kabaddi', 'active' => true],
                ['value' => 'padel', 'label' => 'Padel', 'active' => true],
                ['value' => 'carrom', 'label' => 'Carrom', 'active' => true],
                ['value' => 'volleyball', 'label' => 'Volleyball', 'active' => true],
                ['value' => 'basketball', 'label' => 'Basketball', 'active' => true],
                ['value' => 'chess', 'label' => 'Chess', 'active' => true],
                ['value' => 'race_sports', 'label' => 'Race Sports', 'active' => true],
            ],
            'organisation_types' => [
                ['value' => 'club', 'label' => 'Sports Club / Academy'],
                ['value' => 'school', 'label' => 'School'],
                ['value' => 'college', 'label' => 'College'],
                ['value' => 'sports_turf', 'label' => 'Sports Turf / Arena'],
                ['value' => 'association', 'label' => 'Sports Association'],
                ['value' => 'independent_organizer', 'label' => 'Independent Organizer'],
                ['value' => 'corporate', 'label' => 'Corporate Company'],
                ['value' => 'apartment_association', 'label' => 'Apartment Association'],
                ['value' => 'alumni_group', 'label' => 'Alumni Group'],
                ['value' => 'other', 'label' => 'Other'],
            ],
            'formats' => [
                ['value' => 'knockout', 'label' => 'Knockout'],
                ['value' => 'round_robin', 'label' => 'Round robin'],
                ['value' => 'group_knockout', 'label' => 'Group + knockout'],
            ],
            'payment_methods' => [
                ['value' => 'free', 'label' => 'Free'],
                ['value' => 'upi', 'label' => 'UPI'],
                ['value' => 'bank', 'label' => 'Bank'],
                ['value' => 'upi_bank', 'label' => 'UPI and bank'],
                ['value' => 'cash', 'label' => 'Cash'],
                ['value' => 'contact_organiser', 'label' => 'Contact organiser'],
                ['value' => 'razorpay', 'label' => 'Razorpay'],
            ],
            'countries' => [
                'India',
                'United Arab Emirates',
                'United Kingdom',
                'United States',
                'Singapore',
                'Australia',
                'Canada',
                'Malaysia',
            ],
            'cities' => $cities,
            'venues' => $venues,
        ];
    }

    /**
     * Real-time Server-Sent Events (SSE) stream for instant web <-> app sync.
     */
    public function stream(Request $request): StreamedResponse
    {
        $user = $request->user();
        $orgIds = $user->organisations()->pluck('organisations.id')->all();

        return response()->stream(function () use ($user, $orgIds) {
            $lastCursor = $this->computeSyncCursor($user->id, $user->email, $orgIds);
            $startedAt = time();

            echo "event: connected\n";
            echo 'data: ' . json_encode(['server_time' => now()->utc()->toIso8601String(), 'cursor' => $lastCursor]) . "\n\n";
            @ob_flush();
            @flush();

            while (! connection_aborted() && (time() - $startedAt) < 28) {
                sleep(2);
                $nextCursor = $this->computeSyncCursor($user->id, $user->email, $orgIds);
                if ($nextCursor !== $lastCursor) {
                    $lastCursor = $nextCursor;
                    echo "event: sync\n";
                    echo 'data: ' . json_encode(['changed' => true, 'server_time' => now()->utc()->toIso8601String(), 'cursor' => $nextCursor]) . "\n\n";
                } else {
                    echo ": keepalive\n\n";
                }
                @ob_flush();
                @flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /**
     * Register a mobile or web push token so website actions notify the app instantly.
     */
    public function registerDevice(Request $request): JsonResponse
    {
        $data = $request->validate([
            'token' => 'required|string|max:512',
            'platform' => 'required|in:ios,android,web',
            'device_name' => 'nullable|string|max:120',
            'app_version' => 'nullable|string|max:40',
        ]);

        $device = DeviceToken::updateOrCreate(
            ['token' => $data['token']],
            [
                'user_id' => $request->user()->id,
                'platform' => $data['platform'],
                'device_name' => $data['device_name'] ?? null,
                'app_version' => $data['app_version'] ?? null,
                'last_seen_at' => now(),
            ]
        );

        return response()->json(['device' => $device], 201);
    }

    public function unregisterDevice(Request $request, string $token): JsonResponse
    {
        DeviceToken::where('user_id', $request->user()->id)
            ->where('token', $token)
            ->delete();

        return response()->json(['message' => 'Device unregistered.']);
    }

    private function computeSyncCursor(int $userId, string $email, array $orgIds): string
    {
        $userTs = DB::table('users')->where('id', $userId)->value('updated_at');
        $regTs = DB::table('registrations')
            ->where(fn ($q) => $q->where('user_id', $userId)->orWhere('email', $email))
            ->max('updated_at');
        $tournTs = empty($orgIds)
            ? null
            : DB::table('tournaments')->whereIn('organisation_id', $orgIds)->max('updated_at');

        return implode('|', [(string) $userTs, (string) $regTs, (string) $tournTs]);
    }
}
