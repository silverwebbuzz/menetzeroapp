<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A no-login link (/bill_test/{token}) that lets one client try AI bill
 * reading. Created and switched off with `php artisan bill-test:link`.
 */
class BillTestLink extends Model
{
    protected $fillable = ['name', 'token', 'daily_limit', 'is_active', 'last_used_at'];

    protected $casts = [
        'is_active' => 'boolean',
        'daily_limit' => 'integer',
        'last_used_at' => 'datetime',
    ];

    public function uploads(): HasMany
    {
        return $this->hasMany(BillUpload::class);
    }

    public function dailyLimit(): int
    {
        return $this->daily_limit ?? (int) config('bills.test.daily_limit');
    }

    public function uploadsToday(): int
    {
        return $this->uploads()->where('created_at', '>=', now()->startOfDay())->count();
    }
}
