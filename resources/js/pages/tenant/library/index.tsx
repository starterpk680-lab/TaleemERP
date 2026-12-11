import { Head, router, useForm, usePage } from '@inertiajs/react';
import { BookMarked, BookOpen, BookUp, Pencil, Plus, Search, Settings2, Trash2, Undo2 } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { SuggestInput } from '@/components/form/suggest-input';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { addDays } from '@/lib/dates';
import { formatDate, formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';

type Book = { id: number; accession_no: string | null; title: string; author: string | null; isbn: string | null; publisher: string | null; category: string | null; rack: string | null; copies: number; out: number; available: number };
type Issue = { id: number; book: string | null; accession_no: string | null; borrower_type: 'student' | 'employee'; borrower: string; issued_on: string; due_on: string; overdue: boolean; fine: number };
type Rules = { loan_days: number; fine_per_day: number; max_books: number };
type Props = { books: Paginated<Book>; issues: Issue[]; categories: string[]; filters: { search: string | null; category: string | null }; rules: Rules; today: string; stats: { titles: number; copies: number; out: number; overdue: number }; can: { create: boolean; edit: boolean; delete: boolean; issue: boolean } };
type Borrower = { type: 'student' | 'employee'; id: number; name: string; detail: string };

function BookForm({ book, url, categories, onClose }: { book: Book | null; url: string; categories: string[]; onClose: () => void }) {
    const form = useForm({ accession_no: book?.accession_no ?? '', title: book?.title ?? '', author: book?.author ?? '', isbn: book?.isbn ?? '', publisher: book?.publisher ?? '', category: book?.category ?? '', rack: book?.rack ?? '', copies: String(book?.copies ?? 1) });
    const submit = (e: FormEvent) => { e.preventDefault(); if (book) form.put(`${url}/${book.id}`, { preserveScroll: true, onSuccess: onClose }); else form.post(url, { preserveScroll: true, onSuccess: onClose }); };
    const f = (k: keyof typeof form.data, label: string, extra: Record<string, unknown> = {}) => <FormField label={label} htmlFor={`bk_${k}`} error={form.errors[k]} required={k === 'title' || k === 'copies'}><Input id={`bk_${k}`} value={form.data[k]} onChange={(e) => form.setData(k, e.target.value)} {...extra} /></FormField>;
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="sm:max-w-xl">
                <form onSubmit={submit} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>{book ? 'Edit book' : 'Add a book'}</DialogTitle><DialogDescription>Add one entry per title, with the number of copies you have.</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <div className="sm:col-span-2">{f('title', 'Title', { autoFocus: true })}</div>
                        {f('author', 'Author')}{f('publisher', 'Publisher')}<FormField label="Category" htmlFor="bk_category" error={form.errors.category}><SuggestInput id="bk_category" placeholder="e.g. Fiction, Science" suggestions={categories} value={form.data.category} onValueChange={(v) => form.setData('category', v)} /></FormField>{f('isbn', 'ISBN')}
                        {f('accession_no', 'Accession no.')}{f('rack', 'Rack / shelf')}{f('copies', 'Copies', { type: 'number', min: 1 })}
                    </div>
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function IssueForm({ book, base, rules, today, onClose }: { book: Book; base: string; rules: Rules; today: string; onClose: () => void }) {
    const [q, setQ] = useState('');
    const [results, setResults] = useState<Borrower[]>([]);
    const [who, setWho] = useState<Borrower | null>(null);
    const form = useForm({ book_id: book.id, borrower_type: '', borrower_id: 0, issued_on: today, due_on: addDays(today, rules.loan_days), note: '' });
    useEffect(() => {
        if (q.trim().length < 2) { setResults([]); return; }
        const t = window.setTimeout(async () => {
            const r = await fetch(`${base}/borrowers?q=${encodeURIComponent(q)}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (r.ok) setResults(await r.json());
        }, 250);
        return () => window.clearTimeout(t);
    }, [q, base]);
    const pick = (b: Borrower) => { setWho(b); form.setData((d) => ({ ...d, borrower_type: b.type, borrower_id: b.id })); setResults([]); };
    const err = form.errors as Record<string, string>;
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent>
                <form onSubmit={(e) => { e.preventDefault(); form.post(`${base}/issues`, { preserveScroll: true, onSuccess: onClose }); }} noValidate className="space-y-4">
                    <DialogHeader><DialogTitle>Issue “{book.title}”</DialogTitle><DialogDescription>{book.available} of {book.copies} copies available.</DialogDescription></DialogHeader>
                    {who ? (
                        <div className="flex items-center justify-between rounded-md border p-2.5 text-small"><span><b>{who.name}</b> <span className="text-muted-foreground">· {who.detail}</span></span><Button type="button" size="sm" variant="ghost" onClick={() => setWho(null)}>Change</Button></div>
                    ) : (
                        <div className="relative">
                            <FormField label="Student or staff member" htmlFor="is_q" error={err.borrower_id}><Input id="is_q" autoFocus autoComplete="off" value={q} onChange={(e) => setQ(e.target.value)} placeholder="Type a name or admission no." /></FormField>
                            {results.length > 0 && <ul className="absolute z-10 mt-1 w-full overflow-hidden rounded-md border bg-popover shadow-md">{results.map((r) => <li key={`${r.type}${r.id}`}><button type="button" className="w-full px-3 py-2 text-left text-small hover:bg-muted" onClick={() => pick(r)}><b>{r.name}</b> <span className="text-muted-foreground">· {r.type === 'student' ? 'Student' : 'Staff'} · {r.detail}</span></button></li>)}</ul>}
                        </div>
                    )}
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Issued on" htmlFor="is_i" error={err.issued_on}><Input id="is_i" type="date" value={form.data.issued_on} onChange={(e) => form.setData('issued_on', e.target.value)} /></FormField>
                        <FormField label="Return by" htmlFor="is_d" error={err.due_on}><Input id="is_d" type="date" min={form.data.issued_on} value={form.data.due_on} onChange={(e) => form.setData('due_on', e.target.value)} /></FormField>
                    </div>
                    {err.book_id && <p className="text-small text-destructive">{err.book_id}</p>}
                    <DialogFooter><Button type="button" variant="outline" onClick={onClose}>Cancel</Button><Button type="submit" disabled={!who} loading={form.processing}>Issue</Button></DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

export default function Library({ books, issues, categories, filters, rules, today, stats, can }: Props) {
    useBreadcrumbs([{ title: 'Library' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'library');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Book | 'new' | null>(null);
    const [issuing, setIssuing] = useState<Book | null>(null);
    const [returning, setReturning] = useState<Issue | null>(null);
    const [ret, setRet] = useState({ returned_on: today, fine: '' });
    const [showRules, setShowRules] = useState(false);
    const rulesForm = useForm({ loan_days: String(rules.loan_days), fine_per_day: String(rules.fine_per_day), max_books: String(rules.max_books) });
    const [search, setSearch] = useState(filters.search ?? '');

    return (
        <>
            <Head title="Library" />
            <div className="space-y-6">
                <PageHeader title="Library" description={`${stats.titles} titles · ${stats.copies} copies · ${stats.out} issued${stats.overdue ? ` · ${stats.overdue} overdue` : ''}. Loan ${rules.loan_days} days${rules.fine_per_day ? `, fine ${formatMoney(rules.fine_per_day)}/day late` : ''}.`}
                    actions={<>{can.edit && <Button variant="outline" onClick={() => setShowRules(true)}><Settings2 /> Rules</Button>}{can.create && <Button onClick={() => setEditing('new')}><Plus /> Add book</Button>}</>} />
                <Tabs defaultValue={issues.length ? 'issued' : 'books'}>
                    <TabsList><TabsTrigger value="books">Books</TabsTrigger><TabsTrigger value="issued">Issued{issues.length ? ` (${issues.length})` : ''}</TabsTrigger></TabsList>
                    <TabsContent value="books" className="mt-4 space-y-4">
                        <form className="flex flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); router.get(base, { search: search || undefined, category: filters.category ?? undefined }, { preserveState: true }); }}>
                            <div className="relative w-full sm:w-72"><Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" /><Input className="pl-8" aria-label="Search books" placeholder="Title, author, ISBN or accession no." value={search} onChange={(e) => setSearch(e.target.value)} /></div>
                            {categories.length > 0 && <NativeSelect aria-label="Category" className="w-44" value={filters.category ?? ''} onChange={(e) => router.get(base, { search: filters.search ?? undefined, category: e.target.value || undefined }, { preserveState: true })}><option value="">All categories</option>{categories.map((c) => <option key={c}>{c}</option>)}</NativeSelect>}
                        </form>
                        {books.data.length === 0 ? <EmptyState icon={BookMarked} title={filters.search ? 'No books match' : 'The catalogue is empty'} description={can.create ? 'Add your books to start issuing them.' : undefined} /> : (
                            <div className="overflow-x-auto rounded-lg border">
                                <table className="w-full text-small">
                                    <thead className="border-b bg-muted/40 text-left text-muted-foreground"><tr><th className="px-3 py-2 font-medium">Book</th><th className="px-3 py-2 font-medium">Category</th><th className="px-3 py-2 font-medium">Shelf</th><th className="px-3 py-2 text-right font-medium">Available</th><th className="px-3 py-2" /></tr></thead>
                                    <tbody className="divide-y">
                                        {books.data.map((b) => (
                                            <tr key={b.id}>
                                                <td className="px-3 py-2"><span className="font-medium">{b.title}</span><span className="block text-xs text-muted-foreground">{[b.author, b.accession_no && `Acc. ${b.accession_no}`, b.isbn].filter(Boolean).join(' · ')}</span></td>
                                                <td className="px-3 py-2">{b.category ?? '—'}</td>
                                                <td className="px-3 py-2">{b.rack ?? '—'}</td>
                                                <td className={cn('px-3 py-2 text-right tabular-nums', b.available === 0 && 'text-destructive')}>{b.available}/{b.copies}</td>
                                                <td className="px-3 py-2 text-right whitespace-nowrap">
                                                    {can.issue && <Button size="sm" variant="outline" disabled={!b.available} onClick={() => setIssuing(b)}><BookUp /> Issue</Button>}
                                                    {can.edit && <Button size="icon" variant="ghost" aria-label="Edit" onClick={() => setEditing(b)}><Pencil /></Button>}
                                                    {can.delete && <Button size="icon" variant="ghost" aria-label="Remove" onClick={async () => { if (await confirm({ title: `Remove “${b.title}”?`, tone: 'danger', confirmText: 'Remove' })) router.delete(`${base}/books/${b.id}`, { preserveScroll: true }); }}><Trash2 /></Button>}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        <Pagination page={books} />
                    </TabsContent>
                    <TabsContent value="issued" className="mt-4">
                        {issues.length === 0 ? <EmptyState icon={BookOpen} title="No books are out" /> : (
                            <SectionCard bodyClassName="p-0">
                                <ul className="divide-y">
                                    {issues.map((i) => (
                                        <li key={i.id} className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5">
                                            <span className="text-small"><b>{i.book}</b> <span className="text-muted-foreground">→ {i.borrower} ({i.borrower_type === 'student' ? 'student' : 'staff'})</span><span className={cn('block text-xs', i.overdue ? 'text-destructive' : 'text-muted-foreground')}>Issued {formatDate(i.issued_on)} · due {formatDate(i.due_on)}{i.overdue ? ` · overdue${i.fine ? `, fine ${formatMoney(i.fine)}` : ''}` : ''}</span></span>
                                            {can.issue && <Button size="sm" variant="outline" onClick={() => { setReturning(i); setRet({ returned_on: today, fine: i.fine ? String(i.fine) : '' }); }}><Undo2 /> Return</Button>}
                                        </li>
                                    ))}
                                </ul>
                            </SectionCard>
                        )}
                    </TabsContent>
                </Tabs>
            </div>
            {editing && <BookForm book={editing === 'new' ? null : editing} url={`${base}/books`} categories={categories} onClose={() => setEditing(null)} />}
            {issuing && <IssueForm book={issuing} base={base} rules={rules} today={today} onClose={() => setIssuing(null)} />}
            <Dialog open={!!returning} onOpenChange={(v) => !v && setReturning(null)}>
                <DialogContent>
                    <DialogHeader><DialogTitle>Return “{returning?.book}”</DialogTitle><DialogDescription>From {returning?.borrower}. Due {formatDate(returning?.due_on)}.</DialogDescription></DialogHeader>
                    <div className="grid gap-3 sm:grid-cols-2">
                        <FormField label="Returned on" htmlFor="rt_d"><Input id="rt_d" type="date" value={ret.returned_on} onChange={(e) => setRet((r) => ({ ...r, returned_on: e.target.value }))} /></FormField>
                        <FormField label="Fine (Rs)" htmlFor="rt_f" hint="Leave empty to use the rule"><Input id="rt_f" type="number" min={0} value={ret.fine} onChange={(e) => setRet((r) => ({ ...r, fine: e.target.value }))} /></FormField>
                    </div>
                    <DialogFooter><Button onClick={() => { router.post(`${base}/issues/${returning!.id}/return`, { returned_on: ret.returned_on, fine: ret.fine === '' ? null : Number(ret.fine) }, { preserveScroll: true, onSuccess: () => setReturning(null) }); }}>Record return</Button></DialogFooter>
                </DialogContent>
            </Dialog>
            <Dialog open={showRules} onOpenChange={setShowRules}>
                <DialogContent>
                    <form onSubmit={(e) => { e.preventDefault(); rulesForm.put(`${base}/rules`, { preserveScroll: true, onSuccess: () => setShowRules(false) }); }} className="space-y-4">
                        <DialogHeader><DialogTitle>Library rules</DialogTitle><DialogDescription>Fines are recorded on the return; collect them at the counter.</DialogDescription></DialogHeader>
                        <div className="grid gap-3 sm:grid-cols-3">
                            <FormField label="Loan days" htmlFor="lr_d" error={rulesForm.errors.loan_days}><Input id="lr_d" type="number" min={1} value={rulesForm.data.loan_days} onChange={(e) => rulesForm.setData('loan_days', e.target.value)} /></FormField>
                            <FormField label="Fine per late day" htmlFor="lr_f" error={rulesForm.errors.fine_per_day}><Input id="lr_f" type="number" min={0} value={rulesForm.data.fine_per_day} onChange={(e) => rulesForm.setData('fine_per_day', e.target.value)} /></FormField>
                            <FormField label="Books per person" htmlFor="lr_m" error={rulesForm.errors.max_books} hint="0 = no limit"><Input id="lr_m" type="number" min={0} value={rulesForm.data.max_books} onChange={(e) => rulesForm.setData('max_books', e.target.value)} /></FormField>
                        </div>
                        <DialogFooter><Button type="submit" loading={rulesForm.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
