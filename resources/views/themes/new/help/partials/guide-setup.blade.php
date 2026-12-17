{{--
    MENetZero 2.0 - "Start here" setup checklist, top of every guide.

    Driven by $guide['setup'] (config/portal-guide-*.php). It replaced the
    short 'workflow' list: same order, but each step says where to go, what
    to fill in, why the system needs it and how to tell it is done.

    URL SHOWN IS THE REAL PATH: parse_url(route(...)) prints exactly what the
    reader sees in the address bar. A step can set 'path' to override it when
    the real page needs a parameter (emission boundaries live under
    /locations/{id}/...), while the button still opens the nearest real page.

    SCREENSHOTS: 'screenshot' is handed to guide-highlight unchanged, so the
    is_file() fallback applies - name a src that has not been uploaded yet and
    the step shows the drawn mock for 'variant' instead of a broken image.

    Data: $setup $portal
--}}
@php
    $setup = $setup ?? [];
    $steps = $setup['steps'] ?? [];
    $badgeClass = ['Required' => 'mnz-chip--bad', 'Recommended' => 'mnz-chip--warn', 'Optional' => 'mnz-chip--ok'];
@endphp

@if(!empty($steps))
@push('styles')
    <style>
        .gs-step { display: grid; gap: 18px; padding: 18px 16px; }
        .gs-step + .gs-step { border-top: 1px solid var(--line); }
        @media (min-width: 900px) {
            .gs-step { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); }
        }
        .gs-step__head { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 10px; }
        .gs-step__num { flex-shrink: 0; min-width: 52px; padding: 3px 6px; font-size: 10.5px;
            font-weight: 700; text-transform: uppercase; letter-spacing: .05em; text-align: center;
            background: var(--accent); color: #fff; }
        .gs-step__title { font-size: 14px; font-weight: 600; color: var(--ink); margin: 0; }
        .gs-step__meta { display: flex; flex-wrap: wrap; align-items: center; gap: 6px;
            margin-top: 5px; font-size: 11.5px; color: var(--ink-3); }
        .gs-url { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0 0 12px; }
        .gs-url code { font-size: 12px; padding: 4px 8px; background: var(--canvas-2);
            border: 1px solid var(--line); color: var(--ink); word-break: break-all; }
        .gs-note { font-size: 12.5px; line-height: 1.6; color: var(--ink-2); margin: 10px 0 0;
            padding: 8px 12px; background: var(--canvas-2); border-left: 3px solid var(--accent-line); }
        .gs-note--done { border-left-color: var(--accent); }
        .gs-note strong { color: var(--ink); }
    </style>
@endpush

<div class="mnz-panel" id="setup">
    <div class="mnz-panel__head">
        {{-- Wrapped: __head is a flex row, which would set these side by side. --}}
        <div>
            <div class="mnz-kicker" style="margin-bottom:4px">Start here</div>
            <h2 style="font-size:15px;font-weight:600;margin:0">{{ $setup['title'] ?? 'Setup checklist' }}</h2>
            @if(!empty($setup['body']))
                <p style="font-size:12.5px;color:var(--ink-2);margin:5px 0 0;line-height:1.6">{{ $setup['body'] }}</p>
            @endif
        </div>
    </div>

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
                <div class="gs-step__head">
                    <span class="gs-step__num">Step {{ $index + 1 }}</span>
                    <div>
                        <h3 class="gs-step__title">{{ $step['title'] }}</h3>
                        @if($badge || !empty($step['who']))
                            <div class="gs-step__meta">
                                @if($badge)
                                    <span class="mnz-chip {{ $badgeClass[$badge] ?? '' }}">{{ $badge }}</span>
                                @endif
                                @if(!empty($step['who']))
                                    <span>Who: {{ $step['who'] }}</span>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>

                @if($path)
                    <div class="gs-url">
                        <code>{{ $path }}</code>
                        @if($url)
                            <a href="{{ $url }}" class="mnz-btn mnz-btn--ghost">{{ $step['link_label'] ?? 'Open' }} &rarr;</a>
                        @endif
                    </div>
                @endif

                @if(!empty($step['points']))
                    <ul class="hg-list">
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
                    @include('theme-new::help.partials.guide-highlight', [
                        'highlight' => $step['screenshot'],
                        'portal' => $portal ?? 'company',
                    ])
                </div>
            @endif
        </div>
    @endforeach
</div>
@endif
