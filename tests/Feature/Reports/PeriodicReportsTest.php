<?php

use App\Enums\Role;
use App\Enums\TicketPriority;
use App\Exports\OperationalReportExport;
use App\Filament\Pages\GeneralSettings;
use App\Filament\Pages\OperationalReports as ReportsPage;
use App\Models\Booking;
use App\Models\Department;
use App\Models\Lab;
use App\Models\Monitor;
use App\Models\MonitorDailyStat;
use App\Models\Ticket;
use App\Models\UsageLog;
use App\Services\Reports\OperationalLevelReport;
use App\Services\Reports\OperationalReports;
use App\Services\Reports\ServiceTargets;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00'));
    $this->reports = app(OperationalReports::class);
    $this->stat = fn (Monitor $monitor, string $date, int $total, int $up, int $down, ?int $latency = null) => MonitorDailyStat::create([
        'monitor_id' => $monitor->id, 'date' => $date, 'checks_total' => $total, 'checks_up' => $up, 'checks_degraded' => 0,
        'checks_down' => $down, 'avg_latency_ms' => $latency, 'uptime_percent' => $total ? round($up / $total * 100, 2) : 0,
    ]);
    $this->ticket = fn (array $attributes = []): Ticket => Ticket::forceCreate([
        'code' => 'TIK-'.Str::upper(Str::random(10)),
        'reporter_name' => 'Pelapor',
        'reporter_contact' => 'pelapor@example.test',
        'category' => 'network',
        'title' => 'Gangguan',
        'description' => 'Rincian',
        'priority' => 'normal',
        'status' => 'open',
        'source' => 'public',
        ...$attributes,
    ]);
});

it('laporan bulanan memakai satu bulan kalender dan nama berkas sesuai jenis dan periode', function () {
    $report = $this->reports->build(['kind' => 'cbt', 'period' => 'month', 'year' => 2026, 'month' => 10]);

    expect($report['period'])->toBe('Oktober 2026')
        ->and($report['start'])->toBe('1 Oktober 2026')
        ->and($report['end'])->toBe('31 Oktober 2026')
        ->and($report['filename'])->toBe('laporan-pemakaian-cbt-2026-10')
        ->and(OperationalReports::section($report, 'months'))->toBeNull();
});

it('laporan tahunan CBT merinci per bulan beserta tanggal dipakai dan rincian tiap tanggal', function () {
    $lab = Lab::factory()->withPcs(40)->create(['name' => 'CBT Center Poltekkes Kemenkes Manado Kampus Malalayang', 'alias' => 'CBT Center Malalayang']);
    $dept = Department::factory()->create(['name' => 'Jurusan Gizi']);
    foreach ([['2026-08-05', 'TO UKOM Gizi'], ['2026-08-06', 'UKOM Gizi Hari 1'], ['2026-09-06', 'UKOM Gizi Hari 2']] as [$date, $name]) {
        $booking = Booking::factory()->for($lab)->for($dept)->completed()->at($date, '07:30', '17:00')->create(['activity_name' => $name, 'participants_count' => 40]);
        UsageLog::factory()->for($booking)->create(['attendees_count' => 38]);
    }
    Lab::factory()->create(['code' => 'LAB-9', 'name' => 'Lab Nonaktif', 'status' => 'inactive']);

    $report = $this->reports->build(['kind' => 'cbt', 'period' => 'year', 'year' => 2026]);
    $months = collect(OperationalReports::section($report, 'months')['rows'])->keyBy(fn (array $row): string => $row[0]);
    $dates = OperationalReports::section($report, 'dates');

    expect($months)->toHaveCount(12)
        ->and($months['Agustus 2026'])->toBe(['Agustus 2026', 2, 2, '5, 6', 19.0, 80, 76])
        ->and($months['Juli 2026'][3])->toBe('—')
        ->and($dates['rows'])->toHaveCount(3)
        ->and($dates['rows'][0])->toBe(['5 Agt 2026', 'Rabu', 'CBT Center Malalayang', '07:30–17:00', 'TO UKOM Gizi', $dates['rows'][0][5], 'Jurusan Gizi', 'Selesai', 40, 38])
        ->and(collect(OperationalReports::section($report, 'labs')['rows'])->pluck(0))->not->toContain('Lab Nonaktif')
        ->and($report['filename'])->toBe('laporan-pemakaian-cbt-2026');
});

it('memvalidasi bulan, tahun, dan batas rentang', function () {
    expect(validationErrors(fn () => $this->reports->build(['kind' => 'cbt', 'period' => 'month', 'year' => 2026, 'month' => 13])))->toHaveKey('month')
        ->and(validationErrors(fn () => $this->reports->build(['kind' => 'sla', 'period' => 'year'])))->toHaveKey('year')
        ->and(validationErrors(fn () => $this->reports->build(['kind' => 'ola', 'period' => 'range', 'start' => '2025-01-01', 'end' => '2026-11-30'])))->toHaveKey('end')
        ->and(validationErrors(fn () => $this->reports->build(['kind' => 'lain', 'period' => 'year', 'year' => 2026])))->toHaveKey('kind');
});

it('status SLA dan batas offline mengikuti target uptime dari pengaturan', function () {
    $app = Monitor::factory()->application()->create(['name' => 'SIAKAD']);
    ($this->stat)($app, '2026-11-01', 1000, 996, 4);
    ($this->stat)($app, '2026-11-02', 1000, 1000, 0);

    $row = fn () => OperationalReports::section($this->reports->build(['kind' => 'sla', 'period' => 'month', 'year' => 2026, 'month' => 11, 'group' => 'application']), 'monitors')['rows'][0];

    expect($row())->toBe(['SIAKAD', 'Aplikasi', '—', 2, 2000, 4, 99.8, 0, 0.0, 14.4, 'Memenuhi']);

    app(SettingsService::class)->setMany(['reports.sla.uptime_target' => 99.9]);

    expect($row()[9])->toBe(2.88)->and($row()[10])->toBe('Tidak memenuhi');
});

