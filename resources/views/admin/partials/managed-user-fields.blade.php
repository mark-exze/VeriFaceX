@php($isCreate = $isCreate ?? str_ends_with($idPrefix, 'Add'))
@php($accountType = $accountType ?? (str_starts_with($idPrefix, 'student') ? 'Student' : 'Instructor'))
@php($showStudentFieldErrors = $accountType === 'Student' && old('form_context') === ($isCreate ? 'create' : 'edit'))
<div class="managed-user-grid">
<div class="managed-user-section-heading managed-user-section-first"><span>Personal information</span><small>Fields are required unless marked optional.</small></div>
@if($accountType === 'Student')
<div class="form-group">
<label class="form-label" for="{{ $idPrefix }}_university_id">{{ $idLabel }}</label>
<input id="{{ $idPrefix }}_university_id" name="university_id" class="form-input" value="{{ $isCreate ? old('university_id') : '' }}" pattern="A[0-9]{2}-[0-9]{2}-[0-9]{5}" inputmode="text" data-normalize-student-id autocomplete="off" spellcheck="false" maxlength="40" placeholder="A23-01-00681" title="Use A followed by two digits, a hyphen, two digits, a hyphen, and five digits (for example, A23-01-00681)." aria-describedby="{{ $idPrefix }}_university_id_help{{ $showStudentFieldErrors && $errors->has('university_id') ? ' '.$idPrefix.'_university_id_error' : '' }}" @if($showStudentFieldErrors && $errors->has('university_id')) aria-invalid="true" @endif required>
<small id="{{ $idPrefix }}_university_id_help" class="form-help">Format: A23-01-00212. Case, spacing and missing leading zeros are corrected when you leave this field.</small>
@if($showStudentFieldErrors) @error('university_id')<small id="{{ $idPrefix }}_university_id_error" class="form-error">{{ $message }}</small>@enderror @endif
</div>
@else
<div class="form-group"><label class="form-label" for="{{ $idPrefix }}_university_id">{{ $idLabel }}</label><input id="{{ $idPrefix }}_university_id" name="university_id" class="form-input" value="{{ $isCreate ? old('university_id') : '' }}" maxlength="255" autocomplete="off" required></div>
@endif
<div class="form-group"><label class="form-label" for="{{ $idPrefix }}_first_name">First Name</label><input id="{{ $idPrefix }}_first_name" name="first_name" class="form-input" value="{{ $isCreate ? old('first_name') : '' }}" maxlength="255" required></div>
<div class="form-group"><label class="form-label" for="{{ $idPrefix }}_middle_name">Middle Name <span class="optional-label">(optional)</span></label><input id="{{ $idPrefix }}_middle_name" name="middle_name" class="form-input" value="{{ $isCreate ? old('middle_name') : '' }}" maxlength="255"></div>
<div class="form-group"><label class="form-label" for="{{ $idPrefix }}_last_name">Last Name</label><input id="{{ $idPrefix }}_last_name" name="last_name" class="form-input" value="{{ $isCreate ? old('last_name') : '' }}" maxlength="255" required></div>
@if($accountType === 'Student')
<div class="form-group">
<label class="form-label" for="{{ $idPrefix }}_email">Email</label>
<input id="{{ $idPrefix }}_email" type="email" name="email" class="form-input" value="{{ $isCreate ? old('email') : '' }}" maxlength="254" autocomplete="off" spellcheck="false" placeholder="student@vsu.edu.ph" title="Use a valid email address on a working mail domain, for example student@vsu.edu.ph." aria-describedby="{{ $idPrefix }}_email_help{{ $showStudentFieldErrors && $errors->has('email') ? ' '.$idPrefix.'_email_error' : '' }}" @if($showStudentFieldErrors && $errors->has('email')) aria-invalid="true" @endif required>
<small id="{{ $idPrefix }}_email_help" class="form-help">Use a valid address at VSU, Gmail, or another working mail domain.</small>
@if($showStudentFieldErrors) @error('email')<small id="{{ $idPrefix }}_email_error" class="form-error">{{ $message }}</small>@enderror @endif
</div>
@else
<div class="form-group"><label class="form-label" for="{{ $idPrefix }}_email">Email</label><input id="{{ $idPrefix }}_email" type="email" name="email" class="form-input" value="{{ $isCreate ? old('email') : '' }}" maxlength="254" autocomplete="off" spellcheck="false" required></div>
@endif
@if($accountType === 'Student')
<div class="managed-user-section-heading"><span>Academic assignment</span><small>Set the program, year and section.</small></div>
<div class="form-group"><label class="form-label" for="{{ $idPrefix }}_program">Program</label><select id="{{ $idPrefix }}_program" name="program" class="form-input" required><option value="">Choose program</option><option value="BSIT" @selected($isCreate && old('program') === 'BSIT')>BSIT</option></select></div>
<div class="form-group"><label class="form-label" for="{{ $idPrefix }}_year_level">Year Level</label><select id="{{ $idPrefix }}_year_level" name="year_level" class="form-input" required><option value="">Choose year</option>@foreach(range(1, 5) as $year)<option value="{{ $year }}" @selected($isCreate && (string) old('year_level') === (string) $year)>Year {{ $year }}</option>@endforeach</select></div>
<div class="form-group"><label class="form-label" for="{{ $idPrefix }}_section">Section</label><select id="{{ $idPrefix }}_section" name="section" class="form-input" required><option value="">Choose section</option>@foreach(range('A', 'E') as $section)<option value="{{ $section }}" @selected($isCreate && old('section') === $section)>Section {{ $section }}</option>@endforeach</select></div>
@endif
<div class="form-group"><label class="form-label" for="{{ $idPrefix }}_status">Status</label><select id="{{ $idPrefix }}_status" name="status" class="form-input"><option value="Active" @selected($isCreate && old('status', 'Active') === 'Active')>Active</option><option value="Inactive" @selected($isCreate && old('status') === 'Inactive')>Inactive</option></select></div>
@if($includePassword)
<div class="managed-user-section-heading"><span>Account security</span><small>Set the temporary credentials used for the first sign-in.</small></div>
<div class="form-group"><label class="form-label">Temporary Password</label><input type="password" name="temporary_password" class="form-input" minlength="8" autocomplete="new-password" required></div>
<div class="form-group"><label class="form-label">Confirm Temporary Password</label><input type="password" name="temporary_password_confirmation" class="form-input" minlength="8" autocomplete="new-password" required></div>
<p class="password-policy-hint">Use 8+ characters with an uppercase letter, number, and symbol. Common passwords are rejected.</p>
@endif
</div>

