<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AccountRegistration
{
    public function __construct(private WorkerProfiles $profiles, private UserAvatars $avatars) {}

    public function rules(array $passwordRules): array
    {
        return [
            'name' => 'required|string|max:120',
            'email' => 'required|email:rfc|max:254|unique:users',
            'phone' => 'nullable|string|max:30',
            'password' => $passwordRules,
        ];
    }

    public function register(array $data, ?array $worker = null): User
    {
        $avatar = $this->avatars->prepare($data);
        $account = array_intersect_key($data, array_flip(['name', 'email', 'phone', 'password']));
        $account['password'] = Hash::make($account['password']);
        try {
            $user = DB::transaction(function () use ($account, $worker, $avatar) {
                $user = new User($account);
                if ($worker !== null) {
                    $user->active_role = 'worker';
                }
                $user->save();
                if ($avatar !== null) {
                    $this->avatars->save($user, $avatar);
                }
                $source = $worker === null ? 'api' : 'web';
                AccountActivity::record($user, 'created', $source);
                if ($worker !== null) {
                    $this->profiles->save($user->id, $worker, $source);
                }

                return $user;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Email này đã được đăng ký.']);
        }

        event(new Registered($user));

        return $user;
    }
}
