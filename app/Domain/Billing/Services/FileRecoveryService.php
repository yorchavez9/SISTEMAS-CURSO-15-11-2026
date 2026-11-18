<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\DocumentFile;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Settings\Preferences;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Recuperación de archivos fiscales (docs/analisis/11 §1): XML, CDR y PDF
 * que faltan en el disco o están corruptos (sha256 distinto) se vuelven a
 * descargar de la API; si el CDR sigue faltando, se pide a SUNAT
 * (consultar-cdr). SUNAT exige conservarlos: esto repara la pérdida.
 */
class FileRecoveryService
{
    public function __construct(
        private readonly ElectronicDocumentService $documents,
        private readonly VerificationService $verification,
        private readonly Preferences $preferences,
        private readonly DocumentLogger $logger,
    ) {}

    /** Estados en los que el comprobante debe tener sus archivos. */
    public const STATUSES = [ElectronicStatus::Accepted, ElectronicStatus::Voided];

    /**
     * Archivos esperados (tipo guardado → tipo pedido a la API).
     *
     * @return array<string, string>
     */
    public function expected(ElectronicDocument $document): array
    {
        $format = (string) Company::query()->findOrFail($document->company_id)->settingsOrDefault()->default_pdf_format;
        $expected = [];

        // Nunca aceptado por SUNAT (p. ej. anulado antes): no tiene archivos que exigir.
        if ($document->accepted_at === null) {
            return [];
        }

        foreach ($this->preferences->list('billing_download_files', $document->company_id) as $kind) {
            // Boletas del resumen diario: el CDR es del resumen, no de cada boleta.
            if ($kind === 'cdr' && $document->send_mode === 'resumen') {
                continue;
            }
            $expected[$kind === 'pdf' ? 'pdf_'.$format : $kind] = $kind;
        }

        return $expected;
    }

    /**
     * Problema del archivo guardado, o null si está bien.
     */
    public function problem(?DocumentFile $file): ?string
    {
        if ($file === null) {
            return 'sin registrar';
        }

        $disk = Storage::disk($file->disk);
        if (! $disk->exists($file->path)) {
            return 'falta en el disco';
        }

        if (hash('sha256', (string) $disk->get($file->path)) !== $file->sha256) {
            return 'contenido alterado';
        }

        return null;
    }

    /**
     * Vuelve a obtener un archivo concreto. Devuelve el archivo sano o null.
     */
    public function recoverKind(ElectronicDocument $document, string $fileKind, ?User $user = null): ?DocumentFile
    {
        $current = DocumentFile::query()->where('electronic_document_id', $document->id)->where('kind', $fileKind)->first();
        $problem = $this->problem($current);

        if ($problem === null) {
            return $current;
        }

        $this->logger->log($document, 'recuperacion', "Archivo {$fileKind} {$problem}: se vuelve a descargar.", 'warning', user: $user);

        str_starts_with($fileKind, 'pdf_')
            ? $this->documents->downloadFiles($document, ['pdf'], substr($fileKind, 4))
            : $this->documents->downloadFiles($document, [$fileKind]);

        $file = DocumentFile::query()->where('electronic_document_id', $document->id)->where('kind', $fileKind)->first();

        // Último recurso para el CDR: el archivado en SUNAT.
        // Solo si SUNAT respondió alguna vez: si no, no existe CDR que pedir.
        $answered = $document->accepted_at !== null
            || in_array($document->status, [ElectronicStatus::Accepted, ElectronicStatus::Rejected, ElectronicStatus::Voided], true);
        if ($fileKind === 'cdr' && $this->problem($file) !== null && $document->number !== null && $answered) {
            try {
                $file = $this->verification->recoverCdr($document, $user);
            } catch (ValidationException) {
                $file = null;
            }
        }

        return $this->problem($file) === null ? $file : null;
    }

    /**
     * @return array{missing: list<string>, recovered: list<string>, failed: list<string>}
     */
    public function recover(ElectronicDocument $document, bool $dryRun = false, ?User $user = null): array
    {
        $result = ['missing' => [], 'recovered' => [], 'failed' => []];

        foreach (array_keys($this->expected($document)) as $fileKind) {
            $file = DocumentFile::query()->where('electronic_document_id', $document->id)->where('kind', $fileKind)->first();
            if ($this->problem($file) === null) {
                continue;
            }

            $result['missing'][] = $fileKind;
            if ($dryRun) {
                continue;
            }

            $this->recoverKind($document, $fileKind, $user) !== null
                ? $result['recovered'][] = $fileKind
                : $result['failed'][] = $fileKind;
        }

        return $result;
    }
}
