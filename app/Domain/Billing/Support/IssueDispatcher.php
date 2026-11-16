<?php

namespace App\Domain\Billing\Support;

use App\Domain\Billing\Jobs\IssueElectronicDocumentJob;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Settings\Preferences;
use Illuminate\Support\Facades\DB;

/**
 * Envía un comprobante a la API: en tiempo real (en la misma petición, tras
 * confirmar la transacción) o por la cola, según la preferencia.
 */
final class IssueDispatcher
{
    public static function issue(ElectronicDocument $document): void
    {
        $realtime = app(Preferences::class)->boolean('billing_realtime', $document->company_id);

        if (! $realtime) {
            IssueElectronicDocumentJob::dispatch($document->id, $document->company_id);

            return;
        }

        // Después del commit: la venta queda guardada aunque la API falle.
        DB::afterCommit(fn () => IssueElectronicDocumentJob::dispatchSync($document->id, $document->company_id));
    }
}
