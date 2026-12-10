{{-- The trail above a free tool's hero: "Free tools > Event Agenda Maker", the first part leading
     to the hub. The tool is the page's own route, looked up in config/marketing_tools.php, so a
     tool's page includes this with no arguments. The BreadcrumbList that says the same to search
     engines is the marketing layout's (Home > Free Tools > the tool, FreeTools::isTool()).
     Quiet on purpose: small grey words on the hero's own ground, nothing that competes with it. --}}
@php
    $routeName = request()->route()?->getName();
    $tool = collect(config('marketing_tools', []))->firstWhere('route', $routeName);
@endphp
@if ($tool && \Illuminate\Support\Facades\Route::has('marketing.tools'))
    <nav aria-label="Breadcrumb" class="relative z-10 bg-white dark:bg-[#0a0a0f]">
        <ol class="mx-auto flex max-w-7xl flex-wrap items-center gap-x-1.5 gap-y-1 px-4 pt-4 text-sm text-gray-500 dark:text-gray-400 sm:px-6 sm:pt-5 lg:px-8">
            <li>
                <a href="{{ route('marketing.tools') }}" class="-my-1 rounded py-1 transition-colors duration-200 hover:text-gray-900 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#4E81FA] dark:hover:text-white">Free tools</a>
            </li>
            <li aria-hidden="true">
                <svg class="h-3.5 w-3.5 text-gray-400 rtl:rotate-180 dark:text-gray-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
            </li>
            <li aria-current="page" class="text-gray-700 dark:text-gray-300">{{ $tool['title'] }}</li>
        </ol>
    </nav>
@endif
