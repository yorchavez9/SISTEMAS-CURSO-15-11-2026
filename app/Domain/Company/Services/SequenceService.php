<?php

namespace App\Domain\Company\Services;

use App\Domain\Company\Support\CompanyContext;
use Closure;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Siguiente número de un contador interno de la empresa activa. Debe
 * llamarse dentro de la transacción que usa el número: la fila del contador
 * queda bloqueada hasta el commit, así dos ventas simultáneas nunca obtienen
 * el mismo número y no hay interbloqueo (bloqueo de registro, sin huecos).
 */
class SequenceService
{
    public function __construct(private readonly CompanyContext $context) {}

    /**
     * @param  Closure(): (int|string|null)  $currentMax  máximo ya usado (solo al crear el contador)
     */
    public function next(string $name, Closure $currentMax): int
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('SequenceService::next debe usarse dentro de una transacción.');
        }

        $companyId = $this->context->companyOrFail()->id;
        $query = fn () => DB::table('company_sequences')->where('company_id', $companyId)->where('name', $name)->lockForUpdate()->first();

        $row = $query();
        if ($row === null) {
            // Primera vez: arranca desde lo ya numerado (datos previos).
            DB::table('company_sequences')->insertOrIgnore([
                'company_id' => $companyId,
                'name' => $name,
                'last_value' => (int) $currentMax(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $row = $query();
        }

        $next = (int) $row->last_value + 1;
        DB::table('company_sequences')->where('id', $row->id)->update(['last_value' => $next, 'updated_at' => now()]);

        return $next;
    }
}
