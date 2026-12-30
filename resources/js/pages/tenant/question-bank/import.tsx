import { Head, usePage } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { QuestionImport, type ImportProps } from '@/components/question-bank/question-import';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

export default function ImportQuestions(props: ImportProps) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'question-bank');
    useBreadcrumbs([{ title: 'Examinations' }, { title: 'Question bank', href: base }, { title: 'Import' }]);

    return (
        <>
            <Head title="Import questions" />
            <div className="space-y-6">
                <PageHeader title="Import questions" description="Add many questions at once from Excel/CSV or by pasting. You see every question before it is added, and repeats are never added." />
                <QuestionImport base={base} props={props} />
            </div>
        </>
    );
}
