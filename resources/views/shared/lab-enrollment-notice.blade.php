@extends(auth()->user()->isAdministrator() ? 'layouts.admin' : 'layouts.student')
@section('page-title', 'Face Enrollment')
@section('content')
<div class="card" style="padding:24px">
    <h1>Face enrollment at the laboratory</h1>
    <p>Visit the authorized laboratory workstation to give consent and enroll or request a replacement. Your images and facial templates are not uploaded from this cloud page.</p>
    <p>An administrator reviews replacement requests in the laboratory. Contact your instructor to arrange a visit.</p>
</div>
@endsection
