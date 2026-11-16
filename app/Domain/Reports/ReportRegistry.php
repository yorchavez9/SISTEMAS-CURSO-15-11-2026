<?php

namespace App\Domain\Reports;

use App\Domain\Reports\Reports\CashReport;
use App\Domain\Reports\Reports\CustomersReport;
use App\Domain\Reports\Reports\DocumentsReport;
use App\Domain\Reports\Reports\InventoryReport;
use App\Domain\Reports\Reports\KardexReport;
use App\Domain\Reports\Reports\PaymentsReport;
use App\Domain\Reports\Reports\ProductSalesReport;
use App\Domain\Reports\Reports\Report;
use App\Domain\Reports\Reports\SalesReport;
use App\Models\User;

/**
 * Catálogo de reportes locales. Agregar uno = crear la clase y listarla aquí.
 */
class ReportRegistry
{
    /** @var list<class-string<Report>> */
    private const REPORTS = [
        SalesReport::class,
        ProductSalesReport::class,
        PaymentsReport::class,
        CustomersReport::class,
        InventoryReport::class,
        KardexReport::class,
        CashReport::class,
        DocumentsReport::class,
    ];

    /**
     * @return list<Report>
     */
    public function all(): array
    {
        return array_map(fn (string $class) => app($class), self::REPORTS);
    }

    public function find(string $key): ?Report
    {
        foreach ($this->all() as $report) {
            if ($report->key() === $key) {
                return $report;
            }
        }

        return null;
    }

    public function allows(User $user, Report $report): bool
    {
        return $user->can('reports.view') && $user->can($report->permission());
    }

    /**
     * @return list<Report>
     */
    public function visibleTo(User $user): array
    {
        return array_values(array_filter($this->all(), fn (Report $r) => $this->allows($user, $r)));
    }
}
