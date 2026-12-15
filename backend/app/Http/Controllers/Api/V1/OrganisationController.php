<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\Organisation;
use App\Models\User;
use App\Services\OrganisationPermission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrganisationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Organisation::withCount('tournaments')->orderByDesc('members_count');
        if ($request->has('page')) {
            $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
            $p = $query->paginate($perPage);
            return response()->json([
                'data' => $p->items(),
                'meta' => [
                    'current_page' => $p->currentPage(),
                    'per_page' => $p->perPage(),
                    'total' => $p->total(),
                    'last_page' => $p->lastPage(),
                ],
            ]);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function myOrganisations(Request $request): JsonResponse
    {
        $user = $request->user();
        $memberRoles = DB::table('organisation_members')
            ->where('user_id', $user->id)
            ->pluck('role', 'organisation_id');

        $orgs = Organisation::withCount('tournaments')
            ->where('owner_id', $user->id)
            ->orWhereIn('id', $memberRoles->keys())
            ->orderByDesc('updated_at')
            ->get()
            ->map(function (Organisation $org) use ($user, $memberRoles) {
                $role = (int) $org->owner_id === (int) $user->id
                    ? 'owner'
                    : ($memberRoles[$org->id] ?? 'member');
                return [
                    ...$org->toArray(),
                    'my_role' => $role,
                ];
            });

        return response()->json(['data' => $orgs]);
    }

    public function myCommunities(Request $request): JsonResponse
    {
        $user = $request->user();
        $rows = DB::table('organisation_members')
            ->where('user_id', $user->id)
            ->pluck('role', 'organisation_id');

        $orgs = Organisation::withCount('tournaments')
            ->whereIn('id', $rows->keys())
            ->get()
            ->map(fn (Organisation $org) => [
                ...$org->toArray(),
                'my_role' => (int) $org->owner_id === (int) $user->id ? 'owner' : ($rows[$org->id] ?? 'member'),
            ]);

        return response()->json(['data' => $orgs]);
    }

    public function show(Request $request, string $slug): JsonResponse
    {
        $org = Organisation::where('slug', $slug)
            ->withCount('tournaments')
            ->with(['tournaments' => fn ($q) => $q->with('categories')->latest('start_date')])
            ->firstOrFail();

        $user = $request->user('sanctum');
        $myRole = $user ? OrganisationPermission::roleForUser($org, $user) : null;

        return response()->json([
            'data' => [
                ...$org->toArray(),
                'my_role' => $myRole,
                'is_member' => $myRole !== null,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:140',
            'slug' => 'nullable|string|max:140|alpha_dash|unique:organisations,slug',
            'type' => 'nullable|string|max:50',
            'sport_focus' => 'nullable|string|max:80',
            'sports' => 'nullable|array',
            'city' => 'required|string|max:100',
            'description' => 'nullable|string|max:2000',
            'logo_url' => 'nullable|string|max:500',
            'banner_url' => 'nullable|string|max:500',
            'contacts' => 'nullable|array',
            'social_links' => 'nullable|array',
        ]);

        $user = $request->user();
        $slug = $data['slug'] ?? (Str::slug($data['name']) . '-' . Str::lower(Str::random(4)));
        $sports = ! empty($data['sports'])
            ? $data['sports']
            : (! empty($data['sport_focus']) ? [$data['sport_focus']] : ['Multi-Sport']);

        $org = DB::transaction(function () use ($data, $user, $slug, $sports) {
            $org = Organisation::create([
                'owner_id' => $user->id,
                'name' => $data['name'],
                'slug' => $slug,
                'type' => $data['type'] ?? 'club',
                'sport_focus' => $data['sport_focus'] ?? ($sports[0] ?? 'Multi-Sport'),
                'sports' => $sports,
                'city' => $data['city'],
                'description' => $data['description'] ?? null,
                'logo_url' => $data['logo_url'] ?? null,
                'banner_url' => $data['banner_url'] ?? null,
                'contacts' => $data['contacts'] ?? null,
                'social_links' => $data['social_links'] ?? null,
                'join_code' => strtoupper(Str::random(8)),
                'members_count' => 1,
            ]);

            DB::table('organisation_members')->insert([
                'organisation_id' => $org->id,
                'user_id' => $user->id,
                'role' => 'owner',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $org;
        });

        $orgData = $org->toArray();
        $orgData['my_role'] = 'owner';
        $orgData['can_create_tournament'] = true;

        return response()->json(['data' => $orgData], 201);
    }

    public function update(Request $request, string $slug): JsonResponse
    {
        $org = Organisation::where('slug', $slug)->firstOrFail();
        OrganisationPermission::authorize($org, $request->user(), 'admin');

        $data = $request->validate([
            'name' => 'sometimes|required|string|max:140',
            'slug' => ['sometimes', 'required', 'string', 'max:140', 'alpha_dash', Rule::unique('organisations', 'slug')->ignore($org->id)],
            'type' => 'sometimes|required|string|max:50',
            'city' => 'sometimes|required|string|max:100',
            'description' => 'nullable|string|max:2000',
            'sports' => 'nullable|array',
            'logo_url' => 'nullable|string|max:500',
            'banner_url' => 'nullable|string|max:500',
            'contacts' => 'nullable|array',
            'social_links' => 'nullable|array',
        ]);

        $sports = $data['sports'] ?? $org->sports ?? [];
        $org->update([
            ...$data,
            'sport_focus' => $sports[0] ?? $org->sport_focus,
        ]);

        return response()->json(['data' => $org->fresh()]);
    }

    public function follow(Request $request, string $slug): JsonResponse
    {
        $org = Organisation::where('slug', $slug)->firstOrFail();
        $this->attachMember($org, $request->user()->id, 'member');

        return response()->json([
            'members_count' => $org->fresh()->members_count,
            'is_member' => true,
        ]);
    }

    public function leave(Request $request, string $slug): JsonResponse
    {
        $org = Organisation::where('slug', $slug)->firstOrFail();
        $user = $request->user();

        if ((int) $org->owner_id === (int) $user->id) {
            throw ValidationException::withMessages(['owner' => 'Organisation owner cannot leave without transferring ownership.']);
        }

        $deleted = DB::table('organisation_members')
            ->where('organisation_id', $org->id)
            ->where('user_id', $user->id)
            ->delete();

        if ($deleted && $org->members_count > 0) {
            $org->decrement('members_count');
        }

        return response()->json(['is_member' => false, 'members_count' => $org->fresh()->members_count]);
    }

    public function joinByCode(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => 'required|string|max:32']);
        $code = strtoupper(trim($data['code']));

        $org = Organisation::where('join_code', $code)->first();
        $role = 'member';

        if (! $org) {
            $inv = Invitation::where('code', $code)->first();
            if (! $inv || ($inv->expires_at && now()->greaterThan($inv->expires_at)) || ($inv->max_uses && $inv->uses_count >= $inv->max_uses)) {
                throw ValidationException::withMessages(['code' => 'Invalid or expired join/invite code.']);
            }
            $org = $inv->organisation;
            $role = $inv->role;
            $inv->increment('uses_count');
        }

        $this->attachMember($org, $request->user()->id, $role);

        return response()->json(['data' => $org->fresh(), 'joined' => true]);
    }

    public function members(Request $request, string $slug): JsonResponse
    {
        $org = Organisation::where('slug', $slug)->firstOrFail();
        OrganisationPermission::authorize($org, $request->user(), 'member');

        $q = trim((string) $request->query('q', ''));
        $role = trim((string) $request->query('role', ''));

        $query = $org->members()->select('users.id', 'users.name', 'users.email', 'users.handle', 'users.athlete_id', 'users.photo_url');
        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('users.name', 'like', "%{$q}%")
                    ->orWhere('users.handle', 'like', "%{$q}%")
                    ->orWhere('users.athlete_id', 'like', "%{$q}%")
                    ->orWhere('users.email', 'like', "%{$q}%");
            });
        }
        if ($role !== '') {
            $query->wherePivot('role', $role);
        }

        if ($request->has('page')) {
            $perPage = min(100, max(1, (int) $request->query('per_page', 15)));
            $p = $query->paginate($perPage);
            $members = collect($p->items())->map(fn ($u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'handle' => $u->handle,
                'athlete_id' => $u->athlete_id,
                'photo_url' => $u->photo_url,
                'role' => $u->pivot->role,
            ]);
            return response()->json([
                'data' => $members,
                'meta' => [
                    'current_page' => $p->currentPage(),
                    'per_page' => $p->perPage(),
                    'total' => $p->total(),
                    'last_page' => $p->lastPage(),
                ],
                'join_code' => $org->join_code,
                'my_role' => OrganisationPermission::roleForUser($org, $request->user()),
            ]);
        }

        $members = $query->get()->map(fn ($u) => [
            'id' => $u->id,
            'name' => $u->name,
            'email' => $u->email,
            'handle' => $u->handle,
            'athlete_id' => $u->athlete_id,
            'photo_url' => $u->photo_url,
            'role' => $u->pivot->role,
        ]);

        return response()->json([
            'data' => $members,
            'join_code' => $org->join_code,
            'my_role' => OrganisationPermission::roleForUser($org, $request->user()),
        ]);
    }

    public function addMember(Request $request, string $slug): JsonResponse
    {
        $org = Organisation::where('slug', $slug)->firstOrFail();
        OrganisationPermission::authorize($org, $request->user(), 'admin');

        $data = $request->validate([
            'identifier' => 'required|string|max:160',
            'role' => 'required|in:admin,moderator,scorer,member',
        ]);

        $idVal = trim($data['identifier']);
        $target = User::where('email', $idVal)
            ->orWhere('handle', ltrim(strtolower($idVal), '@'))
            ->orWhere('athlete_id', strtoupper($idVal))
            ->first();

        if (! $target) {
            throw ValidationException::withMessages(['identifier' => 'No user found with that handle, Athlete ID, or email.']);
        }

        $this->attachMember($org, $target->id, $data['role']);

        return response()->json(['message' => "{$target->name} added as {$data['role']}."], 201);
    }

    public function updateMemberRole(Request $request, string $slug, int $userId): JsonResponse
    {
        $org = Organisation::where('slug', $slug)->firstOrFail();
        OrganisationPermission::authorize($org, $request->user(), 'admin');

        if ((int) $org->owner_id === $userId) {
            throw ValidationException::withMessages(['role' => 'Cannot change the role of the organisation owner.']);
        }

        $data = $request->validate(['role' => 'required|in:admin,moderator,scorer,member']);
        DB::table('organisation_members')
            ->where('organisation_id', $org->id)
            ->where('user_id', $userId)
            ->update(['role' => $data['role'], 'updated_at' => now()]);

        return response()->json(['message' => 'Role updated.']);
    }

    public function removeMember(Request $request, string $slug, int $userId): JsonResponse
    {
        $org = Organisation::where('slug', $slug)->firstOrFail();
        OrganisationPermission::authorize($org, $request->user(), 'admin');

        if ((int) $org->owner_id === $userId) {
            throw ValidationException::withMessages(['member' => 'Cannot remove the organisation owner.']);
        }

        $deleted = DB::table('organisation_members')
            ->where('organisation_id', $org->id)
            ->where('user_id', $userId)
            ->delete();

        if ($deleted && $org->members_count > 0) {
            $org->decrement('members_count');
        }

        return response()->json(['message' => 'Member removed.']);
    }

    public function createInvite(Request $request, string $slug): JsonResponse
    {
        $org = Organisation::where('slug', $slug)->firstOrFail();
        OrganisationPermission::authorize($org, $request->user(), 'admin');

        $data = $request->validate([
            'role' => 'nullable|in:admin,moderator,scorer,member',
            'max_uses' => 'nullable|integer|min:1|max:500',
        ]);

        $inv = Invitation::create([
            'organisation_id' => $org->id,
            'invited_by' => $request->user()->id,
            'code' => strtoupper(Str::random(10)),
            'role' => $data['role'] ?? 'member',
            'max_uses' => $data['max_uses'] ?? null,
            'expires_at' => now()->addDays(14),
        ]);

        return response()->json(['data' => $inv], 201);
    }

    private function attachMember(Organisation $org, int $userId, string $role): void
    {
        $exists = DB::table('organisation_members')
            ->where('organisation_id', $org->id)
            ->where('user_id', $userId)
            ->exists();

        if (! $exists) {
            DB::table('organisation_members')->insert([
                'organisation_id' => $org->id,
                'user_id' => $userId,
                'role' => $role,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $org->increment('members_count');
        }
    }
}
