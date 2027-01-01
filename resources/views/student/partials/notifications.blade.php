@php($notificationRole = match(auth()->user()->role) { 'Administrator' => 'admin', 'Instructor' => 'instructor', default => 'student' })
<dialog id="studentNotificationDrawer" aria-labelledby="studentNotificationTitle" data-feed="{{ route($notificationRole.'.notifications.feed') }}" data-read="{{ route($notificationRole.'.notifications.read') }}" data-push="{{ route($notificationRole.'.notifications.push') }}" data-role="{{ $notificationRole }}" data-token="{{ csrf_token() }}">
    <header class="notification-header">
        <span class="notification-header-icon"><i class="ri-notification-3-line" aria-hidden="true"></i></span>
        <h2 id="studentNotificationTitle">Notifications</h2>
        <button type="button" class="btn btn-secondary" id="closeStudentNotifications" aria-label="Close notifications"><i class="ri-close-line" aria-hidden="true"></i></button>
    </header>
    <div class="notification-tools">
        <label class="vx-page-size-control"><span>Notifications per page</span>
            <select id="studentNotificationPageSize" class="form-input">
                @foreach(\App\Support\PageSize::OPTIONS as $size)
                    <option value="{{ $size }}" @selected($size === 20)>{{ $size }}</option>
                @endforeach
            </select>
        </label><button class="btn btn-secondary" id="readStudentNotifications" type="button">Mark all as read</button><button class="btn btn-secondary" id="enableStudentPush" type="button">Enable phone alerts</button></div>
    <p id="studentNotificationConnection" role="status">Connecting…</p>
    <p id="studentPushStatus" role="status"></p>
    <div id="studentNotificationList" aria-label="Your notifications"></div>
    <button type="button" id="moreStudentNotifications" class="btn btn-secondary" hidden>Load older notifications</button>
    <footer>Alerts reflect saved records. Class reminders appear 15 minutes before start. Phone alerts remain enabled on this device after sign-out until you disable them.</footer>
</dialog>
<style>
.student-notification-bell{position:relative;display:grid;place-items:center;width:38px;height:38px;flex:0 0 38px;border:1px solid var(--vx-border);border-radius:10px;background:var(--vx-surface);color:var(--vx-text);cursor:pointer}.student-notification-bell:focus-visible{outline:3px solid var(--vx-brand);outline-offset:2px}#studentNotificationCount{position:absolute;top:-6px;right:-7px;min-width:19px;height:19px;padding:0 4px;border-radius:12px;background:#b91c1c;color:#fff;font-size:10px;font-weight:700;line-height:19px}#studentNotificationCount[hidden],#moreStudentNotifications[hidden]{display:none!important}
#studentNotificationDrawer{inset:0 0 0 auto;margin:0;width:min(440px,100%);height:100dvh;max-height:100dvh;max-width:100%;padding:0;border:0;border-left:1px solid var(--vx-border);background:var(--vx-surface);color:var(--vx-text);box-shadow:-12px 0 40px #0003;overflow-y:auto;overscroll-behavior:contain}#studentNotificationDrawer::backdrop{background:#10251d66}#studentNotificationDrawer header{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:22px 20px 16px;border-bottom:1px solid var(--vx-border)}#studentNotificationDrawer h2{font-size:1.25rem;margin-top:4px}#studentNotificationDrawer .notification-tools{display:flex;gap:8px;flex-wrap:wrap;padding:14px 20px 0}#studentNotificationConnection,#studentPushStatus{padding:0 20px;margin:12px 0;color:var(--vx-text-muted);font-size:.78rem;line-height:1.5}#studentPushStatus:empty{display:none}#studentNotificationList article{padding:16px 20px;border-bottom:1px solid var(--vx-border)}#studentNotificationList article[data-unread="true"]{background:var(--vx-brand-soft);border-left:3px solid var(--vx-brand)}#studentNotificationList a{display:block;color:var(--vx-text);font-size:.88rem;font-weight:650;text-decoration:none}#studentNotificationList p{margin:6px 0;color:var(--vx-text-muted);font-size:.8rem;line-height:1.5;overflow-wrap:anywhere}#studentNotificationList time{display:block;color:var(--vx-text-muted);font-size:.7rem}#studentNotificationList button{display:block;margin-top:8px}#studentNotificationDrawer footer{padding:18px 20px;color:var(--vx-text-muted);font-size:.72rem;line-height:1.6}#moreStudentNotifications{margin:16px 20px}
#studentNotificationList{display:grid;gap:8px;padding:4px 12px}
#studentNotificationList article{padding:0;border:1px solid var(--vx-border);border-radius:10px}
#studentNotificationList a.notification-card-link{display:grid;gap:5px;position:relative;padding:13px 38px 13px 14px}#studentNotificationList a.notification-card-link p{margin:0;font-weight:400}
#studentNotificationList a:hover,#studentNotificationList a:focus-visible{background:var(--vx-surface-muted);border-radius:inherit}
#studentNotificationList .notification-arrow{position:absolute;right:14px;top:50%;transform:translateY(-50%);color:var(--vx-brand);font-size:1.35rem}
#studentNotificationList article button{margin:0 14px 10px}
#studentNotificationDrawer .notification-header{position:sticky;top:0;z-index:1;justify-content:flex-start;padding:14px 16px;background:var(--vx-surface)}
#studentNotificationDrawer .notification-header h2{margin:0;flex:1}
.notification-header-icon{display:grid;place-items:center;width:40px;height:40px;border-radius:10px;background:var(--vx-brand-soft);color:var(--vx-brand);font-size:1.2rem}
#closeStudentNotifications{display:grid;place-items:center;width:44px;height:44px;padding:0;font-size:1.2rem}
@media print{.student-notification-bell,#studentNotificationDrawer{display:none!important}}
</style>
<script src="{{ asset('student-notifications.js').'?v='.filemtime(public_path('student-notifications.js')) }}" defer></script>
