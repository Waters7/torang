<?php

namespace App\Services\Reports;

use App\Enums\TicketPriority;
use App\Services\SettingsService;

/**
 * Target layanan dari Pengaturan umum: uptime SLA dan batas waktu OLA helpdesk (menit, waktu kalender).
 * Satu sumber untuk laporan SLA/OLA dan Dashboard Eksekutif.
 */
class ServiceTargets
{
    public function __construct(private readonly SettingsService $settings) {}

    public function uptime(): float
    {
        return (float) $this->settings->get('reports.sla.uptime_target', 99.5);
    }

    /** Batas respons pertama petugas sejak tiket dibuat. */
    public function responseMinutes(): int
    {
        return (int) $this->settings->get('reports.ola.response_minutes', 240);
    }

    /** Batas penyelesaian tiket menurut prioritas. */
    public function resolveMinutes(TicketPriority $priority): int
    {
        $defaults = config('settings.defaults')['reports.ola.resolve_minutes'];
        $values = (array) $this->settings->get('reports.ola.resolve_minutes', $defaults);

        return (int) ($values[$priority->value] ?? $defaults[$priority->value]);
    }

    /**
     * Menit offline yang masih memenuhi target uptime untuk sejumlah hari berdata.
     */
    public function offlineBudgetMinutes(int $days): float
    {
        return round($days * 1440 * (1 - $this->uptime() / 100), 2);
    }
}
