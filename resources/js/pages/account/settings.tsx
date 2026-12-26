import { Head, router, useForm } from '@inertiajs/react';
import { BellRing, KeyRound, MonitorSmartphone, Smartphone, UserRound } from 'lucide-react';
import type { FormEvent } from 'react';
import { FormField } from '@/components/form/form-field';
import { PasswordInput } from '@/components/form/password-input';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useHashTab } from '@/hooks/use-hash-tab';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';

type Device = { id: number; name: string; device_model: string | null; os_version: string | null; app_version: string | null; last_used_at: string | null; created_at: string | null };
type Props = {
    profile: { name: string; email: string | null; username: string | null; phone: string | null; last_login_at: string | null; password_changed_at: string | null };
    devices: Device[];
    preferences?: { reminders_evening: boolean; reminders_morning: boolean } | null;
};

const ACCOUNT_TABS = ['profile', 'password', 'devices', 'reminders'];

export default function AccountSettings({ profile, devices = [], preferences = null }: Props) {
    useBreadcrumbs([{ title: 'My account' }]);
    const [tab, setTab] = useHashTab(ACCOUNT_TABS, 'profile');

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

                <Tabs value={tab} onValueChange={setTab}>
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
                        {preferences && (
                            <TabsTrigger value="reminders">
                                <BellRing /> Reminders
                            </TabsTrigger>
                        )}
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

                    {preferences && (
                        <TabsContent value="reminders">
                            <section className="surface-card grid gap-3 p-5 sm:p-6">
                                <div>
                                    <h3 className="font-medium">Homework reminders</h3>
                                    <p className="text-small text-muted-foreground">Sent to your phone (TaleemERP app) and the bell here, at the times your school chose. Only when there is unfinished homework.</p>
                                </div>
                                {([
                                    ['reminders_evening', 'Evening reminder', 'Homework due tomorrow (for teachers: hand-ins waiting to be checked).'],
                                    ['reminders_morning', 'Morning reminder', 'Homework due today that is not handed in yet.'],
                                ] as const).map(([key, label, hint]) => (
                                    <label key={key} className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">
                                        <span><span className="font-medium">{label}</span><span className="block text-muted-foreground">{hint}</span></span>
                                        <Switch checked={preferences[key]} onCheckedChange={(v) => router.put('/account/preferences', { [key]: v }, { preserveScroll: true })} />
                                    </label>
                                ))}
                            </section>
                        </TabsContent>
                    )}

                    <TabsContent value="devices" className="space-y-6">
                        <section className="surface-card grid gap-4 p-5 sm:p-6">
                            <div>
                                <h3 className="font-medium">Phones signed in to the TaleemERP app</h3>
                                <p className="text-small text-muted-foreground">Sign out a phone you no longer use. Changing your password signs out every phone.</p>
                            </div>
                            {devices.length === 0 ? (
                                <p className="text-small text-muted-foreground">No phones are signed in to the app.</p>
                            ) : (
                                <ul className="divide-y rounded-lg border">
                                    {devices.map((d) => (
                                        <li key={d.id} className="flex items-center justify-between gap-3 p-3">
                                            <span className="flex min-w-0 items-center gap-3">
                                                <Smartphone className="size-5 shrink-0 text-primary" />
                                                <span className="min-w-0">
                                                    <span className="block truncate font-medium">{d.device_model || d.name}</span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {[d.os_version, d.app_version && `App ${d.app_version}`, d.last_used_at ? `last used ${formatDate(d.last_used_at, true)}` : d.created_at ? `signed in ${formatDate(d.created_at, true)}` : null].filter(Boolean).join(' · ')}
                                                    </span>
                                                </span>
                                            </span>
                                            <Button type="button" size="sm" variant="outline" onClick={() => router.delete(`/account/devices/${d.id}`, { preserveScroll: true })}>
                                                Sign out
                                            </Button>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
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
