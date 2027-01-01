<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class AttendanceStatus extends Model
{
    protected $primaryKey = 'status_id';

    protected $fillable = ['status_name', 'description'];

    public static function resolveForRecording(string $name): self
    {
        if (! in_array($name, ['Present', 'Late', 'Absent'], true)) {
            throw new \InvalidArgumentException('Unsupported attendance classification.');
        }

        $existing = self::whereRaw('LOWER(status_name) = ?', [strtolower($name)])->first();
        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($name): self {
            // Serialize reference-data recovery across sessions without a schema change.
            Role::where('role_name', 'Student')->lockForUpdate()->firstOrFail();

            return self::whereRaw('LOWER(status_name) = ?', [strtolower($name)])->lockForUpdate()->first()
                ?? self::create(['status_name' => $name]);
        });
    }

    public function attendances()
    {
        return $this->hasMany(AttendanceRecord::class, 'status_id', 'status_id');
    }
}
