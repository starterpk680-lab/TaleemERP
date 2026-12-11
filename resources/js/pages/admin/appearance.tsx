import { Head, router, useForm } from '@inertiajs/react';
import { Check, ChevronDown, Eye, History, ImagePlus, Laptop, Monitor, Moon, RotateCcw, Smartphone, Sun, Trash2, Type, Upload, X } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { useConfirm } from '@/components/feedback/confirm-dialog';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { Switch } from '@/components/ui/switch';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { contrast, onColor } from '@/lib/contrast';
import { formatDate } from '@/lib/format';
import { useBreadcrumbs } from '@/lib/page-meta';
import { cn } from '@/lib/utils';

type Colors = Record<'primary' | 'secondary' | 'accent' | 'background' | 'foreground' | 'card' | 'muted' | 'muted_foreground' | 'border' | 'sidebar' | 'sidebar_foreground' | 'header' | 'success' | 'warning' | 'danger' | 'info', string>;
type Tokens = {
    typography: { font_body: string; font_heading: string; font_dashboard: string; base_size: number; small_size: number; table_size: number; button_size: number; heading_scale: number; weight_body: number; weight_heading: number; line_height: number; letter_spacing: number };
    light: Colors;
    dark: Colors;
    shape: { radius: number; button_style: 'solid' | 'soft' | 'outline'; card_style: 'elevated' | 'bordered' | 'flat'; input_style: 'outline' | 'filled' };
    theme: { default: 'light' | 'dark' | 'system'; allow_toggle: boolean };
};
type Font = { key: string; label: string; stack: string; custom: boolean; url?: string };
type Branding = { main: string | null; dark: string | null; light: string | null; favicon: string | null };
type Version = { id: number; version: number; is_active: boolean; by: string | null; created_at: string };

const MAIN_COLORS: [keyof Colors, string][] = [['primary', 'Primary'], ['secondary', 'Secondary'], ['accent', 'Accent'], ['background', 'Background'], ['sidebar', 'Sidebar'], ['header', 'Header']];
const MORE_COLORS: [keyof Colors, string][] = [['foreground', 'Text'], ['muted_foreground', 'Secondary text'], ['card', 'Cards'], ['muted', 'Muted areas'], ['border', 'Borders'], ['sidebar_foreground', 'Sidebar text'], ['success', 'Success'], ['warning', 'Warning'], ['danger', 'Danger'], ['info', 'Info']];

function readXsrf() {
    const m = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return m ? decodeURIComponent(m[1]) : '';
}

