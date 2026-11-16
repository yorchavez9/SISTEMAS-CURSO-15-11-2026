<?php

namespace App\Domain\Company\Models;

use App\Models\User;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $uuid
 * @property string $ruc
 * @property string $business_name
 * @property string|null $trade_name
 * @property string $status
 * @property string|null $fiscal_address
 * @property string|null $ubigeo
 * @property string|null $department
 * @property string|null $province
 * @property string|null $district
 * @property list<string>|null $phones
 * @property list<string>|null $emails
 * @property string|null $logo_path
 * @property int|null $default_establishment_id
 * @property Carbon|null $api_synced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'ruc', 'business_name', 'trade_name', 'status', 'fiscal_address', 'ubigeo', 'department',
    'province', 'district', 'phones', 'emails', 'logo_path', 'thanks_message', 'api_synced_at',
])]
#[UseFactory(CompanyFactory::class)]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            $company->uuid ??= (string) Str::uuid7();
        });
    }

    protected function casts(): array
    {
        return [
            'phones' => 'array',
            'emails' => 'array',
            'api_synced_at' => 'datetime',
        ];
    }

    /**
     * @return HasOne<CompanySetting, $this>
     */
    public function settings(): HasOne
    {
        return $this->hasOne(CompanySetting::class);
    }

    /**
     * @return HasOne<ApiIntegration, $this>
     */
    public function integration(): HasOne
    {
        return $this->hasOne(ApiIntegration::class);
    }

    /**
     * @return HasMany<Establishment, $this>
     */
    public function establishments(): HasMany
    {
        return $this->hasMany(Establishment::class);
    }

    /**
     * @return BelongsTo<Establishment, $this>
     */
    public function defaultEstablishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class, 'default_establishment_id');
    }

    /**
     * Configuración tributaria; se crea con valores por defecto si falta.
     */
    public function settingsOrDefault(): CompanySetting
    {
        $settings = $this->settings()->firstOrCreate(['company_id' => $this->id]);

        // Recién creada no trae los valores por defecto de la BD (IGV 18, etc.).
        return $settings->wasRecentlyCreated ? $settings->refresh() : $settings;
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)
            ->withPivot('is_active')
            ->withTimestamps();
    }

    /**
     * Nombre para mostrar: nombre comercial si existe, si no la razón social.
     */
    public function displayName(): string
    {
        return $this->trade_name ?: $this->business_name;
    }
}
