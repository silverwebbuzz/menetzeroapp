<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The full monitoring plan (sheets 3d1 to 4J) for one site and year. See the migration. */
class EadFullMrvAddOn extends Model
{
    public const PURCHASE = 'purchase';
    public const CONSULTANT_PURCHASE = 'consultant_purchase';
    public const ADMIN_GRANT = 'admin_grant';

    protected $table = 'ead_full_mrv_addons';

    protected $fillable = [
        'company_id', 'location_id', 'year', 'amount', 'currency', 'source',
        'paid_by_company_id', 'payment_transaction_id', 'granted_by_admin_id', 'note',
    ];

    protected $casts = [
        'year' => 'integer',
        'amount' => 'decimal:2',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'paid_by_company_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id');
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            self::PURCHASE => 'Bought online',
            self::CONSULTANT_PURCHASE => 'Bought by consultant' . ($this->payer ? " ({$this->payer->name})" : ''),
            self::ADMIN_GRANT => 'Granted by MENetZero',
            default => $this->source,
        };
    }
}
