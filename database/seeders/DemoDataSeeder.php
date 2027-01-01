<?php

namespace Database\Seeders;

use App\Enums\AttendanceMethod;
use App\Enums\VerificationResult;
use App\Models\AcademicSection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\AttendanceStatus;
use App\Models\BarcodeCredential;
use App\Models\Camera;
use App\Models\Course;
use App\Models\CourseOffering;
use App\Models\Device;
use App\Models\Enrollment;
use App\Models\EntryEvidence;
use App\Models\OccupancyLog;
use App\Models\Role;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\SystemLog;
use App\Models\User;
use App\Models\VerificationLog;
use App\Models\VerificationType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DemoDataSeeder extends Seeder
{
    private const PASSWORD = 'DemoPass!2026';

    /**
     * Calendar days of history written per offering. The dashboard ranges are
     * 7, 30, and 90 days, so a shorter window leaves the two longer tabs
     * almost entirely empty.
     */
    private const HISTORY_DAYS = 90;

    public function run(): void
    {
        DB::transaction(function (): void {
            $roles = collect(['Administrator', 'Instructor', 'Student'])
                ->mapWithKeys(fn (string $name) => [$name => Role::firstOrCreate(['role_name' => $name])]);

            $statuses = collect(['Present', 'Late', 'Absent'])
                ->mapWithKeys(fn (string $name) => [$name => AttendanceStatus::firstOrCreate(['status_name' => $name])]);

            $verificationTypes = collect(['Barcode', 'Face'])
                ->mapWithKeys(fn (string $name) => [$name => VerificationType::firstOrCreate(['type_name' => $name])]);

            $sections = collect([
                ['program' => 'BSIT', 'year_level' => 3, 'section' => 'A'],
                ['program' => 'BSIT', 'year_level' => 3, 'section' => 'B'],
                ['program' => 'BSIT', 'year_level' => 4, 'section' => 'A'],
                ['program' => 'BSIT', 'year_level' => 4, 'section' => 'B'],
            ])->mapWithKeys(function (array $attributes) {
                $section = AcademicSection::firstOrCreate($attributes);

                return [$section->display_name => $section];
            });

            $rooms = collect([
                ['room_name' => 'ABCB 18', 'building_name' => 'ABCB', 'floor' => '1st Floor'],
            ])->mapWithKeys(function (array $attributes) {
                $room = Room::updateOrCreate(
                    ['room_name' => $attributes['room_name']],
                    $attributes + ['status' => 'Active']
                );

                Device::updateOrCreate(
                    ['device_name' => $room->room_name.' Attendance Station'],
                    ['room_id' => $room->room_id, 'ip_address' => null, 'status' => 'Active']
                );
                Camera::updateOrCreate(
                    ['room_id' => $room->room_id, 'camera_name' => $room->room_name.' Camera A'],
                    ['camera_type' => 'face_barcode', 'ip_address' => null, 'status' => 'Active']
                );
                Camera::updateOrCreate(
                    ['room_id' => $room->room_id, 'camera_name' => $room->room_name.' Camera B'],
                    ['camera_type' => 'line_crossing', 'ip_address' => null, 'status' => 'Active']
                );

                return [$room->room_name => $room];
            });

            $instructors = collect([
                ['university_id' => 'DEMO-INS-001', 'email' => 'kate.polina@vsu.edu.ph', 'first_name' => 'Kate Flare', 'middle_name' => 'Malit', 'last_name' => 'Polina', 'gender' => 'Female'],
                ['university_id' => 'DEMO-INS-002', 'email' => 'adrian.reyes@vsu.edu.ph', 'first_name' => 'Adrian', 'middle_name' => 'Santos', 'last_name' => 'Reyes', 'gender' => 'Male'],
                ['university_id' => 'DEMO-INS-003', 'email' => 'maria.cruz@vsu.edu.ph', 'first_name' => 'Maria Elena', 'middle_name' => 'Flores', 'last_name' => 'Cruz', 'gender' => 'Female'],
            ])->mapWithKeys(function (array $attributes) use ($roles) {
                $instructor = User::updateOrCreate(
                    ['email' => $attributes['email']],
                    $attributes + [
                        'password' => self::PASSWORD,
                        'must_change_password' => false,
                        'role_id' => $roles['Instructor']->role_id,
                        'status' => 'Active',
                    ]
                );

                return [$instructor->university_id => $instructor];
            });

            $studentNames = [
                ['Alyssa Mae', 'Reyes', 'Abad'], ['Carlo Miguel', 'Santos', 'Bautista'],
                ['Bianca Louise', 'Flores', 'Cabrera'], ['Daniel Joseph', 'Cruz', 'Domingo'],
                ['Erika Nicole', 'Mendoza', 'Evangelista'], ['Francis Gabriel', 'Torres', 'Fernandez'],
                ['Giselle Anne', 'Ramos', 'Gonzales'], ['Harold James', 'Navarro', 'Herrera'],
                ['Isabel Marie', 'Castillo', 'Ignacio'], ['Jerome Patrick', 'Aquino', 'Javier'],
                ['Katrina Rose', 'Villanueva', 'Lacson'], ['Liam Nathaniel', 'Garcia', 'Manalo'],
                ['Monica Claire', 'Rivera', 'Natividad'], ['Noel Vincent', 'Dela Cruz', 'Ocampo'],
                ['Olivia Grace', 'Perez', 'Pascual'], ['Paolo Andre', 'Lim', 'Quintos'],
                ['Queenie Faith', 'Valdez', 'Rosales'], ['Rafael Lorenzo', 'Diaz', 'Salazar'],
                ['Samantha Joy', 'Morales', 'Tolentino'], ['Tristan Luis', 'Mercado', 'Uy'],
                ['Ursula Mae', 'Padilla', 'Velasco'], ['Victor Emmanuel', 'Aguilar', 'Yap'],
                ['Wendy Camille', 'Soriano', 'Zamora'], ['Xavier Paulo', 'Delos Reyes', 'Alcantara'],
                ['Yvonne Patricia', 'Francisco', 'Bernardo'], ['Zachary Neil', 'Marquez', 'Chavez'],
                ['Andrea Camille', 'Gutierrez', 'De Leon'], ['Brandon Kyle', 'Lopez', 'Enriquez'],
                ['Chloe Danielle', 'Martinez', 'Fajardo'], ['Dominic Sean', 'Ramirez', 'Galang'],
                ['Elaine Sophia', 'Santiago', 'Hernandez'], ['Felix Antonio', 'Vargas', 'Ibarra'],
                ['Gabrielle Denise', 'Castro', 'Jimenez'], ['Henry Lucas', 'Ortega', 'Katigbak'],
                ['Irene Beatriz', 'Molina', 'Legaspi'], ['Jacob Matthew', 'Nicolas', 'Macapagal'],
                ['Kiara Therese', 'Pineda', 'Nepomuceno'], ['Leonardo Marco', 'Robles', 'Ordonez'],
                ['Mikaela Jean', 'Tan', 'Peralta'], ['Nathan Elijah', 'Vergara', 'Roxas'],
            ];

            $studentsBySection = collect();
            foreach ($sections->values() as $sectionIndex => $section) {
                $sectionName = $section->display_name;
                $sectionNames = array_slice($studentNames, $sectionIndex * 10, 10);
                $students = collect($sectionNames)->map(function (array $name, int $index) use ($roles, $section, $sectionName, $sectionIndex) {
                    $suffix = strtolower(str_replace('-', '', $sectionName)).sprintf('%02d', $index + 1);
                    $student = User::updateOrCreate(
                        ['email' => "demo.student.{$suffix}@vsu.edu.ph"],
                        [
                            'university_id' => sprintf('A26-%02d-%02d%03d', $section->year_level, $sectionIndex + 1, $index + 1),
                            'password' => self::PASSWORD,
                            'must_change_password' => false,
                            'first_name' => $name[0],
                            'middle_name' => $name[1],
                            'last_name' => $name[2],
                            'gender' => $index % 2 === 0 ? 'Female' : 'Male',
                            'academic_section_id' => $section->section_id,
                            'role_id' => $roles['Student']->role_id,
                            'status' => $index === 9 ? 'Inactive' : 'Active',
                        ]
                    );

                    $token = 'VF-DEMO-'.strtoupper($suffix);
                    $activeCredential = $student->barcodeCredentials()->where('is_active', true)->first();
                    if ($activeCredential?->barcode_value_hash !== BarcodeCredential::hashValue($token)) {
                        BarcodeCredential::issueForUser($student, $token);
                    }

                    return $student;
                });

                $studentsBySection->put($sectionName, $students);
            }

            // Day of week and start hour are declared per course rather than
            // derived from the index, so two classes meet on every weekday and
            // the start times spread across morning and afternoon. That gives
            // the peak-hour chart a realistic bimodal shape and stops every day
            // from producing an identical total.
            $courseDefinitions = [
                ['IT 318', 'Capstone Project and Research I', 3, 1, 6, 3, 'Second Semester', 'Monday', 8],
                ['IT 319', 'Internet of Things (IoT)', 3, 2, 3, 3, 'Second Semester', 'Monday', 13],
                ['IT 320', 'Data Mining', 3, 2, 3, 3, 'Second Semester', 'Tuesday', 9],
                ['IT 321', 'System Administration and Maintenance', 3, 2, 3, 3, 'Second Semester', 'Tuesday', 14],
                ['ScSc 12n', 'Readings in Philippine History', 3, 3, 0, 3, 'Second Semester', 'Wednesday', 10],
                ['IT 425', 'Undergraduate Seminar', 4, 1, 0, 1, 'First Semester', 'Wednesday', 15],
                ['IT 426', 'Capstone Project and Research II', 4, 0, 9, 3, 'First Semester', 'Thursday', 8],
                ['IT 427', 'Integrative Programming Technologies II', 4, 2, 3, 3, 'First Semester', 'Thursday', 13],
                ['IT 428', 'Web Systems and Technologies', 4, 3, 0, 3, 'First Semester', 'Friday', 10],
                ['IT 429', 'Networking and Internet Technologies', 4, 2, 3, 3, 'First Semester', 'Friday', 15],
                ['IT 430', 'Software Engineering', 4, 2, 3, 3, 'First Semester', 'Saturday', 9],
                ['IT 431', 'Human-Computer Interaction', 4, 3, 0, 3, 'First Semester', 'Saturday', 14],
            ];

            $courses = collect($courseDefinitions)->mapWithKeys(function (array $definition) {
                [$code, $title, $year, $lecture, $laboratory, $units, $term] = $definition;
                $course = Course::updateOrCreate(
                    ['course_code' => $code],
                    [
                        'course_title' => $title,
                        'year_level' => $year,
                        'lecture_hours' => $lecture,
                        'laboratory_hours' => $laboratory,
                        'units' => $units,
                        'term' => $term,
                        'status' => Course::STATUS_ACTIVE,
                    ]
                );

                return [$code => $course];
            });

            $roomList = $rooms->values();
            $offerings = collect();
            foreach ($courses->values() as $index => $course) {
                $dayOfWeek = $courseDefinitions[$index][7];
                $startHour = $courseDefinitions[$index][8];
                $sectionName = $course->year_level === 3
                    ? ($index % 2 === 0 ? 'BSIT-3A' : 'BSIT-3B')
                    : ($index % 2 === 0 ? 'BSIT-4A' : 'BSIT-4B');
                $section = $sections[$sectionName];
                $instructor = $instructors->values()[$index % $instructors->count()];
                $offering = CourseOffering::updateOrCreate(
                    [
                        'course_id' => $course->course_id,
                        'instructor_id' => $instructor->user_id,
                        'section_id' => $section->section_id,
                        'semester' => $course->term,
                        'academic_year' => '2026-2027',
                    ],
                    ['status' => 'active']
                );
                $room = $roomList[$index % $roomList->count()];
                $schedule = Schedule::updateOrCreate(
                    [
                        'offering_id' => $offering->offering_id,
                        'room_id' => $room->room_id,
                        'day_of_week' => $dayOfWeek,
                        'start_time' => sprintf('%02d:00:00', $startHour),
                        'end_time' => sprintf('%02d:30:00', $startHour + 1),
                    ],
                    ['status' => Schedule::STATUS_ACTIVE]
                );

                foreach ($studentsBySection[$sectionName] as $studentIndex => $student) {
                    Enrollment::updateOrCreate(
                        ['offering_id' => $offering->offering_id, 'student_id' => $student->user_id],
                        ['schedule_id' => $schedule->schedule_id, 'enrolled_at' => now()->subWeeks(4), 'status' => $studentIndex === 9 ? 'dropped' : 'active']
                    );
                }

                $offerings->push(compact('offering', 'schedule', 'room', 'instructor', 'sectionName', 'dayOfWeek', 'startHour'));
            }

            $demoOfferingIds = $offerings->pluck('offering.offering_id');
            VerificationLog::query()->where('metadata->demo', true)->delete();
            AttendanceSession::query()->whereIn('course_offering_id', $demoOfferingIds)->delete();
            SystemLog::query()->where('action', 'like', 'demo.%')->delete();

            $currentScheduleIds = $offerings->pluck('schedule.schedule_id');
            Schedule::query()
                ->whereIn('offering_id', $demoOfferingIds)
                ->whereNotIn('schedule_id', $currentScheduleIds)
                ->delete();

            $canonicalRoom = $rooms['ABCB 18'];
            Schedule::query()
                ->where('room_id', '!=', $canonicalRoom->room_id)
                ->update(['room_id' => $canonicalRoom->room_id]);
            AttendanceSession::query()
                ->where('room_id', '!=', $canonicalRoom->room_id)
                ->update(['room_id' => $canonicalRoom->room_id]);
            Room::query()
                ->where('room_id', '!=', $canonicalRoom->room_id)
                ->get()
                ->each(fn (Room $room) => $room->delete());

            // Sessions are only generated on the offering's own meeting weekday,
            // so Sunday stays empty and weekends read as real gaps instead of
            // producing one identical bar every day. Two classes meet on each
            // weekday, which is what makes the daily totals differ from one
            // another across the range.
            // Campus wall-clock time is the one an administrator reads the
            // dashboard against, but every timestamp column is stored in UTC and
            // the analytics converts it back before bucketing. Writing a naive
            // "08:00" would therefore be read back as 4 PM, so class times are
            // built in the academic timezone and converted on the way in.
            $scheduleTimezone = config('attendance.schedule_timezone', 'UTC');
            $now = CarbonImmutable::now();
            $today = CarbonImmutable::now($scheduleTimezone)->startOfDay();

            foreach ($offerings as $offeringIndex => $context) {
                $offering = $context['offering'];
                $schedule = $context['schedule'];
                $room = $context['room'];
                $instructor = $context['instructor'];
                $students = $studentsBySection[$context['sectionName']]->take(9)->values();
                $device = $room->devices()->first();
                $cameraB = $room->cameras()->where('camera_type', 'line_crossing')->first();

                // Every class keeps its own punctuality profile so the present,
                // late, and absent series cross each other over the term rather
                // than running as three parallel lines.
                $absentRate = 0.03 + (($offeringIndex % 5) * 0.011);
                $lateRate = 0.05 + ((($offeringIndex * 3) % 6) * 0.010);

                foreach (range(0, self::HISTORY_DAYS - 1) as $daysAgo) {
                    $sessionDate = $today->subDays($daysAgo);
                    if ($sessionDate->format('l') !== $context['dayOfWeek']) {
                        continue;
                    }

                    $opensAt = $this->classTime($sessionDate->toDateString(), $context['startHour'], $scheduleTimezone);
                    $closesAt = $opensAt->addMinutes(90);
                    $session = AttendanceSession::create([
                        'course_offering_id' => $offering->offering_id,
                        'schedule_id' => $schedule->schedule_id,
                        'room_id' => $room->room_id,
                        'opened_by' => $instructor->user_id,
                        'session_date' => $sessionDate->toDateString(),
                        'opens_at' => $opensAt,
                        'closes_at' => $closesAt,
                        'status' => 'closed',
                    ]);

                    $this->seedAttendance($session, $students, $opensAt, $closesAt, [
                        'statuses' => $statuses,
                        'types' => $verificationTypes,
                        'device' => $device,
                        'offeringIndex' => $offeringIndex,
                        'daysAgo' => $daysAgo,
                        'absentRate' => $absentRate,
                        'lateRate' => $lateRate,
                    ]);

                    $this->seedOccupancy($session, $students, $opensAt, $closesAt, [
                        'camera' => $cameraB,
                        'offeringIndex' => $offeringIndex,
                        'daysAgo' => $daysAgo,
                    ]);

                    SystemLog::create([
                        'user_id' => $instructor->user_id,
                        'action' => 'demo.monitoring_session_completed',
                        'description' => "Demo monitoring completed for offering {$offering->offering_id} in {$room->room_name}.",
                        'ip_address' => '127.0.0.1',
                        'timestamp' => $closesAt,
                    ]);
                }
            }

            // Sessions that have not happened yet. Each one is placed on the
            // next real meeting day for its offering, so it can never collide
            // with a generated history row for the same class and date.
            $lifecycle = [
                ['status' => 'scheduled', 'offering' => 0, 'meetingsAhead' => 1],
                ['status' => 'scheduled', 'offering' => 4, 'meetingsAhead' => 2],
                ['status' => 'cancelled', 'offering' => 8, 'meetingsAhead' => 1],
                ['status' => 'cancelled', 'offering' => 10, 'meetingsAhead' => 3],
            ];

            foreach ($lifecycle as $entry) {
                $context = $offerings[$entry['offering']];
                $date = $this->nextMeetingDate($context['dayOfWeek'], $today, $entry['meetingsAhead']);
                $opensAt = $this->classTime($date->toDateString(), $context['startHour'], $scheduleTimezone);

                AttendanceSession::create([
                    'course_offering_id' => $context['offering']->offering_id,
                    'schedule_id' => $context['schedule']->schedule_id,
                    'room_id' => $canonicalRoom->room_id,
                    'opened_by' => $context['instructor']->user_id,
                    'session_date' => $date->toDateString(),
                    'opens_at' => $opensAt,
                    'closes_at' => $opensAt->addMinutes(90),
                    'status' => $entry['status'],
                ]);
            }

            // One class is always mid-session, so the lifecycle chart shows a
            // genuinely open session rather than relying on the wall clock.
            $openContext = $offerings->first(fn ($context) => $context['dayOfWeek'] !== $today->format('l'));
            $openOpensAt = CarbonImmutable::now($scheduleTimezone)->subMinutes(20);

            AttendanceSession::create([
                'course_offering_id' => $openContext['offering']->offering_id,
                'schedule_id' => $openContext['schedule']->schedule_id,
                'room_id' => $canonicalRoom->room_id,
                'opened_by' => $openContext['instructor']->user_id,
                'session_date' => $today->toDateString(),
                'opens_at' => $openOpensAt->utc(),
                'closes_at' => $openOpensAt->addMinutes(70)->utc(),
                'status' => 'open',
            ]);

            $firstContext = $offerings->first();
            $firstStudent = $studentsBySection[$firstContext['sectionName']]->first();
            $firstDevice = $canonicalRoom->devices()->first();
            foreach ([
                ['Barcode', VerificationResult::Rejected, 'off_schedule', null, -45],
                ['Face', VerificationResult::Rejected, 'face_mismatch', $firstStudent, -35],
                ['Face', VerificationResult::Error, 'camera_unavailable', $firstStudent, -25],
                ['Barcode', VerificationResult::Accepted, null, $firstStudent, -15],
            ] as [$type, $result, $reason, $student, $minutes]) {
                VerificationLog::create([
                    'session_id' => null,
                    'user_id' => $student?->user_id,
                    'device_id' => $firstDevice?->device_id,
                    'verification_type_id' => $verificationTypes[$type]->verification_type_id,
                    'result' => $result->value,
                    'confidence_score' => $type === 'Face' ? 0.42 : null,
                    'failure_reason' => $reason,
                    'metadata' => ['demo' => true, 'stage' => 'off_schedule_check', 'alert' => $reason ?? 'accepted_outside_schedule'],
                    'verified_at' => $now->addMinutes($minutes),
                ]);
            }

            // The off-schedule counter is reported per selected range, so a term
            // in which every off-schedule check landed on today would read as a
            // flat "4" on the 7, 30, and 90 day tabs alike and look like a broken
            // metric rather than a quiet one. Spread them across the history at a
            // steady cadence: one rejected scan every fifth day, plus a rare
            // accepted check outside any class window.
            foreach (range(2, self::HISTORY_DAYS - 1, 5) as $daysAgo) {
                $checkedAt = $this->classTime(
                    $today->subDays($daysAgo)->toDateString(),
                    $daysAgo % 2 === 0 ? 7 : 18,
                    $scheduleTimezone
                )->addMinutes(($daysAgo * 7) % 40);

                $stray = $students->values()[$daysAgo % $students->count()] ?? null;

                VerificationLog::create([
                    'session_id' => null,
                    'user_id' => $stray?->user_id,
                    'device_id' => $firstDevice?->device_id,
                    'verification_type_id' => $verificationTypes['Barcode']->verification_type_id,
                    'result' => VerificationResult::Rejected->value,
                    'failure_reason' => 'off_schedule',
                    'metadata' => ['demo' => true, 'stage' => 'off_schedule_check', 'alert' => 'off_schedule'],
                    'verified_at' => $checkedAt,
                ]);

                if ($daysAgo % 15 !== 0) {
                    continue;
                }

                VerificationLog::create([
                    'session_id' => null,
                    'user_id' => $stray?->user_id,
                    'device_id' => $firstDevice?->device_id,
                    'verification_type_id' => $verificationTypes['Face']->verification_type_id,
                    'result' => VerificationResult::Accepted->value,
                    'confidence_score' => 0.88,
                    'metadata' => ['demo' => true, 'stage' => 'off_schedule_check', 'alert' => 'accepted_outside_schedule'],
                    'verified_at' => $checkedAt->addMinutes(11),
                ]);
            }

            foreach ([
                ['demo.student_account_created', 'Demo student account provisioned for administrator review.'],
                ['demo.course_offering_updated', 'Demo course offering schedule and roster were updated.'],
                ['demo.face_enrollment_completed', 'Demo facial enrollment completed with three guided samples.'],
                ['demo.monitoring_alert_reviewed', 'Demo monitoring mismatch alert was reviewed by an administrator.'],
            ] as $index => [$action, $description]) {
                SystemLog::create([
                    'user_id' => $instructors->values()[$index % $instructors->count()]->user_id,
                    'action' => $action,
                    'description' => $description,
                    'ip_address' => '127.0.0.1',
                    'timestamp' => $now->subMinutes(4 - $index),
                ]);
            }
        });

        $this->command?->info('Demo data ready. Instructor and student password: '.self::PASSWORD);
    }

    /**
     * Attendance outcomes and the verification traffic behind them for one
     * completed session.
     *
     * Every student gets a record, so the daily total equals the roster. The
     * check-in minute is what feeds the peak-hour chart, and a small share of
     * attempts fail, which is what populates the rejected and error series.
     *
     * @param  array<string, mixed>  $context
     */
    private function seedAttendance(AttendanceSession $session, $students, $opensAt, $closesAt, array $context): void
    {
        $statuses = $context['statuses'];
        $types = $context['types'];
        $offeringIndex = $context['offeringIndex'];
        $daysAgo = $context['daysAgo'];

        foreach ($students as $studentIndex => $student) {
            $roll = $this->noise($offeringIndex, $daysAgo, $studentIndex, 'status');
            $statusName = match (true) {
                $roll < $context['absentRate'] => 'Absent',
                $roll < $context['absentRate'] + $context['lateRate'] => 'Late',
                default => 'Present',
            };

            // Absent students have no check-in at all, so the check-in minutes
            // stay inside the class hour and the grace period reads as late.
            $checkIn = match ($statusName) {
                'Present' => $opensAt->addMinutes(1 + (int) ($this->noise($offeringIndex, $daysAgo, $studentIndex, 'on') * 7)),
                'Late' => $opensAt->addMinutes(12 + (int) ($this->noise($offeringIndex, $daysAgo, $studentIndex, 'late') * 16)),
                default => null,
            };

            $method = match ($statusName) {
                'Present' => $this->weighted(
                    ['barcode' => 0.45, 'face' => 0.3, 'multi_verification' => 0.2, 'manual' => 0.05],
                    $offeringIndex, $daysAgo, $studentIndex, 'method'
                ),
                'Late' => $this->weighted(
                    ['barcode' => 0.3, 'face' => 0.25, 'multi_verification' => 0.35, 'manual' => 0.1],
                    $offeringIndex, $daysAgo, $studentIndex, 'late-method'
                ),
                default => AttendanceMethod::Manual->value,
            };

            AttendanceRecord::create([
                'session_id' => $session->session_id,
                'user_id' => $student->user_id,
                'status_id' => $statuses[$statusName]->status_id,
                'check_in_at' => $checkIn,
                'check_out_at' => $checkIn?->addMinutes(70),
                'attendance_method' => $method,
                'remarks' => match ($statusName) {
                    'Absent' => 'No accepted verification was recorded during the scheduled class.',
                    'Late' => 'Verified after the configured grace period.',
                    default => null,
                },
            ]);

            if ($checkIn === null) {
                continue;
            }

            // A check-in is normally a barcode scan followed by a face
            // confirmation, so both channels stay populated for every session.
            $this->recordVerification($context, $session, $student, 'Barcode', VerificationResult::Accepted, null, null, $checkIn->subSeconds(8), ['stage' => 'barcode_scan']);
            $this->recordVerification(
                $context,
                $session,
                $student,
                'Face',
                VerificationResult::Accepted,
                0.86 + ($this->noise($offeringIndex, $daysAgo, $studentIndex, 'conf') * 0.12),
                null,
                $checkIn,
                ['stage' => 'face_verification']
            );

            // A minority of attempts fail. Unrecognised barcodes are common,
            // identity mismatches are rarer, and low capture quality is rarest.
            $failure = $this->noise($offeringIndex, $daysAgo, $studentIndex, 'failure');
            if ($failure < 0.06) {
                $this->recordVerification($context, $session, $student, 'Barcode', VerificationResult::Rejected, null, 'invalid_barcode', $checkIn->subMinutes(6), ['stage' => 'barcode_scan', 'alert' => 'unrecognized_barcode']);
            } elseif ($failure < 0.10) {
                $this->recordVerification($context, $session, $student, 'Face', VerificationResult::Rejected, 0.31, 'face_mismatch', $checkIn->addMinutes(4), ['stage' => 'face_verification', 'alert' => 'identity_mismatch']);
            } elseif ($failure < 0.13) {
                $this->recordVerification($context, $session, $student, 'Face', VerificationResult::Error, null, 'capture_quality_too_low', $checkIn->addMinutes(7), ['stage' => 'face_verification', 'alert' => 'camera_quality']);
            }
        }
    }

    /**
     * Entry and exit crossings for one session.
     *
     * Entries cluster around the opening bell and exits around the close, with
     * a few students left in the room at the end, so the daily entries-versus-
     * exits comparison shows a real net rather than a flat line.
     *
     * @param  array<string, mixed>  $context
     */
    private function seedOccupancy(AttendanceSession $session, $students, $opensAt, $closesAt, array $context): void
    {
        $camera = $context['camera'];
        $offeringIndex = $context['offeringIndex'];
        $daysAgo = $context['daysAgo'];

        $expected = $students->count();
        $stayedBehind = (int) ($this->noise($offeringIndex, $daysAgo, 0, 'stayed') * 3);
        $exits = max(1, $expected - $stayedBehind);
        $occupancy = 0;

        foreach (range(0, $expected + $exits - 1) as $eventIndex) {
            $isEntry = $eventIndex < $expected;
            $occupancy += $isEntry ? 1 : -1;

            $observedAt = $isEntry
                ? $opensAt->addMinutes(-4 + (int) ($this->noise($offeringIndex, $daysAgo, $eventIndex, 'in') * 12))
                : $closesAt->subMinutes(8 - (int) ($this->noise($offeringIndex, $daysAgo, $eventIndex, 'out') * 10));

            $log = OccupancyLog::create([
                'session_id' => $session->session_id,
                'camera_id' => $camera?->camera_id,
                'direction' => $isEntry ? 'IN' : 'OUT',
                'enter_count' => $isEntry ? 1 : 0,
                'exit_count' => $isEntry ? 0 : 1,
                'resulting_occupancy' => max(0, $occupancy),
                'observed_at' => $observedAt,
            ]);

            if (! $isEntry || $students->isEmpty()) {
                continue;
            }

            // Evidence is only captured for a sample of crossings, and the
            // sample deliberately contains all four capture outcomes so the
            // evidence breakdown is never empty.
            $sample = $this->noise($offeringIndex, $daysAgo, $eventIndex, 'evidence');
            if ($sample > 0.35) {
                continue;
            }

            $expectedStudent = $students[$eventIndex % $students->count()];
            $outcome = ['confirmed', 'mismatch', 'visual_only', 'capture_unavailable'][(int) ($sample * 100) % 4];
            $recognized = $outcome === 'mismatch' ? $students[($eventIndex + 1) % $students->count()] : $expectedStudent;

            EntryEvidence::create([
                'occupancy_log_id' => $log->getKey(),
                'expected_user_id' => in_array($outcome, ['confirmed', 'mismatch'], true) ? $expectedStudent->user_id : null,
                'recognized_user_id' => $recognized?->user_id,
                'status' => $outcome,
                'capture_status' => match ($outcome) {
                    'confirmed' => 'captured',
                    'mismatch' => 'captured',
                    'visual_only' => 'body_only',
                    default => 'no_face',
                },
                'snapshot_path' => null,
                'match_distance' => match ($outcome) {
                    'confirmed' => 0.24 + ($sample * 0.4),
                    'mismatch' => 0.62 + ($sample * 0.3),
                    default => null,
                },
                'model_version' => 'demo-face-api-v1',
                'face_count' => in_array($outcome, ['confirmed', 'mismatch'], true) ? 1 : 0,
                'captured_at' => $observedAt,
                'expires_at' => $observedAt->addDays(30),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  array<string, mixed>  $metadata
     */
    private function recordVerification(
        array $context,
        AttendanceSession $session,
        User $student,
        string $channel,
        VerificationResult $result,
        ?float $confidence,
        ?string $reason,
        $verifiedAt,
        array $metadata
    ): void {
        VerificationLog::create([
            'session_id' => $session->session_id,
            'user_id' => $student->user_id,
            'device_id' => $context['device']?->device_id,
            'verification_type_id' => $context['types'][$channel]->verification_type_id,
            'result' => $result->value,
            'confidence_score' => $confidence,
            'failure_reason' => $reason,
            'metadata' => ['demo' => true] + $metadata,
            'verified_at' => $verifiedAt,
        ]);
    }

    /**
     * A class start as the UTC instant that really is $hour campus time on
     * $date.
     *
     * The dashboard converts stored UTC timestamps back into the academic
     * timezone before it buckets them, so a naive "08:00" is displayed as 4 PM.
     */
    private function classTime(string $date, int $hour, string $timezone): CarbonImmutable
    {
        return CarbonImmutable::parse($date, $timezone)->setTime($hour, 0)->utc();
    }

    /**
     * The nth calendar date after $from that falls on $dayOfWeek, where a
     * count of 1 is the very next occurrence.
     */
    private function nextMeetingDate(string $dayOfWeek, CarbonImmutable $from, int $meetingsAhead): CarbonImmutable
    {
        $date = $from->addDay();

        while ($date->format('l') !== $dayOfWeek) {
            $date = $date->addDay();
        }

        return $date->addWeeks($meetingsAhead - 1);
    }

    /**
     * Deterministic pseudo-random value in [0, 1).
     *
     * The seeder has to produce the same distribution on every run so that
     * re-seeding stays idempotent, so outcomes are derived by hashing their
     * coordinates rather than drawn from a random source.
     */
    private function noise(int|string ...$coordinates): float
    {
        return (crc32(implode(':', $coordinates)) % 100000) / 100000;
    }

    /**
     * Picks one key from a map of key => weight.
     *
     * @param  array<string, float>  $weights
     */
    private function weighted(array $weights, int|string ...$coordinates): string
    {
        $roll = $this->noise(...$coordinates);
        $cumulative = 0.0;

        foreach ($weights as $value => $weight) {
            $cumulative += $weight;
            if ($roll < $cumulative) {
                return $value;
            }
        }

        return array_key_last($weights);
    }
}
