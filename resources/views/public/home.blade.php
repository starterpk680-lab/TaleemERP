<x-public.layout
    title="TaleemERP · School & Academy Management Software for Pakistan"
    description="Manage admissions, students, attendance, examinations, fees, staff and payroll in one simple system. Built for schools, academies, coaching centres and tuition centres in Pakistan.">
    @include('public.partials.header')
    <main id="main">
        @include('public.sections.hero')
        @include('public.sections.problems')
        @include('public.sections.features')
        @include('public.sections.showcases')
        @include('public.sections.solutions')
        @include('public.sections.how-it-works')
        @include('public.sections.benefits')
        @include('public.sections.dashboard')
        @include('public.sections.why')
        @include('public.sections.faq')
        @include('public.sections.cta')
    </main>
    @include('public.partials.footer')
</x-public.layout>
