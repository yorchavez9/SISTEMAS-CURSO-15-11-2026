<?php

namespace App\Domain\Reports\Fiscal;

/**
 * Reportes que genera la API (colección: carpeta «16. Reportes» y #205).
 * Solo se usan las rutas y parámetros documentados; los formatos de archivo
 * son los que la colección declara (`formato = excel | pdf | json` solo en
 * el Registro de Ventas).
 *
 * @phpstan-type Definition array{title: string, description: string, path: string, files: array<string, string>, json: bool, extra: list<string>}
 */
final class FiscalReportCatalog
{
    /**
     * @return array<string, Definition>
     */
    public static function all(): array
    {
        return [
            'registro-ventas' => [
                'title' => 'Registro de Ventas',
                'description' => 'Reporte oficial de ventas del periodo (#217). Filtra por tipo de comprobante y estado SUNAT; descargable en Excel o PDF.',
                'path' => '/reportes/registro-ventas',
                'files' => ['excel' => 'xlsx', 'pdf' => 'pdf'],
                'json' => true,
                'extra' => ['tipos', 'estado_sunat'],
            ],
            'ventas-consolidado' => [
                'title' => 'Ventas consolidado',
                'description' => 'Facturas, boletas y notas con totales por moneda (#218).',
                'path' => '/reportes/ventas-consolidado',
                'files' => [],
                'json' => true,
                'extra' => [],
            ],
            'notas' => [
                'title' => 'Notas de crédito y débito',
                'description' => 'Consolidado de notas del periodo (#219).',
                'path' => '/reportes/notas',
                'files' => [],
                'json' => true,
                'extra' => [],
            ],
            'cobranzas' => [
                'title' => 'Cobranzas',
                'description' => 'Documentos por cobrar: vencidos, próximos a vencer y al día (#220).',
                'path' => '/reportes/cobranzas',
                'files' => [],
                'json' => true,
                'extra' => [],
            ],
            'documentos-internos' => [
                'title' => 'Documentos internos',
                'description' => 'Cotizaciones y notas de venta registradas en la API (#221).',
                'path' => '/reportes/documentos-internos',
                'files' => [],
                'json' => true,
                'extra' => [],
            ],
            'por-cliente' => [
                'title' => 'Ventas de un cliente',
                'description' => 'Detalle de ventas de un cliente por su número de documento (#222).',
                'path' => '/reportes/por-cliente',
                'files' => [],
                'json' => true,
                'extra' => ['client_num_doc'],
            ],
            'por-sucursal' => [
                'title' => 'Ranking por sucursal',
                'description' => 'Comparativo de ventas por sucursal (#223).',
                'path' => '/reportes/por-sucursal',
                'files' => [],
                'json' => true,
                'extra' => [],
            ],
            'exportar-zip' => [
                'title' => 'Paquete contable (ZIP)',
                'description' => 'Comprobantes del periodo en un ZIP para el contador (#205).',
                'path' => '/comprobantes/exportar-zip',
                'files' => ['zip' => 'zip'],
                'json' => false,
                'extra' => ['documentos'],
            ],
        ];
    }

    /**
     * @return Definition|null
     */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** Tipos admitidos por `tipos[]` según la colección (#225). */
    public const TYPES = ['01' => 'Factura', '03' => 'Boleta', '07' => 'Nota de crédito', '08' => 'Nota de débito'];

    /** Valores de `estado_sunat` según la colección (#225). */
    public const SUNAT_STATUSES = ['pendiente' => 'Pendiente', 'enviado' => 'Enviado', 'aceptado' => 'Aceptado', 'rechazado' => 'Rechazado'];
}
