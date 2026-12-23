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

    // --- Full MRV (sheets 3d1 to 4J) ----------------------------------------

    /**
     * Source stream classes (TG Step 5, template 3d1 B6). Each limit is
     * "jointly less than X t or Y % of the total, up to Z t, whichever is higher".
     * [floor tonnes, share of total, cap tonnes]
     */
    public const DE_MINIMIS_LIMIT = [1000.0, 0.02, 20000.0];
    public const MINOR_LIMIT = [5000.0, 0.10, 100000.0];
    public const STREAM_CATEGORIES = ['Major', 'Minor', 'De minimis'];

    /** Maximum permissible uncertainty of activity data per tier (TG Step 5 and 6). */
    public const TIER_UNCERTAINTY = [1 => 7.5, 2 => 5.0, 3 => 2.5, 4 => 1.5];

    /** 3d1 column F, as in EAD's illustrative row. */
    public const FUEL_STREAM_TYPES = [
        'Commercial standard fuels', 'Other gaseous and liquid fuels', 'Solid fuels', 'Process materials', 'Other',
    ];

    /** 3d1 column G and 3d2 column F: where the activity figure and its accuracy come from. */
    public const ACCURACY_SOURCES = [
        'Supplier invoices', 'Supplier meter (fiscal / custody transfer)', 'Own calibrated meter',
        'Weighbridge', 'Stock-take / tank dips', 'Lab. Analysis', 'Fuel logs', 'Other',
    ];

    /** Fuels that are commercial standard fuels in the EU MRR sense. */
    public const COMMERCIAL_FUEL_WORDS = ['diesel', 'gas oil', 'petrol', 'gasoline', 'natural gas', 'lpg', 'kerosene', 'jet', 'fuel oil', 'propane', 'butane', 'cng', 'lng'];

    /** 4J D6, H6 and M6. */
    public const MEASURE_CATEGORIES = ['Emission Reduction', 'Emission Avoidance', 'Carbon Removal', 'External Offset'];
    public const MEASURE_STATUSES = ['Implemented', 'Planned', 'Feasibility Study', 'Discontinued'];
    public const MEASURE_GASES = ['CO₂', 'CH₄', 'Mixed'];
    public const MEASURE_VERIFICATION = ['Not verified', 'Internally verified', 'Third-party verified'];

    /** Row capacity of the full-MRV tables. */
    public const MAX_INSTRUMENTS = 25;
    public const MAX_DATA_GAPS = 10;
    public const MAX_ROLES = 5;
    public const MAX_MEASURES = 8;

    /** 4I (b) and (c): one procedure each. */
    public const PROCEDURE_FIELDS = [
        'title' => 'Title of procedure',
        'reference' => 'Reference for procedure',
        'diagram' => 'Diagram reference (where applicable)',
        'description' => 'Brief description of procedure',
        'responsible' => 'Post or department responsible',
        'records' => 'Location where records are kept',
    ];
}
