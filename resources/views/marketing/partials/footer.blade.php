<footer class="bg-gray-50 dark:bg-[#0a0a0f] pt-16 pb-8">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">

        <!-- Main Body: Link Columns -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-8">

            <!-- Product -->
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Product</h3>
                <ul class="space-y-3">
                    <li>
                        <a href="{{ marketing_url('/features') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Features
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/pricing') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Pricing
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/use-cases') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Use Cases
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/compare') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Compare
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/replace') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Replace
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Resources -->
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Resources</h3>
                <ul class="space-y-3">
                    <li>
                        <a href="{{ marketing_url('/docs') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Docs
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/faq') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            FAQ
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/docs/developer/api') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            API
                        </a>
                    </li>
                    @if (config('app.is_nexus'))
                    <li>
                        <a href="{{ blog_url() }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Blog
                        </a>
                    </li>
                    @endif
                    <li>
                        <a href="{{ marketing_url('/examples') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Examples
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Deploy -->
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Deploy</h3>
                <ul class="space-y-3">
                    <li>
                        <a href="{{ marketing_url('/saas') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            SaaS
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/selfhost') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Selfhost
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/invoiceninja') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Invoice Ninja
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/open-source') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Open Source
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/for-ai-agents') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            AI Agents
                        </a>
                    </li>
                </ul>
            </div>

            <!-- Company -->
            <div>
                <h3 class="text-sm font-semibold text-gray-900 dark:text-white uppercase tracking-wider mb-4">Company</h3>
                <ul class="space-y-3">
                    <li>
                        <a href="{{ marketing_url('/about') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            About
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/contact') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Contact
                        </a>
                    </li>
                    <li>
                        <a href="{{ policy_url('privacy') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Privacy Policy
                        </a>
                    </li>
                    <li>
                        <a href="{{ policy_url('terms') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Terms of Service
                        </a>
                    </li>
                    <li>
                        <a href="{{ marketing_url('/self-hosting-terms-of-service') }}" class="text-gray-600 dark:text-gray-400 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">
                            Self-Hosting Terms
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <!-- Bottom Bar: Logo, Copyright, Social Icons -->
        <div class="mt-12 pt-8 border-t border-gray-200 dark:border-white/10">
            <div class="flex flex-col sm:flex-row sm:flex-wrap items-center justify-between gap-4">
                <a href="{{ marketing_url('/') }}" class="flex shrink-0 items-center space-x-2">
                    <picture class="dark:hidden">
                        <source srcset="{{ url('images/dark_logo.webp') }}" type="image/webp">
                        <img class="h-8 w-auto" src="{{ url('images/dark_logo.png') }}" alt="Event Schedule" width="163" height="32" loading="lazy" />
                    </picture>
                    <picture class="hidden dark:block">
                        <source srcset="{{ url('images/light_logo.webp') }}" type="image/webp">
                        <img class="h-8 w-auto" src="{{ url('images/light_logo.png') }}" alt="Event Schedule" width="163" height="32" loading="lazy" />
                    </picture>
                </a>
                {{-- GDPR Art. 7(3): withdrawing consent must be as easy as giving it, so the banner can
                     be reopened from every page that asked, not only from the privacy policy. The
                     control stands here beside the copyright line, not in a link column: it was the
                     sixth entry under Company while the other columns hold five, and the owner asked
                     for it to be moved (2026-10-08). The privacy policy says "at the bottom of the
                     page" and the selfhost guide says "in the footer", and both are still so. --}}
                <p class="text-center text-sm text-gray-600 dark:text-gray-400">
                    <span class="whitespace-nowrap">&copy; {{ date('Y') }} Event Schedule. All rights reserved.</span>
                    @if (cookie_banner_visible())
                        <span class="whitespace-nowrap"><span aria-hidden="true" class="hidden lg:inline">&middot;&nbsp;</span><button type="button" data-cookie-consent-reopen class="py-1 underline underline-offset-2 hover:text-blue-600 dark:hover:text-blue-400 transition-colors">{{ __('messages.cookie_consent_manage') }}</button></span>
                    @endif
                </p>
                <div class="flex items-center gap-4">
                    <a href="https://www.facebook.com/appeventschedule" target="_blank" rel="noopener noreferrer" class="text-gray-500 dark:text-gray-400 p-2 rounded-lg hover:text-white hover:bg-blue-600 transition-colors" aria-label="Facebook">
                        <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill-rule="evenodd" d="M22 12c0-5.523-4.477-10-10-10S2 6.477 2 12c0 4.991 3.657 9.128 8.438 9.878v-6.987h-2.54V12h2.54V9.797c0-2.506 1.492-3.89 3.777-3.89 1.094 0 2.238.195 2.238.195v2.46h-1.26c-1.243 0-1.63.771-1.63 1.562V12h2.773l-.443 2.89h-2.33v6.988C18.343 21.128 22 16.991 22 12z" clip-rule="evenodd" />
                        </svg>
                    </a>
                    <a href="https://www.instagram.com/eventschedule/" target="_blank" rel="noopener noreferrer" class="text-gray-500 dark:text-gray-400 p-2 rounded-lg hover:text-white hover:bg-blue-600 transition-colors" aria-label="Instagram">
                        <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill-rule="evenodd" d="M12.315 2c2.43 0 2.784.013 3.808.06 1.064.049 1.791.218 2.427.465a4.902 4.902 0 011.772 1.153 4.902 4.902 0 011.153 1.772c.247.636.416 1.363.465 2.427.048 1.067.06 1.407.06 4.123v.08c0 2.643-.012 2.987-.06 4.043-.049 1.064-.218 1.791-.465 2.427a4.902 4.902 0 01-1.153 1.772 4.902 4.902 0 01-1.772 1.153c-.636.247-1.363.416-2.427.465-1.067.048-1.407.06-4.123.06h-.08c-2.643 0-2.987-.012-4.043-.06-1.064-.049-1.791-.218-2.427-.465a4.902 4.902 0 01-1.772-1.153 4.902 4.902 0 01-1.153-1.772c-.247-.636-.416-1.363-.465-2.427-.047-1.024-.06-1.379-.06-3.808v-.63c0-2.43.013-2.784.06-3.808.049-1.064.218-1.791.465-2.427a4.902 4.902 0 011.153-1.772A4.902 4.902 0 015.45 2.525c.636-.247 1.363-.416 2.427-.465C8.901 2.013 9.256 2 11.685 2h.63zm-.081 1.802h-.468c-2.456 0-2.784.011-3.807.058-.975.045-1.504.207-1.857.344-.467.182-.8.398-1.15.748-.35.35-.566.683-.748 1.15-.137.353-.3.882-.344 1.857-.047 1.023-.058 1.351-.058 3.807v.468c0 2.456.011 2.784.058 3.807.045.975.207 1.504.344 1.857.182.466.399.8.748 1.15.35.35.683.566 1.15.748.353.137.882.3 1.857.344 1.054.048 1.37.058 4.041.058h.08c2.597 0 2.917-.01 3.96-.058.976-.045 1.505-.207 1.858-.344.466-.182.8-.398 1.15-.748.35-.35.566-.683.748-1.15.137-.353.3-.882.344-1.857.048-1.055.058-1.37.058-4.041v-.08c0-2.597-.01-2.917-.058-3.96-.045-.976-.207-1.505-.344-1.858a3.097 3.097 0 00-.748-1.15 3.098 3.098 0 00-1.15-.748c-.353-.137-.882-.3-1.857-.344-1.023-.047-1.351-.058-3.807-.058zM12 6.865a5.135 5.135 0 110 10.27 5.135 5.135 0 010-10.27zm0 1.802a3.333 3.333 0 100 6.666 3.333 3.333 0 000-6.666zm5.338-3.205a1.2 1.2 0 110 2.4 1.2 1.2 0 010-2.4z" clip-rule="evenodd" />
                        </svg>
                    </a>
                    <a href="https://youtube.com/@EventSchedule" target="_blank" rel="noopener noreferrer" class="text-gray-500 dark:text-gray-400 p-2 rounded-lg hover:text-white hover:bg-blue-600 transition-colors" aria-label="YouTube">
                        <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill-rule="evenodd" d="M19.812 5.418c.861.23 1.538.907 1.768 1.768C21.998 8.746 22 12 22 12s0 3.255-.418 4.814a2.504 2.504 0 0 1-1.768 1.768c-1.56.419-7.814.419-7.814.419s-6.255 0-7.814-.419a2.505 2.505 0 0 1-1.768-1.768C2 15.255 2 12 2 12s0-3.255.417-4.814a2.507 2.507 0 0 1 1.768-1.768C5.744 5 11.998 5 11.998 5s6.255 0 7.814.418ZM15.194 12 10 15V9l5.194 3Z" clip-rule="evenodd" />
                        </svg>
                    </a>
                    <a href="https://x.com/ScheduleEvent" target="_blank" rel="noopener noreferrer" class="text-gray-500 dark:text-gray-400 p-2 rounded-lg hover:text-white hover:bg-blue-600 transition-colors" aria-label="X (Twitter)">
                        <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z" />
                        </svg>
                    </a>
                    <a href="https://www.linkedin.com/company/eventschedule/" target="_blank" rel="noopener noreferrer" class="text-gray-500 dark:text-gray-400 p-2 rounded-lg hover:text-white hover:bg-blue-600 transition-colors" aria-label="LinkedIn">
                        <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill-rule="evenodd" d="M20.447 20.452h-3.554v-5.569c0-1.328-.027-3.037-1.852-3.037-1.853 0-2.136 1.445-2.136 2.939v5.667H9.351V9h3.414v1.561h.046c.477-.9 1.637-1.85 3.37-1.85 3.601 0 4.267 2.37 4.267 5.455v6.286zM5.337 7.433a2.062 2.062 0 01-2.063-2.065 2.064 2.064 0 112.063 2.065zm1.782 13.019H3.555V9h3.564v11.452zM22.225 0H1.771C.792 0 0 .774 0 1.729v20.542C0 23.227.792 24 1.771 24h20.451C23.2 24 24 23.227 24 22.271V1.729C24 .774 23.2 0 22.222 0h.003z" clip-rule="evenodd" />
                        </svg>
                    </a>
                    <a href="https://github.com/eventschedule/eventschedule" target="_blank" rel="noopener noreferrer" class="text-gray-500 dark:text-gray-400 p-2 rounded-lg hover:text-white hover:bg-blue-600 transition-colors" aria-label="GitHub">
                        <svg class="h-5 w-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill-rule="evenodd" d="M12 2C6.477 2 2 6.484 2 12.017c0 4.425 2.865 8.18 6.839 9.504.5.092.682-.217.682-.483 0-.237-.008-.868-.013-1.703-2.782.605-3.369-1.343-3.369-1.343-.454-1.158-1.11-1.466-1.11-1.466-.908-.62.069-.608.069-.608 1.003.07 1.531 1.032 1.531 1.032.892 1.53 2.341 1.088 2.91.832.092-.647.35-1.088.636-1.338-2.22-.253-4.555-1.113-4.555-4.951 0-1.093.39-1.988 1.029-2.688-.103-.253-.446-1.272.098-2.65 0 0 .84-.27 2.75 1.026A9.564 9.564 0 0112 6.844c.85.004 1.705.115 2.504.337 1.909-1.296 2.747-1.027 2.747-1.027.546 1.379.202 2.398.1 2.651.64.7 1.028 1.595 1.028 2.688 0 3.848-2.339 4.695-4.566 4.943.359.309.678.92.678 1.855 0 1.338-.012 2.419-.012 2.747 0 .268.18.58.688.482A10.019 10.019 0 0022 12.017C22 6.484 17.522 2 12 2z" clip-rule="evenodd" />
                        </svg>
                    </a>
                </div>
            </div>
        </div>
    </div>
</footer>
