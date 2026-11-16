<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Listados rápidos con muchas filas (Fase 11, medidos con 100 000 ventas):
 *
 * - search(): una búsqueda con varios criterios (OR) impide a MySQL usar
 *   índices. Cada criterio es una rama indexada; se unen con UNION y el
 *   resultado se cruza por clave primaria.
 * - paginate(): con OFFSET grande, MySQL lee y descarta todas las filas
 *   previas. Primero se pagina solo la clave (índice) y luego se traen las
 *   filas de la página («join diferido»).
 */
final class FastListing
{
    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<int|string, Closure(Builder<TModel>): mixed>  $branches  cada una filtra por un criterio
     *                                                                        indexado; con clave texto, ese índice se fuerza (MySQL)
     */
    public static function search(Builder $query, array $branches): void
    {
        $model = $query->getModel();
        $union = null;
        $mysql = $model->getConnection()->getDriverName() === 'mysql';

        foreach ($branches as $index => $branch) {
            // newQuery() aplica los alcances globales (empresa) a cada rama.
            $sub = $model->newQuery()->select($model->getQualifiedKeyName());
            // El optimizador prefiere el índice de company_id y lee filas;
            // el índice de la rama se resuelve leyendo solo el índice.
            if ($mysql && is_string($index)) {
                $sub->getQuery()->forceIndex($index);
            }
            $branch($sub);
            $union = $union === null ? $sub->toBase() : $union->union($sub->toBase());
        }

        if ($union === null) {
            return;
        }

        $query->select($model->getTable().'.*')
            ->joinSub($union, 'coincidencias', 'coincidencias.'.$model->getKeyName(), '=', $model->getQualifiedKeyName());
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    public static function paginate(Builder $query, int $perPage): LengthAwarePaginator
    {
        $model = $query->getModel();
        $key = $model->getQualifiedKeyName();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $total = (clone $query)->toBase()->getCountForPagination();

        $ids = (clone $query)->toBase()->select($key)->forPage($page, $perPage)->pluck($model->getKeyName())->all();
        $items = $ids === [] ? $model->newCollection() : (clone $query)->whereIn($key, $ids)->get();

        return new LengthAwarePaginator($items, $total, $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }
}
