@extends('layouts.student')

@section('page-title', 'Notifications - VeriFaceX')
@section('header-icon', 'ri-notification-3-line')
@section('header-section', 'Updates')
@section('header-page', 'Notifications')

@section('content')
<x-page-hero title="Notifications" id="notificationsPageTitle" />

<div class="card">
    @forelse($notifications ?? [] as $notification)
    <div class="notification-item">
        <div class="notif-icon">
            @if($notification->type == 'mismatch')
            <i class="ri-alert-line"></i>
            @elseif($notification->type == 'obstruction')
            <i class="ri-hat-mask-line"></i>
            @else
            <i class="ri-information-line"></i>
            @endif
        </div>
        <div class="notif-content">
            <p>{{ $notification->message }}</p>
            <span class="notif-time">{{ $notification->created_at->format('M j, Y - h:i A') }}</span>
        </div>
    </div>
    @empty
    <div class="empty-state">
        <i class="ri-notification-off-line"></i>
        <p>Notifications are not available in Increment 1.</p>
    </div>
    @endforelse
</div>

<style>
.notification-item { display: flex; gap: 16px; padding: 20px; border-bottom: 1px solid #e2e8f0; }
.notification-item:last-child { border-bottom: none; }
.notif-icon { font-size: 1.5rem; color: #006341; width: 40px; height: 40px; background: #dcfce7; border-radius: 50%; display: flex; align-items: center; justify-content: center; }
.notif-content { flex: 1; }
.notif-content p { margin: 0 0 5px; color: #334155; }
.notif-time { font-size: 0.8rem; color: #94a3b8; }



</style>
@endsection
