<?php

namespace App\Integrations\SunatApi\Mapping;

/**
 * Resultado de GET /consultar-cpe, ya normalizado.
 */
final readonly class RemoteCpeStatus
{
    /**
     * @param  array<string, mixed>  $raw  respuesta saneada (para la bitácora)
     */
    public function __construct(
        /** aceptado | anulado | no_existe | autorizado | no_autorizado | null */
        public ?string $status,
        public ?string $message,
        public ?string $rucStatus,
        public ?string $rucCondition,
        public array $raw,
    ) {}
}
