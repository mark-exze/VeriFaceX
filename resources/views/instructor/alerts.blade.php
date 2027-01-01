@extends('layouts.instructor')

@section('page-title', 'Alerts')

@section('content')
<x-page-hero title="Alerts" summary="View and resolve system-generated alerts for your classes." icon="ri-alarm-warning-line" id="alertsPageTitle" />

<div class="alerts-container">

    <div class="filters-bar">
        <form method="GET" action="{{ route('instructor.alerts') }}" class="filters-form">
            <div class="form-group">
                <label>Class</label>
                <select name="class" onchange="this.form.submit()">
                    <option value="all">All Classes</option>
                    @foreach($courses ?? [] as $course)
                    <option value="{{ $course->id }}">{{ $course->code }} - {{ $course->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label>Alert Type</label>
                <select name="type" onchange="this.form.submit()">
                    <option value="all">All Types</option>
                    <option value="mismatch">Mismatch</option>
                    <option value="obstruction">Obstruction</option>
                    <option value="tailgating">Tailgating</option>
                </select>
            </div>
            <div class="form-group">
                <label>Status</label>
                <select name="status" onchange="this.form.submit()">
                    <option value="all">All Status</option>
                    <option value="unresolved">Unresolved</option>
                    <option value="resolved">Resolved</option>
                </select>
            </div>
            <div class="form-group">
                <label>Date From</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}" onchange="this.form.submit()">
            </div>
            <div class="form-group">
                <label>Date To</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}" onchange="this.form.submit()">
            </div>
        </form>
    </div>

    <div class="bulk-actions">
        <label class="checkbox-label">
            <input type="checkbox" id="selectAll" onchange="toggleSelectAll()"> Select All
        </label>
        <button class="btn-bulk" onclick="bulkResolve()" disabled id="bulkResolveBtn">
            <i class="ri-check-line"></i> Mark Selected as Resolved
        </button>
    </div>

    <div class="alerts-table">
        <table>
            <thead>
                <tr>
                    <th></th>
                    <th>Timestamp</th>
                    <th>Class</th>
                    <th>Student</th>
                    <th>Alert Type</th>
                    <th>Details</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($alerts ?? [] as $alert)
                <tr>
                    <td><input type="checkbox" class="alert-checkbox" value="{{ $alert->id }}"></td>
                    <td>{{ $alert->created_at->format('M d, Y h:i A') }}</td>
                    <td>{{ $alert->course->code ?? '-' }}</td>
                    <td>{{ $alert->user->full_name ?? 'Unknown' }}</td>
                    <td><span class="alert-type {{ $alert->type }}">{{ ucfirst($alert->type) }}</span></td>
                    <td>{{ $alert->details ?? $alert->action }}</td>
                    <td>
                        <span class="status-badge {{ $alert->status }}">{{ ucfirst($alert->status) }}</span>
                    </td>
                    <td>
                        <button class="btn-resolve" @if($alert->status !== 'unresolved') style="display:none" @endif onclick="openResolveModal({{ $alert->id }})">Resolve</button>
                        @if($alert->status === 'resolved')
                        <span class="text-muted">—</span>
                        @endif
                    </td>
                </tr>
                @empty
                <tr><td colspan="8" class="text-center">No alerts found.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="export-section">
        <button class="btn-export" onclick="exportAlerts('pdf')"><i class="ri-file-pdf-line"></i> Export PDF</button>
        <button class="btn-export" onclick="exportAlerts('csv')"><i class="ri-file-excel-line"></i> Export CSV</button>
    </div>
</div>

<div class="modal" id="resolveModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3>Resolve Alert</h3>
            <button class="modal-close" onclick="closeResolveModal()">&times;</button>
        </div>
        <div class="modal-body">
            <p>Resolve this alert and optionally add a note.</p>
            <div class="resolve-options">
                <label class="option">
                    <input type="radio" name="resolve_action" value="resolved" checked>
                    <span>Mark as resolved</span>
                </label>
            </div>
            <textarea id="resolveNote" placeholder="Add a note (optional)" style="width: 100%; margin-top: 15px; padding: 10px; border: 1px solid #d1d5db; border-radius: 6px; min-height: 80px;"></textarea>
        </div>
        <div class="modal-footer">
            <button class="btn-secondary" onclick="closeResolveModal()">Cancel</button>
            <button class="btn-primary" onclick="saveResolve()">Save Resolution</button>
        </div>
    </div>
</div>

