<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AdminAccounts
{
    public function __construct(private WorkerIdentity $identity) {}

    public function create(User $actor, array $data): User
    {
        try {
            return DB::transaction(function () use ($actor, $data) {
                $data['password'] = Hash::make($data['password']);
                $user = new User(array_intersect_key($data, array_flip(['name', 'email', 'phone', 'password'])));
                if (! empty($data['activate'])) {
                    $user->forceFill(['email_verified_at' => now()]);
                }
                $user->save();
                AccountActivity::record($user, 'created', 'admin', $actor);
                if ($user->hasVerifiedEmail()) {
                    AccountActivity::record($user, 'activated', 'admin', $actor);
                }

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email này đã được sử dụng.']);
        }
    }

    public function update(User $actor, int $id, array $data): User
    {
        try {
            return DB::transaction(function () use ($actor, $id, $data) {
                $user = $this->editable($id, lock: true);
                $emailChanged = $data['email'] !== $user->email;
                $passwordChanged = ! empty($data['password']);
                if ($emailChanged || $passwordChanged) {
                    $this->revokeAccess($user);
                }
                $user->fill(['name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null]);
                if ($emailChanged) {
                    $user->email_verified_at = null;
                }
                if ($passwordChanged) {
                    $user->password = Hash::make($data['password']);
                }
                if ($user->isDirty()) {
                    $user->save();
                    AccountActivity::record($user, 'updated', 'admin', $actor);
                }

                return $user;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email này đã được sử dụng.']);
        }
    }

    public function activate(User $actor, int $id): User
    {
        return DB::transaction(function () use ($actor, $id) {
            $user = $this->editable($id, lock: true);
            if (! $user->hasVerifiedEmail()) {
                $user->markEmailAsVerified();
                AccountActivity::record($user, 'activated', 'admin', $actor);
            }

            return $user;
        }, attempts: 3);
    }

    public function suspend(User $actor, int $id, bool $suspend): User
    {
        return DB::transaction(function () use ($actor, $id, $suspend) {
            $user = User::lockForUpdate()->findOrFail($id);
            abort_if($user->is_admin, 409, 'Tài khoản quản trị được quản lý từ máy chủ.');
            if ($suspend !== ($user->suspended_at !== null)) {
                $user->suspended_at = $suspend ? now() : null;
                if ($suspend) {
                    $this->revokeAccess($user);
                }
                $user->save();
                AccountActivity::record($user, $suspend ? 'suspended' : 'unsuspended', 'admin', $actor);
            }

            return $user;
        }, attempts: 3);
    }

    public function delete(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id) {
            $user = $this->editable($id, lock: true);
            $this->revokeAccess($user);
            $user->suspended_at ??= now();
            $user->save();
            $this->identity->delete($user->id);
            $user->delete();
            AccountActivity::record($user, 'deleted', 'admin', $actor);
        }, attempts: 3);
    }

    public function editable(int $id, bool $lock = false): User
    {
        $query = User::query();
        $user = ($lock ? $query->lockForUpdate() : $query)->findOrFail($id);
        abort_if($user->is_admin, 403, 'Tài khoản quản trị được quản lý từ máy chủ.');

        return $user;
    }

    private function revokeAccess(User $user): void
    {
        $user->remember_token = null;
        $user->tokens()->delete();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Password::deleteToken($user);
    }
}
