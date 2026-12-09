import { Head, router, useForm, usePage } from '@inertiajs/react';
import { ImagePlus, Trash2, Upload } from 'lucide-react';
import { useRef } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Button } from '@/components/ui/button';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';

export default function TenantBranding({ logo, canEdit }: { logo: string | null; canEdit: boolean }) {
    useBreadcrumbs([{ title: 'Settings' }, { title: 'Logo & branding' }]);
    const { tenant } = usePage().props;
    const url = tenantUrl(tenant?.slug ?? '', 'settings/branding');
    const input = useRef<HTMLInputElement>(null);
    const confirm = useConfirm();
    const form = useForm<{ logo: File | null }>({ logo: null });

    const upload = (file?: File) => {
        if (!file) return;
        form.transform(() => ({ logo: file }));
        form.post(url, { forceFormData: true, preserveScroll: true, onFinish: () => { if (input.current) input.current.value = ''; } });
    };
    const remove = async () => {
        if (await confirm({ title: 'Remove your logo?', confirmText: 'Remove', tone: 'danger' })) router.delete(url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Logo & branding" />
            <div className="space-y-6">
                <PageHeader title="Logo & branding" description="Your institution's logo appears in your dashboard and on your sign-in page, and will be printed on receipts, report cards and question papers." />
                <SectionCard title="Institution logo">
                    <div className="flex flex-col gap-5 sm:flex-row sm:items-center">
                        <div className="flex size-32 shrink-0 items-center justify-center overflow-hidden rounded-2xl border bg-white">
                            {logo ? <img src={logo} alt={`${tenant?.name} logo`} className="max-h-full max-w-full object-contain p-2" /> : <ImagePlus className="size-8 text-muted-foreground" />}
                        </div>
                        <div className="space-y-3">
                            <p className="text-small text-muted-foreground">Square PNG or JPG works best, at least 256 × 256 pixels, up to 1 MB. A white or transparent background looks good in print.</p>
                            {canEdit ? (
                                <div className="flex gap-2">
                                    <Button onClick={() => input.current?.click()} loading={form.processing}><Upload /> {logo ? 'Replace logo' : 'Upload logo'}</Button>
                                    {logo && <Button variant="outline" onClick={remove}><Trash2 /> Remove</Button>}
                                </div>
                            ) : (
                                <p className="text-small">Only users who can edit institution settings can change the logo.</p>
                            )}
                            {form.errors.logo && <p className="text-small text-destructive">{form.errors.logo}</p>}
                        </div>
                    </div>
                    <input ref={input} type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" tabIndex={-1} onChange={(e) => upload(e.target.files?.[0])} />
                </SectionCard>
            </div>
        </>
    );
}
