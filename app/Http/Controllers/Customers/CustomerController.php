<?php

namespace App\Http\Controllers\Customers;

use App\Domain\Catalog\Models\PriceList;
use App\Domain\Company\Models\ApiIntegration;
use App\Domain\Customers\Enums\IdentityDocumentType;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\CustomerAddress;
use App\Domain\Customers\Services\CustomerService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Customers\SaveCustomerRequest;
use App\Http\Support\ListQuery;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function __construct(private readonly CustomerService $customers) {}

    public function index(Request $request): Response
    {
        $query = ListQuery::from($request, ['name', 'document_number', 'created_at'], 'name', filterKeys: ['type', 'status']);
        $type = IdentityDocumentType::tryFrom((string) ($query->filters['type'] ?? ''));

        $customers = Customer::query()
            ->with('fiscalAddress:id,customer_id,address')
            ->when($query->search, fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', $query->likePattern())
                ->orWhere('trade_name', 'like', $query->likePattern())
                ->orWhere('document_number', 'like', $query->likePattern())))
            ->when($type, fn (Builder $q) => $q->where('document_type', $type))
            ->when(($query->filters['status'] ?? null) === 'activos', fn (Builder $q) => $q->where('is_active', true))
            ->when(($query->filters['status'] ?? null) === 'inactivos', fn (Builder $q) => $q->where('is_active', false))
            ->orderBy($query->sort, $query->direction)
            ->paginate($query->perPage)
            ->withQueryString()
            ->through(fn (Customer $c) => [
                'id' => $c->id,
                'document_type' => $c->document_type->value,
                'document_label' => $c->document_type->shortLabel(),
                'document_number' => $c->document_number,
                'name' => $c->name,
                'trade_name' => $c->trade_name,
                'email' => $c->email,
                'phone' => $c->phone,
                'address' => $c->fiscalAddress?->address,
                'is_active' => $c->is_active,
                'verified' => $c->verified_at !== null,
                'is_final_consumer' => $c->isFinalConsumer(),
            ]);

        return Inertia::render('customers/index', [
            'customers' => $customers,
            'query' => $query->toArray(),
            'documentTypes' => IdentityDocumentType::options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('customers/form', $this->formProps(null));
    }

    public function store(SaveCustomerRequest $request): RedirectResponse|JsonResponse
    {
        $customer = $this->customers->create($this->user($request), $request->toCreateData(), $request->addresses());

        // Alta rápida desde el POS: devuelve el cliente para seleccionarlo.
        if ($request->expectsJson()) {
            return response()->json(['customer' => CustomerSearchController::present($customer)], 201);
        }

        $this->toast("Cliente {$customer->name} registrado.");

        return to_route('customers.index');
    }

    public function edit(int $customer): Response
    {
        return Inertia::render('customers/form', $this->formProps(Customer::query()->with('addresses')->findOrFail($customer)));
    }

    public function update(SaveCustomerRequest $request, int $customer): RedirectResponse
    {
        $this->customers->update($this->user($request), Customer::query()->findOrFail($customer), $request->toData(), $request->addresses());
        $this->toast('Cliente actualizado.');

        return to_route('customers.index');
    }

    public function toggle(Request $request, int $customer): RedirectResponse
    {
        $this->authorizeManage($request);
        $model = Customer::query()->findOrFail($customer);
        $this->customers->setActive($this->user($request), $model, ! $model->is_active);
        $this->toast($model->is_active ? 'Cliente activado.' : 'Cliente desactivado.');

        return back();
    }

    public function destroy(Request $request, int $customer): RedirectResponse
    {
        $this->authorizeManage($request);
        $this->customers->delete($this->user($request), Customer::query()->findOrFail($customer));
        $this->toast('Cliente eliminado.');

        return to_route('customers.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function formProps(?Customer $customer): array
    {
        return [
            'customer' => $customer === null ? null : [
                'id' => $customer->id,
                'document_type' => $customer->document_type->value,
                'document_number' => $customer->document_number,
                'name' => $customer->name,
                'trade_name' => $customer->trade_name,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'price_list_id' => $customer->price_list_id,
                'credit_limit' => $customer->credit_limit,
                'credit_days' => $customer->credit_days,
                'taxpayer_status' => $customer->taxpayer_status,
                'taxpayer_condition' => $customer->taxpayer_condition,
                'verified_at' => $customer->verified_at?->toIso8601String(),
                'is_final_consumer' => $customer->isFinalConsumer(),
                'addresses' => $customer->addresses->map(fn (CustomerAddress $a) => [
                    'address' => $a->address,
                    'ubigeo' => $a->ubigeo,
                    'is_fiscal' => $a->is_fiscal,
                ])->values(),
            ],
            'documentTypes' => IdentityDocumentType::options(),
            'priceLists' => PriceList::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'canLookup' => ApiIntegration::query()->exists(),
        ];
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless($request->user()?->can('customers.manage'), 403);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
