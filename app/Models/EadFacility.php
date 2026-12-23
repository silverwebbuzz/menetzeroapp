<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * What EAD's MRV workbook asks about one Abu Dhabi site beyond our location
 * record. See the ead_facilities migration.
 */
class EadFacility extends Model
{
    protected $fillable = [
        'company_id', 'location_id',
        'facility_name', 'group_parent', 'economic_licence_no', 'environmental_permit_no',
        'facility_address', 'coordinates', 'description',
        'covered_sector', 'operational_status', 'operations_started_on',
        'business_sector', 'business_sector_other', 'primary_activity', 'products', 'methane_occurs',
        'primary_contact', 'alternative_contact',
        'threshold_explanation', 'electric_explanation', 'estimate_justification',
        'mrv',
    ];

    protected $casts = [
        'products' => 'array',
        'primary_contact' => 'array',
        'alternative_contact' => 'array',
        'methane_occurs' => 'boolean',
        'mrv' => 'array',
        'operations_started_on' => 'date',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function location()
    {
        return $this->belongsTo(Location::class);
    }

    /** One part of the full monitoring plan (sheets 3d1 to 4J). */
    public function mrvPart(string $key, mixed $default = null): mixed
    {
        return ($this->mrv ?? [])[$key] ?? $default;
    }

    /** Products with at least a category, in template order (P01, P02 ...). */
    public function productRows(): array
    {
        return array_values(array_filter(
            $this->products ?? [],
            fn ($row) => filled($row['category'] ?? null)
        ));
    }
}
