<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\StudentNotification;
use App\Models\StudentPushSubscription;
use App\Services\Students\StudentNotificationService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class NotificationController extends Controller
{
    public function index(Request $request, StudentNotificationService $service)
    {
        $service->sync($request->user());
        $query = StudentNotification::where('kind', '<>', 'session')->where('user_id', $request->user()->user_id);
        $page = (clone $query)->latest('id')->paginate(\App\Support\PageSize::resolve(20));

        return response()->json([
            'items' => $page->getCollection()->map(fn ($item) => $item->only(['id', 'kind', 'title', 'body', 'url', 'read_at', 'created_at'])), 'next_page' => $page->hasMorePages() ? $page->currentPage() + 1 : null,
            'unread' => (clone $query)->whereNull('read_at')->count(), 'latest_id' => (clone $query)->max('id'),
            'push_key' => config('student_notifications.private_key') ? config('student_notifications.public_key') : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function read(Request $request)
    {
        $data = $request->validate(['id' => ['nullable', 'integer', 'min:1'], 'through_id' => ['nullable', 'integer', 'min:1', 'required_without:id']]);
        $query = StudentNotification::where('kind', '<>', 'session')->where('user_id', $request->user()->user_id);
        if (! empty($data['id'])) {
            $query->whereKey($data['id'])->firstOrFail()->update(['read_at' => now()]);
        } else {
            $query->where('id', '<=', $data['through_id'])->whereNull('read_at')->update(['read_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }

    public function subscribe(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2048'], 'keys.p256dh' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{87}$/'], 'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/']]);
        $this->validateEndpoint($data['endpoint']);
        abort_unless(config('student_notifications.public_key') && config('student_notifications.private_key'), 503, 'Phone notifications are not configured yet.');
        StudentPushSubscription::updateOrCreate(['endpoint_hash' => hash('sha256', $data['endpoint'])], [
            'user_id' => $request->user()->user_id, 'endpoint' => $data['endpoint'], 'public_key' => $data['keys']['p256dh'], 'auth_token' => $data['keys']['auth'],
        ]);

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);
        StudentPushSubscription::where('user_id', $request->user()->user_id)->where('endpoint_hash', hash('sha256', $data['endpoint']))->delete();

        return response()->json(['ok' => true]);
    }

    private function validateEndpoint(string $endpoint): void
    {
        $parts = parse_url($endpoint);
        $host = strtolower($parts['host'] ?? '');
        $allowed = $host === 'fcm.googleapis.com' || $host === 'updates.push.services.mozilla.com'
            || $host === 'web.push.apple.com' || str_ends_with($host, '.notify.windows.com');
        if (! $allowed || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443)) {
            throw ValidationException::withMessages(['endpoint' => 'Unsupported push notification provider.']);
        }
    }
}
