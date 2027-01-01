<script>
(() => {
    const meetingRowsContainer = document.getElementById('meetingRows');
    const meetingTemplate = document.getElementById('meetingTemplate');
    const addMeetingButton = document.getElementById('addMeeting');
    if (!meetingRowsContainer || !meetingTemplate || !addMeetingButton) return;
    const indexes = [...meetingRowsContainer.querySelectorAll('[name]')]
        .map(field => Number(field.name.match(/^schedules\[(\d+)\]/)?.[1] ?? -1));
    let nextMeetingIndex = Math.max(-1, ...indexes) + 1;
    addMeetingButton.addEventListener('click', () => {
        meetingRowsContainer.insertAdjacentHTML('beforeend', meetingTemplate.innerHTML.replaceAll('__INDEX__', String(nextMeetingIndex++)));
        meetingRowsContainer.lastElementChild.querySelector('select, input:not([type="hidden"])')?.focus();
    });
    meetingRowsContainer.addEventListener('click', event => {
        const remove = event.target.closest('.remove-meeting');
        if (remove) {
            remove.closest('[data-meeting-row]').remove();
            addMeetingButton.focus();
        }
    });
})();
</script>
