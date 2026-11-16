<?php

namespace App\Domain\Reports\Services;

use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Reports\Reports\Report;
use App\Domain\Reports\Support\ReportParameters;
use Barryvdh\DomPDF\Facade\Pdf;
use Brick\Math\BigDecimal;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;
use RuntimeException;

/**
 * Escribe un reporte a archivo. Excel va fila por fila (streaming, memoria
 * constante); el PDF se arma en memoria y por eso tiene un tope de filas.
 */
class ReportWriter
{
    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @return int filas escritas
     */
    public function xlsx(Report $report, ReportParameters $parameters, string $absolutePath): int
    {
        $columns = $report->columns($parameters);
        $options = new Options;
        foreach ($columns as $i => $column) {
            $options->setColumnWidth(match ($column['type']) {
                'money', 'number', 'percent' => 14,
                'date' => 12,
                'datetime' => 17,
                default => 24,
            }, $i + 1);
        }

        $writer = new Writer($options);
        $writer->openToFile($absolutePath);

        $bold = (new Style)->withFontBold(true);
        $styles = [];
        foreach ($columns as $i => $column) {
            $styles[$i] = match ($column['type']) {
                'money' => (new Style)->withFormat('#,##0.00'),
                'number' => (new Style)->withFormat('#,##0.####'),
                'percent' => (new Style)->withFormat('0.00'),
                default => new Style,
            };
        }

        $company = $this->context->companyOrFail();
        $writer->addRow(Row::fromValuesWithStyle([$report->title().' · '.$company->business_name.' (RUC '.$company->ruc.')'], $bold));
        $writer->addRow(Row::fromValues([$this->describe($report, $parameters)]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValuesWithStyle(array_column($columns, 'label'), $bold));

        $sums = [];
        $count = 0;
        foreach ($report->rows($parameters) as $row) {
            $values = [];
            foreach ($columns as $column) {
                $value = $row[$column['key']] ?? null;
                $values[] = in_array($column['type'], ['money', 'number', 'percent'], true) && is_numeric($value) ? (float) $value : $value;

                if (($column['total'] ?? false) && is_numeric($value)) {
                    $sums[$column['key']] = ($sums[$column['key']] ?? BigDecimal::zero())->plus((string) $value);
                }
            }
            $writer->addRow(Row::fromValuesWithStyles($values, $styles));
            $count++;
        }

        if ($sums !== []) {
            $totals = [];
            foreach ($columns as $i => $column) {
                $totals[] = $i === 0 ? 'TOTAL' : (isset($sums[$column['key']]) ? (float) (string) $sums[$column['key']] : null);
            }
            $writer->addRow(Row::fromValuesWithStyles($totals, array_map(fn (Style $s) => $s->withFontBold(true), $styles)));
        }

        $writer->close();

        return $count;
    }

    /**
     * @return int filas escritas
     */
    public function pdf(Report $report, ReportParameters $parameters, string $absolutePath, int $maxRows): int
    {
        $rows = [];
        foreach ($report->rows($parameters) as $row) {
            if (count($rows) >= $maxRows) {
                throw new ReportTooLargeException("El reporte tiene más de {$maxRows} filas: para PDF acota los filtros o expórtalo a Excel.");
            }
            $rows[] = $row;
        }

        $columns = $report->columns($parameters);
        $company = $this->context->companyOrFail();

        $output = Pdf::loadView('reports.pdf', [
            'title' => $report->title(),
            'company' => $company,
            'subtitle' => $this->describe($report, $parameters),
            'columns' => $columns,
            'rows' => $rows,
            'totals' => ReportService::totals($columns, $rows),
            'generatedAt' => now()->format('d/m/Y H:i'),
        ])->setOption('isFontSubsettingEnabled', true)
            ->setPaper('a4', count($columns) > 7 ? 'landscape' : 'portrait')->output();

        if (file_put_contents($absolutePath, $output) === false) {
            throw new RuntimeException('No se pudo escribir el PDF.');
        }

        return count($rows);
    }

    /**
     * Resumen legible de los filtros, para el encabezado del archivo.
     */
    public function describe(Report $report, ReportParameters $parameters): string
    {
        $parts = [];
        if ($report->usesDates()) {
            $parts[] = 'Del '.$parameters->start()->format('d/m/Y').' al '.$parameters->end()->format('d/m/Y');
        }

        $parts[] = 'Sucursal: '.match (true) {
            $parameters->establishmentId === null => 'todas',
            default => (string) (Establishment::query()->whereKey($parameters->establishmentId)->value('name') ?? '—'),
        };

        foreach ($report->filters() as $filter) {
            $value = $parameters->value($filter['key']);
            if ($value === null) {
                continue;
            }
            $parts[] = $filter['label'].': '.match ($filter['type']) {
                'select' => $filter['options'][$value] ?? $value,
                'checkbox' => 'sí',
                default => $value,
            };
        }

        return implode(' · ', $parts);
    }
}
