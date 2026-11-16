<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Models\DocumentLog;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Models\User;

/**
 * Bitácora del comprobante. El contexto nunca incluye credenciales: solo
 * códigos, mensajes y datos ya saneados.
 */
class DocumentLogger
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function log(ElectronicDocument $document, string $event, string $message, string $level = 'info', array $context = [], ?User $user = null): void
    {
        DocumentLog::create([
            'electronic_document_id' => $document->id,
            'event' => $event,
            'level' => $level,
            'message' => mb_substr($message, 0, 1000),
            'context' => $context === [] ? null : $context,
            'user_id' => $user?->id,
        ]);
    }
}
