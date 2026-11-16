<?php

namespace App\Domain\Company\Concerns;

use App\Domain\Company\Exceptions\MissingCompanyContextException;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aísla un modelo por empresa (docs/analisis/05 §11):
 * - toda consulta se filtra por la empresa activa;
 * - al crear, se asigna la empresa activa;
 * - sin empresa activa se lanza una excepción en vez de devolver datos de
 *   todas las empresas.
 *
 * Para consultas administrativas entre empresas usar
 * `Model::withoutGlobalScope('company')` de forma explícita.
 *
 * @mixin Model
 */
trait BelongsToCompany
{
    public static function bootBelongsToCompany(): void
    {
        static::addGlobalScope('company', function (Builder $builder): void {
            $companyId = app(CompanyContext::class)->id()
                ?? throw new MissingCompanyContextException;

            $builder->where($builder->qualifyColumn('company_id'), $companyId);
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('company_id') === null) {
                $model->setAttribute(
                    'company_id',
                    app(CompanyContext::class)->id() ?? throw new MissingCompanyContextException,
                );
            }
        });
    }

    /**
     * @return BelongsTo<Company, $this>
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
