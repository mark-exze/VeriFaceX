<?php

namespace App\Http\Controllers;

use App\Models\StudentNotification;
use App\Models\SystemLog;
use App\Models\User;
use App\Rules\SafeText;
use App\Services\Students\StudentDataSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'login' => ['bail', 'required', 'string', 'max:255', new SafeText],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $credential = StudentDataSanitizer::identifier($request->string('login')->toString());
        $loginType = str_contains($credential, '@') ? 'email' : 'university_id';
        $user = User::where($loginType, $credential)->first();

        if ($user && Hash::check($request->string('password')->toString(), $user->password)) {
            if (strcasecmp((string) $user->status, 'Active') !== 0) {
                $this->audit($request, $user, 'auth.login_blocked', 'Inactive account sign-in was blocked.');

                return back()->with('error', 'Your account is inactive. Please contact the Administrator.');
            }

            $dashboard = match ($user->role()->value('role_name')) {
                'Administrator' => 'admin.dashboard',
                'Instructor' => 'instructor.dashboard',
                'Student' => 'student.dashboard',
                default => null,
            };

            if ($dashboard) {
                if ($dashboard === 'admin.dashboard') {
                    if (! $this->startAdministratorSession($request, $user)) {
                        return back()->with('error', 'This administrator account already has an active session. Sign out from that session before trying again.');
                    }
                } else {
                    Auth::login($user, $request->boolean('remember'));
                    $request->session()->regenerate();
                }
                if ($user->role === 'Student' && ! $user->privacy_consent_at) {
                    $request->session()->put('privacy_consent_required', true);
                }
                $this->audit($request, $user, 'auth.login', 'Successful portal sign-in.');

                return (bool) $request->session()->get('privacy_consent_required')
                    ? ((string) $request->session()->get('url.intended') === route('activity.index') ? redirect()->route('activity.index') : redirect()->route('student.dashboard'))
                    : redirect()->intended(route($dashboard));
            }
        }

        $this->audit($request, $user, 'auth.login_failed', 'Invalid portal sign-in attempt.');

        return back()->with('error', 'Invalid ID or password. Please try again.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function startAdministratorSession(Request $request, User $user): bool
    {
        $connection = DB::connection(config('session.connection'));

        return $connection->transaction(function () use ($connection, $request, $user): bool {
            $connection->table('users')->where('user_id', $user->getKey())->lockForUpdate()->first();
            $active = $connection->table(config('session.table', 'sessions'))
                ->where('user_id', $user->getKey())
                ->where('id', '<>', $request->session()->getId())
                ->where('last_activity', '>', now()->subSeconds(min(config('session.administrator_heartbeat_timeout'), config('session.lifetime') * 60))->timestamp)
                ->exists();

            if ($active) {
                $time = now()->timezone(config('attendance.schedule_timezone'))->format('M j, Y g:i:s A T');
                $agent = Str::limit((string) ($request->userAgent() ?: 'Unavailable'), 250);
                StudentNotification::create([
                    'user_id' => $user->getKey(),
                    'event_key' => 'administrator-login:'.Str::uuid(),
                    'kind' => 'security',
                    'title' => 'Second administrator sign-in blocked',
                    'body' => "Time: {$time}. Source IP: {$request->ip()}. Browser/device: {$agent}.",
                    'url' => route('admin.dashboard', absolute: false),
                ]);
                $this->audit($request, $user, 'auth.login_blocked', 'A second administrator session was blocked.');

                return false;
            }

            Auth::login($user);
            $request->session()->regenerate();
            if (config('session.driver') === 'database') {
                $request->session()->save();
            }

            return true;
        });
    }

    private function audit(Request $request, ?User $user, string $action, string $description): void
    {
        SystemLog::create([
            'user_id' => $user?->user_id,
            'action' => $action,
            'description' => $description,
            'ip_address' => $request->ip(),
            'timestamp' => now(),
        ]);
    }
}
