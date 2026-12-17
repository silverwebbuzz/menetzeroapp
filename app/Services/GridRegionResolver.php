<?php

namespace App\Services;

use App\Models\EmissionFactor;
use App\Models\Location;

/**
 * Which emirate's grid factor applies to a location's electricity.
 *
 * The Quick Input electricity form has no region field, so before this every
 * entry fell through to the UAE average and the Dubai and Abu Dhabi factors
 * were never selected. Each emirate has its own utility and a very different
 * grid intensity, so the location decides.
 *
 * locations.city is free text and is checked first, because one company can
 * have sites in several emirates; companies.emirate is the fallback. A region
 * is only returned when a factor exists for it -- otherwise the selector would
 * drop the region filter and could land on another emirate's default.
 */
class GridRegionResolver
{
    public const NATIONAL = 'UAE';

    // Matched as substrings of the lower-cased city, first emirate wins.
    private const CITY_KEYWORDS = [
        'Abu Dhabi' => ['abu dhabi', 'al ain', 'mussafah', 'ruwais', 'al dhafra', 'madinat zayed'],
        'Dubai' => ['dubai', 'jebel ali', 'hatta'],
        'Sharjah' => ['sharjah', 'khor fakkan', 'kalba'],
        'Ajman' => ['ajman'],
        'Umm Al Quwain' => ['umm al quwain'],
        'Ras Al Khaimah' => ['ras al khaimah'],
        'Fujairah' => ['fujairah'],
    ];

    public function emirateFor(?Location $location): ?string
    {
        if (!$location) {
            return null;
        }

        $city = strtolower(trim((string) $location->city));
        if ($city !== '') {
            foreach (self::CITY_KEYWORDS as $emirate => $keywords) {
                foreach ($keywords as $keyword) {
                    if (str_contains($city, $keyword)) {
                        return $emirate;
                    }
                }
            }
        }

        return $location->company?->emirate ?: null;
    }

    public function regionFor(int $emissionSourceId, ?Location $location): string
    {
        return $this->regionForEmirate($emissionSourceId, $this->emirateFor($location));
    }

    /** Same rule, for an emirate known some other way (a bill's supplier). */
    public function regionForEmirate(int $emissionSourceId, ?string $emirate): string
    {
        if ($emirate === null || $emirate === '') {
            return self::NATIONAL;
        }

        $hasFactor = EmissionFactor::where('emission_source_id', $emissionSourceId)
            ->where('region', $emirate)
            ->where('is_active', true)
            ->exists();

        return $hasFactor ? $emirate : self::NATIONAL;
    }
}
