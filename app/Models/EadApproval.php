<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Operator sign-off on one site's EAD workbook for one year. See the migration. */
class EadApproval extends Model
{
    public const PENDING = 'pending';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';
    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'company_id', 'location_id', 'year', 'token_hash',
        'approver_name', 'approver_email', 'approver_job_title', 'requested_by', 'expires_at',
        'workbook_disk', 'workbook_path', 'workbook_sha256', 'data_hash', 'total_tonnes',
        'status', 'decided_at', 'decided_name', 'decision_note', 'decided_ip', 'decided_user_agent',
    ];

    protected $casts = [
        'year' => 'integer',
        'expires_at' => 'datetime',
        'decided_at' => 'datetime',
        'total_tonnes' => 'float',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function isExpired(): bool
    {
        return $this->status === self::PENDING && $this->expires_at->isPast();
    }
}
