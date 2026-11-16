<?php

namespace App\Integrations\SunatApi\Mapping;

/** Empresa según GET /empresa, ya normalizada. */
final readonly class RemoteCompany
{
    /**
     * @param  list<string>  $phones
     * @param  list<string>  $emails
     */
    public function __construct(
        public ?string $ruc,
        public ?string $businessName,
        public ?string $tradeName,
        public ?string $fiscalAddress,
        public ?string $ubigeo,
        public ?string $department,
        public ?string $province,
        public ?string $district,
        public array $phones,
        public array $emails,
        public ?string $taxRegime,
        public ?string $nrusCategory,
        public ?string $igvRate,
        public ?string $environment,
        public ?string $plan,
        public bool $hasCertificate,
    ) {}
}
