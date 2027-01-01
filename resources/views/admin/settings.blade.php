@extends('layouts.admin')

@section('page-title', 'System Settings - VeriFaceX')
@section('header-section', 'Administration')
@section('header-page', 'System Settings')
@section('header-icon', 'ri-settings-line')

@section('content')
<x-page-hero kicker="Administration" title="System Settings" icon="ri-settings-line" id="settingsPageTitle" />

<form method="POST" action="{{ route('admin.settings.update') }}">
    @csrf

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Attendance Rules</h3>
    </div>
    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
        <div class="form-group">
            <label class="form-label">Late Threshold (minutes)</label>
            <input type="number" name="late_threshold" class="form-input" value="10">
        </div>
        <div class="form-group">
            <label class="form-label">Auto-absent after (minutes)</label>
            <input type="number" name="auto_absent_after" class="form-input" value="30">
        </div>
        <div class="form-group">
            <label class="form-label">
                <input type="checkbox" name="enable_mask_detection" checked> Enable Mask Detection
            </label>
        </div>
        <div class="form-group">
            <label class="form-label">
                <input type="checkbox" name="enable_hat_detection" checked> Enable Hat Detection
            </label>
        </div>
        <div class="form-group">
            <label class="form-label">
                <input type="checkbox" name="enable_tailgating" checked> Enable Tailgating Alerts
            </label>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Privacy Settings (ISO/IEC 29100)</h3>
    </div>
    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
        <div class="form-group">
            <label class="form-label">Data Retention Period (days)</label>
            <input type="number" name="retention_days" class="form-input" value="365">
        </div>
        <div class="form-group">
            <label class="form-label">Require Re-consent Every (days)</label>
            <input type="number" name="consent_days" class="form-input" value="365">
        </div>
        <div class="form-group">
            <label class="form-label">
                <input type="checkbox" name="auto_purge" checked> Enable Automatic Purge of Old Logs
            </label>
        </div>
        <div class="form-group">
            <label class="form-label">
                <input type="checkbox" name="encrypt_embeddings"> Encrypt Facial Embeddings
            </label>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Notification Settings</h3>
    </div>
    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
        <div class="form-group">
            <label class="form-label">Admin Alert Email</label>
            <input type="email" name="admin_email" class="form-input" maxlength="254" value="admin@vsu.edu.ph">
        </div>
        <div class="form-group">
            <label class="form-label">SMS Gateway API Key</label>
            <input type="text" name="sms_api_key" class="form-input" placeholder="Enter API key">
        </div>
        <div class="form-group">
            <label class="form-label">SMTP Host</label>
            <input type="text" name="smtp_host" class="form-input" value="smtp.mail.com">
        </div>
        <div class="form-group">
            <label class="form-label">SMTP Port</label>
            <input type="number" name="smtp_port" class="form-input" value="587">
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">Academic Calendar</h3>
    </div>
    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
        <div class="form-group">
            <label class="form-label">Semester Start Date</label>
            <input type="date" name="semester_start" class="form-input" value="2026-01-15">
        </div>
        <div class="form-group">
            <label class="form-label">Semester End Date</label>
            <input type="date" name="semester_end" class="form-input" value="2026-05-15">
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header">
        <h3 class="card-title">System Configuration</h3>
    </div>
    <div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 15px;">
        <div class="form-group">
            <label class="form-label">System Name</label>
            <input type="text" name="system_name" class="form-input" value="VeriFaceX">
        </div>
        <div class="form-group">
            <label class="form-label">Timezone</label>
            <select name="timezone" class="form-input">
                <option value="Asia/Manila" selected>Asia/Manila (PHT)</option>
                <option value="UTC">UTC</option>
                <option value="America/New_York">America/New_York (EST)</option>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label">Log Level</label>
            <select name="log_level" class="form-input">
                <option value="info" selected>Info</option>
                <option value="debug">Debug</option>
                <option value="error">Error</option>
            </select>
        </div>
    </div>
</div>

<div style="display: flex; gap: 15px; margin-top: 20px;">
    <button type="submit" class="btn btn-primary">Save Changes</button>
    <button type="button" class="btn btn-secondary" data-app-notice data-confirm-tone="success" data-confirm-kicker="System settings" data-confirm-title="Defaults Restored" data-confirm-message="The interface settings have been reset to their default values." data-confirm-label="Done" data-confirm-icon="ri-refresh-line">Reset to Default</button>
</div>
</form>
@endsection
