<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 18mm 12mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #1a1a1a; }
        h1 { font-size: 13pt; margin: 0 0 2pt; }
        .meta { color: #555; margin-bottom: 8pt; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; border-bottom: 1px solid #999; padding: 3pt 4pt; font-weight: bold; background: #f2f2f2; }
        td { padding: 2.5pt 4pt; border-bottom: 0.5px solid #ddd; vertical-align: top; }
        .num { text-align: right; white-space: nowrap; }
        tfoot td { font-weight: bold; border-top: 1px solid #999; border-bottom: none; }
        .footer { position: fixed; bottom: -10mm; left: 0; right: 0; color: #777; font-size: 7pt; }
        .empty { padding: 16pt; text-align: center; color: #777; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="meta">
        {{ $company->business_name }} · RUC {{ $company->ruc }}<br>
        {{ $subtitle }}
    </div>

    @php
        $numeric = fn ($type) => in_array($type, ['money', 'number', 'percent'], true);
        $format = function ($value, $type) {
            if ($value === null || $value === '') {
                return '';
            }
            return match ($type) {
                'money' => number_format((float) $value, 2, '.', ','),
                'percent' => number_format((float) $value, 2, '.', ',') . ' %',
                'number' => rtrim(rtrim(number_format((float) $value, 4, '.', ','), '0'), '.'),
                'date' => \Carbon\Carbon::parse($value)->format('d/m/Y'),
                'datetime' => \Carbon\Carbon::parse($value)->format('d/m/Y H:i'),
                default => $value,
            };
        };
    @endphp

    <table>
        <thead>
            <tr>
                @foreach ($columns as $column)
                    <th class="{{ $numeric($column['type']) ? 'num' : '' }}">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach ($columns as $column)
                        <td class="{{ $numeric($column['type']) ? 'num' : '' }}">{{ $format($row[$column['key']] ?? null, $column['type']) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="empty">Sin datos para los filtros elegidos.</td></tr>
            @endforelse
        </tbody>
        @if (count($rows) > 0 && count($totals) > 0)
            <tfoot>
                <tr>
                    @foreach ($columns as $i => $column)
                        <td class="{{ $numeric($column['type']) ? 'num' : '' }}">{{ $i === 0 ? 'TOTAL' : (isset($totals[$column['key']]) ? $format($totals[$column['key']], $column['type']) : '') }}</td>
                    @endforeach
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer">{{ count($rows) }} fila(s) · Generado el {{ $generatedAt }}</div>
</body>
</html>
