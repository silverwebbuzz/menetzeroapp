<?php

/*
 * Abu Dhabi EAD Facility-Level MRV: what is sold on top of a package.
 *
 * The short declaration (guidance tab, sheets 2c1 and 2c2) is part of every
 * package with Excel exports. The full monitoring plan (sheets 3d1 to 4J)
 * is far more work and is only needed at or above 25,000 tCO2e, so it is an
 * add-on per site and calendar year: bought by the company, or by its
 * consultant at the partner price. The pricing pages, guides and checkout
 * all read these values, so this is the one place to change them.
 */
return [

    'full_mrv' => [
        'price_aed' => (int) env('EAD_FULL_MRV_PRICE_AED', 5000),

        // A consultant buys for a managed client at the reseller margin
        // agencies get elsewhere in the market (about 25%).
        'partner_price_aed' => (int) env('EAD_FULL_MRV_PARTNER_PRICE_AED', 3750),

        // Packages that include the full MRV for every Abu Dhabi site.
        'included_plan_codes' => ['client_enterprise'],
    ],

    'verifier' => [
        // How long a verifier link can be valid for, in days. Verification
        // runs between January and the 31 March deadline.
        'link_days' => [30, 60, 90],
        'default_link_days' => 60,
    ],

];
