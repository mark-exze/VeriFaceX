<?php

namespace Tests\Feature;

use App\Models\FaceImage;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PermanentDeletionFileTest extends TestCase
{
    use DatabaseMigrations;

    public function runDatabaseMigrations(): void
    {
        // Commit callbacks need a real transaction boundary. Dispose of the isolated
        // in-memory connection instead of running historical SQLite down migrations.
        $this->refreshTestDatabase();
        $this->beforeApplicationDestroyed(function (): void {
            RefreshDatabaseState::$migrated = false;
            RefreshDatabaseState::$inMemoryConnections = [];
            DB::disconnect();
        });
    }

    public function test_file_cleanup_runs_after_commit_and_keeps_shared_files(): void
    {
        $this->seed();
        Storage::fake('local');
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $path = 'face-images/synthetic-shared.jpg';
        Storage::disk('local')->put($path, 'Synthetic fixture');
        $first = FaceImage::create(['user_id' => $student->getKey(), 'image_path' => $path, 'captured_at' => now()]);
        $second = FaceImage::create(['user_id' => $student->getKey(), 'image_path' => $path, 'captured_at' => now()]);
        $this->actingAs($admin)->confirmedMutation('DELETE', route('admin.data.destroy', 'face_images'), ['record_ids' => [$first->getKey()]], true)->assertOk();
        Storage::disk('local')->assertExists($path);
        $this->confirmedMutation('DELETE', route('admin.data.destroy', 'face_images'), ['record_ids' => [$second->getKey()]], true)->assertOk();
        Storage::disk('local')->assertMissing($path);
    }

    public function test_audit_failure_keeps_record_and_file_and_protected_paths_are_never_cleaned(): void
    {
        $this->seed();
        Storage::fake('local');
        $admin = User::whereHas('role', fn ($q) => $q->where('role_name', 'Administrator'))->firstOrFail();
        $student = User::whereHas('role', fn ($q) => $q->where('role_name', 'Student'))->firstOrFail();
        $path = 'face-images/synthetic-rollback.jpg';
        Storage::disk('local')->put($path, 'Synthetic fixture');
        $image = FaceImage::create(['user_id' => $student->getKey(), 'image_path' => $path, 'captured_at' => now()]);
        $this->actingAs($admin);
        SystemLog::creating(function ($log) {
            if ($log->action === 'admin.data.destroy') {
                throw new \RuntimeException('Synthetic file audit failure');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->confirmedMutation('DELETE', route('admin.data.destroy', 'face_images'), ['record_ids' => [$image->getKey()]], true);
            $this->fail('Expected failure');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Synthetic file audit failure', $exception->getMessage());
        } finally {
            SystemLog::flushEventListeners();
        }
        $this->assertDatabaseHas('face_images', ['image_id' => $image->getKey()]);
        Storage::disk('local')->assertExists($path);
        $protected = 'admin-access/synthetic-secret.txt';
        Storage::disk('local')->put($protected, 'Synthetic private material');
        DB::table('face_images')->where('image_id', $image->getKey())->update(['image_path' => $protected]);
        $this->confirmedMutation('DELETE', route('admin.data.destroy', 'face_images'), ['record_ids' => [$image->getKey()]], true)->assertOk();
        Storage::disk('local')->assertExists($protected);
    }
}
