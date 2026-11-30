@php
    $cell = fn ($value) => match (true) {
        $value === null => 'Tidak ada data',
        is_float($value) => number_format($value, 2, ',', '.'),
        is_int($value) => number_format($value, 0, ',', '.'),
        default => $value,
    };
@endphp

<x-filament-panels::page>
    <form wire:submit="generate" class="grid gap-4">
        {{ $this->form }}

        <p class="text-sm opacity-75">Laporan tahunan dirinci per bulan. Rentang tanggal maksimal 366 hari.</p>

        <div class="flex flex-wrap gap-2.5">
            <x-filament::button type="submit">Tampilkan laporan</x-filament::button>
            <x-filament::button wire:click="excel" color="gray" icon="heroicon-o-table-cells">Unduh Excel</x-filament::button>
            <x-filament::button wire:click="pdf" color="gray" icon="heroicon-o-document-arrow-down">Unduh PDF</x-filament::button>
        </div>
    </form>

    @if ($report)
        <x-filament::section :heading="$report['title'].' · '.$report['period']" :description="$report['start'].' s.d. '.$report['end'].' · dibuat '.$report['generatedAt']">
            <dl class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($report['summary'] as $item)
                    <div class="rounded-xl bg-gray-50 p-3 dark:bg-white/5">
                        <dt class="text-xs opacity-70">{{ $item['label'] }}</dt>
                        <dd class="mt-1 text-lg font-semibold">{{ $item['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>

        @foreach ($report['sections'] as $section)
            <x-filament::section :heading="$section['title']" collapsible>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-sm">
                        <thead>
                            <tr>
                                @foreach ($section['headings'] as $heading)
                                    <th class="border-b-2 border-primary-600 p-2.5 text-left">{{ $heading }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($section['rows'] as $row)
                                <tr>
                                    @foreach ($row as $value)
                                        <td class="border-b border-gray-200 p-2.5 dark:border-white/10">{{ $cell($value) }}</td>
                                    @endforeach
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ count($section['headings']) }}" class="p-5">Tidak ada data untuk periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if (filled($section['note'] ?? null))
                    <p class="mt-3 text-sm opacity-75">{{ $section['note'] }}</p>
                @endif
            </x-filament::section>
        @endforeach

        <p class="text-sm leading-7 opacity-75">{{ $report['note'] }}</p>
    @endif
</x-filament-panels::page>
