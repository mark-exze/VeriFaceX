@extends('layouts.instructor')

@section('page-title', 'Attendance Records')

@section('content')
<x-page-hero title="Attendance Records" summary="View, filter, and manage attendance records per class." icon="ri-file-list-3-line" id="attendanceRecordsPageTitle" />

<div class="attendance-container">

    <div class="filter-bar">
        <form method="GET" action="{{ route('instructor.attendance-records') }}" class="filter-form">
            <div class="form-group">
                <label>Select Class</label>
                <select name="course_id" onchange="this.form.submit()">
                    <option value="">Choose a class...</option>
                    @foreach($courses ?? [] as $course)
                    <option value="{{ $course->id }}" {{ ($selectedCourse?->id == $course->id) ? 'selected' : '' }}>
                        {{ $course->code }} - {{ $course->name }}
                    </option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label>Date</label>
                <input type="date" name="date" value="{{ $selectedDate ?? date('Y-m-d') }}" onchange="this.form.submit()">
            </div>
        </form>
    </div>

    @if($selectedCourse)
    <div class="summary-section">
        <h3>Attendance Summary for {{ $selectedCourse->code }} on {{ \Carbon\Carbon::parse($selectedDate)->format('F j, Y') }}</h3>
        <div class="chart-row">
            <div class="chart-container">
                <canvas id="attendanceChart"></canvas>
            </div>
            <div class="summary-stats">
                <div class="stat present">
                    <span class="stat-value">{{ $presentCount }}</span>
                    <span class="stat-label">Present</span>
                </div>
                <div class="stat late">
                    <span class="stat-value">{{ $lateCount }}</span>
                    <span class="stat-label">Late</span>
                </div>
                <div class="stat absent">
                    <span class="stat-value">{{ $absentCount }}</span>
                    <span class="stat-label">Absent</span>
                </div>
                <div class="stat total-stat">
                    <span class="stat-value">{{ $presentCount + $lateCount + $absentCount }}</span>
                    <span class="stat-label">Total</span>
                </div>
            </div>
        </div>
    </div>

    <div class="records-table">
        <table>
            <thead>
                <tr>
                    <th>Student ID</th>
                    <th>Student Name</th>
                    <th>Time In</th>
                    <th>Status</th>
                    <th>Verification</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($attendanceRecords ?? [] as $record)
                <tr>
                    <td>{{ $record->user_id }}</td>
                    <td>{{ $record->user?->full_name ?? '' }}</td>
                    <td>{{ $record->created_at->format('h:i A') }}</td>
                    <td>
                        <span class="status-badge {{ $record->status }}">{{ ucfirst($record->status) }}</span>
                    </td>
                    <td>{{ $record->verification_method ?? 'Face + Barcode' }}</td>
                    <td>
                        @if(in_array($record->status, ['mismatch', 'flagged']))
                        <button class="btn-validate" onclick="openValidateModal({{ $record->session_id }})">Validate</button>
                        @else
                        <span class="text-muted">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="6" class="text-center">No attendance records found for this date.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="export-section">
        <button class="btn-export" onclick="exportRecords('pdf')"><i class="ri-file-pdf-line"></i> Export PDF</button>
        <button class="btn-export" onclick="exportRecords('csv')"><i class="ri-file-excel-line"></i> Export CSV</button>
    </div>
    @else
    <div class="empty-state empty-state--stacked">
        <i class="ri-file-list-3-line"></i>
        <p>Select a class to view attendance records.</p>
    </div>
    @endif
</div>

<div class="modal" id="validateModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Validate Attendance Record</h3>
            <button class="modal-close" onclick="closeValidateModal()">&times;</button>
        </div>
        <div class="modal-body">
            <p>Review and validate the attendance record.</p>
            <div class="validation-options">
                <label class="option">
                    <input type="radio" name="action" value="confirm" checked>
                    <span>Confirm as correct</span>
                </label>
                <label class="option">
                    <input type="radio" name="action" value="absent">
                    <span>Mark as absent</span>
                </label>
                <label class="option">
                    <input type="radio" name="action" value="manual">
                    <span>Add manual note</span>
                </label>
            </div>
            <textarea id="manualNote" placeholder="Enter note (optional)" style="display: none; width: 100%; margin-top: 10px; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px;"></textarea>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" onclick="closeValidateModal()">Cancel</button>
            <button class="btn-primary" onclick="saveValidation()">Save</button>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.9/dist/chart.umd.min.js" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
