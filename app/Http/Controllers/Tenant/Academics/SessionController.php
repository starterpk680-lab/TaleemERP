<?php

namespace App\Http\Controllers\Tenant\Academics;

use App\Core\Tenancy\TenantRules;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\ClassSubject;
use App\Models\Academics\SchoolClass;
use App\Models\Students\StudentEnrollment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class SessionController extends Controller
{
    public function index(Request $request): Response
    {
        $totalClasses = SchoolClass::query()->count();

        return Inertia::render('tenant/academics/sessions', [
            'sessions' => AcademicSession::query()->ordered()->get()->map(fn (AcademicSession $s) => [
                'id' => $s->id, 'name' => $s->name, 'starts_on' => $s->starts_on->toDateString(), 'ends_on' => $s->ends_on->toDateString(), 'is_current' => $s->is_current,
                'subjects' => ClassSubject::query()->where('session_id', $s->id)->count(),
                // Classes whose subjects are set up for this session (Academics → Class subjects).
                'classes_ready' => ClassSubject::query()->where('session_id', $s->id)->distinct()->count('class_id'),
                'classes_total' => $totalClasses,
            ]),
            'can' => ['create' => $request->user()->hasPermission('sessions.create'), 'edit' => $request->user()->hasPermission('sessions.edit'), 'delete' => $request->user()->hasPermission('sessions.delete')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        DB::transaction(function () use ($data, $request) {
            $session = AcademicSession::query()->create($data);
            // The first session, or one created as current, becomes the current session.
            if ($request->boolean('make_current') || AcademicSession::query()->count() === 1) {
                $this->makeCurrentSession($session);
            }
        });
        $this->toast('Session created.');

        return back();
    }

    public function update(Request $request, AcademicSession $session): RedirectResponse
    {
        $session->update($this->validated($request, $session));
        $this->toast('Session saved.');

        return back();
    }

    public function makeCurrent(AcademicSession $session): RedirectResponse
    {
        $this->makeCurrentSession($session);
        $this->toast("{$session->name} is now the current session.");

        return back();
    }

    public function destroy(AcademicSession $session): RedirectResponse
    {
        if ($session->is_current) {
            return back()->withErrors(['session' => 'The current session cannot be deleted. Make another session current first.']);
        }
        if (ClassSubject::query()->where('session_id', $session->id)->exists() || StudentEnrollment::query()->where('session_id', $session->id)->exists()) {
            return back()->withErrors(['session' => 'This session already has students, subjects or timetables. It cannot be deleted.']);
        }
        $session->delete();
        $this->toast('Session deleted.');

        return back();
    }

    private function makeCurrentSession(AcademicSession $session): void
    {
        DB::transaction(function () use ($session) {
            AcademicSession::query()->where('is_current', true)->lockForUpdate()->update(['is_current' => false]);
            $session->forceFill(['is_current' => true])->save();
        });
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?AcademicSession $ignore = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:40', TenantRules::unique('academic_sessions', 'name', $ignore?->id)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after:starts_on'],
        ]);
    }
}
