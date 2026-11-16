<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Unidad de medida del catálogo 03 SUNAT (global, sin empresa).
 *
 * @property int $id
 * @property string $sunat_code
 * @property string $name
 * @property string $symbol
 * @property bool $is_service
 * @property bool $is_active
 */
class Unit extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_service' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
