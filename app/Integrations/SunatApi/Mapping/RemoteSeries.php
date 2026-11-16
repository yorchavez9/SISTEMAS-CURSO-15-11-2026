<?php

namespace App\Integrations\SunatApi\Mapping;

/** Serie según GET /series, ya normalizada. */
final readonly class RemoteSeries
{
    public function __construct(
        public ?int $apiId,
        public string $type,
        public string $series,
        public ?int $branchApiId,
        public int $lastNumber,
        public bool $isActive,
        /** cod_local de la sucursal, si la API lo informa junto a la serie. */
        public ?string $branchCode = null,
    ) {}
}
