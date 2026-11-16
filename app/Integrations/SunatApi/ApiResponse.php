<?php

namespace App\Integrations\SunatApi;

/**
 * Envelope de la API (verificado en vivo, docs/analisis/02):
 * { estado: "exito"|"error", mensaje, datos, meta?, errores? }
 */
final readonly class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $errors
     */
    public function __construct(
        public int $status,
        public bool $ok,
        public string $message,
        public mixed $data,
        public array $meta = [],
        public array $errors = [],
    ) {}

    /**
     * @param  array<mixed>|null  $json
     */
    public static function fromJson(int $status, ?array $json): self
    {
        $json ??= [];

        return new self(
            status: $status,
            ok: ($json['estado'] ?? null) === 'exito' || (($json['estado'] ?? null) === 'ok'),
            message: is_string($json['mensaje'] ?? null) ? $json['mensaje'] : '',
            data: $json['datos'] ?? null,
            meta: is_array($json['meta'] ?? null) ? $json['meta'] : [],
            errors: is_array($json['errores'] ?? null) ? $json['errores'] : [],
        );
    }

    /**
     * `datos` como objeto (array asociativo).
     *
     * @return array<string, mixed>
     */
    public function item(): array
    {
        return is_array($this->data) && ! array_is_list($this->data) ? $this->data : [];
    }

    /**
     * `datos` como lista. Tolera listados paginados que anidan la lista en
     * `datos.data` o `datos.items` (SUPUESTO hasta verificar la API).
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $data = $this->data;

        if (is_array($data) && ! array_is_list($data)) {
            $data = $data['data'] ?? $data['items'] ?? [];
        }

        if (! is_array($data)) {
            return [];
        }

        return array_values(array_filter($data, 'is_array'));
    }
}
