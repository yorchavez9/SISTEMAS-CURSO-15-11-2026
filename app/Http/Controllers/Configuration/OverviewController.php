<?php

namespace App\Http\Controllers\Configuration;

use App\Domain\Company\Services\CompanyReadinessService;
use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

/** Configuración › Resumen: checklist «lista para facturar». */
class OverviewController extends Controller
{
    public function __invoke(CompanyContext $context, CompanyReadinessService $readiness): Response
    {
        return Inertia::render('configuration/index', [
            'steps' => $readiness->steps($context->companyOrFail()),
        ]);
    }
}
