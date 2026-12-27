<?php

namespace App\Support;

use App\Models\MeasurementData;
use App\Models\User;
use App\Services\ConsultantAgencyEntitlementService;
use App\Services\PlanEntitlementService;
use App\Services\SubscriptionService;

/**
 * View-layer helper for Commercial Plan v1 UI gates (C3+).
 */
class PlanGate
{
    /** @var array<string, array<string, mixed>|null> Memo for planSummary(). */
    protected array $planSummaryCache = [];

    public function __construct(
        protected ?int $companyId,
        protected PlanEntitlementService $entitlements,
    ) {
    }

    public static function forUser(?User $user): self
    {
        $company = ($user && method_exists($user, 'getActiveCompany'))
            ? $user->getActiveCompany()
            : null;

        return new self(
            $company?->id,
            app(PlanEntitlementService::class),
        );
    }

    public static function forCompany(?int $companyId): self
    {
        return new self($companyId, app(PlanEntitlementService::class));
    }

    public function hasCompany(): bool
    {
        return $this->companyId !== null;
    }

    public function companyId(): ?int
    {
        return $this->companyId;
    }

    public function isScope3Locked(): bool
    {
        if (!$this->companyId) {
            return true;
        }

        return $this->entitlements->isScope3Locked($this->companyId);
    }

    public function canBulkImport(): bool
    {
        return $this->companyId && $this->entitlements->canBulkImport($this->companyId)['allowed'];
    }

    public function bulkImportMessage(): string
    {
        return $this->entitlements->canBulkImport($this->companyId ?? 0)['message']
            ?? 'Bulk import requires a paid plan.';
    }

    public function canBulkExport(): bool
    {
        return $this->companyId && $this->entitlements->canBulkExport($this->companyId)['allowed'];
    }

    public function bulkExportMessage(): string
    {
        return $this->entitlements->canBulkExport($this->companyId ?? 0)['message']
            ?? 'Bulk export requires a paid plan.';
    }

    public function canHelpGuide(): bool
    {
        return $this->companyId && $this->entitlements->canAccessHelpGuide($this->companyId)['allowed'];
    }

    public function helpGuideMessage(): string
    {
        return $this->entitlements->canAccessHelpGuide($this->companyId ?? 0)['message']
            ?? 'Full help guide requires a paid package.';
    }

    public function canExport(string $exportCode, ?int $fiscalYear = null): bool
    {
        if (!$this->companyId) {
            return false;
        }

        return $this->entitlements->canExport($this->companyId, $exportCode, $fiscalYear)['allowed'];
    }

    public function exportMessage(string $exportCode, ?int $fiscalYear = null): string
    {
        return $this->entitlements->canExport($this->companyId ?? 0, $exportCode, $fiscalYear)['message']
            ?? 'Upgrade to unlock this export.';
    }

    public function isManagedClient(): bool
    {
        if (!$this->companyId) {
            return false;
        }

        return app(ConsultantAgencyEntitlementService::class)->isManagedClient($this->companyId);
    }

    /** Consultant is working inside a managed client workspace (not direct client billing). */
    public function isAgencyWorkspace(): bool
    {
        return $this->isManagedClient();
    }

    public function agencyLockedMessage(string $featureName = 'This feature'): string
    {
        return "{$featureName} requires paid managed clients. Buy client capacity from Agency packs.";
    }

    public function upgradeRoute(): string
    {
        if ($this->isAgencyWorkspace()) {
            return route('consultant.packs.index');
        }

        return route('subscriptions.upgrade');
    }

    public function upgradeButtonLabel(string $clientLabel = 'Upgrade Package'): string
    {
        if ($this->isAgencyWorkspace()) {
            return 'Agency packs';
        }

        // Named plans must not leak into a button label: the plan a user needs
        // depends on the feature they hit, and prices are confirmed offline.
        // 'upgrade' is deliberately NOT in this list any more — it used to be,
        // which silently rewrote every "Upgrade" caller back to the old wording.
        if (str_contains(strtolower($clientLabel), 'starter')
            || str_contains(strtolower($clientLabel), 'growth')
            || str_contains(strtolower($clientLabel), 'view plans')
            || str_contains(strtolower($clientLabel), 'view upgrade')) {
            return 'Upgrade Package';
        }

        return $clientLabel !== '' ? $clientLabel : 'Upgrade Package';
    }

