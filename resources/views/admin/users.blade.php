@extends('layouts.admin')
@section('page-title', 'Users - VeriFaceX')
@section('header-section', 'Management')
@section('header-page', 'Users')
@section('header-icon', 'ri-group-line')
@section('content')
<x-page-hero kicker="Management" title="Users" summary="Manage student and instructor accounts, credentials, and portal access." icon="ri-group-line" id="usersTitle" />
@include('admin.partials.workspace-cards', ['workspaceLabel' => 'User management'])
@endsection
@section('extra-styles')
    @include('admin.partials.management-hub-styles')
@endsection
