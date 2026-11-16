<?php

namespace App\Domain\Reports\Reports;

use App\Domain\Company\Settings\Preferences;
use App\Domain\Customers\Models\Customer;
use App\Domain\Reports\Support\ReportParameters;
use App\Domain\Sales\Enums\SaleStatus;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleInstallment;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Compras del rango y antigüedad de la deuda (por cuota cuando la venta a
 * crédito tiene cuotas). Los tramos se configuran en Preferencias › Reportes.
 */
class CustomersReport extends Report
{
    public function __construct(private readonly Preferences $preferences) {}

    public function key(): string
    {
        return 'clientes';
    }

    public function title(): string
    {
        return 'Clientes: compras y deuda';
    }

    public function description(): string
    {
        return 'Compras del rango, saldo pendiente y antigüedad de la deuda por tramos de días.';
    }

    public function group(): string
    {
        return 'Clientes';
    }

    public function filters(): array
    {
        return [self::dateRange(), self::establishment(), self::checkbox('con_saldo', 'Solo clientes con saldo')];
    }

    public function columns(ReportParameters $parameters): array
    {
        $columns = [
            ['key' => 'doc', 'label' => 'Documento', 'type' => 'text'],
            ['key' => 'cliente', 'label' => 'Cliente', 'type' => 'text'],
            ['key' => 'ventas', 'label' => 'Ventas', 'type' => 'number', 'total' => true],
            ['key' => 'comprado', 'label' => 'Comprado', 'type' => 'money', 'total' => true],
            ['key' => 'saldo', 'label' => 'Saldo', 'type' => 'money', 'total' => true],
            ['key' => 'por_vencer', 'label' => 'Por vencer', 'type' => 'money', 'total' => true],
        ];

        $previous = 0;
        foreach ($this->buckets() as $limit) {
            $columns[] = ['key' => "d{$limit}", 'label' => ($previous + 1)."–{$limit} días", 'type' => 'money', 'total' => true];
            $previous = $limit;
        }
        $columns[] = ['key' => 'mas', 'label' => "Más de {$previous} días", 'type' => 'money', 'total' => true];

        return $columns;
    }

    public function rows(ReportParameters $parameters): iterable
    {
        $buckets = $this->buckets();
        $today = CarbonImmutable::today();
        $scope = fn (Builder $q) => $q->where('status', '!=', SaleStatus::Voided->value)
            ->when($parameters->establishmentId !== null, fn (Builder $b) => $b->where('establishment_id', $parameters->establishmentId));

        /** @var array<int, array{count: int, amount: BigDecimal, balance: BigDecimal, aging: array<string, BigDecimal>}> $data */
        $data = [];
        $empty = fn () => ['count' => 0, 'amount' => BigDecimal::zero(), 'balance' => BigDecimal::zero(), 'aging' => []];

        $purchases = Sale::query()->tap($scope)
            ->whereBetween('issued_at', [$parameters->start(), $parameters->end()])
            ->groupBy('customer_id')
            ->selectRaw('customer_id, count(*) as c, sum(total) as t')
            ->get();
        foreach ($purchases as $row) {
            $id = (int) $row->getAttribute('customer_id');
            $data[$id] ??= $empty();
            $data[$id]['count'] = (int) $row->getAttribute('c');
            $data[$id]['amount'] = BigDecimal::of(self::money($row->getAttribute('t')));
        }

        $debts = Sale::query()->tap($scope)->where('balance', '>', 0)->with('installments')
            ->select(['id', 'customer_id', 'issued_at', 'due_date', 'balance']);
        foreach ($debts->lazyById(500) as $sale) {
            $id = $sale->customer_id;
            $data[$id] ??= $empty();
            $data[$id]['balance'] = $data[$id]['balance']->plus($sale->balance);

            $parts = $sale->installments->isNotEmpty()
                ? $sale->installments->map(fn (SaleInstallment $i) => [$i->due_date, BigDecimal::of((string) $i->amount)->minus((string) $i->paid_amount)])->all()
                : [[$sale->due_date ?? $sale->issued_at, BigDecimal::of((string) $sale->balance)]];

            foreach ($parts as [$due, $pending]) {
                if (! $pending->isPositive()) {
                    continue;
                }
                $key = $this->bucketKey(CarbonImmutable::parse($due)->startOfDay(), $today, $buckets);
                $data[$id]['aging'][$key] = ($data[$id]['aging'][$key] ?? BigDecimal::zero())->plus($pending);
            }
        }

        $customers = Customer::query()->whereIn('id', array_keys($data))->orderBy('name')->get(['id', 'document_number', 'name']);

        foreach ($customers as $customer) {
            $row = $data[$customer->id];
            if ($parameters->flag('con_saldo') && ! $row['balance']->isPositive()) {
                continue;
            }

            $line = [
                'doc' => $customer->document_number,
                'cliente' => $customer->name,
                'ventas' => $row['count'],
                'comprado' => (string) $row['amount']->toScale(2),
                'saldo' => (string) $row['balance']->toScale(2),
                'por_vencer' => (string) ($row['aging']['por_vencer'] ?? BigDecimal::zero())->toScale(2),
            ];
            foreach ($buckets as $limit) {
                $line["d{$limit}"] = (string) ($row['aging']["d{$limit}"] ?? BigDecimal::zero())->toScale(2);
            }
            $line['mas'] = (string) ($row['aging']['mas'] ?? BigDecimal::zero())->toScale(2);

            yield $line;
        }
    }

    /**
     * @param  list<int>  $buckets
     */
    private function bucketKey(CarbonImmutable $due, CarbonImmutable $today, array $buckets): string
    {
        $days = (int) $due->diffInDays($today, false);

        if ($days <= 0) {
            return 'por_vencer';
        }

        foreach ($buckets as $limit) {
            if ($days <= $limit) {
                return "d{$limit}";
            }
        }

        return 'mas';
    }

    /**
     * @return list<int>
     */
    private function buckets(): array
    {
        $values = array_values(array_unique(array_filter(array_map('intval', explode(',', $this->preferences->string('reports_aging_buckets'))), fn (int $v) => $v > 0)));
        sort($values);

        return $values === [] ? [30, 60, 90] : $values;
    }
}
