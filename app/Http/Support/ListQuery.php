<?php

namespace App\Http\Support;

use Illuminate\Http\Request;

/**
 * Parámetros de listado de las Data Tables (búsqueda, orden y tamaño de
 * página). El orden se valida contra una lista blanca para no permitir
 * columnas arbitrarias en ORDER BY (docs/analisis/11 §1).
 */
final readonly class ListQuery
{
    private const PER_PAGE = [15, 25, 50];

    /**
     * @param  'asc'|'desc'  $direction
     * @param  array<string, string>  $filters
     */
    public function __construct(
        public ?string $search,
        public string $sort,
        public string $direction,
        public int $perPage,
        public array $filters = [],
    ) {}

    /**
     * @param  list<string>  $sortable  columnas permitidas para ordenar
     * @param  list<string>  $filterKeys  filtros adicionales aceptados
     */
    public static function from(
        Request $request,
        array $sortable,
        string $defaultSort,
        string $defaultDirection = 'asc',
        array $filterKeys = [],
    ): self {
        $search = trim((string) $request->query('search', ''));
        $sort = (string) $request->query('sort', $defaultSort);
        $direction = strtolower((string) $request->query('direction', $defaultDirection));
        $perPage = (int) $request->query('per_page', self::PER_PAGE[0]);

        $filters = [];

        foreach ($filterKeys as $key) {
            $value = $request->query($key);

            if (is_string($value) && $value !== '') {
                $filters[$key] = $value;
            }
        }

        return new self(
            search: $search === '' ? null : mb_substr($search, 0, 100),
            sort: in_array($sort, $sortable, true) ? $sort : $defaultSort,
            direction: $direction === 'desc' ? 'desc' : 'asc',
            perPage: in_array($perPage, self::PER_PAGE, true) ? $perPage : self::PER_PAGE[0],
            filters: $filters,
        );
    }

    /**
     * Forma que la página React recibe como `query`.
     *
     * @return array<string, string|int|null>
     */
    public function toArray(): array
    {
        return [
            'search' => $this->search,
            'sort' => $this->sort,
            'direction' => $this->direction,
            'per_page' => $this->perPage,
            ...$this->filters,
        ];
    }

    /**
     * Patrón LIKE con los comodines del usuario escapados.
     */
    public function likePattern(): string
    {
        return '%'.addcslashes((string) $this->search, '%_\\').'%';
    }
}
