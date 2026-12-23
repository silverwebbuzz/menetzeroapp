<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A blank EAD MRV workbook a company uploaded; the latest one is used. */
class EadTemplateUpload extends Model
{
    protected $fillable = [
        'company_id', 'uploaded_by', 'disk', 'path', 'original_name', 'size_bytes', 'sha256',
    ];

    public static function latestFor(int $companyId): ?self
    {
        return static::where('company_id', $companyId)->latest('id')->first();
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
