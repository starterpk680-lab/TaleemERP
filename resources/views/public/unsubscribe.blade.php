<x-public.layout title="Email preferences · {{ config('app.name') }}" :noindex="true">
    <main class="mx-auto flex min-h-[70vh] max-w-lg flex-col justify-center px-6 py-16 text-center">
        @if (! $found)
            <h1 class="font-heading text-3xl font-bold">Link not recognised</h1>
            <p class="mt-3 text-muted-foreground">This unsubscribe link is not valid. If you keep receiving emails, reply "stop" to any of them and we will remove you.</p>
        @elseif ($done)
            <h1 class="font-heading text-3xl font-bold">You are unsubscribed</h1>
            <p class="mt-3 text-muted-foreground">{{ $school ? $school.' will' : 'You will' }} not receive any more emails from {{ config('app.name') }}. Sorry for the trouble.</p>
        @else
            <h1 class="font-heading text-3xl font-bold">Stop emails from {{ config('app.name') }}?</h1>
            <p class="mt-3 text-muted-foreground">{{ $school ? 'We will not email '.$school.' again.' : 'We will not email you again.' }}</p>
            <form method="POST" action="{{ url('/unsubscribe/'.$token) }}" class="mt-8">
                <button type="submit" class="inline-flex h-11 items-center justify-center rounded-lg bg-primary px-6 font-semibold text-primary-foreground hover:bg-primary/90">Unsubscribe</button>
            </form>
        @endif
        <p class="mt-10 text-sm"><a href="{{ url('/') }}" class="text-primary underline-offset-2 hover:underline">{{ config('app.name') }} home</a></p>
    </main>
</x-public.layout>
