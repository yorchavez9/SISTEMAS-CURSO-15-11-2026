<?php

namespace Tests\Feature\Security;

use App\Domain\Billing\Enums\BatchKind;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Models\SunatBatch;
use App\Domain\Billing\Services\WebhookService;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\PriceList;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Company\Models\ApiSyncLog;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Domain\Inventory\Models\InventoryAdjustment;
use App\Domain\Inventory\Models\ProductStock;
use App\Domain\Inventory\Services\TransferService;
use App\Domain\Reports\Models\ReportExport;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Security\SystemRole;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\Feature\Sales\SalesTestCase;
use Tests\Support\FakesSunatApi;

/**
 * Pruebas paramétricas sobre TODAS las rutas (docs/analisis/11 §3):
 *
 * 1. Aislamiento: el administrador de otra empresa (con todos los permisos)
 *    recorre cada ruta con los IDs de la empresa víctima. Ninguna respuesta
 *    puede mostrar sus datos y ninguna tabla de la víctima puede cambiar.
 * 2. Secretos: el administrador de la víctima recorre cada pantalla; ninguna
 *    respuesta contiene el API SECRET, la API KEY, el token del webhook ni
 *    hashes de contraseña.
 * 3. Parámetros hostiles en listados y filtros: nunca un error 500.
 */
class RouteSecurityTest extends SalesTestCase
{
    use FakesSunatApi;

    private const MARK = 'VICTIMA7Q';

    private const SECRET = 'SECRETO-NO-EXPONER-91f3';

    private const KEY = 'LLAVE-NO-EXPONER-77aa';

    /** Rutas públicas o de autenticación: fuera del alcance de estas pruebas. */
    private const SKIP_PREFIXES = ['_', 'storage', 'up', 'webhooks', 'login', 'logout', 'register', 'forgot-password', 'reset-password', 'email', 'user/', 'two-factor', 'passkeys', 'settings', 'empresas'];

    private string $webhookToken;

    /** @var array<string, int|string> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Http::fake(['*' => Http::response(['estado' => 'exito', 'mensaje' => 'OK', 'datos' => []])]);
        $this->buildVictimWorld();
    }

    private function buildVictimWorld(): void
    {
        $integration = $this->connectIntegration($this->company, self::KEY, self::SECRET);
        $this->webhookToken = $this->inContext(fn () => app(WebhookService::class)->enable($integration, $this->admin));

        $this->inContext(fn () => $this->rucCustomer->forceFill(['name' => 'CLIENTE '.self::MARK])->save());
        $product = $this->product('VIC-1');
        $this->inContext(fn () => $product->forceFill(['name' => 'PRODUCTO '.self::MARK])->save());
        $this->withStock($product, '20');
        $session = $this->openSession();
        $sale = $this->confirm($this->saleData($product, '1', [
            'document_kind' => DocumentKind::Invoice,
            'customer_id' => $this->rucCustomer->id,
            'payments' => $this->cashPayment('10.00'),
        ]));

        $this->actingAs($this->admin)->post(route('inventory.adjustments.store'), [
            'warehouse_id' => $this->main->id, 'kind' => 'entrada', 'reason' => 'inventario_inicial', 'approve_now' => false,
            'items' => [['product_id' => $product->id, 'quantity' => '1', 'unit_cost' => '1']],
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('admin.roles.store'), ['name' => 'Rol '.self::MARK, 'permissions' => []])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post('/reportes/ventas/exportar', ['format' => 'xlsx'])->assertSessionHasNoErrors();
        $member = $this->companyUser(SystemRole::Seller, $this->company);
        $member->forceFill(['name' => 'USUARIO '.self::MARK])->save();

        $this->ids = $this->inContext(function () use ($product, $session, $sale, $member) {
            $transfer = app(TransferService::class)->create($this->admin, $this->main, $this->secondary, null, [['product_id' => $product->id, 'quantity' => '1']], sendNow: false);

            return [
                'document' => ElectronicDocument::query()->where('source_id', $sale->id)->value('id'),
                'sale' => $sale->id,
                'product' => $product->id,
                'customer' => $this->rucCustomer->id,
                'session' => $session->id,
                'register' => $this->register->id,
                'method' => $this->cashMethod()->id,
                'category' => Category::create(['name' => 'CATEGORIA '.self::MARK])->id,
                'priceList' => PriceList::create(['name' => 'LISTA '.self::MARK])->id,
                'image' => ProductImage::create(['product_id' => $product->id, 'path' => 'x/'.self::MARK.'.jpg'])->id,
                'batch' => SunatBatch::create(['kind' => BatchKind::Voiding->value, 'reference_date' => now()->toDateString(), 'idempotency_key' => (string) Str::uuid(), 'send_mode' => 'automatico', 'status' => 'por_emitir'])->id,
                'log' => ApiSyncLog::create(['scope' => 'empresa', 'status' => 'borrador'])->id,
                'adjustment' => InventoryAdjustment::query()->value('id'),
                'transfer' => $transfer->id,
                'warehouse' => $this->secondary->id,
                'establishment' => Establishment::query()->where('cod_local', '0001')->value('id'),
                'series' => DocumentSeries::query()->value('id'),
                'stock' => ProductStock::query()->value('id'),
                'role' => Role::query()->where('name', 'Rol '.self::MARK)->value('id'),
                'user' => $member->id,
                'export' => ReportExport::query()->value('uuid'),
            ];
        });

        foreach ($this->ids as $name => $id) {
            $this->assertNotNull($id, "Falta el recurso de prueba «{$name}».");
        }
    }

    /**
     * @return list<Route>
     */
    private function appRoutes(): array
    {
        $routes = [];
        foreach (app('router')->getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if ($uri === '/' || Str::startsWith($uri, self::SKIP_PREFIXES)) {
                continue;
            }
            $routes[] = $route;
        }

        return $routes;
    }