@once
<script>
(() => {
 const normalize = input => {
  let value = input.value.normalize('NFKC').toUpperCase()
   .replace(/[\u0660-\u0669\u06F0-\u06F9\u0966-\u096F]/g, digit => String(digit.charCodeAt(0) - (digit.charCodeAt(0) >= 0x0966 ? 0x0966 : digit.charCodeAt(0) >= 0x06F0 ? 0x06F0 : 0x0660)))
   .replace(/[\u2010-\u2015\u2212\u00AD]/g, '-').replace(/\p{C}+/gu, '').trim()
   .replace(/^A\s*/, 'A').replace(/[\s/_.-]+/g, '-');
  let parts = value.match(/^A([0-9]+)-([0-9]+)-([0-9]+)$/);
  if (parts) {
   const groups = parts.slice(1).map(part => part.replace(/^0+/, '') || '0');
   if(groups[0].length <= 2 && groups[1].length <= 2 && groups[2].length <= 5)
    value = `A${groups[0].padStart(2,'0')}-${groups[1].padStart(2,'0')}-${groups[2].padStart(5,'0')}`;
  } else { parts = value.match(/^A([0-9]{2})-?([0-9]{2})-?([0-9]{5})$/); if(parts) value = `A${parts[1]}-${parts[2]}-${parts[3]}`; }
  if (/^A[0-9]{2}-[0-9]{2}-[0-9]{5}$/.test(value)) input.value = value;
 };
 document.addEventListener('blur', event => { if(event.target.matches('[data-normalize-student-id]')) normalize(event.target); }, true);
 document.addEventListener('input', event => {
  if(event.target.matches('[data-normalize-student-id]')) event.target.value = event.target.value.toUpperCase();
 });
 document.addEventListener('keydown', event => { if(event.key === 'Enter' && event.target.matches('[data-normalize-student-id]')) normalize(event.target); }, true);
})();
</script>
@endonce
