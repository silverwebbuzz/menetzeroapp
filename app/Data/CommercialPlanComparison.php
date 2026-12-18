<?php

namespace App\Data;

/**
 * Commercial Plan v1 upgrade comparison tables (COMMERCIAL_PLAN_V1.md §7.3).
 *
 * Cell values: true = ✓, false = —, string = verbatim.
 */
class CommercialPlanComparison
{
    private const ALL_CLIENT_CODES = ['client_free', 'client_essential', 'client_carbon', 'client_esg', 'client_enterprise'];

    /** "60 bills / year", or "Unlimited" for -1, from config/bills.php. */
    public static function billAllowanceLabel(string $planCode): string
    {
        $allowance = config("bills.allowances.{$planCode}");

        return match (true) {
            $allowance === null => '—',
            (int) $allowance < 0 => 'Unlimited',
            $planCode === 'client_free' => $allowance . ' bills to try',
            default => number_format((int) $allowance) . ' bills / year',
        };
    }

    public const PLAN_COLUMNS = [
        'client_essential',
        'client_carbon',
        'client_esg',
        'client_enterprise',
    ];

    /**
     * @return array<int, array{label: string, cells: array<string, bool|string>}>
     */
    public static function operationsRows(): array
    {
        return [
            // First and highlighted: it is the newest reason to pick a package.
            // Figures come from config/bills.php, which the upload enforces.
            [
                'label' => 'Smart inputs: bills read by AI',
                'highlight' => true,
                'cells' => array_map(
                    fn (string $code) => self::billAllowanceLabel($code),
                    array_combine(self::ALL_CLIENT_CODES, self::ALL_CLIENT_CODES),
                ),
            ],
            [
                'label' => 'Locations / branches',
                'cells' => [
                    'client_free' => '1',
                    'client_essential' => '1',
                    'client_carbon' => '5',
                    'client_esg' => '5',
                    'client_enterprise' => 'Unlimited',
                ],
            ],
            [
                'label' => 'Users',
                'cells' => [
                    'client_free' => '2',
                    'client_essential' => '3',
                    'client_carbon' => '10',
                    'client_esg' => '10',
                    'client_enterprise' => 'Unlimited',
                ],
            ],
            [
                'label' => 'Scope 1 & 2 Quick Input',
                'cells' => [
                    'client_free' => true,
                    'client_essential' => true,
                    'client_carbon' => true,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'Bulk CSV / XLS import',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => true,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'Bulk data export',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => true,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'Scope 3',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => '12 entries / category',
                    'client_esg' => '12 entries / category',
                    'client_enterprise' => 'Unlimited',
                ],
            ],
            [
                'label' => 'Help guide',
                'cells' => [
                    'client_free' => 'Basic',
                    'client_essential' => 'Full',
                    'client_carbon' => 'Full',
                    'client_esg' => 'Full + disclosures',
                    'client_enterprise' => 'Full + training',
                ],
            ],
            [
                'label' => 'Disclosure forms (IFRS / GRI)',
                'cells' => [
                    'client_free' => 'Preview only',
                    'client_essential' => 'Preview only',
                    'client_carbon' => 'Preview only',
                    'client_esg' => 'Preview + export',
                    'client_enterprise' => 'Full',
                ],
            ],
            [
                'label' => 'Consultant directory',
                'cells' => [
                    'client_free' => 'Teaser',
                    'client_essential' => 'Teaser',
                    'client_carbon' => 'Request intro',
                    'client_esg' => 'Full connect',
                    'client_enterprise' => 'Priority',
                ],
            ],
        ];
    }