    private function url(Route $route): ?string
    {
        $uri = $route->uri();
        foreach ($route->parameterNames() as $name) {
            $value = match ($name) {
                'kind' => str_contains($uri, 'notas') ? 'credito' : 'xml',
                'report' => 'ventas',
                default => $this->ids[$name] ?? null,
            };
            if ($value === null) {
                return null;
            }
            $uri = (string) preg_replace('/\{'.$name.'\??\}/', (string) $value, $uri);
        }

        return '/'.ltrim($uri, '/');
    }

    /**
     * Huella de todo lo que pertenece a la empresa víctima.
     */
    private function fingerprint(): string
    {
        $companyId = $this->company->id;
        $memberIds = DB::table('company_user')->where('company_id', $companyId)->pluck('user_id');
        $parts = [];

        foreach (Schema::getTableListing() as $table) {
            $table = str_contains($table, '.') ? substr($table, strpos($table, '.') + 1) : $table;
            if (Schema::hasColumn($table, 'company_id')) {
                $parts[$table] = DB::table($table)->where('company_id', $companyId)->get()->toJson();
            }
        }
        $parts['users'] = DB::table('users')->whereIn('id', $memberIds)->get()->toJson();

        return md5((string) json_encode($parts));
    }

    public function test_another_companys_admin_cannot_read_or_change_any_resource(): void
    {
        $attacker = $this->companyUser();
        $baseline = $this->fingerprint();
        $checked = 0;
        $failures = [];

        foreach ($this->appRoutes() as $route) {
            if ($route->parameterNames() === []) {
                continue;
            }
            $url = $this->url($route);
            if ($url === null) {
                $failures[] = "{$route->uri()}: parámetro sin recurso de prueba";

                continue;
            }

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->actingAs($attacker)->call($method, $url);
                $status = $response->getStatusCode();
                $checked++;

                if (str_contains((string) $response->getContent(), self::MARK)) {
                    $failures[] = "{$method} {$url}: la respuesta muestra datos de la otra empresa ({$status})";
                }
                // `{report}` es una clave del catálogo (global), no un recurso de
                // la empresa: el atacante ve sus propios datos (sin la marca).
                $tenantResource = array_diff($route->parameterNames(), ['report']) !== [];
                if ($tenantResource && $method === 'GET' && $status >= 200 && $status < 300) {
                    $failures[] = "{$method} {$url}: respondió {$status}";
                }
                if ($status >= 500) {
                    $failures[] = "{$method} {$url}: error {$status}";
                }
                if ($this->fingerprint() !== $baseline) {
                    $failures[] = "{$method} {$url}: modificó datos de la otra empresa ({$status})";
                    $baseline = $this->fingerprint();
                }
            }
        }

