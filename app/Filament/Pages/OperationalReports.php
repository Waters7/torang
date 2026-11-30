<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Exports\OperationalReportExport;
use App\Filament\Concerns\PrefixesFormValidationErrors;
use App\Filament\NavigationGroup;
use App\Models\Department;
use App\Models\Lab;
use App\Services\Reports\OperationalReports as Reports;
use App\Services\Reports\ReportPeriod;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Laporan CBT, SLA & OLA (SPEC §3.5, §5.5): bulanan, tahunan, atau rentang tanggal; tampil di halaman,
 * unduh Excel (satu sheet per bagian) atau PDF A4 lanskap. Logika ada di App\Services\Reports.
 */
class OperationalReports extends Page
{
    use PrefixesFormValidationErrors;

    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::LabCbt;

    protected static ?string $title = 'Laporan CBT, SLA & OLA';

    protected static ?string $navigationLabel = 'Laporan CBT, SLA & OLA';

    protected static ?string $slug = 'laporan-operasional';

    protected string $view = 'filament.pages.operational-reports';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    /**
     * @var array<string, mixed>|null
     */
    public ?array $report = null;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->is_active && auth()->user()->can(Permission::ReportsView->value);
    }

    public function mount(): void
    {
        $this->form->fill([
            'kind' => 'cbt',
            'period' => ReportPeriod::MONTH,
            'year' => now()->year,
            'month' => now()->month,
            'start' => now()->startOfMonth()->toDateString(),
            'end' => now()->toDateString(),
        ]);

        $this->generate();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->columns(4)
            ->components([
                Select::make('kind')
                    ->label('Laporan')
                    ->options(Reports::KINDS)
                    ->required()
                    ->live(),
                Select::make('period')
                    ->label('Periode')
                    ->options([ReportPeriod::MONTH => 'Bulanan', ReportPeriod::YEAR => 'Tahunan', ReportPeriod::RANGE => 'Rentang tanggal'])
                    ->required()
                    ->live(),
                Select::make('month')
                    ->label('Bulan')
                    ->options(collect(range(1, 12))->mapWithKeys(fn (int $month): array => [$month => CarbonImmutable::create(2000, $month, 1)->translatedFormat('F')])->all())
                    ->required()
                    ->visible(fn (Get $get): bool => $get('period') === ReportPeriod::MONTH),
                Select::make('year')
                    ->label('Tahun')
                    ->options(fn (): array => collect(range(now()->year, now()->year - 5))->mapWithKeys(fn (int $year): array => [$year => (string) $year])->all())
                    ->required()
                    ->visible(fn (Get $get): bool => $get('period') !== ReportPeriod::RANGE),
                DatePicker::make('start')
                    ->label('Mulai')
                    ->required()
                    ->visible(fn (Get $get): bool => $get('period') === ReportPeriod::RANGE),
                DatePicker::make('end')
                    ->label('Sampai')
                    ->required()
                    ->afterOrEqual('start')
                    ->visible(fn (Get $get): bool => $get('period') === ReportPeriod::RANGE),
                Select::make('lab_id')
                    ->label('Lab')
                    ->options(fn (): array => Lab::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->searchable()
                    ->visible(fn (Get $get): bool => $get('kind') === 'cbt'),
                Select::make('department_id')
                    ->label(fn (Get $get): string => match ($get('kind')) {
                        'sla' => 'Jurusan monitor',
                        'ola' => 'Jurusan pelapor',
                        default => 'Penyelenggara',
                    })
                    ->options(fn (): array => Department::query()->ordered()->pluck('name', 'id')->all())
                    ->searchable()
                    ->visible(fn (Get $get): bool => in_array($get('kind'), ['cbt', 'sla', 'ola'], true)),
                Select::make('group')
                    ->label('Grup monitor')
                    ->options(['application' => 'Aplikasi', 'network' => 'Jaringan'])
                    ->placeholder('Semua')
                    ->visible(fn (Get $get): bool => $get('kind') === 'sla'),
            ]);
    }

    public function generate(): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $this->report = app(Reports::class)->build($this->form->getState());
        } catch (ValidationException $exception) {
            throw $this->prefixValidationErrors($exception);
        }
    }

    public function excel(): BinaryFileResponse
    {
        $this->generate();

        return Excel::download(new OperationalReportExport($this->report), $this->report['filename'].'.xlsx');
    }

    public function pdf(): StreamedResponse
    {
        $this->generate();

        $bytes = Pdf::loadView('pdf.operational-report', $this->report)
            ->setPaper('a4', 'landscape')
            ->setOption('isFontSubsettingEnabled', true)
            ->output();

        return response()->streamDownload(fn () => print ($bytes), $this->report['filename'].'.pdf');
    }
}
