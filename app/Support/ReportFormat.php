<?php

namespace App\Support;

use App\Models\Loan;

/** Formats report cells for screen/print (display) and for CSV/Excel (raw, machine-readable). */
class ReportFormat
{
    public static function display(mixed $value, string $type): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return match ($type) {
            'money' => Money::format((int) $value),
            'date' => dmy($value),
            'number' => number_format((float) $value),
            'percent' => Money::percent((string) $value),
            'status' => __(Loan::STATUSES[$value] ?? ucfirst(str_replace('_', ' ', (string) $value))),
            default => (string) $value,
        };
    }

    public static function export(mixed $value, string $type): string|int|float|null
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($type) {
            'money' => (float) Money::toRupeesString((int) $value),
            'date' => dmy($value),
            'number' => is_numeric($value) ? $value + 0 : $value,
            'percent' => (float) $value,
            'status' => self::display($value, 'status'),
            default => (string) $value,
        };
    }

    /**
     * @param  array{columns: array<string, array{label:string, type:string}>, rows: array<int, array<string, mixed>>, totals?: array<string, mixed>}  $report
     * @return array<int, array<int, mixed>>
     */
    public static function table(array $report, bool $forExport): array
    {
        $out = [];
        foreach ($report['rows'] as $row) {
            $line = [];
            foreach ($report['columns'] as $key => $col) {
                $v = $row[$key] ?? null;
                $line[] = $forExport ? self::export($v, $col['type']) : self::display($v, $col['type']);
            }
            $out[] = $line;
        }
        if (! empty($report['totals'])) {
            $line = [];
            $first = true;
            foreach ($report['columns'] as $key => $col) {
                if (array_key_exists($key, $report['totals'])) {
                    $line[] = $forExport ? self::export($report['totals'][$key], $col['type']) : self::display($report['totals'][$key], $col['type']);
                } else {
                    $line[] = $first ? __('Total') : null;
                }
                $first = false;
            }
            $out[] = $line;
        }

        return $out;
    }
}
