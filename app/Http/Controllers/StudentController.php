<?php

namespace App\Http\Controllers;

use App\Enums\CourseOfferingStatus;
use App\Enums\EnrollmentStatus;
use App\Http\Requests\Student\AttendanceHistoryRequest;
use App\Models\AttendanceRecord;
use App\Models\Enrollment;
use App\Models\Schedule;
use App\Rules\SecurePassword;
use App\Services\Students\StudentActivityTimelineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class StudentController extends Controller
{
    public function dashboard()
    {
        $studentId = Auth::id();
        $activeOfferingCount = $this->activeEnrollments($studentId)->count();
        $todaySchedules = $this->studentSchedules($studentId)
            ->whereRaw('LOWER(day_of_week) = ?', [strtolower(now()->format('l'))])
            ->orderBy('start_time')
            ->get();
        $attendanceSummary = $this->attendanceSummary($this->studentAttendance($studentId));
        $recordedSessionCount = array_sum($attendanceSummary);
        $rateDenominator = $attendanceSummary['Present'] + $attendanceSummary['Late'] + $attendanceSummary['Absent'];
        $attendanceRate = $rateDenominator > 0
            ? round((($attendanceSummary['Present'] + $attendanceSummary['Late']) / $rateDenominator) * 100, 1)
            : null;
        $todayAttendance = $this->studentAttendance($studentId)
            ->whereHas('session', fn ($query) => $query->whereDate('session_date', now()->toDateString()))
            ->latest('check_in_at')
            ->get();
        $todayAttendanceBySchedule = $todayAttendance
            ->filter(fn (AttendanceRecord $record) => $record->session->schedule_id !== null)
            ->unique(fn (AttendanceRecord $record) => $record->session->schedule_id)
            ->keyBy(fn (AttendanceRecord $record) => $record->session->schedule_id);
        $todayAttendanceByOffering = $todayAttendance
            ->unique(fn (AttendanceRecord $record) => $record->session->course_offering_id)
            ->keyBy(fn (AttendanceRecord $record) => $record->session->course_offering_id);

        $trendStart = now()->startOfDay()->subDays(6);
        $trendRecords = $this->studentAttendance($studentId)
            ->whereHas('session', fn ($query) => $query->whereDate('session_date', '>=', $trendStart->toDateString())->whereDate('session_date', '<=', now()->toDateString()))
            ->get();
        $weeklyTrend = collect(range(0, 6))->map(function ($offset) use ($trendStart, $trendRecords) {
            $date = $trendStart->copy()->addDays($offset);
            $records = $trendRecords->filter(fn ($record) => $record->session->session_date->toDateString() === $date->toDateString());

            return [
                'date' => $date->toDateString(),
                'label' => $date->format('D'),
                'Present' => $records->filter(fn ($record) => strtolower($record->status->status_name) === 'present')->count(),
                'Late' => $records->filter(fn ($record) => strtolower($record->status->status_name) === 'late')->count(),
                'Absent' => $records->filter(fn ($record) => strtolower($record->status->status_name) === 'absent')->count(),
            ];
        });

        return view('student.dashboard', [
            'weeklyTrend' => $weeklyTrend,
            'activeOfferingCount' => $activeOfferingCount,
            'todaySchedules' => $todaySchedules,
            'todayAttendanceBySchedule' => $todayAttendanceBySchedule,
            'todayAttendanceByOffering' => $todayAttendanceByOffering,
            'attendanceSummary' => $attendanceSummary,
            'recordedSessionCount' => $recordedSessionCount,
            'attendanceRate' => $attendanceRate,
            'consentRequired' => ! Auth::user()->privacy_consent_at && (bool) request()->session()->get('privacy_consent_required'),
        ]);
    }

    public function schedule()
    {
        $schedules = $this->studentSchedules(Auth::id())
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->get();

        return view('student.schedule', compact('schedules'));
    }

    public function attendanceHistory(AttendanceHistoryRequest $request, StudentActivityTimelineService $timeline)
    {
        $filters = $request->validated();
        $query = $this->studentAttendance(Auth::id());

        $query->when($filters['offering_id'] ?? null, fn ($records, $offeringId) => $records->whereHas(
            'session', fn ($sessions) => $sessions->where('course_offering_id', $offeringId)
        ));
        $query->when($filters['date_from'] ?? null, fn ($records, $date) => $records->whereHas(
            'session', fn ($sessions) => $sessions->whereDate('session_date', '>=', $date)
        ));
        $query->when($filters['date_to'] ?? null, fn ($records, $date) => $records->whereHas(
            'session', fn ($sessions) => $sessions->whereDate('session_date', '<=', $date)
        ));
        $query->when($filters['status'] ?? null, fn ($records, $status) => $records->whereHas(
            'status', fn ($statuses) => $statuses->whereRaw('LOWER(status_name) = ?', [strtolower($status)])
        ));

        $attendanceSummary = $this->attendanceSummary(clone $query);
        $events = $timeline->events(Auth::id(), $filters);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = \App\Support\PageSize::resolve(20);
        $activities = new LengthAwarePaginator(
            $events->forPage($page, $perPage)->values(),
            $events->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );
        $activitySummary = [
            'All Activity' => $events->count(),
            'Barcode' => $events->where('kind', 'barcode')->count(),
            'Face' => $events->where('kind', 'face')->count(),
            'Entries' => $events->whereIn('kind', ['entry', 'exit'])->count(),
        ];
        $offerings = Enrollment::query()
            ->where('student_id', Auth::id())
            ->with(['offering.course', 'offering.section'])
            ->get()
            ->pluck('offering')
            ->unique('offering_id')
            ->values();

        return view('student.attendance-history', compact('activities', 'offerings', 'attendanceSummary', 'activitySummary'));
    }

    public function notifications()
    {
        return redirect()->route('student.dashboard', ['notifications' => 1]);
    }

    public function profile(Request $request)
    {
        $user = $request->user()->load('academicSection');

        return view('student.profile', compact('user'));
    }

    public function changePassword(Request $request)
    {
        $user = $request->user();
        $approvedRequest = $user->passwordChangeRequests()->where('status', 'approved')->latest('reviewed_at')->first();

        abort_unless($user->canChangePasswordWithoutApproval() || $approvedRequest, 403, 'Administrator approval is required before changing your password again.');

        $validator = Validator::make($request->only(['current_password', 'password', 'password_confirmation']), [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', new SecurePassword],
        ], [
            'current_password.current_password' => 'Your current password is incorrect. No changes were made.',
            'password.confirmed' => 'The new passwords do not match. No changes were made.',
        ]);
        $destination = route('student.profile').'#passwordSecurity';
        if ($validator->fails()) {
            return redirect($destination)->withErrors($validator);
        }
        $validated = $validator->validated();

        try {
            DB::transaction(function () use ($user, $validated) {
                $user->update(['password' => Hash::make($validated['password']), 'must_change_password' => false, 'password_changed_at' => now()]);
                $user->passwordChangeRequests()->whereIn('status', ['pending', 'approved'])->update(['status' => 'used', 'used_at' => now()]);
            });
        } catch (\Throwable $error) {
            report($error);

            return redirect($destination)->with('password_change_error', 'We could not confirm your password change. Refresh the page and try signing in with your new password before retrying.');
        }

        return redirect($destination)->with('password_change_success', 'Your password was changed successfully. Use your new password the next time you sign in.');
    }

    public function requestPasswordChange(Request $request)
    {
        $user = $request->user();
        abort_if($user->canChangePasswordWithoutApproval(), 422, 'You can make your first password change without approval. Open Password Security in your profile.');

        $existing = $user->passwordChangeRequests()->whereIn('status', ['pending', 'approved'])->exists();
        if ($existing) {
            return back()->with('error', 'A password change request is already pending or approved.');
        }

        $user->passwordChangeRequests()->create(['status' => 'pending', 'requested_at' => now()]);

        return back()->with('success', 'Password change request sent to the Administrator.');
    }

    private function activeEnrollments(int $studentId)
    {
        return Enrollment::query()
            ->where('student_id', $studentId)
            ->where('status', EnrollmentStatus::Active->value)
            ->whereHas('offering', fn ($query) => $query->where('status', CourseOfferingStatus::Active->value))
            ->with(['offering.course', 'offering.instructor', 'offering.section']);
    }

    private function studentSchedules(int $studentId)
    {
        return Schedule::query()
            ->active()
            ->whereHas('offering', fn ($offering) => $offering
                ->where('status', CourseOfferingStatus::Active->value)
                ->whereHas('enrollments', fn ($enrollment) => $enrollment
                    ->where('student_id', $studentId)
                    ->where('status', EnrollmentStatus::Active->value)
                    ->where(fn ($assigned) => $assigned
                        ->whereNull('schedule_id')
                        ->orWhereColumn('enrollments.schedule_id', 'schedules.schedule_id'))))
            ->with(['room', 'offering.course', 'offering.instructor', 'offering.section']);
    }

    private function studentAttendance(int $studentId): Builder
    {
        return AttendanceRecord::query()
            ->where('user_id', $studentId)
            ->with(['status', 'session.room', 'session.offering.course', 'session.offering.section']);
    }

    /** @return array<string, int> */
    private function attendanceSummary(Builder $query): array
    {
        $summary = ['Present' => 0, 'Late' => 0, 'Absent' => 0];

        (clone $query)
            ->join('attendance_statuses', 'attendance_statuses.status_id', '=', 'attendance_records.status_id')
            ->selectRaw('LOWER(attendance_statuses.status_name) as status_name, COUNT(*) as total')
            ->groupByRaw('LOWER(attendance_statuses.status_name)')
            ->pluck('total', 'status_name')
            ->each(function ($total, $status) use (&$summary): void {
                $label = ucfirst(strtolower($status));
                if (array_key_exists($label, $summary)) {
                    $summary[$label] = (int) $total;
                }
            });

        return $summary;
    }
}
