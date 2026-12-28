<?php

namespace App\Http\Controllers\Tenant\Students;

use App\Core\Phone\PhoneNumber;
use App\Core\Subscription\PlanLimits;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Academics\AcademicSession;
use App\Models\Academics\SchoolClass;
use App\Models\Fees\FeeHead;
use App\Models\Students\Guardian;
use App\Models\Students\Student;
use App\Models\User;
use App\Modules\Students\AdmissionPrefix;
use App\Modules\Students\AdmissionService;
use App\Modules\Students\Readmission;
use App\Modules\Students\RollNumbers;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Student import (template → upload → row-by-row report → confirm) and export. */
class ImportExportController extends Controller
{
    public const COLUMNS = [
        'name' => 'Student name *', 'gender' => 'Gender * (male/female)', 'date_of_birth' => 'Date of birth (DD/MM/YYYY)', 'b_form_no' => 'B-Form no.',
        'class' => 'Class *', 'section' => 'Section *', 'roll_no' => 'Roll no.', 'admission_no' => 'Admission no.', 'admission_date' => 'Admission date (DD/MM/YYYY)',
        'father_name' => 'Father name', 'father_phone' => 'Father mobile', 'father_cnic' => 'Father CNIC', 'mother_name' => 'Mother name', 'mother_phone' => 'Mother mobile',
        'guardian_name' => 'Guardian name', 'guardian_relation' => 'Guardian relation', 'guardian_phone' => 'Guardian mobile',
        'address' => 'Address', 'city' => 'City', 'previous_school' => 'Previous school', 'monthly_fee' => 'Monthly tuition fee',
    ];

    private const MAX_ROWS = 2000;

    public function __construct(private TenantContext $tenant) {}

    public function page(Request $request): Response
    {
        $token = (string) $request->query('token', '');
        $report = $token ? Cache::get($this->key($token, $request)) : null;

        return Inertia::render('tenant/students/import', [
            'columns' => self::COLUMNS,
            'report' => $report ? ['token' => $token, 'file' => $report['file'], 'total' => $report['total'], 'valid' => count($report['valid']), 'errors' => array_slice($report['errors'], 0, 300), 'errorCount' => count($report['errors']), 'preview' => array_slice(array_map(fn ($r) => ['row' => $r['_row'], 'name' => $r['name'], 'class' => $r['_class_label'], 'father' => $r['father']['name'] ?? $r['guardian']['name'] ?? '', 'sibling' => $r['_sibling']], $report['valid']), 0, 50)] : null,
            'session' => AcademicSession::current()?->only(['id', 'name']),
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        $xlsx = $request->query('format') !== 'csv';

        return response()->streamDownload(function () use ($xlsx) {
            $writer = $xlsx ? new XlsxWriter : new CsvWriter;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues(array_values(self::COLUMNS)));
            $writer->addRow(Row::fromValues(['Ahmed Raza', 'male', '14/05/2016', '', 'Class 3', 'A', '', '', date('d/m/Y'), 'Muhammad Raza', '0300 1234567', '', 'Ayesha Raza', '', '', '', '', 'House 12, Street 4', 'Lahore', '', '2500']));
            $writer->close();
        }, 'student-import-template.'.($xlsx ? 'xlsx' : 'csv'));
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx']]);
        $session = AcademicSession::current() ?? throw ValidationException::withMessages(['file' => 'Create the current academic session first.']);
        $upload = $request->file('file');

        try {
            $rows = $this->read($upload->getRealPath(), strtolower($upload->getClientOriginalExtension()));
        } catch (Throwable $e) {
            report($e);
            throw ValidationException::withMessages(['file' => 'This file could not be read. Use the template (Excel .xlsx or .csv).']);
        }
        if (count($rows) === 0) {
            throw ValidationException::withMessages(['file' => 'The file has no student rows.']);
        }
        if (count($rows) > self::MAX_ROWS) {
            throw ValidationException::withMessages(['file' => 'Import at most '.self::MAX_ROWS.' students per file.']);
        }

        [$valid, $errors] = $this->check($rows, $session->id);
        $token = Str::random(24);
        Cache::put($this->key($token, $request), ['file' => $upload->getClientOriginalName(), 'total' => count($rows), 'valid' => $valid, 'errors' => $errors, 'session_id' => $session->id], now()->addHour());

        return redirect()->route('tenant.students.import', ['institution' => $this->tenant->require()->slug, 'token' => $token]);
    }

    public function confirm(Request $request, AdmissionService $admissions, PlanLimits $limits): RedirectResponse
    {
        $token = (string) $request->input('token');
        $report = Cache::get($this->key($token, $request)) ?? throw ValidationException::withMessages(['file' => 'This import has expired. Upload the file again.']);
        $usage = $limits->usage($this->tenant->require())['students'];
        if ($usage['limit'] !== null && $usage['limit'] < $usage['used'] + count($report['valid'])) {
            throw ValidationException::withMessages(['file' => "Your plan allows {$usage['limit']} students; you have {$usage['used']}. Importing ".count($report['valid']).' more would go over the limit.']);
        }

        // All or nothing: a file is never left half imported.
        try {
            $done = DB::transaction(fn () => $this->admitAll($report, $admissions, $request->user()));
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['file' => 'Nothing was imported: '.$e->getMessage().' Upload the file again.']);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['file' => 'Nothing was imported, because a number in the file was used by someone else meanwhile. Upload the file again.']);
        }
        Cache::forget($this->key($token, $request));
        $this->toast("{$done} students imported.");