it('OLA menilai respons dan penyelesaian, termasuk tiket yang belum ditangani', function () {
    // Target bawaan: respons ≤ 4 jam; selesai Normal ≤ 24 jam, Mendesak ≤ 4 jam, Rendah ≤ 72 jam.
    ($this->ticket)(['code' => 'TIK-A', 'created_at' => '2026-11-10 08:00', 'first_responded_at' => '2026-11-10 08:20', 'resolved_at' => '2026-11-10 12:00', 'status' => 'resolved']);
    ($this->ticket)(['code' => 'TIK-B', 'created_at' => '2026-11-11 08:00', 'first_responded_at' => '2026-11-11 13:00', 'resolved_at' => '2026-11-12 14:00', 'status' => 'resolved']);
    ($this->ticket)(['code' => 'TIK-C', 'created_at' => '2026-11-27 08:00', 'priority' => 'urgent']);
    ($this->ticket)(['code' => 'TIK-D', 'created_at' => '2026-11-30 09:30', 'priority' => 'low']);

    $report = $this->reports->build(['kind' => 'ola', 'period' => 'month', 'year' => 2026, 'month' => 11]);
    $tickets = collect(OperationalReports::section($report, 'tickets')['rows'])->keyBy(fn (array $row): string => $row[0]);
    $summary = collect($report['summary'])->pluck('value', 'label');

    expect($tickets['TIK-A'][6])->toBe(20.0)
        ->and(array_slice($tickets['TIK-A'], 8))->toBe([OperationalLevelReport::MET, OperationalLevelReport::MET])
        ->and(array_slice($tickets['TIK-B'], 8))->toBe([OperationalLevelReport::MISSED, OperationalLevelReport::MISSED])
        ->and(array_slice($tickets['TIK-C'], 8))->toBe([OperationalLevelReport::MISSED, OperationalLevelReport::MISSED])
        ->and(array_slice($tickets['TIK-D'], 8))->toBe([OperationalLevelReport::PENDING, OperationalLevelReport::PENDING])
        ->and($summary['Respons sesuai OLA'])->toBe('33,3%')
        ->and($summary['Selesai / terbuka'])->toBe('2 / 2');
});

it('monitoring aplikasi menimbang waktu respons, menyoroti SSL, dan tidak memuat monitor jaringan', function () {
    $app = Monitor::factory()->application()->create(['name' => 'E-Learning', 'ssl_expires_at' => now()->addDays(20)]);
    Monitor::factory()->create(['name' => 'Router Gizi']);
    ($this->stat)($app, '2026-11-01', 10, 10, 0, 100);
    ($this->stat)($app, '2026-11-02', 30, 30, 0, 300);

    $report = $this->reports->build(['kind' => 'apps', 'period' => 'month', 'year' => 2026, 'month' => 11]);
    $rows = OperationalReports::section($report, 'apps')['rows'];

    expect($rows)->toHaveCount(1)
        ->and($rows[0][0])->toBe('E-Learning')
        ->and($rows[0][3])->toBe(250)
        ->and($rows[0][9])->toBe(20)
        ->and(collect($report['summary'])->pluck('value', 'label')['SSL berakhir ≤ 30 hari'])->toBe('1');
});

it('target SLA dan OLA diatur di Pengaturan umum dalam jam lalu dipakai laporan dan dashboard', function () {
    $this->actingAs(userWithRole(Role::SuperAdmin));

    Livewire::test(GeneralSettings::class)
        ->fillForm(['sla_uptime_target' => 99, 'ola_response_hours' => 0.5, 'ola_resolve_normal_hours' => 48])
        ->call('save')
        ->assertHasNoFormErrors();

    $targets = app(ServiceTargets::class);

    expect($targets->uptime())->toBe(99.0)
        ->and($targets->responseMinutes())->toBe(30)
        ->and($targets->resolveMinutes(TicketPriority::Normal))->toBe(2880)
        ->and($targets->resolveMinutes(TicketPriority::Urgent))->toBe(240);

    Livewire::test(GeneralSettings::class)->fillForm(['ola_response_hours' => 0])->call('save')->assertHasFormErrors(['ola_response_hours']);
});

it('ekspor Excel membuat sheet ringkasan dan satu sheet per bagian, halaman mengunduh dengan nama periode', function () {
    $report = $this->reports->build(['kind' => 'sla', 'period' => 'year', 'year' => 2026]);
    $sheets = (new OperationalReportExport($report))->sheets();

    expect($sheets)->toHaveCount(1 + count($report['sections']))
        ->and(collect($sheets)->map->title()->all())->each->toMatch('/^.{1,31}$/');

    $this->actingAs(userWithRole(Role::SuperAdmin));

    Livewire::test(ReportsPage::class)
        ->fillForm(['kind' => 'sla', 'period' => 'year', 'year' => 2026])
        ->call('excel')
        ->assertFileDownloaded('laporan-sla-2026.xlsx');

    Livewire::test(ReportsPage::class)
        ->fillForm(['kind' => 'ola', 'period' => 'month', 'year' => 2026, 'month' => 11])
        ->call('pdf')
        ->assertFileDownloaded('laporan-ola-2026-11.pdf');
});
