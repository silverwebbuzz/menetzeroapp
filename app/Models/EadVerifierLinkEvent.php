<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One view or download through a verifier link. */
class EadVerifierLinkEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['ead_verifier_link_id', 'action', 'ip', 'user_agent'];

    protected $casts = ['created_at' => 'datetime'];

    public function link(): BelongsTo
    {
        return $this->belongsTo(EadVerifierLink::class, 'ead_verifier_link_id');
    }
}
