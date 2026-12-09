@props(['title' => 'TaleemERP', 'description' => '', 'image' => null, 'brand' => [], 'noindex' => false])
<!DOCTYPE html>
<html lang="en" data-appearance="{{ $appearance ?? 'system' }}" @class(['dark' => ($appearance ?? 'system') === 'dark'])
      @foreach (($tokenAttrs ?? []) as $attr => $value) {{ $attr }}="{{ $value }}" @endforeach>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    @if ($noindex)<meta name="robots" content="noindex, nofollow">@endif
    <link rel="canonical" href="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="TaleemERP">
    <meta property="og:title" content="{{ $title }}">
    <meta property="og:description" content="{{ $description }}">
    <meta property="og:url" content="{{ url()->current() }}">
    @if ($image)<meta property="og:image" content="{{ $image }}"><meta name="twitter:card" content="summary_large_image">@else<meta name="twitter:card" content="summary">@endif
    <meta name="theme-color" content="#0b7a5c">
    <script>(function(){var m=@json($appearance ?? 'system');if(m==='system'&&window.matchMedia('(prefers-color-scheme: dark)').matches){document.documentElement.classList.add('dark')}document.documentElement.classList.add('js')})();</script>
    <style id="taleem-tokens">{!! $tokenCss ?? '' !!}</style>
    <link rel="icon" href="{{ $brand['favicon_url'] ?? '/favicon.svg' }}" type="{{ $brand['favicon_type'] ?? 'image/svg+xml' }}">
    @empty($brand['favicon'])<link rel="icon" href="/favicon.ico" sizes="any">@endempty
    <link rel="apple-touch-icon" href="{{ $brand['favicon'] ?? '/apple-touch-icon.png' }}">
    @vite(['resources/css/app.css', 'resources/css/marketing.css', 'resources/js/public/home.ts'])
    @stack('head')
</head>
<body class="marketing antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[100] focus:rounded-lg focus:bg-primary focus:px-4 focus:py-2 focus:text-primary-foreground">Skip to content</a>
    {{ $slot }}
</body>
</html>
