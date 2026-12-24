<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\JwtService;
use App\Support\ImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private readonly JwtService $jwt) {}

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['boolean'],
        ]);

        $user = User::with('role.permissions')->where('email', $data['email'])->first();

        // Pesan sengaja sama agar tidak membocorkan email mana yang terdaftar.
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Email atau password salah.']);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'Akun Anda dinonaktifkan. Hubungi admin.']);
        }

        $user->update(['last_login_at' => now()]);
        ActivityLog::record('auth.login', 'Login ke dashboard', $user, userId: $user->id);

        return response()
            ->json(['data' => new UserResource($user)])
            ->withCookie($this->jwt->issueCookie($user, (bool) ($data['remember'] ?? false)));
    }

    public function logout(Request $request): JsonResponse
    {
        if ($user = $this->jwt->userFromRequest($request)) {
            ActivityLog::record('auth.logout', 'Logout dari dashboard', $user, userId: $user->id);
        }

        $this->jwt->revoke($request);

        return response()->json(['message' => 'Berhasil logout.'])->withCookie($this->jwt->forgetCookie());
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json(['data' => new UserResource($request->user())]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();
        $emailChanged = strtolower((string) $request->input('email')) !== strtolower($user->email);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($user)],
            'current_password' => [Rule::requiredIf($emailChanged), 'nullable', 'string'],
        ]);

        if ($emailChanged) {
            $this->ensurePassword($user, $data['current_password']);
        }

        $user->update(['name' => $data['name'], 'email' => $data['email']]);
        ActivityLog::record('profile.update', 'Memperbarui profil', $user);

        return response()->json(['data' => new UserResource($user), 'message' => 'Profil diperbarui.']);
    }

    public function updatePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        $user = $request->user();
        $this->ensurePassword($user, $data['current_password']);

        $remember = $this->jwt->isRemembered($request);
        $user->password = $data['password'];
        $user->token_version++; // Mengeluarkan semua perangkat lain.
        $user->save();
        ActivityLog::record('profile.password', 'Mengganti password', $user);

        return response()
            ->json(['message' => 'Password diperbarui. Perangkat lain telah dikeluarkan.'])
            ->withCookie($this->jwt->issueCookie($user, $remember));
    }

    public function updateAvatar(Request $request): JsonResponse
    {
        $request->validate(['image' => ImageStorage::RULES]);

        $user = $request->user();
        $user->update(['avatar_path' => ImageStorage::replace($request->file('image'), 'avatars', $user->avatar_path)]);

        return response()->json(['data' => new UserResource($user), 'message' => 'Foto profil diperbarui.']);
    }

    private function ensurePassword(User $user, ?string $password): void
    {
        if (! Hash::check((string) $password, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Password saat ini salah.']);
        }
    }
}
