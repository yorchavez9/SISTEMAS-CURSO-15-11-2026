<?php

namespace App\Integrations\SunatApi\Mapping;

/**
 * Comprobante según la API (POST /facturas, GET /facturas/{id}, …), ya
 * normalizado por ResponseMapper::document().
 */
final readonly class RemoteDocument
{
    /**
     * @param  list<string>  $notes
     */
    public function __construct(
        public ?int $apiId,
        public ?string $series,
        public ?int $number,
        /** pendiente | enviado | aceptado | rechazado | anulado, o null si no vino */
        public ?string $sunatStatus,
        public ?string $sunatCode,
        public ?string $sunatDescription,
        public array $notes,
        public ?string $total,
    ) {}
}
