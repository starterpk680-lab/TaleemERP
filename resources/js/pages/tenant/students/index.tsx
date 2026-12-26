import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowUpCircle, Download, FileSpreadsheet, GraduationCap, IdCard, Phone, Plus } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { UsageMeter } from '@/components/usage-meter';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import type { Paginated } from '@/types/pagination';
import { STUDENT_STATUSES, type ClassOption, type Usage } from '@/types/students';

type Row = { id: number; admission_no: string; name: string; father_name: string | null; gender: string; status: string; class: string | null; roll_no: number | null; contact: { name: string; relation: string; phone: string | null } | null; photo: string | null };
type Filters = { search: string; status: string; class: number | null; section: number | null; gender: string | null };
type Props = { items: Paginated<Row>; filters: Filters; classes: ClassOption[]; counts: Record<string, number>; usage: Usage; session: { id: number; name: string } | null; can: { create: boolean; import: boolean; export: boolean; idCards: boolean; promote: boolean } };

export default function StudentsIndex({ items, filters, classes, counts, usage, session, can }: Props) {
    useBreadcrumbs([{ title: 'Students' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'students');
    const [picked, setPicked] = useState<number[]>([]);
    const cls = classes.find((c) => c.id === filters.class);
    const go = (next: Partial<Filters>) => router.get(base, { ...filters, ...next, page: undefined }, { preserveState: true, preserveScroll: true, replace: true, only: ['items', 'filters', 'counts'] });
    const query = new URLSearchParams(Object.entries({ search: filters.search, status: filters.status, class: filters.class, section: filters.section, gender: filters.gender }).filter(([, v]) => v !== null && v !== '' && v !== undefined).map(([k, v]) => [k, String(v)])).toString();
    const total = Object.values(counts).reduce((a, b) => a + Number(b), 0);
    const togglePick = (id: number) => setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));
    const idCardsUrl = picked.length ? `${base}/id-cards?${picked.map((id) => `ids[]=${id}`).join('&')}` : filters.section ? `${base}/id-cards?section=${filters.section}` : filters.class ? `${base}/id-cards?class=${filters.class}` : null;

    return (
        <>
            <Head title="Students" />
            <div className="space-y-6">
                <PageHeader
                    title="Students"
                    description={session ? `Session ${session.name}. Brothers and sisters share one family record, so parents are entered once.` : 'Create the current academic session first, then admit students.'}
                    actions={
                        <div className="flex flex-wrap gap-2">
                            {(can.import || can.export || can.promote) && (
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild><Button variant="outline">More</Button></DropdownMenuTrigger>
                                    <DropdownMenuContent align="end" className="w-56">
                                        {can.export && <DropdownMenuItem asChild><a href={`${base}/export?${query}`}><Download /> Export to Excel</a></DropdownMenuItem>}
                                        {can.export && <DropdownMenuItem asChild><a href={`${base}/export?${query}&format=csv`}><Download /> Export to CSV</a></DropdownMenuItem>}
                                        {can.import && <DropdownMenuItem asChild><Link href={`${base}/import`}><FileSpreadsheet /> Import from Excel</Link></DropdownMenuItem>}
                                        {can.promote && <DropdownMenuItem asChild><Link href={`${base}/promotion`}><ArrowUpCircle /> Promote to next class</Link></DropdownMenuItem>}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                            {can.create && session && <Button asChild><Link href={`${base}/create`}><Plus /> New admission</Link></Button>}
                        </div>
                    }
                />

                <div className="grid gap-4 rounded-xl border bg-card p-4 sm:grid-cols-[1fr_auto] sm:items-center">
                    <UsageMeter label="Students on your plan (active + inactive)" used={usage.used} limit={usage.limit} />
                    <div className="flex gap-4 text-small text-muted-foreground">
                        <span><b className="text-foreground tabular-nums">{counts.active ?? 0}</b> active</span>
                        <span><b className="text-foreground tabular-nums">{counts.inactive ?? 0}</b> inactive</span>
                        <span><b className="text-foreground tabular-nums">{(counts.withdrawn ?? 0) + (counts.transferred ?? 0) + (counts.graduated ?? 0)}</b> left</span>
                    </div>
                </div>

                <FilterBar url={base} filters={filters} searchPlaceholder="Name, admission no., father, B-Form, parent mobile, roll no.…" tabs={{ key: 'status', items: [...Object.entries(STUDENT_STATUSES).map(([value, label]) => ({ value, label, count: counts[value] ?? 0 })), { value: 'all', label: 'All', count: total }] }}>
                    <NativeSelect aria-label="Class" value={filters.class ?? ''} onChange={(e) => go({ class: e.target.value ? Number(e.target.value) : null, section: null })} className="sm:w-40">
                        <option value="">All classes</option>
                        {classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                    </NativeSelect>
                    {cls && cls.sections.length > 1 && (
                        <NativeSelect aria-label="Section" value={filters.section ?? ''} onChange={(e) => go({ section: e.target.value ? Number(e.target.value) : null })} className="sm:w-32">
                            <option value="">All sections</option>
                            {cls.sections.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                        </NativeSelect>
                    )}
                    <NativeSelect aria-label="Gender" value={filters.gender ?? ''} onChange={(e) => go({ gender: e.target.value || null })} className="sm:w-32">
                        <option value="">Boys & girls</option><option value="male">Boys</option><option value="female">Girls</option>
                    </NativeSelect>
                </FilterBar>

                {can.idCards && idCardsUrl && (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-dashed px-3 py-2 text-small">
                        <span className="text-muted-foreground">{picked.length ? `${picked.length} selected` : `Print cards for ${cls?.name ?? 'this class'}${filters.section ? ` ${cls?.sections.find((s) => s.id === filters.section)?.name ?? ''}` : ''}`}</span>
                        <div className="flex gap-2">
                            {picked.length > 0 && <Button size="sm" variant="ghost" onClick={() => setPicked([])}>Clear</Button>}
                            <Button size="sm" variant="outline" asChild><a href={idCardsUrl} target="_blank" rel="noopener"><IdCard /> Print ID cards</a></Button>
                        </div>
                    </div>
                )}

                {items.data.length === 0 && !filters.search && !filters.class && !filters.gender && filters.status === 'active' ? (
                    <EmptyState icon={GraduationCap} title="No students yet" description={session ? 'Admit your first student, or import your existing list from Excel.' : 'Create the current academic session under Academics → Sessions first.'} action={can.create && session && <div className="flex gap-2"><Button asChild><Link href={`${base}/create`}><Plus /> New admission</Link></Button>{can.import && <Button variant="outline" asChild><Link href={`${base}/import`}><FileSpreadsheet /> Import</Link></Button>}</div>} />
                ) : (
                    <DataTable
                        rows={items.data}
                        rowKey={(r) => r.id}
                        emptyTitle="No students match"
                        emptyDescription="Try another name, class or status."
                        columns={[
                            ...(can.idCards ? [{ key: 'pick', header: '', className: 'w-8', cell: (r: Row) => <Checkbox checked={picked.includes(r.id)} onCheckedChange={() => togglePick(r.id)} aria-label={`Select ${r.name}`} /> }] : []),
                            {
                                key: 'name', header: 'Student', mobile: true,
                                cell: (r) => (
                                    <Link href={`${base}/${r.id}`} className="flex items-center gap-3 hover:underline">
                                        {r.photo ? <img src={r.photo} alt="" className="size-9 shrink-0 rounded-full object-cover" /> : <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-small font-semibold text-primary">{r.name.charAt(0).toUpperCase()}</span>}
                                        <span className="min-w-0"><span className="block font-medium">{r.name}</span><span className="block text-small text-muted-foreground">{r.admission_no}{r.father_name ? ` · s/d/o ${r.father_name}` : ''}</span></span>
                                    </Link>
                                ),
                            },
                            { key: 'class', header: 'Class', mobile: true, cell: (r) => (r.class ? <span>{r.class}{r.roll_no ? <span className="text-muted-foreground"> · Roll {r.roll_no}</span> : null}</span> : '—') },
                            { key: 'contact', header: 'Parent contact', mobile: true, cell: (r) => (r.contact?.phone ? <a href={`tel:${r.contact.phone.replace(/\s/g, '')}`} className="inline-flex items-center gap-1.5 hover:underline"><Phone className="size-3.5 text-muted-foreground" />{r.contact.phone}<span className="text-small text-muted-foreground">({r.contact.relation})</span></a> : '—') },
                            { key: 'status', header: 'Status', mobile: true, cell: (r) => <StatusBadge status={r.status} label={STUDENT_STATUSES[r.status]} /> },
                        ]}
                        actions={(r) => <Button variant="ghost" size="sm" asChild><Link href={`${base}/${r.id}`}>Open</Link></Button>}
                    />
                )}
                <Pagination page={items} />
            </div>
        </>
    );
}
