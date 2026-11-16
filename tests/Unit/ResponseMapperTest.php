<?php

namespace Tests\Unit;

use App\Integrations\SunatApi\ApiResponse;
use App\Integrations\SunatApi\Mapping\ResponseMapper;
use PHPUnit\Framework\TestCase;

/**
 * ⚠️ Cubre los SUPUESTOS del mapeo. Al capturar respuestas reales en beta
 * (Fase 1), agregar casos con esos fixtures.
 */
class ResponseMapperTest extends TestCase
{
    public function test_maps_company_using_request_field_names(): void
    {
        $company = ResponseMapper::company([
            'ruc' => '20131312955',
            'razon_social' => 'EMPRESA S.A.C.',
            'telefonos' => ['999'],
            'tax_regime' => 'mype',
            'tasa_igv_vigente' => '18',
            'certificado' => ['cargado' => true],
        ]);

        $this->assertSame('20131312955', $company->ruc);
        $this->assertSame('EMPRESA S.A.C.', $company->businessName);
        $this->assertSame(['999'], $company->phones);
        $this->assertSame('mype', $company->taxRegime);
        $this->assertSame('18.00', $company->igvRate);
        $this->assertTrue($company->hasCertificate);
        $this->assertNull($company->fiscalAddress);
    }

    public function test_tolerates_a_wrapped_company(): void
    {
        $this->assertSame('20131312955', ResponseMapper::company(['empresa' => ['ruc' => '20131312955']])->ruc);
    }

    public function test_maps_branch_and_pads_cod_local(): void
    {
        $branch = ResponseMapper::branch(['id' => '7', 'cod_local' => 1, 'nombre' => 'Norte', 'direccion' => 'Av', 'es_principal' => 0]);

        $this->assertSame(7, $branch->apiId);
        $this->assertSame('0001', $branch->codLocal);
        $this->assertFalse($branch->isMain);
        $this->assertTrue($branch->isActive);
    }

    public function test_maps_series(): void
    {
        $series = ResponseMapper::series(['id' => 3, 'tipo' => 'boleta', 'serie' => 'b001', 'sucursal_id' => 2, 'correlativo' => '15', 'is_active' => false]);

        $this->assertSame('B001', $series->series);
        $this->assertSame(15, $series->lastNumber);
        $this->assertSame(2, $series->branchApiId);
        $this->assertFalse($series->isActive);
    }

    public function test_response_list_accepts_plain_and_paginated_data(): void
    {
        $plain = ApiResponse::fromJson(200, ['estado' => 'exito', 'datos' => [['id' => 1]]]);
        $paginated = ApiResponse::fromJson(200, ['estado' => 'exito', 'datos' => ['data' => [['id' => 2]], 'total' => 1]]);
        $error = ApiResponse::fromJson(401, ['estado' => 'error', 'mensaje' => 'Credenciales de API inválidas.']);

        $this->assertSame([['id' => 1]], $plain->list());
        $this->assertSame([['id' => 2]], $paginated->list());
        $this->assertFalse($error->ok);
        $this->assertSame('Credenciales de API inválidas.', $error->message);
    }
}
