<?php

namespace App\Http\Controllers\Customers;

use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Services\DocumentLookupService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Consulta DNI/RUC (JSON) para el formulario de clientes y, más adelante,
 * el alta rápida del POS. Limitada por usuario para no agotar el cupo de
 * la API.
 */
class DocumentLookupController extends Controller
{
    public function __invoke(Request $request, CompanyContext $context, DocumentLookupService $lookup): JsonResponse
    {
        abort_unless($request->user()?->can('customers.manage'), 403);

        $request->validate([
            'document_type' => ['required', Rule::in([IdentityDocumentType::Dni->value, IdentityDocumentType::Ruc->value])],
            'document_number' => ['required', 'string', 'max:15'],
        ]);

        /** @var User $user */
        $user = $request->user();

        return response()->json($lookup->lookup(
            $context->companyOrFail(),
            $user,
            IdentityDocumentType::from($request->string('document_type')->toString()),
            preg_replace('/\D/', '', $request->string('document_number')->toString()) ?? '',
        ));
    }
}
