<?php

namespace Tests\Feature\Security;

use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Company\Models\Company;
use App\Domain\Company\Support\CompanyContext;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakesSunatApi;
use Tests\TestCase;

class KeyRotationTest extends TestCase
{
    use FakesSunatApi;
    use RefreshDatabase;

    public function test_secrets_survive_an_app_key_rotation(): void
    {
        $company = Company::query()->findOrFail($this->companyUser()->default_company_id);
        $this->connectIntegration($company, 'llave-rotar', 'secreto-rotar');
        $oldCipher = (string) DB::table('api_integrations')->value('api_secret');

        // Rotación: clave nueva + la anterior como «previa».
        $oldKey = (string) config('app.key');
        $newKey = 'base64:'.base64_encode(Encrypter::generateKey('aes-256-cbc'));

        // Control: con solo la clave nueva y sin volver a cifrar, no se puede leer.
        $this->rotateTo($newKey, []);
        try {
            app(CompanyContext::class)->run($company, fn () => ApiIntegration::query()->firstOrFail()->api_secret);
            $this->fail('Sin la clave anterior no debería poder descifrarse.');
        } catch (DecryptException) {
            // esperado
        }

        $this->rotateTo($newKey, [$oldKey]);

        $this->artisan('security:reencrypt')->expectsOutputToContain('cifradas de nuevo: 1')->assertSuccessful();
        $newCipher = (string) DB::table('api_integrations')->value('api_secret');
        $this->assertNotSame($oldCipher, $newCipher);

        // Ya sin la clave anterior, se sigue leyendo.
        $this->rotateTo($newKey, []);
        $integration = app(CompanyContext::class)->run($company, fn () => ApiIntegration::query()->firstOrFail());
        $this->assertSame('secreto-rotar', $integration->api_secret);
        $this->assertSame('llave-rotar', $integration->api_key);
    }

    /**
     * @param  list<string>  $previous
     */
    private function rotateTo(string $key, array $previous): void
    {
        config(['app.key' => $key, 'app.previous_keys' => $previous]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstances();
        Model::encryptUsing(null);
    }
}
