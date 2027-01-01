<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class EvaluateModel extends Command
{
    protected $signature = 'verifacex:evaluate-model {csv : CSV with trial_id, actual, predicted columns} {--model= : Model and version evaluated} {--threshold= : Decision threshold used}';

    protected $description = 'Calculate binary verification metrics from independently labeled evaluation trials (no database writes)';

    public function handle(): int
    {
        if (trim((string) $this->option('model')) === '' || trim((string) $this->option('threshold')) === '') {
            $this->error('Provide --model and --threshold to identify the evaluated configuration.');

            return self::FAILURE;
        }

        $path = $this->argument('csv');
        if (! is_file($path) || ! is_readable($path)) {
            $this->error('Evaluation CSV is not readable.');

            return self::FAILURE;
        }

        $file = fopen($path, 'rb');
        $header = fgetcsv($file, 0, ',', '"', '');
        if ($header !== ['trial_id', 'actual', 'predicted']) {
            fclose($file);
            $this->error('Expected header: trial_id,actual,predicted. Labels must be 1 (genuine/accept) or 0 (impostor/reject).');

            return self::FAILURE;
        }

        $counts = ['TP' => 0, 'TN' => 0, 'FP' => 0, 'FN' => 0];
        $seen = [];
        $line = 1;
        try {
            while (($row = fgetcsv($file, 0, ',', '"', '')) !== false) {
                $line++;
                if (count($row) !== 3 || trim($row[0]) === '' || isset($seen[$row[0]]) || ! in_array($row[1], ['0', '1'], true) || ! in_array($row[2], ['0', '1'], true)) {
                    $this->error("Invalid or duplicate trial at line {$line}; no metrics produced.");

                    return self::FAILURE;
                }
                $seen[$row[0]] = true;
                $counts[match ($row[1].$row[2]) {
                    '11' => 'TP', '00' => 'TN', '01' => 'FP', '10' => 'FN'
                }]++;
            }
        } finally {
            fclose($file);
        }

        $total = array_sum($counts);
        if ($total === 0) {
            $this->error('No trials supplied; no metrics produced.');

            return self::FAILURE;
        }

        ['TP' => $tp, 'TN' => $tn, 'FP' => $fp, 'FN' => $fn] = $counts;
        $rate = static fn (int $numerator, int $denominator): ?float => $denominator > 0 ? round($numerator / $denominator, 6) : null;
        $this->line(json_encode([
            'model' => $this->option('model'),
            'threshold' => $this->option('threshold'),
            'source_sha256' => hash_file('sha256', $path),
            'trials' => $total,
            'confusion_matrix' => $counts,
            'metrics' => [
                'accuracy' => $rate($tp + $tn, $total),
                'precision' => $rate($tp, $tp + $fp),
                'recall' => $rate($tp, $tp + $fn),
                'false_acceptance_rate' => $rate($fp, $fp + $tn),
                'false_rejection_rate' => $rate($fn, $fn + $tp),
            ],
            'note' => 'Rates are fractions, not percentages. Null means the denominator is zero. Results describe only the supplied labeled trials; they do not establish deployment performance.',
        ], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
