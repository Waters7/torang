<?php

namespace App\Exports\Sheets;

use App\Exports\OperationalReportExport;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Satu bagian laporan sebagai sheet: judul bagian, periode, catatan bagian (bila ada), lalu tabel.
 */
class OperationalReportSectionSheet implements FromArray, ShouldAutoSize, WithHeadings, WithStyles, WithTitle
{
    /**
     * @param  array<string, mixed>  $report
     * @param  array<string, mixed>  $section  title, headings, rows, note?
     */
    public function __construct(private readonly array $report, private readonly array $section) {}

    public function title(): string
    {
        // Nama sheet Excel maksimal 31 karakter tanpa karakter khusus.
        return Str::limit(preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', Str::ucfirst($this->section['title'])), 31, '');
    }

    /**
     * @return list<list<string>>
     */
    public function headings(): array
    {
        return [
            [Str::ucfirst($this->section['title'])],
            [($this->report['title'] ?? '').' · '.($this->report['period'] ?? '')],
            [$this->section['note'] ?? ''],
            $this->section['headings'],
        ];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        return array_map(fn (array $row): array => array_map(OperationalReportExport::clean(...), $row), $this->section['rows']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 14]],
            4 => ['font' => ['bold' => true]],
        ];
    }
}
