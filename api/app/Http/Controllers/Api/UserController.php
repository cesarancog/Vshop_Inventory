<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** User accounts and role permissions. */
class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'role_id' => ['nullable', 'integer'],
        ]);

        return response()->json(
            User::query()->with('role:id,name,slug')
                ->when($filters['search'] ?? null, fn ($q, $term) => $this->search($q, $term, ['name', 'email']))
                ->when($filters['role_id'] ?? null, fn ($q, $id) => $q->where('role_id', $id))
                ->orderBy('name')
                ->paginate($this->perPage($request)),
        );
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $user = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']]);
        $user->role_id = $data['role_id'];
        $user->is_active = $data['is_active'];
        $user->save();

        $this->audit->log('user.created', "Created user {$user->email}", $user, new: $data);

        return response()->json(['data' => $user->load('role:id,name,slug')], 201);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);

        DB::transaction(function () use ($data, $request, $user) {
            // Locking the admin rows serialises "last administrator" checks.
            $adminRole = Role::query()->where('slug', Role::ADMIN)->value('id');
            $activeAdmins = User::query()->where('role_id', $adminRole)->where('is_active', true)->lockForUpdate()->pluck('id');

            $losesAdmin = $activeAdmins->contains($user->id)
                && ((int) $data['role_id'] !== (int) $adminRole || ! $data['is_active']);

            if ($user->is($request->user()) && ((int) $data['role_id'] !== (int) $user->role_id || ! $data['is_active'])) {
                throw new BusinessRuleException('You cannot change your own role or deactivate your own account.');
            }

            if ($losesAdmin && $activeAdmins->count() <= 1) {
                throw new BusinessRuleException('At least one active administrator is required.');
            }

            $original = $user->getOriginal();
            $passwordChanged = ! empty($data['password']);

            $user->fill(['name' => $data['name'], 'email' => $data['email']]);
            $user->role_id = $data['role_id'];
            $user->is_active = $data['is_active'];

            if ($passwordChanged) {
                $user->password = $data['password'];
            }

            $revoke = $passwordChanged || ! $data['is_active'] || $user->isDirty('role_id');
            $user->save();

            // Force a fresh sign-in after security relevant changes.
            if ($revoke && ! $user->is($request->user())) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
                $user->forceFill(['remember_token' => null])->saveQuietly();
            }

            $this->audit->logChanges('user.updated', "Updated user {$user->email}".($passwordChanged ? ' (password reset)' : ''), $user, $original);
        });

        return response()->json(['data' => $user->fresh('role:id,name,slug')]);
    }

    public function roles()
    {
        return response()->json([
            'roles' => Role::query()->with('permissions:id,slug')->withCount('users')->orderBy('id')->get()
                ->map(fn (Role $role) => [
                    'id' => $role->id,
                    'name' => $role->name,
                    'slug' => $role->slug,
                    'description' => $role->description,
                    'max_discount_percent' => (float) $role->max_discount_percent,
                    'users_count' => $role->users_count,
                    'permissions' => $role->slug === Role::ADMIN
                        ? Permission::query()->pluck('slug')
                        : $role->permissions->pluck('slug'),
                ]),
            'permissions' => Permission::query()->orderBy('id')->get(['slug', 'name', 'group']),
        ]);
    }

    public function updateRole(Request $request, Role $role)
    {
        if ($role->slug === Role::ADMIN) {
            throw new BusinessRuleException('The administrator role always has every permission.');
        }

        $data = $request->validate([
            'max_discount_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'slug')->whereNotIn('slug', ['users.manage', 'settings.manage'])],
        ], ['permissions.*.exists' => 'User and settings management are reserved for administrators.']);

        DB::transaction(function () use ($data, $role) {
            $before = $role->permissions()->pluck('slug')->sort()->values()->all();
            $oldLimit = $role->max_discount_percent;
            $role->update(['max_discount_percent' => $data['max_discount_percent']]);
            $role->permissions()->sync(Permission::query()->whereIn('slug', $data['permissions'])->pluck('id'));

            $this->audit->log('role.updated', "Updated permissions of the {$role->name} role", $role,
                ['permissions' => $before, 'max_discount_percent' => $oldLimit],
                ['permissions' => $data['permissions'], 'max_discount_percent' => $data['max_discount_percent']]);
        });

        return $this->roles();
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($user)],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::defaults()],
            'role_id' => ['required', 'integer', 'exists:roles,id'],
            'is_active' => ['required', 'boolean'],
        ]);
    }
}