export default function Appearance({ tokens: saved, defaults, draft, previewing, fonts, branding, versions }: { tokens: Tokens; defaults: Tokens; draft: Tokens | null; previewing: boolean; fonts: Font[]; branding: Branding; versions: Version[] }) {
    useBreadcrumbs([{ title: 'System' }, { title: 'Appearance' }]);
    const confirm = useConfirm();
    const [t, setT] = useState<Tokens>(draft ?? saved);
    const [colorMode, setColorMode] = useState<'light' | 'dark'>('light');
    const [frameMode, setFrameMode] = useState<'light' | 'dark'>('light');
    const [view, setView] = useState<'dashboard' | 'website'>('dashboard');
    const [device, setDevice] = useState<'desktop' | 'mobile'>(() => (typeof window !== 'undefined' && window.innerWidth < 768 ? 'mobile' : 'desktop'));
    const [historyOpen, setHistoryOpen] = useState(false);
    const [busy, setBusy] = useState(false);
    const frame = useRef<HTMLIFrameElement>(null);
    const stage = useRef<HTMLDivElement>(null);
    const [stageSize, setStageSize] = useState({ w: 800, h: 700 });
    useEffect(() => {
        if (!stage.current) return;
        const ro = new ResizeObserver(([e]) => setStageSize({ w: e.contentRect.width, h: e.contentRect.height }));
        ro.observe(stage.current);
        return () => ro.disconnect();
    }, []);
    // Desktop preview renders at a real 1280px width and is scaled down to fit.
    const frameWidth = device === 'desktop' ? 1280 : 390;
    const scale = Math.min(1, stageSize.w / frameWidth);
    const cssCache = useRef<{ css: string; attrs: Record<string, string> } | null>(null);
    const dirty = useMemo(() => JSON.stringify(t) !== JSON.stringify(saved), [t, saved]);

    useEffect(() => setT(draft ?? saved), [saved, draft]);

    const push = useCallback(() => {
        if (!cssCache.current) return;
        frame.current?.contentWindow?.postMessage({ type: 'taleem-appearance', ...cssCache.current, mode: frameMode, view }, window.location.origin);
    }, [frameMode, view]);

    // Server renders the CSS (single source of truth), debounced while dragging sliders.
    useEffect(() => {
        const ctrl = new AbortController();
        const id = window.setTimeout(async () => {
            try {
                const res = await fetch('/admin/appearance/css', {
                    method: 'POST',
                    signal: ctrl.signal,
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': readXsrf(), 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ tokens: t }),
                });
                if (res.ok) {
                    cssCache.current = await res.json();
                    push();
                }
            } catch {
                /* aborted */
            }
        }, 180);
        return () => {
            ctrl.abort();
            window.clearTimeout(id);
        };
    }, [t, push]);

    useEffect(() => push(), [push]);
    useEffect(() => {
        const onReady = (e: MessageEvent) => e.origin === window.location.origin && e.data?.type === 'taleem-appearance-ready' && push();
        window.addEventListener('message', onReady);
        return () => window.removeEventListener('message', onReady);
    }, [push]);

    const setTypo = <K extends keyof Tokens['typography']>(k: K, v: Tokens['typography'][K]) => setT((x) => ({ ...x, typography: { ...x.typography, [k]: v } }));
    const setColor = (k: keyof Colors, v: string) => setT((x) => ({ ...x, [colorMode]: { ...x[colorMode], [k]: v } }));
    const setShape = <K extends keyof Tokens['shape']>(k: K, v: Tokens['shape'][K]) => setT((x) => ({ ...x, shape: { ...x.shape, [k]: v } }));
    const setTheme = <K extends keyof Tokens['theme']>(k: K, v: Tokens['theme'][K]) => setT((x) => ({ ...x, theme: { ...x.theme, [k]: v } }));

    const opts = { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) };
    const save = () => router.put('/admin/appearance', { tokens: t } as never, opts);
    const previewSession = () => router.post('/admin/appearance/preview', { tokens: t } as never, opts);
    const stopPreview = () => router.delete('/admin/appearance/preview', opts);
    const reset = async () => {
        if (await confirm({ title: 'Reset to the default design?', description: 'All colours, fonts and styles return to the TaleemERP defaults for everyone. Your current design stays in the version history, so you can restore it.', confirmText: 'Reset to defaults', tone: 'danger' }))
            router.post('/admin/appearance/reset', {}, opts);
    };
    const restore = async (v: Version) => {
        if (await confirm({ title: `Restore version ${v.version}?`, description: 'It will be saved as a new version and applied to everyone.', confirmText: 'Restore' })) router.post(`/admin/appearance/versions/${v.id}/restore`, {}, { ...opts, onSuccess: () => setHistoryOpen(false) });
    };

    const c = t[colorMode];
    const checks = [
        ['Text on background', c.foreground, c.background],
        ['Secondary text on background', c.muted_foreground, c.background],
        ['Button text on primary', onColor(c.primary), c.primary],
        ['Sidebar text on sidebar', c.sidebar_foreground, c.sidebar],
        ['Primary links on cards', c.primary, c.card],
    ] as const;
    const fontLabel = (key: string) => fonts.find((f) => f.key === key);

    return (
        <>
            <Head title="Appearance" />
            <div className="space-y-6">
                <PageHeader
                    title="Appearance & design"
                    description="Colours, fonts and styles for the whole platform — dashboards and the public website. Changes show in the preview straight away; nothing changes for anyone until you save."
                    actions={
                        <>
                            <Button variant="outline" onClick={() => setHistoryOpen(true)}><History /> History</Button>
                            <Button variant="outline" onClick={reset} disabled={busy}><RotateCcw /> Reset to defaults</Button>
                            <Button variant="outline" onClick={previewSession} disabled={busy} title="Apply to your own screens only"><Eye /> Preview</Button>
                            <Button onClick={save} loading={busy} disabled={!dirty && !previewing}><Check /> Save changes</Button>
                        </>
                    }
                />

                {previewing && (
                    <div className="flex flex-col gap-2 rounded-xl border border-info/30 bg-info/10 p-3 text-small sm:flex-row sm:items-center sm:justify-between">
                        <span><strong>Preview is on.</strong> Only you see these unsaved changes across the app. Save to apply them for everyone.</span>
                        <Button size="sm" variant="outline" onClick={stopPreview}><X /> End preview</Button>
                    </div>
                )}
                {dirty && !previewing && <p className="text-small text-warning">You have unsaved changes.</p>}

                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 xl:grid-cols-[440px_1fr]">
                    <div className="surface-card min-w-0 p-4 sm:p-5">
                        <Tabs defaultValue="typography">
                            <TabsList className="h-auto w-full flex-wrap justify-start">
                                <TabsTrigger value="typography">Typography</TabsTrigger>
                                <TabsTrigger value="colours">Colours</TabsTrigger>
                                <TabsTrigger value="components">Components</TabsTrigger>
                                <TabsTrigger value="theme">Theme</TabsTrigger>
                                <TabsTrigger value="branding">Branding</TabsTrigger>
                            </TabsList>

                            <TabsContent value="typography" className="mt-5 space-y-5">
                                <FormField label="Global font" htmlFor="ap_global" hint="Sets body, heading and dashboard fonts at once.">
                                    <NativeSelect id="ap_global" value={t.typography.font_body === t.typography.font_heading && t.typography.font_body === t.typography.font_dashboard ? t.typography.font_body : ''} onChange={(e) => e.target.value && setT((x) => ({ ...x, typography: { ...x.typography, font_body: e.target.value, font_heading: e.target.value, font_dashboard: e.target.value } }))}>
                                        <option value="">Mixed — choose to apply one font everywhere</option>
                                        {fonts.map((f) => <option key={f.key} value={f.key}>{f.label}</option>)}
                                    </NativeSelect>
                                </FormField>
                                {([['font_body', 'Body text'], ['font_heading', 'Headings'], ['font_dashboard', 'Dashboard']] as const).map(([k, label]) => (
                                    <FormField key={k} label={`${label} font`} htmlFor={`ap_${k}`}>
                                        <NativeSelect id={`ap_${k}`} value={t.typography[k]} onChange={(e) => setTypo(k, e.target.value)}>
                                            {fonts.map((f) => <option key={f.key} value={f.key}>{f.label}{f.custom ? ' (uploaded)' : ''}</option>)}
                                        </NativeSelect>
                                        <p className="mt-1.5 truncate text-[15px]" style={{ fontFamily: fontLabel(t.typography[k])?.stack }}>The quick brown fox — Admission 2026</p>
                                    </FormField>
                                ))}
                                <Slider label="Base font size" value={t.typography.base_size} min={12} max={20} step={0.5} unit="px" onChange={(v) => setTypo('base_size', v)} />
                                <Slider label="Heading size (scale)" value={t.typography.heading_scale} min={1.05} max={1.5} step={0.01} unit="×" onChange={(v) => setTypo('heading_scale', v)} />
                                <Slider label="Small text size" value={t.typography.small_size} min={10} max={16} step={0.5} unit="px" onChange={(v) => setTypo('small_size', v)} />
                                <Slider label="Table text size" value={t.typography.table_size} min={11} max={18} step={0.5} unit="px" onChange={(v) => setTypo('table_size', v)} />
                                <Slider label="Button text size" value={t.typography.button_size} min={11} max={18} step={0.5} unit="px" onChange={(v) => setTypo('button_size', v)} />
                                <Slider label="Body font weight" value={t.typography.weight_body} min={300} max={600} step={50} onChange={(v) => setTypo('weight_body', v)} />
                                <Slider label="Heading font weight" value={t.typography.weight_heading} min={400} max={800} step={50} onChange={(v) => setTypo('weight_heading', v)} />
                                <Slider label="Line height" value={t.typography.line_height} min={1.2} max={2} step={0.05} onChange={(v) => setTypo('line_height', v)} />
                                <Slider label="Letter spacing" value={t.typography.letter_spacing} min={-5} max={10} step={0.5} unit="‰ em" display={(v) => `${(v / 100).toFixed(3)}em`} onChange={(v) => setTypo('letter_spacing', v)} />
                                <CustomFonts fonts={fonts.filter((f) => f.custom)} />
                            </TabsContent>

                            <TabsContent value="colours" className="mt-5 space-y-5">
                                <ModeSwitch value={colorMode} onChange={(m) => { setColorMode(m); setFrameMode(m); }} />
                                <div className="grid grid-cols-2 gap-3">
                                    {MAIN_COLORS.map(([k, label]) => <ColorInput key={k} label={label} value={c[k]} onChange={(v) => setColor(k, v)} />)}
                                </div>
                                <Collapsible>
                                    <CollapsibleTrigger className="flex w-full items-center justify-between rounded-lg border px-3 py-2 text-small font-medium [&[data-state=open]>svg]:rotate-180">
                                        Advanced colours <ChevronDown className="size-4 transition-transform" />
                                    </CollapsibleTrigger>
                                    <CollapsibleContent>
                                        <div className="grid grid-cols-2 gap-3 pt-3">
                                            {MORE_COLORS.map(([k, label]) => <ColorInput key={k} label={label} value={c[k]} onChange={(v) => setColor(k, v)} />)}
                                        </div>
                                    </CollapsibleContent>
                                </Collapsible>
                                <div className="rounded-xl border p-3">
                                    <p className="mb-2 text-small font-medium">Contrast check ({colorMode} mode) · WCAG AA needs 4.5 : 1</p>
                                    <ul className="space-y-1.5 text-small">
                                        {checks.map(([label, fg, bg]) => {
                                            const ratio = contrast(fg, bg);
                                            const pass = ratio >= 4.5;
                                            return (
                                                <li key={label} className="flex items-center gap-2">
                                                    <span className="flex h-6 w-9 shrink-0 items-center justify-center rounded border text-[11px] font-bold" style={{ color: fg, background: bg }}>Aa</span>
                                                    <span className="flex-1">{label}</span>
                                                    <span className="tabular-nums text-muted-foreground">{ratio.toFixed(1)}</span>
                                                    <span className={cn('rounded px-1.5 text-[11px] font-semibold', pass ? 'bg-success/10 text-success' : ratio >= 3 ? 'bg-warning/15 text-amber-700 dark:text-warning' : 'bg-destructive/10 text-destructive')}>{pass ? 'AA pass' : ratio >= 3 ? 'Large text only' : 'Fail'}</span>
                                                </li>
                                            );
                                        })}
                                    </ul>
                                </div>
                                <Button variant="ghost" size="sm" onClick={() => setT((x) => ({ ...x, [colorMode]: defaults[colorMode] }))}><RotateCcw /> Default {colorMode} colours</Button>
                            </TabsContent>

                            <TabsContent value="components" className="mt-5 space-y-6">
                                <Slider label="Corner roundness" value={t.shape.radius} min={0} max={1.5} step={0.05} display={(v) => `${Math.round(v * 16)}px`} onChange={(v) => setShape('radius', v)} />
                                <Choice label="Button style" value={t.shape.button_style} onChange={(v) => setShape('button_style', v as Tokens['shape']['button_style'])} options={[
                                    ['solid', 'Solid', <span key="s" className="rounded-md bg-primary px-3 py-1 text-[11px] text-primary-foreground">Save</span>],
                                    ['soft', 'Soft', <span key="o" className="rounded-md bg-primary/15 px-3 py-1 text-[11px] text-primary">Save</span>],
                                    ['outline', 'Outline', <span key="l" className="rounded-md px-3 py-1 text-[11px] text-primary ring-1 ring-primary">Save</span>],
                                ]} />
                                <Choice label="Card style" value={t.shape.card_style} onChange={(v) => setShape('card_style', v as Tokens['shape']['card_style'])} options={[
                                    ['elevated', 'Shadow', <span key="e" className="h-6 w-10 rounded-md border bg-card shadow-md" />],
                                    ['bordered', 'Border', <span key="b" className="h-6 w-10 rounded-md border-2 bg-card" />],
                                    ['flat', 'Flat', <span key="f" className="h-6 w-10 rounded-md bg-muted" />],
                                ]} />
                                <Choice label="Input style" value={t.shape.input_style} onChange={(v) => setShape('input_style', v as Tokens['shape']['input_style'])} options={[
                                    ['outline', 'Outlined', <span key="o" className="h-6 w-14 rounded-md border bg-card" />],
                                    ['filled', 'Filled', <span key="f" className="h-6 w-14 rounded-md bg-muted" />],
                                ]} />
                            </TabsContent>

                            <TabsContent value="theme" className="mt-5 space-y-5">
                                <Choice label="Default theme for everyone" value={t.theme.default} onChange={(v) => setTheme('default', v as Tokens['theme']['default'])} options={[
                                    ['light', 'Light', <Sun key="l" className="size-5" />],
                                    ['dark', 'Dark', <Moon key="d" className="size-5" />],
                                    ['system', 'Match device', <Laptop key="s" className="size-5" />],
                                ]} />
                                <label className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">
                                    <span><span className="font-medium">Let users switch light / dark</span><span className="block text-muted-foreground">Shows the theme toggle in the header.</span></span>
                                    <Switch checked={t.theme.allow_toggle} onCheckedChange={(v) => setTheme('allow_toggle', v)} />
                                </label>
                            </TabsContent>

                            <TabsContent value="branding" className="mt-5 space-y-4">
                                <p className="text-small text-muted-foreground">Logos and the favicon save immediately when uploaded and appear across the website and dashboards. PNG or WebP with a transparent background works best.</p>
                                <BrandSlot kind="main" label="Main logo" hint="Used everywhere unless a light/dark version is set. About 360 × 96 px." url={branding.main} bg="bg-white" />
                                <BrandSlot kind="light" label="Logo for light backgrounds" hint="Website header, sign-in page." url={branding.light} bg="bg-white" />
                                <BrandSlot kind="dark" label="Logo for dark backgrounds" hint="Dashboard sidebar and dark sections — usually a white version." url={branding.dark} bg="bg-slate-900" />
                                <BrandSlot kind="favicon" label="Favicon" hint="Square PNG, 512 × 512 recommended. Shown in browser tabs." url={branding.favicon} bg="bg-muted" square />
                            </TabsContent>
                        </Tabs>
                    </div>

                    <div className="surface-card flex min-w-0 flex-col overflow-hidden xl:sticky xl:top-20 xl:h-[calc(100dvh-7rem)]">
                        <div className="flex flex-wrap items-center gap-2 border-b p-2.5">
                            <Segmented value={view} onChange={(v) => setView(v as typeof view)} options={[['dashboard', 'Dashboard', <Monitor key="d" className="size-4" />], ['website', 'Website', <Type key="w" className="size-4" />]]} />
                            <Segmented value={frameMode} onChange={(v) => setFrameMode(v as typeof frameMode)} options={[['light', 'Light', <Sun key="l" className="size-4" />], ['dark', 'Dark', <Moon key="d" className="size-4" />]]} />
                            <Segmented value={device} onChange={(v) => setDevice(v as typeof device)} options={[['desktop', 'Desktop', <Laptop key="d" className="size-4" />], ['mobile', 'Mobile', <Smartphone key="m" className="size-4" />]]} />
                            <span className="ml-auto text-[12px] text-muted-foreground">Live preview · sample data</span>
                        </div>
                        <div className="flex-1 bg-muted/50 p-3">
                            <div ref={stage} className="relative h-[640px] overflow-hidden xl:h-full">
                                <div className="absolute top-0 left-1/2 origin-top" style={{ width: frameWidth, height: stageSize.h / scale, transform: `translateX(-50%) scale(${scale})` }}>
                                    <iframe ref={frame} src="/admin/appearance/frame" title="Appearance preview" className="size-full rounded-lg border bg-background shadow-sm" onLoad={push} />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <Sheet open={historyOpen} onOpenChange={setHistoryOpen}>
                <SheetContent side="right" className="w-full sm:max-w-md">
                    <SheetHeader>
                        <SheetTitle>Version history</SheetTitle>
                        <SheetDescription>Every save creates a version. Restoring one saves it again as the newest version.</SheetDescription>
                    </SheetHeader>
                    <ul className="mt-2 divide-y overflow-y-auto px-4">
                        {versions.map((v) => (
                            <li key={v.id} className="flex items-center gap-3 py-3">
                                <span className="flex-1 text-small">
                                    <span className="font-medium">Version {v.version}</span> {v.is_active && <span className="ml-1 rounded bg-success/10 px-1.5 text-[11px] font-semibold text-success">Live</span>}
                                    <span className="block text-muted-foreground">{formatDate(v.created_at, true)}{v.by ? ` · ${v.by}` : ''}</span>
                                </span>
                                {!v.is_active && <Button size="sm" variant="outline" onClick={() => restore(v)}>Restore</Button>}
                            </li>
                        ))}
                        {versions.length === 0 && <li className="py-8 text-center text-small text-muted-foreground">No saved versions yet — the default design is in use.</li>}
                    </ul>
                </SheetContent>
            </Sheet>
        </>
    );
}

