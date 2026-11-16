<?php

namespace App\Integrations\SunatApi\Mapping;

/**
 * ⚠️ SUPUESTO — ÚNICO PUNTO A AJUSTAR CUANDO SE VERIFIQUE LA API (Fase 1).
 *
 * La colección de Postman no trae ejemplos de respuesta (docs/analisis/03,
 * vacío G-1). Los nombres de campo de aquí se dedujeron de:
 *   1. los cuerpos de las solicitudes (PUT /empresa, POST /sucursales,
 *      POST /series): se asume que la respuesta usa los mismos nombres;
 *   2. las descripciones (#38: "tax_regime" y "tasa_igv_vigente");
 *   3. alternativas habituales (inglés / snake_case) como respaldo.
 *
 * Cuando haya credenciales beta: capturar las respuestas reales en
 * tests/Fixtures/SunatApi, ajustar las listas de claves y las pruebas de
 * ResponseMapperTest.
 */
final class ResponseMapper
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function company(array $data): RemoteCompany
    {
        $data = self::unwrap($data, ['empresa', 'company']);

        return new RemoteCompany(
            ruc: self::string($data, ['ruc']),
            businessName: self::string($data, ['razon_social', 'business_name', 'nombre']),
            tradeName: self::string($data, ['nombre_comercial', 'trade_name']),
            fiscalAddress: self::string($data, ['direccion', 'domicilio_fiscal', 'address']),
            ubigeo: self::string($data, ['ubigeo']),
            department: self::string($data, ['departamento', 'department']),
            province: self::string($data, ['provincia', 'province']),
            district: self::string($data, ['distrito', 'district']),
            phones: self::stringList($data, ['telefonos', 'phones']),
            emails: self::stringList($data, ['emails', 'correos']),
            taxRegime: self::string($data, ['tax_regime', 'regimen_tributario', 'regimen']),
            nrusCategory: self::string($data, ['nrus_categoria', 'nrus_category']),
            igvRate: self::decimal($data, ['tasa_igv_vigente', 'igv_rate', 'tasa_igv']),
            environment: self::string($data, ['entorno', 'environment']),
            plan: self::planName($data),
            hasCertificate: self::hasCertificate($data),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function branch(array $data): RemoteBranch
    {
        return new RemoteBranch(
            apiId: self::int($data, ['id']),
            codLocal: str_pad((string) self::string($data, ['cod_local', 'codigo']), 4, '0', STR_PAD_LEFT),
            name: (string) self::string($data, ['nombre', 'name']),
            address: (string) self::string($data, ['direccion', 'address']),
            ubigeo: self::string($data, ['ubigeo']),
            isMain: self::bool($data, ['es_principal', 'is_main'], false),
            phone: self::string($data, ['telefono', 'phone']),
            email: self::string($data, ['email', 'correo']),
            isActive: self::bool($data, ['is_active', 'activo', 'activa', 'estado'], true),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function series(array $data): RemoteSeries
    {
        // Verificado contra la API real (15/11/2026): la sucursal viene
        // anidada: "sucursal": {"id": 14, "nombre": "...", "cod_local": "0001"}.
        $branch = is_array($data['sucursal'] ?? null) ? $data['sucursal'] : [];

        return new RemoteSeries(
            apiId: self::int($data, ['id']),
            type: (string) self::string($data, ['tipo', 'type', 'tipo_documento']),
            series: strtoupper((string) self::string($data, ['serie', 'series'])),
            branchApiId: self::int($data, ['sucursal_id', 'branch_id']) ?? self::int($branch, ['id']),
            lastNumber: self::int($data, ['correlativo', 'correlativo_actual', 'ultimo_correlativo', 'last_number']) ?? 0,
            isActive: self::bool($data, ['is_active', 'activo', 'activa'], true),
            branchCode: self::string($branch, ['cod_local']),
        );
    }

    /**
     * GET /buscar-documento (#32). Para DNI se aceptan nombre completo o
     * nombres + apellidos por separado.
     *
     * @param  array<string, mixed>  $data
     */
    public static function person(array $data, string $type, string $number): ?RemotePerson
    {
        $data = self::unwrap($data, ['cliente', 'persona', 'contribuyente']);

        $name = self::string($data, ['razon_social', 'nombre_completo', 'nombre', 'name']);

        if ($name === null) {
            $parts = array_filter([
                self::string($data, ['nombres']),
                self::string($data, ['apellido_paterno']),
                self::string($data, ['apellido_materno']),
            ]);
            $name = $parts === [] ? null : implode(' ', $parts);
        }

        if ($name === null) {
            return null;
        }

        return new RemotePerson(
            documentType: self::string($data, ['tipo_documento', 'tipo_doc', 'tipo']) ?? $type,
            documentNumber: self::string($data, ['numero_documento', 'num_doc', 'numero', 'ruc', 'dni']) ?? $number,
            name: mb_strtoupper($name),
            tradeName: self::string($data, ['nombre_comercial']),
            address: self::string($data, ['direccion', 'domicilio_fiscal', 'direccion_completa']),
            ubigeo: self::string($data, ['ubigeo']),
            status: self::string($data, ['estado', 'estado_contribuyente']),
            condition: self::string($data, ['condicion', 'condicion_domicilio']),
        );
    }

    /**
     * GET /catalogos/producto-sunat?q= (#315): lista de códigos del
     * catálogo 25.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array{code: string, description: string}>
     */
    public static function sunatProducts(array $items): array
    {
        $result = [];

        foreach ($items as $item) {
            $code = self::string($item, ['codigo', 'code', 'cod_producto_sunat']);
            $description = self::string($item, ['descripcion', 'description', 'nombre']);

            if ($code !== null && $description !== null && preg_match('/^\d{8}$/', $code) === 1) {
                $result[] = ['code' => $code, 'description' => $description];
            }
        }

        return $result;
    }

    /**
     * Comprobante (factura, boleta). SUPUESTO: la colección solo confirma el
     * filtro `sunat_status` con valores `pendiente` y `rechazado` (#72, #94)
     * y los nombres `serie`/`correlativo` de las solicitudes.
     *
     * @param  array<string, mixed>  $data
     */
    public static function document(array $data): RemoteDocument
    {
        $data = self::unwrap($data, ['comprobante', 'documento', 'factura', 'boleta']);
        $sunat = isset($data['sunat']) && is_array($data['sunat']) ? $data['sunat'] : [];
        /** @var array<string, mixed> $merged */
        $merged = array_merge($sunat, $data);

        $notes = $merged['sunat_notas'] ?? $merged['notas'] ?? $merged['observaciones'] ?? [];

        return new RemoteDocument(
            apiId: self::int($merged, ['id']),
            series: self::string($merged, ['serie', 'series']),
            number: self::int($merged, ['correlativo', 'numero', 'number']),
            sunatStatus: self::sunatStatus(self::string($merged, ['sunat_status', 'estado_sunat', 'sunat_estado', 'estado'])),
            sunatCode: self::string($merged, ['sunat_codigo', 'codigo_sunat', 'cdr_codigo', 'sunat_code', 'codigo']),
            sunatDescription: self::string($merged, ['sunat_mensaje', 'mensaje_sunat', 'sunat_descripcion', 'cdr_descripcion', 'sunat_description', 'descripcion']),
            notes: is_array($notes) ? array_values(array_map(fn ($n) => is_scalar($n) ? (string) $n : (string) json_encode($n), $notes)) : [],
            // Forma real (15/11/2026): "totales": {"total": 59, ...}.
            total: self::decimal($merged, ['mto_imp_venta', 'total', 'importe_total'])
                ?? (is_array($merged['totales'] ?? null) ? self::decimal($merged['totales'], ['total']) : null),
        );
    }

    /**
     * Comunicación de baja o resumen. SUPUESTO: la colección solo dice que
     * GET /resumenes/{id}/estado «incluye estado de cada boleta dentro del
     * RC»; se buscan las listas habituales (boletas, detalles, documentos,
     * items) y en cada una id/serie/correlativo/estado/mensaje.
     *
     * @param  array<string, mixed>  $data
     */
    public static function batch(array $data): RemoteBatch
    {
        $data = self::unwrap($data, ['resumen', 'anulacion', 'comunicacion']);
        $sunat = isset($data['sunat']) && is_array($data['sunat']) ? $data['sunat'] : [];
        /** @var array<string, mixed> $merged */
        $merged = array_merge($sunat, $data);

        $list = [];
        foreach (['boletas', 'detalles', 'documentos', 'items', 'comprobantes'] as $key) {
            if (isset($merged[$key]) && is_array($merged[$key])) {
                $list = $merged[$key];
                break;
            }
        }

        $items = [];
        foreach ($list as $row) {
            if (! is_array($row)) {
                continue;
            }
            /** @var array<string, mixed> $row */
            $items[] = [
                'api_id' => self::int($row, ['id', 'boleta_id', 'comprobante_id']),
                'series' => self::string($row, ['serie', 'series']),
                'number' => self::int($row, ['correlativo', 'numero']),
                'status' => self::sunatStatus(self::string($row, ['sunat_status', 'estado_sunat', 'estado', 'resultado'])),
                'message' => self::string($row, ['mensaje', 'sunat_mensaje', 'motivo_rechazo', 'descripcion']),
            ];
        }

        return new RemoteBatch(
            apiId: self::int($merged, ['id']),
            ticket: self::string($merged, ['ticket', 'numero_ticket']),
            sunatStatus: self::sunatStatus(self::string($merged, ['sunat_status', 'estado_sunat', 'sunat_estado', 'estado'])),
            sunatCode: self::string($merged, ['sunat_codigo', 'codigo_sunat', 'cdr_codigo', 'sunat_code', 'codigo']),
            sunatDescription: self::string($merged, ['sunat_mensaje', 'mensaje_sunat', 'sunat_descripcion', 'cdr_descripcion', 'sunat_description', 'descripcion']),
            items: $items,
        );
    }

    /**
     * Resultado de consultar-cpe. SUPUESTO: SUNAT (consultaValida) informa
     * `estadoCp` con códigos 0 = no existe, 1 = aceptado, 2 = anulado,
     * 3 = autorizado, 4 = no autorizado; la API puede devolver el código o el
     * texto. Se aceptan ambas formas y nombres habituales.
     *
     * @param  array<string, mixed>  $data
     */
    public static function cpe(array $data): RemoteCpeStatus
    {
        $data = self::unwrap($data, ['consulta', 'resultado', 'data']);
        $raw = self::string($data, ['estado_cp', 'estadoCp', 'estado_comprobante', 'codigo_estado', 'estado']);
        $status = match (true) {
            $raw === null => null,
            in_array($raw, ['0'], true), str_contains(mb_strtolower($raw), 'no existe') => 'no_existe',
            in_array($raw, ['1'], true), str_starts_with(mb_strtolower($raw), 'acept') => 'aceptado',
            in_array($raw, ['2'], true), str_starts_with(mb_strtolower($raw), 'anul') => 'anulado',
            in_array($raw, ['4'], true), str_contains(mb_strtolower($raw), 'no autoriz') => 'no_autorizado',
            in_array($raw, ['3'], true), str_starts_with(mb_strtolower($raw), 'autoriz') => 'autorizado',
            default => null,
        };

        return new RemoteCpeStatus(
            status: $status,
            message: self::string($data, ['estado_cp_descripcion', 'descripcion', 'mensaje', 'observacion']),
            rucStatus: self::string($data, ['estado_ruc', 'estadoRuc']),
            rucCondition: self::string($data, ['condicion_domicilio', 'condDomiRuc', 'condicion_domicilio_ruc']),
            raw: array_intersect_key($data, array_flip(['estado_cp', 'estadoCp', 'estado_comprobante', 'codigo_estado', 'estado', 'estado_cp_descripcion', 'descripcion', 'mensaje', 'estado_ruc', 'condicion_domicilio', 'observaciones'])),
        );
    }

    /**
     * Normaliza el estado SUNAT a: pendiente, enviado, aceptado, rechazado, anulado.
     */
    private static function sunatStatus(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = mb_strtolower($value);

        return match (true) {
            str_starts_with($value, 'acept'), $value === 'accepted' => 'aceptado',
            str_starts_with($value, 'rechaz'), $value === 'rejected' => 'rechazado',
            str_starts_with($value, 'anulad'), $value === 'voided' => 'anulado',
            str_starts_with($value, 'enviad'), $value === 'sent' => 'enviado',
            str_starts_with($value, 'pendient'), $value === 'pending' => 'pendiente',
            default => null,
        };
    }

    /**
     * Algunas APIs anidan el recurso (p. ej. {"empresa": {...}}).
     *
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private static function unwrap(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (isset($data[$key]) && is_array($data[$key]) && ! isset($data['ruc'])) {
                /** @var array<string, mixed> */
                return $data[$key];
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    private static function string(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }

            if (is_int($value) || is_float($value)) {
                return (string) $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    private static function int(array $data, array $keys): ?int
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;

            if (is_int($value)) {
                return $value;
            }

            if (is_string($value) && ctype_digit($value)) {
                return (int) $value;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    private static function decimal(array $data, array $keys): ?string
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;

            if (is_numeric($value)) {
                return number_format((float) $value, 2, '.', '');
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     */
    private static function bool(array $data, array $keys, bool $default): bool
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];

            return match (true) {
                is_bool($value) => $value,
                is_int($value) => $value === 1,
                is_string($value) => in_array(mb_strtolower($value), ['1', 'true', 'si', 'sí', 'activo', 'activa'], true),
                default => $default,
            };
        }

        return $default;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $keys
     * @return list<string>
     */
    private static function stringList(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            $value = $data[$key] ?? null;

            if (is_array($value)) {
                return array_values(array_filter($value, fn ($item) => is_string($item) && $item !== ''));
            }

            if (is_string($value) && $value !== '') {
                return array_values(array_filter(array_map('trim', explode(',', $value))));
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function planName(array $data): ?string
    {
        $plan = $data['plan'] ?? null;

        if (is_array($plan)) {
            return self::string($plan, ['nombre', 'slug', 'name']);
        }

        return self::string($data, ['plan', 'plan_slug']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function hasCertificate(array $data): bool
    {
        foreach (['certificado', 'certificate', 'tiene_certificado', 'certificado_cargado'] as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];

            return is_array($value) ? $value !== [] : (bool) $value;
        }

        return false;
    }
}
