import { Head, usePage } from '@inertiajs/react';
import { BankReport } from '@/components/question-bank/bank-report';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

type Props = Omit<Parameters<typeof BankReport>[0], 'base' | 'platform'>;

export default function QuestionBankReports(props: Props) {
    const base = tenantUrl(usePage().props.tenant?.slug ?? '', 'question-bank');
    useBreadcrumbs([{ title: 'Examinations' }, { title: 'Question bank', href: base }, { title: 'Reports' }]);
    return (
        <>
            <Head title="Question bank reports" />
            <BankReport {...props} base={base} />
        </>
    );
}
