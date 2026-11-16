<?php

namespace App\Http\Controllers\Catalog;

use App\Domain\Company\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\SunatApiClientFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Buscador del catálogo 25 SUNAT para el combobox del producto
 * (GET /catalogos/producto-sunat?q=, #315). Resultados en caché 1 día: el
 * catálogo cambia muy poco.
 */
class SunatProductCodeController extends Controller
{
    public function __invoke(Request $request, CompanyContext $context, SunatApiClientFactory $factory): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']]);
        $term = mb_strtolower(trim($request->string('q')->toString()));
        $company = $context->companyOrFail();

        try {
            $results = Cache::remember(
                'sunat_product_codes:'.md5($term),
                now()->addDay(),
                fn () => $factory->lookupFor($company)->sunatProducts($term),
            );
        } catch (SunatApiException $e) {
            return response()->json(['message' => $e->getMessage(), 'results' => []], 422);
        }

        return response()->json(['results' => array_slice($results, 0, 30)]);
    }
}
