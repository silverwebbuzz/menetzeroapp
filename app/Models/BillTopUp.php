<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bills bought (or granted) on top of a company's package allowance. */
class BillTopUp extends Model
{
    protected $fillable = ['company_id', 'bills', 'amount', 'currency', 'payment_transaction_id', 'expires_at', 'note'];

    protected $casts = [
        'bills' => 'integer',
        'amount' => 'decimal:2',
        'expires_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class, 'payment_transaction_id');
    }

    public function scopeUnexpired(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }
}
