<?php

namespace App\Integrations\SunatApi;

/**
 * URLs base que una empresa puede elegir. Evita que el sistema haga
 * peticiones (con credenciales) a hosts arbitrarios (SSRF).
 */
final class AllowedBaseUrls
{
    public static function simulatorEnabled(): bool
    {
        return config('sunat_api.simulator.enabled') === true && ! app()->isProduction();
    }

    /**
     * @return list<string>
     */
    public static function hosts(): array
    {
        /** @var list<string> $hosts */
        $hosts = config('sunat_api.allowed_hosts', []);

        if (self::simulatorEnabled()) {
            $hosts[] = (string) parse_url((string) config('sunat_api.simulator.base_url'), PHP_URL_HOST);
        }

        return array_values(array_unique($hosts));
    }

    public static function isAllowed(string $url): bool
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https') {
            return false;
        }

        return in_array(strtolower($parts['host'] ?? ''), self::hosts(), true);
    }

    /**
     * Opciones para el selector de la interfaz.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        $options = [[
            'value' => (string) config('sunat_api.default_base_url'),
            'label' => 'API SUNAT PRO ('.parse_url((string) config('sunat_api.default_base_url'), PHP_URL_HOST).')',
        ]];

        if (self::simulatorEnabled()) {
            $options[] = [
                'value' => (string) config('sunat_api.simulator.base_url'),
                'label' => 'Simulador local (sin conexión, solo desarrollo)',
            ];
        }

        return $options;
    }
}
