<?php

namespace App\Http\Controllers;

use App\Services\Filters\DependentFilterOptions;
use Illuminate\Http\Request;

class FilterOptionsController extends Controller
{
    public function __invoke(Request $request, DependentFilterOptions $options)
    {
        $data = $request->validate([
            'source' => ['required', 'string', 'max:100'],
            'filters' => ['sometimes', 'array', 'max:30'],
            'filters.*' => ['nullable', 'string', 'max:2048'],
            'filters.date' => ['nullable', 'date_format:Y-m-d'],
            'filters.date_from' => ['nullable', 'date_format:Y-m-d'],
            'filters.date_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('filters.date_from') ? ['after_or_equal:filters.date_from'] : [])],
        ]);

        return response()->json($options->forPage($request->user(), $data['source'], $data['filters'] ?? []))
            ->header('Cache-Control', 'private, no-store');
    }
}
