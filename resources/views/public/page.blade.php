<x-public.layout :title="$page['meta_title']" :description="$page['meta_description']" :image="$page['og_image']" :brand="$site['brand']" :noindex="$preview">
    @if ($page['slug'] === 'home')
        @push('head')
            <script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => 'TaleemERP', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'description' => $page['meta_description'], 'url' => url('/')], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
        @endpush
    @endif
    @include('public.partials.header')
    @if ($preview)
        <div class="fixed inset-x-0 bottom-4 z-[60] mx-auto w-fit rounded-full bg-amber-500 px-4 py-2 text-sm font-semibold text-slate-900 shadow-xl">Preview{{ $page['status'] === 'draft' ? ' · draft page' : '' }} — hidden sections are not shown</div>
    @endif
    <main id="main">
        @foreach ($sections as $section)
            @include('public.sections.'.$section['template'], ['s' => $section['s'], 'sid' => $section['id'], 'first' => $loop->first])
        @endforeach
    </main>
    @include('public.partials.footer')
</x-public.layout>
