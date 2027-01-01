@extends('layouts.admin')
@section('header-page','Activities')
@section('header-section','Learning')
@section('content')
<x-page-hero kicker="Learning" title="Activities" summary="Configure three-stage activities and review participant progress." icon="ri-puzzle-line" />
@if(!$ready)<div class="card">Activity setup is pending. Run the approved module migration before using these tools.</div>@else
<p><a class="btn btn-primary" href="{{ route('admin.activities.create') }}">Create activity</a></p>
<div class="card table-container"><table><thead><tr><th>Activity</th><th>Participation</th><th>Attempts</th><th>Actions</th></tr></thead><tbody>@forelse($activities as $activity)<tr><td>{{ $activity->title }}</td><td>{{ $activity->is_open ? 'Open' : 'Closed' }}</td><td>{{ $activity->attempts_count }}</td><td><a class="btn btn-secondary" href="{{ route('admin.activities.edit',$activity) }}">Configure / preview</a> <a class="btn btn-secondary" href="{{ route('admin.activities.results',$activity) }}">Results</a></td></tr>@empty<tr><td colspan="4">No activities configured. Create one with your own questions and approved identities.</td></tr>@endforelse</tbody></table></div>{{ $activities->withQueryString()->links() }}
@endif
@endsection
