@php
    $logoUrl = asset('images/menetzero.svg');
    // Consultant portal is unlisted while the company packages are the focus.
    // Routes still work; these links are simply not shown. See config/portals.php.
    $showConsultant = config('portals.consultant_public');
@endphp
<nav class="bg-white border-b border-gray-200 sticky top-0 z-50" x-data="{ menuOpen: false, companyAuthOpen: false, consultantAuthOpen: false }" @keydown.escape.window="menuOpen = false; companyAuthOpen = false; consultantAuthOpen = false">
    <div class="mkt-container">
        <div class="flex justify-between items-center h-16">
            <a href="{{ route('home') }}" class="mkt-brand-logo">
                <img src="{{ $logoUrl }}" alt="MIDDLE EAST NET Zero" onerror="this.src='https://app.menetzero.com/public/images/menetzero.svg'">
            </a>

            <div class="mkt-desktop-nav">
                @if(config('bills.smart_inputs.enabled'))
                    <a href="{{ route('smart-inputs.index') }}" class="mkt-nav-link inline-flex items-center gap-1.5 {{ request()->routeIs('smart-inputs.*') ? 'active' : '' }}">
                        Smart inputs <span class="rounded-full bg-teal-600 px-1.5 py-0.5 text-[10px] font-semibold uppercase leading-none text-white">New</span>
                    </a>
                @endif
                <a href="{{ route('pricing') }}" class="mkt-nav-link {{ request()->routeIs('pricing') ? 'active' : '' }}">Pricing</a>
                @if($showConsultant)
                    <a href="{{ route('consultant-list.index') }}" class="mkt-nav-link {{ request()->routeIs('consultant-list.*') ? 'active' : '' }}">Find consultants</a>
                    <a href="{{ route('consultant.landing') }}" class="mkt-nav-link {{ request()->routeIs('consultant.landing') || request()->routeIs('consultant.register') || request()->routeIs('consultant.login') ? 'active' : '' }}">For consultants</a>
                @endif
                <a href="{{ route('contact') }}" class="mkt-nav-link {{ request()->routeIs('contact') ? 'active' : '' }}">Contact</a>

                <div class="mkt-auth-menus">
                    @if($showConsultant)
                        <div class="mkt-auth-menu" @click.outside="companyAuthOpen = false">
                            <button type="button" class="mkt-auth-menu-trigger" @click="consultantAuthOpen = false; companyAuthOpen = !companyAuthOpen" :aria-expanded="companyAuthOpen">
                                Company
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div class="mkt-auth-menu-panel" x-show="companyAuthOpen" x-cloak>
                                <span class="mkt-auth-menu-label">For companies</span>
                                <a href="{{ route('login') }}" class="mkt-auth-menu-link">Sign in</a>
                                <a href="{{ route('register') }}" class="mkt-auth-menu-link mkt-auth-menu-link-primary">Sign up</a>
                            </div>
                        </div>
                        <div class="mkt-auth-menu" @click.outside="consultantAuthOpen = false">
                            <button type="button" class="mkt-auth-menu-trigger mkt-auth-menu-trigger-consultant" @click="companyAuthOpen = false; consultantAuthOpen = !consultantAuthOpen" :aria-expanded="consultantAuthOpen">
                                Consultant
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <div class="mkt-auth-menu-panel" x-show="consultantAuthOpen" x-cloak>
                                <span class="mkt-auth-menu-label">For consultants</span>
                                <a href="{{ route('consultant.login') }}" class="mkt-auth-menu-link">Sign in</a>
                                <a href="{{ route('consultant.register') }}" class="mkt-auth-menu-link mkt-auth-menu-link-primary">Sign up</a>
                            </div>
                        </div>
                    @else
                        {{-- One audience, so the "Company" dropdown has nothing to
                             disambiguate against -- sign in and sign up go straight
                             into the bar. --}}
                        <a href="{{ route('login') }}" class="mkt-btn mkt-btn-outline mkt-btn-sm">Sign in</a>
                        <a href="{{ route('register') }}" class="mkt-btn mkt-btn-primary mkt-btn-sm">Sign up</a>
                    @endif
                </div>
            </div>

            <button type="button" class="mkt-nav-toggle lg:hidden" @click="menuOpen = !menuOpen" :aria-expanded="menuOpen" aria-label="Toggle menu">
                <svg x-show="!menuOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
                <svg x-show="menuOpen" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="display:none;">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <div class="mkt-mobile-menu lg:hidden" :class="{ 'is-open': menuOpen }">
            <div class="flex flex-col gap-1 pb-4">
                @if(config('bills.smart_inputs.enabled'))
                    <a href="{{ route('smart-inputs.index') }}" class="mkt-nav-link px-1">Smart inputs <span class="rounded-full bg-teal-600 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-white">New</span></a>
                @endif
                <a href="{{ route('pricing') }}" class="mkt-nav-link px-1">Pricing</a>
                @if($showConsultant)
                    <a href="{{ route('consultant-list.index') }}" class="mkt-nav-link px-1">Find consultants</a>
                    <a href="{{ route('consultant.landing') }}" class="mkt-nav-link px-1">For consultants</a>
                @endif
                <a href="{{ route('contact') }}" class="mkt-nav-link px-1">Contact</a>

                @if($showConsultant)
                    <div class="pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-400 px-1">Company</div>
                @else
                    <div class="pt-3"></div>
                @endif
                <div class="flex flex-col gap-2 px-1">
                    <a href="{{ route('login') }}" class="mkt-btn mkt-btn-outline mkt-btn-block mkt-btn-sm">{{ $showConsultant ? 'Company sign in' : 'Sign in' }}</a>
                    <a href="{{ route('register') }}" class="mkt-btn mkt-btn-primary mkt-btn-block mkt-btn-sm">{{ $showConsultant ? 'Company sign up' : 'Sign up' }}</a>
                </div>

                @if($showConsultant)
                    <div class="pt-3 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-400 px-1">Consultant</div>
                    <div class="flex flex-col gap-2 px-1">
                        <a href="{{ route('consultant.login') }}" class="mkt-btn mkt-btn-outline mkt-btn-block mkt-btn-sm">Consultant sign in</a>
                        <a href="{{ route('consultant.register') }}" class="mkt-btn mkt-btn-primary mkt-btn-block mkt-btn-sm">Consultant sign up</a>
                    </div>
                @endif
            </div>
        </div>
    </div>
</nav>
