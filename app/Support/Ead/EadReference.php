<?php

namespace App\Support\Ead;

/**
 * Vocabulary of EAD's MRV workbook (Template v8, 27 Feb 2026) and its
 * Technical Guidance. The lists are copied from the workbook's own drop-downs
 * (sheet 4k and the 2c2 validations) because a value outside them breaks the
 * operator's drop-down in Excel. Only the short labels are copied; the
 * workbook itself is confidential and is uploaded by each company.
 */
final class EadReference
{
    /** Scope 1 CO2 + CH4 per facility per calendar year, Technical Guidance s.3. */
    public const THRESHOLD_TONNES = 25000.0;

    /** Below the threshold but close enough that a bad year would cross it. */
    public const NEAR_THRESHOLD_TONNES = 20000.0;

    /** Template sheet 3g: methane is converted with AR5 100-year GWP. */
    public const CH4_GWP_AR5 = 28.0;

    /** CH4 GWP each stored factor set used, to restate per-gas CO2e at AR5. */
    public const CH4_GWP_BY_VERSION = ['AR4' => 25.0, 'AR5' => 28.0, 'AR6' => 27.9];

    /** Covered sectors, Technical Guidance s.3. Ours: decides the 1b wording. */
    public const COVERED_SECTORS = [
        'power' => 'Power (electricity and water)',
        'oil_gas' => 'Oil & Gas',
        'industry' => 'Industry (manufacturing)',
        'transport' => 'Transport (vehicle fleet)',
        'not_covered' => 'None of these (not a covered sector)',
    ];

    public const OPERATIONAL_STATUSES = [
        'operating' => 'Operating',
        'fully_electric' => 'Operating, runs on electricity only',
        'under_construction' => 'Under construction, not yet operating',
    ];

    /** 2c2 K10 validation list. */
    public const BUSINESS_SECTORS = [
        'Energy', 'Transport', 'Industrial Processes', 'Agriculture', 'Waste', 'Land Use & Forestry', 'Other',
    ];

    /** 4k B3:B10, used by 2c2 K12. */
    public const PRIMARY_ACTIVITIES = [
        'Combustion of fuels', 'Production of coke', 'Metal ore roasting or sintering',
        'Production of iron or steel', 'Production of aluminium', 'Production of cement clinker',
        'Production of glass', 'Other',
    ];

    /** 4k B13:B68 (EU product benchmarks), used by 2c2 D17:D26. */
    public const PRODUCT_CATEGORIES = [
        'Refinery products', 'Coke', 'Sintered ore', 'Hot metal', 'EAF carbon steel', 'EAF high alloy steel',
        'Iron casting', 'Pre-bake anode', '[Primary] Aluminium', 'Grey cement clinker', 'White cement clinker',
        'Lime', 'Dolime', 'Sintered dolime', 'Float glass', 'Bottles and jars of colourless',
        'Bottles and jars of coloured glass', 'Continuous filament glass fibre', 'Facing bricks', 'Pavers',
        'Roof tiles', 'Spray dried powder', 'Mineral wool', 'Plaster', 'Dried secondary gypsum', 'Plasterboard',
        'Short fibre kraft pulp', 'Long fibre kraft pulp', 'Sulphite pulp, thermo-mechanical',
        'Recovered paper pulp', 'Newsprint', 'Uncoated fine paper', 'Coated fine paper', 'Tissue',
        'Testliner and fluting', 'Uncoated carton board', 'Coated carton board', 'Carbon black', 'Nitric acid',
        'Adipic acid', 'Ammonia', 'Steam cracking', 'Aromatics', 'Styrene', 'Phenol/ acetone',
        'Ethylenoxid / Ethylenglykol', 'Vinylchlorid-Monomer (VCM)', 'S-PVC', 'E-PVC', 'Hydrogen',
        'Synthesis gas', 'Soda ash', 'Heat Benchmark', 'Fuel Benchmark', 'Process Emissions', 'Other',
    ];

    /** 4k B71:B73, used by 2c2 J43:J67. */
    public const METHODOLOGY_CALCULATION = 'Calculation-based';

    /** 4k B76:B78, used by 2c2 F75:F99. */
    public const STREAM_FUEL_COMBUSTED = 'Fuel combusted';

    /** Row capacity of each 2c2 table. */
    public const MAX_PRODUCTS = 10;
    public const MAX_SOURCES = 25;
    public const MAX_STREAMS = 25;

    public const CONTACT_FIELDS = [
        'title' => 'Title',
        'first_name' => 'First name',
        'surname' => 'Surname',
        'job_title' => 'Job title',
        'organisation' => 'Organisation (if not the operator)',
        'phone' => 'Telephone',
        'email' => 'Email',
    ];
}
