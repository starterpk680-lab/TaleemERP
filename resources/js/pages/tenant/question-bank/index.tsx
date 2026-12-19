import { Head, usePage } from '@inertiajs/react';
import { PageHeader } from '@/components/page-header';
import { QuestionBank, type BankProps } from '@/components/question-bank/question-bank';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

/** A school's question bank: the shared TaleemERP bank plus the school's own questions. */
export default function QuestionBankPage(props: BankProps) {
    useBreadcrumbs([{ title: 'Examinations' }, { title: 'Question bank' }]);
    const slug = usePage().props.tenant?.slug ?? '';

    return (
        <>
            <Head title="Question bank" />
            <div className="space-y-6">
                <PageHeader title="Question bank" description="The shared TaleemERP bank plus your school's own questions. The same question is never stored twice, even if it is asked differently." />
                <QuestionBank base={tenantUrl(slug, 'question-bank')} props={props} mode="school" />
            </div>
        </>
    );
}
