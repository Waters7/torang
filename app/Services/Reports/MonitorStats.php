<?php

namespace App\Services\Reports;

use App\Models\Monitor;
use App\Models\MonitorDailyStat;
use App\Models\MonitorIncident;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Statistik monitor per periode: uptime tertimbang per cek, waktu respons tertimbang, dan insiden
 * yang dipotong pada batas periode (dan waktu sekarang). Dipakai laporan SLA dan monitoring aplikasi.
 */
class MonitorStats
{
    /**
     * @param  Collection<int, Monitor>  $monitors
     * @return Collection<int, array<string, mixed>>
     */
    public function forPeriod(Collection $monitors, ReportPeriod $period): Collection
    {
        $start = $period->start;
        $until = $period->end->min(CarbonImmutable::now());

        $stats = MonitorDailyStat::query()
            ->whereIn('monitor_id', $monitors->modelKeys())
            ->whereDate('date', '>=', $start->toDateString())
            ->whereDate('date', '<', $period->end->toDateString())
            ->get()
            ->groupBy('monitor_id');

        $incidents = MonitorIncident::query()
            ->whereIn('monitor_id', $monitors->modelKeys())
            ->where('started_at', '<', $until)
            ->where(fn (Builder $query) => $query->whereNull('resolved_at')->orWhere('resolved_at', '>', $start))
            ->orderBy('started_at')
            ->get()
            ->groupBy('monitor_id');

        return $monitors->map(function (Monitor $monitor) use ($stats, $incidents, $start, $until): array {
            $days = $stats->get($monitor->id, collect());
            $total = (int) $days->sum('checks_total');
            $online = (int) $days->sum('checks_up') + (int) $days->sum('checks_degraded');
            $timed = $days->filter(fn (MonitorDailyStat $stat): bool => $stat->avg_latency_ms !== null && $stat->checks_total > 0);
            $timedChecks = (int) $timed->sum('checks_total');

            $outages = $incidents->get($monitor->id, collect())->map(function (MonitorIncident $incident) use ($start, $until): array {
                $from = $incident->started_at->toImmutable()->max($start);
                $to = ($incident->resolved_at?->toImmutable() ?? $until)->min($until);

                return ['incident' => $incident, 'minutes' => round(max(0, $from->diffInSeconds($to, false)) / 60, 2)];
            });

            return [
                'monitor' => $monitor,
                'days' => $days->where('checks_total', '>', 0)->count(),
                'checks' => $total,
                'online' => $online,
                'down' => (int) $days->sum('checks_down'),
                'uptime' => $total ? round($online / $total * 100, 2) : null,
                'response' => $timedChecks ? (int) round($timed->sum(fn (MonitorDailyStat $stat): float => $stat->avg_latency_ms * $stat->checks_total) / $timedChecks) : null,
                'incidents' => $outages->count(),
                'offlineMinutes' => round($outages->sum('minutes'), 2),
                'longestMinutes' => round((float) ($outages->max('minutes') ?? 0), 2),
                'outages' => $outages->values(),
            ];
        })->values();
    }

    /**
     * Uptime gabungan beberapa monitor, ditimbang dengan jumlah cek.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public static function combinedUptime(Collection $rows): ?float
    {
        $checks = $rows->sum('checks');

        return $checks ? round($rows->sum('online') / $checks * 100, 2) : null;
    }

    /**
     * Waktu respons gabungan, ditimbang dengan jumlah cek monitor yang memiliki data respons.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    public static function combinedResponse(Collection $rows): ?int
    {
        $timed = $rows->filter(fn (array $row): bool => $row['response'] !== null && $row['checks'] > 0);
        $checks = $timed->sum('checks');

        return $checks ? (int) round($timed->sum(fn (array $row): float => $row['response'] * $row['checks']) / $checks) : null;
    }
}
