<?php

namespace App\Http\Controllers\Tenant\Academics;

use App\Core\Tenancy\BranchContext;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\SchoolClass;
use App\Models\Academics\Section;
use App\Models\Academics\TimetableEntry;
use App\Models\Employee;
use App\Models\Students\StudentEnrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Response;

/** Classes and their sections (in the active branch). */
class ClassController extends Controller
{
    public function __construct(private TenantContext $tenant, private BranchContext $branch) {}

    public function index(Request $request): Response|JsonResponse
    {
        $u = $request->user();

        return $this->respondPage($request, 'tenant/academics/classes', [
            'classes' => SchoolClass::query()->ordered()->with(['sections.classTeacher:id,name'])->get()->map(fn (SchoolClass $c) => [
                ...$c->only(['id', 'name', 'numeric_level', 'status']),
                'sections' => $c->sections->map(fn (Section $s) => [...$s->only(['id', 'name', 'capacity', 'room', 'class_teacher_id']), 'class_teacher' => $s->classTeacher?->name]),
            ]),
            'teachers' => Employee::query()->active()->orderBy('name')->get(['id', 'name', 'designation']),
            'branch' => $this->branch->get()?->only(['id', 'name']),
            'can' => [
                'create' => $u->hasPermission('classes.create'), 'edit' => $u->hasPermission('classes.edit'), 'delete' => $u->hasPermission('classes.delete'),
                'sections' => $u->hasAnyPermission(['sections.create', 'sections.edit']), 'deleteSection' => $u->hasPermission('sections.delete'),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_if($this->branch->id() === null, 422, 'Choose a branch first.');
        $data = $this->validated($request);
        DB::transaction(function () use ($data) {
            $class = SchoolClass::query()->create([...collect($data)->except('sections')->all(), 'sort_order' => (int) SchoolClass::query()->max('sort_order') + 1]);
            foreach ($data['sections'] ?? [] as $name) {
                $class->sections()->create(['name' => $name]);
            }
        });
        $this->toast('Class created.');

        return back();
    }

    public function update(Request $request, SchoolClass $class): RedirectResponse
    {
        $data = $this->validated($request, $class);
        $class->update($data);
        $this->toast('Class saved.');

        return back();
    }

    public function destroy(SchoolClass $class): RedirectResponse
    {
        if (TimetableEntry::query()->whereIn('section_id', $class->sections()->pluck('id'))->exists()) {
            return back()->withErrors(['class' => 'This class has timetable entries. Clear its timetable first, or mark it inactive instead.']);
        }
        if (StudentEnrollment::query()->where('class_id', $class->id)->exists()) {
            return back()->withErrors(['class' => 'Students are (or were) enrolled in this class. Mark it inactive instead of deleting it.']);
        }
        $class->delete();
        $this->toast('Class deleted.');

        return back();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?SchoolClass $class = null): array
    {
        $unique = Rule::unique('classes', 'name')->where('institution_id', $this->tenant->require()->id)->where('branch_id', $class?->branch_id ?? $this->branch->id())->whereNull('deleted_at')->ignore($class?->id);

        return $request->validate([
            'name' => ['required', 'string', 'max:60', $unique],
            'numeric_level' => ['required', 'integer', 'between:-5,30'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'sections' => [$class ? 'prohibited' : 'nullable', 'array', 'max:20'],
            'sections.*' => ['string', 'max:30', 'distinct'],
        ], ['numeric_level.required' => 'Give a level number used for promotion order (e.g. Nursery 0, Class 1 = 1).']);
    }
}
