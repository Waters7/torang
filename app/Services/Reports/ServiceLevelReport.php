<?php

namespace App\Services\Reports;

use App\Models\Monitor;
use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;

/**
 * Laporan uptime & SLA (SPEC §5.5): uptime tertimbang per monitor dibandingkan target uptime dari
 * Pengaturan umum, termasuk batas menit offline yang masih memenuhi target.
 */
class ServiceLevelReport
{
    public function __construct(
        private readonly MonitorStats $stats,
        private readonly ServiceTargets $targets,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  department_id?, group? (network|application)
     * @return array<string, mixed>
     */
    public function build(ReportPeriod $period, array $filters): array
    {
        $monitors = Monitor::query()
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->where('department_id', $id))
            ->when($filters['group'] ?? null, fn (Builder $query, string $group) => $query->where('group', $group))
            ->orderBy('group')
            ->orderBy('name')
            ->get();

        $target = $this->targets->uptime();
        $rows = $this->stats->forPeriod($monitors, $period);
        $measured = $rows->filter(fn (array $row): bool => $row['checks'] > 0);
        $sections = [];

        if ($period->spansMonths()) {
            $sections[] = [
                'key' => 'months',
                'title' => 'Ringkasan per bulan',
                'headings' => ['Bulan', 'Monitor berdata', 'Uptime gabungan (%)', 'Memenuhi target', 'Insiden', 'Offline (menit)'],
                'rows' => array_map(function (ReportPeriod $month) use ($monitors, $target): array {
                    $monthRows = $this->stats->forPeriod($monitors, $month)->filter(fn (array $row): bool => $row['checks'] > 0);

                    return [
                        $month->start->translatedFormat('F Y'),
                        $monthRows->count(),
                        MonitorStats::combinedUptime($monthRows),
                        $monthRows->isEmpty() ? null : $monthRows->filter(fn (array $row): bool => $row['uptime'] >= $target)->count().' dari '.$monthRows->count(),
                        $monthRows->sum('incidents'),
                        round($monthRows->sum('offlineMinutes'), 2),
                    ];
                }, $period->months()),
            ];
        }

        $sections[] = [
            'key' => 'monitors',
            'title' => 'Kepatuhan SLA per monitor',
            'headings' => ['Monitor', 'Grup', 'ISP', 'Hari berdata', 'Jumlah cek', 'Cek offline', 'Uptime (%)', 'Insiden', 'Offline (menit)', 'Batas offline (menit)', 'Status SLA'],
            'rows' => $rows->map(fn (array $row): array => [
                $row['monitor']->name,
                $row['monitor']->group->label(),
                $row['monitor']->isp ?: '—',
                $row['days'],
                $row['checks'],
                $row['down'],
                $row['uptime'],
                $row['incidents'],
                $row['offlineMinutes'],
                $this->targets->offlineBudgetMinutes($row['days']),
                $this->status($row['uptime'], $target),
            ])->all(),
        ];

        $combined = MonitorStats::combinedUptime($measured);

        return [
            'title' => 'Laporan uptime & SLA',
            'summary' => [
                ['label' => 'Target uptime', 'value' => $this->percent($target)],
                ['label' => 'Uptime gabungan', 'value' => $combined === null ? '—' : $this->percent($combined)],
                ['label' => 'Memenuhi target', 'value' => $measured->filter(fn (array $row): bool => $row['uptime'] >= $target)->count().' dari '.$measured->count()],
                ['label' => 'Insiden', 'value' => (string) $rows->sum('incidents')],
                ['label' => 'Total offline', 'value' => Format::duration((int) round($rows->sum('offlineMinutes')))],
            ],
            'sections' => $sections,
            'note' => 'Uptime tertimbang = (cek Online + Lambat) ÷ jumlah cek, dari agregasi harian; hari berjalan baru masuk setelah '
                .'agregasi. Tanpa cek = Tidak ada data, bukan 100%. Batas offline = (100% − target) × hari berdata. Durasi insiden '
                .'dibatasi pada rentang laporan dan waktu sekarang. Target uptime diatur di Sistem › Pengaturan.',
        ];
    }

    private function status(?float $uptime, float $target): string
    {
        return match (true) {
            $uptime === null => 'Tidak ada data',
            $uptime >= $target => 'Memenuhi',
            default => 'Tidak memenuhi',
        };
    }

    private function percent(float $value): string
    {
        return number_format($value, $value == floor($value) ? 0 : (round($value, 1) == $value ? 1 : 2), ',', '.').'%';
    }
}
