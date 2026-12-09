<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Files\FileStorage;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Students\Student;
use App\Models\Students\StudentDocument;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DocumentController extends Controller
{
    public function store(Request $request, Student $student, FileStorage $files, PlanLimits $limits, TenantContext $tenant): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'type' => ['required', Rule::in(array_keys(StudentDocument::TYPES))],
            'file' => ['required', 'file', 'max:5120'],
        ]);
        $usage = $limits->usage($tenant->require())['storage_mb'];
        if ($usage['limit'] !== null && $usage['limit'] < $usage['used'] + $request->file('file')->getSize() / 1048576) {
            throw ValidationException::withMessages(['file' => 'Your plan’s storage is full. Remove old files or contact TaleemERP to upgrade.']);
        }
        $file = $files->store($request->file('file'), 'document', 'file');
        StudentDocument::query()->create(['student_id' => $student->id, 'title' => $data['title'], 'type' => $data['type'], 'file_id' => $file->id, 'uploaded_by' => $request->user()->id]);
        $this->toast('Document uploaded.');

        return back();
    }

    public function destroy(Student $student, StudentDocument $document): RedirectResponse
    {
        abort_unless($document->student_id === $student->id, 404);
        $document->file?->delete();
        $document->delete();
        $this->toast('Document removed.');

        return back();
    }
}
