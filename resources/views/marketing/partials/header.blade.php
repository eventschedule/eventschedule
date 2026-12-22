{{-- The homepage's buttons all say one thing; every other page keeps the words it had. --}}
@php($headStart = request()->routeIs('marketing.index') ? 'Start free' : 'Get Started')
<header class="sticky top-0 z-50 bg-white/80 dark:bg-gray-900/80 backdrop-blur-md border-b border-gray-200 dark:border-gray-800">
    <nav aria-label="Main navigation" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex justify-between items-center h-16">
            <!-- Logo -->
            <a href="{{ marketing_url('/') }}" class="flex shrink-0 items-center space-x-2">
                <picture class="dark:hidden">
                    <source srcset="{{ url('images/dark_logo.webp') }}" type="image/webp">
                    <img class="h-7 sm:h-8 w-auto" src="{{ url('images/dark_logo.png') }}" alt="Event Schedule" width="163" height="32" />
                </picture>
                <picture class="hidden dark:block">
                    <source srcset="{{ url('images/light_logo.webp') }}" type="image/webp">
                    <img class="h-7 sm:h-8 w-auto" src="{{ url('images/light_logo.png') }}" alt="Event Schedule" width="163" height="32" />
                </picture>
            </a>

            <!-- Desktop Navigation -->
            <div class="hidden lg:flex items-center space-x-8">
                <a href="{{ marketing_url('/features') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors border-b-2 border-transparent hover:border-gray-300 dark:hover:border-gray-600 pb-0.5 {{ request()->is('*/features') || request()->is('features') ? 'text-blue-600 dark:text-blue-400 font-medium !border-blue-600 dark:!border-blue-400 hover:!border-blue-600 dark:hover:!border-blue-400' : '' }}">
                    Features
                </a>
                <a href="{{ marketing_url('/pricing') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors border-b-2 border-transparent hover:border-gray-300 dark:hover:border-gray-600 pb-0.5 {{ request()->is('*/pricing') || request()->is('pricing') ? 'text-blue-600 dark:text-blue-400 font-medium !border-blue-600 dark:!border-blue-400 hover:!border-blue-600 dark:hover:!border-blue-400' : '' }}">
                    Pricing
                </a>
                <a href="{{ marketing_url('/use-cases') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors border-b-2 border-transparent hover:border-gray-300 dark:hover:border-gray-600 pb-0.5 {{ ! request()->routeIs('blog.*') && (request()->is('*/use-cases') || request()->is('use-cases') || request()->is('*/for-*') || request()->is('for-*')) ? 'text-blue-600 dark:text-blue-400 font-medium !border-blue-600 dark:!border-blue-400 hover:!border-blue-600 dark:hover:!border-blue-400' : '' }}">
                    Use Cases
                </a>
                <a href="{{ marketing_url('/selfhost') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors border-b-2 border-transparent hover:border-gray-300 dark:hover:border-gray-600 pb-0.5 {{ request()->is('selfhost') || request()->routeIs('marketing.selfhost') ? 'text-blue-600 dark:text-blue-400 font-medium !border-blue-600 dark:!border-blue-400 hover:!border-blue-600 dark:hover:!border-blue-400' : '' }}">
                    Selfhost
                </a>
                <a href="{{ marketing_url('/docs') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors border-b-2 border-transparent hover:border-gray-300 dark:hover:border-gray-600 pb-0.5 {{ request()->is('*/docs*') || request()->is('docs*') ? 'text-blue-600 dark:text-blue-400 font-medium !border-blue-600 dark:!border-blue-400 hover:!border-blue-600 dark:hover:!border-blue-400' : '' }}">
                    Docs
                </a>
            </div>

            <!-- Right side buttons -->
            <div class="flex items-center space-x-2 sm:space-x-4">
                {{-- From sm: up only. On a phone its place goes to the sign-up button below, and
                     Browse is the first line of the menu. --}}
                <a
                    href="{{ marketing_url('/browse') }}"
                    class="hidden sm:inline-flex items-center gap-1.5 px-2 sm:px-3 py-1.5 rounded-full text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white hover:bg-gray-100 dark:hover:bg-gray-800 border border-transparent hover:border-gray-200 dark:hover:border-gray-700 transition-all {{ request()->is('*/browse') || request()->is('browse') ? 'text-blue-600 dark:text-blue-400' : '' }}"
                    aria-label="Browse events"
                >
                    <svg aria-hidden="true" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM14 5a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zM14 15a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z" />
                    </svg>
                    <span class="hidden lg:inline text-sm font-medium">Browse</span>
                </a>

                {{-- Deliberately md:, while the nav and hamburger below switch at lg:. Once the
                     five nav links drop out at 768px the bar has ~112px of slack, so the badge
                     still fits on tablets - and it is social proof on an open-source product, so
                     it is worth keeping visible there. It is not part of the nav/hamburger set
                     that MarketingHeaderLogoTest locks together. --}}
                @if(isset($githubStars) && $githubStars)
                {{-- Both glyphs are decorative, so without a label the whole link
                     announces as its own star count and nothing else. --}}
                <a href="https://github.com/eventschedule/eventschedule" target="_blank"
                    aria-label="Event Schedule on GitHub, {{ number_format($githubStars) }} stars"
                    class="hidden md:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium text-gray-600 dark:text-gray-400 bg-gray-100 dark:bg-gray-800 border border-gray-200 dark:border-gray-700 hover:bg-gray-200 dark:hover:bg-gray-700 hover:text-gray-700 dark:hover:text-gray-300 transition-all duration-200 no-underline">
                    <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 0C5.37 0 0 5.37 0 12c0 5.31 3.435 9.795 8.205 11.385.6.105.825-.255.825-.57 0-.285-.015-1.23-.015-2.235-3.015.555-3.795-.735-4.035-1.41-.135-.345-.72-1.41-1.23-1.695-.42-.225-1.02-.78-.015-.795.945-.015 1.62.87 1.845 1.23 1.08 1.815 2.805 1.305 3.495.99.105-.78.42-1.305.765-1.605-2.67-.3-5.46-1.335-5.46-5.925 0-1.305.465-2.385 1.23-3.225-.12-.3-.54-1.53.12-3.18 0 0 1.005-.315 3.3 1.23.96-.27 1.98-.405 3-.405s2.04.135 3 .405c2.295-1.56 3.3-1.23 3.3-1.23.66 1.65.24 2.88.12 3.18.765.84 1.23 1.905 1.23 3.225 0 4.605-2.805 5.625-5.475 5.925.435.375.81 1.095.81 2.22 0 1.605-.015 2.895-.015 3.3 0 .315.225.69.825.57A12.02 12.02 0 0024 12c0-6.63-5.37-12-12-12z"/>
                    </svg>
                    <svg aria-hidden="true" class="h-3.5 w-3.5 text-yellow-500" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"/>
                    </svg>
                    {{ number_format($githubStars) }}
                </a>
                @endif

                <!-- Theme toggle button -->
                <button
                    id="theme-toggle"
                    class="p-2 text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors"
                    aria-label="Toggle dark mode"
                >
                    <!-- Sun icon (shown in dark mode) -->
                    <svg aria-hidden="true" id="theme-icon-light" class="w-5 h-5 hidden dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                    </svg>
                    <!-- Moon icon (shown in light mode) -->
                    <svg aria-hidden="true" id="theme-icon-dark" class="w-5 h-5 block dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" />
                    </svg>
                </button>

                <!-- Auth buttons -->
                <div class="hidden sm:flex items-center gap-6">
                    @auth
                        @if(auth()->user()->email === \App\Services\Demo\DemoService::DEMO_EMAIL)
                            <a href="{{ app_url('/login') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors">
                                Sign In
                            </a>
                            <a href="{{ app_url('/sign_up') }}" class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-blue-600 to-sky-600 hover:from-blue-500 hover:to-sky-500 text-white text-sm font-medium rounded-lg transition-all shadow-sm shadow-blue-500/25">
                                <span data-head-start>{{ $headStart }}</span>
                            </a>
                        @else
                            <a href="{{ route('home') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors">
                                Dashboard
                            </a>
                        @endif
                    @else
                        {{-- The edge serves this copy to signed-in visitors too, so the browser
                             picks a pair from the es_signed_in cookie (MarkSignedIn). --}}
                        <a href="{{ app_url('/login') }}" class="es-auth-guest text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors">
                            Sign In
                        </a>
                        <a href="{{ app_url('/sign_up') }}" class="es-auth-guest inline-flex items-center px-4 py-2 bg-gradient-to-r from-blue-600 to-sky-600 hover:from-blue-500 hover:to-sky-500 text-white text-sm font-medium rounded-lg transition-all shadow-sm shadow-blue-500/25">
                            <span data-head-start>{{ $headStart }}</span>
                        </a>
                        <a href="{{ app_url('/dashboard') }}" class="es-auth-user text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white transition-colors">
                            Dashboard
                        </a>
                    @endauth
                </div>

                {{-- A phone's sign-up button. The auth block above starts at sm:, and below it the
                     only way to sign up from about 140 marketing pages was the menu or a button
                     the visitor had already scrolled past. Short words, because a 360px screen
                     holds the logo, this, the theme switch and the menu button with 7px to spare.
                     Hidden while the homepage's own bottom dock is up (hp-dock-on). --}}
                @guest
                <a href="{{ app_url('/sign_up') }}" class="es-auth-guest es-head-start sm:hidden inline-flex items-center whitespace-nowrap px-3 py-1.5 bg-gradient-to-r from-blue-600 to-sky-600 hover:from-blue-500 hover:to-sky-500 text-white text-sm font-medium rounded-lg transition-all shadow-sm shadow-blue-500/25">
                    Start free
                </a>
                @endguest

                <!-- Mobile menu button -->
                <button
                    id="mobile-menu-button"
                    class="lg:hidden p-2 text-gray-600 dark:text-gray-300"
                    aria-label="Toggle menu"
                    aria-expanded="false"
                    aria-controls="mobile-menu"
                >
                    <svg aria-hidden="true" class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
            </div>
        </div>

        <!-- Mobile Navigation -->
        <div id="mobile-menu" class="hidden lg:hidden pb-4">
            <div class="flex flex-col space-y-3">
                <a href="{{ marketing_url('/browse') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                    Browse
                </a>
                <a href="{{ marketing_url('/features') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                    Features
                </a>
                <a href="{{ marketing_url('/pricing') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                    Pricing
                </a>
                <a href="{{ marketing_url('/use-cases') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                    Use Cases
                </a>
                <a href="{{ marketing_url('/selfhost') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                    Selfhost
                </a>
                <a href="{{ marketing_url('/docs') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                    Docs
                </a>
                <div class="pt-3 border-t border-gray-200 dark:border-gray-700 flex sm:hidden flex-col gap-3">
                    @auth
                        @if(auth()->user()->email === \App\Services\Demo\DemoService::DEMO_EMAIL)
                            <a href="{{ app_url('/login') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                                Sign In
                            </a>
                            <a href="{{ app_url('/sign_up') }}" class="inline-flex items-center justify-center px-4 py-2 bg-gradient-to-r from-blue-600 to-sky-600 hover:from-blue-500 hover:to-sky-500 text-white text-sm font-medium rounded-lg transition-colors">
                                <span data-head-start>{{ $headStart }}</span>
                            </a>
                        @else
                            <a href="{{ route('home') }}" class="text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                                Dashboard
                            </a>
                        @endif
                    @else
                        <a href="{{ app_url('/login') }}" class="es-auth-guest text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                            Sign In
                        </a>
                        <a href="{{ app_url('/sign_up') }}" class="es-auth-guest inline-flex items-center justify-center px-4 py-2 bg-gradient-to-r from-blue-600 to-sky-600 hover:from-blue-500 hover:to-sky-500 text-white text-sm font-medium rounded-lg transition-colors">
                            <span data-head-start>{{ $headStart }}</span>
                        </a>
                        <a href="{{ app_url('/dashboard') }}" class="es-auth-user text-gray-600 dark:text-gray-300 hover:text-gray-900 dark:hover:text-white py-2">
                            Dashboard
                        </a>
                    @endauth
                </div>
            </div>
        </div>
    </nav>
</header>

<script {!! nonce_attr() !!}>
document.getElementById('mobile-menu-button').addEventListener('click', function() {
    var menu = document.getElementById('mobile-menu');
    var isHidden = menu.classList.toggle('hidden');
    this.setAttribute('aria-expanded', !isHidden);
});

// The panel is a mobile affordance. Past lg: the CSS hides it and the button, but `hidden` is
// still off and aria-expanded is stranded true on a control nobody can see - and narrowing back
// re-reveals the menu already open. Close it on the way up instead. Same pattern as docs.js.
window.matchMedia('(min-width: 1024px)').addEventListener('change', function(e) {
    if (!e.matches) {
        return;
    }
    document.getElementById('mobile-menu').classList.add('hidden');
    document.getElementById('mobile-menu-button').setAttribute('aria-expanded', 'false');
});

document.getElementById('theme-toggle').addEventListener('click', function() {
    var isDark = document.documentElement.classList.contains('dark');
    window.setTheme(isDark ? 'light' : 'dark');
});

window.updateThemeButtons = function() {
    // Icons auto-update via dark: CSS classes, no manual update needed
};
</script>
