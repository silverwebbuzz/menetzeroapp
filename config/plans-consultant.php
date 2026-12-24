<?php

/**
 * Consultant portal guidance copy — buying client capacity online, multi-package capacity.
 * See documentation/CONSULTANT_MULTI_PACKAGE_PLAN.md.
 */
return [
    'intro' => [
        'title' => 'Grow managed-client capacity when you are ready',
        'tips' => [
            'Free includes 1 managed client with Free rules (watermarked trial downloads).',
            'Agency packs — buy the slots you need at Carbon or ESG depth and pay online.',
            'After activation you hold separate capacity rows (each with its own expiry). Pick a depth when adding a client.',
            'Prices are shown in AED on Agency packs and charged at checkout.',
            'Abu Dhabi clients: the EAD workbook below 25,000 t comes with every place. For a site at or above it, add Full MRV from Abu Dhabi EAD MRV at the partner price of AED 3,750 per site per year (AED 5,000 direct).',
        ],
    ],

    'examples' => [
        [
            'pack' => 'Free',
            'you_get' => 'One managed client for Scope 1 & 2 exploration and watermarked trial files.',
        ],
        [
            'pack' => 'Mixed purchase example',
            'you_get' => 'e.g. Carbon ×5 then ESG ×5 → two capacity rows, each with its own expiry.',
        ],
        [
            'pack' => 'ESG × N clients',
            'you_get' => 'Disclosure PDF suites when those packages are activated for those slots.',
        ],
        [
            'pack' => 'Enterprise',
            'you_get' => 'Custom / white-label deployments — contact sales for a quote.',
        ],
    ],

    'clarifications' => [
        [
            'title' => 'What is a managed client?',
            'body' => 'One end-company workspace under your agency. Sales docs may say “entity” — same meaning.',
        ],
        [
            'title' => 'Primary Reporting Year (PRY)',
            'body' => 'The main inventory year for that engagement. Paid exports focus on the PRY unless you negotiate more.',
        ],
        [
            'title' => 'Free vs paid',
            'body' => 'Free = 1 client, data entry + watermarked trials. Paid = one or more package depths × slot counts, activated once payment clears. Free stays when paid rows are added.',
        ],
        [
            'title' => 'Multiple packages on one agency',
            'body' => 'You can hold Basic, Pro, ESG, and Enterprise capacity at once. Each has its own places and expiry. When you Add client, choose which package the workspace uses.',
        ],
        [
            'title' => 'Preferential ≥10 clients',
            'body' => 'Sales/contract policy only. Buying fewer than 10 is fine — contact sales if you expect to onboard 10+ in 12 months.',
        ],
    ],

    'faq' => [
        [
            'q' => 'How do I add more clients?',
            'a' => 'Open Agency packs, choose the package depth and number of slots, and pay online. Capacity activates once payment clears — then Add client and pick a package with remaining places.',
        ],
        [
            'q' => 'What does each paid client get?',
            'a' => 'Entitlements follow the package of the capacity row you assign when creating the client (Carbon through Enterprise).',
        ],
        [
            'q' => 'Where do I see prices?',
            'a' => 'On Agency packs, in AED, before you check out. Preferential bands for large volumes are agreed with sales.',
        ],
        [
            'q' => 'Is EAD Full MRV included in client places?',
            'a' => 'The EAD short declaration for an Abu Dhabi site below 25,000 tCO₂e is. A site at or above it also needs sheets 3d1 to 4J: add Full MRV from Abu Dhabi EAD MRV at the partner price of AED 3,750 per site per calendar year (AED 5,000 direct). A client on an Enterprise place has it included.',
        ],
        [
            'q' => 'What about renewals?',
            'a' => 'Within ~45 days of capacity expiry you will see renewal nudges. Renew for the next year from Agency packs. Mid-year top-ups can have different expiry dates per row.',
        ],
        [
            'q' => 'Is directory listing the same as paid capacity?',
            'a' => 'No. Directory profile and leads are separate from managed-client capacity.',
        ],
        [
            'q' => 'How many reporting years does one client slot cover?',
            'a' => 'One. Each client has a Primary Reporting Year (PRY) — the year you can enter data for and '
                 . 'issue certificates for. Earlier years stay visible read-only for comparison, and later years '
                 . 'are locked until you unlock that year or renew the client onto a new PRY.',
        ],
        [
            'q' => 'A client needs two years done. What do I do?',
            'a' => 'Each year needs its own capacity: unlock the additional year on that client, or renew them '
                 . 'onto the next PRY when the first year is filed. One slot does not cover two filings.',
        ],
    ],
];
