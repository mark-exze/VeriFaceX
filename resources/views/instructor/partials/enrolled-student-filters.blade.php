<x-filter-panel label="Enrolled student filters">
    <div class="filter-grid" data-enrollment-student-filters="[data-enrolled-student]">
        <label>Program<select class="form-input" data-student-filter="program" aria-label="Enrolled student program"><option value="">All programs</option></select></label>
        <label>Year level<select class="form-input" data-student-filter="year" aria-label="Enrolled student year level"><option value="">All years</option></select></label>
        <label>Section<select class="form-input" data-student-filter="section" aria-label="Enrolled student section"><option value="">All sections</option></select></label>
        <button type="button" class="btn btn-secondary" data-clear-student-filters>Clear filters</button>
    </div>
</x-filter-panel>