function Slider({ label, value, min, max, step, unit = '', onChange, display }: { label: string; value: number; min: number; max: number; step: number; unit?: string; onChange: (v: number) => void; display?: (v: number) => string }) {
    const id = label.replace(/\W+/g, '_');
    return (
        <div className="grid gap-1.5">
            <div className="flex items-center justify-between text-small">
                <label htmlFor={id} className="font-medium">{label}</label>
                <span className="tabular-nums text-muted-foreground">{display ? display(value) : `${value}${unit && unit !== '‰ em' ? ` ${unit}` : ''}`}</span>
            </div>
            <input id={id} type="range" min={min} max={max} step={step} value={value} onChange={(e) => onChange(Number(e.target.value))} className="w-full accent-[var(--primary)]" />
        </div>
    );
}

function ColorInput({ label, value, onChange }: { label: string; value: string; onChange: (v: string) => void }) {
    const [text, setText] = useState(value);
    useEffect(() => setText(value), [value]);
    const id = `c_${label.replace(/\W+/g, '_')}`;
    return (
        <div className="grid gap-1.5">
            <label htmlFor={id} className="text-small font-medium">{label}</label>
            <div className="flex items-center gap-2 rounded-lg border bg-card p-1 pr-2">
                <input type="color" aria-label={`${label} colour picker`} value={value} onChange={(e) => onChange(e.target.value)} className="size-8 shrink-0 cursor-pointer rounded-md border-0 bg-transparent p-0" />
                <input
                    id={id}
                    value={text}
                    onChange={(e) => {
                        setText(e.target.value);
                        if (/^#[0-9a-fA-F]{6}$/.test(e.target.value)) onChange(e.target.value.toLowerCase());
                    }}
                    onBlur={() => setText(value)}
                    className="w-full min-w-0 bg-transparent font-mono text-[13px] uppercase outline-none"
                    maxLength={7}
                />
            </div>
        </div>
    );
}

function Choice({ label, value, onChange, options }: { label: string; value: string; onChange: (v: string) => void; options: [string, string, ReactNode][] }) {
    return (
        <fieldset>
            <legend className="mb-2 text-small font-medium">{label}</legend>
            <div className="grid grid-cols-3 gap-2">
                {options.map(([v, l, preview]) => (
                    <button key={v} type="button" aria-pressed={value === v} onClick={() => onChange(v)} className={cn('flex flex-col items-center gap-2 rounded-xl border p-3 text-small transition-colors', value === v ? 'border-primary bg-primary/5 ring-1 ring-primary' : 'hover:bg-muted')}>
                        <span className="flex h-8 items-center">{preview}</span>
                        {l}
                    </button>
                ))}
            </div>
        </fieldset>
    );
}

function Segmented({ value, onChange, options }: { value: string; onChange: (v: string) => void; options: [string, string, ReactNode][] }) {
    return (
        <div className="flex rounded-lg bg-muted p-0.5">
            {options.map(([v, l, icon]) => (
                <button key={v} type="button" aria-pressed={value === v} onClick={() => onChange(v)} className={cn('flex items-center gap-1.5 rounded-md px-2.5 py-1 text-small font-medium transition-colors', value === v ? 'bg-card shadow-sm' : 'text-muted-foreground hover:text-foreground')}>
                    {icon} <span className="hidden sm:inline">{l}</span>
                </button>
            ))}
        </div>
    );
}

function ModeSwitch({ value, onChange }: { value: 'light' | 'dark'; onChange: (v: 'light' | 'dark') => void }) {
    return (
        <div className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1 text-small">
            {(['light', 'dark'] as const).map((m) => (
                <button key={m} type="button" onClick={() => onChange(m)} className={cn('flex items-center justify-center gap-2 rounded-md py-1.5 font-medium', value === m ? 'bg-card shadow-sm' : 'text-muted-foreground')}>
                    {m === 'light' ? <Sun className="size-4" /> : <Moon className="size-4" />} {m === 'light' ? 'Light mode colours' : 'Dark mode colours'}
                </button>
            ))}
        </div>
    );
}

function BrandSlot({ kind, label, hint, url, bg, square = false }: { kind: string; label: string; hint: string; url: string | null; bg: string; square?: boolean }) {
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ file: File | null }>({ file: null });
    const confirm = useConfirm();
    const upload = (file?: File) => {
        if (!file) return;
        form.transform(() => ({ file }));
        form.post(`/admin/appearance/branding/${kind}`, { forceFormData: true, preserveScroll: true, onFinish: () => { if (input.current) input.current.value = ''; } });
    };
    const remove = async () => {
        if (await confirm({ title: `Remove ${label.toLowerCase()}?`, description: 'The default TaleemERP logo will be used instead.', confirmText: 'Remove', tone: 'danger' })) router.delete(`/admin/appearance/branding/${kind}`, { preserveScroll: true });
    };
    return (
        <div className="rounded-xl border p-3">
            <div className="flex items-start gap-3">
                <div className={cn('flex shrink-0 items-center justify-center overflow-hidden rounded-lg border', bg, square ? 'size-16' : 'h-16 w-32')}>
                    {url ? <img src={url} alt="" className="max-h-full max-w-full object-contain p-1.5" /> : <ImagePlus className="size-5 text-muted-foreground" />}
                </div>
                <div className="min-w-0 flex-1">
                    <p className="text-small font-medium">{label}</p>
                    <p className="text-[12px] text-muted-foreground">{hint}</p>
                    <div className="mt-2 flex gap-2">
                        <Button size="sm" variant="outline" loading={form.processing} onClick={() => input.current?.click()}><Upload /> {url ? 'Replace' : 'Upload'}</Button>
                        {url && <Button size="sm" variant="ghost" onClick={remove} aria-label={`Remove ${label}`}><Trash2 /></Button>}
                    </div>
                    {form.errors.file && <p className="mt-1 text-[12px] text-destructive">{form.errors.file}</p>}
                </div>
            </div>
            <input ref={input} type="file" accept="image/png,image/webp,image/jpeg" className="sr-only" tabIndex={-1} onChange={(e) => upload(e.target.files?.[0])} />
        </div>
    );
}

