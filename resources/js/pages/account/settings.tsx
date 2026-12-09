import { Head, useForm } from '@inertiajs/react';
import { KeyRound, MonitorSmartphone, UserRound } from 'lucide-react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { PasswordInput } from '@/components/form/password-input';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';

type Props = {
    profile: { name: string; email: string | null; username: string | null; phone: string | null; last_login_at: string | null; password_changed_at: string | null };
};

export default function AccountSettings({ profile }: Props) {
    useBreadcrumbs([{ title: 'My account' }]);

    const profileForm = useForm({ name: profile.name, email: profile.email ?? '', phone: profile.phone ?? '' });
    const passwordForm = useForm({ current_password: '', password: '', password_confirmation: '' });
    const devicesForm = useForm({ password: '' });

    const saveProfile = (e: FormEvent) => {
        e.preventDefault();
        profileForm.put('/account/profile', { preserveScroll: true });
    };

    const savePassword = (e: FormEvent) => {
        e.preventDefault();
        passwordForm.put('/account/password', { preserveScroll: true, onSuccess: () => passwordForm.reset() });
    };

    const logoutOthers = (e: FormEvent) => {
        e.preventDefault();
        devicesForm.post('/account/logout-other-devices', { preserveScroll: true, onSuccess: () => devicesForm.reset() });
    };

    return (
        <>
            <Head title="My account" />
            <div className="mx-auto max-w-3xl space-y-6">
                <PageHeader title="My account" description={`Last sign-in: ${formatDate(profile.last_login_at, true)}`} />

                <Tabs defaultValue="profile">
                    <TabsList>
                        <TabsTrigger value="profile">
                            <UserRound /> Profile
                        </TabsTrigger>
                        <TabsTrigger value="password">
                            <KeyRound /> Password
                        </TabsTrigger>
                        <TabsTrigger value="devices">
                            <MonitorSmartphone /> Devices
                        </TabsTrigger>
                    </TabsList>

                    <TabsContent value="profile">
                        <form onSubmit={saveProfile} className="surface-card grid gap-5 p-5 sm:p-6" noValidate>
                            <FormField label="Full name" htmlFor="name" error={profileForm.errors.name} required>
                                <Input id="name" value={profileForm.data.name} onChange={(e) => profileForm.setData('name', e.target.value)} aria-invalid={!!profileForm.errors.name} />
                            </FormField>
                            <div className="grid gap-5 sm:grid-cols-2">
                                <FormField label="Email" htmlFor="email" error={profileForm.errors.email}>
                                    <Input id="email" type="email" value={profileForm.data.email} onChange={(e) => profileForm.setData('email', e.target.value)} aria-invalid={!!profileForm.errors.email} />
                                </FormField>
                                <FormField label="Mobile number" htmlFor="phone" error={profileForm.errors.phone} hint="03xx-xxxxxxx or +92 3xx xxxxxxx">
                                    <Input id="phone" type="tel" inputMode="tel" value={profileForm.data.phone} onChange={(e) => profileForm.setData('phone', e.target.value)} aria-invalid={!!profileForm.errors.phone} />
                                </FormField>
                            </div>
                            {profile.username && (
                                <FormField label="Username" htmlFor="username" hint="Set by your administrator.">
                                    <Input id="username" value={profile.username} readOnly className="bg-muted" />
                                </FormField>
                            )}
                            <div className="flex justify-end">
                                <Button type="submit" loading={profileForm.processing} disabled={!profileForm.isDirty}>
                                    Save profile
                                </Button>
                            </div>
                        </form>
                    </TabsContent>

                    <TabsContent value="password">
                        <form onSubmit={savePassword} className="surface-card grid gap-5 p-5 sm:p-6" noValidate>
                            <p className="text-small text-muted-foreground">Last changed: {formatDate(profile.password_changed_at)}</p>
                            <FormField label="Current password" htmlFor="current_password" error={passwordForm.errors.current_password} required>
                                <PasswordInput id="current_password" autoComplete="current-password" value={passwordForm.data.current_password} onChange={(e) => passwordForm.setData('current_password', e.target.value)} />
                            </FormField>
                            <div className="grid gap-5 sm:grid-cols-2">
                                <FormField label="New password" htmlFor="password" error={passwordForm.errors.password} required>
                                    <PasswordInput id="password" autoComplete="new-password" value={passwordForm.data.password} onChange={(e) => passwordForm.setData('password', e.target.value)} />
                                </FormField>
                                <FormField label="Confirm new password" htmlFor="password_confirmation" required>
                                    <PasswordInput id="password_confirmation" autoComplete="new-password" value={passwordForm.data.password_confirmation} onChange={(e) => passwordForm.setData('password_confirmation', e.target.value)} />
                                </FormField>
                            </div>
                            <div className="flex justify-end">
                                <Button type="submit" loading={passwordForm.processing}>
                                    Change password
                                </Button>
                            </div>
                        </form>
                    </TabsContent>

                    <TabsContent value="devices">
                        <form onSubmit={logoutOthers} className="surface-card grid gap-5 p-5 sm:p-6" noValidate>
                            <div>
                                <h3 className="font-medium">Sign out of other devices</h3>
                                <p className="text-small text-muted-foreground">Lost a phone or used a shared computer? Enter your password to sign out everywhere except here.</p>
                            </div>
                            <FormField label="Password" htmlFor="devices_password" error={devicesForm.errors.password} required>
                                <PasswordInput id="devices_password" autoComplete="current-password" value={devicesForm.data.password} onChange={(e) => devicesForm.setData('password', e.target.value)} />
                            </FormField>
                            <div className="flex justify-end">
                                <Button type="submit" variant="destructive" loading={devicesForm.processing}>
                                    Sign out other devices
                                </Button>
                            </div>
                        </form>
                    </TabsContent>
                </Tabs>
            </div>
        </>
    );
}
