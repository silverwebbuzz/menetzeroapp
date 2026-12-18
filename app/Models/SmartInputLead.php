<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone who signed up on /smart-inputs to try bill reading. Not a user:
 * they have no company, location or login, only a verified email.
 */
class SmartInputLead extends Model
{
    protected $fillable = [
        'name', 'company_name', 'email', 'phone', 'email_verified_at',
        'otp_hash', 'otp_expires_at', 'otp_attempts', 'otp_sent_at',
        'consent_at', 'ip', 'user_agent', 'utm_source', 'utm_medium', 'utm_campaign', 'referrer', 'last_seen_at',
    ];

    protected $hidden = ['otp_hash'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'otp_expires_at' => 'datetime',
        'otp_sent_at' => 'datetime',
        'consent_at' => 'datetime',
        'last_seen_at' => 'datetime',
    ];

    public function uploads(): HasMany
    {
        return $this->hasMany(BillUpload::class);
    }

    /** What the visitor sees: everything they have not removed. */
    public function visibleUploads(): HasMany
    {
        return $this->uploads()->whereNull('removed_by_uploader_at');
    }

    /**
     * Bills that use up the allowance. Removed bills count, so removing one
     * does not buy another; failed reads do not, since nothing was read.
     */
    public function billsUsed(): int
    {
        return $this->uploads()->where('status', '!=', BillUpload::STATUS_FAILED)->count();
    }

    public function billsLeft(): int
    {
        return max(0, (int) config('bills.smart_inputs.bills_per_lead') - $this->billsUsed());
    }

    /** Opens a WhatsApp chat; null when the number has too few digits to be real. */
    public function whatsappUrl(): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $this->phone);

        return strlen($digits) >= 8 ? 'https://wa.me/' . $digits : null;
    }

    public function isVerified(): bool
    {
        return $this->email_verified_at !== null;
    }
}
