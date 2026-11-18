<?php

namespace App\Domain\Company\Services;

use App\Domain\Company\Models\Establishment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sucursales en las que puede operar un usuario (tabla establishment_user).
 * Sin filas para la empresa = todas las sucursales activas.
 */
class EstablishmentAccess
{
    /**
     * @return Builder<Establishment>
     */
    public function query(User $user): Builder
    {
        $assigned = $this->assignedIds($user);

        return Establishment::query()
            ->where('is_active', true)
            ->when($assigned !== [], fn (Builder $q) => $q->whereIn('id', $assigned));
    }

    public function allows(User $user, int $establishmentId): bool
    {
        $assigned = $this->assignedIds($user);

        return $assigned === [] || in_array($establishmentId, $assigned, true);
    }

    /**
     * Sucursal con la que vende el usuario cuando no tiene caja abierta.
     */
    public function defaultFor(User $user): ?Establishment
    {
        $preferred = $user->default_establishment_id;

        return $this->query($user)
            ->when($preferred !== null, fn (Builder $q) => $q->orderByRaw('id = ? desc', [(int) $preferred]))
            ->orderByDesc('is_default')
            ->orderByDesc('is_main')
            ->orderBy('id')
            ->first();
    }

    /**
     * Reemplaza las sucursales asignadas al usuario en la empresa del
     * contexto. Lista vacía = puede operar en todas.
     *
     * @param  list<int>  $establishmentIds
     */
    public function assign(User $user, array $establishmentIds): void
    {
        // Solo sucursales de la empresa del contexto (el scope lo garantiza).
        $establishments = Establishment::query()->whereIn('id', $establishmentIds)->get(['id', 'company_id']);

        DB::table('establishment_user')
            ->where('user_id', $user->id)
            ->whereIn('establishment_id', Establishment::query()->select('id'))
            ->delete();

        foreach ($establishments as $establishment) {
            DB::table('establishment_user')->insert([
                'establishment_id' => $establishment->id,
                'user_id' => $user->id,
                'company_id' => $establishment->company_id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * @return list<int>
     */
    public function assignedIdsFor(User $user): array
    {
        return $this->assignedIds($user);
    }

    /**
     * @return list<int>
     */
    private function assignedIds(User $user): array
    {
        // Con «Vender y abrir caja en todas las sucursales» (el Administrador
        // lo tiene) la asignación no restringe: opera en cualquier sucursal.
        if ($user->can('sales.all_branches')) {
            return [];
        }

        return array_values(DB::table('establishment_user')
            ->where('user_id', $user->id)
            ->whereIn('establishment_id', Establishment::query()->select('id'))
            ->pluck('establishment_id')
            ->map(fn ($id) => (int) $id)
            ->all());
    }
}