<script>
    function toggleSelectAll() {
        const selectAll = document.getElementById('selectAll');
        const checkboxes = document.querySelectorAll('.alert-checkbox');
        checkboxes.forEach(cb => cb.checked = selectAll.checked);
        updateBulkButton();
    }

    function updateBulkButton() {
        const checked = document.querySelectorAll('.alert-checkbox:checked').length;
        document.getElementById('bulkResolveBtn').disabled = checked === 0;
    }

    document.querySelectorAll('.alert-checkbox').forEach(cb => {
        cb.addEventListener('change', updateBulkButton);
    });

    function bulkResolve() {
        const checked = document.querySelectorAll('.alert-checkbox:checked');
        if (checked.length === 0) return;

        const ids = Array.from(checked).map(cb => cb.value);
        if (confirm('Resolve ' + ids.length + ' selected alert(s)?')) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '{{ route("instructor.alerts.bulk-resolve") }}';

            const csrf = document.createElement('input');
            csrf.type = 'hidden';
            csrf.name = '_token';
            csrf.value = '{{ csrf_token() }}';
            form.appendChild(csrf);

            ids.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'alert_ids[]';
                input.value = id;
                form.appendChild(input);
            });

            document.body.appendChild(form);
            form.submit();
        }
    }

    function openResolveModal(id) {
        document.getElementById('resolveModal').style.display = 'flex';
        window.currentAlertId = id;
    }

    function closeResolveModal() {
        document.getElementById('resolveModal').style.display = 'none';
    }

    function saveResolve() {
        const note = document.getElementById('resolveNote').value;
        alert('Alert resolved with note: ' + (note || 'None'));
        closeResolveModal();
    }

    function exportAlerts(format) {
        alert('Exporting alerts as ' + format.toUpperCase());
    }
</script>

<style>
    .alerts-container { padding: 20px; }
    .alerts-container h2 { margin-bottom: 5px; color: #1e293b; }
    .alerts-container > p { margin-bottom: 20px; color: #6b7280; }

    .filters-bar { background: white; padding: 20px; border-radius: 8px; border: 1px solid #e5e7eb; margin-bottom: 20px; }
    .filters-form { display: flex; gap: 15px; flex-wrap: wrap; }
    .form-group { min-width: 150px; flex: 1; }
    .form-group label { display: block; font-weight: 600; margin-bottom: 6px; color: #374151; font-size: 0.85rem; }
    .form-group select, .form-group input { width: 100%; padding: 8px 10px; border: 1px solid #d1d5db; border-radius: 6px; }

    .bulk-actions { display: flex; align-items: center; gap: 20px; margin-bottom: 15px; }
    .checkbox-label { display: flex; align-items: center; gap: 8px; cursor: pointer; }
    .checkbox-label input { width: 18px; height: 18px; }
    .btn-bulk { display: flex; align-items: center; gap: 6px; padding: 8px 16px; background: #006341; color: white; border: none; border-radius: 6px; cursor: pointer; }
    .btn-bulk:disabled { background: #9ca3af; cursor: not-allowed; }

    .alerts-table { background: white; border-radius: 8px; overflow: hidden; border: 1px solid #e5e7eb; margin-bottom: 20px; }
    .alerts-table table { width: 100%; border-collapse: collapse; }
    .alerts-table th, .alerts-table td { padding: 12px 14px; text-align: left; border-bottom: 1px solid #e5e7eb; }
    .alerts-table th { background: #f8fafc; font-weight: 600; font-size: 0.8rem; color: #6b7280; text-transform: uppercase; }
    .alerts-table tr:last-child td { border-bottom: none; }

    .alert-type { padding: 4px 10px; border-radius: 4px; font-size: 0.8rem; font-weight: 500; }
    .alert-type.mismatch { background: #fef3c7; color: #92400e; }
    .alert-type.obstruction { background: #fee2e2; color: #991b1b; }
    .alert-type.tailgating { background: #e0e7ff; color: #3730a3; }

    .status-badge { padding: 4px 10px; border-radius: 12px; font-size: 0.8rem; }
    .status-badge.unresolved { background: #fee2e2; color: #dc2626; }
    .status-badge.resolved { background: #d1fae5; color: #065f46; }

    .btn-resolve { padding: 6px 12px; background: #006341; color: white; border: none; border-radius: 4px; cursor: pointer; font-size: 0.85rem; }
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
    .resolve-options { display: flex; flex-direction: column; gap: 10px; }
    .option { display: flex; align-items: center; gap: 10px; cursor: pointer; }
    .option input { width: 18px; height: 18px; }
    .modal-footer { padding: 20px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 10px; }
    .btn-secondary { padding: 10px 20px; background: #f1f5f9; border: none; border-radius: 6px; cursor: pointer; color: #374151; }
    .btn-primary { padding: 10px 20px; background: #006341; border: none; border-radius: 6px; cursor: pointer; color: white; }
</style>
@endsection