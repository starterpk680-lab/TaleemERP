<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"
      data-appearance="{{ $appearance ?? 'system' }}"
      @class(['dark' => ($appearance ?? 'system') === 'dark'])
      @foreach (($tokenAttrs ?? []) as $attr => $value) {{ $attr }}="{{ $value }}" @endforeach>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="robots" content="noindex, nofollow">

        <script>
            (function () {
                var mode = @json($appearance ?? 'system');
                if (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.classList.add('dark');
                }
            })();
        </script>

        {{-- Design tokens from Super Admin → Appearance (validated server-side; colours/numbers only). --}}
        <style id="taleem-tokens">{!! $tokenCss ?? '' !!}</style>
        <style>html{background-color:var(--background)}</style>

        @php $brand = app(\App\Core\Branding\Branding::class)->urls(); @endphp
        <link rel="icon" href="{{ $brand['favicon_url'] }}" type="{{ $brand['favicon_type'] }}">
        @empty($brand['favicon'])<link rel="icon" href="/favicon.ico" sizes="any">@endempty
        <link rel="apple-touch-icon" href="{{ $brand['favicon'] ?? '/apple-touch-icon.png' }}">

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'TaleemERP') }}</title>
        </x-inertia::head>
    </head>
    <body class="antialiased">
        <x-inertia::app />
    </body>
</html>
