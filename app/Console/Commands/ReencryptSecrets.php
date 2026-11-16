<?php

namespace App\Console\Commands;

use App\Domain\Company\Models\ApiIntegration;
use Illuminate\Console\Command;
use Throwable;

/**
 * Rotación de APP_KEY: con la clave nueva en APP_KEY y la anterior en
 * APP_PREVIOUS_KEYS, vuelve a cifrar la API KEY y el API SECRET de cada
 * empresa con la clave nueva. Después ya se puede retirar la anterior.
 * Nunca muestra los valores.
 */
class ReencryptSecrets extends Command
{
    protected $signature = 'security:reencrypt';

    protected $description = 'Vuelve a cifrar las credenciales de la API con la APP_KEY actual';

    public function handle(): int
    {
        $done = 0;
        $failed = 0;

        ApiIntegration::withoutGlobalScope('company')->orderBy('id')->each(function (ApiIntegration $integration) use (&$done, &$failed): void {
            try {
                // Leer descifra (con la clave actual o una anterior); guardar cifra con la actual.
                $key = $integration->api_key;
                $secret = $integration->api_secret;
                $integration->forceFill(['api_key' => $key, 'api_secret' => $secret])->saveQuietly();
                $done++;
            } catch (Throwable) {
                $failed++;
                $this->error("Empresa {$integration->company_id}: no se pudo descifrar (¿falta la clave anterior en APP_PREVIOUS_KEYS?).");
            }
        });

        $this->info("Credenciales cifradas de nuevo: {$done}. Con error: {$failed}.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
