@extends('layouts.admin')

@section('page-title', 'Alerts - VeriFaceX')
@section('header-section', 'Monitoring & Records')
@section('header-page', 'Alerts')
@section('header-icon', 'ri-alert-line')

@section('content')
<x-page-hero kicker="Monitoring & Records" title="Alerts" icon="ri-alert-line" id="alertsPageTitle" />

<div class="card">
    <div class="card-header">
        <form method="GET" action="{{ route('admin.alerts') }}" class="filter-bar">
            <input type="date" name="date_from" class="form-input" value="{{ request('date_from') }}">
            <input type="date" name="date_to" class="form-input" value="{{ request('date_to') }}">
            <select name="type" class="form-input">
                <option value="">All Types</option>
                <option value="mismatch">Mismatch</option>
                <option value="obstruction">Obstruction</option>
                <option value="tailgating">Tailgating</option>
            </select>
            <button type="submit" class="btn btn-primary">Filter</button>
        </form>
    </div>
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Timestamp</th>
                    <th>Alert Type</th>
                    <th>Course</th>
                    <th>User</th>
                    <th>Details</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="6" style="text-align: center; color: #64748b;">No alerts to display</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
@endsection