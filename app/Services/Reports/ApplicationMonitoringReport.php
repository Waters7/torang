<?php

namespace App\Services\Reports;

use App\Enums\MonitorGroup;
use App\Enums\MonitorStatus;
use App\Models\Monitor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Laporan monitoring aplikasi kampus: uptime, waktu respons, insiden, status saat ini, dan masa berlaku SSL.
 */
class ApplicationMonitoringReport
{
    /** Sertifikat SSL yang berakhir dalam sekian hari disorot di ringkasan. */
    public const SSL_SOON_DAYS = 30;

    public function __construct(
        private readonly MonitorStats $stats,
        private readonly ServiceTargets $targets,
    ) {}

    /**
     * @param  array<string, mixed>  $filters  tidak dipakai
     * @return array<string, mixed>
     */
    public function build(ReportPeriod $period, array $filters): array
    {
        $monitors = Monitor::query()->where('group', MonitorGroup::Application)->orderBy('sort_order')->orderBy('name')->get();
        $rows = $this->stats->forPeriod($monitors, $period);
        $measured = $rows->filter(fn (array $row): bool => $row['checks'] > 0);
        $today = CarbonImmutable::today();
        $sections = [];

        if ($period->spansMonths()) {
            $sections[] = [
                'key' => 'months',
                'title' => 'Ringkasan per bulan',
                'headings' => ['Bulan', 'Aplikasi berdata', 'Uptime gabungan (%)', 'Rata-rata respons (ms)', 'Insiden', 'Offline (menit)'],
                'rows' => array_map(function (ReportPeriod $month) use ($monitors): array {
                    $monthRows = $this->stats->forPeriod($monitors, $month)->filter(fn (array $row): bool => $row['checks'] > 0);

                    return [
                        $month->start->translatedFormat('F Y'),
                        $monthRows->count(),
                        MonitorStats::combinedUptime($monthRows),
                        MonitorStats::combinedResponse($monthRows),
                        $monthRows->sum('incidents'),
                        round($monthRows->sum('offlineMinutes'), 2),
                    ];
                }, $period->months()),
            ];
        }

        $sections[] = [
            'key' => 'apps',
            'title' => 'Kinerja per aplikasi',
            'headings' => ['Aplikasi', 'Kategori', 'Uptime (%)', 'Rata-rata respons (ms)', 'Insiden', 'Offline (menit)', 'Insiden terlama (menit)', 'Status saat ini', 'SSL berlaku sampai', 'Sisa hari SSL'],
            'rows' => $rows->map(fn (array $row): array => [
                $row['monitor']->name,
                $row['monitor']->category ?: '—',
                $row['uptime'],
                $row['response'],
                $row['incidents'],
                $row['offlineMinutes'],
                $row['longestMinutes'],
                ($row['monitor']->current_status ?? MonitorStatus::Unknown)->label(),
                $row['monitor']->ssl_expires_at?->translatedFormat('j M Y') ?? '—',
                $row['monitor']->ssl_expires_at ? (int) $today->diffInDays($row['monitor']->ssl_expires_at->toImmutable()->startOfDay(), false) : null,
            ])->all(),
        ];

        $sections[] = [
            'key' => 'incidents',
            'title' => 'Insiden terlama',
            'headings' => ['Aplikasi', 'Mulai', 'Pulih', 'Durasi (menit)', 'Catatan'],
            'rows' => $this->longestIncidents($rows),
        ];

        $sslSoon = $monitors->filter(fn (Monitor $monitor): bool => $monitor->ssl_expires_at !== null
            && $today->diffInDays($monitor->ssl_expires_at->toImmutable()->startOfDay(), false) <= self::SSL_SOON_DAYS);
        $combined = MonitorStats::combinedUptime($measured);
        $response = MonitorStats::combinedResponse($measured);

        return [
            'title' => 'Laporan monitoring aplikasi',
            'summary' => [
                ['label' => 'Aplikasi dipantau', 'value' => (string) $monitors->where('is_active', true)->count()],
                ['label' => 'Uptime gabungan', 'value' => $combined === null ? '—' : number_format($combined, 2, ',', '.').'%'],
                ['label' => 'Rata-rata respons', 'value' => $response === null ? '—' : number_format($response, 0, ',', '.').' ms'],
                ['label' => 'Insiden', 'value' => (string) $rows->sum('incidents')],
                ['label' => 'Offline saat ini', 'value' => (string) $monitors->where('current_status', MonitorStatus::Down)->count()],
                ['label' => 'SSL berakhir ≤ '.self::SSL_SOON_DAYS.' hari', 'value' => (string) $sslSoon->count()],
            ],
            'sections' => $sections,
            'note' => 'Uptime = cek Online atau Lambat ÷ seluruh cek (agregasi harian). Waktu respons = rata-rata respons HTTP '
                .'ditimbang jumlah cek. Status saat ini dan SSL diambil saat laporan dibuat; sisa hari negatif berarti sudah '
                .'berakhir. Target uptime '.number_format($this->targets->uptime(), 1, ',', '.').'% dipakai di laporan SLA.',
        ];
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return list<list<mixed>>
     */
    private function longestIncidents(Collection $rows, int $limit = 10): array
    {
        return $rows->flatMap(fn (array $row): Collection => $row['outages']->map(fn (array $outage): array => [
            $row['monitor']->name,
            $outage['incident']->started_at->translatedFormat('j M Y H:i'),
            $outage['incident']->resolved_at?->translatedFormat('j M Y H:i') ?? 'Belum pulih',
            $outage['minutes'],
            $outage['incident']->notes ?: '—',
        ]))->sortByDesc(fn (array $row): float => $row[3])->take($limit)->values()->all();
    }
}
