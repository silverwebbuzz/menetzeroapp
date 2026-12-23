<?php

return [
    'intro' => [
        'title' => 'How the company portal works',
        'body' => 'MENetZero helps your organisation measure greenhouse gas emissions, build a GHG inventory, and prepare integrated UAE ESG reports, IFRS/GRI disclosures, and MOCCAE-ready exports. Use this guide to understand each area of the portal and the order we recommend for first-time setup.',
        'tips' => [
            'Your Primary Reporting Year (PRY) is the calendar year you report against — most entries are tagged to a location and year.',
            'Permissions depend on your role. Company admins see billing and team settings; other users may only view or enter data.',
            'On Free you get Scope 1 & 2 fully, one Scope 3 entry per category, disclosure previews, and watermarked GHG / Excel / IEQT trial downloads.',
            'Need clean exports or full ESG? Use Plan & billing → Upgrade plan (Carbon, ESG or Enterprise) and pay online — the plan activates once payment clears.',
            'If a sustainability consultant manages your account, some billing and team settings may be handled by them.',
        ],
    ],

    /*
     * "Start here" checklist, rendered first on the guide page. Each step's
     * screenshot.src is optional at runtime: until a real screenshot is
     * uploaded to that path under public/, the drawn mock named by
     * screenshot.variant is shown instead (see guide-highlight).
     */
    'setup' => [
        'title' => 'Setup checklist: get your account ready',
        'body' => 'Do these steps in order the first time you use MENetZero. Steps 1, 2, 3 and 6 are required: until they are done, data entry is locked or your totals will be wrong. Each step shows the page address, what to fill in, and how to check it worked.',
        'steps' => [
            [
                'title' => 'Complete your business profile',
                'badge' => 'Required',
                'who' => 'Company owner or admin',
                'route' => 'client.profile',
                'link_label' => 'Open My Profile',
                'points' => [
                    'Open My Profile and scroll to Company Information. On a brand-new account the dashboard shows the same form.',
                    'Enter your real Company Name. The default "New Company" is not accepted.',
                    'Choose Country and, for the UAE, your Emirate.',
                    'Choose Sector and Industry. Both are required.',
                    'Add License Number, business address and company logo. The logo prints on your reports.',
                    'Click Save.',
                ],
                'why' => 'Input Data, reports and disclosures stay locked until the company name, country, sector and industry are filled in. Reports also print these details.',
                'done' => 'The dashboard stops showing the company setup form and moves you on to adding a location.',
                'screenshot' => [
                    'src' => 'images/help/company/setup/01-profile.webp',
                    'variant' => 'profile-form',
                    'title' => 'My Profile → Company Information',
                ],
            ],
            [
                'title' => 'Add your locations',
                'badge' => 'Required',
                'who' => 'Company owner or admin',
                'route' => 'locations.create',
                'link_label' => 'Add a location',
                'points' => [
                    'Add one location for every site: office, warehouse, shop, factory and so on.',
                    'Use separate locations for sites that have separate utility accounts, such as their own DEWA or ADDC meter.',
                    'Country is required. It decides which emission factors apply.',
                    'Enter the City accurately (for example Dubai, Abu Dhabi or Sharjah). The electricity grid factor comes from the emirate in the city name.',
                    'Fill in Reporting period, Fiscal year start, Measurement frequency and Staff count.',
                    'Tick Head office for your main site. Only one location can be the head office.',
                ],
                'why' => 'Every emission entry belongs to a location. You cannot enter any data until at least one active location exists, and a wrong city gives the wrong electricity factor.',
                'done' => 'Your sites are listed on the Locations page with a Head Office badge on one of them.',
                'screenshot' => [
                    'src' => 'images/help/company/setup/02-locations.webp',
                    'variant' => 'location-card',
                    'title' => 'Locations → Add location',
                ],
            ],
            [
                'title' => 'Set emission boundaries for each location',
                'badge' => 'Required',
                'who' => 'Company owner or admin',
                'route' => 'locations.index',
                'path' => '/locations/{location}/emission-boundaries',
                'link_label' => 'Open Locations',
                'points' => [
                    'Open Locations and click Emission boundaries on a location.',
                    'Tick only the sources that apply to that site, such as purchased electricity, natural gas, diesel generators, company vehicles or refrigerants.',
                    'Save, then repeat for every location.',
                    'Come back and update the boundaries when a site\'s operations change.',
                ],
                'why' => 'Boundaries decide which forms appear in Input Data for that site. If a source is not ticked, it cannot be entered, and your inventory will be incomplete.',
                'done' => 'When you choose the location in Input Data, the sidebar lists exactly the sources you ticked.',
                'screenshot' => [
                    'src' => 'images/help/company/setup/03-boundaries.webp',
                    'variant' => 'boundary-checklist',
                    'title' => 'Location → Emission boundaries',
                ],
            ],
            [
                'title' => 'Set your reporting methodology',
                'badge' => 'Recommended',
                'who' => 'Company owner or admin',
                'route' => 'settings.reporting',
                'link_label' => 'Open Reporting settings',
                'points' => [
                    'Pick the Reporting year at the top. Settings are saved per year, so repeat this step each new year.',
                    'Organisational boundary and Consolidation approach: Operational control is the default and suits most companies.',
                    'GWP version: keep AR6 unless your verifier asks for another one.',
                    'Base year: the year you compare progress against. Give a short reason for choosing it.',
                    'Intensity denominator: choose revenue, floor area, employees or production, and enter this year\'s value.',
                    'Scope 3 category coverage: tick the categories you report and give a short reason for each one you leave out.',
                    'If you need the ISO 14064-1 report, fill in its section too (intended use, responsible person, verification).',
                ],
                'why' => 'Defaults are applied if you skip this step, but reports then show gaps: no base year, no intensity figure and no reason for excluded Scope 3 categories. Auditors look for all three.',
                'done' => 'The ISO 14064-1 report shows no missing disclosures, and the Environmental dashboard shows an Intensity figure.',
                'screenshot' => [
                    'src' => 'images/help/company/setup/04-reporting-settings.webp',
                    'variant' => 'reporting-settings',
                    'title' => 'Settings → Reporting methodology',
                ],
            ],
            [
                'title' => 'Invite your team',
                'badge' => 'Optional',
                'who' => 'Company owner or admin',
                'route' => 'roles.index',
                'link_label' => 'Open Team & Access',
                'points' => [
                    'Create a role for each kind of user, for example Data entry or Viewer.',
                    'Set view, add, edit and delete permissions for each module.',
                    'Invite colleagues by email and choose a role for each one. They get a link to join your company.',
                    'Keep billing and settings for admins only.',
                ],
                'why' => 'People who record bills can enter data themselves, and nobody gets more access than they need.',
                'done' => 'Your invited colleagues are listed on Team & Access and can sign in.',
                'screenshot' => [
                    'src' => 'images/help/company/setup/05-team.webp',
                    'variant' => 'team-invite',
                    'title' => 'Team & Access',
                ],
            ],
            [
                'title' => 'Enter your activity data',
                'badge' => 'Required',
                'who' => 'Anyone with data entry access',
                'route' => 'quick-input.index',
                'link_label' => 'Open Input Data',
                'points' => [
                    'Open Input Data and pick a source from the sidebar, such as Electricity under Scope 2.',
                    'On the form, choose the Year and Location first. The form stays locked until both are selected.',
                    'Enter one row per bill or receipt, for example the January DEWA invoice, with its quantity and unit.',
                    'The platform calculates tCO₂e automatically. Do not convert anything yourself.',
                    'Have the bill as a PDF or photo? Use Upload bill instead: the AI reads it, you check the values and approve, and the bill is attached to the entry as evidence.',
                    'Have many bills? Use Bulk import (paid plans). Read the Scope 1 & 2 data guide first.',
                    'Add an evidence link to the bill (for example a shared-drive link) so auditors can check it.',
                ],
                'why' => 'Every figure on the dashboard, in the GHG Inventory and in the disclosure reports is calculated from these entries. Emissions are never typed in anywhere else.',
                'done' => 'View Entries lists your bills, and each row shows a calculated tCO₂e.',
                'screenshot' => [
                    'src' => 'images/help/company/setup/06-input-data.webp',
                    'variant' => 'year-location-form',
                    'title' => 'Input Data → pick Year and Location',
                ],
            ],
            [
                'title' => 'Check your results',
                'badge' => 'Recommended',
                'who' => 'Company owner or admin',
                'route' => 'reports.index',
                'link_label' => 'Open GHG Inventory',
                'points' => [
                    'Open the Dashboard and check that total emissions and the Scope 1 / Scope 2 split look sensible.',
                    'Open GHG Inventory, pick the reporting year and compare each location\'s totals with what you expect.',
                    'A location with zero emissions usually means its boundaries were not set or its bills were not entered.',
                    'Electricity totals look wrong? Check that the location\'s city names the correct emirate.',
                    'Download the Excel or PDF export to share or archive. Free plans get watermarked trial files.',
                    'Have sites in Abu Dhabi? Prepare their EAD report too: see Abu Dhabi EAD MRV below.',
                ],
                'why' => 'This step catches setup mistakes before the numbers go into a report or a MOCCAE submission.',
                'done' => 'Every location shows emissions for every source you ticked, and the totals match your bills.',
                'screenshot' => [
                    'src' => 'images/help/company/setup/07-ghg-inventory.webp',
                    'variant' => 'report-scope-table',
                    'title' => 'GHG Inventory → scope totals',
                ],
            ],
            [
                'title' => 'Upgrade when you need official exports',
                'badge' => 'Optional',
                'who' => 'Company owner or admin',
                'route' => 'subscriptions.billing',
                'link_label' => 'Open Plan & billing',
                'points' => [
                    'Free covers Scope 1 & 2 in full, one Scope 3 entry per category, and watermarked downloads.',
                    'Carbon unlocks clean GHG, MOCCAE, Excel and IEQT exports, bulk import and full Scope 3.',
                    'ESG and Enterprise add the disclosure reports: UAE ESG Report, IFRS S1/S2, GRI and the ESG Scorecard.',
                    'Choose Upgrade plan and pay online. The plan activates as soon as the payment clears.',
                    'If a consultant manages your account, they handle the plan for you.',
                ],
                'done' => 'Plan & billing shows your new package, and downloads no longer carry a watermark.',
                'screenshot' => [
                    'src' => 'images/help/company/setup/08-plan.webp',
                    'variant' => 'plan-card',
                    'title' => 'Plan & billing',
                ],
            ],
        ],
    ],

    'sections' => [
        [
            'id' => 'dashboard',
            'title' => 'Dashboard',
            'summary' => 'Your emissions snapshot and setup progress.',
            'highlights' => [
                [
                    'title' => 'Total emissions KPI',
                    'variant' => 'kpi-total',
                    'theme' => 'company',
                    'caption' => 'Your headline tCO₂e number for the active reporting period.',
                ],
                [
                    'title' => 'Scope breakdown',
                    'variant' => 'kpi-scopes',
                    'theme' => 'company',
                    'caption' => 'Scope 1, 2, and 3 each get a card once data is entered.',
                ],
                [
                    'title' => 'Setup reminder',
                    'variant' => 'setup-prompt',
                    'theme' => 'company',
                    'caption' => 'Appears until you finish profile and add your first location.',
                ],
            ],
            'body' => 'The dashboard shows total emissions, scope split, and progress indicators. If onboarding is incomplete, you will see prompts to finish your business profile or add first locations.',
            'steps' => [
                'KPI cards summarise tCO₂e for the active reporting period.',
                'Charts break down emissions by scope where data exists.',
                'Use quick links to jump to Input Data or reports.',
            ],
            'links' => [
                ['route' => 'client.dashboard', 'label' => 'Open dashboard'],
            ],
        ],
        [
            'id' => 'locations',
            'title' => 'Locations & emission boundaries',
            'summary' => 'Define where you operate and what you measure at each site.',
            'highlights' => [
                [
                    'title' => 'Location record',
                    'variant' => 'location-card',
                    'theme' => 'company',
                    'caption' => 'Each site gets a name, address, and optional Head Office tag.',
                ],
                [
                    'title' => 'Search & filter',
                    'variant' => 'location-search',
                    'theme' => 'company',
                    'caption' => 'Find locations quickly when you manage many sites.',
                ],
                [
                    'title' => 'Emission boundaries',
                    'variant' => 'boundary-checklist',
                    'theme' => 'company',
                    'caption' => 'Tick only the activity types that apply — this controls which Quick Input forms appear.',
                ],
            ],
            'body' => 'Locations represent physical sites. Emission boundaries tell MENetZero which activity types apply — so you only see relevant Quick Input forms.',
            'steps' => [
                ['title' => 'Add a location', 'body' => 'Name, address, and type (office, retail, industrial, etc.).'],
                ['title' => 'Set head office', 'body' => 'Optional — used as default on some reports.'],
                ['title' => 'Emission boundaries', 'body' => 'Open a location → Emission boundaries → tick categories that apply (electricity, natural gas, fleet, etc.).'],
            ],
            'tips' => [
                'Create separate locations for sites with different utility accounts or operations.',
                'Boundaries can be updated later if your operations change.',
            ],
            'links' => [
                ['route' => 'locations.index', 'label' => 'Manage locations'],
            ],
        ],
        [
            'id' => 'quick-input',
            'title' => 'Input Data (Quick Input)',
            'summary' => 'Enter Scope 1, 2, and 3 activity data.',
            'highlights' => [
                [
                    'title' => 'Year & location (pick first)',
                    'variant' => 'year-location-form',
                    'theme' => 'company',
                    'caption' => 'Required on every input form — matches the bill or receipt you are entering.',
                ],
                [
                    'title' => 'Action required notice',
                    'variant' => 'action-required',
                    'theme' => 'company',
                    'caption' => 'The form stays locked until both fields are selected.',
                ],
                [
                    'title' => 'Source in the sidebar',
                    'variant' => 'scope-nav',
                    'theme' => 'company',
                    'caption' => 'Choose electricity, fuel, fleet, etc. under Scope 1, 2, or 3.',
                ],
                [
                    'title' => 'One row per bill',
                    'variant' => 'entry-row',
                    'theme' => 'company',
                    'caption' => 'View Entries lists every submission — e.g. one DEWA invoice per row.',
                ],
            ],
            'body' => 'Quick Input is the main data entry area. Choose a source (electricity, fuel, flights, etc.), select location and reporting year, enter quantity and unit — the platform calculates tCO₂e automatically.',
            'steps' => [
                'View Entries — table of all entries with filters by scope, location, and year.',
                'Input forms — cards grouped by Scope 1 (direct), Scope 2 (purchased energy), Scope 3 (value chain).',
                'Bulk import — upload Excel/CSV for Scope 1 & 2 (paid packages).',
                'Export CSV — download filtered entries for audit or external analysis.',
            ],
            'tips' => [
                'One row = one bill or period (e.g. January DEWA invoice).',
                'Read the Scope 1 & 2 Help Guide before your first bulk upload — it explains DEWA bills, fuel receipts, and valid units.',
                'On Free you can enter one Scope 3 row per category. Upgrade to Carbon or ESG for full Scope 3 capacity. Managed clients follow the consultant’s entitlements (paid Standard is typically GHG exports with limited Scope 3).',
            ],
            'links' => [
                ['route' => 'quick-input.index', 'label' => 'Input Data'],
                ['route' => 'quick-input.help-guide', 'label' => 'Scope 1 & 2 data guide'],
            ],
        ],
        [
            'id' => 'bills',
            'title' => 'Upload bill (AI bill reading)',
            'summary' => 'Upload a bill or fuel invoice. The AI reads it, you check it, and it is saved with the bill as evidence.',
            'highlights' => [
                [
                    'title' => 'Upload bill → drop in a PDF or photo',
                    'src' => 'images/help/company/bills/upload.webp',
                    'variant' => 'bill-review',
                    'theme' => 'company',
                    'caption' => 'The counter shows how many AI bill reads your plan has left this term.',
                ],
                [
                    'title' => 'Check, then approve',
                    'src' => 'images/help/company/bills/review.webp',
                    'variant' => 'bill-review',
                    'theme' => 'company',
                    'caption' => 'Every value the AI read can be changed. Nothing reaches your emissions until you approve.',
                ],
            ],
            'body' => 'Upload bill reads utility bills, fuel invoices and fuel receipts from any UAE supplier, as a PDF or a photo: electricity, district cooling, natural gas, LPG, diesel, petrol and water. The AI only reads the document: the supplier, account, billing period, quantities and units. The emissions are calculated with MENetZero\'s own emission factors, the same ones Input Data uses. You check every value, choose the location and fiscal year, and approve. Each line then becomes an entry in Input Data with the bill attached as its supporting document.',
            'steps' => [
                ['title' => 'Upload', 'body' => 'Open Upload bill in the sidebar and drop in a PDF, JPG, PNG or WebP file (up to 10 MB; photos under 5 MB). Reading usually takes less than a minute. Keep the page open.'],
                ['title' => 'Check the bill details', 'body' => 'Supplier, emirate, account number, billing period and total. The emirate decides which electricity grid factor applies, so correct it if it is wrong.'],
                ['title' => 'Check each line', 'body' => 'Type, quantity and unit. Change anything that is wrong and click Save and recalculate. Tick Remove this line for anything that does not belong to you.'],
                ['title' => 'Choose where it goes', 'body' => 'Pick the location and fiscal year. MENetZero suggests them: your only site, the site this account\'s last bill went to, or a site in the supplier\'s emirate.'],
                ['title' => 'Approve and save', 'body' => 'Each line is saved as an entry with the bill attached. Use Reject for a file that is not a bill.'],
            ],
            'tips' => [
                'Uploading the same file again uses no extra bill: you see the earlier result.',
                'If a saved bill already has the same account and billing period, you are warned before saving, so nothing is counted twice.',
                'The billing period decides which year an entry counts in. The AI notes it when a period crosses into a new year.',
                'Water lines show the cubic metres for GRI 303 water withdrawal, but are not saved as emission entries.',
                'Read the AI\'s warnings before approving. They point out estimated readings, arrears included in the total, or anything unusual.',
                'Delete a saved entry in Input Data and its bill can be approved again.',
                'Bills per subscription year: Essential 60, Carbon 600, ESG 1,200, Enterprise unlimited (fair use). Free includes 3 in total. Paid plans can buy an extra pack from the Upload bill page. A consultant-managed company uses its consultant\'s package.',
                'For Abu Dhabi sites, fuel invoices are the record EAD accepts for how much fuel was burned. The site\'s EAD page shows how much of its total is backed by an invoice.',
            ],
            'links' => [
                ['route' => 'bills.index', 'label' => 'Upload bill'],
                ['route' => 'quick-input.index', 'label' => 'Input Data'],
            ],
        ],
        [
            'id' => 'ead',
            'title' => 'Abu Dhabi EAD MRV',
            'summary' => 'Facility-Level MRV for Abu Dhabi sites: threshold check, EAD\'s workbook filled for you, invoices as evidence, sign-off by link.',
            'highlights' => [
                [
                    'title' => 'Your Abu Dhabi sites',
                    'src' => 'images/help/company/ead/01-sites.webp',
                    'variant' => 'ead-board-row',
                    'theme' => 'company',
                    'caption' => 'Upload EAD\'s blank template once, then open each site. Every site is checked against the 25,000 t threshold.',
                ],
                [
                    'title' => 'A site\'s EAD page',
                    'src' => 'images/help/company/ead/02-site.webp',
                    'variant' => 'ead-board-row',
                    'theme' => 'company',
                    'caption' => 'The emissions EAD counts, per source stream, and a checklist of what the workbook still needs.',
                ],
                [
                    'title' => 'Full MRV (3d1–4J)',
                    'src' => 'images/help/company/ead/03-full-mrv.webp',
                    'variant' => 'ead-board-row',
                    'theme' => 'company',
                    'caption' => 'For sites at or above 25,000 t. MENetZero suggests each stream\'s class; you state the tier and uncertainty.',
                ],
                [
                    'title' => 'Approval by link',
                    'src' => 'images/help/company/ead/04-approval.webp',
                    'variant' => 'ead-board-row',
                    'theme' => 'company',
                    'caption' => 'The person who signs off gets an email link, reviews the exact workbook and approves it. No login needed.',
                ],
            ],
            'body' => 'Abu Dhabi\'s Environment Agency (EAD) asks facilities in the emirate to report their emissions each calendar year in EAD\'s own Excel workbook, by 31 March for the previous year. EAD counts only Scope 1 carbon dioxide and methane, per site, so its figure is lower than your GHG inventory: electricity, Scope 3, refrigerant leakage and nitrous oxide are left out. A site below 25,000 tCO₂e needs only the short declaration (the guidance tab and sheets 2c1 and 2c2), which MENetZero fills completely from your entries and the site details. A site at or above 25,000 t must also complete the monitoring plan, sheets 3d1 to 4J. Your fuel invoices are the evidence: EAD accepts them as the record of how much fuel was burned.',
            'steps' => [
                ['title' => 'Check your sites', 'body' => 'A location counts when its city is in Abu Dhabi emirate (Abu Dhabi, Al Ain, Mussafah, Ruwais, Al Dhafra …). Enter each site\'s fuel for the year in Input Data, or upload the invoices with Upload bill.'],
                ['title' => 'Upload EAD\'s template once', 'body' => 'Open Reports → Abu Dhabi EAD MRV, pick the calendar year and upload the blank template from facilitymrv.ead.ae. EAD marks it confidential, so MENetZero does not include it; your copy is filled and nothing else in it is changed.'],
                ['title' => 'Complete each site', 'body' => 'Click Open next to a site and fill in the facility details: permit and licence numbers, address and coordinates, description, contacts, sector, products and whether methane occurs. The Ready to submit? checklist shows what is still missing. Click Save facility details.'],
                ['title' => 'Check the evidence', 'body' => 'The Evidence section lists every entry EAD counts and the share of tonnes backed by a document. Invoices read with Upload bill are attached already; click Attach for any entry without one.'],
                ['title' => 'Full MRV, if at or above 25,000 t', 'body' => 'Click Full MRV (3d1–4J). Check the suggested class of each fuel stream, state the tier and uncertainty of each major and minor stream, the measuring instruments, verification, data gaps, responsibilities, QA procedures and mitigation measures, then save.'],
                ['title' => 'Get it signed off', 'body' => 'Under Client approval, enter the name, email and job title of the person who signs off for the operator and click Send for approval. They get an email link, download the exact workbook, and approve or ask for changes by typing their name.'],
                ['title' => 'Submit to EAD', 'body' => 'Download the approved workbook and submit it through facilitymrv.ead.ae. Download the evidence pack (.zip) and keep it.'],
            ],
            'tips' => [
                'The year defaults to last year, because reports are due by 31 March for the previous one.',
                'A site that burns no fuel can still file the short declaration: set its status to "Operating, runs on electricity only" and explain how electricity is used and where it comes from. It then shows as Fully electric.',
                'An invoice whose billing period crosses into a new year is split between the two years by days.',
                'If the site details or emissions change after you send for approval, the approval is marked out of date. Send it again.',
                'The approval link is valid for 30 days. Sending again withdraws the earlier link.',
                'Keep invoices for five years: EAD or a verifier can ask for them. The evidence pack has the workbook, every document and an index.',
                'A site below the threshold can prepare the full MRV too; once saved, it is included in the workbook.',
                'If a consultant manages your account, they prepare this and send it to you for approval.',
            ],
            'links' => [
                ['route' => 'reports.ead', 'label' => 'Abu Dhabi EAD MRV'],
                ['route' => 'bills.index', 'label' => 'Upload bill'],
            ],
        ],
        [
            'id' => 'reports',
            'title' => 'GHG Inventory & exports',
            'summary' => 'Official inventory views and file exports.',
            'highlights' => [
                [
                    'title' => 'Export controls',
                    'variant' => 'report-filters',
                    'theme' => 'company',
                    'caption' => 'Pick the reporting year, then download Excel or PDF.',
                ],
                [
                    'title' => 'Scope totals',
                    'variant' => 'report-scope-table',
                    'theme' => 'company',
                    'caption' => 'Aggregated tCO₂e by scope and category from your Quick Input entries.',
                ],
            ],
            'body' => 'The GHG Inventory report aggregates all entered data by scope, category, and location for your selected reporting year. Export to Excel or PDF for auditors, MOCCAE submissions, or internal review. The ISO 14064-1 report shows the same entries for the whole company, grouped into ISO Categories 1–6, with emissions per gas, uncertainty and exclusions — no need to choose a standard, both use the same data. Abu Dhabi sites also have an EAD MRV report: see Abu Dhabi EAD MRV above. On Free, allowed downloads are watermarked trial files — upgrade to Carbon or higher for clean official exports.',
            'steps' => [
                'Select reporting year and filters on the reports page.',
                'Review scope totals and activity breakdown.',
                'Export Excel for working papers or PDF for sharing.',
                'IEQT export available where configured for UAE reporting formats.',
                'For an ISO 14064-1 report, open Reports → ISO 14064-1, pick the year and download the PDF.',
            ],
            'tips' => [
                'Watermarked Free downloads are for exploration only — not for official filings.',
                'Electricity factors follow each location\'s emirate and the reporting year — keep every location\'s city correct.',
                'The ISO report lists any missing disclosures; fill them in the ISO 14064-1 section of Reporting Settings.',
            ],
            'links' => [
                ['route' => 'reports.index', 'label' => 'GHG Inventory'],
                ['route' => 'reports.iso14064', 'label' => 'ISO 14064-1 report'],
                ['route' => 'reports.ead', 'label' => 'Abu Dhabi EAD MRV'],
            ],
        ],
        [
            'id' => 'disclosures',
            'title' => 'Disclosures & sustainability reports',
            'summary' => 'IFRS S1/S2, GRI, UAE ESG Report, ESG Scorecard, and SASB (ESG / Enterprise).',
            'highlights' => [
                [
                    'title' => 'Disclosures hub',
                    'variant' => 'disclosure-hub',
                    'theme' => 'company',
                    'caption' => 'Jump into IFRS S1, IFRS S2, GRI, UAE ESG Report, Scorecard, or SASB.',
                ],
                [
                    'title' => 'Section progress',
                    'variant' => 'disclosure-card',
                    'theme' => 'company',
                    'caption' => 'Each framework shows completion % — work through sections in any order.',
                ],
            ],
            'body' => 'Disclosures capture narrative and structured sustainability information beyond raw emissions. Free and Carbon can preview forms; ESG and Enterprise unlock PDF/CSV disclosure exports when activated.',
            'steps' => [
                'Disclosures hub — overview of completion status across frameworks.',
                'IFRS S2 — climate-related disclosures, risks, targets, and GHG emissions (§29).',
                'IFRS S1 — general sustainability-related financial disclosures.',
                'GRI — material topics, social/safety sections, and GRI content index CSV.',
                'UAE ESG Report — unified PDF matching the UAE standard report index (narrative + auto GHG + indexes).',
                'ESG Scorecard — multi-year KPI tables; import manual KPIs via CSV when your package allows.',
                'ESG Depth — stakeholder register, materiality matrix, supply chain suppliers, sustainability targets.',
                'SASB — optional sector index (logistics, real estate, etc.).',
                'ESG Dashboard — visual summary linking metrics and disclosure progress.',
            ],
            'tips' => [
                'Package access gates PDF/CSV exports — Free and Carbon preview; ESG and Enterprise unlock UAE ESG Report, Scorecard, GRI, and IFRS downloads.',
                'GHG totals in disclosure PDFs always come from your Quick Input inventory — never re-enter emissions in narrative forms.',
                'Reporting Settings (admin) controls methodology defaults used in reports.',
            ],
            'links' => [
                ['route' => 'disclosures.hub', 'label' => 'Disclosures hub'],
                ['route' => 'disclosures.uae-esg.overview', 'label' => 'UAE ESG Report'],
                ['route' => 'settings.reporting', 'label' => 'Reporting settings'],
            ],
        ],
        [
            'id' => 'enterprise-esg',
            'title' => 'Enterprise ESG add-ons',
            'summary' => 'Extended indexes, HRIS feed, assurance upload, and white-label PDF (Enterprise / custom).',
            'body' => 'Enterprise is a custom package for deeper KPI packs, branding, and integrations. ESG keeps the standard UAE ESG PDF and scorecard depth — Enterprise features are additional when activated for you.',
            'steps' => [
                'GRI content index (80+ rows) — download extended CSV from the GRI overview page.',
                'ESG Scorecard enterprise export — 80+ KPI Excel workbook from the Scorecard page.',
                'HRIS KPI import — upload a CSV from your HR system to populate workforce and safety metrics (audit log kept).',
                'Energy from activity — electricity and fuel Quick Input entries auto-estimate GJ on the enterprise scorecard.',
                'Assurance PDF — attach your verifier’s limited/reasonable assurance statement on the UAE ESG Report overview.',
                'White-label UAE ESG PDF — download a branded cover PDF without MenetZero branding on the cover page.',
            ],
            'tips' => [
                'Enterprise-only buttons stay hidden until an Enterprise package is active — upgrade to Enterprise to unlock white-label and assurance features.',
                'HRIS import rows are tagged separately from manual scorecard edits and will not be overwritten by UI saves.',
                'Arabic bilingual PDF is not yet available — English reports are fully supported.',
            ],
            'links' => [
                ['route' => 'disclosures.esg-scorecard.index', 'label' => 'ESG Scorecard'],
                ['route' => 'disclosures.uae-esg.overview', 'label' => 'UAE ESG Report'],
                ['route' => 'subscriptions.upgrade', 'label' => 'Upgrade plan'],
            ],
        ],
        [
            'id' => 'team',
            'title' => 'Team & access',
            'summary' => 'Invite colleagues and control permissions.',
            'highlights' => [
                [
                    'title' => 'Team member row',
                    'variant' => 'team-invite',
                    'theme' => 'company',
                    'caption' => 'Each person gets a role — limit access to measurements, reports, or billing.',
                ],
            ],
            'body' => 'Company admins can invite staff, assign roles, and control who can view or edit locations, measurements, reports, and disclosures.',
            'steps' => [
                'Team & Access — list of members and pending invitations.',
                'Create custom roles with module-level permissions (view / add / edit / delete).',
                'Invite by email — user receives a link to join your company workspace.',
            ],
            'tips' => [
                'Give data entry staff access to measurements only; keep billing restricted to admins.',
            ],
            'links' => [
                ['route' => 'roles.index', 'label' => 'Team & Access'],
            ],
        ],
        [
            'id' => 'billing',
            'title' => 'Plan & billing',
            'summary' => 'Current package, upgrading, and invoices.',
            'highlights' => [
                [
                    'title' => 'Plan card',
                    'variant' => 'plan-card',
                    'theme' => 'company',
                    'caption' => 'See what Free or your activated package includes — bulk import, sites, Scope 3, and PDF exports vary.',
                ],
            ],
            'body' => 'View your current package and entitlements. To move beyond Free, open Upgrade plan, pick a package and pay online — the plan activates as soon as the payment clears. Not available when your account is fully managed by a consultant agency.',
            'steps' => [
                'Current package — features included and renewal date (when paid).',
                'Upgrade plan — choose Carbon, ESG or Enterprise and pay online.',
                'Billing history — invoices and payment records.',
            ],
            'tips' => [
                'Prices are shown in AED on the upgrade page and charged at checkout.',
                'If a consultant manages you, they buy client capacity from the consultant portal instead.',
            ],
            'links' => [
                ['route' => 'subscriptions.billing', 'label' => 'Plan & billing'],
                ['route' => 'subscriptions.upgrade', 'label' => 'Upgrade plan'],
            ],
        ],
        [
            'id' => 'consultants',
            'title' => 'Consultants directory',
            'summary' => 'Find and engage sustainability consultants.',
            'highlights' => [
                [
                    'title' => 'Consultant listing',
                    'variant' => 'consultant-card',
                    'theme' => 'company',
                    'caption' => 'Browse verified practices and request an introduction from your admin.',
                ],
            ],
            'body' => 'Browse verified consultants on the platform and request an introduction. Your company admin manages consultant relationships.',
            'steps' => [
                'Browse the in-app consultant directory.',
                'Request an introduction for listed practices.',
                'Track intro activity under Consultants where shown.',
            ],
            'links' => [
                ['route' => 'client.consultants.index', 'label' => 'Consultants'],
            ],
        ],
    ],

    'faq' => [
        [
            'q' => 'Do I have to report to EAD?',
            'a' => 'If you operate a facility in Abu Dhabi emirate, EAD asks for a Facility-Level MRV report each calendar year, by 31 March for the previous year. Open Reports → Abu Dhabi EAD MRV: it lists your Abu Dhabi sites and checks each against the 25,000 tCO₂e threshold. A site below it needs only the short declaration, which MENetZero fills completely.',
        ],
        [
            'q' => 'Why is my EAD figure lower than my GHG inventory?',
            'a' => 'EAD counts only Scope 1 carbon dioxide and methane, per site and calendar year. Electricity, Scope 3, refrigerant leakage and nitrous oxide are left out; the site\'s EAD page lists what was left out.',
        ],
        [
            'q' => 'Does the AI decide my emissions when I upload a bill?',
            'a' => 'No. The AI only reads the bill: supplier, period, quantities and units. MENetZero calculates the emissions with its own published emission factors, and nothing is saved until you have checked the values and clicked Approve and save.',
        ],
        [
            'q' => 'What if the AI reads a bill wrongly?',
            'a' => 'Correct the value on the bill page and click Save and recalculate before approving. If the entry is already saved, delete it in Input Data and the bill can be checked and approved again.',
        ],
        [
            'q' => 'What is the difference between Quick Input and GHG Inventory?',
            'a' => 'Quick Input is where you enter raw activity data (kWh, litres, km, etc.). GHG Inventory is the aggregated report built from those entries.',
        ],
        [
            'q' => 'Which package do I need for the UAE ESG Report and Scorecard?',
            'a' => 'ESG or Enterprise. Those unlock disclosure PDF/CSV exports (UAE ESG Report, Scorecard, GRI/IFRS). Free and Carbon allow form previews only. Enterprise adds extended KPI packs, HRIS import, assurance upload, and white-label covers. Upgrade from Plan & billing.',
        ],
        [
            'q' => 'Which package do I need for clean exports, bulk import, and Scope 3?',
            'a' => 'Free includes Scope 1 & 2, one Scope 3 entry per category, and watermarked trial downloads. Carbon unlocks clean GHG/MOCCAE/Excel/IEQT exports, bulk import and full Scope 3. ESG adds the disclosure frameworks on top. Check Plan & billing for your entitlements.',
        ],
        [
            'q' => 'Where do I see prices?',
            'a' => 'On the pricing page and on Plan & billing → Upgrade plan. Amounts are in AED and are charged at online checkout.',
        ],
        [
            'q' => 'Can I have multiple companies under one login?',
            'a' => 'Yes. If you belong to more than one company, use the company switcher in the top header after sign-in.',
        ],
        [
            'q' => 'Who should I contact for support?',
            'a' => 'Open Help & Guide and click “Email us for support”, or use the contact page at ' . rtrim((string) env('APP_URL', 'https://app.menetzero.com'), '/') . '/contact. Messages go to ' . config('mail.addresses.help.address', 'help@menetzero.com') . '.',
        ],
    ],
];
