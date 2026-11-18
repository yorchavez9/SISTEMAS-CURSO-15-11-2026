<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Catalog\Enums\IgvAffectation;
use App\Domain\Company\Models\CompanySetting;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Models\Customer;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleInstallment;
use App\Domain\Sales\Models\SaleItem;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Str;

/**
 * Crea el comprobante electrónico de una venta (factura o boleta) dentro de
 * la transacción de la venta. Congela cliente, ítems, totales y cuotas.
 */
class ElectronicDocumentFactory
{
    public function __construct(
        private readonly BillingSeriesResolver $series,
        private readonly CompanyContext $context,
        private readonly DocumentLogger $logger,
    ) {}

    /**
     * Modo de envío por defecto de la empresa para un tipo: boletas por
     * resumen si así se configuró; si no, automático o manual.
     */
    public static function defaultSendMode(ElectronicDocumentType $type, CompanySetting $settings): string
    {
        return match (true) {
            $type === ElectronicDocumentType::Receipt && $settings->boleta_send_mode === 'resumen' => 'resumen',
            (bool) $settings->auto_send => 'automatico',
            default => 'manual',
        };
    }

    /**
     * @param  string|null  $sendMode  elegido al cobrar (automatico|manual|resumen); null = el de la empresa
     */
    public function fromSale(Sale $sale, ?User $user = null, ?string $sendMode = null): ?ElectronicDocument
    {
        $type = ElectronicDocumentType::fromSaleKind($sale->document_kind);

        if ($type === null) {
            return null;
        }

        $establishment = Establishment::query()->findOrFail($sale->establishment_id);
        $series = $this->series->for($establishment, $type);
        $customer = Customer::withTrashed()->with('fiscalAddress')->findOrFail($sale->customer_id);
        $settings = $this->context->companyOrFail()->settingsOrDefault();
        $items = $sale->items()->get();
        $allExport = $items->every(fn (SaleItem $i) => $i->igv_affectation === IgvAffectation::Export->value);

        // El resumen diario solo existe para boletas.
        if ($sendMode === null || ($sendMode === 'resumen' && $type !== ElectronicDocumentType::Receipt)) {
            $sendMode = self::defaultSendMode($type, $settings);
        }

        $document = ElectronicDocument::create([
            'uuid' => (string) Str::uuid(),
            'establishment_id' => $establishment->id,
            'document_series_id' => $series->id,
            'source_type' => $sale->getMorphClass(),
            'source_id' => $sale->id,
            'document_type' => $type,
            'series' => $series->series,
            'issue_date' => $sale->issued_at->toDateString(),
            'due_date' => $sale->due_date?->toDateString(),
            'currency' => $sale->currency,
            'operation_type' => $allExport ? '0200' : '0101',
            'payment_condition' => $sale->payment_condition->value,
            'customer_doc_type' => $customer->document_type->value,
            'customer_doc_number' => $customer->document_number,
            'customer_name' => $customer->name,
            'customer_address' => $customer->fiscalAddress?->address,
            'op_gravadas' => $sale->op_gravadas,
            'op_exoneradas' => $sale->op_exoneradas,
            'op_inafectas' => $sale->op_inafectas,
            'op_exportacion' => $sale->op_exportacion,
            // Recién creada, la venta no trae los valores por defecto de la BD.
            'op_gratuitas' => $sale->op_gratuitas ?? '0.00',
            'total_discount' => $sale->total_discount,
            'igv' => $sale->igv,
            'icbper' => $sale->icbper,
            'total' => $sale->total,
            'idempotency_key' => (string) Str::uuid(),
            'send_mode' => $sendMode,
            'status' => ElectronicStatus::Pending,
        ]);

        foreach ($items as $item) {
            $document->items()->create([
                'product_id' => $item->product_id,
                'line_number' => $item->line_number,
                'code' => $item->code,
                'description' => $item->description,
                'unit_code' => $item->unit_code,
                'sunat_product_code' => $item->sunat_product_code,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'unit_value' => $item->unit_value,
                'igv_affectation' => $item->igv_affectation,
                'discount' => $item->discount_amount,
                'base' => $item->base_amount,
                'igv' => $item->igv_amount,
                'icbper_applies' => ! BigDecimal::of($item->icbper_amount)->isZero(),
                'icbper' => $item->icbper_amount,
                'total' => $item->total,
            ]);
        }

        if ($sale->payment_condition === PaymentCondition::Credit) {
            $sale->installments()->get()->each(fn (SaleInstallment $q) => $document->installments()->create([
                'number' => $q->number,
                'amount' => $q->amount,
                'due_date' => $q->due_date->toDateString(),
            ]));
        }

        $this->logger->log($document, 'creado', "Comprobante {$type->label()} {$series->series} creado desde la venta {$sale->code()}.", user: $user);

        return $document;
    }
}
