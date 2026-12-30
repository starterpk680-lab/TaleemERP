<?php

namespace App\Http\Controllers\Tenant\Extras;

use App\Core\Numbering\SequenceGenerator;
use App\Core\Phone\PhoneNumber;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Tenant\Exams\ExamController;
use App\Models\Extras\Certificate;
use App\Models\Extras\CertificateTemplate;
use App\Models\Students\Student;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Certificate templates with placeholders; issued certificates keep the text as printed and a serial number. */
class CertificateController extends Controller
{
    public function __construct(private TenantContext $tenant) {}

    public function index(Request $request): Response|JsonResponse
    {
        CertificateTemplate::ensureDefaults();
        $u = $request->user();
        $issued = Certificate::query()->with(['student:id,name,admission_no', 'issuer:id,name'])
            ->whereHas('student', fn ($q) => $q->withoutGlobalScope('branch')) // tenant only
            ->when(trim((string) $request->query('search')), fn ($q, $s) => $q->where(fn ($x) => $x->where('serial_no', $s)->orWhereHas('student', fn ($y) => $y->withoutGlobalScope('branch')->where('name', 'like', "%{$s}%"))))
            ->latest('id')->paginate(25)->withQueryString();

        return $this->respondPage($request, 'tenant/certificates/index', [
            'templates' => CertificateTemplate::query()->orderBy('type')->orderBy('name')->get(['id', 'type', 'name', 'title', 'body', 'is_urdu', 'orientation', 'border']),
            'issued' => $issued->through(fn (Certificate $c) => ['id' => $c->id, 'serial_no' => $c->serial_no, 'title' => $c->title, 'student' => $c->student?->name, 'admission_no' => $c->student?->admission_no, 'student_id' => $c->student_id, 'issued_on' => $c->issued_on->toDateString(), 'by' => $c->issuer?->name]),
            'types' => CertificateTemplate::TYPES,
            'placeholders' => CertificateTemplate::PLACEHOLDERS,
            'filters' => ['search' => $request->query('search')],
            'preset' => ['student' => ($sid = $request->integer('student')) && ($st = Student::query()->find($sid)) ? ['id' => $st->id, 'name' => $st->name, 'detail' => $st->admission_no] : null],
            'printId' => $request->integer('print') ?: null,
            'can' => ['create' => $u->is_owner || $u->hasPermission('certificates.create'), 'edit' => $u->is_owner || $u->hasPermission('certificates.edit'), 'delete' => $u->is_owner || $u->hasPermission('certificates.delete')],
        ]);
    }

    public function storeTemplate(Request $request): RedirectResponse
    {
        CertificateTemplate::query()->create($this->templateData($request));
        $this->toast('Template added.');

        return back();
    }

    public function updateTemplate(Request $request, CertificateTemplate $template): RedirectResponse
    {
        $template->update($this->templateData($request));
        $this->toast('Template saved.');

        return back();
    }

    public function destroyTemplate(CertificateTemplate $template): RedirectResponse
    {
        $template->delete();
        $this->toast('Template removed. Certificates already issued are kept.');

        return back();
    }

