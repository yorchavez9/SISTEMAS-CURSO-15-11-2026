<?php

namespace App\Domain\Company\Services;

use App\Domain\Company\Models\Certificate;
use App\Domain\Company\Models\Company;
use App\Integrations\SunatApi\ConfigurationApi;
use App\Integrations\SunatApi\Exceptions\SunatApiException;
use App\Integrations\SunatApi\Mapping\RemoteCompany;
use App\Integrations\SunatApi\SunatApiClientFactory;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Datos de la empresa, régimen tributario y certificado: se escriben en la
 * API (PUT /empresa, POST /empresa/certificado) y se replican en MySQL con
 * lo que la API confirma.
 */
class CompanyProfileService
{
    public function __construct(private readonly SunatApiClientFactory $factory) {}

    /**
     * Datos de la empresa en tres pasos, como indica la colección (02):
     *  1. Datos comerciales y de contacto (PUT /empresa).
     *  2. Régimen tributario, solo si cambió: PUT aparte, porque la
     *     colección dice no mezclarlo con los datos.
     *  3. Tasa de IGV forzada (`igv_rate_override`), solo si cambió.
     * Cada paso se guarda en el sistema al confirmarlo la API; si uno falla,
     * el mensaje dice qué quedó guardado. Las credenciales GRE (client_id y
     * client_secret) se envían a la API y nunca se guardan aquí.
     *
     * @param  array{business_name: string, trade_name: string|null, fiscal_address: string, ubigeo: string, department: string, province: string, district: string, phones: list<string>, emails: list<string>, thanks_message: string|null, sunat_environment: string, tax_regime: string, nrus_category: string|null, igv_rate_override: string|null, gre_client_id: string|null, gre_client_secret: string|null}  $data
     */
    public function update(Company $company, User $user, #[SensitiveParameter] array $data): void
    {
        $api = $this->factory->configurationFor($company);
        $settings = $company->settingsOrDefault();
        $done = [];

        // 1. Datos comerciales y de contacto.
        $payload = [
            'ruc' => $company->ruc,
            'razon_social' => $data['business_name'],
            'nombre_comercial' => $data['trade_name'],
            'direccion' => $data['fiscal_address'],
            'ubigeo' => $data['ubigeo'],
            'departamento' => $data['department'],
            'provincia' => $data['province'],
            'distrito' => $data['district'],
            'telefonos' => $data['phones'],
            'emails' => $data['emails'],
            'mensaje_agradecimiento' => $data['thanks_message'],
            'entorno' => $data['sunat_environment'],
        ];
        $sendsGre = $data['gre_client_id'] !== null && $data['gre_client_secret'] !== null;
        if ($sendsGre) {
            $payload['client_id'] = $data['gre_client_id'];
            $payload['client_secret'] = $data['gre_client_secret'];
        }

        $remote = $this->put($api, $payload, 'los datos de la empresa', $done);

        DB::transaction(function () use ($company, $settings, $data, $remote): void {
            $company->fill([
                'business_name' => $data['business_name'],
                'trade_name' => $data['trade_name'],
                'fiscal_address' => $data['fiscal_address'],
                'ubigeo' => $data['ubigeo'],
                'department' => $data['department'],
                'province' => $data['province'],
                'district' => $data['district'],
                'phones' => $data['phones'],
                'emails' => $data['emails'],
                'thanks_message' => $data['thanks_message'],
                'api_synced_at' => now(),
            ])->save();
            $settings->update(['sunat_environment' => $remote->environment ?? $data['sunat_environment']]);
        });
        $done[] = 'los datos de la empresa';

        // 2. Régimen tributario (solo si cambió).
        $regimeChanged = $data['tax_regime'] !== $settings->tax_regime
            || ($data['tax_regime'] === 'rus' && $data['nrus_category'] !== $settings->nrus_category);
        $before = $settings->only(['tax_regime', 'nrus_category', 'igv_rate', 'igv_rate_override']);

        if ($regimeChanged) {
            $regime = ['tax_regime' => $data['tax_regime']];
            if ($data['tax_regime'] === 'rus') {
                $regime['nrus_categoria'] = $data['nrus_category'];
            }
            $remote = $this->put($api, $regime, 'el régimen tributario', $done);
            $settings->update(array_filter([
                'tax_regime' => $remote->taxRegime ?? $data['tax_regime'],
                'nrus_category' => $data['tax_regime'] === 'rus' ? $data['nrus_category'] : null,
                // La tasa vigente la decide la API según el régimen.
                'igv_rate' => $remote->igvRate,
            ], fn ($value, $key) => $value !== null || $key === 'nrus_category', ARRAY_FILTER_USE_BOTH));
            $done[] = 'el régimen tributario';
        }

        // 3. Tasa de IGV forzada (avanzado; solo si cambió).
        $current = $settings->igv_rate_override !== null ? (string) BigDecimal::of((string) $settings->igv_rate_override)->toScale(2, RoundingMode::HalfUp) : null;
        if ($data['igv_rate_override'] !== $current) {
            // SUPUESTO: la colección muestra cómo fijarla, no cómo quitarla;
            // para quitarla se envía null.
            $remote = $this->put($api, ['igv_rate_override' => $data['igv_rate_override'] !== null ? (float) $data['igv_rate_override'] : null], 'la tasa de IGV forzada', $done);
            $settings->update(array_filter([
                'igv_rate_override' => $data['igv_rate_override'],
                'igv_rate' => $remote->igvRate ?? $data['igv_rate_override'],
            ], fn ($value, $key) => $value !== null || $key === 'igv_rate_override', ARRAY_FILTER_USE_BOTH));
        }

        activity('configuracion')->performedOn($company)->causedBy($user)->event('updated')
            ->withProperties([
                'antes' => $before,
                'regimen' => $data['tax_regime'],
                'igv' => $settings->fresh()?->igv_rate,
                'entorno' => $data['sunat_environment'],
                // Nunca el valor: solo que se enviaron.
                'credenciales_gre' => $sendsGre,
            ])
            ->log('Datos de la empresa actualizados');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $done
     */
    private function put(ConfigurationApi $api, #[SensitiveParameter] array $payload, string $step, array $done): RemoteCompany
    {
        try {
            return $api->updateCompany($payload);
        } catch (SunatApiException $e) {
            $saved = $done === [] ? '' : ' Sí se guardaron '.implode(' y ', $done).'.';

            throw ValidationException::withMessages(['api' => "La API no aceptó {$step}: {$e->getMessage()}.{$saved}"]);
        }
    }

    public function uploadCertificate(
        Company $company,
        User $user,
        UploadedFile $file,
        #[SensitiveParameter] string $password,
        ?string $validUntil,
    ): Certificate {
        $stream = fopen($file->getRealPath(), 'r');

        if ($stream === false) {
            throw ValidationException::withMessages(['certificate' => 'No se pudo leer el archivo.']);
        }

        try {
            $response = $this->factory->configurationFor($company)
                ->uploadCertificate($stream, $file->getClientOriginalName(), $password);
        } catch (SunatApiException $e) {
            throw ValidationException::withMessages(['certificate' => 'API SUNAT: '.$e->getMessage()]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return DB::transaction(function () use ($user, $file, $validUntil, $response): Certificate {
            Certificate::query()->where('status', 'vigente')->update(['status' => 'reemplazado']);

            $certificate = Certificate::create([
                'original_filename' => mb_substr($file->getClientOriginalName(), 0, 255),
                'uploaded_by' => $user->id,
                'uploaded_at' => now(),
                'valid_until' => $validUntil,
                'status' => 'vigente',
                'api_message' => mb_substr($response->message, 0, 500),
            ]);

            activity('configuracion')->performedOn($certificate)->causedBy($user)->event('created')
                ->withProperties(['archivo' => $certificate->original_filename, 'vence' => $validUntil])
                ->log('Certificado digital actualizado');

            return $certificate;
        });
    }
}
