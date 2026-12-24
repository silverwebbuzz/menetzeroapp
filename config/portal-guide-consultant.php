<?php

return [
    'intro' => [
        'title' => 'How the consultant agency portal works',
        'body' => 'The consultant portal is your agency hub: manage client workspaces, buy client places, maintain your public directory profile, and respond to leads. When you enter a client workspace, you use the same emissions tools as a company — this guide covers both sides.',
        'tips' => [
            'Free includes one managed client: one site, Scope 1 & 2, and watermarked GHG, MOCCAE and Excel downloads.',
            'Each client has a Primary Reporting Year (PRY) set when you create the engagement.',
            'Carbon costs AED 2,000 and ESG AED 4,000 per client a year, excluding VAT. If you hold 5 or more clients on the same package, new clients cost AED 1,800 for Carbon or AED 3,600 for ESG. The first order for a year is at least 2 clients: AED 4,000 for Carbon or AED 8,000 for ESG. After that you can add one client at a time.',
            'Packs end on 31 December. During the year you pay only for the days left. Next year’s packs go on sale 45 days before.',
            'You can hold several packs at once, for example Carbon and ESG. Pick one when you add a client.',
        ],
    ],

    /*
     * "Start here" checklist, rendered first on the guide page. Screenshot
     * srcs fall back to the drawn mock in screenshot.variant until the real
     * image is uploaded under public/ (see guide-highlight).
     */
    'setup' => [
        'title' => 'Setup checklist: get your agency ready',
        'body' => 'Do these steps in order the first time you use the consultant portal. Steps 1–2 get you listed in the directory. Steps 3–5 get your first client working end to end. Steps 6–8 are for when you need them: more clients, Abu Dhabi EAD reports and your own team.',
        'steps' => [
            [
                'title' => 'Complete your consultant profile',
                'badge' => 'Required',
                'who' => 'Consultant',
                'route' => 'consultant.profile.edit',
                'link_label' => 'Edit profile',
                'points' => [
                    'Enter your name and practice (company) name. Both are required.',
                    'Add a short bio, your specialties, the emirates you work in, languages and years of experience.',
                    'Add your trade licence number, website and LinkedIn, and tick MOCCAE experience if it applies.',
                    'Click Save. You submit the profile for review at the end of step 2.',
                ],
                'why' => 'Companies find you in the consultant directory from this profile, and your practice name appears in client workspaces.',
                'done' => 'Your profile shows a status of Draft or Pending review on the dashboard.',
                'screenshot' => [
                    'src' => 'images/help/consultant/setup/01-profile.webp',
                    'variant' => 'directory-profile',
                    'title' => 'Profile → directory listing',
                ],
            ],
            [
                'title' => 'Upload verification documents and submit for review',
                'badge' => 'Required',
                'who' => 'Consultant',
                'route' => 'consultant.documents.index',
                'link_label' => 'Open Documents',
                'points' => [
                    'Upload your trade licence and your CV. Both are needed before you can submit.',
                    'Add any certifications that support your profile, such as GHG or ISO auditor certificates.',
                    'Go back to your profile and click Submit for review.',
                ],
                'why' => 'Profiles are only published in the directory after an admin checks these documents.',
                'done' => 'The directory status on your dashboard changes to Pending review, and then to Approved.',
                'screenshot' => [
                    'src' => 'images/help/consultant/setup/02-documents.webp',
                    'variant' => 'documents-list',
                    'title' => 'Documents',
                ],
            ],
            [
                'title' => 'Add your first managed client',
                'badge' => 'Required',
                'who' => 'Consultant',
                'route' => 'consultant.clients.create',
                'link_label' => 'Add client',
                'points' => [
                    'Enter the client\'s company name and Primary Reporting Year (PRY). Both are required.',
                    'Always set Country, and for the UAE the Emirate. The form lets you skip them, but the client cannot enter data until Country is set.',
                    'Add sector, industry and a contact person so reports print correctly.',
                    'If you hold more than one capacity package, choose which one this client uses (for example Carbon or ESG).',
                    'Free includes one managed client. Buy packs (step 6) for more clients or clean exports.',
                ],
                'why' => 'The client record is the company workspace where all of their emissions, reports and disclosures live.',
                'done' => 'The client appears in your Clients list and in the workspace switcher.',
                'screenshot' => [
                    'src' => 'images/help/consultant/setup/03-add-client.webp',
                    'variant' => 'client-row',
                    'title' => 'Clients → Add client',
                ],
            ],
            [
                'title' => 'Enter the client workspace',
                'badge' => 'Required',
                'who' => 'Consultant',
                'route' => 'consultant.workspace.switcher',
                'link_label' => 'Open Workspaces',
                'points' => [
                    'Open Workspaces and click Open on the client\'s card.',
                    'A bar at the top shows which client you are working in.',
                    'Everything you do now is saved to that client, not to your agency.',
                    'Use Exit workspace to return to your agency hub.',
                ],
                'why' => 'Locations, data entry and reports only exist inside a client workspace.',
                'done' => 'The header shows the client\'s name and the client portal menu.',
                'screenshot' => [
                    'src' => 'images/help/consultant/setup/04-workspace.webp',
                    'variant' => 'agency-header',
                    'title' => 'Inside a client workspace',
                ],
            ],
            [
                'title' => 'Set up the client: locations, boundaries, data',
                'badge' => 'Required',
                'who' => 'Consultant, inside the client workspace',
                'route' => 'consultant.company-guide',
                'anchor' => 'setup',
                'link_label' => 'Open the company setup checklist',
                'points' => [
                    'Follow steps 2–7 of the company setup checklist for this client.',
                    'Add every site as a location, with the correct city so the right emirate electricity factor applies.',
                    'Set emission boundaries for each location.',
                    'Set the reporting methodology: base year, intensity denominator and Scope 3 coverage.',
                    'Enter the client\'s bills: upload PDFs or photos with Upload bill, where the AI reads them and you approve, or type them in Input Data. Then check the GHG Inventory.',
                    'Repeat steps 3–5 for each new client. Each one uses a place from your capacity.',
                ],
                'why' => 'A client with no location cannot enter any data, and a source left out of the boundaries cannot be entered at all, so it is missing from their totals.',
                'done' => 'The client\'s GHG Inventory shows emissions for every location, and their emissions count towards your agency dashboard\'s portfolio total.',
                'screenshot' => [
                    'src' => 'images/help/consultant/setup/05-client-setup.webp',
                    'variant' => 'boundary-checklist',
                    'theme' => 'company',
                    'title' => 'Client workspace → Emission boundaries',
                ],
            ],
            [
                'title' => 'Buy client capacity when you are ready',
                'badge' => 'Optional',
                'who' => 'Consultant',
                'route' => 'consultant.packs.index',
                'link_label' => 'Open Plans & Billing',
                'points' => [
                    'Choose Carbon or ESG and how many clients you need. The first order for a year is at least 2, and after that you can add one at a time. For Enterprise, contact support.',
                    'You can hold both, for example 5 Carbon clients and 5 ESG clients. A new pack is added to the ones you have.',
                    'Pay online in AED. Capacity activates as soon as the payment clears.',
                    'Each purchase appears as its own capacity row with its own expiry date.',
                ],
                'why' => 'Free covers one client with watermarked downloads. Paid capacity unlocks more clients and clean official exports.',
                'done' => 'The Client capacity card on your dashboard shows the new slots.',
                'screenshot' => [
                    'src' => 'images/help/consultant/setup/06-packs.webp',
                    'variant' => 'pack-card',
                    'title' => 'Plans & Billing',
                ],
            ],
            [
                'title' => 'Abu Dhabi clients: prepare the EAD MRV report',
                'badge' => 'Optional',
                'who' => 'Consultant, with the client approving',
                'route' => 'consultant.ead.index',
                'link_label' => 'Open Abu Dhabi EAD MRV',
                'points' => [
                    'Open Abu Dhabi EAD MRV in the sidebar and pick the calendar year. Every Abu Dhabi site of your clients is listed, with its Scope 1 CO₂ + CH₄ total against the 25,000 t threshold.',
                    'Click Open on a site. You land on its EAD page inside that client\'s workspace.',
                    'Upload the blank EAD template once per client, exactly as downloaded from facilitymrv.ead.ae.',
                    'Fill the facility details until the checklist is complete, and upload the fuel invoices with Upload bill so each entry carries its evidence.',
                    'For a site at or above 25,000 t, open Full MRV (3d1–4J), check the suggested classes, state the tiers, instruments, procedures and responsibilities, and save. Then click Add Full MRV · AED 3,750 on the board (partner price for one site and calendar year; AED 5,000 direct, included in Enterprise) to unlock the download, approval and verifier link.',
                    'Send the workbook to the client for approval. They approve from an email link, with no login.',
                    'Once the board shows Approved by client, the client submits the approved workbook on facilitymrv.ead.ae by 31 March.',
                    'If EAD asks for verification, share a read-only verifier link from the site page (30, 60 or 90 days, free, every visit logged).',
                ],
                'why' => 'EAD holds the operator responsible for what is submitted, so the client approves the exact workbook first, and the invoices behind every figure are kept for five years. The Abu Dhabi EAD MRV section below has a 5-minute walkthrough video of the whole flow.',
                'done' => 'The board shows Approved by client for every Abu Dhabi site, with its evidence documented.',
                'screenshot' => [
                    'src' => 'images/help/consultant/setup/07-ead.webp',
                    'variant' => 'ead-board-row',
                    'title' => 'Abu Dhabi EAD MRV',
                ],
            ],
            [
                'title' => 'Add your agency team',
                'badge' => 'Optional',
                'who' => 'Consultant (agency owner)',
                'route' => 'consultant.team.index',
                'link_label' => 'Open Team & Access',
                'points' => [
                    'Open Team & Access and invite colleagues by email.',
                    'Give each one a role: for example, client work only, without Plans & Billing or directory settings.',
                    'Remove access when someone leaves.',
                ],
                'why' => 'Colleagues can work on your clients under their own login, and nobody gets more access than they need.',
                'done' => 'Your colleagues appear in Team & Access, and can open the client workspaces their role allows.',
                'screenshot' => [
                    'src' => 'images/help/consultant/setup/08-team.webp',
                    'variant' => 'team-invite',
                    'title' => 'Team & Access',
                ],
            ],
        ],
    ],

    'sections' => [
        [
            'id' => 'dashboard',
            'title' => 'Agency dashboard',
            'summary' => 'Portfolio overview across all managed clients.',
            'highlights' => [
                [
                    'title' => 'Portfolio emissions',
                    'variant' => 'kpi-total',
                    'theme' => 'consultant',
                    'caption' => 'Combined tCO₂e across all clients that have entered data.',
                ],
                [
                    'title' => 'Client capacity',
                    'variant' => 'slot-usage',
                    'theme' => 'consultant',
                    'caption' => 'How many managed clients you have vs your Free or paid capacity.',
                ],
            ],
            'body' => 'The consultant dashboard shows aggregate emissions, active clients, capacity used, directory status, and new leads. Use it as your daily starting point.',
            'steps' => [
                'Portfolio emissions — combined tCO₂e across clients with data.',
                'Managed clients — used vs available on your Free or paid capacity.',
                'Directory status — draft, pending review, approved, or rejected.',
                'Quick actions — add client, open workspaces, buy places.',
            ],
            'links' => [
                ['route' => 'consultant.dashboard', 'label' => 'Dashboard'],
            ],
        ],
        [
            'id' => 'clients',
            'title' => 'Managed clients',
            'summary' => 'Create and maintain client company records.',
            'highlights' => [
                [
                    'title' => 'Client row',
                    'variant' => 'client-row',
                    'theme' => 'consultant',
                    'caption' => 'Shows client name, PRY, and the Enter workspace action.',
                ],
            ],
            'body' => 'Each managed client is a separate company workspace in MENetZero. You define the client name, sector, PRY, and contact details. One place of capacity is used per active client.',
            'steps' => [
                'Add client — creates the company and links it to your agency.',
                'Edit client — update PRY, display name, or engagement settings.',
                'Archive or remove — frees capacity when an engagement ends.',
            ],
            'tips' => [
                'Set PRY to the year of the report, not the year you are working in. For a 2026 report prepared in 2027, enter 2026. You can enter data only for that year.',
                'Say “managed client” in the app — sales docs may still say “entity”; both mean one client company.',
            ],
            'links' => [
                ['route' => 'consultant.clients.index', 'label' => 'Managed clients'],
                ['route' => 'consultant.clients.create', 'label' => 'Add client'],
            ],
        ],
        [
            'id' => 'workspaces',
            'title' => 'Client workspaces',
            'summary' => 'Switch into a client’s portal to do the work.',
            'highlights' => [
                [
                    'title' => 'Agency mode header',
                    'variant' => 'agency-header',
                    'theme' => 'consultant',
                    'caption' => 'Always shows which client you are working on and their PRY.',
                ],
                [
                    'title' => 'Enter workspace',
                    'variant' => 'client-row',
                    'theme' => 'consultant',
                    'caption' => 'Opens the full company portal for that client.',
                ],
            ],
            'body' => 'Entering a workspace opens the company portal as that client. The header shows you are acting as agency with options to switch clients or return to the agency hub.',
            'steps' => [
                'Workspaces page — list all engagements with Enter / View actions.',
                'Enter workspace — full edit access (subject to your role).',
                'Read-only mode — view client data without making changes (where offered).',
                'Exit workspace — return to consultant dashboard via “Back to Agency Hub” in the header.',
            ],
            'tips' => [
                'While inside a workspace, left navigation matches the company portal: Locations, Input Data, Reports, Disclosures.',
                'Billing for the client is usually locked — capacity and upgrades go through Plans & Billing in the agency hub.',
            ],
            'links' => [
                ['route' => 'consultant.workspace.switcher', 'label' => 'Workspaces'],
            ],
        ],
        [
            'id' => 'ead',
            'title' => 'Abu Dhabi EAD MRV across clients',
            'summary' => 'Every Abu Dhabi site of every active client, its EAD status and the client\'s approval.',
            'body' => 'Abu Dhabi EAD MRV in the sidebar lists each Abu Dhabi site of your active clients for one calendar year, with its Scope 1 CO₂ + CH₄ total against EAD\'s 25,000 t threshold, how many facility details are still missing and where the client\'s approval stands. The page counts down to the 31 March deadline. Sites above the threshold come first. Open takes you into that client\'s workspace on the site\'s EAD page, where you fill the details and send the workbook to the client for approval. The client gets an email link: no login needed. They download the exact workbook, then approve it or ask for changes by typing their name. If the data changes after approval, the board shows it as out of date and you send it again.',
            'steps' => [
                'Abu Dhabi EAD MRV — pick the calendar year (defaults to last year).',
                'Open a site — you land in the client workspace on its EAD page.',
                'Complete the facility details and save them. The client\'s blank EAD template must be uploaded once.',
                'Client approval — enter the approver (prefilled from the primary contact) and click Send for approval.',
                'When the board shows Approved by client, download the approved workbook and submit it on facilitymrv.ead.ae.',
            ],
            'tips' => [
                'The approval link is shown to you once after sending, in case the email does not arrive. It expires after 30 days.',
                'Sending again withdraws the earlier link.',
                'Approval is kept with the approver\'s typed name, time and IP address, and the exact file they saw.',
                'For a site above 25,000 t, the details count includes the full MRV items. Open the site and click Full MRV (3d1–4J) to state tiers, instruments, procedures and responsibilities; the workbook then carries sheets 3d1 to 4J once Full MRV is added. Add it from the Threshold column of the board: AED 3,750 partner price per site per calendar year (AED 5,000 when the client buys direct; included in Enterprise). Below the threshold the short declaration is included.',
                'Verifier access on the site page gives an accredited verifier a read-only link for 30, 60 or 90 days, with every visit and download logged. It is free and can be withdrawn at any time.',
                'The Evidence column shows how much of each site\'s tonnes is backed by an invoice. Upload fuel invoices with Upload bill inside the client workspace; the site page offers an evidence pack (.zip) for the client\'s five-year records or a verifier.',
            ],
            'links' => [
                ['route' => 'consultant.ead.index', 'label' => 'Abu Dhabi EAD MRV'],
                // Unlisted on YouTube: anyone with the link can watch, it is not searchable.
                ['url' => 'https://youtu.be/QwGNuQgVkX4', 'label' => 'Watch the 5-minute walkthrough video'],
            ],
        ],
        [
            'id' => 'packs',
            'title' => 'Plans & Billing & capacity',
            'summary' => 'Buy package depth × managed-client capacity online.',
            'highlights' => [
                [
                    'title' => 'Pack card',
                    'variant' => 'pack-card',
                    'theme' => 'consultant',
                    'caption' => 'Pick a package depth and slot count. AED prices shown before checkout.',
                ],
            ],
            'body' => 'After Free (one managed client), open Plans & Billing and buy the capacity you need at each depth (Carbon or ESG). Each purchase creates its own subscription row with its own slot count and expiry, so you can mix depths by buying more than once. Enterprise is quoted by sales.',
            'steps' => [
                'Plans & Billing — choose a package depth and how many slots you need.',
                'Checkout — pay online in AED; capacity activates when payment clears (Free stays).',
                'Add client — choose which package depth has remaining places for that workspace.',
                'Orders / renewal — history and renewal prompts when relevant.',
            ],
            'tips' => [
                'Carbon ≈ clean GHG / MOCCAE / Excel / IEQT plus full Scope 3. ESG adds the disclosure PDF suites.',
                'Enterprise is fully custom (branding, implementation, deeper ESG) — contact sales.',
                'Capacity is per package row — Carbon slots cannot be used for an ESG client.',
            ],
            'links' => [
                ['route' => 'consultant.packs.index', 'label' => 'Plans & Billing'],
                ['route' => 'consultant.orders.index', 'label' => 'Orders'],
            ],
        ],
        [
            'id' => 'directory',
            'title' => 'Directory profile & leads',
            'summary' => 'Public listing and inbound enquiries.',
            'highlights' => [
                [
                    'title' => 'Directory profile fields',
                    'variant' => 'directory-profile',
                    'theme' => 'consultant',
                    'caption' => 'Your bio and specialties appear on your public listing once approved.',
                ],
                [
                    'title' => 'Inbound lead',
                    'variant' => 'lead-row',
                    'theme' => 'consultant',
                    'caption' => 'Companies request intros — respond from the Leads page.',
                ],
            ],
            'body' => 'Once approved, your practice appears on the public consultant directory. SMEs can request introductions; you manage leads in the portal.',
            'steps' => [
                'Profile — bio, specialties, emirates, languages and experience.',
                'Documents — upload proof for verification team.',
                'Submit for review — moves status to pending until approved.',
                'Leads — respond to intro requests from companies.',
            ],
            'links' => [
                ['route' => 'consultant.profile.edit', 'label' => 'Profile'],
                ['route' => 'consultant.intro-requests.index', 'label' => 'Leads'],
            ],
        ],
        [
            'id' => 'client-tools',
            'title' => 'Working inside a client workspace',
            'summary' => 'Same tools as the company portal — on behalf of your client.',
            'highlights' => [
                [
                    'title' => 'Agency mode header',
                    'variant' => 'agency-header',
                    'theme' => 'consultant',
                    'caption' => 'Confirms you are inside a client workspace, not the agency hub.',
                ],
                [
                    'title' => 'Year & location picker',
                    'variant' => 'year-location-form',
                    'theme' => 'company',
                    'caption' => 'Same Quick Input flow as the company portal — pick these before entering data.',
                ],
                [
                    'title' => 'Input sources',
                    'variant' => 'scope-nav',
                    'theme' => 'company',
                    'caption' => 'Sidebar lists Scope 1, 2, and 3 forms available for this client.',
                ],
            ],
            'body' => 'When you enter a client workspace, use the company Help & guide for detailed steps on locations, Quick Input, reports, and disclosures. Each managed client follows the package depth of the capacity row it was created under (Carbon through Enterprise).',
            'steps' => [
                'Locations & emission boundaries — set up sites and applicable categories.',
                'Upload bill — upload a client\'s bill or fuel invoice as a PDF or photo. The AI reads it, you check and approve, and the bill is attached to the entry as evidence. It uses the client\'s bill allowance from your package.',
                'Quick Input & bulk import — enter DEWA, fuel, fleet, and Scope 3 data (within package limits).',
                'GHG Inventory — review totals and export Excel/PDF for the client (clean when a paid package is active).',
                'Disclosures — complete forms where available; PDF exports depend on entitlements.',
                'ESG Depth — stakeholder register, materiality matrix, suppliers, and targets when unlocked.',
                'Scope 1 & 2 Help Guide — field-by-field bulk import reference (linked from Input Data).',
            ],
            'links' => [
                ['route' => 'consultant.company-guide', 'label' => 'Company portal guide'],
            ],
        ],
        [
            'id' => 'team',
            'title' => 'Agency team & access',
            'summary' => 'Invite colleagues to your consultant account.',
            'highlights' => [
                [
                    'title' => 'Invite colleague',
                    'variant' => 'team-invite',
                    'theme' => 'consultant',
                    'caption' => 'Add team members who can help manage clients and directory settings.',
                ],
            ],
            'body' => 'Add team members to your agency with roles controlling access to clients, Plans & Billing, and directory settings.',
            'steps' => [
                'Invite staff by email.',
                'Assign roles with module permissions.',
                'Manage pending invitations and remove access when needed.',
            ],
            'links' => [
                ['route' => 'consultant.team.index', 'label' => 'Team & Access'],
            ],
        ],
    ],

    'faq' => [
        [
            'q' => 'What is the difference between the agency hub and a client workspace?',
            'a' => 'The agency hub (/consultant/dashboard) manages your practice, managed clients, and packs. A client workspace is the company portal for one client — where you enter emissions data and run reports.',
        ],
        [
            'q' => 'Can I export clean reports on Free?',
            'a' => 'Free allows data entry and watermarked GHG, MOCCAE and Excel downloads. Clean reports need a Carbon or ESG place from Plans & Billing.',
        ],
        [
            'q' => 'How do I add more than one client?',
            'a' => 'Buy a pack under Plans & Billing. The first order for a year is at least 2 clients, and after that you can add one at a time. Then click Add client and choose a pack with free places.',
        ],
        [
            'q' => 'What does it cost?',
            'a' => 'Carbon costs AED 2,000 and ESG AED 4,000 per client a year, excluding VAT. If you hold 5 or more clients on the same package, new clients cost AED 1,800 for Carbon or AED 3,600 for ESG. The first order for a year is at least 2 clients: AED 4,000 for Carbon or AED 8,000 for ESG. After that you can add one client at a time. Enterprise is quoted by sales.',
        ],
        [
            'q' => 'Can I hold Carbon and ESG packs at the same time?',
            'a' => 'Yes. Each pack keeps its own places and end date. When you add a client, pick the pack it should use.',
        ],
        [
            'q' => 'Can I upload my clients\' bills instead of typing them?',
            'a' => 'Yes. Inside the client workspace, open Upload bill and upload the PDF or photo. The AI reads it; you check the values, choose the location and year, and approve. Emissions are calculated with MENetZero\'s own factors, and the bill is kept as the entry\'s evidence. See Upload bill in the Company portal guide.',
        ],
        [
            'q' => 'Where do I get help with DEWA bills and bulk import columns?',
            'a' => 'Open Input Data in a client workspace → Scope 1 & 2 Help Guide, or use the Company portal guide section on Quick Input.',
        ],
    ],
];