    /** Student search for the issue form (JSON). */
    public function students(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        return response()->json(Student::query()->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('admission_no', $q))->with('currentEnrollment.schoolClass', 'currentEnrollment.section')->limit(10)->get()
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'detail' => trim($s->admission_no.' · '.($s->father_name ? 's/o '.$s->father_name.' · ' : '').($s->currentEnrollment?->label() ?? ucfirst($s->status)), ' ·')]));
    }

    /** Fill a template for a student (preview text the user can edit before issuing). */
    public function fill(Request $request): JsonResponse
    {
        $data = $request->validate(['template_id' => ['required', 'integer'], 'student_id' => ['required', 'integer'], 'extra' => ['array'], 'extra.*' => ['nullable', 'string', 'max:200']]);
        $t = CertificateTemplate::query()->findOrFail($data['template_id']);
        $s = Student::query()->findOrFail($data['student_id']); // branch-scoped

        return response()->json(['title' => $t->title, 'body' => self::render($t->body, $this->vars($s, $data['extra'] ?? [])), 'missing' => $this->missing($t->body)]);
    }

    public function issue(Request $request, SequenceGenerator $seq): RedirectResponse
    {
        $data = $request->validate([
            'template_id' => ['required', 'integer'], 'student_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:5000'], 'issued_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $t = CertificateTemplate::query()->findOrFail($data['template_id']);
        $s = Student::query()->findOrFail($data['student_id']);
        $c = Certificate::query()->create([
            'template_id' => $t->id, 'student_id' => $s->id, 'serial_no' => $seq->next('certificate', $this->tenant->id(), 'CERT-', 5),
            'title' => $data['title'], 'body' => $data['body'], 'is_urdu' => $t->is_urdu, 'orientation' => $t->orientation, 'border' => $t->border,
            'issued_on' => $data['issued_on'], 'issued_by' => $request->user()->id,
        ]);
        $this->toast("Certificate {$c->serial_no} issued.");

        return redirect()->route('tenant.certificates.index', ['institution' => $this->tenant->require()->slug, 'print' => $c->id]);
    }

    public function destroy(Certificate $certificate): RedirectResponse
    {
        abort_unless(Student::query()->whereKey($certificate->student_id)->exists(), 404);
        $certificate->delete();
        $this->toast('Certificate cancelled.');

        return back();
    }

    public function print(Request $request, Certificate $certificate): View|HttpResponse
    {
        $student = Student::query()->find($certificate->student_id);
        abort_unless($student, 404);
        $inst = $this->tenant->require();
        $pdf = $request->boolean('pdf');
        $logo = null;
        if ($inst->logo_path && Storage::disk('local')->exists($inst->logo_path)) {
            $logo = $pdf ? 'data:'.(Storage::disk('local')->mimeType($inst->logo_path) ?: 'image/png').';base64,'.base64_encode(Storage::disk('local')->get($inst->logo_path)) : $inst->logoUrl();
        }
        $data = ['c' => $certificate, 'institution' => $inst, 'logo' => $logo, 'pdf' => $pdf, 'phone' => PhoneNumber::display($inst->phone)];
        if (! $pdf) {
            return view('print.certificate', $data);
        }
        $m = ExamController::mpdf($certificate->orientation === 'portrait' ? 'P' : 'L', ['margin_top' => 8, 'margin_bottom' => 8, 'margin_left' => 8, 'margin_right' => 8]);
        $m->autoScriptToLang = true;
        $m->autoLangToFont = true;
        $m->SetTitle($certificate->title.' '.$certificate->serial_no);
        $m->WriteHTML(view('print.certificate', $data)->render());

        return response($m->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$certificate->serial_no.'.pdf"']);
    }

    public static function render(string $body, array $vars): string
    {
        return strtr($body, collect($vars)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
    }

    private function missing(string $body): array
    {
        preg_match_all('/\{(conduct|reason|achievement)\}/', $body, $m);

        return array_values(array_unique($m[1]));
    }

    private function vars(Student $s, array $extra): array
    {
        $s->loadMissing(['enrollments.schoolClass', 'enrollments.section', 'enrollments.session']);
        $e = $s->enrollments->firstWhere('status', 'active') ?? $s->enrollments->sortByDesc('id')->first();
        $female = $s->gender === 'female';
        $dob = $s->date_of_birth ? CarbonImmutable::parse($s->date_of_birth) : null;

        return [
            'student_name' => $s->name, 'father_name' => $s->father_name ?? '—', 'admission_no' => $s->admission_no,
            'class' => $e?->schoolClass?->name ?? '—', 'section' => $e?->section?->name ?? '', 'roll_no' => $e?->roll_no ?? '',
            'session' => $e?->session?->name ?? '', 'date_of_birth' => $dob?->format('d M Y') ?? '—', 'date_of_birth_words' => $dob ? self::dateInWords($dob) : '—',
            'admission_date' => $s->admission_date?->format('d M Y') ?? '—', 'left_on' => $s->left_on?->format('d M Y') ?? LocalDate::today()->format('d M Y'),
            'gender_he_she' => $female ? 'she' : 'he', 'gender_his_her' => $female ? 'her' : 'his', 'gender_son_daughter' => $female ? 'daughter' : 'son',
            'school_name' => $this->tenant->require()->name, 'issue_date' => LocalDate::today()->format('d M Y'),
            'conduct' => $extra['conduct'] ?? 'good', 'reason' => $extra['reason'] ?? "parents' wish", 'achievement' => $extra['achievement'] ?? '',
        ];
    }

    public static function dateInWords(CarbonImmutable $d): string
    {
        $ones = ['', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen'];
        $tens = ['', '', 'twenty', 'thirty', 'forty', 'fifty', 'sixty', 'seventy', 'eighty', 'ninety'];
        $ord = ['', 'first', 'second', 'third', 'fourth', 'fifth', 'sixth', 'seventh', 'eighth', 'ninth', 'tenth', 'eleventh', 'twelfth', 'thirteenth', 'fourteenth', 'fifteenth', 'sixteenth', 'seventeenth', 'eighteenth', 'nineteenth', 'twentieth'];
        $n = fn (int $x) => $x < 20 ? $ones[$x] : trim($tens[intdiv($x, 10)].($x % 10 ? '-'.$ones[$x % 10] : ''));
        $day = $d->day <= 20 ? $ord[$d->day] : ($d->day === 30 ? 'thirtieth' : ($d->day === 31 ? 'thirty-first' : $tens[intdiv($d->day, 10)].'-'.$ord[$d->day % 10]));
        $y = $d->year;
        $year = $y >= 2000 ? 'two thousand'.($y % 100 ? ' '.$n($y % 100) : '') : $n(intdiv($y, 100)).' hundred'.($y % 100 ? ' '.$n($y % 100) : '');

        return ucfirst($day).' '.$d->format('F').' '.$year;
    }

    private function templateData(Request $request): array
    {
        return $request->validate([
            'type' => ['required', Rule::in(array_keys(CertificateTemplate::TYPES))], 'name' => ['required', 'string', 'max:100'], 'title' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:5000'], 'is_urdu' => ['boolean'], 'orientation' => ['required', 'in:landscape,portrait'], 'border' => ['required', 'in:classic,simple,none'],
        ]);
    }
}
