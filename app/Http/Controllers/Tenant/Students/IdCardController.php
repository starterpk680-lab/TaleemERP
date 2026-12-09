<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Students\Student;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Printable student ID cards (CR-80 size, 8 per A4) — print or "Save as PDF". */
class IdCardController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenant): View
    {
        $session = AcademicSession::current();
        $ids = array_filter(array_map('intval', (array) $request->query('ids', [])));
        $query = Student::query()->whereIn('status', ['active', 'inactive'])->with(['photo', 'currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name', 'guardians']);

        if ($ids) {
            $query->whereIn('id', $ids);
        } elseif ($request->integer('class') || $request->integer('section')) {
            $query->whereHas('enrollments', fn ($e) => $e->where('session_id', $session?->id)->when($request->integer('class'), fn ($w, $c) => $w->where('class_id', $c))->when($request->integer('section'), fn ($w, $s) => $w->where('section_id', $s)));
        } else {
            abort(404);
        }

        $students = $query->get()->sortBy(fn ($s) => [$s->currentEnrollment?->class_id, $s->currentEnrollment?->section_id, $s->currentEnrollment?->roll_no])->values();
        abort_if($students->count() > 300, 422, 'Print at most 300 cards at a time — choose one class.');

        return view('print.id-cards', [
            'institution' => $tenant->require(),
            'session' => $session,
            'cards' => $students->map(fn (Student $s) => [
                'name' => $s->name, 'father' => $s->father_name ?? $s->primaryGuardian()?->name, 'admission_no' => $s->admission_no,
                'class' => $s->currentEnrollment?->label(), 'roll' => $s->currentEnrollment?->roll_no, 'dob' => $s->date_of_birth?->format('d M Y'),
                'blood' => $s->blood_group, 'phone' => PhoneNumber::display($s->primaryGuardian()?->phone), 'photo' => $s->photo ? route('files.show', ['uuid' => $s->photo->uuid]) : null,
            ]),
        ]);
    }
}
