<?php

namespace App\Integrations\SunatApi\Simulator;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Simulador SIN CONEXIÓN de la API SUNAT, solo para desarrollo
 * (SUNAT_API_SIMULATOR=true). Intercepta las llamadas a
 * https://sunat-simulador.test con Http::fake y guarda su estado en caché.
 *
 * ⚠️ Las respuestas son SUPUESTOS coherentes con ResponseMapper. No
 * garantizan el comportamiento de la API real: sirven para recorrer la
 * interfaz mientras no haya credenciales beta.
 *
 * Credenciales de prueba: API KEY `sim-key`, API SECRET `sim-secret`.
 */
final class SunatApiSimulator
{
    private const HOST = 'sunat-simulador.test';

    private const STATE_KEY = 'sunat_api_simulator_state';

    public static function register(): void
    {
        Http::fake([self::HOST.'/*' => fn (Request $request) => (new self)->handle($request)]);
    }

    public static function reset(): void
    {
        Cache::forget(self::STATE_KEY);
    }

    private function handle(Request $request): PromiseInterface
    {
        $path = (string) preg_replace('#^/api(/v1)?#', '', (string) parse_url($request->url(), PHP_URL_PATH));
        $method = $request->method();

        if ($path === '/health') {
            return $this->json(['estado' => 'ok', 'checks' => [['componente' => 'Simulador', 'estado' => 'ok', 'detalle' => '']]]);
        }

        $state = $this->state();

        if (! $request->hasHeader('X-Api-Key') || ! $request->hasHeader('X-Api-Secret')) {
            return $this->error('Las cabeceras X-Api-Key y X-Api-Secret son requeridas.', 401);
        }

        if ($request->header('X-Api-Key')[0] !== $state['api_key'] || $request->header('X-Api-Secret')[0] !== $state['api_secret']) {
            return $this->error('Credenciales de API inválidas.', 401);
        }

        $body = $request->data();

        return match (true) {
            $method === 'GET' && $path === '/empresa' => $this->ok($state['empresa']),
            $method === 'PUT' && $path === '/empresa' => $this->updateCompany($state, $body),
            $method === 'POST' && $path === '/empresa/certificado' => $this->uploadCertificate($state),
            $method === 'POST' && $path === '/empresa/credenciales/regenerar' => $this->regenerate($state),
            $method === 'GET' && $path === '/sucursales' => $this->ok(array_values($state['sucursales']), ['total' => count($state['sucursales'])]),
            $method === 'POST' && $path === '/sucursales' => $this->createBranch($state, $body),
            $method === 'PUT' && preg_match('#^/sucursales/(\d+)$#', $path, $m) === 1 => $this->updateBranch($state, (int) $m[1], $body),
            $method === 'DELETE' && preg_match('#^/sucursales/(\d+)$#', $path, $m) === 1 => $this->deleteBranch($state, (int) $m[1]),
            $method === 'GET' && $path === '/series' => $this->ok(array_values($state['series']), ['total' => count($state['series'])]),
            $method === 'POST' && $path === '/series' => $this->createSeries($state, $body),
            $method === 'PUT' && preg_match('#^/series/(\d+)$#', $path, $m) === 1 => $this->updateSeries($state, (int) $m[1], $body),
            $method === 'DELETE' && preg_match('#^/series/(\d+)$#', $path, $m) === 1 => $this->deleteSeries($state, (int) $m[1]),
            $method === 'GET' && $path === '/buscar-documento' => $this->lookup($request),
            $method === 'GET' && $path === '/catalogos/producto-sunat' => $this->sunatProducts($request),
            $method === 'GET' && $path === '/sunat/estado' => $this->ok(['disponible' => true, 'circuit' => 'closed', 'fallas' => 0, 'entorno' => 'beta']),
            $method === 'GET' && $path === '/suscripcion/uso' => $this->ok(['plan' => 'pro', 'documentos_emitidos' => 12, 'limite_documentos' => 600]),
            $method === 'GET' && preg_match('#^/guias-remision/(\d+)/estado$#', $path, $m) === 1 => $this->showDocument($state, 'guias-remision', (int) $m[1]),
            $method === 'POST' && preg_match('#^/(facturas|boletas|notas-credito|notas-debito|guias-remision)$#', $path, $m) === 1 => $this->createDocument($state, $m[1], $body),
            $method === 'GET' && preg_match('#^/(facturas|boletas|notas-credito|notas-debito)/(\d+)$#', $path, $m) === 1 => $this->showDocument($state, $m[1], (int) $m[2]),
            $method === 'PUT' && preg_match('#^/(facturas|boletas|notas-credito|notas-debito)/(\d+)$#', $path, $m) === 1 => $this->updateDocument($state, (int) $m[2], $body),
            $method === 'DELETE' && preg_match('#^/boletas/(\d+)$#', $path, $m) === 1 => $this->deleteDocument($state, (int) $m[1]),
            $method === 'POST' && preg_match('#^/(facturas|boletas|notas-credito|notas-debito)/(\d+)/enviar$#', $path, $m) === 1 => $this->sendDocument($state, $m[1], (int) $m[2]),
            $method === 'GET' && preg_match('#^/(facturas|boletas|notas-credito|notas-debito|guias-remision)/(\d+)/(xml|cdr|pdf)$#', $path, $m) === 1 => $this->documentFile($state, $m[1], (int) $m[2], $m[3]),
            $method === 'POST' && preg_match('#^/(anulaciones|resumenes)$#', $path, $m) === 1 => $this->createBatch($state, $m[1], $body),
            $method === 'GET' && preg_match('#^/(anulaciones|resumenes)/(\d+)(/estado)?$#', $path, $m) === 1 => $this->batchStatus($state, (int) $m[2]),
            $method === 'POST' && preg_match('#^/(anulaciones|resumenes)/(\d+)/enviar$#', $path, $m) === 1 => $this->sendBatch($state, (int) $m[2]),
            $method === 'GET' && preg_match('#^/(anulaciones|resumenes)/(\d+)/(xml|cdr)$#', $path, $m) === 1 => $this->documentFile(['documentos' => [(int) $m[2] => ['serie' => strtoupper(substr($m[1], 0, 2)), 'correlativo' => $m[2]]]], $m[1], (int) $m[2], $m[3]),
            $method === 'GET' && $path === '/consultar-cpe' => $this->consultCpe($state, $request),
            $method === 'GET' && preg_match('#^/reportes/([a-z-]+)$#', $path, $m) === 1 => $this->report($state, $m[1], $request),
            $method === 'GET' && $path === '/comprobantes/exportar-zip' => $this->exportZip($state, $request),
            $method === 'POST' && $path === '/consultar-cdr' => $this->consultCdr($state, $body),
            default => $this->error("Ruta no disponible en el simulador: {$method} {$path}", 404),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function state(): array
    {
        /** @var array<string, mixed> */
        return Cache::rememberForever(self::STATE_KEY, fn () => [
            'api_key' => 'sim-key',
            'api_secret' => 'sim-secret',
            'next_id' => 3,
            'empresa' => [
                'ruc' => '20131312955',
                'razon_social' => 'EMPRESA DEMOSTRACIÓN S.A.C.',
                'nombre_comercial' => 'Demo Store',
                'direccion' => 'AV. PRINCIPAL 123',
                'ubigeo' => '150101',
                'departamento' => 'LIMA',
                'provincia' => 'LIMA',
                'distrito' => 'LIMA',
                'telefonos' => ['+51 999 888 777'],
                'emails' => ['contacto@demo.pe'],
                'tax_regime' => 'general',
                'tasa_igv_vigente' => 18,
                'entorno' => 'beta',
                'plan' => ['slug' => 'pro', 'nombre' => 'Profesional'],
                'certificado' => ['cargado' => true],
            ],
            'sucursales' => [
                1 => ['id' => 1, 'nombre' => 'Principal', 'cod_local' => '0000', 'direccion' => 'AV. PRINCIPAL 123, LIMA', 'ubigeo' => '150101', 'es_principal' => true, 'telefono' => null, 'email' => null],
                2 => ['id' => 2, 'nombre' => 'Sucursal Norte', 'cod_local' => '0001', 'direccion' => 'AV. ARGENTINA 1234, LIMA', 'ubigeo' => '150101', 'es_principal' => false, 'telefono' => null, 'email' => null],
            ],
            'series' => [
                1 => ['id' => 1, 'tipo' => 'factura', 'serie' => 'F001', 'sucursal_id' => 1, 'correlativo' => 125, 'is_active' => true],
                2 => ['id' => 2, 'tipo' => 'boleta', 'serie' => 'B001', 'sucursal_id' => 1, 'correlativo' => 870, 'is_active' => true],
            ],
        ]);
    }

    /**
     * Comprobantes simulados. SUNAT «acepta» en la primera consulta posterior
     * al envío; un cliente cuyo nombre contiene «RECHAZ» provoca un rechazo.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $body
     */
    private function createDocument(array $state, string $resource, array $body): PromiseInterface
    {
        $type = match ($resource) {
            'facturas' => 'factura',
            'boletas' => 'boleta',
            'notas-credito' => 'nota_credito',
            'guias-remision' => 'guia_remision',
            default => 'nota_debito',
        };
        $customer = is_array($body['cliente'] ?? null) ? $body['cliente'] : (is_array($body['destinatario'] ?? null) ? $body['destinatario'] : []);
        $items = is_array($body['items'] ?? null) ? $body['items'] : [];
        $errors = [];

        $series = null;
        foreach (is_array($state['series']) ? $state['series'] : [] as $candidate) {
            if (is_array($candidate) && $candidate['serie'] === ($body['serie'] ?? null) && $candidate['tipo'] === $type) {
                $series = $candidate;
            }
        }

        if ($series === null) {
            $errors['serie'] = ["La serie {$this->text($body['serie'] ?? '')} no existe para {$type}."];
        }

        if ($items === []) {
            $errors['items'] = ['Debe enviar al menos un ítem.'];
        }

        if (($customer['num_doc'] ?? '') === '') {
            $errors['cliente.num_doc'] = ['El documento del cliente es obligatorio.'];
        }

        if (str_starts_with($type, 'nota_')) {
            foreach (['doc_afectado_tipo', 'doc_afectado_serie', 'doc_afectado_correlativo', 'cod_motivo', 'des_motivo'] as $field) {
                if (($body[$field] ?? '') === '') {
                    $errors[$field] = ["El campo {$field} es obligatorio en las notas."];
                }
            }
        }

        if ($type === 'factura' && ($customer['tipo_doc'] ?? null) !== '6') {
            $errors['cliente.tipo_doc'] = ['La factura requiere un cliente con RUC (tipo_doc 6).'];
        }

        if ($errors !== []) {
            return $this->error('Los datos enviados no son válidos.', 422, $errors);
        }

        $state['series'][$series['id']]['correlativo']++;
        $number = $state['series'][$series['id']]['correlativo'];
        $id = $state['next_id']++;
        $total = array_reduce($items, fn (float $c, mixed $i) => $c + (is_array($i) ? (float) ($i['cantidad'] ?? 0) * (float) ($i['precio_unitario'] ?? 0) : 0), 0.0);
        $manual = ($body['enviar_automatico'] ?? true) === false || ($body['solo_registro'] ?? false) === true;

        $state['documentos'][$id] = [
            'id' => $id,
            'tipo' => $type,
            'serie' => $series['serie'],
            'correlativo' => $number,
            'fecha_emision' => $body['fecha_emision'] ?? now()->toDateString(),
            'cliente' => $customer,
            'mto_imp_venta' => round($total, 2),
            'sunat_status' => $manual ? 'pendiente' : 'enviado',
            'sunat_codigo' => null,
            'sunat_mensaje' => null,
        ];
        $this->save($state);

        return $this->ok($state['documentos'][$id], message: ucfirst(str_replace('_', ' de ', $type)).' registrada', status: 201);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function showDocument(array $state, string $resource, int $id): PromiseInterface
    {
        $document = $state['documentos'][$id] ?? null;

        if ($document === null) {
            return $this->error('Comprobante no encontrado.', 404);
        }

        if ($document['sunat_status'] === 'enviado') {
            $rejected = str_contains(mb_strtoupper($this->text($document['cliente']['razon_social'] ?? '')), 'RECHAZ');
            $label = sprintf('%s-%d', $document['serie'], $document['correlativo']);
            $document['sunat_status'] = $rejected ? 'rechazado' : 'aceptado';
            $document['sunat_codigo'] = $rejected ? '2017' : '0';
            $document['sunat_mensaje'] = $rejected
                ? 'El número de documento de identidad del receptor debe ser RUC (simulado)'
                : 'La '.str_replace('_', ' de ', $this->text($document['tipo'])).' numero '.$label.', ha sido aceptada';
            $state['documentos'][$id] = $document;
            $this->save($state);
        }

        return $this->ok($document);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function sendDocument(array $state, string $resource, int $id): PromiseInterface
    {
        if (! isset($state['documentos'][$id])) {
            return $this->error('Comprobante no encontrado.', 404);
        }

        if ($state['documentos'][$id]['sunat_status'] !== 'pendiente') {
            return $this->error('El comprobante ya fue enviado a SUNAT.', 409);
        }

        $state['documentos'][$id]['sunat_status'] = 'enviado';
        $this->save($state);

        return $this->ok($state['documentos'][$id], message: 'Enviado a SUNAT');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function documentFile(array $state, string $resource, int $id, string $kind): PromiseInterface
    {
        $document = $state['documentos'][$id] ?? null;

        if ($document === null) {
            return $this->error('Comprobante no encontrado.', 404);
        }

        $label = $document['serie'].'-'.$document['correlativo'];

        return match ($kind) {
            'xml' => Http::response("<?xml version=\"1.0\"?><Invoice><ID>{$label}</ID></Invoice>", 200, ['Content-Type' => 'application/xml']),
            'cdr' => Http::response("PK\x03\x04 CDR simulado {$label}", 200, ['Content-Type' => 'application/zip']),
            default => Http::response("%PDF-1.4\n% Comprobante simulado {$label}\n", 200, ['Content-Type' => 'application/pdf']),
        };
    }

    /**
     * Baja (RA) o resumen (RC). El resumen de envío toma las boletas
     * pendientes de la fecha (#135); el de anulación, los `anular[].id` (#136).
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $body
     */
    private function createBatch(array $state, string $resource, array $body): PromiseInterface
    {
        $documents = is_array($state['documentos'] ?? null) ? $state['documentos'] : [];
        $items = [];

        if ($resource === 'anulaciones') {
            foreach (is_array($body['detalles'] ?? null) ? $body['detalles'] : [] as $row) {
                $found = collect($documents)->first(fn ($d) => is_array($d) && is_array($row)
                    && $d['serie'] === ($row['serie'] ?? null) && (string) $d['correlativo'] === (string) ($row['correlativo'] ?? ''));
                if (! is_array($found) || $found['sunat_status'] !== 'aceptado') {
                    return $this->error('Solo se dan de baja comprobantes aceptados.', 422, ['detalles' => ['Comprobante no encontrado o no aceptado.']]);
                }
                $items[] = $found['id'];
            }
        } elseif (isset($body['anular']) && is_array($body['anular'])) {
            foreach ($body['anular'] as $row) {
                $id = is_array($row) ? (int) ($row['id'] ?? 0) : 0;
                if (($documents[$id]['sunat_status'] ?? null) !== 'aceptado') {
                    return $this->error('Solo se anulan boletas aceptadas.', 422, ['anular' => ["La boleta {$id} no está aceptada."]]);
                }
                $items[] = $id;
            }
        } else {
            foreach ($documents as $d) {
                if (is_array($d) && $d['tipo'] === 'boleta' && $d['sunat_status'] === 'pendiente' && $d['fecha_emision'] === ($body['fecha_resumen'] ?? null)) {
                    $items[] = $d['id'];
                }
            }
            if ($items === []) {
                return $this->error('No hay boletas pendientes para esa fecha.', 422, ['fecha_resumen' => ['Sin boletas pendientes.']]);
            }
        }

        if ($items === []) {
            return $this->error('Debe indicar al menos un comprobante.', 422);
        }

        $id = $state['next_id']++;
        $state['lotes'][$id] = [
            'id' => $id,
            'tipo' => $resource === 'anulaciones' ? 'baja' : (isset($body['anular']) ? 'resumen_anulacion' : 'resumen'),
            'ticket' => (string) (1700000000000 + $id),
            'sunat_status' => ($body['enviar_automatico'] ?? true) === false ? 'pendiente' : 'enviado',
            'documentos' => $items,
        ];
        $this->save($state);

        return $this->ok($this->batchView($state, $id), message: 'Registrado', status: 201);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function batchStatus(array $state, int $id): PromiseInterface
    {
        $batch = $state['lotes'][$id] ?? null;

        if (! is_array($batch)) {
            return $this->error('Lote no encontrado.', 404);
        }

        if ($batch['sunat_status'] === 'enviado') {
            $state['lotes'][$id]['sunat_status'] = 'aceptado';
            foreach ($batch['documentos'] as $documentId) {
                $state['documentos'][$documentId]['sunat_status'] = $batch['tipo'] === 'resumen' ? 'aceptado' : 'anulado';
            }
            $this->save($state);
        }

        return $this->ok($this->batchView($state, $id));
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function sendBatch(array $state, int $id): PromiseInterface
    {
        if (($state['lotes'][$id]['sunat_status'] ?? null) !== 'pendiente') {
            return $this->error('El lote no está pendiente.', 409);
        }

        $state['lotes'][$id]['sunat_status'] = 'enviado';
        $this->save($state);

        return $this->ok($this->batchView($state, $id), message: 'Enviado a SUNAT');
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function batchView(array $state, int $id): array
    {
        $batch = $state['lotes'][$id];
        $accepted = $batch['sunat_status'] === 'aceptado';

        return [
            'id' => $id,
            'ticket' => $batch['ticket'],
            'sunat_status' => $batch['sunat_status'],
            'sunat_codigo' => $accepted ? '0' : null,
            'sunat_mensaje' => $accepted ? 'El Resumen/Comunicación ha sido aceptado (simulado)' : null,
            'boletas' => array_map(fn (int $documentId) => [
                'id' => $documentId,
                'serie' => $state['documentos'][$documentId]['serie'] ?? null,
                'correlativo' => $state['documentos'][$documentId]['correlativo'] ?? null,
                'estado' => $state['documentos'][$documentId]['sunat_status'] ?? null,
            ], $batch['documentos']),
        ];
    }

    /**
     * Corrección (#75, #96, #118, #131): solo si no fue aceptado; reenvía.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $body
     */
    private function updateDocument(array $state, int $id, array $body): PromiseInterface
    {
        $document = $state['documentos'][$id] ?? null;

        if (! is_array($document)) {
            return $this->error('Comprobante no encontrado.', 404);
        }

        if (in_array($document['sunat_status'], ['aceptado', 'anulado'], true)) {
            return $this->error('Solo se corrigen comprobantes no aceptados.', 409);
        }

        if (isset($body['cliente']) && is_array($body['cliente'])) {
            $document['cliente'] = $body['cliente'];
        }

        $document['sunat_status'] = 'enviado';
        $document['sunat_codigo'] = null;
        $document['sunat_mensaje'] = null;
        $state['documentos'][$id] = $document;
        $this->save($state);

        return $this->ok($document, message: 'Comprobante corregido y reenviado');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function deleteDocument(array $state, int $id): PromiseInterface
    {
        $document = $state['documentos'][$id] ?? null;

        if (! is_array($document)) {
            return $this->error('Comprobante no encontrado.', 404);
        }

        if ($document['sunat_status'] === 'aceptado') {
            return $this->error('No se puede eliminar una boleta aceptada.', 409);
        }

        unset($state['documentos'][$id]);
        $this->save($state);

        return $this->ok(null, message: 'Boleta eliminada');
    }

    /**
     * consultar-cpe (#200): códigos de SUNAT 0 no existe, 1 aceptado, 2 anulado.
     *
     * @param  array<string, mixed>  $state
     */
    private function consultCpe(array $state, Request $request): PromiseInterface
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $found = collect(is_array($state['documentos'] ?? null) ? $state['documentos'] : [])
            ->first(fn ($d) => is_array($d) && $d['serie'] === ($query['serie'] ?? null) && (string) $d['correlativo'] === $this->text($query['correlativo'] ?? ''));
        $status = is_array($found) ? ($found['sunat_status'] ?? '') : '';
        $code = match ($status) {
            'aceptado' => '1',
            'anulado' => '2',
            default => '0',
        };

        return $this->ok([
            'estado_cp' => $code,
            'estado_cp_descripcion' => ['0' => 'NO EXISTE', '1' => 'ACEPTADO', '2' => 'ANULADO'][$code],
            'estado_ruc' => '00',
            'condicion_domicilio' => '00',
        ]);
    }

    /**
     * consultar-cdr (#204): devuelve el ZIP del CDR si el comprobante existe.
     *
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $body
     */
    private function consultCdr(array $state, array $body): PromiseInterface
    {
        $found = collect(is_array($state['documentos'] ?? null) ? $state['documentos'] : [])
            ->first(fn ($d) => is_array($d) && $d['serie'] === ($body['serie'] ?? null) && (string) $d['correlativo'] === (string) ($body['correlativo'] ?? ''));

        if (! is_array($found) || ! in_array($found['sunat_status'] ?? null, ['aceptado', 'rechazado', 'anulado'], true)) {
            return $this->error('SUNAT no tiene un CDR para ese comprobante.', 404);
        }

        return Http::response("PK\x03\x04 CDR archivado {$found['serie']}-{$found['correlativo']}", 200, ['Content-Type' => 'application/zip']);
    }

    /**
     * Reportes de la API (#217–#225). La colección no muestra respuestas: el
     * simulador devuelve una forma plausible, solo para probar la interfaz.
     *
     * @param  array<string, mixed>  $state
     */
    private function report(array $state, string $name, Request $request): PromiseInterface
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $from = $this->text($query['fecha_desde'] ?? '');
        $to = $this->text($query['fecha_hasta'] ?? '');

        if ($from === '' || $to === '') {
            return $this->error('Los filtros fecha_desde y fecha_hasta son obligatorios.', 422, ['fecha_desde' => ['Obligatorio.']]);
        }

        $codes = ['factura' => '01', 'boleta' => '03', 'nota_credito' => '07', 'nota_debito' => '08'];
        $types = is_array($query['tipos'] ?? null) ? $query['tipos'] : array_values($codes);
        $documents = collect(is_array($state['documentos'] ?? null) ? $state['documentos'] : [])
            ->filter(fn ($d) => is_array($d) && isset($codes[$d['tipo'] ?? '']) && in_array($codes[$d['tipo']], $types, true)
                && ($d['fecha_emision'] ?? '') >= $from && ($d['fecha_emision'] ?? '') <= $to
                && (! isset($query['estado_sunat']) || ($d['sunat_status'] ?? '') === $query['estado_sunat']))
            ->values();

        $format = $this->text($query['formato'] ?? 'json');
        if ($name === 'registro-ventas' && in_array($format, ['excel', 'pdf'], true)) {
            return Http::response($format === 'pdf' ? "%PDF-1.4 registro simulado\n" : "PK\x03\x04 registro simulado", 200, [
                'Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        }

        $rows = $documents->map(fn (array $d) => [
            'tipo_doc' => $codes[$d['tipo']],
            'serie' => $d['serie'],
            'correlativo' => $d['correlativo'],
            'fecha_emision' => $d['fecha_emision'],
            'cliente' => is_array($d['cliente'] ?? null) ? ($d['cliente']['razon_social'] ?? '') : '',
            'mto_imp_venta' => $d['mto_imp_venta'] ?? 0,
            'estado_sunat' => $d['sunat_status'] ?? '',
        ])->all();
        $total = round((float) $documents->sum('mto_imp_venta'), 2);

        return match ($name) {
            'registro-ventas', 'notas', 'documentos-internos', 'por-cliente' => $this->ok($name === 'notas'
                ? array_values(array_filter($rows, fn ($r) => in_array($r['tipo_doc'], ['07', '08'], true)))
                : ($name === 'documentos-internos' ? [] : $rows), ['total' => count($rows), 'simulado' => true]),
            'ventas-consolidado' => $this->ok(['moneda' => 'PEN', 'cantidad' => count($rows), 'total' => $total, 'por_tipo' => $documents->groupBy(fn ($d) => $codes[$d['tipo']])->map(fn ($g) => round((float) $g->sum('mto_imp_venta'), 2))->all()]),
            'cobranzas' => $this->ok(['vencidos' => [], 'proximos_a_vencer' => [], 'al_dia' => []]),
            'por-sucursal' => $this->ok([['sucursal' => 'Principal', 'cantidad' => count($rows), 'total' => $total]]),
            default => $this->error("Reporte no disponible: {$name}", 404),
        };
    }

    /**
     * Exportación ZIP (#205).
     *
     * @param  array<string, mixed>  $state
     */
    private function exportZip(array $state, Request $request): PromiseInterface
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        if (empty($query['fecha_desde']) || empty($query['fecha_hasta'])) {
            return $this->error('Los filtros fecha_desde y fecha_hasta son obligatorios.', 422, ['fecha_desde' => ['Obligatorio.']]);
        }

        return Http::response("PK\x03\x04 paquete simulado {$this->text($query['fecha_desde'])} {$this->text($query['fecha_hasta'])}", 200, ['Content-Type' => 'application/zip']);
    }

    private function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function save(array $state): void
    {
        Cache::forever(self::STATE_KEY, $state);
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $body
     */
    private function updateCompany(array $state, array $body): PromiseInterface
    {
        $allowed = ['razon_social', 'nombre_comercial', 'direccion', 'ubigeo', 'departamento', 'provincia',
            'distrito', 'telefonos', 'emails', 'tax_regime', 'nrus_categoria', 'igv_rate_override', 'entorno',
            'mensaje_agradecimiento'];
        // Las credenciales GRE no se guardan ni se devuelven.
        if (isset($body['client_id'], $body['client_secret'])) {
            $state['empresa']['gre_configurado'] = true;
        }
        $state['empresa'] = array_merge($state['empresa'], array_intersect_key($body, array_flip($allowed)));

        if (isset($body['tax_regime'])) {
            $state['empresa']['tasa_igv_vigente'] = $body['tax_regime'] === 'rus' ? 0 : 18;
        }

        if (isset($body['igv_rate_override']) && is_numeric($body['igv_rate_override'])) {
            $state['empresa']['tasa_igv_vigente'] = (float) $body['igv_rate_override'];
        } elseif (array_key_exists('igv_rate_override', $body)) {
            $state['empresa']['tasa_igv_vigente'] = ($state['empresa']['tax_regime'] ?? 'general') === 'rus' ? 0 : 18;
        }

        $this->save($state);

        return $this->ok($state['empresa'], message: 'Empresa actualizada');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function uploadCertificate(array $state): PromiseInterface
    {
        $state['empresa']['certificado'] = ['cargado' => true, 'actualizado' => now()->toIso8601String()];
        $this->save($state);

        return $this->ok(['certificado' => $state['empresa']['certificado']], message: 'Certificado actualizado');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function regenerate(array $state): PromiseInterface
    {
        $state['api_key'] = 'sim-key-'.Str::lower(Str::random(6));
        $state['api_secret'] = 'sim-secret-'.Str::random(24);
        $this->save($state);

        return $this->ok(['api_key' => $state['api_key'], 'api_secret' => $state['api_secret']], message: 'Credenciales regeneradas');
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $body
     */
    private function createBranch(array $state, array $body): PromiseInterface
    {
        foreach ($state['sucursales'] as $branch) {
            if ($branch['cod_local'] === ($body['cod_local'] ?? null)) {
                return $this->error('El código de local ya existe.', 422, ['cod_local' => ['El cod_local ya está registrado.']]);
            }
        }

        $id = $state['next_id']++;
        $state['sucursales'][$id] = ['id' => $id] + array_intersect_key($body, array_flip(['nombre', 'cod_local', 'direccion', 'ubigeo', 'es_principal', 'telefono', 'email']));
        $this->save($state);

        return $this->ok($state['sucursales'][$id], message: 'Sucursal creada', status: 201);
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $body
     */
    private function updateBranch(array $state, int $id, array $body): PromiseInterface
    {
        if (! isset($state['sucursales'][$id])) {
            return $this->error('Sucursal no encontrada.', 404);
        }

        $state['sucursales'][$id] = array_merge($state['sucursales'][$id], array_intersect_key($body, array_flip(['nombre', 'direccion', 'ubigeo', 'telefono', 'email', 'es_principal'])));
        $this->save($state);

        return $this->ok($state['sucursales'][$id], message: 'Sucursal actualizada');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function deleteBranch(array $state, int $id): PromiseInterface
    {
        foreach ($state['series'] as $series) {
            if ($series['sucursal_id'] === $id) {
                return $this->error('No se puede eliminar una sucursal con series o comprobantes asociados.', 422);
            }
        }

        unset($state['sucursales'][$id]);
        $this->save($state);

        return $this->ok(null, message: 'Sucursal eliminada');
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $body
     */
    private function createSeries(array $state, array $body): PromiseInterface
    {
        foreach ((array) ($body['series'] ?? []) as $item) {
            foreach ($state['series'] as $existing) {
                if ($existing['serie'] === ($item['serie'] ?? null) && $existing['tipo'] === ($item['tipo'] ?? null)) {
                    return $this->error("La serie {$existing['serie']} ya existe.", 422, ['series' => ['Serie duplicada.']]);
                }
            }

            $id = $state['next_id']++;
            $state['series'][$id] = [
                'id' => $id,
                'tipo' => $item['tipo'] ?? '',
                'serie' => $item['serie'] ?? '',
                'sucursal_id' => (int) ($item['sucursal_id'] ?? 0),
                'correlativo' => (int) ($item['correlativo_inicial'] ?? 0),
                'is_active' => true,
            ];
        }

        $this->save($state);

        return $this->ok(array_values($state['series']), message: 'Series creadas', status: 201);
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $body
     */
    private function updateSeries(array $state, int $id, array $body): PromiseInterface
    {
        if (! isset($state['series'][$id])) {
            return $this->error('Serie no encontrada.', 404);
        }

        $state['series'][$id]['is_active'] = (bool) ($body['is_active'] ?? true);
        $this->save($state);

        return $this->ok($state['series'][$id], message: 'Serie actualizada');
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function deleteSeries(array $state, int $id): PromiseInterface
    {
        if (($state['series'][$id]['correlativo'] ?? 0) > 0) {
            return $this->error('No se puede eliminar una serie con comprobantes emitidos.', 422);
        }

        unset($state['series'][$id]);
        $this->save($state);

        return $this->ok(null, message: 'Serie eliminada');
    }

    /**
     * Padrón ficticio. Cualquier DNI que termine en 0 se da por no encontrado.
     */
    private function lookup(Request $request): PromiseInterface
    {
        $type = $this->queryParam($request, 'tipo');
        $number = $this->queryParam($request, 'numero');

        $known = [
            '20131312955' => ['razon_social' => 'SUPERINTENDENCIA NACIONAL DE ADUANAS Y DE ADMINISTRACION TRIBUTARIA - SUNAT', 'direccion' => 'AV. GARCILASO DE LA VEGA NRO. 1472, LIMA', 'ubigeo' => '150101', 'estado' => 'ACTIVO', 'condicion' => 'HABIDO'],
            '20100070970' => ['razon_social' => 'DISTRIBUIDORA DEMO DEL PERU S.A.C.', 'nombre_comercial' => 'DEMO DISTRIBUCIONES', 'direccion' => 'AV. INDUSTRIAL 456, ATE', 'ubigeo' => '150103', 'estado' => 'ACTIVO', 'condicion' => 'HABIDO'],
            '20601234567' => ['razon_social' => 'EMPRESA DADA DE BAJA S.A.C.', 'direccion' => 'JR. ANTIGUO 1, LIMA', 'estado' => 'BAJA DE OFICIO', 'condicion' => 'NO HABIDO'],
        ];

        if ($type === '6' && array_key_exists($number, $known)) {
            return $this->ok(['tipo_documento' => '6', 'numero_documento' => $number] + $known[$number]);
        }

        if ($type === '1' && preg_match('/^\d{7}[1-9]$/', $number) === 1) {
            return $this->ok([
                'tipo_documento' => '1',
                'numero_documento' => $number,
                'nombres' => 'JUAN CARLOS',
                'apellido_paterno' => 'PEREZ',
                'apellido_materno' => 'GARCIA',
            ]);
        }

        return $this->error('No se encontró el documento.', 404);
    }

    private function queryParam(Request $request, string $key): string
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $value = $query[$key] ?? '';

        return is_string($value) ? $value : '';
    }

    private function sunatProducts(Request $request): PromiseInterface
    {
        $term = mb_strtolower($this->queryParam($request, 'q'));

        $catalog = [
            ['codigo' => '43211508', 'descripcion' => 'Computadores personales'],
            ['codigo' => '43211503', 'descripcion' => 'Computadores portátiles'],
            ['codigo' => '43211708', 'descripcion' => 'Mouse o bola de seguimiento'],
            ['codigo' => '53101602', 'descripcion' => 'Camisas para hombre'],
            ['codigo' => '53102001', 'descripcion' => 'Vestidos'],
            ['codigo' => '78181500', 'descripcion' => 'Servicios de mantenimiento y reparación de vehículos'],
            ['codigo' => '50202301', 'descripcion' => 'Agua potable'],
            ['codigo' => '10101500', 'descripcion' => 'Animales vivos de granja'],
            ['codigo' => '24111503', 'descripcion' => 'Bolsas plásticas'],
        ];

        $matches = array_values(array_filter($catalog, fn (array $item) => $term === ''
            || str_contains(mb_strtolower($item['descripcion']), $term)
            || str_starts_with($item['codigo'], $term)));

        return $this->ok($matches);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function ok(mixed $data, array $meta = [], string $message = 'OK', int $status = 200): PromiseInterface
    {
        return $this->json(array_filter([
            'estado' => 'exito',
            'mensaje' => $message,
            'datos' => $data,
            'meta' => $meta === [] ? null : $meta,
        ], fn ($value) => $value !== null), $status);
    }

    /**
     * @param  array<string, mixed>  $errors
     */
    private function error(string $message, int $status, array $errors = []): PromiseInterface
    {
        return $this->json(array_filter([
            'estado' => 'error',
            'mensaje' => $message,
            'errores' => $errors === [] ? null : $errors,
        ], fn ($value) => $value !== null), $status);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function json(array $body, int $status = 200): PromiseInterface
    {
        return Http::response($body, $status);
    }
}