        $this->assertGreaterThan(60, $checked);
        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_list_pages_ignore_foreign_ids_in_filters(): void
    {
        $attacker = $this->companyUser();
        $query = http_build_query([
            'sucursal' => $this->ids['establishment'], 'establishment_id' => $this->ids['establishment'],
            'customer_id' => $this->ids['customer'], 'cliente' => $this->ids['customer'], 'product_id' => $this->ids['product'],
            'warehouse_id' => $this->ids['warehouse'], 'almacen' => $this->ids['warehouse'], 'categoria' => $this->ids['category'],
            // Búsquedas que coinciden con datos de la víctima (sin la marca:
            // la URL de la petición vuelve en la página).
            'q' => 'VIC-1', 'search' => '20131312955', 'buscar' => 'CLIENTE', 'producto' => 'VIC-1',
        ]);
        $failures = [];

        foreach ($this->appRoutes() as $route) {
            if ($route->parameterNames() !== [] || ! in_array('GET', $route->methods(), true)) {
                continue;
            }
            $response = $this->actingAs($attacker)->get('/'.ltrim($route->uri(), '/').'?'.$query);
            if (str_contains((string) $response->getContent(), self::MARK)) {
                $failures[] = "GET {$route->uri()}: muestra datos de la otra empresa";
            }
            if ($response->getStatusCode() >= 500) {
                $failures[] = "GET {$route->uri()}: error {$response->getStatusCode()}";
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_no_page_exposes_credentials_or_password_hashes(): void
    {
        $encrypted = (string) DB::table('api_integrations')->where('company_id', $this->company->id)->value('api_secret');
        $forbidden = [self::SECRET, self::KEY, $this->webhookToken, hash('sha256', $this->webhookToken), $encrypted, '$2y$'];
        $forbiddenKeys = ['api_secret', 'api_key', 'password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'webhook_token_hash', 'sol_pass', 'client_secret'];
        $failures = [];
        $pages = 0;

        foreach ($this->appRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ($url = $this->url($route)) === null) {
                continue;
            }
            $response = $this->actingAs($this->admin)->get($url);
            $content = (string) $response->getContent();
            $pages++;

            foreach ($forbidden as $needle) {
                if ($needle !== '' && str_contains($content, $needle)) {
                    $failures[] = "GET {$url}: contiene un valor secreto";
                }
            }

            if (preg_match('#<script data-page="app" type="application/json">(.*?)</script>#s', $content, $m) === 1) {
                $keys = [];
                $this->collectKeys(json_decode(html_entity_decode($m[1]), true) ?? [], $keys);
                foreach (array_intersect($forbiddenKeys, $keys) as $key) {
                    $failures[] = "GET {$url}: prop prohibida «{$key}»";
                }
            }
        }

        $this->assertGreaterThan(40, $pages);
        $this->assertSame([], $failures, implode("\n", $failures));
    }

    public function test_hostile_query_parameters_never_cause_server_errors(): void
    {
        $hostile = [
            'sort' => 'id;DROP TABLE sales', 'orden' => "name' OR '1'='1", 'direction' => 'desc,(select 1)', 'dir' => 'sideways',
            'page' => '-1', 'per_page' => '999999999', 'desde' => '2026-13-45', 'hasta' => 'mañana', 'sucursal' => 'abc',
            'estado' => ['a' => 'b'], 'tipo' => '<script>alert(1)</script>', 'q' => str_repeat('%', 300), 'tipos' => 'no-es-lista',
        ];
        $failures = [];

        foreach ($this->appRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ($url = $this->url($route)) === null) {
                continue;
            }
            $response = $this->actingAs($this->admin)->get($url.'?'.http_build_query($hostile));
            if ($response->getStatusCode() >= 500) {
                $failures[] = "GET {$url}: error {$response->getStatusCode()}";
            }
            if (str_contains((string) $response->getContent(), '<script>alert(1)</script>')) {
                $failures[] = "GET {$url}: refleja HTML sin escapar";
            }
        }

        $this->assertSame([], $failures, implode("\n", $failures));
    }

    /**
     * @param  array<mixed>  $data
     * @param  list<string>  $keys
     */
    private function collectKeys(array $data, array &$keys): void
    {
        foreach ($data as $key => $value) {
            if (is_string($key)) {
                $keys[] = $key;
            }
            if (is_array($value)) {
                $this->collectKeys($value, $keys);
            }
        }
    }
}
