import { Head, usePage } from '@inertiajs/react';
import { ChatView, type ChatProps } from '@/components/chat/chat-view';
import { PageHeader } from '@/components/page-header';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

export default function StaffChat(props: Omit<ChatProps, 'base'>) {
    useBreadcrumbs([{ title: 'Communication' }, { title: 'Parent chat' }]);
    const { tenant } = usePage().props;
    return (
        <>
            <Head title="Parent chat" />
            <div className="space-y-4">
                <PageHeader title="Parent chat" description={props.role === 'monitor' ? 'Read the conversations between parents and teachers.' : 'Message the parents of the students you teach.'} />
                <ChatView {...props} base={tenantUrl(tenant!.slug, 'chat')} />
            </div>
        </>
    );
}
