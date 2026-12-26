<x-marketing-layout :error-page="true" :hp="true">
    <x-slot name="title">Page Not Found - Event Schedule</x-slot>
    <x-slot name="description">The page you are looking for could not be found.</x-slot>
    <x-slot name="robots">noindex, follow</x-slot>

    <section class="es-hero">
        <div class="hp-wrap is-narrow py-20 text-center sm:py-28">
            <p class="hp-ink-grad mb-4 text-9xl font-black leading-none md:text-[12rem]">404</p>
            <h1>Page not found</h1>
            <p class="hp-lead mx-auto mt-6 max-w-md">The page you're looking for doesn't exist or has been moved.</p>
            <div class="hp-actions justify-center">
                <a href="{{ app_url('/login') }}" class="hp-btn hp-btn-ghost">Sign in</a>
                <a href="{{ marketing_url('/') }}" class="hp-btn hp-btn-primary">Go to homepage</a>
            </div>

            <p class="hp-muted mt-14">Try one of these instead:</p>
            <div class="mt-4 flex flex-wrap justify-center gap-3">
                @foreach ([
                    'Features' => marketing_url('/features'),
                    'Pricing' => marketing_url('/pricing'),
                    'Docs' => marketing_url('/docs'),
                    'Blog' => config('app.is_nexus') ? blog_url() : marketing_url('/blog'),
                    'Use cases' => marketing_url('/use-cases'),
                ] as $label => $url)
                    <a href="{{ $url }}" class="hp-btn hp-btn-ghost is-small">{{ $label }}</a>
                @endforeach
            </div>
        </div>
    </section>
</x-marketing-layout>