    public function lockedFeatureMessage(string $clientMessage, string $featureName = 'This feature'): string
    {
        if ($this->isAgencyWorkspace()) {
            return $this->agencyLockedMessage($featureName);
        }

        return $clientMessage;
    }

    public function managedReportingYearMode(?int $fiscalYear = null): ?string
    {
        if (!$this->companyId || !$this->isManagedClient() || $fiscalYear === null) {
            return null;
        }

        return app(ConsultantAgencyEntitlementService::class)
            ->reportingYearModeForCompany($this->companyId, $fiscalYear);
    }

    /**
     * Whether Quick Input / disclosures may create or edit data for this fiscal year.
     */
    public function canWriteReportingYear(?int $fiscalYear = null): bool
    {
        if (!$this->companyId || $fiscalYear === null) {
            return false;
        }

        return $this->entitlements->canWriteForReportingYear($this->companyId, $fiscalYear)['allowed'];
    }

    public function writeReportingYearMessage(?int $fiscalYear = null): string
    {
        if (!$this->companyId || $fiscalYear === null) {
            return 'Select a fiscal year to edit.';
        }

        return $this->entitlements->canWriteForReportingYear($this->companyId, $fiscalYear)['message']
            ?? 'This fiscal year is locked for editing.';
    }

    public function managedPreviewBannerMessage(?int $fiscalYear = null): ?string
    {
        if (!$this->companyId) {
            return null;
        }

        $managed = app(ConsultantAgencyEntitlementService::class)
            ->previewBannerMessage($this->companyId, $fiscalYear);

        if ($managed !== null) {
            return $managed;
        }

        // Direct company: show banner when FY is outside writable subscription term.
        if ($fiscalYear === null || $this->isManagedClient()) {
            return null;
        }

        $write = $this->entitlements->canWriteForReportingYear($this->companyId, $fiscalYear);
        if ($write['allowed']) {
            return null;
        }

        return $write['message'];
    }

    public function canDisclosureExport(?int $fiscalYear = null): bool
    {
        if (!$this->companyId) {
            return false;
        }

        $base = $this->entitlements->canExportDisclosures($this->companyId, $fiscalYear);
        if (!$base['allowed']) {
            return false;
        }

        return true;
    }

    public function disclosureExportMessage(?int $fiscalYear = null): string
    {
        return $this->entitlements->canExportDisclosures($this->companyId ?? 0, $fiscalYear)['message']
            ?? 'IFRS and GRI downloads require an activated package.';
    }

    public function canDisclosureExportType(string $exportCode, ?int $fiscalYear = null): bool
    {
        if (!$this->canDisclosureExport($fiscalYear)) {
            return false;
        }

        return $this->canExport($exportCode, $fiscalYear);
    }

    public function exportsAreWatermarked(): bool
    {
        if (!$this->companyId) {
            return false;
        }

        return $this->entitlements->exportsAreWatermarked($this->companyId);
    }

    public function watermarkBannerMessage(): string
    {
        return 'These downloads are watermarked Free trial files — draft only, not for regulatory submission or auditor delivery. Upgrade your package for clean official exports.';
    }

    /** Starter-tier exports (GHG, MOCCAE, Excel, IEQT). */
    public function needsStarterForExports(): bool
    {
        if (!$this->companyId) {
            return true;
        }

        return !$this->canExport(PlanEntitlementService::EXPORT_GHG_PDF);
    }

    /** Growth-tier disclosure PDF exports. */
    public function needsGrowthForDisclosures(): bool
    {
        if (!$this->companyId) {
            return true;
        }

        return !$this->canDisclosureExport();
    }

