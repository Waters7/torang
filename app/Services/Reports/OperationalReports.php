<?php

namespace App\Services\Reports;

use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Laporan operasional (SPEC §3.5, §5.5) per bulan, per tahun, atau rentang tanggal: pemakaian CBT, uptime & SLA,
 * OLA helpdesk, dan monitoring aplikasi. Setiap laporan berisi ringkasan, beberapa bagian tabel, dan catatan.
 */
class OperationalReports
{
    public const MAX_DAYS = 366;

    /** Jenis laporan → label menu. */
    public const KINDS = [
        'cbt' => 'Pemakaian CBT',
        'sla' => 'Uptime & SLA',
        'ola' => 'OLA helpdesk',
        'apps' => 'Monitoring aplikasi',
    ];

    /** Jenis laporan → bagian nama berkas unduhan. */
    private const FILES = [
        'cbt' => 'pemakaian-cbt',
        'sla' => 'sla',
        'ola' => 'ola',
        'apps' => 'monitoring-aplikasi',
    ];

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @param  array<string, mixed>  $input  kind, period (month|year|range), year?, month?, start?, end? (Y-m-d),
     *                                       lab_id?, department_id?, group? (network|application)
     * @return array<string, mixed> kind, title, summary, sections, note, periode, nama berkas, dan identitas instansi.
     */
    public function build(array $input): array
    {
        $input['period'] = $input['period'] ?? ReportPeriod::RANGE;

        $data = Validator::make($input, [
            'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'period' => ['required', Rule::in([ReportPeriod::MONTH, ReportPeriod::YEAR, ReportPeriod::RANGE])],
            'year' => ['exclude_if:period,range', 'required', 'integer', 'between:2000,2100'],
            'month' => ['exclude_unless:period,month', 'required', 'integer', 'between:1,12'],
            'start' => ['exclude_unless:period,range', 'required', 'date_format:Y-m-d'],
            'end' => ['exclude_unless:period,range', 'required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'lab_id' => ['nullable', 'integer', 'exists:labs,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'group' => ['nullable', Rule::in(['network', 'application'])],
        ], [], [
            'year' => 'tahun', 'month' => 'bulan', 'start' => 'mulai', 'end' => 'sampai',
        ])->validate();

        $period = match ($data['period']) {
            ReportPeriod::MONTH => ReportPeriod::month((int) $data['year'], (int) $data['month']),
            ReportPeriod::YEAR => ReportPeriod::year((int) $data['year']),
            default => ReportPeriod::range(CarbonImmutable::parse($data['start']), CarbonImmutable::parse($data['end'])),
        };

        if ($period->days() > self::MAX_DAYS) {
            throw ValidationException::withMessages(['end' => 'Rentang laporan maksimal '.self::MAX_DAYS.' hari.']);
        }

        $report = match ($data['kind']) {
            'cbt' => app(CbtUsageReport::class)->build($period, $data),
            'sla' => app(ServiceLevelReport::class)->build($period, $data),
            'ola' => app(OperationalLevelReport::class)->build($period, $data),
            'apps' => app(ApplicationMonitoringReport::class)->build($period, $data),
        };

        return [
            ...$report,
            'kind' => $data['kind'],
            'period' => $period->label(),
            'start' => $period->start->translatedFormat('j F Y'),
            'end' => $period->lastDay()->translatedFormat('j F Y'),
            'generatedAt' => now()->translatedFormat('d F Y H:i').' WITA',
            'institution' => $this->settings->get('identity.institution_name'),
            'unit' => $this->settings->get('identity.unit_name'),
            'filename' => 'laporan-'.self::FILES[$data['kind']].'-'.$period->slug(),
        ];
    }

    /**
     * Ambil satu bagian laporan menurut key-nya.
     *
     * @param  array<string, mixed>  $report
     * @return array<string, mixed>|null
     */
    public static function section(array $report, string $key): ?array
    {
        return collect($report['sections'] ?? [])->firstWhere('key', $key);
    }
}
