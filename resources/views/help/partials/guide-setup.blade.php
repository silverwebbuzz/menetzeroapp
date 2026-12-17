{{--
    "Start here" setup checklist (old theme). Same data and rules as
    themes/new/help/partials/guide-setup.blade.php - see the notes there on
    the 'path' override and the screenshot fallback.

    Data: $setup $portal
--}}
@php
    $setup = $setup ?? [];
    $steps = $setup['steps'] ?? [];
    $badgeClass = ['Required' => 'badge-danger', 'Recommended' => 'badge-warning', 'Optional' => 'badge-success'];
@endphp

@if(!empty($steps))
@push('styles')
    <style>
        .gs-step { display: grid; gap: 1.25rem; padding: 1.25rem 0; }
        .gs-step + .gs-step { border-top: 1px solid #e2e8f0; }
        @media (min-width: 900px) {
            .gs-step { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); }
        }
        .gs-url code { font-size: 0.75rem; padding: 0.25rem 0.5rem; background: #f8fafc;
            border: 1px solid #e2e8f0; border-radius: 0.25rem; word-break: break-all; }
        .gs-note { font-size: 0.8125rem; line-height: 1.6; margin: 0.75rem 0 0;
            padding: 0.5rem 0.75rem; background: #f8fafc; border-left: 3px solid var(--brand-softer, #cbd5e1); }
        .gs-note--done { border-left-color: var(--brand, #0f766e); }
    </style>
@endpush

<div class="card mb-6" id="setup">
    <div class="card-header">
        <h2 class="card-title">{{ $setup['title'] ?? 'Setup checklist' }}</h2>
        @if(!empty($setup['body']))
            <p class="card-subtitle">{{ $setup['body'] }}</p>
        @endif
    </div>
    <div class="card-body">
        @foreach($steps as $index => $step)
            @php
                $url = !empty($step['route'])
                    ? route($step['route'], $step['route_params'] ?? []) . (!empty($step['anchor']) ? '#' . $step['anchor'] : '')
                    : null;
                $path = $step['path'] ?? ($url ? parse_url($url, PHP_URL_PATH) : null);
                $badge = $step['badge'] ?? null;
            @endphp
            <div class="gs-step" id="setup-step-{{ $index + 1 }}">
                <div>
                    <div class="flex items-start gap-3 mb-2">
                        <span class="portal-guide-step__num">{{ $index + 1 }}</span>
                        <div>
                            <strong>Step {{ $index + 1 }}: {{ $step['title'] }}</strong>
                            <div class="flex flex-wrap items-center gap-2 mt-1 text-xs text-slate-500">
                                @if($badge)
                                    <span class="badge {{ $badgeClass[$badge] ?? '' }}">{{ $badge }}</span>
                                @endif
                                @if(!empty($step['who']))
                                    <span>Who: {{ $step['who'] }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if($path)
                        <div class="gs-url flex flex-wrap items-center gap-2 mb-3">
                            <code>{{ $path }}</code>
                            @if($url)
                                <a href="{{ $url }}" class="btn btn-secondary btn-sm">{{ $step['link_label'] ?? 'Open' }} →</a>
                            @endif
                        </div>
                    @endif

                    @if(!empty($step['points']))
                        <ul class="portal-guide-list">
                            @foreach($step['points'] as $point)
                                <li>{{ $point }}</li>
                            @endforeach
                        </ul>
                    @endif

                    @if(!empty($step['why']))
                        <p class="gs-note"><strong>Why it matters:</strong> {{ $step['why'] }}</p>
                    @endif
                    @if(!empty($step['done']))
                        <p class="gs-note gs-note--done"><strong>Done when:</strong> {{ $step['done'] }}</p>
                    @endif
                </div>

                @if(!empty($step['screenshot']))
                    <div>
                        @include('help.partials.guide-highlight', [
                            'highlight' => $step['screenshot'],
                            'portal' => $portal ?? 'company',
                        ])
                    </div>
                @endif
            </div>
        @endforeach
    </div>
</div>
@endif
