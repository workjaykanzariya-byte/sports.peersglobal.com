<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Mail\PeersTransactionalMail;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
            'handle' => 'nullable|string|max:60|alpha_dash|unique:users,handle',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'handle' => $data['handle'] ?? $this->uniqueHandle($data['name']),
            'athlete_id' => $this->uniqueAthleteId(),
        ]);

        $token = $user->createToken($data['device_name'] ?? 'peers-sports-web')->plainTextToken;

        return response()->json([
            'user' => $this->serializeUser($user),
            'token' => $token,
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
            'device_name' => 'nullable|string|max:100',
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if (! $user->athlete_id) {
            $user->update([
                'athlete_id' => $this->uniqueAthleteId(),
                'handle' => $user->handle ?: $this->uniqueHandle($user->name),
            ]);
        }

        $token = $user->createToken($data['device_name'] ?? 'peers-sports-web')->plainTextToken;

        return response()->json([
            'user' => $this->serializeUser($user->fresh()),
            'token' => $token,
        ]);
    }

    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
        ]);

        $user = User::where('email', $data['email'])->first();
        if (! $user) {
            return response()->json([
                'message' => 'If an account exists for that email, a reset link has been generated.',
            ]);
        }

        $plainToken = Str::random(40);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $user->email],
            ['token' => Hash::make($plainToken), 'created_at' => now()]
        );

        Mail::to($user->email)->send(new PeersTransactionalMail(
            'Peers Sports Password Reset',
            "Hi {$user->name},\n\nUse this password reset token: {$plainToken}"
        ));

        return response()->json([
            'message' => 'Password reset token generated. Check your email or use the reset form.',
            'reset_hint_ready' => true,
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'token' => 'required|string',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $record = DB::table('password_reset_tokens')->where('email', $data['email'])->first();
        if (! $record || ! Hash::check($data['token'], $record->token)) {
            throw ValidationException::withMessages([
                'token' => ['Invalid or expired password reset token.'],
            ]);
        }

        $user = User::where('email', $data['email'])->firstOrFail();
        $user->update(['password' => Hash::make($data['password'])]);
        DB::table('password_reset_tokens')->where('email', $data['email'])->delete();

        return response()->json(['message' => 'Password updated. You can now sign in.']);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['user' => $this->serializeUser($request->user())]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'sometimes|required|string|max:120',
            'email' => ['sometimes', 'required', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'handle' => ['sometimes', 'required', 'string', 'max:60', 'alpha_dash', Rule::unique('users', 'handle')->ignore($user->id)],
            'photo_url' => 'nullable|string|max:500',
        ]);

        if (isset($data['handle'])) {
            $data['handle'] = strtolower($data['handle']);
        }

        $user->update([
            ...$data,
            'athlete_id' => $user->athlete_id ?: $this->uniqueAthleteId(),
        ]);

        return response()->json(['user' => $this->serializeUser($user->fresh())]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();
        return response()->json(['message' => 'Logged out.']);
    }

    public function sessions(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentId = $user->currentAccessToken()?->id;

        $sessions = $user->tokens()
            ->orderByDesc('last_used_at')
            ->get(['id', 'name', 'last_used_at', 'created_at'])
            ->map(fn ($t) => [
                'id' => $t->id,
                'name' => $t->name,
                'last_used_at' => $t->last_used_at,
                'created_at' => $t->created_at,
                'is_current' => $t->id === $currentId,
            ]);

        return response()->json(['sessions' => $sessions]);
    }

    public function revokeSession(Request $request, int $id): JsonResponse
    {
        $deleted = $request->user()->tokens()->where('id', $id)->delete();
        if (! $deleted) {
            return response()->json(['message' => 'Session not found.'], 404);
        }

        return response()->json(['message' => 'Session revoked.']);
    }

    private function uniqueHandle(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'athlete';
        $candidate = strtolower(substr($base, 0, 24));
        while (User::where('handle', $candidate)->exists()) {
            $candidate = strtolower(substr($base, 0, 18)) . '_' . random_int(100, 9999);
        }
        return $candidate;
    }

    private function uniqueAthleteId(): string
    {
        do {
            $code = 'PS-' . strtoupper(Str::random(6));
        } while (User::where('athlete_id', $code)->exists());

        return $code;
    }

    private function serializeUser(User $user): array
    {
        return [
            ...$user->toArray(),
            'profile_complete' => $user->hasCompletedProfile(),
        ];
    }
}
