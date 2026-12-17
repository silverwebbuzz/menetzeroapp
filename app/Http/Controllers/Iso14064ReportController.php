<?php

namespace App\Http\Controllers;

use App\Services\Iso14064ReportService;
use App\Services\PlanEntitlementService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * ISO 14064-1 is another view of the GHG inventory, not a disclosure
 * framework: it sits beside the GHG Protocol report under the same `reports`
 * permission and the same GHG PDF plan entitlement, rather than behind the
 * disclosures gate GRI and IFRS use.
 */
class Iso14064ReportController extends Controller
{
    public function __construct(
        protected Iso14064ReportService $reportService,
    ) {}

    public function preview(Request $request)
    {
        [$company, $fiscalYear, $years] = $this->resolveContext($request);

        return view('reports.iso14064', [
            'company' => $company,
            'fiscalYear' => $fiscalYear,
            'years' => $years,
            'report' => $this->reportService->build($company, $fiscalYear),
        ]);
    }

    public function exportPdf(Request $request)
    {
        [$company, $fiscalYear] = $this->resolveContext($request);
        $this->requirePlanExport($company->id, PlanEntitlementService::EXPORT_GHG_PDF, $fiscalYear);

        $report = $this->reportService->build($company, $fiscalYear);
        if (!$report['has_data']) {
            return redirect()
                ->route('reports.iso14064', ['fiscal_year' => $fiscalYear])
                ->with('error', "No emissions recorded for {$fiscalYear}, so there is nothing to export.");
        }

        $watermark = app(PlanEntitlementService::class)->exportsAreWatermarked($company->id);

        $pdf = Pdf::loadView('reports.iso14064-pdf', [
            'report' => $report,
            'companyLogo' => $company->logoDataUri(),
            'exportWatermarkText' => $watermark ? \App\Support\ExportWatermark::bannerText() : null,
            'exportWatermarkDiagonal' => $watermark ? \App\Support\ExportWatermark::pdfDiagonal() : null,
        ])->setPaper('a4', 'portrait')->setOptions([
            'isHtml5ParserEnabled' => true,
            'defaultFont' => 'dejavu sans',
        ]);

        $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($company->name ?? 'company'));
        $suffix = $watermark ? \App\Support\ExportWatermark::filenameSuffix() : '';

        return $pdf->download("iso-14064-1-ghg-report-{$fiscalYear}-{$slug}{$suffix}.pdf");
    }

    /**
     * The year comes from the URL, then the reporting-year control shared with
     * the disclosure reports, then the latest year that actually has data --
     * opening on an empty current year would look like the report is broken.
     */
    private function resolveContext(Request $request): array
    {
        $company = Auth::user()->getActiveCompany();
        if (!$company) {
            abort(403, 'No active company found.');
        }

        $this->requirePermission('reports', 'view');

        $years = $company->measurements()
            ->pluck('measurements.fiscal_year')
            ->unique()
            ->sortDesc()
            ->values();

        $fiscalYear = (int) ($request->input('fiscal_year')
            ?: session('disclosure_fiscal_year')
            ?: ($years->first() ?? now()->year));

        return [$company, $fiscalYear, $years];
    }
}
