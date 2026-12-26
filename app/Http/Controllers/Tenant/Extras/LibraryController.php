<?php

namespace App\Http\Controllers\Tenant\Extras;

use App\Core\Settings\InstitutionSettings;
use App\Core\Tenancy\TenantContext;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\Extras\LibraryBook;
use App\Models\Extras\LibraryIssue;
use App\Models\Students\Student;
use App\Support\LocalDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/** Library: catalogue, issue to students/staff, returns with late fine. */
class LibraryController extends Controller
{
    public function __construct(private TenantContext $tenant, private InstitutionSettings $settings) {}

    private function rules(): array
    {
        $s = (array) ($this->tenant->require()->settings['library'] ?? []);

        return ['loan_days' => (int) ($s['loan_days'] ?? 14), 'fine_per_day' => (float) ($s['fine_per_day'] ?? 0), 'max_books' => (int) ($s['max_books'] ?? 2)];
    }

    public function index(Request $request): Response|JsonResponse
    {
        $u = $request->user();
        $search = trim((string) $request->query('search'));
        $books = LibraryBook::query()->withCount('openIssues')
            ->when($search !== '', fn ($q) => $q->where(fn ($x) => $x->where('title', 'like', "%{$search}%")->orWhere('author', 'like', "%{$search}%")->orWhere('isbn', $search)->orWhere('accession_no', $search)))
            ->when($request->query('category'), fn ($q, $c) => $q->where('category', $c))
            ->orderBy('title')->paginate(30)->withQueryString();
        $bookIds = LibraryBook::query()->pluck('id');
        $open = LibraryIssue::query()->whereIn('book_id', $bookIds)->whereNull('returned_on')->with('book:id,title,accession_no')->orderBy('due_on')->get();
        $today = LocalDate::today();

        return $this->respondPage($request, 'tenant/library/index', [
            'books' => $books->through(fn (LibraryBook $b) => ['id' => $b->id, 'accession_no' => $b->accession_no, 'title' => $b->title, 'author' => $b->author, 'isbn' => $b->isbn, 'publisher' => $b->publisher, 'category' => $b->category, 'rack' => $b->rack, 'copies' => $b->copies, 'out' => $b->open_issues_count, 'available' => max(0, $b->copies - $b->open_issues_count)]),
            'issues' => $this->issueRows($open, $today),
            'categories' => LibraryBook::query()->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'filters' => ['search' => $search ?: null, 'category' => $request->query('category')],
            'rules' => $this->rules(),
            'today' => $today->toDateString(),
            'stats' => ['titles' => $bookIds->count(), 'copies' => (int) LibraryBook::query()->sum('copies'), 'out' => $open->count(), 'overdue' => $open->filter(fn ($i) => $i->due_on->lt($today))->count()],
            'can' => ['create' => $u->is_owner || $u->hasPermission('library.create'), 'edit' => $u->is_owner || $u->hasPermission('library.edit'), 'delete' => $u->is_owner || $u->hasPermission('library.delete'), 'issue' => $u->is_owner || $u->hasPermission('library.issue')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        LibraryBook::query()->create($this->bookData($request));
        $this->toast('Book added.');

        return back();
    }

    public function update(Request $request, LibraryBook $book): RedirectResponse
    {
        $data = $this->bookData($request, $book);
        $out = $book->openIssues()->count();
        if ($data['copies'] < $out) {
            return back()->withErrors(['copies' => "{$out} copies are issued right now. Copies cannot be fewer than that."]);
        }
        $book->update($data);
        $this->toast('Book updated.');

        return back();
    }

    public function destroy(LibraryBook $book): RedirectResponse
    {
        if ($book->openIssues()->exists()) {
            return back()->withErrors(['book' => 'This book is issued to someone. Record the return first.']);
        }
        $book->delete();
        $this->toast('Book removed from the catalogue.');

        return back();
    }

    /** Search students and staff for the issue form (JSON). */
    public function borrowers(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $students = Student::query()->where('status', 'active')->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('admission_no', $q))->with('currentEnrollment.schoolClass', 'currentEnrollment.section')->limit(8)->get()
            ->map(fn ($s) => ['type' => 'student', 'id' => $s->id, 'name' => $s->name, 'detail' => trim($s->admission_no.' · '.($s->currentEnrollment?->label() ?? ''), ' ·')]);
        $staff = Employee::query()->where('status', 'active')->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('employee_no', $q))->limit(5)->get(['id', 'name', 'employee_no', 'designation'])
            ->map(fn ($e) => ['type' => 'employee', 'id' => $e->id, 'name' => $e->name, 'detail' => trim($e->employee_no.' · '.($e->designation ?? 'Staff'), ' ·')]);

        return response()->json($students->concat($staff)->values());
    }

    public function issue(Request $request): RedirectResponse|JsonResponse
    {
        $rules = $this->rules();
        $data = $request->validate([
            'book_id' => ['required', 'integer'], 'borrower_type' => ['required', Rule::in(['student', 'employee'])], 'borrower_id' => ['required', 'integer'],
            'issued_on' => ['required', 'date_format:Y-m-d'], 'due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:issued_on'], 'note' => ['nullable', 'string', 'max:150'],
        ]);
        $book = LibraryBook::query()->findOrFail($data['book_id']);
        $exists = $data['borrower_type'] === 'student' ? Student::query()->whereKey($data['borrower_id'])->where('status', 'active')->exists() : Employee::query()->whereKey($data['borrower_id'])->where('status', 'active')->exists();
        if (! $exists) {
            throw ValidationException::withMessages(['borrower_id' => 'Choose an active student or staff member of this branch.']);
        }
        DB::transaction(function () use ($book, $data, $rules, $request) {
            LibraryBook::query()->whereKey($book->id)->lockForUpdate()->first();
            if ($book->openIssues()->count() >= $book->copies) {
                throw ValidationException::withMessages(['book_id' => 'All copies of this book are issued.']);
            }
            $holding = LibraryIssue::query()->where('borrower_type', $data['borrower_type'])->where('borrower_id', $data['borrower_id'])->whereNull('returned_on')->count();
            if ($rules['max_books'] > 0 && $holding >= $rules['max_books']) {
                throw ValidationException::withMessages(['borrower_id' => "This person already has {$holding} ".str('book')->plural($holding).' (limit '.$rules['max_books'].').']);
            }
            LibraryIssue::query()->create($data + ['issued_by' => $request->user()->id]);
        });

        return $this->respondDone($request, "“{$book->title}” issued.", status: 201);
    }

