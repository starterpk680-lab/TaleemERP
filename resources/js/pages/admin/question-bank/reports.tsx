import { Head } from '@inertiajs/react';
import { BankReport } from '@/components/question-bank/bank-report';
import { useBreadcrumbs } from '@/lib/page-meta';
import { adminUrl } from '@/lib/urls';

type Props = Omit<Parameters<typeof BankReport>[0], 'base' | 'platform'>;

export default function AdminQuestionBankReports(props: Props) {
    const base = adminUrl('question-bank');
    useBreadcrumbs([{ title: 'Question bank', href: base }, { title: 'Reports' }]);
    return (
        <>
            <Head title="Question bank reports" />
            <BankReport {...props} base={base} platform />
        </>
    );
}
