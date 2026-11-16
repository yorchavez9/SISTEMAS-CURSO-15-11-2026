<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Sales\Models\Sale;
use App\Models\User;
use App\Rules\IdentityDocumentNumber;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Aplica en local las correcciones permitidas de un comprobante y devuelve
 * las secciones del payload que cambiaron. No toca importes.
 */
class DocumentCorrector
{
    public function __construct(
        private readonly DocumentLogger $logger,
        private readonly Preferences $preferences,
        private readonly CompanyContext $context,
    ) {}

    /**
     * @param  array{customer?: array{doc_type: string, doc_number: string, name: string, address: string|null}, items?: list<array{id: int, description: string, unit_code: string, code: string, sunat_product_code: string|null}>, reason_description?: string}  $changes
     * @return list<'cliente'|'items'|'des_motivo'>
     */
    public function apply(ElectronicDocument $document, User $user, array $changes): array
    {
        return DB::transaction(function () use ($document, $user, $changes): array {
            $document->load('items');
            $sections = [];
            $diff = [];

            if (isset($changes['customer'])) {
                $customer = $this->validateCustomer($document, $changes['customer']);
                $before = [$document->customer_doc_type, $document->customer_doc_number, $document->customer_name, $document->customer_address];
                $after = [$customer['doc_type'], $customer['doc_number'], $customer['name'], $customer['address']];

                if ($before !== $after) {
                    $document->forceFill([
                        'customer_doc_type' => $customer['doc_type'],
                        'customer_doc_number' => $customer['doc_number'],
                        'customer_name' => $customer['name'],
                        'customer_address' => $customer['address'],
                    ]);
                    $sections[] = 'cliente';
                    $diff['cliente'] = ['antes' => $before, 'despues' => $after];
                    $this->syncCustomerMaster($document, $customer);
                }
            }

            if (isset($changes['items'])) {
                foreach ($changes['items'] as $index => $line) {
                    $item = $document->items->firstWhere('id', $line['id'])
                        ?? throw ValidationException::withMessages(["items.{$index}" => 'El ítem no pertenece al comprobante.']);
                    $data = Validator::make($line, [
                        'description' => ['required', 'string', 'max:500'],
                        'unit_code' => ['required', 'string', 'max:5', 'regex:/^[A-Z0-9]{1,5}$/'],
                        'code' => ['required', 'string', 'max:60'],
                        'sunat_product_code' => ['nullable', 'string', 'max:20'],
                    ], [], ['description' => 'descripción', 'unit_code' => 'unidad', 'code' => 'código'])->validate();

                    $new = [
                        'description' => trim((string) $data['description']),
                        'unit_code' => (string) $data['unit_code'],
                        'code' => trim((string) $data['code']),
                        'sunat_product_code' => filled($data['sunat_product_code'] ?? null) ? (string) $data['sunat_product_code'] : null,
                    ];
                    $old = array_intersect_key($item->only(['description', 'unit_code', 'code', 'sunat_product_code']), $new);

                    if ($old != $new) {
                        $item->update($new);
                        $diff['items'][$item->line_number] = ['antes' => $old, 'despues' => $new];
                    }
                }

                if (isset($diff['items'])) {
                    $sections[] = 'items';
                }
            }

            if (isset($changes['reason_description']) && $document->document_type->isNote()) {
                $reason = mb_substr(trim($changes['reason_description']), 0, 250);

                if ($reason === '') {
                    throw ValidationException::withMessages(['reason_description' => 'Indica el sustento de la nota.']);
                }

                if ($reason !== $document->reason_description) {
                    $diff['des_motivo'] = ['antes' => $document->reason_description, 'despues' => $reason];
                    $document->reason_description = $reason;
                    $sections[] = 'des_motivo';
                }
            }

            if ($sections !== []) {
                $document->revision++;
                $document->save();
                $this->logger->log($document, 'corregido', "Corrección (revisión {$document->revision}): ".implode(', ', $sections).'.', 'warning', $diff, $user);
            }

            return $sections;
        });
    }

    /**
     * @param  array{doc_type: string, doc_number: string, name: string, address: string|null}  $input
     * @return array{doc_type: string, doc_number: string, name: string, address: string|null}
     */
    private function validateCustomer(ElectronicDocument $document, array $input): array
    {
        $type = IdentityDocumentType::tryFrom($input['doc_type']);
        $data = Validator::make($input, [
            'doc_type' => ['required', Rule::enum(IdentityDocumentType::class)],
            'doc_number' => ['required', 'string', 'max:15', new IdentityDocumentNumber($type)],
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
        ], [], ['doc_type' => 'tipo de documento', 'doc_number' => 'número de documento', 'name' => 'nombre o razón social', 'address' => 'dirección'])->validate();

        $isInvoice = $document->document_type === ElectronicDocumentType::Invoice
            || ($document->document_type->isNote() && str_starts_with($document->series, 'F'));

        if ($isInvoice && $data['doc_type'] !== IdentityDocumentType::Ruc->value) {
            throw ValidationException::withMessages(['customer.doc_type' => 'La factura (y sus notas) requieren un cliente con RUC.']);
        }

        $threshold = (string) $this->context->companyOrFail()->settingsOrDefault()->boleta_identification_threshold;
        if ($document->document_type === ElectronicDocumentType::Receipt
            && $data['doc_type'] === IdentityDocumentType::Other->value
            && BigDecimal::of($document->total)->isGreaterThanOrEqualTo($threshold)) {
            throw ValidationException::withMessages(['customer.doc_type' => 'Por su monto, esta boleta debe identificar al cliente.']);
        }

        return [
            'doc_type' => (string) $data['doc_type'],
            'doc_number' => mb_strtoupper(preg_replace('/\s+/', '', (string) $data['doc_number']) ?? ''),
            'name' => mb_strtoupper(trim((string) $data['name'])),
            'address' => filled($data['address'] ?? null) ? mb_strtoupper(trim((string) $data['address'])) : null,
        ];
    }

    /**
     * Preferencia: llevar la corrección al maestro de clientes y a la venta.
     *
     * @param  array{doc_type: string, doc_number: string, name: string, address: string|null}  $customer
     */
    private function syncCustomerMaster(ElectronicDocument $document, array $customer): void
    {
        if (! $this->preferences->boolean('billing_correction_updates_customer')) {
            return;
        }

        $master = Customer::withTrashed()->firstOrNew(['document_type' => $customer['doc_type'], 'document_number' => $customer['doc_number']]);
        $master->fill(['name' => $customer['name'], 'is_active' => true]);
        if ($master->trashed()) {
            $master->restore();
        }
        $master->save();

        if ($customer['address'] !== null) {
            $master->addresses()->updateOrCreate(['is_fiscal' => true], ['address' => $customer['address']]);
        }

        $sale = $document->source;
        if ($sale instanceof Sale && $sale->customer_id !== $master->id) {
            $sale->forceFill(['customer_id' => $master->id])->save();
        }
    }
}
