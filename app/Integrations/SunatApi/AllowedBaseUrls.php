<?php

namespace App\Integrations\SunatApi;

use Closure;

/**
 * Valida la URL base que una empresa registra para su API SUNAT.
 *
 * La URL es libre (cada proveedor o cuenta puede tener la suya), pero el
 * sistema envía credenciales a ese host, así que se bloquea todo lo que
 * apunte a la red interna (SSRF): solo HTTPS, sin usuario/clave en la URL
 * y el host debe resolver únicamente a IPs públicas.
 *
 * Endurecimiento opcional: SUNAT_API_ALLOWED_HOSTS (lista separada por
 * comas) restringe a esos hosts exactos.
 */
final class AllowedBaseUrls
{
    /** @var (Closure(string): list<string>)|null Resolución DNS (reemplazable en pruebas). */
    private static ?Closure $resolver = null;

    public static function simulatorEnabled(): bool
    {
        return config('sunat_api.simulator.enabled') === true && ! app()->isProduction();
    }

    /**
     * Hosts restringidos por configuración; vacío = cualquier host público.
     *
     * @return list<string>
     */
    public static function restrictedHosts(): array
    {
        /** @var list<string> $hosts */
        $hosts = config('sunat_api.allowed_hosts', []);

        return array_values(array_unique(array_map('strtolower', $hosts)));
    }

    public static function isAllowed(string $url): bool
    {
        return self::problem($url) === null;
    }

    /**
     * Motivo por el que la URL no se acepta (null = válida).
     */
    public static function problem(string $url): ?string
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! isset($parts['host'])) {
            return 'Ingresa una URL completa, por ejemplo https://api.ejemplo.com/api/v1.';
        }

        $host = strtolower(trim($parts['host'], '[]'));

        // El simulador local (solo desarrollo) no sale a la red.
        if (self::simulatorEnabled() && $host === strtolower((string) parse_url((string) config('sunat_api.simulator.base_url'), PHP_URL_HOST))) {
            return null;
        }

        if (($parts['scheme'] ?? null) !== 'https') {
            return 'La URL debe usar HTTPS.';
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return 'La URL no debe incluir usuario ni contraseña.';
        }

        if (isset($parts['query']) || isset($parts['fragment'])) {
            return 'La URL base no debe tener parámetros (?…) ni fragmentos (#…).';
        }

        $restricted = self::restrictedHosts();

        if ($restricted !== [] && ! in_array($host, $restricted, true)) {
            return 'Este servidor solo permite estos hosts: '.implode(', ', $restricted).'.';
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return 'La URL no puede apuntar a la red interna.';
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) !== false ? [$host] : self::resolve($host);

        if ($ips === []) {
            return 'No se encontró el servidor «'.$host.'». Revisa la URL.';
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return 'La URL no puede apuntar a la red interna.';
            }
        }

        return null;
    }

    /**
     * Sugerencias para el campo de la interfaz (se puede escribir otra).
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        $default = (string) config('sunat_api.default_base_url');
        $options = [[
            'value' => $default,
            'label' => 'API SUNAT PRO ('.parse_url($default, PHP_URL_HOST).')',
        ]];

        if (self::simulatorEnabled()) {
            $options[] = [
                'value' => (string) config('sunat_api.simulator.base_url'),
                'label' => 'Simulador local (sin conexión, solo desarrollo)',
            ];
        }

        return $options;
    }

    /**
     * @param  (Closure(string): list<string>)|null  $resolver
     */
    public static function resolveUsing(?Closure $resolver): void
    {
        self::$resolver = $resolver;
    }

    /**
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        if (self::$resolver !== null) {
            return (self::$resolver)($host);
        }

        $ips = [];

        foreach ([DNS_A, DNS_AAAA] as $type) {
            $records = @dns_get_record($host, $type);

            foreach (is_array($records) ? $records : [] as $record) {
                $ip = $record['ip'] ?? $record['ipv6'] ?? null;

                if (is_string($ip)) {
                    $ips[] = $ip;
                }
            }
        }

        if ($ips === []) {
            $v4 = gethostbynamel($host);
            $ips = is_array($v4) ? $v4 : [];
        }

        return array_values(array_unique($ips));
    }
}
