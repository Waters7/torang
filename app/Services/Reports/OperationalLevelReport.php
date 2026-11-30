<?php

namespace App\Services\Reports;

use App\Enums\TicketPriority;
use App\Models\Ticket;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan OLA helpdesk: waktu respons pertama dan penyelesaian tiket dibandingkan target dari Pengaturan umum.
 * Waktu kalender. Tiket yang belum direspons/selesai melewati targetnya dihitung tidak memenuhi; yang masih
 * dalam batas waktu belum dinilai.
 */
class OperationalLevelReport
{
    public const MET = 'Memenuhi';

    public const MISSED = 'Tidak memenuhi';

    public const PENDING = 'Dalam batas waktu';

    public function __construct(private readonly ServiceTargets $targets) {}

    /**
     * @param  array<string, mixed>  $filters  department_id?
     * @return array<string, mixed>
     */
    public function build(ReportPeriod $period, array $filters): array
    {
        $tickets = Ticket::query()
            ->with('assignee')
            ->where('created_at', '>=', $period->start)
            ->where('created_at', '<', $period->end)
            ->when($filters['department_id'] ?? null, fn (Builder $query, int $id) => $query->where('department_id', $id))
            ->orderBy('created_at')
            ->get()
            ->map(fn (Ticket $ticket): array => $this->evaluate($ticket));

        $sections = [];

        if ($period->spansMonths()) {
            $sections[] = [
                'key' => 'months',
                'title' => 'Ringkasan per bulan',
                'headings' => ['Bulan', 'Tiket', 'Selesai', 'Terbuka', 'Respons sesuai OLA (%)', 'Penyelesaian sesuai OLA (%)', 'Rata-rata respons (menit)', 'Rata-rata penyelesaian (menit)'],
                'rows' => array_map(function (ReportPeriod $month) use ($tickets): array {
                    $items = $tickets->filter(fn (array $row): bool => $month->contains($row['ticket']->created_at->toImmutable()));

                    return [
                        $month->start->translatedFormat('F Y'),
                        $items->count(),
                        $items->whereNotNull('resolution')->count(),
                        $items->whereNull('resolution')->count(),
                        $this->compliance($items, 'responseStatus'),
                        $this->compliance($items, 'resolutionStatus'),
                        $this->average($items, 'response'),
                        $this->average($items, 'resolution'),
                    ];
                }, $period->months()),
            ];
        }

        $sections[] = [
            'key' => 'priorities',
            'title' => 'Per prioritas',
            'headings' => ['Prioritas', 'Target respons (menit)', 'Target selesai (menit)', 'Tiket', 'Respons sesuai OLA (%)', 'Penyelesaian sesuai OLA (%)', 'Rata-rata penyelesaian (menit)'],
            'rows' => array_map(function (TicketPriority $priority) use ($tickets): array {
                $items = $tickets->filter(fn (array $row): bool => $row['ticket']->priority === $priority);

                return [
                    $priority->label(),
                    $this->targets->responseMinutes(),
                    $this->targets->resolveMinutes($priority),
                    $items->count(),
                    $this->compliance($items, 'responseStatus'),
                    $this->compliance($items, 'resolutionStatus'),
                    $this->average($items, 'resolution'),
                ];
            }, [TicketPriority::Urgent, TicketPriority::High, TicketPriority::Normal, TicketPriority::Low]),
        ];

        $sections[] = [
            'key' => 'categories',
            'title' => 'Per kategori',
            'headings' => ['Kategori', 'Tiket', 'Selesai', 'Terbuka', 'Penyelesaian sesuai OLA (%)'],
            'rows' => $tickets->groupBy(fn (array $row): string => $row['ticket']->category->label())
                ->map(fn (Collection $items, string $category): array => [
                    $category,
                    $items->count(),
                    $items->whereNotNull('resolution')->count(),
                    $items->whereNull('resolution')->count(),
                    $this->compliance($items, 'resolutionStatus'),
                ])->sortByDesc(fn (array $row): int => $row[1])->values()->all(),
        ];

        $sections[] = [
            'key' => 'tickets',
            'title' => 'Rincian tiket',
            'headings' => ['Kode', 'Dibuat', 'Kategori', 'Prioritas', 'Status', 'Petugas', 'Respons (menit)', 'Penyelesaian (menit)', 'OLA respons', 'OLA penyelesaian'],
            'rows' => $tickets->map(fn (array $row): array => [
                $row['ticket']->code,
                $row['ticket']->created_at->translatedFormat('j M Y H:i'),
                $row['ticket']->category->label(),
                $row['ticket']->priority->label(),
                $row['ticket']->status->label(),
                $row['ticket']->assignee?->name ?? '—',
                $row['response'],
                $row['resolution'],
                $row['responseStatus'],
                $row['resolutionStatus'],
            ])->all(),
        ];

        $resolved = $tickets->whereNotNull('resolution')->pluck('resolution')->sort()->values();

        return [
            'title' => 'Laporan OLA helpdesk',
            'summary' => [
                ['label' => 'Tiket', 'value' => (string) $tickets->count()],
                ['label' => 'Selesai / terbuka', 'value' => $resolved->count().' / '.($tickets->count() - $resolved->count())],
                ['label' => 'Respons sesuai OLA', 'value' => $this->percentLabel($this->compliance($tickets, 'responseStatus'))],
                ['label' => 'Penyelesaian sesuai OLA', 'value' => $this->percentLabel($this->compliance($tickets, 'resolutionStatus'))],
                ['label' => 'Median penyelesaian', 'value' => $resolved->isEmpty() ? '—' : Format::duration((int) round($resolved->median()))],
            ],
            'sections' => $sections,
            'note' => 'Target: respons pertama ≤ '.Format::duration($this->targets->responseMinutes()).'; penyelesaian Mendesak ≤ '
                .Format::duration($this->targets->resolveMinutes(TicketPriority::Urgent)).', Tinggi ≤ '
                .Format::duration($this->targets->resolveMinutes(TicketPriority::High)).', Normal ≤ '
                .Format::duration($this->targets->resolveMinutes(TicketPriority::Normal)).', Rendah ≤ '
                .Format::duration($this->targets->resolveMinutes(TicketPriority::Low)).'. Waktu kalender sejak tiket dibuat. '
                .'Respons pertama = catatan penanganan atau tindak lanjut pertama petugas. Tiket yang belum direspons/selesai '
                .'setelah melewati target dihitung tidak memenuhi; yang masih dalam batas waktu belum dinilai. '
                .'Target diatur di Sistem › Pengaturan.',
        ];
    }

