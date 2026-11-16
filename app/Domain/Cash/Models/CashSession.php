<?php

namespace App\Domain\Cash\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use App\Domain\Company\Settings\Preferences;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Turno de caja: apertura → movimientos → cierre con arqueo.
 *
 * @property int $id
 * @property int $cash_register_id
 * @property int $opened_by
 * @property CarbonInterface $opened_at
 * @property string $opening_amount
 * @property int|null $closed_by
 * @property CarbonInterface|null $closed_at
 * @property string|null $expected_cash
 * @property string|null $counted_cash
 * @property string|null $difference
 * @property string|null $difference_reason
 * @property string|null $notes
 * @property string $status abierta|cerrada
 */
class CashSession extends Model
{
    use BelongsToCompany;

    public const OPEN = 'abierta';

    public const CLOSED = 'cerrada';

    protected $guarded = ['id', 'company_id', 'open_register_marker', 'open_user_marker'];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_amount' => 'decimal:2',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function code(): string
    {
        return app(Preferences::class)->code('cash_session_number_prefix', $this->id, (int) $this->getAttribute('company_id'));
    }

    /**
     * @return BelongsTo<CashRegister, $this>
     */
    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id')->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<CashMovement, $this>
     */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class)->orderBy('id');
    }

    /**
     * @return HasMany<CashCount, $this>
     */
    public function counts(): HasMany
    {
        return $this->hasMany(CashCount::class)->orderByDesc('denomination');
    }
}