    /**
     * Usage meters for Plan & billing hub (C6).
     *
     * @return array<string, array{used: int, limit: int|null, label: string}>
     */
    public function usageMeters(): array
    {
        if (!$this->companyId) {
            return [];
        }

        $subscriptionService = app(SubscriptionService::class);
        $limits = $subscriptionService->getPlanLimits($this->companyId);

        return [
            'locations' => [
                'label' => 'Locations',
                'used' => $subscriptionService->getCurrentUsage($this->companyId, 'locations'),
                'limit' => $this->normalizeLimit($limits['locations'] ?? null),
            ],
            'users' => [
                'label' => 'Users',
                'used' => $subscriptionService->getCurrentUsage($this->companyId, 'users'),
                'limit' => $this->normalizeLimit($limits['users'] ?? null),
            ],
            'scope3_categories' => [
                'label' => 'Scope 3 categories',
                'used' => $this->scope3CategoriesUsed(),
                'limit' => $this->normalizeLimit($this->scope3CategoriesLimit()),
            ],
        ] + $this->billsMeter();
    }

    /**
     * Bills read this term, including top-ups in the limit. Only shown once
     * in-app bill upload is switched on, so the meter never counts a feature
     * the company cannot use.
     *
     * @return array<string, array{label: string, used: int, limit: ?int}>
     */
    protected function billsMeter(): array
    {
        $company = config('bills.app.enabled') ? \App\Models\Company::find($this->companyId) : null;
        if (!$company) {
            return [];
        }

        $allowance = app(\App\Services\Bills\BillAllowance::class)->forCompany($company);

        return [
            'bills' => [
                'label' => $allowance['per_term'] ? 'Bills read by AI (this term)' : 'Bills read by AI',
                'used' => $allowance['used'],
                'limit' => $allowance['unlimited'] ? null : $allowance['included'] + $allowance['top_up'],
            ],
        ];
    }

    /**
     * @return list<array{label: string, allowed: bool, hint: string|null}>
     */
    public function dataEntitlementsList(): array
    {
        return [
            [
                'label' => 'Scope 1 & 2',
                'allowed' => true,
                'hint' => null,
            ],
            [
                'label' => 'Bulk import',
                'allowed' => $this->canBulkImport(),
                'hint' => $this->canBulkImport() ? null : 'Upgrade Package',
            ],
            [
                'label' => 'Scope 3',
                'allowed' => !$this->isScope3Locked(),
                'hint' => $this->scope3EntitlementHint(),
            ],
            [
                'label' => 'Disclosure forms',
                'allowed' => true,
                'hint' => $this->canDisclosureExport() ? null : 'Preview only',
            ],
            [
                'label' => 'Help guide',
                'allowed' => $this->canHelpGuide(),
                'hint' => $this->canHelpGuide() ? null : 'Basic only',
            ],
        ];
    }

    /**
     * @return list<array{label: string, allowed: bool, hint: string|null}>
     */
    public function downloadEntitlementsList(): array
    {
        $items = [
            ['label' => 'GHG PDF', 'code' => PlanEntitlementService::EXPORT_GHG_PDF],
            ['label' => 'MOCCAE PDF', 'code' => PlanEntitlementService::EXPORT_MOCCAE_PDF],
            ['label' => 'Excel', 'code' => PlanEntitlementService::EXPORT_EXCEL],
            ['label' => 'IEQT', 'code' => PlanEntitlementService::EXPORT_IEQT],
            ['label' => 'IFRS S1/S2 PDF', 'code' => PlanEntitlementService::EXPORT_IFRS_S2_PDF],
            ['label' => 'GRI PDF', 'code' => PlanEntitlementService::EXPORT_GRI_PDF],
            ['label' => 'UAE ESG Report PDF', 'code' => PlanEntitlementService::EXPORT_UAE_ESG_PDF],
        ];

        return array_map(function (array $item) {
            $allowed = $this->canExport($item['code']);
            $hint = null;
            if (!$allowed) {
                $hint = 'Upgrade Package';
            } elseif ($this->exportsAreWatermarked()) {
                $hint = 'Watermarked trial';
            }

            return [
                'label' => $item['label'],
                'allowed' => $allowed,
                'hint' => $hint,
            ];
        }, $items);
    }

