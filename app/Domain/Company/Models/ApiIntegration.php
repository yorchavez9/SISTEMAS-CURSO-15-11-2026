<?php

namespace App\Domain\Company\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Company\Enums\IntegrationStatus;
use App\Integrations\SunatApi\SunatApiCredentials;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Credenciales de la API SUNAT de una empresa (docs/analisis/05 §3).
 *
 * api_key y api_secret van cifrados con APP_KEY y ocultos en toda
 * serialización. Para usarlos: credentials(), solo dentro del backend.
 *
 * @property int $id
 * @property int $company_id
 * @property string $base_url
 * @property string $api_key
 * @property string $api_key_last4
 * @property string $api_secret
 * @property int $credential_version
 * @property IntegrationStatus $status
 * @property Carbon|null $last_validated_at
 * @property string|null $last_error_code
 * @property string|null $last_error_message
 * @property Carbon|null $locked_until
 * @property string|null $webhook_token_hash
 * @property string|null $webhook_token_last4
 * @property Carbon|null $webhook_enabled_at
 */
#[Hidden(['api_key', 'api_secret', 'webhook_token_hash'])]
class ApiIntegration extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'api_secret' => 'encrypted',
            'status' => IntegrationStatus::class,
            'last_validated_at' => 'datetime',
            'locked_until' => 'datetime',
            'webhook_enabled_at' => 'datetime',
        ];
    }

    /**
     * Host de la API conectada de la empresa (null sin integración).
     */
    public static function hostFor(int $companyId): ?string
    {
        $url = self::withoutGlobalScope('company')->where('company_id', $companyId)->value('base_url');
        $host = is_string($url) ? strtolower((string) parse_url($url, PHP_URL_HOST)) : '';

        return $host !== '' ? $host : null;
    }

    public function credentials(): SunatApiCredentials
    {
        return new SunatApiCredentials($this->base_url, $this->api_key, $this->api_secret);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
