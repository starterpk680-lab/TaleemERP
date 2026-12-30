import { ArrowDown, ArrowUp, ChevronDown, Copy, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { FormField } from '@/components/form/form-field';
import { NativeSelect } from '@/components/form/native-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { cn } from '@/lib/utils';
import { IconPicker } from './icon-picker';
import { ImageField } from './image-field';

export type CmsField = {
    key: string;
    label: string;
    type: 'text' | 'textarea' | 'markdown' | 'slug' | 'url' | 'icon' | 'image' | 'boolean' | 'number' | 'select' | 'lines' | 'button' | 'list';
    max?: number;
    min?: number;
    options?: Record<string, string>;
    fields?: CmsField[];
};

type Values = Record<string, unknown>;
type Images = Record<string, string>;

const blankFor = (fields: CmsField[]): Values =>
    Object.fromEntries(
        fields.map((f) => [
            f.key,
            f.type === 'boolean' ? false : f.type === 'list' || f.type === 'lines' ? [] : f.type === 'button' ? { label: '', url: '' } : f.type === 'icon' ? 'circle-check' : f.type === 'select' ? Object.keys(f.options ?? {})[0] : f.type === 'image' ? null : f.type === 'number' ? (f.min ?? 0) : '',
        ]),
    );

/** A one-line summary of a list item, used as its collapsed title. */
const itemTitle = (item: Values, index: number) => String(item.title ?? item.label ?? item.value ?? item.eyebrow ?? '').trim() || `Item ${index + 1}`;

type Props = { fields: CmsField[]; value: Values; onChange: (v: Values) => void; images: Images; onImage: (uuid: string, url: string) => void; errors?: Record<string, string>; prefix?: string };

/**
 * Renders an editor for a section from its field schema (shared with the
 * server, which re-validates and sanitises everything on save).
 */
export function SchemaForm({ fields, value, onChange, images, onImage, errors = {}, prefix = 'content' }: Props) {
    const set = (key: string, v: unknown) => onChange({ ...value, [key]: v });

    return (
        <div className="grid gap-5">
            {fields.map((f) => {
                const id = `${prefix}.${f.key}`.replace(/\W+/g, '_');
                const v = value[f.key];
                const error = errors[`${prefix}.${f.key}`];

                switch (f.type) {
                    case 'boolean':
                        return (
                            <label key={f.key} className="flex items-center justify-between gap-4 rounded-lg border p-3 text-small">
                                <span>{f.label}</span>
                                <Switch checked={Boolean(v)} onCheckedChange={(c) => set(f.key, c)} />
                            </label>
                        );
                    case 'list':
                        return <ListField key={f.key} field={f} items={(v as Values[]) ?? []} onChange={(items) => set(f.key, items)} images={images} onImage={onImage} prefix={`${prefix}.${f.key}`} />;
                    case 'button': {
                        const b = (v as { label: string; url: string }) ?? { label: '', url: '' };
                        return (
                            <fieldset key={f.key} className="grid gap-2">
                                <legend className="mb-1.5 text-small font-medium">{f.label}</legend>
                                <div className="grid gap-2 sm:grid-cols-[1fr_1.3fr]">
                                    <Input aria-label={`${f.label} text`} placeholder="Button text" value={b.label} maxLength={40} onChange={(e) => set(f.key, { ...b, label: e.target.value })} />
                                    <Input aria-label={`${f.label} link`} placeholder="/register, #faq or https://…" value={b.url} onChange={(e) => set(f.key, { ...b, url: e.target.value })} />
                                </div>
                                <p className="text-[12px] text-muted-foreground">Leave empty to hide the button.</p>
                            </fieldset>
                        );
                    }
                    default:
                        return (
                            <FormField key={f.key} label={f.label} htmlFor={id} error={error} hint={f.type === 'markdown' ? 'Markdown: ## Heading, - list item, **bold**, [link](/contact). A blank line starts a new paragraph.' : f.type === 'url' ? 'A page like /pricing, an anchor like #faq, or a full https:// link.' : undefined}>
                                {f.type === 'textarea' || f.type === 'markdown' || f.type === 'lines' ? (
                                    <Textarea
                                        id={id}
                                        value={f.type === 'lines' ? ((v as string[]) ?? []).join('\n') : String(v ?? '')}
                                        maxLength={f.type === 'lines' ? undefined : f.max}
                                        onChange={(e) => set(f.key, f.type === 'lines' ? e.target.value.split('\n') : e.target.value)}
                                        className={cn(f.type === 'markdown' ? 'min-h-80 font-mono text-[13px]' : f.type === 'lines' ? 'min-h-24' : 'min-h-20')}
                                    />
                                ) : f.type === 'icon' ? (
                                    <IconPicker id={id} value={String(v ?? 'circle-check')} onChange={(n) => set(f.key, n)} />
                                ) : f.type === 'image' ? (
                                    <ImageField id={id} value={(v as string) ?? null} url={v ? images[v as string] : null} onChange={(uuid, url) => { if (uuid && url) onImage(uuid, url); set(f.key, uuid); }} />
                                ) : f.type === 'select' ? (
                                    <NativeSelect id={id} value={String(v ?? '')} onChange={(e) => set(f.key, e.target.value)}>
                                        {Object.entries(f.options ?? {}).map(([k, l]) => (
                                            <option key={k} value={k}>{l}</option>
                                        ))}
                                    </NativeSelect>
                                ) : (
                                    <Input
                                        id={id}
                                        type={f.type === 'number' ? 'number' : 'text'}
                                        min={f.min}
                                        max={f.type === 'number' ? f.max : undefined}
                                        maxLength={f.type === 'number' ? undefined : f.max}
                                        value={String(v ?? '')}
                                        onChange={(e) => set(f.key, f.type === 'number' ? Number(e.target.value) : f.type === 'slug' ? e.target.value.toLowerCase().replace(/[^a-z0-9-]/g, '-') : e.target.value)}
                                    />
                                )}
                            </FormField>
                        );
                }
            })}
        </div>
    );
}

function ListField({ field, items, onChange, images, onImage, prefix }: { field: CmsField; items: Values[]; onChange: (items: Values[]) => void; images: Images; onImage: (uuid: string, url: string) => void; prefix: string }) {
    const [open, setOpen] = useState<number | null>(items.length === 0 ? null : -1);
    const max = field.max ?? 20;
    const move = (i: number, d: -1 | 1) => {
        const next = [...items];
        [next[i], next[i + d]] = [next[i + d], next[i]];
        onChange(next);
        setOpen(open === i ? i + d : open);
    };

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-1.5 flex w-full items-center justify-between text-small font-medium">
                <span>{field.label}</span>
                <span className="text-[12px] font-normal text-muted-foreground">{items.length} / {max}</span>
            </legend>
            {items.map((item, i) => (
                <div key={i} className={cn('rounded-lg border bg-card', open === i && 'ring-2 ring-primary/30')}>
                    <div className="flex items-center gap-1 p-1.5 pl-3">
                        <button type="button" className="flex min-w-0 flex-1 items-center gap-2 py-1 text-left text-small font-medium" onClick={() => setOpen(open === i ? -1 : i)} aria-expanded={open === i}>
                            <ChevronDown className={cn('size-4 shrink-0 text-muted-foreground transition-transform', open === i && 'rotate-180')} />
                            <span className="truncate">{itemTitle(item, i)}</span>
                        </button>
                        <Button type="button" size="icon" variant="ghost" className="size-8" disabled={i === 0} onClick={() => move(i, -1)} aria-label="Move up"><ArrowUp /></Button>
                        <Button type="button" size="icon" variant="ghost" className="size-8" disabled={i === items.length - 1} onClick={() => move(i, 1)} aria-label="Move down"><ArrowDown /></Button>
                        <Button type="button" size="icon" variant="ghost" className="size-8" disabled={items.length >= max} onClick={() => { onChange([...items.slice(0, i + 1), structuredClone(item), ...items.slice(i + 1)]); setOpen(i + 1); }} aria-label="Duplicate"><Copy /></Button>
                        <Button type="button" size="icon" variant="ghost" className="size-8 text-destructive hover:text-destructive" onClick={() => { onChange(items.filter((_, j) => j !== i)); setOpen(-1); }} aria-label="Remove"><Trash2 /></Button>
                    </div>
                    {open === i && (
                        <div className="border-t p-3">
                            <SchemaForm fields={field.fields ?? []} value={item} onChange={(v) => onChange(items.map((x, j) => (j === i ? v : x)))} images={images} onImage={onImage} prefix={`${prefix}.${i}`} />
                        </div>
                    )}
                </div>
            ))}
            {items.length < max && (
                <Button type="button" variant="outline" size="sm" className="w-fit" onClick={() => { onChange([...items, blankFor(field.fields ?? [])]); setOpen(items.length); }}>
                    <Plus /> Add
                </Button>
            )}
        </fieldset>
    );
}
