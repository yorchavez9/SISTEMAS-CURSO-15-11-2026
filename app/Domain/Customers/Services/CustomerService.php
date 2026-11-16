<?php

namespace App\Domain\Customers\Services;

use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Alta, edición y baja lógica de clientes. Un documento identifica a un
 * solo cliente por empresa: si existía eliminado, se restaura.
 */
class CustomerService
{
    /**
     * @param  array{document_type: IdentityDocumentType, document_number: string, name: string, trade_name: string|null, email: string|null, phone: string|null, price_list_id: int|null, credit_limit: string|null, credit_days: int|null, taxpayer_status: string|null, taxpayer_condition: string|null, source: string}  $data
     * @param  list<array{address: string, ubigeo: string|null, is_fiscal: bool}>  $addresses
     */
    public function create(User $user, array $data, array $addresses): Customer
    {
        return DB::transaction(function () use ($user, $data, $addresses): Customer {
            $customer = Customer::withTrashed()
                ->where('document_type', $data['document_type'])
                ->where('document_number', $data['document_number'])
                ->lockForUpdate()
                ->first();

            if ($customer !== null && ! $customer->trashed()) {
                throw ValidationException::withMessages(['document_number' => 'Ya existe un cliente con este documento.']);
            }

            if ($customer !== null) {
                $customer->restore();
                $customer->fill($data + ['is_active' => true]);
            } else {
                $customer = new Customer($data);
            }

            $customer->verified_at = $data['source'] === 'consulta_api' ? now() : $customer->verified_at;
            $customer->save();
            $this->syncAddresses($customer, $addresses);

            activity('clientes')->performedOn($customer)->causedBy($user)->event('created')
                ->withProperties(['documento' => $customer->document_type->shortLabel().' '.$customer->document_number])
                ->log($customer->wasRecentlyCreated ? 'Cliente creado' : 'Cliente restaurado');

            return $customer;
        });
    }

    /**
     * El tipo y número de documento no se cambian: identifican al cliente
     * en los comprobantes ya emitidos.
     *
     * @param  array{name: string, trade_name: string|null, email: string|null, phone: string|null, price_list_id: int|null, credit_limit: string|null, credit_days: int|null}  $data
     * @param  list<array{address: string, ubigeo: string|null, is_fiscal: bool}>  $addresses
     */
    public function update(User $user, Customer $customer, array $data, array $addresses): Customer
    {
        return DB::transaction(function () use ($user, $customer, $data, $addresses): Customer {
            $customer->update($data);
            $this->syncAddresses($customer, $addresses);

            activity('clientes')->performedOn($customer)->causedBy($user)->event('updated')
                ->withProperties(['cambios' => array_keys($customer->getChanges())])
                ->log('Cliente actualizado');

            return $customer;
        });
    }

    public function setActive(User $user, Customer $customer, bool $active): void
    {
        $this->guardFinalConsumer($customer);
        $customer->update(['is_active' => $active]);

        activity('clientes')->performedOn($customer)->causedBy($user)->event('updated')
            ->log($active ? 'Cliente activado' : 'Cliente desactivado');
    }

    /**
     * Baja lógica: el historial de ventas conserva la referencia.
     */
    public function delete(User $user, Customer $customer): void
    {
        $this->guardFinalConsumer($customer);

        DB::transaction(function () use ($user, $customer): void {
            activity('clientes')->performedOn($customer)->causedBy($user)->event('deleted')
                ->withProperties(['documento' => $customer->document_number, 'nombre' => $customer->name])
                ->log('Cliente eliminado');

            $customer->delete();
        });
    }

    /**
     * Cliente genérico para boletas sin identificar (#87).
     */
    public function finalConsumer(): Customer
    {
        return Customer::query()->firstOrCreate(
            ['document_type' => IdentityDocumentType::Other, 'document_number' => Customer::FINAL_CONSUMER_NUMBER],
            ['name' => 'CLIENTES VARIOS', 'source' => 'sistema', 'is_active' => true],
        );
    }

    /**
     * @param  list<array{address: string, ubigeo: string|null, is_fiscal: bool}>  $addresses
     */
    private function syncAddresses(Customer $customer, array $addresses): void
    {
        $customer->addresses()->delete();

        $hasFiscal = false;

        foreach ($addresses as $address) {
            $isFiscal = $address['is_fiscal'] && ! $hasFiscal;
            $hasFiscal = $hasFiscal || $isFiscal;

            $customer->addresses()->create([
                'address' => $address['address'],
                'ubigeo' => $address['ubigeo'],
                'is_fiscal' => $isFiscal,
            ]);
        }

        // Si hay direcciones pero ninguna marcada como fiscal, la primera lo es.
        if (! $hasFiscal && $addresses !== []) {
            $customer->addresses()->orderBy('id')->first()?->update(['is_fiscal' => true]);
        }
    }

    private function guardFinalConsumer(Customer $customer): void
    {
        if ($customer->isFinalConsumer()) {
            throw ValidationException::withMessages(['customer' => 'El cliente genérico «Clientes varios» no se puede desactivar ni eliminar.']);
        }
    }
}
