<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Imagen de producto en el disco `public` (no es información sensible).
 *
 * @property int $id
 * @property int $product_id
 * @property string $path
 * @property bool $is_primary
 * @property int $sort
 */
class ProductImage extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function url(): string
    {
        return Storage::disk('public')->url($this->path);
    }
}
