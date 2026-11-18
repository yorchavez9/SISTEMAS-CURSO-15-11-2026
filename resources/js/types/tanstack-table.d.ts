import '@tanstack/react-table';

declare module '@tanstack/react-table' {
    // eslint-disable-next-line @typescript-eslint/no-unused-vars
    interface ColumnMeta<TData, TValue> {
        /**
         * Por debajo de este ancho la columna se oculta y su dato pasa a la
         * fila expandible («+»). null = siempre visible. Sin definir, se
         * decide por posición (las dos primeras y «acciones» siempre se ven).
         */
        hideBelow?: 'sm' | 'md' | 'lg' | 'xl' | null;
        /** Etiqueta en la fila expandida (si el encabezado no es texto). */
        label?: string;
    }
}
