<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\EmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;

class EmployeeController extends Controller
{
    private const RELATIONS = ['role', 'employee'];

    public function index(): JsonResponse
    {
        return response()->json(['data' => EmployeeResource::collection(User::with(self::RELATIONS)->orderBy('name')->get())]);
    }

    public function roles(): JsonResponse
    {
        return response()->json(['data' => Role::with('permissions:id,name,label')->orderBy('id')->get()->map(fn (Role $role) => [
            'name' => $role->name,
            'label' => $role->label,
            'permissions' => $role->permissions->pluck('label'),
        ])]);
    }

    public function store(EmployeeRequest $request): JsonResponse
    {
        $data = $request->validated();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                ...Arr::only($data, ['name', 'email', 'password']),
                'role_id' => $this->roleId($data['role']),
            ]);
            $user->employee()->create(Arr::only($data, ['phone', 'position', 'joined_at']));

            return $user;
        });
        ActivityLog::record('employee.create', "Menambah karyawan {$user->name}", $user, ['role' => $data['role']]);

        return $this->respond($user, 'Karyawan ditambahkan.', 201);
    }

    public function update(EmployeeRequest $request, User $user): JsonResponse
    {
        $data = $request->validated();
        $roleId = $this->roleId($data['role']);
        $roleChanged = $roleId !== $user->role_id;

        if ($roleChanged) {
            $this->guardSelf($request, $user, 'Anda tidak dapat mengubah role akun sendiri.');
        }

        DB::transaction(function () use ($user, $data, $roleId, $roleChanged) {
            $user->fill([...Arr::only($data, ['name', 'email']), 'role_id' => $roleId]);
            $user->token_version += $roleChanged ? 1 : 0; // Paksa login ulang dengan hak akses baru.
            $user->save();
            $user->employee()->updateOrCreate([], Arr::only($data, ['phone', 'position', 'joined_at']));
        });
        ActivityLog::record('employee.update', "Mengubah data karyawan {$user->name}", $user, ['role' => $data['role']]);

        return $this->respond($user, 'Data karyawan diperbarui.');
    }

    public function updateStatus(Request $request, User $user): JsonResponse
    {
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $this->guardSelf($request, $user, 'Anda tidak dapat menonaktifkan akun sendiri.');

        $user->is_active = $active;
        $user->token_version++;
        $user->save();
        ActivityLog::record('employee.status', ($active ? 'Mengaktifkan' : 'Menonaktifkan')." akun {$user->name}", $user);

        return $this->respond($user, $active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        $data = $request->validate(['password' => ['required', Password::min(8)->letters()->numbers()]]);
        $this->guardSelf($request, $user, 'Ganti password Anda sendiri melalui menu Profile.');

        $user->password = $data['password'];
        $user->token_version++;
        $user->save();
        ActivityLog::record('employee.password', "Mereset password {$user->name}", $user);

        return $this->respond($user, 'Password berhasil direset.');
    }

    public function activities(User $user): JsonResponse
    {
        return response()->json(['data' => $user->activityLogs()->latest('id')->limit(100)->get()->map(fn (ActivityLog $log) => [
            'id' => $log->id,
            'action' => $log->action,
            'description' => $log->description,
            'properties' => $log->properties,
            'created_at' => $log->created_at->toIso8601String(),
        ])]);
    }

    /** Karena admin tidak bisa mengubah dirinya sendiri, selalu tersisa minimal satu admin aktif. */
    private function guardSelf(Request $request, User $user, string $message): void
    {
        if ($request->user()->is($user)) {
            throw new BusinessException($message, 'self_action');
        }
    }

    private function roleId(string $name): int
    {
        return Role::where('name', $name)->value('id');
    }

    private function respond(User $user, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['data' => new EmployeeResource($user->load(self::RELATIONS)), 'message' => $message], $status);
    }
}
