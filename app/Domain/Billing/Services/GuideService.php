<?php

namespace App\Domain\Billing\Services;

use App\Domain\Billing\Enums\ElectronicDocumentType;
use App\Domain\Billing\Enums\ElectronicStatus;
use App\Domain\Billing\Enums\TransferReason;
use App\Domain\Billing\Models\DispatchGuide;
use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Billing\Support\IssueDispatcher;
use App\Domain\Catalog\Models\Product;
use App\Domain\Company\Models\DocumentSeries;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Company\Support\CompanyContext;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Inventory\Models\StockTransfer;
use App\Domain\Inventory\Models\StockTransferItem;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Models\Sale;
use App\Domain\Sales\Models\SaleItem;
use App\Models\User;
use App\Rules\IdentityDocumentNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator as ValidatorInstance;

/**
 * Guía de remisión remitente (tipo 09, #156–#169).
 *
 * - Desde una venta (motivo 01), una transferencia entre almacenes de
 *   distintas sucursales (motivo 04) o en blanco.
 * - Transporte público (01): transportista con RUC y registro MTC.
 *   Transporte privado (02): vehículo y conductores, salvo vehículo menor
 *   (indicador M1/L).
 * - Se emite y sigue como cualquier comprobante (estado por ticket).
 */
class GuideService
{
    public const M1L = 'SUNAT_Envio_IndicadorTrasladoVehiculoM1L';

    public function __construct(
        private readonly CompanyContext $context,
        private readonly Preferences $preferences,
        private readonly DocumentLogger $logger,
    ) {}