    public function return(Request $request, LibraryIssue $issue): RedirectResponse|JsonResponse
    {
        abort_unless(LibraryBook::query()->whereKey($issue->book_id)->exists(), 404);
        abort_if($issue->returned_on !== null, 422, 'Already returned.');
        $data = $request->validate(['returned_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$issue->issued_on->toDateString()], 'fine' => ['nullable', 'numeric', 'min:0', 'max:100000']]);
        $issue->forceFill(['returned_on' => $data['returned_on'], 'fine' => $data['fine'] ?? self::fine($issue->due_on, CarbonImmutable::parse($data['returned_on']), $this->rules()['fine_per_day']), 'returned_by' => $request->user()->id])->save();

        return $this->respondDone($request, 'Return recorded'.($issue->fine > 0 ? ' · fine Rs '.number_format($issue->fine).'.' : '.'));
    }

    public function saveRules(Request $request): RedirectResponse
    {
        $data = $request->validate(['loan_days' => ['required', 'integer', 'between:1,180'], 'fine_per_day' => ['required', 'numeric', 'min:0', 'max:1000'], 'max_books' => ['required', 'integer', 'between:0,20']]);
        $inst = $this->tenant->require();
        $s = $inst->settings ?? [];
        $s['library'] = $data;
        $inst->forceFill(['settings' => $s])->save();
        $this->toast('Library rules saved.');

        return back();
    }

    public static function fine($due, CarbonImmutable $on, float $perDay): float
    {
        $late = (int) max(0, CarbonImmutable::parse($due)->startOfDay()->diffInDays($on->startOfDay(), false));

        return round($late * $perDay, 2);
    }

    private function issueRows($open, CarbonImmutable $today): array
    {
        $students = Student::query()->withoutGlobalScope('branch')->whereIn('id', $open->where('borrower_type', 'student')->pluck('borrower_id'))->pluck('name', 'id');
        $staff = Employee::query()->withoutGlobalScope('branch')->whereIn('id', $open->where('borrower_type', 'employee')->pluck('borrower_id'))->pluck('name', 'id');
        $perDay = $this->rules()['fine_per_day'];

        return $open->map(fn (LibraryIssue $i) => [
            'id' => $i->id, 'book' => $i->book?->title, 'accession_no' => $i->book?->accession_no, 'borrower_type' => $i->borrower_type,
            'borrower' => $i->borrower_type === 'student' ? ($students[$i->borrower_id] ?? '—') : ($staff[$i->borrower_id] ?? '—'),
            'issued_on' => $i->issued_on->toDateString(), 'due_on' => $i->due_on->toDateString(), 'overdue' => $i->due_on->lt($today),
            'fine' => self::fine($i->due_on, $today, $perDay),
        ])->values()->all();
    }

    private function bookData(Request $request, ?LibraryBook $book = null): array
    {
        return $request->validate([
            'accession_no' => ['nullable', 'string', 'max:30', Rule::unique('library_books', 'accession_no')->where('institution_id', $this->tenant->id())->whereNull('deleted_at')->ignore($book?->id)],
            'title' => ['required', 'string', 'max:200'], 'author' => ['nullable', 'string', 'max:150'], 'isbn' => ['nullable', 'string', 'max:20'],
            'publisher' => ['nullable', 'string', 'max:120'], 'category' => ['nullable', 'string', 'max:60'], 'rack' => ['nullable', 'string', 'max:30'],
            'copies' => ['required', 'integer', 'between:1,999'],
        ]);
    }
}
