<?php

namespace App\Http\Controllers;

use App\Models\SoftwareEvaluation;
use App\Models\User;
use App\Services\Evaluation\StudyQuestionnaire;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SoftwareEvaluationController extends Controller
{
    public const CHARACTERISTICS = [
        'functional_suitability' => 'Functional suitability',
        'performance_efficiency' => 'Performance efficiency',
        'compatibility' => 'Compatibility',
        'usability' => 'Interaction capability (usability)',
        'reliability' => 'Reliability',
        'security' => 'Security',
        'maintainability' => 'Maintainability',
        'portability' => 'Flexibility (portability)',
    ];

    public function show(Request $request)
    {
        if ($request->user()->role === 'Student') {
            return redirect()->route('student.dashboard', ['evaluate' => 1]);
        }
        if ($request->user()->role === 'Instructor') {
            return redirect()->route('instructor.dashboard', ['evaluate' => 1]);
        }

        $evaluation = SoftwareEvaluation::where('user_id', $request->user()->user_id)->first();
        $layout = match ($request->user()->role) {
            'Administrator' => 'layouts.admin',
            'Instructor' => 'layouts.instructor',
            default => 'layouts.student',
        };

        return view('evaluation.show', ['characteristics' => self::CHARACTERISTICS, 'evaluation' => $evaluation, 'layout' => $layout]);
    }

    public function store(Request $request)
    {
        if ($request->has('instrument_version')) {
            abort_unless(StudyQuestionnaire::ready(), 503, 'The revised evaluation is awaiting database setup. You can skip and respond later.');
            $items = array_keys(StudyQuestionnaire::items());
            $validated = $request->validate([
                'instrument_version' => ['required', Rule::in([StudyQuestionnaire::VERSION])],
                'ratings' => ['required', 'array:'.implode(',', $items)],
                ...array_fill_keys(array_map(fn ($key) => 'ratings.'.$key, $items), ['required', Rule::in(['1', '2', '3', '4', '5', 'na'])]),
                'comments' => ['nullable', 'string', 'max:2000'],
            ]);
            foreach ($validated['ratings'] as $key => $value) {
                if (! is_int($value) && ! is_string($value)) {
                    throw ValidationException::withMessages(['ratings.'.$key => 'Choose a rating from 1 to 5 or Not observed.']);
                }
            }
            $ratings = array_map(fn ($value) => $value === 'na' ? null : (int) $value, $validated['ratings']);
            if (! array_filter($ratings, fn ($value) => $value !== null)) {
                throw ValidationException::withMessages(['ratings' => 'Rate at least one statement based on your experience, or choose Maybe later.']);
            }
            DB::transaction(function () use ($request, $validated, $ratings): void {
                User::whereKey($request->user()->getKey())->lockForUpdate()->firstOrFail();
                SoftwareEvaluation::firstOrCreate(['user_id' => $request->user()->getKey()], [
                    'instrument_response' => ['version' => StudyQuestionnaire::VERSION, 'role' => $request->user()->role, 'ratings' => $ratings],
                    'comments' => $validated['comments'] ?? null,
                ]);
            });

            return $request->expectsJson()
                ? response()->json(['message' => 'Thank you. Your evaluation has been recorded.'])
                : back()->with('success', 'Thank you. Your evaluation has been recorded.');
        }
        $rules = collect(self::CHARACTERISTICS)->mapWithKeys(fn ($label, $key) => [$key => ['required', 'integer', 'between:1,5']])->all();
        $validated = $request->validate([...$rules, 'comments' => ['nullable', 'string', 'max:2000']]);

        DB::transaction(function () use ($request, $validated): void {
            User::whereKey($request->user()->getKey())->lockForUpdate()->firstOrFail();
            $existing = SoftwareEvaluation::where('user_id', $request->user()->getKey())->first();
            if ($request->user()->role === 'Instructor' || $existing?->instrument_response) {
                SoftwareEvaluation::firstOrCreate(['user_id' => $request->user()->getKey()], $validated);
            } else {
                SoftwareEvaluation::updateOrCreate(['user_id' => $request->user()->getKey()], $validated);
            }
        });

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Thank you. Your evaluation has been recorded.']);
        }

        return back()->with('success', 'Your ISO/IEC 25010 evaluation has been recorded.');
    }
}
