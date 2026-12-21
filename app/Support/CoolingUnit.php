<?php

namespace App\Support;

/**
 * The unit district cooling is measured in: the ton-hour, stored as "TRh".
 *
 * Bills, spreadsheets and our own older template also write it as RT, RTh or
 * "ton-hours". RT strictly means capacity, but nobody can be billed emissions
 * on a capacity, so a consumption quantity labelled RT is ton-hours.
 */
class CoolingUnit
{
    public const TON_HOUR = 'TRh';

    /** kWh of cooling delivered in one ton-hour. */
    public const KWH_PER_TON_HOUR = 3.5168525;

    private const TON_HOUR_PATTERN = '/^((rt|tr)([ -]?hr?s?)?|(refrigeration[ -]?)?ton(ne)?s?[ -]?h(ou)?rs?|refrigeration[ -]ton(ne)?s?)$/i';

    /** TRh for any spelling of ton-hours; every other unit unchanged. */
    public static function normalise(?string $unit): ?string
    {
        return $unit !== null && preg_match(self::TON_HOUR_PATTERN, trim($unit)) === 1
            ? self::TON_HOUR
            : $unit;
    }

    /** Whether a factor or entry is purchased cooling, as opposed to heat or steam. */
    public static function isCooling(?string $sourceSlug, ?string $energyType): bool
    {
        return $sourceSlug === 'heat-steam-cooling' && strcasecmp(trim((string) $energyType), 'Cooling') === 0;
    }
}
