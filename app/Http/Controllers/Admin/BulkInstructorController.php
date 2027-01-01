<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BulkInstructorController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate(['instructor_ids' => ['required', 'array', 'min:1', 'max:100'], 'instructor_ids.*' => ['required', 'integer', 'distinct', 'exists:users,user_id'], 'status' => ['required', 'in:Active,Inactive']]);
        $changed = DB::transaction(function () use ($data) {
            $users = User::whereIn('user_id', $data['instructor_ids'])->whereHas('role', fn ($q) => $q->where('role_name', 'Instructor'))->lockForUpdate()->get();
            if ($users->count() !== count($data['instructor_ids'])) {
                throw ValidationException::withMessages(['instructor_ids' => 'Only instructor accounts may be selected.']);
            }

            return User::whereIn('user_id', $users->pluck('user_id'))->where('status', '<>', $data['status'])->update(['status' => $data['status']]);
        });

        return back()->with('success', $changed.' instructor accounts '.($data['status'] === 'Active' ? 'reactivated.' : 'deactivated. Historical records were preserved.'));
    }
}
