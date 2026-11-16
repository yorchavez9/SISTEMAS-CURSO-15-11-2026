<?php

namespace App\Domain\Customers\Services;

use App\Domain\Company\Models\Company;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\CustomerLookup;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Consulta DNI/RUC en la API (GET /buscar-documento, #32). No guarda el
 * cliente: devuelve los datos para que el usuario los revise y confirme
 * (docs/analisis/04 §5.3).
 */
class DocumentLookupService
{
    public function __construct(private readonly SunatApiClientFactory $factory) {}

    /**
     * @return array{found: bool, data: array<string, string|null>|null, warnings: list<string>, existing: array{id: int, name: string}|null}
     */
    public function lookup(Company $company, User $user, IdentityDocumentType $type, string $number): array
    {
        if (! $type->canLookup()) {
            throw ValidationException::withMessages(['document_number' => 'Solo se pueden consultar DNI y RUC.']);
        }

        if (! $type->isValidNumber($number)) {
            throw ValidationException::withMessages(['document_number' => "El número de {$type->label()} no es válido ({$type->formatHint()})."]);
        }

        $existing = Customer::withTrashed()
            ->where('document_type', $type)
            ->where('document_number', $number)
            ->first(['id', 'name', 'deleted_at']);

        try {
            $person = $this->factory->lookupFor($company)->document($type->value, $number);
        } catch (SunatApiException $e) {
            $this->log($user, $type, $number, 'error', ['mensaje' => $e->getMessage()]);

            throw ValidationException::withMessages(['document_number' => 'No se pudo consultar: '.$e->getMessage()]);
        }

        if ($person === null) {
            $this->log($user, $type, $number, 'no_encontrado', null);

            return [
                'found' => false,
                'data' => null,
                'warnings' => ["No se encontró el {$type->label()} {$number}. Puedes registrar los datos manualmente."],
                'existing' => $this->existing($existing),
            ];
        }

        $data = $person->toArray();
        // Se conservan solo los campos que el sistema usa (minimización de datos).
        $this->log($user, $type, $number, 'encontrado', array_intersect_key($data, array_flip(['name', 'status', 'condition'])));

        return [
            'found' => true,
            'data' => $data,
            'warnings' => $this->warnings($type, $person->status, $person->condition),
            'existing' => $this->existing($existing),
        ];
    }

    /**
     * @return list<string>
     */
    private function warnings(IdentityDocumentType $type, ?string $status, ?string $condition): array
    {
        if ($type !== IdentityDocumentType::Ruc) {
            return [];
        }

        $warnings = [];

        if ($status !== null && mb_strtoupper($status) !== 'ACTIVO') {
            $warnings[] = "El RUC figura con estado «{$status}» en SUNAT.";
        }

        if ($condition !== null && mb_strtoupper($condition) !== 'HABIDO') {
            $warnings[] = "El domicilio figura como «{$condition}» en SUNAT.";
        }

        if ($warnings !== []) {
            $warnings[] = 'Verifica con el cliente antes de emitirle facturas.';
        }

        return $warnings;
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private function existing(?Customer $customer): ?array
    {
        return $customer === null || $customer->trashed() ? null : ['id' => $customer->id, 'name' => $customer->name];
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    private function log(User $user, IdentityDocumentType $type, string $number, string $result, ?array $snapshot): void
    {
        CustomerLookup::create([
            'document_type' => $type->value,
            'document_number' => $number,
            'result' => $result,
            'response_snapshot' => $snapshot,
            'user_id' => $user->id,
        ]);
    }
}
