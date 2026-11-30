<?php

namespace App\Services\Reports;

use Carbon\CarbonImmutable;

/**
 * Periode laporan: bulanan, tahunan, atau rentang tanggal. `start` inklusif, `end` eksklusif (00.00 hari berikutnya).
 */
final class ReportPeriod
{
    public const MONTH = 'month';

    public const YEAR = 'year';

    public const RANGE = 'range';

    private function __construct(
        public readonly string $mode,
        public readonly CarbonImmutable $start,
        public readonly CarbonImmutable $end,
    ) {}

    public static function month(int $year, int $month): self
    {
        $start = CarbonImmutable::create($year, $month, 1)->startOfDay();

        return new self(self::MONTH, $start, $start->addMonthNoOverflow());
    }

    public static function year(int $year): self
    {
        $start = CarbonImmutable::create($year, 1, 1)->startOfDay();

        return new self(self::YEAR, $start, $start->addYear());
    }

    public static function range(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self(self::RANGE, $from->startOfDay(), $to->addDay()->startOfDay());
    }

    /** Tanggal terakhir yang termasuk periode. */
    public function lastDay(): CarbonImmutable
    {
        return $this->end->subDay();
    }

    public function days(): int
    {
        return (int) $this->start->diffInDays($this->end);
    }

    public function label(): string
    {
        return match ($this->mode) {
            self::MONTH => $this->start->translatedFormat('F Y'),
            self::YEAR => 'Tahun '.$this->start->year,
            default => $this->start->translatedFormat('j F Y').' – '.$this->lastDay()->translatedFormat('j F Y'),
        };
    }

    /** Bagian nama berkas unduhan, mis. 2026-11, 2026, atau 20261001-20261027. */
    public function slug(): string
    {
        return match ($this->mode) {
            self::MONTH => $this->start->format('Y-m'),
            self::YEAR => $this->start->format('Y'),
            default => $this->start->format('Ymd').'-'.$this->lastDay()->format('Ymd'),
        };
    }

    /**
     * Potongan per bulan kalender yang beririsan dengan periode ini (untuk ringkasan per bulan).
     *
     * @return list<self>
     */
    public function months(): array
    {
        $months = [];

        for ($cursor = $this->start->startOfMonth(); $cursor->lt($this->end); $cursor = $cursor->addMonthNoOverflow()) {
            $months[] = new self(self::MONTH, $cursor->max($this->start), $cursor->addMonthNoOverflow()->min($this->end));
        }

        return $months;
    }

    public function spansMonths(): bool
    {
        return count($this->months()) > 1;
    }

    public function contains(CarbonImmutable $moment): bool
    {
        return $moment->gte($this->start) && $moment->lt($this->end);
    }
}
