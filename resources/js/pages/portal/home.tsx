import { Head, usePage } from '@inertiajs/react';
import { GraduationCap, Megaphone, NotebookText, Paperclip, Pin } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';

type Props = {
    children: { id: number; name: string }[];
    notices: { id: number; title: string; body: string; publish_on: string; is_pinned: boolean; attachment: { name: string; url: string } | null }[];
    homework: { id: number; title: string; description: string | null; due_on: string; subject: string | null; class: string | null }[];
};

export default function PortalHome({ children, notices, homework }: Props) {
    const { auth, tenant } = usePage().props;
    useBreadcrumbs([{ title: tenant?.name ?? 'Portal' }, { title: 'Home' }]);
    const parent = auth.user?.user_type === 'parent';

    return (
        <>
            <Head title="Portal" />
            <div className="space-y-6">
                <PageHeader eyebrow={parent ? 'Parent portal' : 'Student portal'} title={`Assalam-o-Alaikum, ${auth.user?.name}`} description={children.length ? `${tenant?.name} · ${children.map((c) => c.name).join(', ')}` : tenant?.name} />
                {children.length === 0 && <EmptyState icon={GraduationCap} title={parent ? 'Your children will appear here' : 'Your records will appear here'} description="Attendance, results, homework and fee status become visible once your school links your account." />}
                <div className="grid gap-6 lg:grid-cols-2">
                    <SectionCard title={<span className="flex items-center gap-2"><Megaphone className="size-4" /> Notices</span>}>
                        {notices.length === 0 ? <p className="text-small text-muted-foreground">No notices right now.</p> : (
                            <ul className="space-y-4">
                                {notices.map((n) => (
                                    <li key={n.id}>
                                        <p className="flex items-center gap-1.5 font-medium">{n.is_pinned && <Pin className="size-3.5 text-primary" />}{n.title}</p>
                                        <p className="text-xs text-muted-foreground">{formatDate(n.publish_on)}</p>
                                        <p dir="auto" className="mt-1 text-small whitespace-pre-line">{n.body}</p>
                                        {n.attachment && <a href={n.attachment.url} target="_blank" rel="noopener" className="mt-1 inline-flex items-center gap-1 text-small text-primary hover:underline"><Paperclip className="size-3.5" />{n.attachment.name}</a>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                    <SectionCard title={<span className="flex items-center gap-2"><NotebookText className="size-4" /> Homework</span>}>
                        {homework.length === 0 ? <p className="text-small text-muted-foreground">No homework due.</p> : (
                            <ul className="divide-y">
                                {homework.map((h) => (
                                    <li key={h.id} className="py-2.5">
                                        <p className="font-medium">{h.title}</p>
                                        <p className="text-xs text-muted-foreground">{[h.subject, h.class].filter(Boolean).join(' · ')} · due {formatDate(h.due_on)}</p>
                                        {h.description && <p dir="auto" className="mt-1 text-small whitespace-pre-line">{h.description}</p>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </SectionCard>
                </div>
            </div>
        </>
    );
}
