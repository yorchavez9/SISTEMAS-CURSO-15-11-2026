<?php

namespace App\Http\Controllers\Customers;

use App\Domain\Customers\Models\Customer;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Búsqueda rápida de clientes activos (JSON) para el selector del POS.
 * Un número de documento exacto tiene prioridad.
 */
class CustomerSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'max:60']]);

        $term = trim($request->string('q')->toString());
        $like = '%'.addcslashes($term, '%_\\').'%';

        $customers = Customer::query()
            ->where('is_active', true)
            ->where(fn (Builder $q) => $q
                ->where('document_number', $term)
                ->orWhere('document_number', 'like', $like)
                ->orWhere('name', 'like', $like)
                ->orWhere('trade_name', 'like', $like))
            ->orderByRaw('case when document_number = ? then 0 else 1 end', [$term])
            ->orderBy('name')
            ->limit(15)
            ->get();

        return response()->json(['results' => $customers->map(fn (Customer $c) => self::present($c))->values()]);
    }

    /**
     * @return array{id: int, name: string, document_type: string, document_label: string, document_number: string, price_list_id: int|null, is_final_consumer: bool}
     */
    public static function present(Customer $customer): array
    {
        return [
            'id' => $customer->id,
            'name' => $customer->name,
            'document_type' => $customer->document_type->value,
            'document_label' => $customer->document_type->shortLabel(),
            'document_number' => $customer->document_number,
            'price_list_id' => $customer->price_list_id,
            'is_final_consumer' => $customer->isFinalConsumer(),
        ];
    }
}
