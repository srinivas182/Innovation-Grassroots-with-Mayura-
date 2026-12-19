<!DOCTYPE html>
<html lang="{{ app()->getLocale() === 'en' ? 'en-ZA' : str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ $meta['title'] ?? config('app.name', 'Grassroots Enterprise') }}</title>
        <meta name="theme-color" content="#0B1B2B">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/logo.svg" type="image/svg+xml">
        @isset($meta)
            <meta name="description" content="{{ $meta['description'] }}">
            <link rel="canonical" href="{{ $meta['canonical'] }}">
            <meta property="og:type" content="website">
            <meta property="og:site_name" content="Grassroots Enterprise">
            <meta property="og:locale" content="en_ZA">
            <meta property="og:title" content="{{ $meta['title'] }}">
            <meta property="og:description" content="{{ $meta['description'] }}">
            <meta property="og:url" content="{{ $meta['canonical'] }}">
            <meta property="og:image" content="{{ $meta['image'] }}">
            <meta name="twitter:card" content="summary">
            @foreach ($meta['jsonLd'] as $ld)
                <script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
            @endforeach
        @endisset

        @routes(auth()->user()?->can('staff') ? null : 'app', nonce: Vite::cspNonce())
        @viteReactRefresh
        @vite(['resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
