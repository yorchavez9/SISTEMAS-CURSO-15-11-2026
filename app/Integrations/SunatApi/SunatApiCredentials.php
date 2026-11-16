<?php

namespace App\Integrations\SunatApi;

use SensitiveParameter;

/**
 * Credenciales de una empresa para una llamada. Se construyen al ejecutar
 * (nunca se serializan en jobs) y no se imprimen en trazas.
 */
final readonly class SunatApiCredentials
{
    public function __construct(
        public string $baseUrl,
        #[SensitiveParameter] public string $apiKey,
        #[SensitiveParameter] public string $apiSecret,
    ) {}

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return ['baseUrl' => $this->baseUrl, 'apiKey' => '***', 'apiSecret' => '***'];
    }
}
