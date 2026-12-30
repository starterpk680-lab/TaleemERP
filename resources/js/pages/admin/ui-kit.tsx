import { Head } from '@inertiajs/react';
import { Bell, CalendarDays, ChevronDown, GraduationCap, Inbox, MoreHorizontal, Plus, Trash2, Wallet } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { toast } from 'sonner';
import { ResponsiveBarChart } from '@/components/charts/responsive-bar-chart';
import { DataTable } from '@/components/data/data-table';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { PasswordInput } from '@/components/form/password-input';
import { PageHeader } from '@/components/page-header';
import { StatCard } from '@/components/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';
import { Tooltip, TooltipContent, TooltipTrigger } from '@/components/ui/tooltip';
import { formatMoney } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';

/*
 * Component reference for designers and developers (Super Admin only).
 * The rows and chart values below are SAMPLE DATA for previewing components;
 * they are not stored anywhere and never appear in real dashboards.
 */
const sampleRows = [
    { id: 1, name: 'Ahmed Raza', klass: 'Class 5-A', fee: 2500, status: 'paid' },
    { id: 2, name: 'Fatima Noor', klass: 'Class 5-A', fee: 3000, status: 'partial' },
    { id: 3, name: 'Hamza Ali', klass: 'Class 6-B', fee: 2000, status: 'unpaid' },
];
const sampleChart = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'].map((m, i) => ({ month: m, collected: [42, 51, 47, 63, 58, 71][i], pending: [12, 9, 14, 7, 10, 6][i] }));

const statusBadge: Record<string, string> = {
    paid: 'border-success/30 bg-success/10 text-success',
    partial: 'border-warning/30 bg-warning/10 text-warning',
    unpaid: 'border-destructive/30 bg-destructive/10 text-destructive',
};

