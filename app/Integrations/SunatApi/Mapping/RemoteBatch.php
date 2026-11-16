<?php

namespace App\Integrations\SunatApi\Mapping;

/**
 * Comunicación de baja o resumen según la API, ya normalizado.
 */
final readonly class RemoteBatch
{
    /**
     * @param  list<array{api_id: int|null, series: string|null, number: int|null, status: string|null, message: string|null}>  $items
     */
    public function __construct(
        public ?int $apiId,
        public ?string $ticket,
        public ?string $sunatStatus,
        public ?string $sunatCode,
        public ?string $sunatDescription,
        public array $items,
    ) {}
}
