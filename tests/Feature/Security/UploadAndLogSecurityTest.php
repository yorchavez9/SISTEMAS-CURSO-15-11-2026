<?php

namespace Tests\Feature\Security;

use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Sales\Enums\DocumentKind;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

/**
 * Subidas maliciosas y redacción de logs (docs/analisis/11 §1 y §3).
 */
class UploadAndLogSecurityTest extends SalesTestCase
{
    use FakesSunatApi;

    private const SECRET = 'SECRETO-LOG-5d2e';

    private const KEY = 'LLAVE-LOG-8c1b';

    private const CERT_PASSWORD = 'CLAVE-PFX-3a9f';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_malicious_product_images_are_rejected_and_valid_ones_get_random_names(): void
    {
        $product = $this->product('IMG-1');
        $url = route('products.images.store', $product->id);

        $malicious = [
            'código PHP con extensión .jpg' => UploadedFile::fake()->createWithContent('foto.jpg', '<?php system($_GET["c"]); ?>'),
            'SVG con script' => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'),
            'ejecutable' => UploadedFile::fake()->create('virus.exe', 10),
            'doble extensión' => UploadedFile::fake()->createWithContent('foto.jpg.php', '<?php echo 1; ?>'),
            'HTML' => UploadedFile::fake()->createWithContent('pagina.html', '<html><script>alert(1)</script></html>'),
            'demasiado grande' => UploadedFile::fake()->image('enorme.jpg', 100, 100)->size(3000),
            'dimensiones excesivas' => UploadedFile::fake()->image('ancha.jpg', 5000, 100),
        ];

        foreach ($malicious as $case => $file) {
            $this->actingAs($this->admin)->post($url, ['image' => $file])->assertSessionHasErrors('image', null, 'default');
            $this->assertSame([], Storage::disk('public')->allFiles(), "Se guardó un archivo: {$case}");
        }

        $this->actingAs($this->admin)->post($url, ['image' => UploadedFile::fake()->image('../../../etc/passwd.png', 200, 200)])->assertSessionHasNoErrors();
        $files = Storage::disk('public')->allFiles();
        $this->assertCount(1, $files);
        $this->assertStringStartsWith("companies/{$this->company->uuid}/products/{$product->id}/", $files[0]);
        $this->assertStringNotContainsString('passwd', $files[0], 'El nombre original no se usa.');
        $this->assertMatchesRegularExpression('/\/[A-Za-z0-9]{40}\.png$/', $files[0]);
    }

    public function test_certificates_are_validated_and_never_stored(): void
    {
        $this->connectIntegration($this->company, self::KEY, self::SECRET);
        Http::fake(["{$this->apiBase}/*" => Http::response($this->ok(['certificado' => ['cargado' => true]]))]);
        $url = route('configuration.certificates.store');

        foreach ([
            'script.php' => UploadedFile::fake()->createWithContent('cert.php', '<?php echo 1;'),
            'doble extensión' => UploadedFile::fake()->createWithContent('cert.pfx.php', 'x'),
            'ejecutable' => UploadedFile::fake()->create('cert.exe', 5),
            'demasiado grande' => UploadedFile::fake()->create('cert.pfx', 2048),
        ] as $case => $file) {
            $this->actingAs($this->admin)->post($url, ['certificate' => $file, 'password' => self::CERT_PASSWORD])
                ->assertSessionHasErrors('certificate', null, 'default');
        }
        Http::assertNothingSent();

        $this->actingAs($this->admin)->post($url, ['certificate' => UploadedFile::fake()->createWithContent('empresa.pfx', 'contenido-pfx'), 'password' => self::CERT_PASSWORD])
            ->assertSessionHasNoErrors();
        Http::assertSentCount(1);

        // Ni el archivo ni la contraseña quedan en el servidor del sistema.
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertDatabaseMissing('certificates', ['api_message' => self::CERT_PASSWORD]);
        foreach (['certificates', 'activity_log', 'api_connection_logs', 'document_logs'] as $table) {
            $this->assertStringNotContainsString(self::CERT_PASSWORD, (string) json_encode(DB::table($table)->get()), "La contraseña quedó en {$table}");
        }
    }

    public function test_logs_never_contain_credentials_passwords_or_webhook_tokens(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e->level.' '.$e->message.' '.json_encode($e->context);
        });

        $integration = $this->connectIntegration($this->company, self::KEY, self::SECRET);
        $this->inContext(fn () => app(Preferences::class)->update($this->company, $this->admin, ['billing_enabled' => true]));

        Http::fake([
            "{$this->apiBase}/facturas" => Http::response($this->ok(['id' => 5, 'serie' => 'F001', 'correlativo' => 1, 'sunat_status' => 'enviado']), 201),
            "{$this->apiBase}/facturas/5" => Http::response($this->ok(['id' => 5, 'serie' => 'F001', 'correlativo' => 1, 'sunat_status' => 'aceptado'])),
            "{$this->apiBase}/empresa/certificado" => Http::response(['estado' => 'error', 'mensaje' => 'Credenciales de API inválidas.'], 401),
            "{$this->apiBase}/*" => Http::response('x', 200, ['Content-Type' => 'application/octet-stream']),
        ]);

        // Emisión completa (POST, GET de estado y descargas).
        $product = $this->product('LOG-1');
        $this->withStock($product, '5');
        $this->openSession();
        $sale = $this->confirm($this->saleData($product, '1', [
            'document_kind' => DocumentKind::Invoice, 'customer_id' => $this->rucCustomer->id, 'payments' => $this->cashPayment('10.00'),
        ]));
        $document = $this->inContext(fn () => ElectronicDocument::query()->where('source_id', $sale->id)->firstOrFail());
        $this->actingAs($this->admin)->post("/comprobantes/{$document->id}/consultar");

        // Error 401 de la API al subir un certificado (con su contraseña).
        $this->actingAs($this->admin)->post(route('configuration.certificates.store'), [
            'certificate' => UploadedFile::fake()->createWithContent('empresa.pfx', 'pfx'), 'password' => self::CERT_PASSWORD,
        ]);

        // Webhook con su token en la URL.
        $this->actingAs($this->admin)->post('/configuracion/integracion/webhook');
        $hook = (string) session('webhook_url');
        $this->postJson((string) parse_url($hook, PHP_URL_PATH), ['comprobante_id' => 5])->assertStatus(202);
        $token = basename((string) parse_url($hook, PHP_URL_PATH));

        // Cambio de credenciales desde el formulario.
        $this->actingAs($this->admin)->put(route('configuration.integration.update'), [
            'base_url' => $this->apiBase, 'api_key' => self::KEY.'-nueva', 'api_secret' => self::SECRET.'-nuevo',
        ]);

        $encrypted = (string) DB::table('api_integrations')->where('id', $integration->id)->value('api_secret');
        $this->assertNotEmpty($logged, 'La prueba debe observar mensajes de log.');
        $all = implode("\n", $logged);
        foreach ([self::SECRET, self::KEY, self::CERT_PASSWORD, $token, $encrypted, 'X-Api-Secret', 'X-Api-Key'] as $needle) {
            $this->assertStringNotContainsString($needle, $all, 'Un valor sensible apareció en los logs.');
        }
        $this->assertNotSame(self::SECRET, $encrypted, 'El secret se guarda cifrado.');
    }
}
