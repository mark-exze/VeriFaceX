<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('rooms')
            ->where('status', 'Inactive')
            ->where(function (Builder $rooms): void {
                $rooms->whereExists(function (Builder $schedules): void {
                    $schedules->selectRaw('1')
                        ->from('schedules')
                        ->whereColumn('schedules.room_id', 'rooms.room_id');
                })->orWhereExists(function (Builder $devices): void {
                    $devices->selectRaw('1')
                        ->from('devices')
                        ->whereColumn('devices.room_id', 'rooms.room_id')
                        ->where('devices.status', 'Active');
                })->orWhereExists(function (Builder $cameras): void {
                    $cameras->selectRaw('1')
                        ->from('cameras')
                        ->whereColumn('cameras.room_id', 'rooms.room_id')
                        ->where('cameras.status', 'Active');
                })->orWhereExists(function (Builder $sessions): void {
                    $sessions->selectRaw('1')
                        ->from('attendance_sessions')
                        ->whereColumn('attendance_sessions.room_id', 'rooms.room_id')
                        ->whereIn('attendance_sessions.status', ['scheduled', 'open']);
                });
            })
            ->update(['status' => 'Active']);
    }

    public function down(): void
    {
        // The previous room status cannot be reconstructed safely.
    }
};
