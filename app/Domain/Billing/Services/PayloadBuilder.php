<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\ElectronicDocumentInstallment;
use App\Domain\Billing\Models\ElectronicDocumentItem;
use App\Domain\Company\Settings\Preferences;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Arma el cuerpo de POST /facturas (#46–#65) y POST /boletas (#85–#92) con
 * los nombres de campo de la colección. No envía `correlativo`: lo asigna
 * la API (modo A).
 *
 * Configurable (Preferencias › Facturación): forma de enviar descuentos,
 * envío automático y boletas por resumen.
 */
class PayloadBuilder
{
    public function __construct(private readonly Preferences $preferences) {}

    /**
     * @return array<string, mixed>
     */
    public function build(ElectronicDocument $document): array
    {
        if ($document->document_type->isNote()) {
            return $this->note($document);
        }

        if ($document->document_type === ElectronicDocumentType::DispatchGuide) {
            return $this->guide($document);
        }

        $document->loadMissing(['items', 'installments']);
        $credit = $document->payment_condition === 'credito';
        $customer = array_filter([
            'tipo_doc' => $document->customer_doc_type,
            'num_doc' => $document->customer_doc_number,
            'razon_social' => $document->customer_name,
            'direccion' => $document->customer_address,
        ], fn ($v) => $v !== null && $v !== '');

        $payload = [
            'serie' => $document->series,
            'fecha_emision' => $document->issue_date->toDateString(),
            'tipo_operacion' => $document->operation_type,
            'tipo_moneda' => $document->currency,
            'forma_pago' => $credit ? 'Credito' : 'Contado',
            'cliente' => $customer,
            'items' => array_values($document->items->map(fn (ElectronicDocumentItem $i) => $this->item($i, $document->company_id))->all()),
        ];

        if ($credit) {
            $payload['fecha_vencimiento'] = ($document->due_date ?? $document->issue_date)->toDateString();
            $payload['cuotas'] = array_values($document->installments->map(fn (ElectronicDocumentInstallment $q) => [
                'monto' => $this->number($q->amount),
                'fecha_pago' => $q->due_date->toDateString(),
            ])->all());
        }

        if ($document->send_mode === 'resumen' && $document->document_type === ElectronicDocumentType::Receipt) {
            $payload['solo_registro'] = true;
        } elseif ($document->send_mode === 'manual') {
            $payload['enviar_automatico'] = false;
        }

        return $payload;
    }

    /**
     * Cuerpo del PUT de corrección con solo las secciones cambiadas
     * (`cliente`, `items`, `des_motivo`), como en la colección.
     *
     * @param  list<'cliente'|'items'|'des_motivo'>  $sections
     * @return array<string, mixed>
     */
    public function correction(ElectronicDocument $document, array $sections): array
    {
        $full = $this->build($document);

        return array_intersect_key($full, array_flip($sections));
    }

    /**
     * Guía de remisión remitente (#156–#161), con los nombres de la colección.
     * Un conductor va como `conductor`; varios, como `conductores` (#160).
     *
     * @return array<string, mixed>
     */
    private function guide(ElectronicDocument $document): array
    {
        $document->loadMissing(['items', 'guide']);
        $guide = $document->guide ?? throw new \LogicException('La guía no tiene datos de traslado.');
        $drivers = $guide->drivers ?? [];

        $payload = array_filter([
            'serie' => $document->series,
            'fecha_emision' => $document->issue_date->toDateString(),
            'destinatario' => [
                'tipo_doc' => $document->customer_doc_type,
                'num_doc' => $document->customer_doc_number,
                'razon_social' => $document->customer_name,
            ],
            'cod_traslado' => $guide->transfer_reason,
            'mod_traslado' => $guide->transport_mode,
            'fecha_traslado' => $guide->transfer_date->toDateString(),
            'fecha_de_entrega_al_transportista' => $guide->delivery_to_carrier_date?->toDateString(),
            'peso_total' => $this->number($guide->total_weight),
            'und_peso_total' => $guide->weight_unit,
            'num_bultos' => $guide->packages,
            'indicadores' => $guide->indicators,
            'partida_ubigeo' => $guide->start_ubigeo,
            'partida_direccion' => $guide->start_address,
            'partida_ruc' => $guide->start_ruc,
            'partida_cod_local' => $guide->start_cod_local,
            'llegada_ubigeo' => $guide->end_ubigeo,
            'llegada_direccion' => $guide->end_address,
            'llegada_ruc' => $guide->end_ruc,
            'llegada_cod_local' => $guide->end_cod_local,
            'transportista' => $guide->carrier !== null ? array_filter($guide->carrier, fn ($v) => $v !== null && $v !== '') : null,
            'vehiculo' => $guide->vehicle !== null ? array_filter([
                'placa' => $guide->vehicle['placa'],
                'secundarios' => array_map(fn (string $p) => ['placa' => $p], $guide->vehicle['secundarios']),
            ], fn ($v) => $v !== []) : null,
            'conductor' => count($drivers) === 1 ? $drivers[0] : null,
            'conductores' => count($drivers) > 1 ? $drivers : null,
            'items' => array_values($document->items->map(fn (ElectronicDocumentItem $i) => [
                'codigo' => $i->code,
                'descripcion' => $i->description,
                'cantidad' => $this->number($i->quantity),
                'unidad' => $i->unit_code,
            ])->all()),
        ], fn ($v) => $v !== null && $v !== [] && $v !== '');

        if ($document->send_mode === 'manual') {
            $payload['enviar_automatico'] = false;
        }

        return $payload;
    }

    /**
     * Nota de crédito (#107–#112) o débito (#122–#126). Los ítems llevan su
     * precio con IGV; el correlativo del documento afectado va como texto,
     * igual que en la colección.
     *
     * @return array<string, mixed>
     */
    private function note(ElectronicDocument $document): array
    {
        $document->loadMissing(['items', 'related']);
        $affected = $document->related ?? throw new \LogicException('La nota no tiene documento afectado.');

        $payload = [
            'serie' => $document->series,
            'fecha_emision' => $document->issue_date->toDateString(),
            'tipo_moneda' => $document->currency,
            'doc_afectado_tipo' => $affected->document_type->value,
            'doc_afectado_serie' => $affected->series,
            'doc_afectado_correlativo' => (string) $affected->number,
            'cod_motivo' => $document->reason_code,
            'des_motivo' => $document->reason_description,
            'cliente' => array_filter([
                'tipo_doc' => $document->customer_doc_type,
                'num_doc' => $document->customer_doc_number,
                'razon_social' => $document->customer_name,
                'direccion' => $document->customer_address,
            ], fn ($v) => $v !== null && $v !== ''),
            'items' => array_values($document->items->map(fn (ElectronicDocumentItem $i) => array_filter([
                'codigo' => $i->code,
                'cod_producto_sunat' => $i->sunat_product_code,
                'descripcion' => $i->description,
                'unidad' => $i->unit_code,
                'cantidad' => $this->number($i->quantity),
                'precio_unitario' => $this->number($i->unit_price),
                'tip_afe_igv' => $i->igv_affectation,
                'factor_icbper' => $i->icbper_applies
                    ? $this->number((string) BigDecimal::of($i->icbper)->dividedBy($i->quantity, 2, RoundingMode::HalfUp))
                    : null,
            ], fn ($v) => $v !== null && $v !== ''))->all()),
        ];

        if ($document->send_mode === 'manual') {
            $payload['enviar_automatico'] = false;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function item(ElectronicDocumentItem $item, int $companyId): array
    {
        $discount = BigDecimal::of($item->discount);
        $mode = $this->preferences->string('billing_discount_mode', $companyId);

        $line = [
            'codigo' => $item->code,
            'cod_producto_sunat' => $item->sunat_product_code,
            'descripcion' => $item->description,
            'unidad' => $item->unit_code,
            'cantidad' => $this->number($item->quantity),
            'precio_unitario' => $this->number($item->unit_price),
            'tip_afe_igv' => $item->igv_affectation,
        ];

        if ($discount->isPositive()) {
            if ($mode === 'descuento_linea') {
                $line['descuentos'] = [['cod_tipo' => '00', 'monto' => $this->number($item->discount)]];
            } else {
                // Precio efectivo: lo cobrado (base + IGV) entre la cantidad.
                $charged = BigDecimal::of($item->base)->plus($item->igv);
                $line['precio_unitario'] = $this->number((string) $charged->dividedBy($item->quantity, 6, RoundingMode::HalfUp));
            }
        }

        if ($item->icbper_applies) {
            $line['factor_icbper'] = $this->number((string) BigDecimal::of($item->icbper)->dividedBy($item->quantity, 2, RoundingMode::HalfUp));
        }

        return array_filter($line, fn ($v) => $v !== null && $v !== '');
    }

    /** Número JSON sin ceros sobrantes (2360.000000 → 2360). */
    private function number(string $value): int|float
    {
        $decimal = BigDecimal::of($value)->strippedOfTrailingZeros();

        return $decimal->getScale() === 0 ? $decimal->toInt() : $decimal->toFloat();
    }
}
