import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { Calculator, Settings2 } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { StatusBadge } from '@/components/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Props = { runs: { id: number; period: string; status: string; count: number; net: number; paid: number }[]; suggested: string; can: { generate: boolean; finalize: boolean; pay: boolean } };
export const monthName = (p: string) => new Date(`${p}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'long', year: 'numeric' });

export default function PayrollIndex({ runs, suggested, can }: Props) {
    useBreadcrumbs([{ title: 'Payroll' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'payroll');
    const form = useForm({ period: suggested });

    return (
        <>
            <Head title="Payroll" />
            <div className="space-y-6">
                <PageHeader title="Payroll" description="Prepare a month’s salaries as a draft, check and adjust, finalize, then record payments. Absence is deducted only for days marked absent in staff attendance (Settings → Payroll)."
                    actions={<Button variant="outline" asChild><Link href={tenantUrl(slug, 'settings#payroll')}><Settings2 /> Payroll rules</Link></Button>} />
                {can.generate && (
                    <SectionCard title="Prepare payroll">
                        <form onSubmit={(e) => { e.preventDefault(); form.post(base); }} className="flex flex-wrap items-end gap-3" noValidate>
                            <FormField label="Month" htmlFor="pr_period" error={form.errors.period}><Input id="pr_period" type="month" value={form.data.period} onChange={(e) => form.setData('period', e.target.value)} className="w-48" /></FormField>
                            <Button type="submit" loading={form.processing}><Calculator /> {runs.some((r) => r.period === form.data.period) ? 'Recalculate draft' : 'Prepare draft'}</Button>
                        </form>
                        <p className="mt-2 text-small text-muted-foreground">Uses each person’s current salary, staff attendance and advances. You can prepare it again until it is finalized.</p>
                    </SectionCard>
                )}
                {runs.length === 0 ? <EmptyState icon={Calculator} title="No payroll yet" description="Set salaries on staff profiles (Staff → open a person → Salary), then prepare this month’s payroll." /> : (
                    <SectionCard title="Months">
                        <ul className="divide-y">
                            {runs.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                    <Link href={`${base}/runs/${r.id}`} className="font-medium hover:underline">{monthName(r.period)}<span className="block text-small font-normal text-muted-foreground">{r.count} staff</span></Link>
                                    <span className="flex items-center gap-3 text-small"><span className="tabular-nums">Net {formatMoney(r.net)}</span><span className="text-muted-foreground tabular-nums">paid {formatMoney(r.paid)}</span>
                                        <StatusBadge status={r.status === 'draft' ? 'pending' : r.paid + 0.5 >= r.net && r.net > 0 ? 'paid' : 'active'} label={r.status === 'draft' ? 'Draft' : r.paid + 0.5 >= r.net && r.net > 0 ? 'Paid' : 'Finalized'} /></span>
                                </li>
                            ))}
                        </ul>
                    </SectionCard>
                )}
            </div>
        </>
    );
}
