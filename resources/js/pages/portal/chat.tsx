import { usePage } from '@inertiajs/react';
import { ChatView, type ChatProps } from '@/components/chat/chat-view';
import { PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { tenantUrl } from '@/lib/urls';

export default function PortalChat(props: PortalProps & Omit<ChatProps, 'base'>) {
    const { tenant } = usePage().props;
    return (
        <PortalPage title="Messages" description="Talk with your child’s teachers." switcher={false}>
            <ChatView {...props} base={tenantUrl(tenant!.slug, 'chat')} />
        </PortalPage>
    );
}
