<?php

namespace App\Domain\Company\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $company_id
 * @property string $tax_regime
 * @property string|null $nrus_category
 * @property string $igv_rate
 * @property string|null $igv_rate_override
 * @property string $icbper_amount
 * @property string $sunat_environment
 * @property bool $auto_send
 * @property string $boleta_send_mode
 * @property string $boleta_identification_threshold
 * @property bool $allow_negative_stock
 * @property string $default_pdf_format
 * @property string $default_currency
 * @property array<string, mixed>|null $plan_snapshot
 * @property array<string, mixed>|null $preferences
 */
class CompanySetting extends Model
{
    use BelongsToCompany;

    protected $primaryKey = 'company_id';

    public $incrementing = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'igv_rate' => 'decimal:4',
            'igv_rate_override' => 'decimal:4',
            'icbper_amount' => 'decimal:2',
            'auto_send' => 'boolean',
            'boleta_identification_threshold' => 'decimal:2',
            'allow_negative_stock' => 'boolean',
            'plan_snapshot' => 'array',
            'preferences' => 'array',
        ];
    }

    public static function regimeLabel(string $regime): string
    {
        return match ($regime) {
            'general' => 'Régimen General',
            'rer' => 'Régimen Especial (RER)',
            'mype' => 'Régimen MYPE Tributario',
            'rus' => 'Nuevo RUS',
            default => $regime,
        };
    }
}
