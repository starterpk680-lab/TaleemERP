import { Head } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { QuestionImport, type ImportProps } from '@/components/question-bank/question-import';
import { useBreadcrumbs } from '@/lib/page-meta';
import { adminUrl } from '@/lib/urls';

export default function ImportSharedQuestions(props: ImportProps) {
    const base = adminUrl('question-bank');
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Question bank', href: base }, { title: 'Import' }]);

    return (
        <>
            <Head title="Import questions" />
            <div className="space-y-6">
                <PageHeader title="Import into the shared bank" description="Questions added here are available to every school. You see every question before it is added, and repeats are never added." />
                <QuestionImport base={base} props={props} />
            </div>
        </>
    );
}