    /**
     * Plan summary for the sidebar card, which renders on EVERY portal page.
     *
     * Memoised because getActiveSubscription() is an uncached query and this
     * gate already calls it several times per render — an always-visible card
     * must not add another one on top of that.
     *
     * A managed client gets 'managed' => true and no action: billing lives on
     * the consultant's account (RestrictManagedClientBilling redirects them
     * away from the billing pages entirely), so offering an upgrade button
     * here would lead somewhere they are bounced out of.
     *
     * @return array{
     *   company: string|null,
     *   plan: string,
     *   managed: bool,
     *   paid: bool,
     *   days_left: int|null,
     *   expiring: bool,
     *   expired: bool,
     *   action_url: string|null,
     *   action_label: string|null
     * }|null
     */
    public function planSummary(): ?array
    {
        if (array_key_exists('summary', $this->planSummaryCache)) {
            return $this->planSummaryCache['summary'];
        }

        return $this->planSummaryCache['summary'] = $this->buildPlanSummary();
    }

    /** @return array<string, mixed>|null */
    protected function buildPlanSummary(): ?array
    {
        if (!$this->companyId) {
            return null;
        }

        $company = \App\Models\Company::find($this->companyId);
        if (!$company) {
            return null;
        }

        // Managed clients: show what they are on, but never an upgrade action.
        if ($this->isManagedClient()) {
            return [
                'company' => $company->name,
                'plan' => 'Managed by consultant',
                'managed' => true,
                'paid' => false,
                'days_left' => null,
                'expiring' => false,
                'expired' => false,
                'action_url' => null,
                'action_label' => null,
            ];
        }

        $subscription = app(SubscriptionService::class)->getActiveSubscription($this->companyId, 'client');
        $paid = $subscription ? app(SubscriptionService::class)->isPaidSubscription($subscription) : false;

        $daysLeft = null;
        if ($subscription?->expires_at) {
            $daysLeft = (int) now()->startOfDay()->diffInDays($subscription->expires_at->copy()->startOfDay(), false);
        }

        // Only a PAID plan can expire in a way the user must act on. Free has
        // an expires_at too, and counting it down would nag every free user
        // forever about a renewal that costs nothing.
        $expired = $paid && $daysLeft !== null && $daysLeft < 0;
        $expiring = $paid && !$expired && $daysLeft !== null && $daysLeft <= 45;

        return [
            'company' => $company->name,
            'plan' => $subscription?->plan?->plan_name ?? 'Free',
            'managed' => false,
            'paid' => $paid,
            'days_left' => $paid && $daysLeft !== null ? max(0, $daysLeft) : null,
            'expiring' => $expiring,
            'expired' => $expired,
            'action_url' => $this->upgradeRoute(),
            'action_label' => $paid && ($expiring || $expired) ? 'Renew plan' : 'Upgrade plan',
        ];
    }

    public function consultantDirectoryLabel(): string
    {
        if (!$this->companyId) {
            return 'Teaser';
        }

        $level = app(PlanEntitlementService::class)->consultantDirectoryLevel($this->companyId);

        return match ($level) {
            'partial' => 'Request intro',
            'full' => 'Full connect',
            'priority' => 'Priority consultant',
            default => 'Teaser only',
        };
    }

    protected function scope3CategoriesUsed(): int
    {
        if (!$this->companyId) {
            return 0;
        }

        return (int) MeasurementData::query()
            ->where('scope', 'Scope 3')
            ->whereHas('measurement.location', fn ($q) => $q->where('company_id', $this->companyId))
            ->distinct()
            ->count('emission_source_id');
    }

    /** -1 = unlimited, 0 = locked, positive = cap. */
    protected function scope3CategoriesLimit(): int
    {
        if (!$this->companyId) {
            return 0;
        }

        $mode = app(PlanEntitlementService::class)->scope3Mode($this->companyId);

        return match ($mode) {
            'locked' => 0,
            'full' => -1,
            default => 15,
        };
    }

    protected function scope3EntitlementHint(): ?string
    {
        if ($this->isScope3Locked()) {
            return 'Upgrade Package';
        }

        $limit = app(PlanEntitlementService::class)->getScope3RecordsPerFormLimit($this->companyId ?? 0);

        if ($limit === -1) {
            return null;
        }

        return $limit === 1 ? '1 entry / category' : "{$limit} entries / category";
    }

    protected function normalizeLimit(mixed $limit): ?int
    {
        if ($limit === null) {
            return null;
        }

        $value = (int) $limit;

        return $value === -1 ? null : $value;
    }
}