function CustomFonts({ fonts }: { fonts: Font[] }) {
    const confirm = useConfirm();
    const input = useRef<HTMLInputElement>(null);
    const form = useForm<{ name: string; file: File | null; licence: boolean }>({ name: '', file: null, licence: false });
    const submit = () => form.post('/admin/appearance/fonts', { forceFormData: true, preserveScroll: true, onSuccess: () => { form.reset(); if (input.current) input.current.value = ''; } });
    const remove = async (f: Font) => {
        if (await confirm({ title: `Remove font “${f.label}”?`, confirmText: 'Remove', tone: 'danger' })) router.delete(`/admin/appearance/fonts/${f.key}`, { preserveScroll: true });
    };
    const err = form.errors as Record<string, string>;
    return (
        <Collapsible className="rounded-xl border">
            <CollapsibleTrigger className="flex w-full items-center justify-between px-3 py-2.5 text-small font-medium [&[data-state=open]>svg]:rotate-180">
                Custom fonts ({fonts.length}/5) <ChevronDown className="size-4 transition-transform" />
            </CollapsibleTrigger>
            <CollapsibleContent className="space-y-3 border-t p-3">
                {fonts.map((f) => (
                    <div key={f.key} className="flex items-center justify-between gap-2 text-small">
                        <span style={{ fontFamily: f.stack }} className="truncate">{f.label}</span>
                        <Button size="icon-sm" variant="ghost" onClick={() => remove(f)} aria-label={`Remove ${f.label}`}><Trash2 /></Button>
                    </div>
                ))}
                <p className="text-[12px] text-muted-foreground">Upload a WOFF2 web font (max 1 MB) that you are licensed to use on websites. It then appears in the font lists above.</p>
                <Input placeholder="Font name, e.g. Noto Sans" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} aria-label="Font name" />
                {err.name && <p className="text-[12px] text-destructive">{err.name}</p>}
                <input ref={input} type="file" accept=".woff2,font/woff2" onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} className="block w-full text-small file:mr-3 file:rounded-md file:border-0 file:bg-muted file:px-3 file:py-1.5 file:text-small" aria-label="Font file" />
                {err.file && <p className="text-[12px] text-destructive">{err.file}</p>}
                <label className="flex items-start gap-2 text-[12.5px]"><Checkbox checked={form.data.licence} onCheckedChange={(c) => form.setData('licence', c === true)} className="mt-0.5" /> I have a licence to use this font on the web.</label>
                {err.licence && <p className="text-[12px] text-destructive">{err.licence}</p>}
                <Button size="sm" onClick={submit} loading={form.processing} disabled={!form.data.file || !form.data.name}><Upload /> Upload font</Button>
            </CollapsibleContent>
        </Collapsible>
    );
}
