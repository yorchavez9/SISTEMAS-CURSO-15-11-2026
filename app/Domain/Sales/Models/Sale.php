<?php

namespace App\Domain\Sales\Models;

use App\Domain\Billing\Models\ElectronicDocument;
use App\Domain\Cash\Models\CashSession;
use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Company\Models\Establishment;
use App\Domain\Company\Settings\Preferences;
use App\Domain\Customers\Models\Customer;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Enums\DocumentKind;
use App\Domain\Sales\Enums\DocumentStatus;
use App\Domain\Sales\Enums\PaymentCondition;
use App\Domain\Sales\Enums\PaymentStatus;
use App\Domain\Sales\Enums\SaleStatus;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Venta confirmada. Los importes son string decimal (brick/math).
 *
 * @property int $id
 * @property string $uuid
 * @property int $establishment_id
 * @property int $warehouse_id
 * @property int|null $cash_session_id
 * @property int $customer_id
 * @property int $user_id
 * @property int|null $price_list_id
 * @property int $sale_number
 * @property DocumentKind $document_kind
 * @property DocumentStatus $document_status
 * @property string $currency
 * @property PaymentCondition $payment_condition
 * @property string $igv_rate
 * @property string $op_gravadas
 * @property string $op_exoneradas
 * @property string $op_inafectas
 * @property string $op_exportacion
 * @property string $op_gratuitas
 * @property string $global_discount
 * @property string $total_discount
 * @property string $igv
 * @property string $icbper
 * @property string $rounding
 * @property string $total
 * @property string $paid_amount
 * @property string $balance
 * @property SaleStatus $status
 * @property PaymentStatus $payment_status
 * @property CarbonInterface $issued_at
 * @property CarbonInterface|null $due_date
 * @property CarbonInterface|null $voided_at
 * @property int|null $voided_by
 * @property string|null $void_reason
 * @property string|null $notes
 * @property string $idempotency_key
 * @property CarbonInterface|null $created_at
 */
class Sale extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return [
            'document_kind' => DocumentKind::class,
            'document_status' => DocumentStatus::class,
            'payment_condition' => PaymentCondition::class,
            'status' => SaleStatus::class,
            'payment_status' => PaymentStatus::class,
            'igv_rate' => 'decimal:4',
            'op_gravadas' => 'decimal:2',
            'op_exoneradas' => 'decimal:2',
            'op_inafectas' => 'decimal:2',
            'op_exportacion' => 'decimal:2',
            'op_gratuitas' => 'decimal:2',
            'global_discount' => 'decimal:2',
            'total_discount' => 'decimal:2',
            'igv' => 'decimal:2',
            'icbper' => 'decimal:2',
            'rounding' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'balance' => 'decimal:2',
            'issued_at' => 'datetime',
            'due_date' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    public function code(): string
    {
        return app(Preferences::class)->code('sales_number_prefix', $this->sale_number, (int) $this->getAttribute('company_id'));
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class)->orderBy('line_number');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /**
     * @return HasMany<SaleInstallment, $this>
     */
    public function installments(): HasMany
    {
        return $this->hasMany(SaleInstallment::class)->orderBy('number');
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Establishment, $this>
     */
    public function establishment(): BelongsTo
    {
        return $this->belongsTo(Establishment::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    /**
     * @return MorphOne<ElectronicDocument, $this>
     */
    public function electronicDocument(): MorphOne
    {
        return $this->morphOne(ElectronicDocument::class, 'source')->latestOfMany();
    }

    /**
     * @return BelongsTo<CashSession, $this>
     */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }
}
