<?php

namespace App\Http\Presenters;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Settings\PreferenceCatalog;

/**
 * Estado de un comprobante para la vista previa del POS (y su consulta
 * periódica): número, estado, mensaje de SUNAT y qué archivos hay.
 */
final class DocumentStatusPresenter
{
    /**
     * @return array{id: int, number: string|null, type: string, status: string, status_label: string, tone: 'success'|'warning'|'danger', final: bool, message: string|null, files: array{pdf: bool, xml: bool, cdr: bool}, pdf_formats: array<string, string>, default_pdf_format: string}
     */
    public static function make(ElectronicDocument $document): array
    {
        $status = $document->status;
        $registered = $document->api_id !== null;
        $answered = in_array($status, [ElectronicStatus::Accepted, ElectronicStatus::Rejected, ElectronicStatus::Voided], true);
        // Registrado a propósito sin enviar: envío manual o resumen diario.
        $waiting = $status === ElectronicStatus::Registered && $document->sunat_status === 'pendiente'
            && in_array($document->send_mode, ['manual', 'resumen'], true);

        /** @var array<string, string> $formats */
        $formats = PreferenceCatalog::definitions()['default_pdf_format']['options'] ?? [];
        $default = (string) ($document->company?->settingsOrDefault()->default_pdf_format ?? 'ticket-80');

        return [
            'id' => $document->id,
            'number' => $document->number !== null ? $document->fullNumber() : null,
            'type' => $document->document_type->label(),
            'status' => $status->value,
            'status_label' => $waiting
                ? ($document->send_mode === 'resumen' ? 'En resumen diario' : 'Envío manual pendiente')
                : $status->label(),
            'tone' => match ($status) {
                ElectronicStatus::Accepted => 'success',
                ElectronicStatus::Rejected, ElectronicStatus::ValidationError, ElectronicStatus::NeedsReview => 'danger',
                default => 'warning',
            },
            // Final: SUNAT ya respondió o requiere intervención; deja de consultarse.
            'final' => $waiting || $answered || in_array($status, [ElectronicStatus::ValidationError, ElectronicStatus::NeedsReview], true),
            'message' => match (true) {
                $waiting && $document->send_mode === 'resumen' => 'Registrada en la API para el resumen diario: se envía a SUNAT con el resumen del día.',
                $waiting => 'Registrado en la API y listo para enviar. Envíalo a SUNAT desde Comprobantes (botón «Enviar a SUNAT»).',
                default => $document->sunat_description ?? $document->last_error,
            },
            'files' => [
                // La API genera el PDF y el XML al registrar; el CDR, cuando SUNAT responde.
                'pdf' => $registered,
                'xml' => $registered,
                'cdr' => $registered && $answered && $status !== ElectronicStatus::Voided,
            ],
            'pdf_formats' => $formats,
            'default_pdf_format' => array_key_exists($default, $formats) ? $default : (string) array_key_first($formats),
        ];
    }
}
