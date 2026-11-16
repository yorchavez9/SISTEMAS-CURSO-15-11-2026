<?php

namespace App\Http\Controllers\Billing;

use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\ElectronicDocumentItem;
use App\Domain\Billing\Services\ElectronicDocumentService;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Facturación › Corregir un comprobante rechazado o con error (F20) y
 * eliminar boletas no aceptadas (#97).
 */
class CorrectionController extends Controller
{
    public function __construct(private readonly ElectronicDocumentService $documents) {}

    public function edit(Request $request, int $document): Response
    {
        abort_unless($request->user()?->can('billing.correct'), 403);
        $model = ElectronicDocument::query()->with('items')->findOrFail($document);

        return Inertia::render('billing/correct', [
            'document' => [
                'id' => $model->id,
                'number' => $model->fullNumber(),
                'type' => $model->document_type->value,
                'type_label' => $model->document_type->label(),
                'is_note' => $model->document_type->isNote(),
                'status' => $model->status->value,
                'status_label' => $model->status->label(),
                'in_api' => $model->api_id !== null,
                'error' => $model->sunat_description ?? $model->last_error,
                'sunat_code' => $model->sunat_code,
                'customer' => [
                    'doc_type' => $model->customer_doc_type,
                    'doc_number' => $model->customer_doc_number,
                    'name' => $model->customer_name,
                    'address' => $model->customer_address,
                ],
                'reason_description' => $model->reason_description,
                'items' => $model->items->map(fn (ElectronicDocumentItem $i) => [
                    'id' => $i->id,
                    'line' => $i->line_number,
                    'code' => $i->code,
                    'description' => $i->description,
                    'unit_code' => $i->unit_code,
                    'sunat_product_code' => $i->sunat_product_code,
                    'quantity' => $i->quantity,
                    'total' => $i->total,
                ]),
            ],
            'documentTypes' => IdentityDocumentType::options(),
            'correctable' => ($model->status === ElectronicStatus::Rejected && $model->api_id !== null)
                || ($model->status === ElectronicStatus::ValidationError && $model->api_id === null),
        ]);
    }

    public function update(Request $request, int $document): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.correct'), 403);
        $model = ElectronicDocument::query()->findOrFail($document);

        $data = $request->validate([
            'customer' => ['required', 'array'],
            'customer.doc_type' => ['required', 'string'],
            'customer.doc_number' => ['required', 'string', 'max:15'],
            'customer.name' => ['required', 'string', 'max:255'],
            'customer.address' => ['nullable', 'string', 'max:255'],
            'items' => ['array', 'max:300'],
            'items.*.id' => ['required', 'integer'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.unit_code' => ['required', 'string', 'max:5'],
            'items.*.code' => ['required', 'string', 'max:60'],
            'items.*.sunat_product_code' => ['nullable', 'string', 'max:20'],
            'reason_description' => ['nullable', 'string', 'max:250'],
        ], [], ['customer.name' => 'nombre o razón social', 'customer.doc_number' => 'número de documento']);

        /** @var array<string, mixed> $customer */
        $customer = $data['customer'];
        $changes = [
            'customer' => [
                'doc_type' => (string) $customer['doc_type'],
                'doc_number' => (string) $customer['doc_number'],
                'name' => (string) $customer['name'],
                'address' => isset($customer['address']) ? (string) $customer['address'] : null,
            ],
            'items' => array_values(array_map(fn (array $i) => [
                'id' => (int) $i['id'],
                'description' => (string) $i['description'],
                'unit_code' => mb_strtoupper((string) $i['unit_code']),
                'code' => (string) $i['code'],
                'sunat_product_code' => isset($i['sunat_product_code']) ? (string) $i['sunat_product_code'] : null,
            ], array_filter(is_array($data['items'] ?? null) ? $data['items'] : [], 'is_array'))),
        ];

        if (isset($data['reason_description'])) {
            $changes['reason_description'] = (string) $data['reason_description'];
        }

        $result = $this->documents->correct($model, $this->user($request), $changes);
        $this->toast("Corrección enviada: {$result->fullNumber()} quedó «{$result->status->label()}».", $result->status === ElectronicStatus::Rejected ? 'error' : 'success');

        return to_route('billing.show', $model->id);
    }

    public function destroy(Request $request, int $document): RedirectResponse
    {
        abort_unless($request->user()?->can('billing.void'), 403);
        $model = ElectronicDocument::query()->findOrFail($document);

        $this->documents->deleteReceipt($model, $this->user($request));
        $this->toast("Boleta {$model->fullNumber()} eliminada en la API. Ahora puedes anular la venta en el sistema.");

        return back();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