function Section({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
    return (
        <section className="surface-card space-y-4 p-5 sm:p-6">
            <div>
                <h2 className="text-h4 font-heading">{title}</h2>
                {description && <p className="text-small text-muted-foreground">{description}</p>}
            </div>
            {children}
        </section>
    );
}

export default function UiKit() {
    useBreadcrumbs([{ title: 'System' }, { title: 'UI kit' }]);
    const confirm = useConfirm();
    const [loading, setLoading] = useState(false);
    const [notify, setNotify] = useState(true);

    const fakeSave = () => {
        setLoading(true);
        setTimeout(() => {
            setLoading(false);
            toast.success('Saved successfully');
        }, 900);
    };

    const askDelete = async () => {
        const ok = await confirm({ title: 'Delete this record?', description: 'This preview does not delete anything.', tone: 'danger', confirmText: 'Delete' });
        toast[ok ? 'success' : 'info'](ok ? 'Confirmed (preview only)' : 'Cancelled');
    };

    const askTyped = async () => {
        const ok = await confirm({ title: 'Reverse payment?', description: 'Irreversible actions ask the user to type a word first.', tone: 'danger', typeToConfirm: 'REVERSE', confirmText: 'Reverse' });
        if (ok) toast.success('Confirmed (preview only)');
    };

    return (
        <>
            <Head title="UI kit" />
            <div className="space-y-6">
                <PageHeader
                    eyebrow="Design system"
                    title="UI kit"
                    description="Every component, rendered with the live design tokens. Change colours and fonts in Appearance and this page updates."
                    actions={
                        <Button onClick={() => toast.info('Primary action')}>
                            <Plus /> Primary action
                        </Button>
                    }
                />

                <Section title="Buttons" description="Variants, sizes and loading state.">
                    <div className="flex flex-wrap gap-2">
                        <Button>Default</Button>
                        <Button variant="soft">Soft</Button>
                        <Button variant="secondary">Secondary</Button>
                        <Button variant="success">Success</Button>
                        <Button variant="outline">Outline</Button>
                        <Button variant="ghost">Ghost</Button>
                        <Button variant="destructive">Destructive</Button>
                        <Button variant="link">Link</Button>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button size="sm">Small</Button>
                        <Button size="lg">Large</Button>
                        <Button size="icon" variant="outline" aria-label="Notifications">
                            <Bell />
                        </Button>
                        <Button loading={loading} onClick={fakeSave}>
                            {loading ? 'Saving…' : 'Click to save'}
                        </Button>
                        <Button disabled>Disabled</Button>
                    </div>
                </Section>

                <Section title="Feedback" description="Toasts and confirmation dialogs (never browser alerts).">
                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={() => toast.success('Fee collected: Rs 2,500')}>Success toast</Button>
                        <Button variant="outline" onClick={() => toast.error('Could not save. Please try again.')}>Error toast</Button>
                        <Button variant="outline" onClick={() => toast.warning('Subscription expires in 5 days')}>Warning toast</Button>
                        <Button variant="outline" onClick={() => toast.info('3 new admissions today')}>Info toast</Button>
                        <Button variant="outline" onClick={askDelete}>
                            <Trash2 /> Delete confirmation
                        </Button>
                        <Button variant="outline" onClick={askTyped}>Type-to-confirm</Button>
                    </div>
                </Section>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <Section title="Form controls">
                        <div className="grid gap-4">
                            <FormField label="Student name" htmlFor="kit-name" required>
                                <Input id="kit-name" placeholder="e.g. Ahmed Raza" />
                            </FormField>
                            <FormField label="Parent mobile" htmlFor="kit-phone" error="Enter a valid Pakistani mobile number, e.g. 0300-1234567.">
                                <Input id="kit-phone" defaultValue="0300-12" aria-invalid />
                            </FormField>
                            <FormField label="Password" htmlFor="kit-pass">
                                <PasswordInput id="kit-pass" defaultValue="secret123" />
                            </FormField>
                            <FormField label="Class" htmlFor="kit-class">
                                <Select>
                                    <SelectTrigger id="kit-class" className="w-full">
                                        <SelectValue placeholder="Choose a class" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {['Playgroup', 'Nursery', 'Prep', 'Class 1', 'Class 2', 'Class 3', 'Class 4', 'Class 5'].map((c) => (
                                            <SelectItem key={c} value={c}>
                                                {c}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </FormField>
                            <FormField label="Remarks" htmlFor="kit-notes">
                                <Textarea id="kit-notes" placeholder="Optional notes…" />
                            </FormField>
                            <div className="flex items-center justify-between rounded-lg border p-3">
                                <Label htmlFor="kit-sms" className="font-normal">
                                    Send SMS to parents when absent
                                </Label>
                                <Switch id="kit-sms" checked={notify} onCheckedChange={setNotify} />
                            </div>
                            <div className="flex items-center gap-2.5">
                                <Checkbox id="kit-check" defaultChecked />
                                <Label htmlFor="kit-check" className="font-normal">
                                    Apply sibling discount
                                </Label>
                            </div>
                        </div>
                    </Section>

                    <Section title="Overlays" description="Rendered in portals, so they are never clipped. Dialogs become bottom sheets on phones.">
                        <div className="flex flex-wrap gap-2">
                            <Dialog>
                                <DialogTrigger asChild>
                                    <Button variant="outline">Open dialog</Button>
                                </DialogTrigger>
                                <DialogContent>
                                    <DialogHeader>
                                        <DialogTitle>Collect fee</DialogTitle>
                                        <DialogDescription>Preview of a form inside a modal.</DialogDescription>
                                    </DialogHeader>
                                    <FormField label="Amount (PKR)" htmlFor="kit-amount">
                                        <Input id="kit-amount" inputMode="decimal" defaultValue="2500" />
                                    </FormField>
                                    <DialogFooter>
                                        <Button variant="outline">Cancel</Button>
                                        <Button onClick={() => toast.success('Preview only')}>Collect</Button>
                                    </DialogFooter>
                                </DialogContent>
                            </Dialog>

                            <DropdownMenu>
                                <DropdownMenuTrigger asChild>
                                    <Button variant="outline">
                                        Dropdown <ChevronDown className="size-4" />
                                    </Button>
                                </DropdownMenuTrigger>
                                <DropdownMenuContent>
                                    <DropdownMenuItem>
                                        <GraduationCap /> View profile
                                    </DropdownMenuItem>
                                    <DropdownMenuItem>
                                        <Wallet /> Collect fee
                                    </DropdownMenuItem>
                                    <DropdownMenuSeparator />
                                    <DropdownMenuItem variant="destructive">
                                        <Trash2 /> Delete
                                    </DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>

                            <Popover>
                                <PopoverTrigger asChild>
                                    <Button variant="outline">
                                        <CalendarDays /> Popover
                                    </Button>
                                </PopoverTrigger>
                                <PopoverContent>
                                    <p className="font-medium">Upcoming exam</p>
                                    <p className="text-small text-muted-foreground">Mid-term starts Monday, 9:00 AM.</p>
                                </PopoverContent>
                            </Popover>

                            <Tooltip>
                                <TooltipTrigger asChild>
                                    <Button variant="outline" size="icon" aria-label="More">
                                        <MoreHorizontal />
                                    </Button>
                                </TooltipTrigger>
                                <TooltipContent>Tooltip text</TooltipContent>
                            </Tooltip>
                        </div>

                        <Tabs defaultValue="a">
                            <TabsList>
                                <TabsTrigger value="a">Overview</TabsTrigger>
                                <TabsTrigger value="b">Fees</TabsTrigger>
                                <TabsTrigger value="c">Attendance</TabsTrigger>
                            </TabsList>
                            <TabsContent value="a" className="rounded-lg border p-4 text-small text-muted-foreground">Tabs slide in smoothly.</TabsContent>
                            <TabsContent value="b" className="rounded-lg border p-4 text-small text-muted-foreground">Fee tab content.</TabsContent>
                            <TabsContent value="c" className="rounded-lg border p-4 text-small text-muted-foreground">Attendance tab content.</TabsContent>
                        </Tabs>

                        <div className="flex flex-wrap gap-2">
                            <Badge>Default</Badge>
                            <Badge variant="secondary">Secondary</Badge>
                            <Badge variant="outline" className={statusBadge.paid}>Paid</Badge>
                            <Badge variant="outline" className={statusBadge.partial}>Partial</Badge>
                            <Badge variant="outline" className={statusBadge.unpaid}>Unpaid</Badge>
                        </div>

                        <div className="space-y-2">
                            <div className="skeleton h-4 w-2/3 rounded" />
                            <div className="skeleton h-4 w-1/2 rounded" />
                            <div className="skeleton h-20 w-full rounded-lg" />
                        </div>
                    </Section>
                </div>

                <Section title="Stat cards">
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                        <StatCard label="Students" value={1248} icon={GraduationCap} hint="Sample value" />
                        <StatCard label="Collected (PKR)" value={482500} icon={Wallet} tone="success" format={(n) => formatMoney(n)} hint="Sample value" />
                        <StatCard label="Absent today" value={23} icon={CalendarDays} tone="danger" hint="Sample value" />
                        <StatCard label="Notices" value={4} icon={Bell} tone="accent" hint="Sample value" />
                    </div>
                </Section>

                <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
                    <Section title="Responsive bar chart" description="Resize the window: bar thickness adapts to the space available.">
                        <ResponsiveBarChart
                            data={sampleChart}
                            xKey="month"
                            series={[
                                { key: 'collected', label: 'Collected (k)' },
                                { key: 'pending', label: 'Pending (k)' },
                            ]}
                        />
                    </Section>
                    <Section title="Data table" description="Table on desktop, cards on phones. Click headers to sort.">
                        <DataTable
                            rows={sampleRows}
                            rowKey={(r) => r.id}
                            columns={[
                                { key: 'name', header: 'Student', cell: (r) => <span className="font-medium">{r.name}</span>, sortValue: (r) => r.name },
                                { key: 'klass', header: 'Class', cell: (r) => r.klass },
                                { key: 'fee', header: 'Monthly fee', cell: (r) => formatMoney(r.fee), sortValue: (r) => r.fee, align: 'right' },
                                { key: 'status', header: 'Status', cell: (r) => <Badge variant="outline" className={statusBadge[r.status]}>{r.status}</Badge> },
                            ]}
                        />
                    </Section>
                </div>

                <Section title="Empty state">
                    <EmptyState icon={Inbox} title="No students yet" description="Add your first student to start tracking fees and attendance." action={<Button size="sm"><Plus /> Add student</Button>} />
                </Section>
            </div>
        </>
    );
}
