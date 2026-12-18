{{--
    Dark "talk to us" band, in the style of the menetzero.com closing section.
    Optional: $eyebrow, $headline, $highlight, $text.
--}}
@php
    $contact = config('bills.smart_inputs.contact_email');
    $website = config('bills.smart_inputs.website_url');
    $subject = $subject ?? 'Smart inputs for our company';
@endphp
<section class="relative overflow-hidden" style="background:#071316;">
    <div class="pointer-events-none absolute inset-x-0 bottom-0 h-64" style="background:radial-gradient(ellipse at 50% 100%, rgba(13,148,136,0.28), transparent 65%);"></div>
    <div class="relative mkt-container py-16 md:py-20 text-center">
        <div class="flex items-center justify-center gap-3 text-xs font-medium uppercase tracking-[0.25em] text-teal-400">
            <span class="h-px w-8 bg-teal-500/60"></span>{{ $eyebrow ?? 'Questions?' }}<span class="h-px w-8 bg-teal-500/60"></span>
        </div>
        <h2 class="mt-4 text-3xl md:text-5xl font-bold leading-tight text-white">
            {{ $headline ?? 'Turn every bill into' }}
            <span class="block text-teal-400">{{ $highlight ?? 'an audit-ready footprint' }}</span>
        </h2>
        <p class="mx-auto mt-5 max-w-xl text-base text-slate-300">
            {{ $text ?? 'Talk to us about your sites, your suppliers and your reporting deadline. We’ll show you how Smart inputs fits in.' }}
        </p>
        <div class="mt-8 flex flex-wrap justify-center gap-3">
            <a href="mailto:{{ $contact }}?subject={{ rawurlencode($subject) }}"
               class="inline-flex items-center gap-2 rounded-full bg-teal-600 px-6 py-3 text-sm font-semibold text-white hover:bg-teal-500">
                Email {{ $contact }} <span aria-hidden="true">→</span>
            </a>
            <a href="{{ $website }}" target="_blank" rel="noopener"
               class="inline-flex items-center gap-2 rounded-full border border-teal-500/60 px-6 py-3 text-sm font-semibold text-teal-300 hover:bg-teal-500/10">
                Explore MENetZero
            </a>
        </div>
        <div class="mt-8 flex flex-wrap justify-center gap-x-8 gap-y-2 text-sm text-slate-400">
            <span>✓ From AED 499 / year</span>
            <span>✓ MOCCAE-ready Scope 1 &amp; 2 reports</span>
            <span>✓ Built for UAE companies</span>
        </div>
    </div>
</section>
