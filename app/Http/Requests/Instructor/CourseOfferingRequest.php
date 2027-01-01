<?php

namespace App\Http\Requests\Instructor;

use App\Enums\CourseOfferingStatus;
use App\Models\CourseOffering;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CourseOfferingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (! $this->has('schedules') && $this->filled('day_of_week')) {
            $this->merge(['schedules' => [[
                'room_id' => $this->input('room_id'),
                'day_of_week' => $this->input('day_of_week'),
                'schedule_type' => $this->input('schedule_type', 'Lecture'),
                'start_time' => $this->input('start_time'),
                'end_time' => $this->input('end_time'),
            ]]]);
        }

        if (is_array($this->input('schedules'))) {
            $this->merge(['schedules' => collect($this->input('schedules'))->map(fn ($schedule) => is_array($schedule) ? [
                ...$schedule,
                'schedule_type' => $schedule['schedule_type'] ?? 'Lecture',
            ] : $schedule)->all()]);
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $currentOffering = $this->route('course')
            ? CourseOffering::find($this->route('course'))
            : null;

        return [
            'course_id' => ['required', Rule::exists('courses', 'course_id')->where(function ($query) use ($currentOffering): void {
                $query->where('status', 'Active');
                if ($currentOffering) {
                    $query->orWhere('course_id', $currentOffering->course_id);
                }
            })],
            'section_id' => ['nullable', 'exists:academic_sections,section_id'],
            'program' => ['required_without:section_id', 'string', 'max:100'],
            'year_level' => ['required_without:section_id', 'integer', 'between:1,10'],
            'section' => ['required_without:section_id', 'string', 'max:50'],
            'semester' => ['required', 'string', 'max:50'],
            'academic_year' => ['required', 'regex:/^\d{4}-\d{4}$/'],
            'status' => ['required', Rule::enum(CourseOfferingStatus::class)],
            'schedules' => ['required', 'array', 'min:1', 'max:10'],
            'schedules.*.schedule_id' => ['nullable', 'integer', 'exists:schedules,schedule_id'],
            'schedules.*.room_id' => ['required', Rule::exists('rooms', 'room_id')->where('status', 'Active')],
            'schedules.*.day_of_week' => ['required', Rule::in(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'])],
            'schedules.*.schedule_type' => ['required', Rule::in(['Lecture', 'Laboratory'])],
            'schedules.*.start_time' => ['required', 'date_format:H:i'],
            'schedules.*.end_time' => ['required', 'date_format:H:i', 'after:schedules.*.start_time'],
            'schedules.*.status' => ['nullable', Rule::in(['Active', 'Inactive'])],
            'instructor_id' => $this->user()->isAdministrator() && ! $currentOffering
                ? ['required', Rule::exists('users', 'user_id')->where('status', 'Active')->whereIn('role_id', Role::where('role_name', 'Instructor')->select('role_id'))]
                : ['prohibited'],
        ];
    }
}
