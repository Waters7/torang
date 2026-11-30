<?php

namespace App\Services\Reports;

use App\Enums\ActivityType;
use App\Enums\BookingStatus;
use App\Enums\LabStatus;
use App\Models\Booking;
use App\Models\Lab;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan pemakaian Lab CBT (SPEC §3.5): rekap per lab, per bulan, per jurusan, per jenis kegiatan,
 * dan rincian tanggal pemakaian. Kegiatan disetujui/selesai; maintenance dikecualikan.
 */
class CbtUsageReport
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @param  array<string, mixed>  $filters  lab_id?, department_id?
     * @return array<string, mixed>
     */
    public function build(ReportPeriod $period, array $filters): array
    {
        $bookings = Booking::query()
            ->with(['usageLog', 'department', 'lab'])
            ->whereIn('status', [BookingStatus::Approved, BookingStatus::Completed])
            ->where('activity_type', '!=', ActivityType::Maintenance)
            ->whereDate('date', '>=', $period->start->toDateString())
            ->whereDate('date', '<', $period->end->toDateString())
            ->when($filters['lab_id'] ?? null, fn (Builder $query, int $id) => $query->where('lab_id', $id))
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->where('department_id', $id))
            ->orderBy('date')
            ->orderBy('start_time')
            ->get();

        // Lab nonaktif hanya muncul bila memang dipakai pada periode ini.
        $labs = Lab::query()
            ->when($filters['lab_id'] ?? null, fn (Builder $query, int $id) => $query->whereKey($id))
            ->orderBy('name')
            ->get()
            ->filter(fn (Lab $lab): bool => $lab->status !== LabStatus::Inactive || $bookings->contains('lab_id', $lab->id))
            ->values();

        $open = (string) $this->settings->get('bookings.open_time');
        $close = (string) $this->settings->get('bookings.close_time');
        $days = $this->settings->get('reports.cbt.operating_days', [1, 2, 3, 4, 5, 6]);
        $available = $this->availableMinutes($period->start, $period->end, $days, $open, $close);
        $occupied = $this->occupiedMinutes($bookings, $days, $open, $close);
        $capacity = $available * $labs->count();

        $sections = [];

        if ($period->spansMonths()) {
            $sections[] = [
                'key' => 'months',
                'title' => 'Ringkasan per bulan',
                'headings' => ['Bulan', 'Kegiatan', 'Hari pemakaian', 'Tanggal dipakai', 'Jam kegiatan', 'Peserta terdaftar', 'Peserta hadir'],
                'rows' => array_map(function (ReportPeriod $month) use ($bookings): array {
                    $items = $bookings->filter(fn (Booking $booking): bool => $month->contains($booking->date->toImmutable()));

                    return [
                        $month->start->translatedFormat('F Y'),
                        $items->count(),
                        $this->dates($items)->count(),
                        $this->dates($items)->map(fn (CarbonImmutable $date): int => $date->day)->implode(', ') ?: '—',
                        $this->hours($items),
                        (int) $items->sum('participants_count'),
                        $this->attendees($items),
                    ];
                }, $period->months()),
            ];
        }

        $sections[] = [
            'key' => 'labs',
            'title' => 'Rekap per lab',
            'headings' => ['Lab', 'Kegiatan selesai', 'Jam kegiatan', 'Peserta terdaftar', 'Peserta hadir', 'Belum ada log', 'Jam tersedia', 'Utilisasi (%)', 'Masih terjadwal'],
            'rows' => $labs->map(function (Lab $lab) use ($bookings, $available, $days, $open, $close): array {
                $items = $bookings->where('lab_id', $lab->id);
                $finished = $items->filter(fn (Booking $booking): bool => $booking->endsAt()->lte(now()));
                $scheduled = $items->filter(fn (Booking $booking): bool => $booking->endsAt()->gt(now()));
                $logged = $finished->filter(fn (Booking $booking): bool => $booking->usageLog !== null);
                $occupied = $this->occupiedMinutes($items, $days, $open, $close);

                return [
                    $lab->name,
                    $finished->count(),
                    round($finished->sum(fn (Booking $booking): float => $booking->startsAt()->diffInHours($booking->endsAt())), 2),
                    (int) $finished->sum('participants_count'),
                    $logged->isEmpty() ? null : (int) $logged->sum(fn (Booking $booking): int => $booking->usageLog->attendees_count),
                    $finished->count() - $logged->count(),
                    round($available / 60, 2),
                    $available > 0 ? round($occupied / $available * 100, 2) : null,
                    $scheduled->count(),
                ];
            })->all(),
        ];

        $sections[] = [
            'key' => 'departments',
            'title' => 'Per jurusan penyelenggara',
            'headings' => ['Jurusan / unit', 'Kegiatan', 'Jam kegiatan', 'Peserta terdaftar', 'Peserta hadir'],
            'rows' => $this->grouped($bookings, fn (Booking $booking): string => $booking->department?->name ?? 'Tanpa jurusan'),
        ];

        $sections[] = [
            'key' => 'types',
            'title' => 'Per jenis kegiatan',
            'headings' => ['Jenis kegiatan', 'Kegiatan', 'Jam kegiatan', 'Peserta terdaftar', 'Peserta hadir'],
            'rows' => $this->grouped($bookings, fn (Booking $booking): string => $booking->activity_type->label()),
        ];

        $sections[] = [
            'key' => 'dates',
            'title' => 'Rincian tanggal pemakaian',
            'headings' => ['Tanggal', 'Hari', 'Lab', 'Jam', 'Kegiatan', 'Jenis', 'Penyelenggara', 'Status', 'Peserta terdaftar', 'Peserta hadir'],
            'rows' => $bookings->map(fn (Booking $booking): array => [
                $booking->date->translatedFormat('j M Y'),
                $booking->date->translatedFormat('l'),
                $booking->lab->displayName(),
                $booking->start_time.'–'.$booking->end_time,
                $booking->activity_name,
                $booking->activity_type->label(),
                $booking->department?->name ?? '—',
                $booking->endsAt()->lte(now()) ? 'Selesai' : 'Terjadwal',
                $booking->participants_count,
                $booking->usageLog?->attendees_count,
            ])->all(),
            'note' => $bookings->isEmpty() ? null : 'Tanggal dipakai: '.$this->dates($bookings)->map(fn (CarbonImmutable $date): string => $date->translatedFormat('j M'))->implode(', ').'.',
        ];

        return [
            'title' => 'Laporan pemakaian Lab CBT',
            'summary' => [
                ['label' => 'Kegiatan', 'value' => (string) $bookings->count()],
                ['label' => 'Hari pemakaian', 'value' => (string) $this->dates($bookings)->count()],
                ['label' => 'Jam kegiatan', 'value' => number_format($this->hours($bookings), 1, ',', '.')],
                ['label' => 'Peserta terdaftar', 'value' => number_format((int) $bookings->sum('participants_count'), 0, ',', '.')],
                ['label' => 'Peserta hadir', 'value' => number_format($this->attendees($bookings), 0, ',', '.')],
                ['label' => 'Utilisasi seluruh lab', 'value' => $capacity > 0 ? number_format($occupied / $capacity * 100, 2, ',', '.').'%' : '—'],
            ],
            'sections' => $sections,
            'note' => 'Kegiatan disetujui/selesai; maintenance dikecualikan. Kehadiran hanya dari log pemakaian. '
                .'Utilisasi = menit terpakai sampai saat ini ÷ menit operasional tersedia sampai saat ini, memakai hari dan jam '
                .'operasional saat laporan dibuat. Filter penyelenggara menunjukkan kontribusinya terhadap kapasitas lab. '
                .'Hari libur khusus belum diperhitungkan.',
        ];
    }

    /**
     * Menit operasional pada hari operasional dalam periode, dibatasi sampai saat ini.
     *
     * @param  list<int>  $days  Hari ISO (1 = Senin).
     */
    public function availableMinutes(CarbonImmutable $start, CarbonImmutable $end, array $days, string $open, string $close): float
    {
        $available = 0.0;

        for ($date = $start; $date->lt($end) && $date->lte(CarbonImmutable::today()); $date = $date->addDay()) {
            if (in_array($date->dayOfWeekIso, $days)) {
                $from = $date->setTimeFromTimeString($open);
                $to = $date->setTimeFromTimeString($close)->min(CarbonImmutable::now());
                $available += max(0, $from->diffInMinutes($to, false));
            }
        }

        return $available;
    }

    /**
     * Menit kegiatan di dalam jam operasional, dibatasi sampai saat ini.
     *
     * @param  Collection<int, Booking>  $bookings
     * @param  list<int>  $days
     */
    public function occupiedMinutes(Collection $bookings, array $days, string $open, string $close): float
    {
        $occupied = 0.0;

        foreach ($bookings as $booking) {
            if (! in_array($booking->date->dayOfWeekIso, $days)) {
                continue;
            }

            $from = $booking->startsAt()->max($booking->startsAt()->setTimeFromTimeString($open));
            $to = $booking->endsAt()->min($booking->endsAt()->setTimeFromTimeString($close))->min(CarbonImmutable::now());
            $occupied += max(0, $from->diffInMinutes($to, false));
        }

        return $occupied;
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return Collection<int, CarbonImmutable>
     */
    private function dates(Collection $bookings): Collection
    {
        return $bookings->map(fn (Booking $booking): CarbonImmutable => $booking->date->toImmutable()->startOfDay())
            ->unique(fn (CarbonImmutable $date): string => $date->toDateString())
            ->sort()
            ->values();
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    private function hours(Collection $bookings): float
    {
        return round($bookings->sum(fn (Booking $booking): float => $booking->startsAt()->diffInMinutes($booking->endsAt()) / 60), 2);
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     */
    private function attendees(Collection $bookings): int
    {
        return (int) $bookings->sum(fn (Booking $booking): int => $booking->usageLog?->attendees_count ?? 0);
    }

    /**
     * @param  Collection<int, Booking>  $bookings
     * @return list<list<mixed>>
     */
    private function grouped(Collection $bookings, callable $key): array
    {
        return $bookings->groupBy($key)
            ->map(fn (Collection $items, string $name): array => [$name, $items->count(), $this->hours($items), (int) $items->sum('participants_count'), $this->attendees($items)])
            ->sortByDesc(fn (array $row): int => $row[1])
            ->values()
            ->all();
    }
}
