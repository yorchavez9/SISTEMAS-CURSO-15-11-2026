<?php

namespace App\Domain\Billing\Models;

use App\Domain\Company\Concerns\BelongsToCompany;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $number
 * @property string $amount
 * @property CarbonInterface $due_date
 */
class ElectronicDocumentInstallment extends Model
{
    use BelongsToCompany;

    protected $guarded = ['id', 'company_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'due_date' => 'date'];
    }
}
