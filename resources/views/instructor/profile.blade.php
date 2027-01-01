@extends('layouts.instructor')

@section('page-title', 'Profile')
@section('header-icon', 'ri-user-settings-line')
@section('header-section', 'Account')
@section('header-page', 'Profile')

@section('content')
<x-page-hero kicker="Account" title="My Profile" summary="Review your instructor account and keep your credentials secure." icon="ri-user-settings-line" id="profilePageTitle" />
<div class="profile-container">

    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    <div class="profile-grid">
        <div class="profile-card">
            <div class="card-header">
                <h3>Personal Information</h3>
            </div>
            <form method="POST" action="{{ route('instructor.profile.update') }}">
                @csrf
                <div class="form-group">
                    <label>Employee ID</label>
                    <input type="text" value="{{ $user->university_id }}" readonly class="input-readonly">
                </div>
                <div class="form-group">
                    <label>Full Name</label>
                    <input type="text" value="{{ $user->full_name }}" readonly class="input-readonly">
                    <small>Contact administrator to change name</small>
                </div>
                <div class="form-group">
                    <label>Role</label>
                    <input type="text" value="{{ $user->role }}" readonly class="input-readonly">
                </div>
                <div class="form-group">
                    <label>Email Address</label>
                    <input type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="254" autocomplete="off" spellcheck="false" placeholder="faculty@vsu.edu.ph" title="Use a valid email address on a working mail domain.">
                </div>
                <button type="submit" class="btn-save">Save Changes</button>
            </form>
        </div>

        <div class="profile-card">
            <div class="card-header">
                <h3>Change Password</h3>
            </div>
            <form method="POST" action="{{ route('instructor.profile.change-password') }}">
                @csrf
                <div class="form-group">
                    <label>Current Password</label>
                    <input type="password" name="current_password" required>
                </div>
                <div class="form-group">
                    <label>New Password</label>
                    <input type="password" name="password" required minlength="8">
                    <small>Minimum 8 characters</small>
                </div>
                <div class="form-group">
                    <label>Confirm New Password</label>
                    <input type="password" name="password_confirmation" required>
                </div>
                <button type="submit" class="btn-save">Change Password</button>
            </form>
        </div>
    </div>
</div>

<style>
    .profile-container { padding: 20px; }
    .profile-container h2 { margin-bottom: 20px; color: var(--vx-text); }

    .profile-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%,350px), 1fr)); gap: 25px; }
    .profile-card { background: var(--vx-surface); border: 1px solid var(--vx-border); border-radius: 10px; overflow: hidden; }
    .card-header { background: var(--vx-surface-raised); padding: 18px 20px; border-bottom: 1px solid var(--vx-border); }
    .card-header h3 { margin: 0; color: var(--vx-text); font-size: 1.1rem; }

    .form-group { margin-bottom: 18px; }
    .form-group label { display: block; font-weight: 600; margin-bottom: 8px; color: var(--vx-text); }
    .form-group input { width: 100%; padding: 10px 12px; border: 1px solid var(--vx-border-strong); border-radius: 6px; font-size: 0.95rem; }
    .form-group input:focus { outline: none; border-color: var(--vx-brand); box-shadow: 0 0 0 3px rgba(0, 99, 65, 0.1); }
    .input-readonly { background: var(--vx-surface-muted); color: var(--vx-text-muted); }
    .form-group small { display: block; margin-top: 5px; font-size: 0.8rem; color: var(--vx-text-muted); }

    .btn-save { width: 100%; padding: 12px; background: var(--vx-brand); color: var(--vx-canvas); border: none; border-radius: 6px; cursor: pointer; font-size: 1rem; font-weight: 600; }
    .btn-save:hover { background: var(--vx-brand-strong); }

    .consent-section { padding: 20px; }
    .consent-info { display: flex; gap: 15px; margin-bottom: 20px; padding-bottom: 20px; border-bottom: 1px solid var(--vx-border); }
    .consent-info i { font-size: 2rem; color: var(--vx-brand); }
    .consent-info h4 { margin: 0 0 5px; color: var(--vx-text); }
    .consent-info p { margin: 0; color: var(--vx-text-muted); font-size: 0.9rem; }

    .checkbox-label { display: flex; align-items: flex-start; gap: 12px; cursor: pointer; margin-bottom: 15px; }
    .checkbox-label input { width: 20px; height: 20px; margin-top: 2px; }
    .checkbox-label span { color: var(--vx-text); line-height: 1.5; }

    .consent-date { font-size: 0.85rem; color: var(--vx-text-muted); margin-bottom: 15px; }

    .alert { padding: 12px 16px; border-radius: 6px; margin-bottom: 20px; }
    .alert-success { background: var(--vx-brand-soft); color: var(--vx-success-strong); }
    .alert-error { background: var(--vx-danger-soft); color: var(--vx-danger-strong); }

    @media (max-width: 768px) {
        .profile-grid { grid-template-columns: 1fr; }
    }
</style>
@endsection
