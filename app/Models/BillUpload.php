<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One uploaded bill. `extraction` is what the model read and is never
 * overwritten; a reviewer's corrections go to `reviewed_data`, so the pair
 * shows where the model was wrong.
 */
class BillUpload extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_EXTRACTED = 'extracted';
    public const STATUS_FAILED = 'failed';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'bill_test_link_id', 'smart_input_lead_id', 'company_id', 'user_id', 'location_id', 'fiscal_year', 'original_name', 'disk', 'path', 'mime_type', 'size_bytes', 'sha256',
        'uploaded_by', 'uploader_ip', 'status', 'extraction', 'reviewed_data', 'calculation', 'error',
        'model', 'input_tokens', 'output_tokens', 'cache_write_tokens', 'cache_read_tokens', 'cost_usd',
        'duration_ms', 'extracted_at', 'reviewer_name', 'review_notes', 'reviewed_at', 'removed_by_uploader_at',
        'saved_entry_ids', 'saved_at',
    ];

    protected $casts = [
        'extraction' => 'array',
        'reviewed_data' => 'array',
        'calculation' => 'array',
        'saved_entry_ids' => 'array',
        'saved_at' => 'datetime',
        'fiscal_year' => 'integer',
        'cost_usd' => 'decimal:6',
        'extracted_at' => 'datetime',
        'reviewed_at' => 'datetime',
        'removed_by_uploader_at' => 'datetime',
    ];

    /** A bill that has been read, or is being read, uses up allowance; a failed read does not. */
    public function scopeCountsTowardsAllowance($query)
    {
        return $query->where('status', '!=', self::STATUS_FAILED);
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(BillTestLink::class, 'bill_test_link_id');
    }

    public function smartInputLead(): BelongsTo
    {
        return $this->belongsTo(SmartInputLead::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /** Saved into the company's emissions; the values can no longer be changed here. */
    public function isSaved(): bool
    {
        return $this->saved_at !== null;
    }

    /**
     * Make a saved bill editable again once every entry it wrote has been
     * deleted in Measure, e.g. because it was saved to the wrong location.
     */
    public function reopenIfEntriesDeleted(): void
    {
        if ($this->isSaved() && !MeasurementData::whereIn('id', $this->saved_entry_ids ?? [])->exists()) {
            $this->update(['saved_at' => null, 'saved_entry_ids' => null, 'status' => self::STATUS_EXTRACTED]);
        }
    }

    /** The bill as it currently stands: the reviewer's version once there is one. */
    public function data(): ?array
    {
        return $this->reviewed_data ?? $this->extraction;
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime_type, 'image/');
    }

    public function canReview(): bool
    {
        return in_array($this->status, [self::STATUS_EXTRACTED, self::STATUS_APPROVED, self::STATUS_REJECTED], true);
    }
}
