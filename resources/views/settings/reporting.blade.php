@extends('layouts.app')

@section('title', 'Company Reporting Settings - MenetZero')
@section('page-title', 'Company Reporting Settings')

@section('content')
<div class="w-full">

    {{-- BASE YEAR NUDGE. Shown only when there is data but no base year -- the
         point at which the question becomes answerable. Asking during
         onboarding (as Internal.dc.html draws it) puts the hardest question
         first, before the user has anything to compare against. --}}
    @if(($entryCount ?? 0) > 0 && blank($settings->base_year ?? null))
        <div class="bg-amber-50 border border-amber-200 rounded-lg px-4 py-3 mb-6">
            <p class="text-sm font-medium text-amber-900">Set a base year to track reductions</p>
            <p class="text-sm text-amber-800 mt-1">
                You have {{ number_format($entryCount) }}
                {{ $entryCount === 1 ? 'entry' : 'entries' }}
                @if(!empty($earliestEntry))
                    going back to {{ \Illuminate\Support\Carbon::parse($earliestEntry)->format('F Y') }}
                @endif
                . Reduction targets are measured against a base year, so nothing can be
                reported as an increase or decrease until one is set.
            </p>
        </div>
    @endif

    @if(session('success'))
        <div class="bg-green-50 border border-green-200 text-green-800 px-4 py-3 rounded-lg mb-6">{{ session('success') }}</div>
    @endif

    <div class="card mb-6">
        <div class="card-header">
            <div>
                <h3 class="card-title">GHG inventory methodology</h3>
                <p class="card-subtitle">Required for IFRS S2, MOCCAE/IEQT, and credible Scope 3 reporting.</p>
            </div>
        </div>
        <div class="card-body">
            <form method="POST" action="{{ route('settings.reporting.update') }}" class="space-y-6">
                @csrf

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Reporting year</label>
                        <input type="number" name="fiscal_year" value="{{ old('fiscal_year', $fiscalYear) }}" min="2000" max="2100" required
                               class="w-full border border-gray-300 rounded-lg px-3 py-2">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Base year</label>
                        <input type="number" name="base_year" value="{{ old('base_year', $settings->base_year) }}" min="1990" max="2100"
                               class="w-full border border-gray-300 rounded-lg px-3 py-2">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Organisational boundary</label>
                        <select name="organisational_boundary" class="w-full border border-gray-300 rounded-lg px-3 py-2" required>
                            @foreach($boundaries as $value => $label)
                                <option value="{{ $value }}" @selected(old('organisational_boundary', $settings->organisational_boundary) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1">Consolidation approach</label>
                        <select name="consolidation_approach" class="w-full border border-gray-300 rounded-lg px-3 py-2" required>
                            @foreach($boundaries as $value => $label)
                                <option value="{{ $value }}" @selected(old('consolidation_approach', $settings->consolidation_approach) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">GWP version</label>
                    <select name="gwp_version" class="w-full border border-gray-300 rounded-lg px-3 py-2" required>
                        @foreach(['AR4', 'AR5', 'AR6'] as $gwp)
                            <option value="{{ $gwp }}" @selected(old('gwp_version', $settings->gwp_version) === $gwp)>IPCC {{ $gwp }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Base year rationale</label>
                    <textarea name="base_year_rationale" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2"
                              placeholder="Why this base year was chosen…">{{ old('base_year_rationale', $settings->base_year_rationale) }}</textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Recalculation policy</label>
                    <textarea name="recalculation_policy" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2"
                              placeholder="When and how you recalculate base-year emissions…">{{ old('recalculation_policy', $settings->recalculation_policy) }}</textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Recalculation threshold (%)</label>
                    <input type="number" step="0.01" min="0" max="100" name="recalculation_threshold_percent"
                           value="{{ old('recalculation_threshold_percent', $settings->recalculation_threshold_percent ?? 5) }}"
                           class="w-full border border-gray-300 rounded-lg px-3 py-2">
                    <p class="text-xs text-gray-500 mt-1">
                        Cumulative structural change, as a share of base-year emissions, that triggers a base-year
                        recalculation. 5% is the common GHG Protocol convention.
                    </p>
                </div>

                <div class="border-t border-gray-200 pt-4">
                    <h4 class="text-sm font-semibold text-gray-900 mb-1">Emissions intensity denominator</h4>
                    <p class="text-xs text-gray-500 mb-3">
                        Absolute emissions rise as the business grows. Intensity (tCO₂e per unit) shows performance
                        adjusted for that growth — regulators expect both. Recorded per reporting year.
                    </p>
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Denominator</label>
                            <select name="intensity_denominator_type" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                <option value="">— none —</option>
                                @foreach(\App\Models\CompanyReportingSetting::INTENSITY_DENOMINATORS as $denomKey => $denomMeta)
                                    <option value="{{ $denomKey }}"
                                        @selected(old('intensity_denominator_type', $settings->intensity_denominator_type) === $denomKey)>
                                        {{ $denomMeta['label'] }} ({{ $denomMeta['unit'] }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Value for this year</label>
                            <input type="number" step="0.0001" min="0" name="intensity_denominator_value"
                                   value="{{ old('intensity_denominator_value', $settings->intensity_denominator_value) }}"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2">
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Unit label</label>
                            <input type="text" name="intensity_denominator_unit" maxlength="40"
                                   value="{{ old('intensity_denominator_unit', $settings->intensity_denominator_unit) }}"
                                   placeholder="e.g. AED million"
                                   class="w-full border border-gray-300 rounded-lg px-3 py-2">
                        </div>
                    </div>
                </div>

                <div>
                    <h4 class="text-sm font-semibold text-gray-900 mb-3">Scope 3 category coverage (GHG Protocol / IFRS S2)</h4>
                    <p class="text-xs text-gray-500 mb-4">Tick categories you measure and report. Unchecked categories need a brief reason for exclusion.</p>
                    <div class="space-y-3">
                        @php
                            $policyByCat = collect($settings->scope3_category_policy ?? [])->keyBy('category');
                        @endphp
                        @foreach($scope3Categories as $cat => $label)
                            @php
                                $row = $policyByCat->get($cat, ['included' => false, 'reason' => '']);
                                $included = old('scope3_included') ? in_array($cat, old('scope3_included', [])) : ($row['included'] ?? false);
                            @endphp
                            <div class="flex flex-col sm:flex-row sm:items-start gap-2 p-3 border border-gray-200 rounded-lg">
                                <label class="flex items-start gap-2 sm:w-1/2">
                                    <input type="checkbox" name="scope3_included[]" value="{{ $cat }}" @checked($included) class="mt-1">
                                    <span class="text-sm text-gray-800">{{ $label }}</span>
                                </label>
                                <input type="text" name="scope3_reason[{{ $cat }}]" value="{{ old('scope3_reason.'.$cat, $row['reason'] ?? '') }}"
                                       placeholder="Reason if excluded"
                                       class="flex-1 text-sm border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Optional. The GHG Protocol and ISO 14064-1 reports are built
                     from the same entries and the settings above; these are the
                     few extra disclosures only the ISO report asks for. --}}
                <div class="border-t border-gray-200 pt-4">
                    <h4 class="text-sm font-semibold text-gray-900 mb-1">ISO 14064-1 report (optional)</h4>
                    <p class="text-xs text-gray-500 mb-4">
                        Only needed if you produce the ISO 14064-1 report. The same data feeds both reports;
                        nothing above changes. Anything left blank is flagged in the report as missing.
                    </p>

                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Intended use and users of the report</label>
                            <textarea name="iso_intended_use" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2"
                                      placeholder="e.g. Annual GHG disclosure to the board, customers and the verification body">{{ old('iso_intended_use', $settings->iso_intended_use) }}</textarea>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Person responsible for the inventory</label>
                                <input type="text" name="iso_responsible_person" maxlength="191"
                                       value="{{ old('iso_responsible_person', $settings->iso_responsible_person) }}"
                                       placeholder="Name, role"
                                       class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Verification status</label>
                                <select name="iso_verification_status" class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                    <option value="">— not stated —</option>
                                    @foreach(\App\Models\CompanyReportingSetting::ISO_VERIFICATION_STATUSES as $value => $label)
                                        <option value="{{ $value }}" @selected(old('iso_verification_status', $settings->iso_verification_status) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Verification body</label>
                                <input type="text" name="iso_verifier" maxlength="191"
                                       value="{{ old('iso_verifier', $settings->iso_verifier) }}"
                                       placeholder="If verified or planned"
                                       class="w-full border border-gray-300 rounded-lg px-3 py-2">
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Significance criteria for indirect emissions</label>
                            <textarea name="iso_significance_criteria" rows="2" class="w-full border border-gray-300 rounded-lg px-3 py-2"
                                      placeholder="e.g. Indirect sources are significant if above 1% of total emissions, or required by a customer or regulator">{{ old('iso_significance_criteria', $settings->iso_significance_criteria) }}</textarea>
                            <p class="text-xs text-gray-500 mt-1">Clause 5.2.3: how you decided which indirect emissions to include. Excluded categories and reasons come from the Scope 3 list above.</p>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1">Activity data uncertainty (±%)</label>
                                <input type="number" step="0.01" min="0" max="100" name="iso_activity_uncertainty_percent"
                                       value="{{ old('iso_activity_uncertainty_percent', $settings->iso_activity_uncertainty_percent) }}"
                                       placeholder="{{ \App\Models\CompanyReportingSetting::ISO_DEFAULT_ACTIVITY_UNCERTAINTY }}"
                                       class="w-full border border-gray-300 rounded-lg px-3 py-2">
                                <p class="text-xs text-gray-500 mt-1">How accurate your quantities are. Default {{ \App\Models\CompanyReportingSetting::ISO_DEFAULT_ACTIVITY_UNCERTAINTY }}% suits meter readings and invoices; use more if quantities are estimated.</p>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-sm font-medium text-gray-700 mb-1">Uncertainty notes</label>
                                <textarea name="iso_uncertainty_notes" rows="3" class="w-full border border-gray-300 rounded-lg px-3 py-2"
                                          placeholder="Main sources of uncertainty and how they are being reduced">{{ old('iso_uncertainty_notes', $settings->iso_uncertainty_notes) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn btn-primary">Save settings</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