    /**
     * @return array<int, array{label: string, cells: array<string, bool|string>}>
     */
    public static function downloadRows(): array
    {
        return [
            [
                'label' => 'GHG Inventory PDF',
                'cells' => [
                    'client_free' => 'Watermarked',
                    'client_essential' => true,
                    'client_carbon' => true,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'MOCCAE S1 & 2 PDF',
                'cells' => [
                    'client_free' => 'Watermarked',
                    'client_essential' => true,
                    'client_carbon' => true,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'Excel results export',
                'cells' => [
                    'client_free' => 'Watermarked',
                    'client_essential' => true,
                    'client_carbon' => true,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'IEQT export (mrv.ae)',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => true,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'IFRS S1 / S2 PDF',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => false,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'GRI PDF + content index',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => false,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'UAE ESG Report PDF',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => false,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'ESG Scorecard Excel',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => false,
                    'client_esg' => true,
                    'client_enterprise' => '80+ KPIs',
                ],
            ],
            [
                'label' => 'SASB index CSV',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => false,
                    'client_esg' => true,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'GRI index 80+ rows',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => false,
                    'client_esg' => false,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'White-label UAE ESG PDF',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => false,
                    'client_esg' => false,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'Assurance PDF upload',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => false,
                    'client_esg' => false,
                    'client_enterprise' => true,
                ],
            ],
            [
                'label' => 'HRIS KPI CSV import',
                'cells' => [
                    'client_free' => false,
                    'client_essential' => false,
                    'client_carbon' => false,
                    'client_esg' => false,
                    'client_enterprise' => true,
                ],
            ],
        ];
    }

    /**
     * The three or four lines that go on a plan card.
     *
     * The full comparison tables answer "how does X differ from Y"; a card has
     * to answer "is this the one for me" in a glance, so this is deliberately
     * a short hand-picked list rather than a slice of operationsRows(). Keep it
     * in step with those tables -- a card that promises more than the table
     * shows is the version of this page people complain about.
     *
     * @return array<string, array<int, string>>
     */
    public static function cardHighlights(): array
    {
        return [
            'client_essential' => [
                'Smart inputs: ' . self::billAllowanceLabel('client_essential'),
                '1 location, 3 users',
                'Scope 1 & 2 Quick Input',
                'Clean MOCCAE, GHG & Excel exports',
                'Unlimited report regeneration',
            ],
            'client_carbon' => [
                'Smart inputs: ' . self::billAllowanceLabel('client_carbon'),
                '5 locations, 10 users',
                'Scope 3: 12 entries per category',
                'Clean MOCCAE, IEQT & GHG PDFs',
                'Bulk CSV / XLS import and export',
            ],
            'client_esg' => [
                'Smart inputs: ' . self::billAllowanceLabel('client_esg'),
                'Everything in Carbon',
                'IFRS S1 & S2, GRI and SASB exports',
                'UAE ESG Report PDF',
                'ESG Scorecard Excel',
            ],
            'client_enterprise' => [
                'Smart inputs: ' . self::billAllowanceLabel('client_enterprise'),
                'Unlimited locations and users',
                'Unlimited Scope 3',
                'White-label ESG PDF and assurance upload',
                'HRIS KPI import and priority consultants',
            ],
        ];
    }

    /**
     * Consultant review packs (checkout in Phase B).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function consultantAddOns(): array
    {
        return [
            [
                'pack_type' => 'starter_consultant',
                'name' => 'Starter + Consultant',
                'price' => 'AED 1,000',
                'price_aed' => 1000,
                'description' => '~2h data review, methodology checklist, short sign-off memo.',
                'for_plan' => 'Starter',
            ],
            [
                'pack_type' => 'growth_consultant',
                'name' => 'Growth + Consultant',
                'price' => 'AED 2,000',
                'price_aed' => 2000,
                'description' => '~4h review including disclosure narrative and export sign-off.',
                'for_plan' => 'Growth',
            ],
        ];
    }

    public static function consultantPackByType(string $packType): ?array
    {
        foreach (self::consultantAddOns() as $pack) {
            if (($pack['pack_type'] ?? '') === $packType) {
                return $pack;
            }
        }

        return null;
    }

    /**
     * @return array<string, array{name: string, tagline: string}>
     */
    public static function planLabels(): array
    {
        return [
            // Retired from checkout, still labelled: existing free companies and
            // lapsed subscriptions resolve to this code and need a display name.
            'client_free' => ['name' => 'Free', 'tagline' => 'Evaluation only — watermarked downloads'],
            'client_essential' => ['name' => 'Essential', 'tagline' => 'Scope 1 & 2 with clean MOCCAE & GHG exports'],
            'client_carbon' => ['name' => 'Carbon', 'tagline' => 'Full Scope 1-3 inventory, MOCCAE & IEQT'],
            'client_esg' => ['name' => 'ESG', 'tagline' => 'Adds IFRS S1 & S2, GRI, SASB, UAE ESG'],
            'client_enterprise' => ['name' => 'Enterprise', 'tagline' => 'Multi-entity groups and assurance'],
        ];
    }
}