    /**
     * Valores iniciales del formulario según el origen.
     *
     * @return array<string, mixed>
     */
    public function prefill(?Sale $sale, ?StockTransfer $transfer): array
    {
        $company = $this->context->companyOrFail();
        $base = [
            'source' => null,
            'establishment_id' => $company->default_establishment_id,
            'issue_date' => now()->toDateString(),
            'transfer_date' => now()->toDateString(),
            'delivery_to_carrier_date' => now()->toDateString(),
            'transfer_reason' => '01',
            'transport_mode' => $this->preferences->string('guide_default_transport_mode'),
            'weight_unit' => $this->preferences->string('guide_default_weight_unit'),
            'total_weight' => '',
            'packages' => '',
            'recipient' => ['doc_type' => '6', 'doc_number' => '', 'name' => ''],
            'start' => ['ubigeo' => '', 'address' => '', 'ruc' => '', 'cod_local' => ''],
            'end' => ['ubigeo' => '', 'address' => '', 'ruc' => '', 'cod_local' => ''],
            'items' => [],
        ];

        if ($sale !== null) {
            $establishment = Establishment::query()->find($sale->establishment_id);
            $customer = Customer::withTrashed()->with('fiscalAddress')->find($sale->customer_id);
            $products = Product::withTrashed()->whereIn('id', $sale->items()->pluck('product_id'))->pluck('type', 'id');

            return array_merge($base, [
                'source' => ['type' => 'venta', 'id' => $sale->id, 'label' => $sale->code()],
                'establishment_id' => $sale->establishment_id,
                'transfer_reason' => TransferReason::Sale->value,
                'recipient' => [
                    'doc_type' => $customer?->document_type->value ?? '6',
                    'doc_number' => $customer->document_number ?? '',
                    'name' => $customer->name ?? '',
                ],
                'start' => ['ubigeo' => (string) ($establishment->ubigeo ?? $company->ubigeo), 'address' => (string) ($establishment->address ?? $company->fiscal_address), 'ruc' => '', 'cod_local' => ''],
                'end' => ['ubigeo' => (string) $customer?->fiscalAddress?->ubigeo, 'address' => (string) $customer?->fiscalAddress?->address, 'ruc' => '', 'cod_local' => ''],
                // Solo bienes: los servicios no se trasladan.
                'items' => array_values($sale->items()->get()
                    ->filter(fn (SaleItem $i) => ($products[$i->product_id] ?? 'bien') !== 'servicio')
                    ->map(fn (SaleItem $i) => ['product_id' => $i->product_id, 'code' => $i->code, 'description' => $i->description, 'quantity' => (string) (float) $i->quantity, 'unit' => $i->unit_code])
                    ->all()),
            ]);
        }

        if ($transfer !== null) {
            $from = Warehouse::withTrashed()->with('establishment')->find($transfer->from_warehouse_id);
            $to = Warehouse::withTrashed()->with('establishment')->find($transfer->to_warehouse_id);

            return array_merge($base, [
                'source' => ['type' => 'transferencia', 'id' => $transfer->id, 'label' => $transfer->code()],
                'establishment_id' => $from->establishment_id ?? $base['establishment_id'],
                'transfer_reason' => TransferReason::BetweenEstablishments->value,
                'recipient' => ['doc_type' => '6', 'doc_number' => $company->ruc, 'name' => $company->business_name],
                'start' => ['ubigeo' => (string) $from?->establishment?->ubigeo, 'address' => (string) $from?->establishment?->address, 'ruc' => $company->ruc, 'cod_local' => (string) $from?->establishment?->cod_local],
                'end' => ['ubigeo' => (string) $to?->establishment?->ubigeo, 'address' => (string) $to?->establishment?->address, 'ruc' => $company->ruc, 'cod_local' => (string) $to?->establishment?->cod_local],
                'items' => array_values($transfer->items()->with('product.unit')->get()->map(fn (StockTransferItem $i) => [
                    'product_id' => $i->product_id,
                    'code' => (string) $i->product?->code,
                    'description' => (string) $i->product?->name,
                    'quantity' => (string) (float) $i->quantity,
                    'unit' => (string) ($i->product?->unit->sunat_code ?? 'NIU'),
                ])->all()),
            ]);
        }

        return $base;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function create(User $user, array $input, ?Model $source = null): ElectronicDocument
    {
        $data = $this->validate($input);
        $establishment = Establishment::query()->findOrFail((int) $data['establishment_id']);
        $series = DocumentSeries::query()
            ->where('establishment_id', $establishment->id)
            ->where('document_type', ElectronicDocumentType::DispatchGuide->seriesType())
            ->where('is_active', true)
            ->orderByDesc('is_default')->orderBy('series')
            ->first()
            ?? throw ValidationException::withMessages(['establishment_id' => "La sucursal {$establishment->name} no tiene una serie activa de guía de remisión (p. ej. T001). Créala en Configuración › Series."]);
        $settings = $this->context->companyOrFail()->settingsOrDefault();

        $document = DB::transaction(function () use ($user, $data, $establishment, $series, $settings, $source): ElectronicDocument {
            /** @var array{doc_type: string, doc_number: string, name: string} $recipient */
            $recipient = $data['recipient'];

            $document = ElectronicDocument::create([
                'uuid' => (string) Str::uuid(),
                'establishment_id' => $establishment->id,
                'document_series_id' => $series->id,
                'document_type' => ElectronicDocumentType::DispatchGuide,
                'series' => $series->series,
                'issue_date' => $data['issue_date'],
                'currency' => $settings->default_currency,
                'payment_condition' => 'no_aplica',
                'customer_doc_type' => $recipient['doc_type'],
                'customer_doc_number' => $recipient['doc_number'],
                'customer_name' => mb_strtoupper(trim($recipient['name'])),
                'customer_address' => $data['end']['address'],
                'total' => '0.00',
                'idempotency_key' => (string) Str::uuid(),
                'send_mode' => $settings->auto_send ? 'automatico' : 'manual',
                'status' => ElectronicStatus::Pending,
            ]);

            foreach (array_values($data['items']) as $index => $item) {
                $document->items()->create([
                    'product_id' => $item['product_id'] ?? null,
                    'line_number' => $index + 1,
                    'code' => $item['code'],
                    'description' => $item['description'],
                    'unit_code' => mb_strtoupper($item['unit']),
                    'quantity' => (string) $item['quantity'],
                    'unit_price' => '0',
                    'unit_value' => '0',
                    'igv_affectation' => '10',
                    'base' => '0',
                    'igv' => '0',
                    'total' => '0',
                ]);
            }

            $public = $data['transport_mode'] === '01';
            $m1l = (bool) ($data['vehicle_m1l'] ?? false);

            DispatchGuide::create([
                'electronic_document_id' => $document->id,
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->getKey(),
                'transfer_reason' => $data['transfer_reason'],
                'transport_mode' => $data['transport_mode'],
                'transfer_date' => $data['transfer_date'],
                'delivery_to_carrier_date' => $public ? $data['delivery_to_carrier_date'] : null,
                'total_weight' => (string) $data['total_weight'],
                'weight_unit' => $data['weight_unit'],
                'packages' => filled($data['packages'] ?? null) ? (int) $data['packages'] : null,
                'start_ubigeo' => $data['start']['ubigeo'],
                'start_address' => mb_strtoupper($data['start']['address']),
                'start_ruc' => filled($data['start']['ruc'] ?? null) ? $data['start']['ruc'] : null,
                'start_cod_local' => filled($data['start']['cod_local'] ?? null) ? $data['start']['cod_local'] : null,
                'end_ubigeo' => $data['end']['ubigeo'],
                'end_address' => mb_strtoupper($data['end']['address']),
                'end_ruc' => filled($data['end']['ruc'] ?? null) ? $data['end']['ruc'] : null,
                'end_cod_local' => filled($data['end']['cod_local'] ?? null) ? $data['end']['cod_local'] : null,
                'carrier' => $public ? [
                    'tipo_doc' => '6',
                    'num_doc' => $data['carrier']['ruc'],
                    'razon_social' => mb_strtoupper(trim($data['carrier']['name'])),
                    'nro_mtc' => filled($data['carrier']['mtc'] ?? null) ? $data['carrier']['mtc'] : null,
                ] : null,
                'vehicle' => ! $public && ! $m1l ? [
                    'placa' => mb_strtoupper($data['vehicle']['plate']),
                    'secundarios' => array_values(array_filter(array_map(fn ($p) => mb_strtoupper(trim((string) $p)), $data['vehicle']['secondary'] ?? []))),
                ] : null,
                'drivers' => ! $public && ! $m1l ? $this->drivers($data['drivers']) : null,
                'indicators' => $m1l ? [self::M1L] : null,
            ]);

            $origin = $source instanceof Sale ? " de la venta {$source->code()}" : ($source instanceof StockTransfer ? " de la transferencia {$source->code()}" : '');
            $this->logger->log($document, 'creado', "Guía de remisión {$series->series} creada{$origin} (motivo {$data['transfer_reason']}).", user: $user);

            return $document;
        });

        if ($this->preferences->boolean('billing_enabled')) {
            IssueDispatcher::issue($document);
        }

        return $document;
    }

    /**
     * El primer conductor es el principal; los demás, secundarios (#160).
     *
     * @return list<array{tipo: string, tipo_doc: string, num_doc: string, nombres: string, apellidos: string, licencia: string}>
     */
    private function drivers(mixed $input): array
    {
        $drivers = [];

        foreach (is_array($input) ? array_values($input) : [] as $index => $driver) {
            if (! is_array($driver)) {
                continue;
            }

            $drivers[] = [
                'tipo' => $index === 0 ? 'Principal' : 'Secundario',
                'tipo_doc' => (string) $driver['doc_type'],
                'num_doc' => (string) $driver['doc_number'],
                'nombres' => mb_strtoupper(trim((string) $driver['first_name'])),
                'apellidos' => mb_strtoupper(trim((string) $driver['last_name'])),
                'licencia' => mb_strtoupper(trim((string) $driver['license'])),
            ];
        }

        return $drivers;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validate(array $input): array
    {
        $companyId = $this->context->id();
        $public = ($input['transport_mode'] ?? null) === '01';
        $m1l = (bool) ($input['vehicle_m1l'] ?? false);
        $recipientType = IdentityDocumentType::tryFrom((string) data_get($input, 'recipient.doc_type'));
        $enabled = $this->preferences->list('guide_transfer_reasons');

        $validator = Validator::make($input, [
            'establishment_id' => ['required', 'integer', Rule::exists('establishments', 'id')->where('company_id', $companyId)->where('is_active', true)],
            'issue_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'transfer_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'delivery_to_carrier_date' => [$public ? 'required' : 'nullable', 'date_format:Y-m-d'],
            'transfer_reason' => ['required', Rule::in($enabled)],
            'transport_mode' => ['required', Rule::in(['01', '02'])],
            'vehicle_m1l' => ['boolean'],
            'total_weight' => ['required', 'numeric', 'gt:0', 'max:9999999', 'decimal:0,3'],
            'weight_unit' => ['required', Rule::in(['KGM', 'TNE'])],
            'packages' => ['nullable', 'integer', 'min:1', 'max:999999'],
            'recipient.doc_type' => ['required', Rule::enum(IdentityDocumentType::class)],
            'recipient.doc_number' => ['required', 'string', 'max:15', new IdentityDocumentNumber($recipientType)],
            'recipient.name' => ['required', 'string', 'max:255'],
            'start.ubigeo' => ['required', 'digits:6'],
            'start.address' => ['required', 'string', 'max:255'],
            'start.ruc' => ['nullable', 'digits:11'],
            'start.cod_local' => ['nullable', 'digits:4'],
            'end.ubigeo' => ['required', 'digits:6'],
            'end.address' => ['required', 'string', 'max:255'],
            'end.ruc' => ['nullable', 'digits:11'],
            'end.cod_local' => ['nullable', 'digits:4'],
            'carrier.ruc' => [$public ? 'required' : 'nullable', 'string', new IdentityDocumentNumber(IdentityDocumentType::Ruc)],
            'carrier.name' => [$public ? 'required' : 'nullable', 'string', 'max:255'],
            'carrier.mtc' => ['nullable', 'string', 'max:20'],
            'vehicle.plate' => [! $public && ! $m1l ? 'required' : 'nullable', 'string', 'regex:/^[A-Za-z0-9]{5,8}$/'],
            'vehicle.secondary' => ['nullable', 'array', 'max:2'],
            'vehicle.secondary.*' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{5,8}$/'],
            'drivers' => [! $public && ! $m1l ? 'required' : 'nullable', 'array', 'max:3'],
            'drivers.*.doc_type' => ['required', Rule::in(['1', '4', '7'])],
            'drivers.*.doc_number' => ['required', 'string', 'max:15'],
            'drivers.*.first_name' => ['required', 'string', 'max:100'],
            'drivers.*.last_name' => ['required', 'string', 'max:100'],
            'drivers.*.license' => ['required', 'string', 'min:9', 'max:10'],
            'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.code' => ['required', 'string', 'max:60'],
            'items.*.description' => ['required', 'string', 'max:500'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999', 'decimal:0,4'],
            'items.*.unit' => ['required', 'string', 'max:5'],
        ], [
            'transfer_reason.in' => 'Motivo de traslado no válido o no habilitado para la empresa.',
            'drivers.required' => 'En transporte privado indica al menos un conductor (o marca vehículo menor M1/L).',
        ], [
            'transfer_date' => 'fecha de traslado', 'issue_date' => 'fecha de emisión', 'delivery_to_carrier_date' => 'fecha de entrega al transportista',
            'total_weight' => 'peso total', 'start.ubigeo' => 'ubigeo de partida', 'end.ubigeo' => 'ubigeo de llegada',
            'start.address' => 'dirección de partida', 'end.address' => 'dirección de llegada', 'carrier.ruc' => 'RUC del transportista',
            'carrier.name' => 'razón social del transportista', 'vehicle.plate' => 'placa', 'recipient.doc_number' => 'documento del destinatario',
            'recipient.name' => 'nombre del destinatario', 'drivers.*.license' => 'licencia', 'items' => 'bienes',
        ]);

        $validator->after(function (ValidatorInstance $v) use ($input): void {
            if (($input['transfer_reason'] ?? null) !== TransferReason::BetweenEstablishments->value) {
                return;
            }

            // Entre establecimientos propios: mismo RUC y códigos de local distintos (#159).
            $ruc = $this->context->companyOrFail()->ruc;
            foreach (['start', 'end'] as $point) {
                if (data_get($input, "{$point}.ruc") !== $ruc || blank(data_get($input, "{$point}.cod_local"))) {
                    $v->errors()->add("{$point}.ruc", 'En un traslado entre establecimientos indica el RUC de la empresa y el código de local de partida y de llegada.');
                }
            }

            if (data_get($input, 'start.cod_local') === data_get($input, 'end.cod_local')) {
                $v->errors()->add('end.cod_local', 'El local de llegada debe ser distinto al de partida.');
            }
        });

        return $validator->validate();
    }
}
