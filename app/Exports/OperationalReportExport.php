<?php

namespace App\Exports;

use App\Exports\Sheets\OperationalReportSectionSheet;
use App\Exports\Sheets\OperationalReportSummarySheet;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Ekspor Excel laporan dari App\Services\Reports\OperationalReports: sheet Ringkasan, lalu satu sheet per bagian.
 */
class OperationalReportExport implements Export, WithMultipleSheets
{
    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(private readonly array $report) {}

    /**
     * @return list<object>
     */
    public function sheets(): array
    {
        return [
            new OperationalReportSummarySheet($this->report),
            ...array_map(fn (array $section): OperationalReportSectionSheet => new OperationalReportSectionSheet($this->report, $section), $this->report['sections']),
        ];
    }

    /**
     * Nilai sel: null → "Tidak ada data"; teks yang diawali karakter formula diberi apostrof agar tidak dieksekusi.
     */
    public static function clean(mixed $value): mixed
    {
        if ($value === null) {
            return 'Tidak ada data';
        }

        return is_string($value) && preg_match('/^[=+\-@\t\r\n]/', $value) ? "'".$value : $value;
    }
}
