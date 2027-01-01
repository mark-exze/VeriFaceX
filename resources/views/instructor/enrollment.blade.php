@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.instructor')

@section('page-title', 'Enrollment')
@section('header-icon', 'ri-user-add-line')
@section('header-section', auth()->user()->isAdministrator() ? 'Academics' : 'Teaching')
@section('header-page', 'Enrollment')

@section('content')
@include('instructor.partials.section-enrollment')
@endsection
