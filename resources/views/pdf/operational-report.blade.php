@php
    $cell = fn ($value) => match (true) {
        $value === null => 'Tidak ada data',
        is_float($value) => number_format($value, 2, ',', '.'),
        is_int($value) => number_format($value, 0, ',', '.'),
        default => $value,
    };
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }} · {{ $period }}</title>
    <style>
        @page { margin: 25px 30px 35px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #183d38; }
        h1 { font-size: 17px; margin: 12px 0 3px; }
        h2 { font-size: 11.5px; margin: 18px 0 6px; color: #08796c; page-break-after: avoid; }
        .muted { color: #52645f; }
        .summary { width: 100%; border-collapse: separate; border-spacing: 6px; margin: 10px -6px 0; }
        .summary td { background: #eef6f4; padding: 7px 9px; border: 0; width: 16.6%; }
        .summary .label { font-size: 7.5px; color: #52645f; }
        .summary .value { font-size: 13px; font-weight: bold; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #08796c; color: white; text-align: left; }
        table.data th, table.data td { padding: 5px 5px; border: 1px solid #dce6e3; vertical-align: top; }
        table.data tr { page-break-inside: avoid; }
        table.data tbody tr:nth-child(even) { background: #f4f8f7; }
        .note { line-height: 1.5; margin-top: 6px; color: #52645f; }
        footer { position: fixed; bottom: -20px; left: 0; right: 0; font-size: 7.5px; color: #52645f; }
    </style>
</head>
<body>
    <strong>TORANG · {{ $unit }}</strong>
    <div class="muted">{{ $institution }}</div>
    <h1>{{ $title }} · {{ $period }}</h1>
    <div class="muted">Periode {{ $start }} s.d. {{ $end }}</div>

    <table class="summary">
        <tr>
            @foreach ($summary as $item)
                <td>
                    <div class="label">{{ $item['label'] }}</div>
                    <div class="value">{{ $item['value'] }}</div>
                </td>
            @endforeach
        </tr>
    </table>

    @foreach ($sections as $section)
        <h2>{{ $section['title'] }}</h2>
        <table class="data">
            <thead>
                <tr>
                    @foreach ($section['headings'] as $heading)
                        <th>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($section['rows'] as $row)
                    <tr>
                        @foreach ($row as $value)
                            <td>{{ $cell($value) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ count($section['headings']) }}">Tidak ada data untuk periode ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
        @if (filled($section['note'] ?? null))
            <p class="note">{{ $section['note'] }}</p>
        @endif
    @endforeach

    <p class="note">{{ $note }}</p>
    <footer>{{ $title }} · {{ $period }} · dibuat {{ $generatedAt }}</footer>
</body>
</html>
