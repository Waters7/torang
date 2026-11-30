<?php

namespace App\Exports\Sheets;

use App\Exports\OperationalReportExport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Sheet pertama ekspor laporan: judul, periode, angka ringkasan, dan catatan metodologi.
 */
class OperationalReportSummarySheet implements FromArray, ShouldAutoSize, WithStyles, WithTitle
{
    /**
     * @param  array<string, mixed>  $report
     */
    public function __construct(private readonly array $report) {}

    public function title(): string
    {
        return 'Ringkasan';
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        return [
            [$this->report['title'].' · '.$this->report['period']],
            ['Periode', $this->report['start'].' s.d. '.$this->report['end']],
            ['Dibuat', $this->report['generatedAt']],
            ['Instansi', trim(($this->report['unit'] ?? '').' · '.($this->report['institution'] ?? ''), ' ·')],
            [],
            ...array_map(fn (array $item): array => [$item['label'], OperationalReportExport::clean($item['value'])], $this->report['summary']),
            [],
            ['Catatan', $this->report['note']],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        $sheet->getStyle('B'.$sheet->getHighestRow())->getAlignment()->setWrapText(true);
        $sheet->getColumnDimension('B')->setAutoSize(false)->setWidth(90);

        return [
            1 => ['font' => ['bold' => true, 'size' => 16]],
            'A' => ['font' => ['bold' => true]],
        ];
    }
}
