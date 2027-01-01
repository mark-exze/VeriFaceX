<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SoftwareEvaluationController;
use App\Models\SoftwareEvaluation;
use App\Services\Evaluation\StudyQuestionnaire;

class EvaluationController extends Controller
{
    public function export()
    {
        abort_unless(StudyQuestionnaire::ready(), 503);
        $headers = ['Full Name'];
        foreach (array_values(StudyQuestionnaire::GROUPS) as $index => $group) {
            $number = $index + 1;
            foreach ($group['items'] as $item) {
                $headers[] = "{$number}. {$group['label']} [{$item['text']} ({$item['subcharacteristic']})]";
            }
        }
        array_push($headers, 'Comments or recommendations', 'University ID Number', 'Email Account', 'User Role');

        return response()->streamDownload(function () use ($headers): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, $headers, ',', '"', '');
            $responses = SoftwareEvaluation::where('instrument_response->version', StudyQuestionnaire::VERSION)
                ->with('user.role')->lazyById(200, 'evaluation_id');
            foreach ($responses as $response) {
                $ratings = $response->instrument_response['ratings'] ?? [];
                $row = [
                    $response->user?->name_with_middle_initial,
                    ...array_map(fn ($key) => $ratings[$key] ?? null, array_keys(StudyQuestionnaire::items())),
                    $response->comments,
                    $response->user?->university_id,
                    $response->user?->email,
                    $response->instrument_response['role'] ?? $response->user?->role,
                ];
                // Prevent spreadsheet formula execution in user-supplied text.
                $row = array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+@-]|^[\t\r\n]/u', $value)
                    ? "'".$value : $value, $row);
                fputcsv($output, $row, ',', '"', '');
            }
            fclose($output);
        }, 'VeriFaceX_Evaluation_Responses.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function index()
    {
        $characteristics = SoftwareEvaluationController::CHARACTERISTICS;
        $summary = SoftwareEvaluation::query()->selectRaw('COUNT(*) as responses');
        $legacy = SoftwareEvaluation::query();
        $studyReady = StudyQuestionnaire::ready();
        if ($studyReady) {
            $summary->whereNull('instrument_response');
            $legacy->whereNull('instrument_response');
        }
        foreach (array_keys($characteristics) as $key) {
            $summary->selectRaw("AVG({$key}) as {$key}");
        }
        $summary = $summary->first();
        $overall = $summary->responses > 0
            ? collect(array_keys($characteristics))->avg(fn ($key) => (float) $summary->{$key})
            : null;
        $evaluations = $legacy->with('user.role')->latest('created_at')->orderByDesc('evaluation_id')->paginate(\App\Support\PageSize::resolve(20));
        $studyEvaluations = null;
        $studySummary = ['responses' => 0, 'means' => [], 'counts' => [], 'items' => [], 'overall' => null];
        if ($studyReady) {
            $study = SoftwareEvaluation::where('instrument_response->version', StudyQuestionnaire::VERSION);
            $studyEvaluations = (clone $study)->with('user.role')->latest('created_at')->orderByDesc('evaluation_id')->paginate(\App\Support\PageSize::resolve(20, 'study_page'), ['*'], 'study_page');
            $totals = array_fill_keys(array_keys(StudyQuestionnaire::GROUPS), 0);
            $counts = $totals;
            $itemTotals = array_fill_keys(array_keys(StudyQuestionnaire::items()), 0);
            $itemCounts = $itemTotals;
            (clone $study)->select('evaluation_id', 'instrument_response')->chunkById(200, function ($records) use (&$studySummary, &$totals, &$counts, &$itemTotals, &$itemCounts): void {
                foreach ($records as $record) {
                    $studySummary['responses']++;
                    foreach (StudyQuestionnaire::GROUPS as $key => $group) {
                        foreach (array_keys($group['items']) as $item) {
                            $rating = $record->instrument_response['ratings'][$item] ?? null;
                            if (is_int($rating) && $rating >= 1 && $rating <= 5) {
                                $totals[$key] += $rating;
                                $counts[$key]++;
                                $itemTotals[$item] += $rating;
                                $itemCounts[$item]++;
                            }
                        }
                    }
                }
            }, 'evaluation_id');
            foreach ($totals as $key => $total) {
                $studySummary['means'][$key] = $counts[$key] ? $total / $counts[$key] : null;
            }
            foreach ($itemTotals as $item => $total) {
                $studySummary['items'][$item] = ['count' => $itemCounts[$item], 'mean' => $itemCounts[$item] ? $total / $itemCounts[$item] : null];
            }
            $studySummary['counts'] = $counts;
            $studySummary['overall'] = StudyQuestionnaire::overall($studySummary['means']);
        }

        return view('admin.evaluations', compact('characteristics', 'summary', 'overall', 'evaluations', 'studyReady', 'studyEvaluations', 'studySummary'));
    }
}