    /**
     * @return array{ticket: Ticket, response: ?float, resolution: ?float, responseStatus: string, resolutionStatus: string}
     */
    private function evaluate(Ticket $ticket): array
    {
        $created = $ticket->created_at->toImmutable();
        $resolvedAt = ($ticket->resolved_at ?? $ticket->closed_at)?->toImmutable();
        $respondedAt = $ticket->first_responded_at?->toImmutable() ?? $resolvedAt;
        $age = $created->diffInMinutes(CarbonImmutable::now());

        $response = $respondedAt ? round(max(0, $created->diffInSeconds($respondedAt, false)) / 60, 2) : null;
        $resolution = $resolvedAt ? round(max(0, $created->diffInSeconds($resolvedAt, false)) / 60, 2) : null;

        return [
            'ticket' => $ticket,
            'response' => $response,
            'resolution' => $resolution,
            'responseStatus' => $this->judge($response, $age, $this->targets->responseMinutes()),
            'resolutionStatus' => $this->judge($resolution, $age, $this->targets->resolveMinutes($ticket->priority)),
        ];
    }

    private function judge(?float $minutes, float $age, int $limit): string
    {
        return match (true) {
            $minutes !== null => $minutes <= $limit ? self::MET : self::MISSED,
            $age > $limit => self::MISSED,
            default => self::PENDING,
        };
    }

    /**
     * Persentase memenuhi dari tiket yang sudah bisa dinilai; null bila belum ada yang dinilai.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function compliance(Collection $rows, string $field): ?float
    {
        $judged = $rows->filter(fn (array $row): bool => $row[$field] !== self::PENDING);

        return $judged->isEmpty() ? null : round($judged->where($field, self::MET)->count() / $judged->count() * 100, 2);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     */
    private function average(Collection $rows, string $field): ?float
    {
        $values = $rows->pluck($field)->filter(fn (?float $value): bool => $value !== null);

        return $values->isEmpty() ? null : round($values->avg(), 2);
    }

    private function percentLabel(?float $value): string
    {
        return $value === null ? '—' : number_format($value, $value == floor($value) ? 0 : 1, ',', '.').'%';
    }
}
