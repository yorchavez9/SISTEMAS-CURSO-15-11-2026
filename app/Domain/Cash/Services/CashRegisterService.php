<?php

namespace App\Domain\Cash\Services;

use App\Domain\Cash\Models\CashRegister;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Company\Models\Establishment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cajas físicas. Cada sucursal activa tiene al menos una.
 */
class CashRegisterService
{
    public function ensureDefaultFor(Establishment $establishment): CashRegister
    {
        $existing = CashRegister::query()->where('establishment_id', $establishment->id)->orderBy('id')->first();

        if ($existing !== null) {
            return $existing;
        }

        $name = 'Caja '.$establishment->name;
        if (CashRegister::withTrashed()->where('name', $name)->exists()) {
            $name .= ' ('.$establishment->cod_local.')';
        }

        return CashRegister::create(['establishment_id' => $establishment->id, 'name' => $name, 'is_active' => true]);
    }

    /**
     * @param  array{establishment_id: int, name: string, is_active: bool}  $data
     */
    public function save(User $user, ?CashRegister $register, array $data): CashRegister
    {
        return DB::transaction(function () use ($user, $register, $data): CashRegister {
            if ($register !== null && $register->openSession()->exists()
                && (! $data['is_active'] || $register->establishment_id !== $data['establishment_id'])) {
                throw ValidationException::withMessages(['is_active' => 'La caja tiene un turno abierto. Ciérralo antes de desactivarla o moverla.']);
            }

            $register ??= new CashRegister;
            $register->fill($data)->save();

            activity('caja')->performedOn($register)->causedBy($user)
                ->event($register->wasRecentlyCreated ? 'created' : 'updated')
                ->log(($register->wasRecentlyCreated ? 'Caja creada: ' : 'Caja actualizada: ').$register->name);

            return $register;
        });
    }

    public function delete(User $user, CashRegister $register): void
    {
        if (CashSession::query()->where('cash_register_id', $register->id)->exists()) {
            throw ValidationException::withMessages(['register' => 'La caja tiene turnos registrados: desactívala en lugar de eliminarla.']);
        }

        activity('caja')->performedOn($register)->causedBy($user)->event('deleted')->log("Caja eliminada: {$register->name}");
        $register->delete();
    }
}
