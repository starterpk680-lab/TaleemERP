import { Head, Link, usePage } from '@inertiajs/react';
import { BarChart3, ChevronRight } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Props = { groups: { key: string; label: string; reports: { key: string; title: string; description: string }[] }[] };

export default function ReportsIndex({ groups }: Props) {
    useBreadcrumbs([{ title: 'Reports' }]);
    const slug = usePage().props.tenant?.slug ?? '';
    return (
        <>
            <Head title="Reports" />
            <div className="space-y-6">
                <PageHeader title="Reports" description="Every report in one place. Each one has filters, a table or chart view, and print, PDF, Excel and CSV downloads." />
                {groups.length === 0 ? <EmptyState icon={BarChart3} title="No reports for your role" /> : (
                    <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-2">
                        {groups.map((g) => (
                            <section key={g.key} className="rounded-xl border bg-card">
                                <h2 className="border-b px-4 py-3 font-semibold">{g.label}</h2>
                                <ul className="divide-y">{g.reports.map((r) => (
                                    <li key={r.key}><Link href={tenantUrl(slug, `reports/${r.key}`)} className="flex items-center justify-between gap-3 px-4 py-3 hover:bg-muted/40"><span><span className="block font-medium">{r.title}</span><span className="block text-small text-muted-foreground">{r.description}</span></span><ChevronRight className="size-4 shrink-0 text-muted-foreground" /></Link></li>
                                ))}</ul>
                            </section>
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}
