<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Security\PermanentDeletionService;
use App\Services\Security\RecordArchiveService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class DataManagementController extends Controller
{
    public function index(Request $request)
    {
        $types = PermanentDeletionService::TYPES;
        $data = $request->validate(['type' => ['nullable', Rule::in(array_keys($types))], 'availability' => ['nullable', 'in:all,archived'], 'search' => ['nullable', 'string', 'max:100']]);
        $type = $data['type'] ?? 'users';
        [$title, $key, $label] = $types[$type];
        $columns = Schema::getColumnListing($type);
        $query = DB::table($type);
        if ($request->filled('search')) {
            $query->where(function ($query) use ($type, $label, $data) {
                $query->where($label, 'like', '%'.$data['search'].'%');
                if ($type === 'users') {
                    $query->orWhere('first_name', 'like', '%'.$data['search'].'%')->orWhere('last_name', 'like', '%'.$data['search'].'%');
                }
            });
        }
        $hasStatus = in_array('status', $columns, true);
        $archived = ($data['availability'] ?? 'all') === 'archived';
        if ($archived && Schema::hasTable('record_archives')) {
            $query->whereIn($key, DB::table('record_archives')->where('entity_type', $type)->select('record_id'));
        } elseif ($archived) {
            $query->whereRaw('1 = 0');
        } else {
            RecordArchiveService::exclude($query, $type, $key);
        }
        $safeColumns = array_values(array_unique(array_filter([$key, $label, $hasStatus ? 'status' : null, $type === 'users' ? 'first_name' : null, $type === 'users' ? 'last_name' : null, $type === 'users' ? 'middle_name' : null])));
        $records = $query->select($safeColumns)->orderByDesc($key)->paginate(\App\Support\PageSize::resolve(25))->withQueryString();

        return view('admin.data-management', compact('types', 'type', 'title', 'key', 'label', 'records', 'hasStatus', 'archived'));
    }

    public function archive(Request $request, RecordArchiveService $service)
    {
        $service->archive($request);

        return redirect()->route('admin.data.index', ['type' => $request->route('type'), 'availability' => 'archived'])->with('success', 'Records moved to Archive.');
    }

    public function restore(Request $request, RecordArchiveService $service)
    {
        $service->restore($request);

        return redirect()->route('admin.data.index', ['type' => $request->route('type'), 'availability' => 'archived'])->with('success', 'Archive group restored with its previous availability.');
    }

    public function destroy(Request $request, PermanentDeletionService $service)
    {
        $service->execute($request);

        return redirect()->route('admin.data.index', ['type' => $request->route('type'), 'availability' => 'archived'])->with('success', 'Selected records and the confirmed dependent records were permanently deleted.');
    }
}
