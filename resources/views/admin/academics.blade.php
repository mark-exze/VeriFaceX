@extends('layouts.admin')
@section('page-title', 'Academic Management - VeriFaceX')
@section('header-section', 'Management')
@section('header-page', 'Academics')
@section('header-icon', 'ri-graduation-cap-line')
@section('content')
<x-page-hero kicker="Organized workspace" title="Academic Management" summary="Choose an area to open its records and management tools." icon="ri-graduation-cap-line" id="academicsPageTitle" compact />
@include('admin.partials.workspace-cards', ['workspaceLabel' => 'Academic management'])
@endsection
@section('extra-styles')
    @include('admin.partials.management-hub-styles')
@endsection
