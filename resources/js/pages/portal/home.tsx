import { Head, usePage } from '@inertiajs/react';
import { GraduationCap } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { useBreadcrumbs } from '@/lib/page-meta';

export default function PortalHome() {
    const { auth, tenant } = usePage().props;
    useBreadcrumbs([{ title: tenant?.name ?? 'Portal' }, { title: 'Home' }]);
    const parent = auth.user?.user_type === 'parent';

    return (
        <>
            <Head title="Portal" />
            <div className="space-y-6">
                <PageHeader eyebrow={parent ? 'Parent portal' : 'Student portal'} title={`Assalam-o-Alaikum, ${auth.user?.name}`} description={tenant?.name} />
                <EmptyState
                    icon={GraduationCap}
                    title={parent ? 'Your children will appear here' : 'Your records will appear here'}
                    description="Attendance, results, homework and fee status become visible once your school links your account."
                />
            </div>
        </>
    );
}