        return redirect()->route('tenant.students.index', ['institution' => $this->tenant->require()->slug]);
    }

    /** Rows without a number get the next free one, never one that another row of the file brings. */
    private function admitAll(array $report, AdmissionService $admissions, User $by): int
    {
        $rows = collect($report['valid']);
        $given = $rows->pluck('admission_no')->filter()->mapWithKeys(fn ($no) => [Str::lower($no) => true])->all();
        $prefix = app(AdmissionPrefix::class);
        $rolls = app(RollNumbers::class);
        $nextRoll = [];

        foreach ($rows as $row) {
            $data = collect($row)->reject(fn ($v, $k) => str_starts_with($k, '_'))->all();
            $data['admission_no'] ??= $prefix->nextNumber($this->tenant->require(), $given);
            if ($data['roll_no'] === null) {
                $section = $data['section_id'];
                $nextRoll[$section] ??= max($rolls->next($data['session_id'], $section), 1 + (int) $rows->where('section_id', $section)->max('roll_no'));
                $data['roll_no'] = $nextRoll[$section]++;
            }
            $admissions->admit($data, $by);
        }

        return $rows->count();
    }

    public function export(Request $request): StreamedResponse
    {
        $format = $request->query('format') === 'csv' ? 'csv' : 'xlsx';
        $session = AcademicSession::current();
        $query = app(StudentController::class)->filtered([
            'search' => trim((string) $request->query('search', '')), 'status' => (string) $request->query('status', 'active'),
            'class' => $request->integer('class') ?: null, 'section' => $request->integer('section') ?: null, 'gender' => $request->query('gender') ?: null,
        ], $session)->with(['currentEnrollment.schoolClass:id,name', 'currentEnrollment.section:id,name', 'guardians']);

        $name = 'students-'.now()->format('Y-m-d').'.'.$format;

        return response()->streamDownload(function () use ($query, $format) {
            $writer = $format === 'csv' ? new CsvWriter : new XlsxWriter;
            $writer->openToFile('php://output');
            $writer->addRow(Row::fromValues(['Admission no.', 'Name', 'Gender', 'Date of birth', 'B-Form', 'Class', 'Section', 'Roll no.', 'Status', 'Admission date', 'Father', 'Father mobile', 'Mother', 'Mother mobile', 'Guardian', 'Guardian mobile', 'Address', 'City']));
            $query->chunk(500, function ($students) use ($writer) {
                foreach ($students as $s) {
                    $g = fn (string $rel) => $s->guardians->first(fn ($x) => $x->pivot->relation === $rel);
                    $writer->addRow(Row::fromValues([
                        $s->admission_no, $s->name, Student::GENDERS[$s->gender] ?? '', $s->date_of_birth?->format('d/m/Y') ?? '', $s->b_form_no ?? '',
                        $s->currentEnrollment?->schoolClass?->name ?? '', $s->currentEnrollment?->section?->name ?? '', $s->currentEnrollment?->roll_no ?? '',
                        Student::STATUSES[$s->status] ?? $s->status, $s->admission_date?->format('d/m/Y'),
                        $s->father_name ?? '', PhoneNumber::display($g('father')?->phone) ?? '', $s->mother_name ?? '', PhoneNumber::display($g('mother')?->phone) ?? '',
                        $g('guardian')?->name ?? '', PhoneNumber::display($g('guardian')?->phone) ?? '', $s->address ?? '', $s->city ?? '',
                    ]));
                }
            });
            $writer->close();
        }, $name);
    }

    // ------------------------------------------------------------------------

    /** @return list<array<string, string>> rows keyed by column key */
    private function read(string $path, string $ext): array
    {
        $reader = $ext === 'xlsx' ? new XlsxReader : new CsvReader;
        $reader->open($path);
        $keys = null;
        $out = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $cells = array_map(fn ($c) => $c instanceof \DateTimeInterface ? $c->format('d/m/Y') : trim((string) $c), $row->toArray());
                if ($keys === null) {
                    $keys = $this->mapHeaders($cells);

                    continue;
                }
                if (implode('', $cells) === '') {
                    continue;
                }
                $assoc = [];
                foreach ($keys as $i => $key) {
                    if ($key) {
                        $assoc[$key] = $cells[$i] ?? '';
                    }
                }
                $out[] = $assoc;
                if (count($out) > self::MAX_ROWS) {
                    break 2;
                }
            }
            break; // first sheet only
        }
        $reader->close();

        return $out;
    }

    /** Match headers to columns by label or key, ignoring case and the "*" marks. @return array<int, string|null> */
    private function mapHeaders(array $headers): array
    {
        $norm = fn (string $s) => preg_replace('/[^a-z]/', '', strtolower(preg_replace('/\(.*?\)/', '', $s)));
        $lookup = [];
        foreach (self::COLUMNS as $key => $label) {
            $lookup[$norm($label)] = $key;
            $lookup[$norm($key)] = $key;
        }

        return array_map(fn ($h) => $lookup[$norm((string) $h)] ?? null, $headers);
    }

    /** @return array{0: list<array<string, mixed>>, 1: list<array{row: int, name: string, errors: list<string>}>} */
    private function check(array $rows, int $sessionId): array
    {
        $classes = SchoolClass::query()->where('status', 'active')->with('sections')->get();
        $tuition = null;
        if ($this->tenant->require()->hasModule('fees')) {
            FeeHead::ensureDefaults();
            $tuition = FeeHead::query()->where('code', 'TUITION')->where('is_active', true)->value('id');
        }
        $existingAdm = Student::query()->withoutGlobalScope('branch')->withTrashed()->get(['id', 'admission_no', 'old_admission_nos'])->flatMap(fn (Student $s) => [$s->admission_no, ...($s->old_admission_nos ?? [])])->map(fn ($a) => strtolower($a))->flip();
        $students = Student::query()->withoutGlobalScope('branch')->get(['id', 'name', 'father_name', 'date_of_birth', 'b_form_no', 'admission_no', 'status', 'left_on']);
        $existingBform = $students->whereNotNull('b_form_no')->keyBy('b_form_no');
        $who = fn (?string $name, ?string $father) => mb_strtolower(trim((string) $name)).'|'.mb_strtolower(trim((string) $father));
        $existingNames = $students->filter(fn (Student $s) => trim((string) $s->father_name) !== '')->groupBy(fn (Student $s) => $who($s->name, $s->father_name));
        $readmission = app(Readmission::class);
        $u = request()->user();
        $already = fn (Student $s) => $readmission->hasLeft($s) ? $readmission->describeLeft($s, $u->is_owner || $u->hasPermission('fees.view'))
            : "{$s->name} with this father’s name is already in the school (admission no. {$s->admission_no}). If this is another child, use New admission.";
        $seenAdm = $seenBform = $seenRoll = $seenNames = [];
        $valid = $errors = [];

        foreach ($rows as $i => $r) {
            $line = $i + 2; // header is row 1
            $e = [];
            $name = trim($r['name'] ?? '');
            if ($name === '') {
                $e[] = 'Student name is missing.';
            }
            $gender = strtolower(trim($r['gender'] ?? ''));
            $gender = ['m' => 'male', 'boy' => 'male', 'f' => 'female', 'girl' => 'female'][$gender] ?? $gender;
            if (! array_key_exists($gender, Student::GENDERS)) {
                $e[] = 'Gender must be male or female.';
            }

            $class = $classes->first(fn ($c) => strcasecmp(trim($c->name), trim($r['class'] ?? '')) === 0);
            $section = $class?->sections->first(fn ($s) => strcasecmp($s->name, trim($r['section'] ?? '')) === 0);
            if (! $class) {
                $e[] = 'Class “'.($r['class'] ?? '').'” was not found in this branch.';
            } elseif (! $section) {
                $e[] = 'Section “'.($r['section'] ?? '')."” was not found in {$class->name}.";
            }

            $dob = $this->date($r['date_of_birth'] ?? '');
            if (($r['date_of_birth'] ?? '') !== '' && ! $dob) {
                $e[] = 'Date of birth is not a valid date (use DD/MM/YYYY).';
            }
            $admDate = ($r['admission_date'] ?? '') !== '' ? $this->date($r['admission_date']) : now()->toDateString();
            if (! $admDate) {
                $e[] = 'Admission date is not a valid date.';
            }

            $bform = preg_replace('/\D/', '', $r['b_form_no'] ?? '');
            if ($bform !== '' && strlen($bform) !== 13) {
                $e[] = 'B-Form number must have 13 digits.';
            } elseif ($bform !== '' && isset($existingBform[$bform]) && $readmission->hasLeft($existingBform[$bform])) {
                $e[] = $already($existingBform[$bform]);
            } elseif ($bform !== '' && (isset($existingBform[$bform]) || isset($seenBform[$bform]))) {
                $e[] = 'A student with this B-Form number already exists.';
            } elseif ($name !== '' && trim($r['father_name'] ?? '') !== '') {
                // The same child again: same name and father, and no different date of birth.
                $key = $who($name, $r['father_name']);
                $sameBirth = fn ($other) => ! $dob || ! $other || $dob === $other;
                $match = ($existingNames[$key] ?? collect())->filter(fn (Student $s) => $sameBirth($s->date_of_birth?->toDateString()))->sortBy(fn (Student $s) => $readmission->hasLeft($s))->first();
                $twin = collect($seenNames[$key] ?? [])->first(fn ($x) => $sameBirth($x['dob']));
                if ($match) {
                    $e[] = $already($match);
                } elseif ($twin) {
                    $e[] = "The same student as row {$twin['row']} (same name and father’s name).";
                }
            }

            $adm = trim($r['admission_no'] ?? '');
            if ($adm !== '' && (isset($existingAdm[strtolower($adm)]) || isset($seenAdm[strtolower($adm)]))) {
                $e[] = "Admission number {$adm} is already used.";
            }

            $roll = trim($r['roll_no'] ?? '');
            if ($roll !== '' && (! ctype_digit($roll) || (int) $roll < 1)) {
                $e[] = 'Roll number must be a whole number.';
            } elseif ($roll !== '' && $section) {
                $k = $section->id.'-'.$roll;
                if (isset($seenRoll[$k]) || app(RollNumbers::class)->taken($sessionId, $section->id, (int) $roll)) {
                    $e[] = "Roll number {$roll} is already used in {$class->name} {$section->name}.";
                }
            }

            $phone = fn (string $k) => ($r[$k] ?? '') === '' ? null : (PhoneNumber::normalize($r[$k]) ?? false);
            foreach (['father_phone' => 'Father', 'mother_phone' => 'Mother', 'guardian_phone' => 'Guardian'] as $k => $label) {
                if ($phone($k) === false) {
                    $e[] = "{$label} mobile “{$r[$k]}” is not a valid Pakistani mobile number.";
                }
            }
            $fatherName = trim($r['father_name'] ?? '');
            $guardianName = trim($r['guardian_name'] ?? '');
            if ($fatherName === '' && $guardianName === '') {
                $e[] = 'Give the father’s name, or a guardian.';
            }
            if (! $phone('father_phone') && ! $phone('mother_phone') && ! $phone('guardian_phone')) {
                $e[] = 'Give at least one parent or guardian mobile number.';
            }
            $fee = trim(str_replace([',', 'Rs', 'rs', 'PKR'], '', $r['monthly_fee'] ?? ''));
            if ($fee !== '' && ! is_numeric($fee)) {
                $e[] = 'Monthly fee must be a number.';
            }
            $fatherCnic = preg_replace('/\D/', '', $r['father_cnic'] ?? '');
            if ($fatherCnic !== '' && strlen($fatherCnic) !== 13) {
                $e[] = 'Father CNIC must have 13 digits.';
            }

            if ($e) {
                $errors[] = ['row' => $line, 'name' => $name ?: '(no name)', 'errors' => $e];

                continue;
            }

            $adm !== '' && $seenAdm[strtolower($adm)] = true;
            $bform !== '' && $seenBform[$bform] = true;
            $fatherName !== '' && $seenNames[$who($name, $fatherName)][] = ['row' => $line, 'dob' => $dob];
            $roll !== '' && $seenRoll[$section->id.'-'.$roll] = true;
            $fatherPhone = $phone('father_phone');
            $sibling = ($fatherPhone && Guardian::query()->where('phone', $fatherPhone)->exists()) || ($fatherCnic && Guardian::query()->where('cnic', $fatherCnic)->exists());

            $valid[] = [
                '_row' => $line, '_class_label' => "{$class->name} – {$section->name}", '_sibling' => $sibling,
                'name' => $name, 'gender' => $gender, 'date_of_birth' => $dob, 'b_form_no' => $bform ?: null,
                'admission_no' => $adm ?: null, 'admission_date' => $admDate, 'session_id' => $sessionId, 'section_id' => $section->id, 'roll_no' => $roll !== '' ? (int) $roll : null,
                'address' => $r['address'] ?? null, 'city' => $r['city'] ?? null, 'previous_school' => $r['previous_school'] ?? null,
                'father' => $fatherName !== '' ? ['name' => $fatherName, 'phone' => $fatherPhone, 'cnic' => $fatherCnic ?: null] : ['not_available' => true],
                'mother' => trim($r['mother_name'] ?? '') !== '' ? ['name' => trim($r['mother_name']), 'phone' => $phone('mother_phone')] : ['not_available' => true],
                'guardian' => $guardianName !== '' ? ['name' => $guardianName, 'relation_detail' => trim($r['guardian_relation'] ?? '') ?: 'Guardian', 'phone' => $phone('guardian_phone')] : [],
                'fees' => $tuition && $fee !== '' ? [['fee_head_id' => $tuition, 'amount' => (float) $fee, 'discount_type' => 'none']] : [],
            ];
        }

        return [$valid, $errors];
    }

    private function date(string $value): ?string
    {
        $value = trim($value);
        foreach (['d/m/Y', 'd-m-Y', 'Y-m-d', 'd.m.Y', 'j/n/Y'] as $format) {
            try {
                $d = Carbon::createFromFormat('!'.$format, $value);
                if ($d && $d->format($format) === $value || ($d && $d->year > 1900 && $d->year < 2100)) {
                    return $d->toDateString();
                }
            } catch (Throwable) {
            }
        }

        return null;
    }

    private function key(string $token, Request $request): string
    {
        return 'student-import:'.$this->tenant->id().':'.$request->user()->id.':'.$token;
    }
}
