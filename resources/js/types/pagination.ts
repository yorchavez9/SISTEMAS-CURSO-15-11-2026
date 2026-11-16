/**
 * Forma JSON de LengthAwarePaginator de Laravel (`->paginate()`).
 */
export type Paginated<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
};

/**
 * Parámetros de listado que viajan en la query string y que el backend
 * valida contra una lista blanca (App\Http\Support\ListQuery).
 */
export type ListQuery = {
    search?: string | null;
    sort?: string;
    direction?: 'asc' | 'desc';
    per_page?: number;
    page?: number;
    [filter: string]: string | number | null | undefined;
};
