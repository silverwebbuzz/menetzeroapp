<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>ISO 14064-1 GHG Report — {{ $report['company']->name }}</title>
    <style>
        @page { margin: 24mm 16mm 20mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #1f2937; line-height: 1.45; }
        .brand-bar { height: 4px; background: #059669; margin-bottom: 14px; }
        h1 { font-size: 19px; color: #065f46; margin: 0; }
        h2 { font-size: 12.5px; color: #065f46; border-bottom: 1px solid #d1fae5; padding-bottom: 4px; margin: 18px 0 8px 0; }
        p { margin: 4px 0 6px 0; }
        table.iso-kv, table.iso-data { width: 100%; border-collapse: collapse; margin: 6px 0; }
        table.iso-kv th { width: 34%; text-align: left; font-weight: bold; color: #374151; padding: 4px 6px; border-bottom: 1px solid #f3f4f6; vertical-align: top; }
        table.iso-kv td { padding: 4px 6px; border-bottom: 1px solid #f3f4f6; }
        table.iso-data th, table.iso-data td { border: 1px solid #e5e7eb; padding: 4px 6px; text-align: left; vertical-align: top; }
        table.iso-data th { background: #ecfdf5; }
        .num { text-align: right !important; white-space: nowrap; }
        .iso-sub td { color: #4b5563; padding-left: 16px; font-size: 8.5px; }
        .iso-total td { font-weight: bold; background: #f9fafb; }
        .iso-muted { color: #6b7280; font-size: 8.5px; }
        .headline td { border: 1px solid #d1fae5; padding: 8px; text-align: center; }
        .headline .value { font-size: 15px; font-weight: bold; color: #065f46; }
        .missing { border: 1px solid #fcd34d; background: #fffbeb; padding: 8px 10px; margin: 10px 0; }
        .trial-banner { background: #fef2f2; border: 2px solid #ef4444; color: #991b1b; font-size: 9px; font-weight: bold; text-align: center; padding: 8px 10px; margin-bottom: 14px; }
        .trial-watermark { position: fixed; top: 38%; left: 8%; width: 84%; text-align: center; font-size: 36px; font-weight: bold; color: #ef4444; opacity: 0.18; }
    </style>
</head>
<body>
    @if(!empty($exportWatermarkText))
        <div class="trial-watermark">{!! nl2br(e($exportWatermarkDiagonal)) !!}</div>
    @endif

    <div class="brand-bar"></div>

    @if(!empty($exportWatermarkText))
        <div class="trial-banner">{{ $exportWatermarkText }}</div>
    @endif

    @if(!empty($companyLogo))
        <img src="{{ $companyLogo }}" alt="" style="max-height:44px;margin-bottom:10px;">
    @endif
    <h1>Greenhouse Gas Report</h1>
    <p class="iso-muted">{{ $report['company']->name }} · Year {{ $report['fiscal_year'] }} · {{ $report['standard'] }} · Generated {{ $report['generated_at'] }}</p>

    <table class="headline" style="width:100%;border-collapse:collapse;margin-top:10px;">
        <tr>
            <td><div class="iso-muted">Total emissions</div><div class="value">{{ number_format($report['total_tonnes'], 2) }}</div><div class="iso-muted">tCO₂e</div></td>
            <td><div class="iso-muted">Direct (Category 1)</div><div class="value">{{ number_format($report['direct_tonnes'], 2) }}</div><div class="iso-muted">tCO₂e</div></td>
            <td><div class="iso-muted">Indirect (Categories 2–6)</div><div class="value">{{ number_format($report['indirect_tonnes'], 2) }}</div><div class="iso-muted">tCO₂e</div></td>
            <td><div class="iso-muted">Uncertainty</div><div class="value">±{{ $report['uncertainty']['total_percent'] }}%</div><div class="iso-muted">overall</div></td>
        </tr>
    </table>

    {{-- Printed in the PDF too: a report that silently omits required
         disclosures would be presented as complete when it is not. --}}
    @if($report['missing'] !== [])
        <div class="missing">
            <strong>Disclosures not yet complete</strong>
            <ul style="margin:4px 0 0 14px;padding:0;">
                @foreach($report['missing'] as $item)
                    <li>{{ $item }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @include('reports.partials.iso14064-body')

    <p class="iso-muted" style="margin-top:16px;">
        Prepared in MENetZero from the organisation's recorded activity data. This report has not been verified unless stated in section 1.
    </p>
</body>
</html>
