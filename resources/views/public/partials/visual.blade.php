@if ($visual === 'image')
    @if ($imageUrl)<img src="{{ $imageUrl }}" alt="" class="w-full rounded-2xl border bg-card shadow-xl" loading="lazy">@endif
@elseif ($visual === 'dashboard')
    @include('public.mocks.full-dashboard')
@elseif (in_array($visual, ['students', 'fees', 'exams', 'attendance', 'payroll', 'parent-app'], true))
    @include('public.mocks.'.$visual)
@endif