<script>
    document.querySelectorAll('input[name="action"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            document.getElementById('manualNote').style.display = this.value === 'manual' ? 'block' : 'none';
        });
    });

    document.addEventListener('DOMContentLoaded', function() {
        @if($selectedCourse)
        const ctx = document.getElementById('attendanceChart').getContext('2d');
        new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: ['Present', 'Late', 'Absent'],
                datasets: [{
                    data: [{{ $presentCount }}, {{ $lateCount }}, {{ $absentCount }}],
                    backgroundColor: ['#10b981', '#f59e0b', '#ef4444'],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '60%',
                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }
            }
        });
        @endif
    });

    function openValidateModal(id) {
        document.getElementById('validateModal').style.display = 'flex';
        window.currentRecordId = id;
    }

    function closeValidateModal() {
        document.getElementById('validateModal').style.display = 'none';
    }

    function saveValidation() {
        alert('Validation saved for record ' + window.currentRecordId);
        closeValidateModal();
    }

    function exportRecords(format) {
        alert('Exporting as ' + format.toUpperCase());
    }
</script>

<style>
    .attendance-container { padding: 20px; }
    .attendance-container h2 { margin-bottom: 5px; color: #1e293b; }
    .attendance-container > p { margin-bottom: 20px; color: #6b7280; }
    .filter-bar { background: white; padding: 20px; border-radius: 8px; border: 1px solid #e5e7eb; margin-bottom: 20px; }
    .filter-form { display: flex; gap: 20px; flex-wrap: wrap; }
    .form-group { flex: 1; min-width: 200px; }
    .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: #374151; }
    .form-group select, .form-group input { width: 100%; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px; }
    .summary-section { background: white; padding: 20px; border-radius: 8px; border: 1px solid #e5e7eb; margin-bottom: 20px; }
    .summary-section h3 { margin: 0 0 20px; font-size: 1rem; color: #374151; }
    .chart-row { display: flex; align-items: center; gap: 40px; flex-wrap: wrap; }
    .chart-wrapper { display: flex; flex-direction: column; align-items: center; }
    .chart-container { width: 180px; height: 180px; }
    .chart-label { margin-top: 10px; font-size: 0.85rem; color: #6b7280; }
    .summary-stats { display: flex; gap: 15px; flex-wrap: wrap; flex: 1; justify-content: center; }
    .stat { text-align: center; padding: 20px 30px; border-radius: 12px; min-width: 100px; }
    .stat.present { background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%); }
    .stat.late { background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%); }
    .stat.absent { background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%); }
    .stat-value { display: block; font-size: 2rem; font-weight: 700; color: #1f2937; }
    .stat-label { color: #6b7280; font-size: 0.85rem; font-weight: 500; }
    .total-stat { background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%); }
    .records-table { background: white; border-radius: 8px; overflow: hidden; border: 1px solid #e5e7eb; margin-bottom: 20px; }
    .records-table table { width: 100%; border-collapse: collapse; }
    .records-table th, .records-table td { padding: 14px 16px; text-align: left; border-bottom: 1px solid #e5e7eb; }
    .records-table th { background: #f8fafc; font-weight: 600; font-size: 0.85rem; color: #6b7280; }
    .records-table tr:last-child td { border-bottom: none; }
    .status-badge { padding: 4px 12px; border-radius: 20px; font-size: 0.8rem; font-weight: 500; }
    .status-badge.present { background: #d1fae5; color: #065f46; }
    .status-badge.late { background: #fef3c7; color: #92400e; }
    .status-badge.absent { background: #fee2e2; color: #991b1b; }
    .status-badge.mismatch, .status-badge.flagged { background: #fef3c7; color: #92400e; }
    .btn-validate { padding: 6px 12px; background: #006341; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.85rem; }
    .text-muted { color: #9ca3af; }
    .text-center { text-align: center; }
    .export-section { display: flex; gap: 10px; }
    .btn-export { display: flex; align-items: center; gap: 8px; padding: 10px 20px; background: white; border: 1px solid #e5e7eb; border-radius: 6px; cursor: pointer; color: #374151; }
    .btn-export:hover { background: #f9fafb; }
    .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; z-index: 1000; }
    .modal-content { background: white; border-radius: 12px; width: 90%; max-width: 450px; box-shadow: 0 4px 20px rgba(0,0,0,0.15); }
    .modal-header { display: flex; justify-content: space-between; align-items: center; padding: 20px; border-bottom: 1px solid #f1f5f9; }
    .modal-header h3 { margin: 0; color: #1e293b; }
    .modal-close { background: none; border: none; font-size: 1.5rem; cursor: pointer; color: #6b7280; }
    .modal-body { padding: 20px; }
    .modal-body p { color: #6b7280; margin-bottom: 15px; }
    .validation-options { display: flex; flex-direction: column; gap: 12px; }
    .option { display: flex; align-items: center; gap: 10px; cursor: pointer; }
    .option input { width: 18px; height: 18px; }
    .modal-footer { padding: 20px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 10px; }
    .btn-secondary { padding: 10px 20px; background: #f1f5f9; border: none; border-radius: 6px; cursor: pointer; color: #374151; }
    .btn-primary { padding: 10px 20px; background: #006341; border: none; border-radius: 6px; cursor: pointer; color: white; }
</style>
@endsection
