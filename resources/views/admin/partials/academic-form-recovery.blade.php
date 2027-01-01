@if($errors->any() && in_array(old('_academic_form'), ['add', 'edit'], true))
@php
    $failedForm = old('_academic_form');
    $recordId = filter_var(old('_academic_record'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $submittedFields = collect($fields)->mapWithKeys(fn ($field) => [$field => old($field, '')]);
@endphp
<script>
(() => {
    const modal = document.getElementById(@json($failedForm.'Modal'));
    const form = modal?.querySelector('form');
    if (!form) return;
    const fields = @json($submittedFields);
    Object.entries(fields).forEach(([name, value]) => {
        const field = form.elements.namedItem(name);
        if (field) field.value = value ?? '';
    });
    @if($failedForm === 'edit')
    @if(!$recordId) return; @endif
    form.action = @json($baseUrl).replace(/\/$/, '') + '/' + @json($recordId);
    @endif
    modal.style.display = 'flex';
    modal.querySelector('input:not([type="hidden"]), select')?.focus();
})();
</script>
@endif
