<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PasswordChangeRequest;
use App\Models\SystemLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PasswordChangeApprovalController extends Controller
{
    private function studentRequests()
    {
        return PasswordChangeRequest::whereHas('student', fn ($student) => $student->whereHas('role', fn ($role) => $role->where('role_name', 'Student')));
    }

    public function index(Request $request)
    {
        $filters = $request->validate(['status' => ['nullable', 'in:pending,approved,rejected,used,all'], 'search' => ['nullable', 'string', 'max:120']]);
        $status = $filters['status'] ?? 'pending';
        $search = trim($filters['search'] ?? '');
        $counts = $this->studentRequests()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $pendingCount = (int) ($counts['pending'] ?? 0);
        $requests = $this->studentRequests()->with(['student.academicSection', 'reviewer'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->whereHas('student', fn ($student) => $student->where(function ($names) use ($search) {
                $names->where('university_id', 'like', '%'.$search.'%')->orWhere('first_name', 'like', '%'.$search.'%')->orWhere('last_name', 'like', '%'.$search.'%');
            })))->latest('requested_at')->orderByDesc('request_id')->paginate(\App\Support\PageSize::resolve(25))->withQueryString();

        return view('admin.password-change-approvals', compact('requests', 'pendingCount', 'counts', 'status', 'search'));
    }

    public function approveAll(Request $request)
    {
        $count = $this->review($request, 'approved');

        return back()->with('success', $count.' pending password change request(s) approved. Students can now change their passwords in My Profile.');
    }

    public function approve(Request $request, int $id)
    {
        $count = $this->review($request, 'approved', $id);

        return back()->with('success', $count ? 'Password change request approved.' : 'This request has already been reviewed.');
    }

    public function reject(Request $request, int $id)
    {
        $count = $this->review($request, 'rejected', $id);

        return back()->with('success', $count ? 'Password change request rejected.' : 'This request has already been reviewed.');
    }

    private function review(Request $request, string $status, ?int $id = null): int
    {
        return DB::transaction(function () use ($request, $status, $id) {
            if ($id !== null) {
                $this->studentRequests()->whereKey($id)->firstOrFail();
            }
            $ids = $this->studentRequests()->where('status', 'pending')->when($id !== null, fn ($query) => $query->whereKey($id))
                ->orderBy('request_id')->lockForUpdate()->pluck('request_id');
            if ($ids->isEmpty()) {
                return 0;
            }
            PasswordChangeRequest::whereKey($ids)->update(['status' => $status, 'reviewed_by' => $request->user()->getKey(), 'reviewed_at' => now()]);
            SystemLog::create(['user_id' => $request->user()->getKey(), 'action' => 'password-change-requests.'.$status,
                'description' => json_encode(['request_ids' => $ids->all(), 'count' => $ids->count()], JSON_THROW_ON_ERROR),
                'ip_address' => $request->ip(), 'timestamp' => now()]);

            return $ids->count();
        });
    }
}
