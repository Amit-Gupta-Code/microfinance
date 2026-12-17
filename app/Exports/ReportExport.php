<?php

namespace App\Exports;

use App\Support\ReportFormat;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class ReportExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /** @param array<string, mixed> $report */
    public function __construct(private array $report) {}

    public function array(): array
    {
        return ReportFormat::table($this->report, true);
    }

    public function headings(): array
    {
        return array_map(fn ($c) => __($c['label']).($c['type'] === 'money' ? ' (₹)' : ''), array_values($this->report['columns']));
    }

    public function title(): string
    {
        return mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/', '', $this->report['title']), 0, 31);
    }
}
