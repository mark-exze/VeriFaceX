@extends('layouts.admin')
@section('page-title', 'Monitoring and Records - VeriFaceX')
@section('header-section', 'Management')
@section('header-page', 'Monitoring & Records')
@section('header-icon', 'ri-radar-line')
@section('content')
<x-page-hero kicker="Consolidated oversight" title="Monitoring & Records" summary="Open biometric, monitoring, attendance, verification, occupancy, and alert records from one organized workspace." icon="ri-radar-line" id="operationsPageTitle" />
@include('admin.partials.workspace-cards', ['workspaceLabel' => 'Monitoring and records'])
@endsection
@section('extra-styles')
    @include('admin.partials.management-hub-styles')
@endsection
