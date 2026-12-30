{{-- Plain-text version of resources/views/emails/branded.blade.php (sent alongside it: spam filters and some readers prefer it). --}}
{!! $heading ? $heading."\n" : '' !!}{!! $subtitle ? $subtitle."\n" : '' !!}{!! $heading || $subtitle ? "\n" : '' !!}{!! $section ? $section."\n\n" : '' !!}{!! $greeting ? $greeting."\n\n" : '' !!}@foreach ($text['lines'] as $line){!! $line !!}

@endforeach
@foreach ($facts as $label => $value){!! $label !!}: {!! $value !!}
@endforeach
@if ($facts)

@endif
@if ($button){!! $button[0] !!}: {!! $button[1] !!}

@endif
@foreach ($text['after'] as $line){!! $line !!}

@endforeach
@if ($note){!! $note !!}

@endif
--
{!! $brand['name'] !!} · {!! $brand['url'] !!}
@if ($audience !== 'team' && $brand['support'])
Questions? Reply to this email or write to {!! $brand['support'] !!}
@endif
