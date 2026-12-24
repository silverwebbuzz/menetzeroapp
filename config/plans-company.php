<?php

/**
 * Human-friendly copy for the company package guidance on the upgrade page.
 *
 * KEEP THIS IN STEP WITH THE CATALOGUE. The live self-serve tiers are
 * client_essential · client_carbon · client_esg · client_enterprise
 * (SubscriptionPlanSeeder::ACTIVE_CODES). Everything else is retired: those
 * rows still exist so grandfathered subscribers keep their entitlements, but
 * nobody can buy them, so they must not appear in `examples` or the FAQ.
 *
 * This file previously described a six-tier line-up (Scope Basic, Scope Pro,
 * ESG Starter, ESG Complete) and told users prices were not public. Both were
 * out of date: the upgrade page renders each plan's price_annual, and checkout
 * is self-serve through Razorpay. Copy that contradicts the page it sits on is
 * worse than no copy, so when the catalogue moves, this moves with it.
 */
return [
    'intro' => [
        'title' => 'Choose the package that matches what you need to deliver',
        'body' => 'Every package includes your full Scope 1 and 2 inventory. What changes is Scope 3 depth, '
                . 'which reports you can download without a watermark, and how many sites and teammates you get.',
        'tips' => [
            'One site, and all you need is the MOCCAE filing? That is Essential — clean MOCCAE, GHG and Excel exports.',
            'Need Scope 3, the IEQT export or more than one site? That is Carbon.',
            'Need IFRS S1 & S2, GRI, SASB or the UAE ESG Report? That is ESG.',
            'Abu Dhabi site? Every package fills EAD\'s MRV workbook, with sign-off by email link and a read-only verifier link. Sites at or above 25,000 t add Full MRV (AED 5,000 per site per year), included in Enterprise.',
        ],
    ],

    // Four entries, one per live tier. "You get" lines are deliberately close
    // to plan_taglines below so the two cannot tell a user different stories.
    'examples' => [
        [
            'plan' => 'Essential',
            'code' => 'client_essential',
            'scenario' => 'A one-location café has to file its Scope 1 & 2 numbers and needs a report it can actually submit.',
            'you_get' => 'Scope 1 & 2 for one site with clean MOCCAE, GHG and Excel exports — no watermark.',
        ],
        [
            'plan' => 'Carbon',
            'code' => 'client_carbon',
            'scenario' => 'A logistics SME with a few sites has to submit a MOCCAE-aligned inventory this year.',
            'you_get' => 'Full Scope 1–3 inventory with clean MOCCAE, IEQT and GHG reports you can submit.',
        ],
        [
            'plan' => 'ESG',
            'code' => 'client_esg',
            'scenario' => 'A mid-size organisation whose investors and lenders ask for IFRS and GRI disclosures, not just a carbon number.',
            'you_get' => 'Everything in Carbon, plus IFRS S1 & S2, GRI, SASB and the UAE ESG Report.',
        ],
        [
            'plan' => 'Enterprise',
            'code' => 'client_enterprise',
            'scenario' => 'A group consolidating several entities, with external assurance and SSO requirements.',
            'you_get' => 'Multi-entity consolidation, assurance support, SSO and EAD Full MRV for every Abu Dhabi site — scoped and quoted with our team.',
        ],
    ],

    'clarifications' => [
        [
            'title' => 'Free is really free',
            'body' => 'There is no time limit and no card required. Stay on Free as long as you like to learn the platform. '
                    . 'Paid packages unlock clean exports, deeper Scope 3, more sites and team seats.',
        ],
        [
            'title' => 'Paid packages are non-refundable',
            'body' => 'Packages are billed annually in advance for one reporting year and are not refunded once active — '
                    . 'which is exactly why Free has no time limit. Try it first. The only exceptions are a genuine '
                    . 'service failure reported within 7 days of payment, and any duplicate or incorrect charge.',
        ],
        [
            'title' => 'Your data is yours',
            'body' => 'Moving between packages never deletes what you have entered. If you return to Free, your data stays — '
                    . 'only the download and capacity limits change.',
        ],
        [
            'title' => 'A package covers one reporting year',
            'body' => 'Each package covers a single fiscal year — the compliance year you are filing for. '
                    . 'Upgrading mid-year improves the reports for that same year rather than adding another one, '
                    . 'and each additional year needs its own package.',
        ],
        [
            'title' => 'Abu Dhabi EAD MRV',
            'body' => 'Every package fills EAD\'s short declaration for an Abu Dhabi site below 25,000 tCO₂e. '
                    . 'A site at or above it also needs the monitoring plan (sheets 3d1 to 4J): the Full MRV add-on, '
                    . 'AED 5,000 per site per calendar year, bought on the site\'s EAD page. Enterprise includes it.',
        ],
        [
            'title' => 'Scope 3 depth varies',
            'body' => 'Free allows one Scope 3 entry per category, which is enough to see how it works. '
                    . 'Carbon and ESG open up full value-chain capacity.',
        ],
    ],

    'faq' => [
        [
            'q' => 'Which package do I need for MOCCAE reporting?',
            'a' => 'Carbon or above. Carbon produces clean MOCCAE, IEQT, GHG and Excel files you can submit. '
                 . 'Free downloads are watermarked trial files, which are fine for checking your numbers but '
                 . 'not accepted for regulatory submission.',
        ],
        [
            'q' => 'Which package do I need for the UAE ESG Report?',
            'a' => 'ESG or Enterprise. Carbon covers your emissions inventory and its UAE filings; ESG adds the '
                 . 'framework reports on top — IFRS S1 & S2, GRI, SASB and the UAE ESG Report. Enterprise adds '
                 . 'multi-entity consolidation and assurance support.',
        ],
        [
            'q' => 'Can I try before I pay?',
            'a' => 'Yes. Free lets you add a location, enter Scope 1 and 2 data, try one Scope 3 entry per category, '
                 . 'and preview every disclosure form. Upgrade when you need clean exports or more capacity.',
        ],
        [
            'q' => 'What does it cost?',
            'a' => 'Prices are shown on each package above and billed annually in AED. Enterprise is quoted, because '
                 . 'it depends on how many entities and seats you need — contact us and we will scope it with you.',
        ],
        [
            'q' => 'Is the full EAD MRV report included?',
            'a' => 'The short declaration for an Abu Dhabi site below 25,000 tCO₂e is included in every package that '
                 . 'allows the Excel export. A site at or above 25,000 t also needs sheets 3d1 to 4J: the Full MRV add-on, '
                 . 'AED 5,000 per site per calendar year, included in Enterprise. You can prepare it first and buy '
                 . 'it when you are ready to download, send for approval or share with a verifier.',
        ],
        [
            'q' => 'How do I pay, and is my card stored?',
            'a' => 'Checkout is online and takes one annual payment. No card is stored and nothing is charged '
                 . 'automatically — we email you before your package expires so you can choose to renew.',
        ],
        [
            'q' => 'We work with a sustainability consultant — do we still need our own package?',
            'a' => 'If your consultant manages your workspace, they hold the capacity and you do not need your own. '
                 . 'If you use MENetZero directly as a company, choose the package that matches the reports you need.',
        ],
        [
            'q' => 'Can I change package or go back to Free?',
            'a' => 'Yes. Upgrades apply immediately and cover the same reporting year you are already working on. '
                 . 'Downgrades and a return to Free take effect at the end of your current paid period, so you '
                 . 'keep what you paid for. Your data is kept either way.',
        ],
        [
            'q' => 'Can I get a refund?',
            'a' => 'Paid packages are non-refundable. They are sold as an annual licence for one reporting year and '
                 . 'billed in advance, so once a package is active it is not refunded — cancelling stops the renewal '
                 . 'but leaves your access running to the end of the term you paid for. Two exceptions: if the '
                 . 'platform genuinely does not work as described, tell us within 7 days of payment and we will '
                 . 'refund in full; and any duplicate or incorrect charge is always corrected, with no time limit. '
                 . 'Use the free plan first — it has no time limit and needs no card.',
        ],
        [
            'q' => 'Which reporting year does my package cover?',
            'a' => 'One. A package covers a single fiscal year — the year you were working on when you bought it — '
                 . 'and that is the year you can enter data for and download reports for. Each further year needs '
                 . 'its own package, because each year is its own compliance filing.',
        ],
        [
            'q' => 'If I upgrade mid-year, do I get an extra year?',
            'a' => 'No. Upgrading from Carbon to ESG mid-year gives you the ESG reports for the year you are '
                 . 'already working on — it does not add a second year. You pay the difference between the two '
                 . 'packages, and your renewal date does not move.',
        ],
        [
            'q' => 'I need reports for last year as well. What do I do?',
            'a' => 'Add a package for that year. Your data stays in the system whatever your current package is, '
                 . 'so nothing is lost — but entering data and downloading submittable reports for another '
                 . 'fiscal year needs a package covering that year. Contact us and we will set it up.',
        ],
    ],

    'plan_taglines' => [
        // Live four-tier catalogue. Carbon and ESG name what the buyer gets:
        // Carbon is the inventory and its UAE filings, ESG adds the framework
        // reports on top.
        'client_essential' => 'Scope 1 & 2 for one site with clean MOCCAE and GHG exports',
        'client_carbon' => 'Full Scope 1–3 inventory with MOCCAE, IEQT and GHG reports',
        'client_esg' => 'Everything in Carbon plus IFRS S1 & S2, GRI, SASB and UAE ESG',
        'client_enterprise' => 'Multi-entity consolidation, assurance support, SSO and EAD Full MRV',
        // Superseded codes — still shown to whoever is grandfathered on them.
        'client_free' => 'Evaluation only — watermarked downloads (retired)',
        'client_scope_basic' => 'Clean GHG / MOCCAE / Excel / IEQT (retired)',
        'client_scope_pro' => 'Broader scopes + ESG disclosure exports (retired)',
        'client_esg_starter' => 'Full ESG pack for mid-size orgs (retired)',
        'client_esg_complete' => 'Larger portfolios + consolidation (retired)',
        'client_starter' => 'Official GHG inventory PDF (retired)',
        'client_growth' => 'Integrated UAE ESG Report (retired)',
    ],
];
