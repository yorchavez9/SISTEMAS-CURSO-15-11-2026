<?php

namespace App\Integrations\SunatApi\Mapping;

/** Resultado normalizado de GET /buscar-documento (#32). */
final readonly class RemotePerson
{
    public function __construct(
        public string $documentType,
        public string $documentNumber,
        public string $name,
        public ?string $tradeName,
        public ?string $address,
        public ?string $ubigeo,
        public ?string $status,
        public ?string $condition,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return [
            'document_type' => $this->documentType,
            'document_number' => $this->documentNumber,
            'name' => $this->name,
            'trade_name' => $this->tradeName,
            'address' => $this->address,
            'ubigeo' => $this->ubigeo,
            'status' => $this->status,
            'condition' => $this->condition,
        ];
    }
}
