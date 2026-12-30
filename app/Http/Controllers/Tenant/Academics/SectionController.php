<?php

namespace App\Http\Controllers\Tenant\Academics;

use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\TimetableEntry;
use App\Models\Students\StudentEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SectionController extends Controller
{
    public function store(Request $request, SchoolClass $class): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('sections.create'), 403);
        $class->sections()->create($this->validated($request, $class));
        $this->toast('Section added.');

        return back();
    }

    public function update(Request $request, Section $section): RedirectResponse
    {
        abort_unless($request->user()->hasPermission('sections.edit'), 403);
        $this->ensureVisible($section);
        $section->update($this->validated($request, $section->schoolClass, $section));
        $this->toast('Section saved.');

        return back();
    }

    public function destroy(Section $section): RedirectResponse
    {
        $this->ensureVisible($section);
        if (TimetableEntry::query()->where('section_id', $section->id)->exists()) {
            return back()->withErrors(['section' => 'This section has timetable entries. Clear its timetable first.']);
        }
        if (StudentEnrollment::query()->where('section_id', $section->id)->exists()) {
            return back()->withErrors(['section' => 'Students are (or were) enrolled in this section, so it cannot be deleted. Move them to another section first.']);
        }
        $section->delete();
        $this->toast('Section deleted.');

        return back();
    }

    /** Sections belong to classes of the active branch. */
    private function ensureVisible(Section $section): void
    {
        abort_if($section->schoolClass === null, 404);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, SchoolClass $class, ?Section $section = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:30', Rule::unique('sections', 'name')->where('class_id', $class->id)->whereNull('deleted_at')->ignore($section?->id)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'room' => ['nullable', 'string', 'max:40'],
            'class_teacher_id' => ['nullable', TenantRules::exists('employees')],
        ]);
    }
}
