<?php

namespace App\Services\Production;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class InitialAdministrator
{
    // Caller must hold the database-wide bootstrap lock before entering here.
    public function create(#[\SensitiveParameter] array $attributes): bool
    {
        return DB::transaction(function () use ($attributes): bool {
            $roles = Role::whereRaw('LOWER(role_name) = ?', ['administrator'])->pluck('role_id');
            if (User::whereIn('role_id', $roles)->exists()) {
                return false; // Includes inactive administrators: never recover/reset an existing account.
            }

            if (strlen($attributes['password_plain'] ?? '') > 72) {
                throw new RuntimeException('Password exceeds supported byte length');
            }

            $user = new User;
            $user->fill(array_intersect_key($attributes, array_flip(['email', 'university_id', 'first_name', 'last_name'])));
            Validator::make($user->getAttributes(), [
                'email' => ['required', 'email:rfc', 'max:255'],
                'university_id' => ['required', 'string', 'max:255'],
                'first_name' => ['required', 'string', 'max:255'],
                'last_name' => ['required', 'string', 'max:255'],
            ])->validate();
            Validator::make(['password' => $attributes['password_plain'] ?? null], [
                'password' => ['required', 'string', 'max:72', Password::min(16)->mixedCase()->numbers()->symbols()],
            ])->validate();
            if (User::whereRaw('LOWER(email) = ?', [mb_strtolower($user->email)])
                ->orWhereRaw('LOWER(university_id) = ?', [mb_strtolower($user->university_id)])->exists()) {
                throw new RuntimeException('Account conflict');
            }
            // Only accept the exact role used by the application's authorization checks.
            if ($roles->isNotEmpty() && ! Role::whereIn('role_id', $roles)->pluck('role_name')->containsStrict('Administrator')) {
                throw new RuntimeException('Unexpected administrator role');
            }
            $role = Role::firstOrCreate(['role_name' => 'Administrator']);
            $user->role_id = $role->role_id;
            $user->status = 'Active';
            $user->password = Hash::make($attributes['password_plain']);
            $user->save();

            return true;
        });
    }
}
