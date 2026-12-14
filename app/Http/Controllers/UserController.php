<?php

namespace App\Http\Controllers;

use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Models\Therapist;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';
        $role = $request->query('role');
        $role = in_array($role, ['admin', 'cashier', 'therapist'], true) ? $role : '';

        $users = User::query()
            ->with('therapist')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('username', 'like', '%'.$search.'%');
                });
            })
            ->when($role !== '', fn (Builder $query): Builder => $query->where('role', $role))
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        $therapistProfiles = Therapist::query()
            ->where(function (Builder $query) use ($users): void {
                $query->where(function (Builder $query): void {
                    $query->active()->whereNull('user_id');
                })->orWhereIn('user_id', $users->getCollection()->modelKeys());
            })
            ->orderBy('therapist_name')
            ->get();

        return view('users', compact('users', 'search', 'role', 'therapistProfiles'));
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $attributes = Arr::only($validated, ['name', 'username', 'password', 'role']);
        $therapistId = isset($validated['therapist_id']) ? (int) $validated['therapist_id'] : null;

        DB::transaction(function () use ($attributes, $therapistId): void {
            $therapist = null;

            if ($attributes['role'] === 'therapist') {
                $therapist = Therapist::query()
                    ->active()
                    ->whereNull('user_id')
                    ->lockForUpdate()
                    ->find($therapistId);

                if ($therapist === null) {
                    throw ValidationException::withMessages([
                        'therapist_id' => 'The selected therapist profile is no longer available.',
                    ]);
                }
            }

            $user = User::create($attributes);

            if ($therapist !== null) {
                $therapist->user()->associate($user);
                $therapist->save();
            }
        });

        return redirect()->route('users')->with('success', 'User created successfully.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $validated = $request->validated();
        $attributes = Arr::only($validated, ['name', 'username', 'role']);
        $therapistId = isset($validated['therapist_id']) ? (int) $validated['therapist_id'] : null;

        if ($request->filled('password')) {
            $attributes['password'] = $validated['password'];
        }

        $result = DB::transaction(function () use ($user, $attributes, $therapistId): array {
            $activeAdmins = $this->lockActiveAdmins();
            $currentUser = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ((int) Auth::id() === (int) $currentUser->getKey() && $currentUser->role !== $attributes['role']) {
                return ['type' => 'error', 'message' => 'You cannot change your own role.'];
            }

            if ($currentUser->is_active && $currentUser->role === 'admin' && $attributes['role'] !== 'admin' && $activeAdmins->count() <= 1) {
                return ['type' => 'error', 'message' => 'The last active administrator cannot be demoted.'];
            }

            $currentTherapist = Therapist::query()
                ->where('user_id', $currentUser->getKey())
                ->lockForUpdate()
                ->first();
            $targetTherapist = null;

            if ($attributes['role'] === 'therapist') {
                $targetTherapist = Therapist::query()
                    ->where(function (Builder $query) use ($currentUser): void {
                        $query->where(function (Builder $query): void {
                            $query->active()->whereNull('user_id');
                        })->orWhere('user_id', $currentUser->getKey());
                    })
                    ->lockForUpdate()
                    ->find($therapistId);

                if ($targetTherapist === null) {
                    throw ValidationException::withMessages([
                        'therapist_id' => 'The selected therapist profile is no longer available.',
                    ]);
                }
            }

            $currentUser->update($attributes);

            if ($currentTherapist?->getKey() !== $targetTherapist?->getKey()) {
                if ($currentTherapist !== null) {
                    $currentTherapist->user()->dissociate();
                    $currentTherapist->save();
                }

                if ($targetTherapist !== null) {
                    $targetTherapist->user()->associate($currentUser);
                    $targetTherapist->save();
                }
            }

            return ['type' => 'success', 'message' => 'User updated successfully.'];
        });

        return redirect()->route('users')->with($result['type'], $result['message']);
    }

    public function toggle(User $user): RedirectResponse
    {
        $result = DB::transaction(function () use ($user): array {
            $activeAdmins = $this->lockActiveAdmins();
            $currentUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $willBeActive = ! $currentUser->is_active;

            if (! $willBeActive && (int) Auth::id() === (int) $currentUser->getKey()) {
                return ['type' => 'error', 'message' => 'You cannot deactivate your own account.'];
            }

            if (! $willBeActive && $currentUser->role === 'admin' && $activeAdmins->count() <= 1) {
                return ['type' => 'error', 'message' => 'The last active administrator cannot be deactivated.'];
            }

            $currentUser->update(['is_active' => $willBeActive]);

            return [
                'type' => 'success',
                'message' => $willBeActive ? 'User activated successfully.' : 'User deactivated successfully.',
            ];
        });

        return redirect()->route('users')->with($result['type'], $result['message']);
    }

    public function destroy(User $user): RedirectResponse
    {
        $result = DB::transaction(function () use ($user): array {
            $activeAdmins = $this->lockActiveAdmins();
            $currentUser = User::query()->lockForUpdate()->findOrFail($user->getKey());

            if ((int) Auth::id() === (int) $currentUser->getKey()) {
                return ['type' => 'error', 'message' => 'You cannot deactivate your own account.'];
            }

            if ($currentUser->is_active && $currentUser->role === 'admin' && $activeAdmins->count() <= 1) {
                return ['type' => 'error', 'message' => 'The last active administrator cannot be deactivated.'];
            }

            $currentUser->update(['is_active' => false]);

            return ['type' => 'success', 'message' => 'User deactivated successfully.'];
        });

        return redirect()->route('users')->with($result['type'], $result['message']);
    }

    private function lockActiveAdmins(): EloquentCollection
    {
        return User::query()
            ->where('role', 'admin')
            ->where('is_active', true)
            ->orderBy('id')
            ->lockForUpdate()
            ->get(['id']);
    }
}
