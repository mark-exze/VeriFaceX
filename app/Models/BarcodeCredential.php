<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BarcodeCredential extends Model
{
    protected $primaryKey = 'barcode_credential_id';

    protected $fillable = ['user_id', 'barcode_value_hash', 'is_active', 'issued_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'issued_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'user_id');
    }

    public static function hashValue(string $value): string
    {
        return hash('sha256', $value);
    }

    /**
     * @return array{credential: self, token: string}
     */
    public static function issueForUser(User $user, ?string $token = null): array
    {
        return DB::transaction(function () use ($user, $token): array {
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            self::query()
                ->where('user_id', $user->user_id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->update(['is_active' => false, 'revoked_at' => now()]);

            $token ??= Str::random(64);
            $credential = self::create([
                'user_id' => $user->user_id,
                'barcode_value_hash' => self::hashValue($token),
                'is_active' => true,
                'issued_at' => now(),
            ]);

            return ['credential' => $credential, 'token' => $token];
        });
    }
}
