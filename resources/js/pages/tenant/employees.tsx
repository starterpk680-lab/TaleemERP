import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { GraduationCap, IdCard, KeyRound, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { DataTable } from '@/components/data/data-table';
import { FilterBar } from '@/components/data/filter-bar';
import { Pagination } from '@/components/data/pagination';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import type { Paginated } from '@/types/pagination';

type Emp = {
    id: number; employee_no: string; name: string; father_name: string | null; cnic: string | null; phone: string | null; email: string | null; designation: string | null;
    employment_type: string; joining_date: string | null; leaving_date: string | null; qualification: string | null; address: string | null; is_teacher: boolean; status: string;
    user: { id: number; login: string | null; status: string } | null;
};
type Props = { items: Paginated<Emp>; filters: { search: string; status: string; role: string }; types: Record<string, string>; statuses: Record<string, string>; counts: { active: number; teachers: number }; can: { create: boolean; edit: boolean; delete: boolean; users: boolean; salary: boolean } };

const blank = { employee_no: '', name: '', father_name: '', cnic: '', phone: '', email: '', designation: '', employment_type: 'permanent', joining_date: '', qualification: '', address: '', is_teacher: true, status: 'active', leaving_date: '', monthly_salary: '' };
const fmtCnic = (c: string | null) => (c && c.length === 13 ? `${c.slice(0, 5)}-${c.slice(5, 12)}-${c.slice(12)}` : c ?? '');
const DESIGNATIONS = ['Principal', 'Vice Principal', 'Teacher', 'Senior Teacher', 'Subject Specialist', 'Coordinator', 'Accountant', 'Clerk', 'Receptionist', 'Librarian', 'Lab Assistant', 'Peon', 'Guard', 'Driver'];

export default function Employees({ items, filters, types, statuses, counts, can }: Props) {
    useBreadcrumbs([{ title: 'People' }, { title: 'Staff' }]);
    const { tenant } = usePage().props;
    const slug = tenant?.slug ?? '';
    const base = tenantUrl(slug, 'staff');
    const confirm = useConfirm();
    const [editing, setEditing] = useState<Emp | 'new' | null>(null);
    const form = useForm({ ...blank });

    const open = (e: Emp | 'new') => {
        form.clearErrors();
        form.setData(e === 'new' ? { ...blank } : {
            employee_no: e.employee_no, name: e.name, father_name: e.father_name ?? '', cnic: fmtCnic(e.cnic), phone: e.phone ?? '', email: e.email ?? '', designation: e.designation ?? '',
            employment_type: e.employment_type, joining_date: e.joining_date ?? '', qualification: e.qualification ?? '', address: e.address ?? '', is_teacher: e.is_teacher, status: e.status, leaving_date: e.leaving_date ?? '', monthly_salary: '',
        });
        setEditing(e);
    };
    const save = (ev: FormEvent) => {
        ev.preventDefault();
        form.transform((d) => ({ ...d, joining_date: d.joining_date || null, leaving_date: d.leaving_date || null, monthly_salary: d.monthly_salary || null }));
        const opts = { preserveScroll: true, onSuccess: () => setEditing(null) };
        editing === 'new' ? form.post(base, opts) : form.put(`${base}/${(editing as Emp).id}`, opts);
    };
    const remove = async (e: Emp) => {
        if (await confirm({ title: `Delete ${e.name}?`, description: 'Use this only for records added by mistake. For staff who left, set the status to Resigned instead.', confirmText: 'Delete', tone: 'danger' })) router.delete(`${base}/${e.id}`, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Staff" />
            <div className="space-y-6">
                <PageHeader title="Staff" description={`${counts.active} active staff, ${counts.teachers} teachers. Salaries, documents and leave are added with the HR & Payroll module.`} actions={can.create && <Button onClick={() => open('new')}><Plus /> Add staff</Button>} />
                <FilterBar url={base} filters={filters} searchPlaceholder="Name, staff no., phone, designation…" tabs={{ key: 'status', items: [...Object.entries(statuses).map(([value, label]) => ({ value, label })), { value: 'all', label: 'All' }] }}>
                    <NativeSelect aria-label="Role" value={filters.role} onChange={(e) => router.get(base, { ...filters, role: e.target.value }, { preserveState: true, replace: true, only: ['items', 'filters'] })} className="sm:w-40">
                        <option value="all">Everyone</option><option value="teachers">Teachers</option><option value="staff">Non-teaching</option>
                    </NativeSelect>
                </FilterBar>
                {items.data.length === 0 && !filters.search && filters.status === 'active' && filters.role === 'all' ? (
                    <EmptyState icon={IdCard} title="No staff added yet" description="Add your teachers first so you can assign them to classes and the timetable." action={can.create && <Button onClick={() => open('new')}><Plus /> Add staff</Button>} />
                ) : (
                    <DataTable
                        rows={items.data}
                        rowKey={(r) => r.id}
                        emptyTitle="No staff match"
                        columns={[
                            { key: 'name', header: 'Name', cell: (r) => <Link href={tenantUrl(slug, `staff/${r.id}`)} className="block hover:underline"><span className="flex items-center gap-1.5 font-medium">{r.name}{r.is_teacher && <GraduationCap className="size-4 text-primary" aria-label="Teacher" />}</span><span className="block text-small text-muted-foreground">{r.employee_no}{r.designation ? ` · ${r.designation}` : ''}</span></Link> },
                            { key: 'phone', header: 'Phone', cell: (r) => r.phone ?? '—' },
                            { key: 'type', header: 'Type', cell: (r) => types[r.employment_type] ?? r.employment_type },
                            { key: 'joined', header: 'Joined', cell: (r) => formatDate(r.joining_date) },
                            { key: 'account', header: 'Login', cell: (r) => (r.user ? <span className="text-small">{r.user.login}</span> : can.users ? <Link href={tenantUrl(slug, `users/create?employee=${r.id}`)} className="inline-flex items-center gap-1 text-small text-primary hover:underline"><KeyRound className="size-3.5" /> Create login</Link> : <span className="text-small text-muted-foreground">None</span>) },
                            { key: 'status', header: 'Status', cell: (r) => <StatusBadge status={r.status === 'active' ? 'active' : 'inactive'} label={statuses[r.status]} /> },
                        ]}
                        actions={(r) => (
                            <div className="flex justify-end gap-1">
                                {can.edit && <Button variant="ghost" size="icon-sm" onClick={() => open(r)} aria-label={`Edit ${r.name}`}><Pencil /></Button>}
                                {can.delete && <Button variant="ghost" size="icon-sm" onClick={() => remove(r)} aria-label={`Delete ${r.name}`}><Trash2 /></Button>}
                            </div>
                        )}
                    />
                )}
                <Pagination page={items} />
            </div>

            <Dialog open={editing !== null} onOpenChange={(o) => !o && setEditing(null)}>
                <DialogContent className="max-h-[92dvh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{editing === 'new' ? 'Add staff member' : `Edit ${(editing as Emp | null)?.name ?? ''}`}</DialogTitle>
                        <DialogDescription>Only the name is required. Staff number is created automatically if left empty.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={save} className="grid gap-4" noValidate>
                        <div className="grid gap-4 sm:grid-cols-2">
                            <FormField label="Full name" htmlFor="e_name" error={form.errors.name} required><Input id="e_name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></FormField>
                            <FormField label="Father / husband name" htmlFor="e_father" error={form.errors.father_name}><Input id="e_father" value={form.data.father_name} onChange={(e) => form.setData('father_name', e.target.value)} /></FormField>
                            <FormField label="Designation" htmlFor="e_des" error={form.errors.designation}>
                                <Input id="e_des" list="designations" value={form.data.designation} onChange={(e) => form.setData('designation', e.target.value)} />
                                <datalist id="designations">{DESIGNATIONS.map((d) => <option key={d} value={d} />)}</datalist>
                            </FormField>
                            <FormField label="Staff no." htmlFor="e_no" error={form.errors.employee_no} hint={editing === 'new' ? 'Leave empty to number automatically' : undefined}><Input id="e_no" value={form.data.employee_no} onChange={(e) => form.setData('employee_no', e.target.value)} /></FormField>
                            <FormField label="Mobile" htmlFor="e_phone" error={form.errors.phone} hint="03XX XXXXXXX or +92…"><Input id="e_phone" type="tel" inputMode="tel" value={form.data.phone} onChange={(e) => form.setData('phone', e.target.value)} /></FormField>
                            <FormField label="Email" htmlFor="e_email" error={form.errors.email}><Input id="e_email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></FormField>
                            <FormField label="CNIC" htmlFor="e_cnic" error={form.errors.cnic}><Input id="e_cnic" inputMode="numeric" placeholder="35202-1234567-1" value={form.data.cnic} onChange={(e) => form.setData('cnic', e.target.value)} /></FormField>
                            <FormField label="Qualification" htmlFor="e_q" error={form.errors.qualification}><Input id="e_q" placeholder="e.g. M.A. English, B.Ed" value={form.data.qualification} onChange={(e) => form.setData('qualification', e.target.value)} /></FormField>
                            <FormField label="Employment type" htmlFor="e_type" error={form.errors.employment_type}><NativeSelect id="e_type" value={form.data.employment_type} onChange={(e) => form.setData('employment_type', e.target.value)}>{Object.entries(types).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                            <FormField label="Joining date" htmlFor="e_join" error={form.errors.joining_date}><Input id="e_join" type="date" value={form.data.joining_date} onChange={(e) => form.setData('joining_date', e.target.value)} /></FormField>
                            <FormField label="Status" htmlFor="e_status" error={form.errors.status}><NativeSelect id="e_status" value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>{Object.entries(statuses).map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                            {editing === 'new' && can.salary && (
                                <FormField label="Monthly salary (basic)" htmlFor="e_salary" error={form.errors.monthly_salary} hint="Optional. Allowances and changes later on the staff profile → Salary.">
                                    <Input id="e_salary" type="number" min={0} inputMode="numeric" placeholder="e.g. 35000" value={form.data.monthly_salary} onChange={(e) => form.setData('monthly_salary', e.target.value)} />
                                </FormField>
                            )}
                            {form.data.status !== 'active' && <FormField label="Leaving date" htmlFor="e_leave" error={form.errors.leaving_date} required><Input id="e_leave" type="date" value={form.data.leaving_date} onChange={(e) => form.setData('leaving_date', e.target.value)} /></FormField>}
                        </div>
                        {editing === 'new' && !can.salary && !(tenant?.modules ?? []).includes('payroll') && (
                            <p className="rounded-lg bg-muted/60 p-2.5 text-small text-muted-foreground">Salary and payroll are part of the Growth plan. Upgrade on the Subscription page to record salaries and print payslips.</p>
                        )}
                        <FormField label="Address" htmlFor="e_addr" error={form.errors.address}><Textarea id="e_addr" className="min-h-16" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} /></FormField>
                        <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small"><span><span className="font-medium">Teaches classes</span><span className="block text-muted-foreground">Shows this person in teacher lists for subjects and the timetable.</span></span><Switch checked={form.data.is_teacher} onCheckedChange={(c) => form.setData('is_teacher', c)} /></label>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setEditing(null)}>Cancel</Button><Button type="submit" loading={form.processing}>Save</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
