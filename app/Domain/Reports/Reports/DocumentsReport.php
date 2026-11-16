<?php

namespace App\Domain\Reports\Reports;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Reports\Support\ReportParameters;
use Illuminate\Database\Eloquent\Builder;

class DocumentsReport extends Report
{
    public function key(): string
    {
        return 'comprobantes';
    }

    public function title(): string
    {
        return 'Comprobantes electrónicos';
    }

    public function description(): string
    {
        return 'Facturas, boletas, notas y guías con sus importes y el estado en SUNAT.';
    }

    public function group(): string
    {
        return 'Facturación';
    }

    public function permission(): string
    {
        return 'billing.view';
    }

    public function filters(): array
    {
        $types = [];
        foreach (ElectronicDocumentType::cases() as $type) {
            $types[$type->value] = $type->label();
        }
        $statuses = [];
        foreach (ElectronicStatus::cases() as $status) {
            $statuses[$status->value] = $status->label();
        }

        return [self::dateRange(), self::establishment(), self::select('tipo', 'Tipo', $types), self::select('estado', 'Estado', $statuses)];
    }

    public function columns(ReportParameters $parameters): array
    {
        return [
            ['key' => 'fecha', 'label' => 'Emisión', 'type' => 'date'],
            ['key' => 'tipo', 'label' => 'Tipo', 'type' => 'text'],
            ['key' => 'numero', 'label' => 'Número', 'type' => 'text'],
            ['key' => 'cliente_doc', 'label' => 'Doc. cliente', 'type' => 'text'],
            ['key' => 'cliente', 'label' => 'Cliente', 'type' => 'text'],
            ['key' => 'moneda', 'label' => 'Moneda', 'type' => 'text'],
            ['key' => 'gravadas', 'label' => 'Op. gravadas', 'type' => 'money', 'total' => true],
            ['key' => 'exoneradas', 'label' => 'Op. exoneradas', 'type' => 'money', 'total' => true],
            ['key' => 'inafectas', 'label' => 'Op. inafectas', 'type' => 'money', 'total' => true],
            ['key' => 'igv', 'label' => 'IGV', 'type' => 'money', 'total' => true],
            ['key' => 'icbper', 'label' => 'ICBPER', 'type' => 'money', 'total' => true],
            ['key' => 'total', 'label' => 'Total', 'type' => 'money', 'total' => true],
            ['key' => 'estado', 'label' => 'Estado', 'type' => 'text'],
            ['key' => 'sunat', 'label' => 'Respuesta SUNAT', 'type' => 'text'],
        ];
    }

    public function rows(ReportParameters $parameters): iterable
    {
        $query = ElectronicDocument::query()
            ->whereBetween('issue_date', [$parameters->start()->toDateString(), $parameters->end()->toDateString()])
            ->when($parameters->establishmentId !== null, fn (Builder $q) => $q->where('establishment_id', $parameters->establishmentId))
            ->when($parameters->value('tipo') !== null, fn (Builder $q) => $q->where('document_type', $parameters->value('tipo')))
            ->when($parameters->value('estado') !== null, fn (Builder $q) => $q->where('status', $parameters->value('estado')));

        foreach ($query->lazyById(500) as $document) {
            yield [
                'fecha' => $document->issue_date->toDateString(),
                'tipo' => $document->document_type->label(),
                'numero' => $document->number !== null ? $document->fullNumber() : null,
                'cliente_doc' => $document->customer_doc_number,
                'cliente' => $document->customer_name,
                'moneda' => $document->currency,
                'gravadas' => self::money($document->op_gravadas),
                'exoneradas' => self::money($document->op_exoneradas),
                'inafectas' => self::money($document->op_inafectas),
                'igv' => self::money($document->igv),
                'icbper' => self::money($document->icbper),
                'total' => self::money($document->total),
                'estado' => $document->status->label(),
                'sunat' => trim(($document->sunat_code ?? '').' '.($document->sunat_description ?? '')) ?: null,
            ];
        }
    }
}
