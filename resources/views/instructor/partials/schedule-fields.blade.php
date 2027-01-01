@php
    $meetingInput = $scheduleIndex === '__INDEX__' ? [] : old('schedules.'.$scheduleIndex, []);
    $meetingValue = fn ($field, $default = '') => $meetingInput[$field] ?? $schedule?->{$field} ?? $default;
@endphp
<div class="meeting-row" data-meeting-row>
    @if($schedule?->schedule_id)<input type="hidden" name="schedules[{{ $scheduleIndex }}][schedule_id]" value="{{ $schedule->schedule_id }}">@endif
    <input type="hidden" name="schedules[{{ $scheduleIndex }}][status]" value="{{ $meetingValue('status', \App\Models\Schedule::STATUS_ACTIVE) }}">
    <div class="form-group"><label for="meeting-{{ $scheduleIndex }}-room_id">Room</label><select id="meeting-{{ $scheduleIndex }}-room_id" class="form-input" name="schedules[{{ $scheduleIndex }}][room_id]" required>@foreach($rooms as $room)<option value="{{ $room->room_id }}" @selected((string) $meetingValue('room_id') === (string) $room->room_id)>{{ $room->room_name }} - {{ $room->building_name }}</option>@endforeach</select><x-field-error :field="'schedules.'.$scheduleIndex.'.room_id'" /></div>
    <div class="form-group"><label for="meeting-{{ $scheduleIndex }}-day_of_week">Day</label><select id="meeting-{{ $scheduleIndex }}-day_of_week" class="form-input" name="schedules[{{ $scheduleIndex }}][day_of_week]" required>@foreach(['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'] as $day)<option @selected($meetingValue('day_of_week') === $day)>{{ $day }}</option>@endforeach</select><x-field-error :field="'schedules.'.$scheduleIndex.'.day_of_week'" /></div>
    <div class="form-group"><label for="meeting-{{ $scheduleIndex }}-schedule_type">Meeting Type</label><select id="meeting-{{ $scheduleIndex }}-schedule_type" class="form-input" name="schedules[{{ $scheduleIndex }}][schedule_type]" required>@foreach(['Lecture','Laboratory'] as $type)<option @selected($meetingValue('schedule_type', 'Lecture') === $type)>{{ $type }}</option>@endforeach</select><x-field-error :field="'schedules.'.$scheduleIndex.'.schedule_type'" /></div>
    <div class="form-group"><label for="meeting-{{ $scheduleIndex }}-start_time">Start Time</label><input type="time" id="meeting-{{ $scheduleIndex }}-start_time" class="form-input" name="schedules[{{ $scheduleIndex }}][start_time]" value="{{ substr($meetingValue('start_time'), 0, 5) }}" required><x-field-error :field="'schedules.'.$scheduleIndex.'.start_time'" /></div>
    <div class="form-group"><label for="meeting-{{ $scheduleIndex }}-end_time">End Time</label><input type="time" id="meeting-{{ $scheduleIndex }}-end_time" class="form-input" name="schedules[{{ $scheduleIndex }}][end_time]" value="{{ substr($meetingValue('end_time'), 0, 5) }}" required><x-field-error :field="'schedules.'.$scheduleIndex.'.end_time'" /></div>
    @unless($schedule?->schedule_id)<button type="button" class="btn btn-sm btn-danger remove-meeting" aria-label="Remove meeting">Remove</button>@else
        @unless(auth()->user()->isAdministrator())
            <button type="submit" form="deleteMeeting{{ $schedule->schedule_id }}" class="btn btn-sm btn-danger meeting-delete">Delete</button>
        @endunless
    @endunless
</div>
