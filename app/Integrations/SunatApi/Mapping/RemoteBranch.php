<?php

namespace App\Integrations\SunatApi\Mapping;

/** Sucursal según GET /sucursales, ya normalizada. */
final readonly class RemoteBranch
{
    public function __construct(
        public ?int $apiId,
        public string $codLocal,
        public string $name,
        public string $address,
        public ?string $ubigeo,
        public bool $isMain,
        public ?string $phone,
        public ?string $email,
        public bool $isActive,
    ) {}
}
