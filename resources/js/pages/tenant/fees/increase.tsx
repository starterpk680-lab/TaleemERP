import { Head, usePage } from '@inertiajs/react';
import { AlertTriangle, Pencil, Search, TrendingDown, TrendingUp, Users } from 'lucide-react';
import { useMemo, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { localToday } from '@/lib/dates';
import { formatMoney } from '@/lib/format';
import { sendJson, type HttpError } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Opt = { id: number; name: string };
type Props = { sessions: (Opt & { is_current: boolean })[]; sessionId: number | null; heads: (Opt & { frequency: string })[]; classes: Opt[] };
type Row = { id: number; name: string; father_name: string | null; admission_no: string | null; class: string; current: number; new: number; discount: string | null; discount_reason: string | null; discount_type: string; discount_value: number; net_current: number; net_new: number };

/** What the student pays after their discount (same rule as the server). */
const netOf = (amount: number, r: Row) => Math.max(0, Math.round((amount - (r.discount_type === 'percent' ? (amount * Math.min(100, r.discount_value)) / 100 : r.discount_type === 'fixed' ? r.discount_value : 0)) * 100) / 100);
type ClassFee = { id: number; name: string; current: number | null; new: number | null };

const ROUND: [number, string][] = [[1, 'No rounding'], [10, 'Nearest 10'], [50, 'Nearest 50'], [100, 'Nearest 100']];

export default function FeeIncrease({ sessions, sessionId, heads, classes }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'fees');
    useBreadcrumbs([{ title: 'Fee structure', href: `${base}/structure` }, { title: 'Increase / decrease fees' }]);
    const confirm = useConfirm();

    const [f, setF] = useState({ session_id: sessionId ?? 0, fee_head_id: heads.find((h) => h.frequency === 'monthly')?.id ?? heads[0]?.id ?? 0, class_ids: [] as number[], direction: 'increase' as 'increase' | 'decrease', unit: 'rs' as 'rs' | 'percent', value: '', round_to: 1 });
    const set = (patch: Partial<typeof f>) => { setF((x) => ({ ...x, ...patch })); setPreview(null); };
    const [preview, setPreview] = useState<{ rows: Row[]; not_charged: number; classes: ClassFee[] } | null>(null);
    const [ticked, setTicked] = useState<Record<number, boolean>>({});
    const [custom, setCustom] = useState<Record<number, string>>({});
    const [search, setSearch] = useState('');
    const [showAll, setShowAll] = useState(false);
    const [extra, setExtra] = useState({ effective_from: localToday(), reason: '', update_class_fee: true });
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const headName = heads.find((h) => h.id === f.fee_head_id)?.name ?? 'fee';
    const amountLabel = f.unit === 'percent' ? `${Number(f.value)}%` : `Rs ${Number(f.value || 0).toLocaleString('en-PK')}`;

    const runPreview = async () => {
        setBusy(true);
        setError(null);
        try {
            const r = await sendJson<{ rows: Row[]; not_charged: number; classes: ClassFee[] }>(`${base}/increase/preview`, 'POST', { ...f, value: Number(f.value) });
            setPreview(r);
            setTicked(Object.fromEntries(r.rows.map((x) => [x.id, x.current > 0])));
            setShowAll(false);
            setCustom({});
            setExtra((e) => ({ ...e, reason: e.reason && !/^(Fee increase|Fee decrease)/.test(e.reason) ? e.reason : `${f.direction === 'increase' ? 'Fee increase' : 'Fee decrease'} ${amountLabel} (${headName})` }));
        } catch (e) {
            setError((e as HttpError).message);
        } finally {
            setBusy(false);
        }
    };

    const newOf = (r: Row) => (custom[r.id] !== undefined && custom[r.id] !== '' ? Number(custom[r.id]) : r.new);
    const chosen = useMemo(() => (preview?.rows ?? []).filter((r) => ticked[r.id]), [preview, ticked]);
    const totals = useMemo(() => ({ before: chosen.reduce((n, r) => n + r.current, 0), after: chosen.reduce((n, r) => n + newOf(r), 0) }), [chosen, custom]); // eslint-disable-line react-hooks/exhaustive-deps
    const shown = (preview?.rows ?? []).filter((r) => !search.trim() || `${r.name} ${r.admission_no ?? ''} ${r.class}`.toLowerCase().includes(search.trim().toLowerCase()));
    const allTicked = shown.length > 0 && shown.every((r) => ticked[r.id]);

    const apply = async () => {
        const ok = await confirm({
            title: `Change ${headName} for ${chosen.length} ${chosen.length === 1 ? 'student' : 'students'}?`,
            description: `From ${new Date(extra.effective_from).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' })}, bills use the new amounts. Bills already made are not changed. Each student's fee history keeps the old amount and your reason.`,
            confirmText: 'Change fees',
        });
        if (!ok) return;
        setBusy(true);
        setError(null);
        try {
            await sendJson(`${base}/increase`, 'POST', { ...f, value: Number(f.value), ...extra, students: chosen.map((r) => ({ id: r.id, amount: newOf(r) })) });
            setPreview(null);
            set({ value: '' });
        } catch (e) {
            setError((e as HttpError).message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <>
            <Head title="Increase / decrease fees" />
            <div className="mx-auto max-w-5xl space-y-5">
                <PageHeader title="Increase or decrease fees" description="Change every student's own fee by the same amount or percent, like a salary increment. Rs 2,000 + Rs 1,000 becomes Rs 3,000 and Rs 3,000 becomes Rs 4,000. Discounts stay as they are." />

                <SectionCard title="1. What to change">
                    <div className="grid gap-3 sm:grid-cols-3">
                        <FormField label="Fee" htmlFor="fi_h"><NativeSelect id="fi_h" value={f.fee_head_id} onChange={(e) => set({ fee_head_id: Number(e.target.value) })}>{heads.map((h) => <option key={h.id} value={h.id}>{h.name}</option>)}</NativeSelect></FormField>
                        <FormField label="Session" htmlFor="fi_s"><NativeSelect id="fi_s" value={f.session_id} onChange={(e) => set({ session_id: Number(e.target.value) })}>{sessions.map((s) => <option key={s.id} value={s.id}>{s.name}{s.is_current ? ' (current)' : ''}</option>)}</NativeSelect></FormField>
                        <div className="grid grid-cols-2 gap-1 self-end rounded-lg bg-muted p-1" role="radiogroup" aria-label="Increase or decrease">
                            {([['increase', 'Increase', TrendingUp], ['decrease', 'Decrease', TrendingDown]] as const).map(([k, label, Icon]) => (
                                <button key={k} type="button" role="radio" aria-checked={f.direction === k} onClick={() => set({ direction: k })} className={cn('flex items-center justify-center gap-1.5 rounded-md px-2 py-1.5 text-small font-medium', f.direction === k ? 'bg-background shadow-sm' : 'text-muted-foreground hover:text-foreground')}><Icon className="size-4" /> {label}</button>
                            ))}
                        </div>
                        <FormField label={`${f.direction === 'increase' ? 'Increase' : 'Decrease'} by`} htmlFor="fi_v" required>
                            <div className="flex gap-2">
                                <Input id="fi_v" type="number" min={0} inputMode="decimal" value={f.value} placeholder={f.unit === 'percent' ? 'e.g. 10' : 'e.g. 500'} onChange={(e) => set({ value: e.target.value })} />
                                <NativeSelect aria-label="Rupees or percent" className="w-28" value={f.unit} onChange={(e) => set({ unit: e.target.value as 'rs' | 'percent' })}><option value="rs">Rupees</option><option value="percent">%</option></NativeSelect>
                            </div>
                        </FormField>
                        <FormField label="Round new fees to" htmlFor="fi_r" hint="Useful with %: Rs 2,150 → Rs 2,200"><NativeSelect id="fi_r" value={f.round_to} onChange={(e) => set({ round_to: Number(e.target.value) })}>{ROUND.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</NativeSelect></FormField>
                        <div />
                        <fieldset className="sm:col-span-3">
                            <legend className="mb-1.5 text-small font-medium">Classes</legend>
                            <div className="flex flex-wrap gap-1.5">
                                <button type="button" aria-pressed={f.class_ids.length === 0} onClick={() => set({ class_ids: [] })} className={cn('rounded-full border px-3 py-1 text-small', f.class_ids.length === 0 ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted')}>All classes</button>
                                {classes.map((c) => {
                                    const on = f.class_ids.includes(c.id);
                                    return <button key={c.id} type="button" aria-pressed={on} onClick={() => set({ class_ids: on ? f.class_ids.filter((x) => x !== c.id) : [...f.class_ids, c.id] })} className={cn('rounded-full border px-3 py-1 text-small', on ? 'border-primary bg-primary/10 font-medium text-primary' : 'hover:bg-muted')}>{c.name}</button>;
                                })}
                            </div>
                        </fieldset>
                    </div>
                    <div className="mt-4 flex justify-end"><Button onClick={() => void runPreview()} loading={busy && !preview} disabled={!Number(f.value) || !f.session_id}>Show students</Button></div>
                </SectionCard>

                {error && <Alert variant="destructive"><AlertTriangle /><AlertDescription>{error}</AlertDescription></Alert>}

                {preview && (preview.rows.length === 0 ? (
                    <EmptyState icon={Users} title="No students pay this fee in these classes" description={preview.not_charged ? `${preview.not_charged} students in these classes are not charged ${headName}.` : 'Choose other classes or another fee.'} />
                ) : (
                    <>
                        <SectionCard title="2. Check each student" description="Untick students who should keep their current fee (special relaxation), or type a different new amount for them. Students who pay nothing are unticked."
                            actions={<div className="relative w-56"><Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" /><Input className="pl-8" placeholder="Search name or class" aria-label="Search" value={search} onChange={(e) => setSearch(e.target.value)} /></div>}>
                            <div className="mb-3 grid gap-2 sm:grid-cols-3">
                                <div className="rounded-md bg-muted/50 px-3 py-2"><div className="text-xs text-muted-foreground">Students to change</div><div className="text-lg font-semibold tabular-nums">{chosen.length} <span className="text-small font-normal text-muted-foreground">of {preview.rows.length}</span></div></div>
                                <div className="rounded-md bg-muted/50 px-3 py-2"><div className="text-xs text-muted-foreground">Total {headName} now</div><div className="text-lg font-semibold tabular-nums">{formatMoney(totals.before)}</div></div>
                                <div className={cn('rounded-md px-3 py-2', totals.after >= totals.before ? 'bg-emerald-50 dark:bg-success/10' : 'bg-amber-50 dark:bg-warning/10')}><div className="text-xs text-muted-foreground">Total after change</div><div className="text-lg font-semibold tabular-nums">{formatMoney(totals.after)} <span className="text-small font-normal">({totals.after - totals.before >= 0 ? '+' : '−'}{formatMoney(Math.abs(totals.after - totals.before))})</span></div></div>
                            </div>
                            {preview.not_charged > 0 && <p className="mb-2 text-small text-muted-foreground">{preview.not_charged} more {preview.not_charged === 1 ? 'student is' : 'students are'} not charged {headName} and are left out.</p>}
                            <div className="overflow-x-auto rounded-md border">
                                <table className="w-full text-small">
                                    <thead className="bg-muted/40 text-left text-xs text-muted-foreground">
                                        <tr>
                                            <th className="w-10 px-3 py-2"><Checkbox aria-label="Tick all shown" checked={allTicked} onCheckedChange={(v) => setTicked((t) => ({ ...t, ...Object.fromEntries(shown.map((r) => [r.id, !!v])) }))} /></th>
                                            <th className="px-3 py-2">Student</th><th className="px-3 py-2">Class</th><th className="px-3 py-2 text-right">Now</th><th className="px-3 py-2">New fee</th><th className="px-3 py-2 text-right">Pays after discount</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {(showAll || search.trim() ? shown : shown.slice(0, 50)).map((r) => {
                                            const on = !!ticked[r.id];
                                            const nv = newOf(r);
                                            return (
                                                <tr key={r.id} className={cn(!on && 'text-muted-foreground')}>
                                                    <td className="px-3 py-2"><Checkbox aria-label={`Change ${r.name}`} checked={on} onCheckedChange={(v) => setTicked((t) => ({ ...t, [r.id]: !!v }))} /></td>
                                                    <td className="px-3 py-2"><span className="font-medium text-foreground">{r.name}</span><span className="block text-xs text-muted-foreground">{r.admission_no}{r.father_name ? ` · ${r.father_name}` : ''}</span></td>
                                                    <td className="px-3 py-2">{r.class}</td>
                                                    <td className="px-3 py-2 text-right tabular-nums">{formatMoney(r.current)}{r.discount && <span className="block text-xs text-amber-700" title={r.discount_reason ?? undefined}>discount {r.discount}</span>}</td>
                                                    <td className="px-3 py-2">
                                                        {on ? (
                                                            <span className="flex items-center gap-1.5">
                                                                <Input aria-label={`New fee for ${r.name}`} type="number" min={0} className={cn('h-8 w-28 tabular-nums', custom[r.id] !== undefined && custom[r.id] !== '' && 'border-primary')} value={custom[r.id] ?? String(r.new)} onChange={(e) => setCustom((c) => ({ ...c, [r.id]: e.target.value }))} />
                                                                {custom[r.id] !== undefined && custom[r.id] !== '' && Number(custom[r.id]) !== r.new && <Pencil className="size-3.5 text-primary" aria-label="Own amount" />}
                                                            </span>
                                                        ) : <span>Keeps {formatMoney(r.current)}</span>}
                                                    </td>
                                                    <td className="px-3 py-2 text-right tabular-nums">{formatMoney(on ? netOf(nv, r) : r.net_current)}</td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                            {!showAll && !search.trim() && shown.length > 50 && <div className="mt-2 text-center"><Button size="sm" variant="outline" onClick={() => setShowAll(true)}>Show all {shown.length} students</Button><p className="mt-1 text-xs text-muted-foreground">All {chosen.length} ticked students are changed, even the ones not shown. Search to find someone.</p></div>}
                        </SectionCard>

                        <SectionCard title="3. Save">
                            <div className="grid gap-3 sm:grid-cols-2">
                                <FormField label="New fee starts from" htmlFor="fi_ef" required hint="Bills made from now on use the new amounts. Bills already made stay as they are."><Input id="fi_ef" type="date" value={extra.effective_from} onChange={(e) => setExtra({ ...extra, effective_from: e.target.value })} /></FormField>
                                <FormField label="Reason" htmlFor="fi_re" required hint="Saved in each student's fee history"><Input id="fi_re" value={extra.reason} onChange={(e) => setExtra({ ...extra, reason: e.target.value })} /></FormField>
                                {preview.classes.some((c) => c.current !== null) && (
                                    <label className="flex items-start gap-2.5 rounded-md border px-3 py-2.5 sm:col-span-2">
                                        <Checkbox className="mt-0.5" checked={extra.update_class_fee} onCheckedChange={(v) => setExtra({ ...extra, update_class_fee: !!v })} />
                                        <span className="text-small"><span className="font-medium">Also change the class fee for new admissions</span>
                                            <span className="block text-muted-foreground">{preview.classes.filter((c) => c.current !== null).map((c) => `${c.name}: ${formatMoney(c.current ?? 0)} → ${formatMoney(c.new ?? 0)}`).join(' · ')}</span></span>
                                    </label>
                                )}
                            </div>
                            <div className="mt-4 flex justify-end"><Button onClick={() => void apply()} loading={busy} disabled={chosen.length === 0 || !extra.reason.trim()}>Change fees for {chosen.length} {chosen.length === 1 ? 'student' : 'students'}</Button></div>
                        </SectionCard>
                    </>
                ))}
            </div>
        </>
    );
}
