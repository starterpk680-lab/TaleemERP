import { Head, Link, router, usePage } from '@inertiajs/react';
import { AlertCircle, KeyRound, ArrowDown, ArrowUp, Bold, BookmarkPlus, Check, CloudOff, Copy, Eye, FileDown, GripVertical, ImagePlus, Italic, Library, List, ListOrdered, Loader2, Pencil, Plus, Printer, Shuffle, Subscript, Superscript, Trash2, Underline, X } from 'lucide-react';
import { toast } from 'sonner';
import { useCallback, useEffect, useLayoutEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { FormField } from '@/components/form/form-field';
import { BANK_PAPER_TYPES, BankPicker, SaveToBankDialog, type BankContext, type BankItem } from '@/components/question-bank/paper-bank-tools';
import { NativeSelect } from '@/components/form/native-select';
import { SectionCard } from '@/components/section-card';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { getJson, sendJson, uploadFile, type HttpError } from '@/lib/http';
import { useBreadcrumbs } from '@/lib/page-meta';
import { tenantUrl } from '@/lib/urls';
import { cn } from '@/lib/utils';

type Option = { text: string; text_ur: string };
type Pair = { left: string; right: string; left_ur: string; right_ur: string };
type QType = 'mcq' | 'true_false' | 'fill_blank' | 'short' | 'long' | 'matching' | 'custom';
type Question = { id: string; type: QType; marks: number; text: string; text_ur: string; image: string | null; lines: number; options?: Option[]; pairs?: Pair[]; bank_id?: number | null; custom?: boolean; answer?: string; answer_index?: number | null };
type Section = { id: string; title: string; title_ur: string; instructions: string; instructions_ur: string; attempt?: string; questions: Question[] };
type Header = { exam_title: string; time_allowed: string; date: string; show_logo: boolean; show_student_fields: boolean; show_answer_lines: boolean; instructions: string; instructions_ur: string; urdu_first: boolean };
type Paper = { id: number; title: string; class_id: number | null; subject_id: number | null; exam_id: number | null; class: string | null; subject: string | null; header: Header; content: { sections: Section[] }; total_marks: number; status: 'draft' | 'final'; updated_at: string | null; editor: string | null; images: Record<string, string>; version: string | null; bank: BankContext };
type Opt = { id: number; name: string };
type Props = { paper: Paper; institution: { name: string; logo: string | null; address: string | null }; types: Record<QType, string>; classes: Opt[]; subjects: Opt[]; exams: Opt[]; bankSubjects: Opt[]; levels: Opt[]; can: { create: boolean; edit: boolean; delete: boolean; save_to_bank: boolean } };
type SaveState = 'saved' | 'dirty' | 'saving' | 'error';

const uid = () => (typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `q${Date.now().toString(36)}${Math.random().toString(36).slice(2, 10)}`);
const ALLOWED = new Set(['B', 'STRONG', 'I', 'EM', 'U', 'SUP', 'SUB', 'BR', 'UL', 'OL', 'LI']);

/** Mirrors the server allow-list so the live preview never renders anything else. */
function cleanHtml(html: string): string {
    if (!html) return '';
    const doc = new DOMParser().parseFromString(`<div>${html}</div>`, 'text/html');
    const walk = (node: Node): string => {
        let out = '';
        node.childNodes.forEach((c) => {
            if (c.nodeType === Node.TEXT_NODE) { out += (c.textContent ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;'); return; }
            if (c.nodeType !== Node.ELEMENT_NODE) return;
            const el = c as Element;
            const tag = el.tagName;
            if (['SCRIPT', 'STYLE', 'IFRAME', 'OBJECT', 'SVG', 'TEMPLATE'].includes(tag)) return;
            const inner = walk(el);
            const t = ({ STRONG: 'b', EM: 'i' } as Record<string, string>)[tag] ?? tag.toLowerCase();
            if (tag === 'BR') out += '<br>';
            else if (ALLOWED.has(tag)) out += `<${t}>${inner}</${t}>`;
            else if (tag === 'DIV' || tag === 'P') out += (out ? '<br>' : '') + inner;
            else out += inner;
        });
        return out;
    };
    return walk(doc.body.firstChild as Node);
}
const plain = (html: string) => new DOMParser().parseFromString(html || '', 'text/html').body.textContent?.trim() ?? '';

function newQuestion(type: QType): Question {
    const base: Question = { id: uid(), type, marks: type === 'mcq' || type === 'true_false' || type === 'fill_blank' ? 1 : type === 'long' ? 5 : 2, text: '', text_ur: '', image: null, lines: type === 'long' ? 8 : type === 'short' ? 3 : 0 };
    if (type === 'mcq') base.options = Array.from({ length: 4 }, () => ({ text: '', text_ur: '' }));
    if (type === 'true_false') base.options = [{ text: 'True', text_ur: 'درست' }, { text: 'False', text_ur: 'غلط' }];
    if (type === 'matching') base.pairs = Array.from({ length: 4 }, () => ({ left: '', right: '', left_ur: '', right_ur: '' }));
    return base;
}

/** Small rich-text box: bold, italic, underline, super/subscript and lists. Pastes as plain text. */
function RichText({ value, onChange, placeholder, label, minRows = 2 }: { value: string; onChange: (v: string) => void; placeholder?: string; label: string; minRows?: number }) {
    const ref = useRef<HTMLDivElement>(null);
    useLayoutEffect(() => {
        if (ref.current && ref.current.innerHTML !== value && document.activeElement !== ref.current) ref.current.innerHTML = value;
    }, [value]);
    const cmd = (c: string) => { ref.current?.focus(); document.execCommand(c); onChange(cleanHtml(ref.current?.innerHTML ?? '')); };
    const tools: [string, typeof Bold, string][] = [['bold', Bold, 'Bold'], ['italic', Italic, 'Italic'], ['underline', Underline, 'Underline'], ['superscript', Superscript, 'Superscript'], ['subscript', Subscript, 'Subscript'], ['insertUnorderedList', List, 'Bullet list'], ['insertOrderedList', ListOrdered, 'Numbered list']];
    return (
        <div className="rounded-md border focus-within:ring-2 focus-within:ring-ring/40">
            <div className="flex flex-wrap gap-0.5 border-b bg-muted/30 px-1 py-0.5" role="toolbar" aria-label={`${label} formatting`}>
                {tools.map(([c, Icon, t]) => <button key={c} type="button" title={t} aria-label={t} onMouseDown={(e) => e.preventDefault()} onClick={() => cmd(c)} className="rounded p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"><Icon className="size-3.5" /></button>)}
            </div>
            <div ref={ref} role="textbox" aria-multiline aria-label={label} contentEditable suppressContentEditableWarning data-placeholder={placeholder}
                className="prose-sm px-3 py-2 text-small outline-none empty:before:text-muted-foreground empty:before:content-[attr(data-placeholder)] [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5"
                style={{ minHeight: `${minRows * 1.6 + 1}rem` }}
                onInput={() => onChange(cleanHtml(ref.current?.innerHTML ?? ''))}
                onBlur={() => { if (ref.current && ref.current.innerHTML !== value) ref.current.innerHTML = value; }}
                onPaste={(e) => { e.preventDefault(); document.execCommand('insertText', false, e.clipboardData.getData('text/plain')); }} />
        </div>
    );
}

function UrduInput({ value, onChange, label, multiline = false, placeholder = 'اردو متن' }: { value: string; onChange: (v: string) => void; label: string; multiline?: boolean; placeholder?: string }) {
    return multiline
        ? <Textarea dir="rtl" lang="ur" aria-label={label} className="min-h-20 font-urdu text-base" value={value} placeholder={placeholder} onChange={(e) => onChange(e.target.value)} />
        : <Input dir="rtl" lang="ur" aria-label={label} className="h-11 font-urdu text-base" value={value} placeholder={placeholder} onChange={(e) => onChange(e.target.value)} />;
}

/* -------------------------- A4 preview -------------------------- */
const letters = 'abcdef';
function Ur({ children, block = true }: { children: ReactNode; block?: boolean }) {
    const C = block ? 'div' : 'span';
    return <C dir="rtl" lang="ur" className="font-urdu" style={{ fontSize: '11.5pt', lineHeight: block ? 2.2 : 1.6 }}>{children}</C>;
}
function Preview({ paper, institution, header, sections, images, className, subject, total }: { paper: Paper; institution: Props['institution']; header: Header; sections: Section[]; images: Record<string, string>; className: string | null; subject: string | null; total: number }) {
    let qn = 0;
    const urFirst = header.urdu_first;
    return (
        <div className="bg-white text-[10.5pt] leading-[1.45] text-slate-900" style={{ width: '210mm', minHeight: '297mm', padding: '12mm 14mm', fontFamily: "'Inter', 'Segoe UI', system-ui, sans-serif" }}>
            <div className="flex items-center gap-3 border-b-2 border-slate-900 pb-2">
                {header.show_logo && institution.logo && <img src={institution.logo} alt="" className="size-[16mm] object-contain" />}
                <div className="flex-1 text-center"><div className="text-[15pt] font-bold">{institution.name}</div>{header.exam_title && <div className="text-[12pt] font-semibold">{header.exam_title}</div>}</div>
                {header.show_logo && institution.logo && <div className="w-[16mm]" />}
            </div>
            <div className="mt-2 grid grid-cols-3 gap-y-1 text-[9.5pt]">
                <span>Class: <b>{className ?? '—'}</b></span><span>Subject: <b>{subject ?? '—'}</b></span><span className="text-right">Total marks: <b>{total}</b></span>
                <span>{header.date && `Date: ${header.date}`}</span><span /><span className="text-right">{header.time_allowed && <>Time allowed: <b>{header.time_allowed}</b></>}</span>
            </div>
            {header.show_student_fields && <div className="mt-2 flex justify-between text-[9.5pt]"><span>Name: <span className="inline-block w-[55mm] border-b border-slate-700" /></span><span>Roll no.: <span className="inline-block w-[25mm] border-b border-slate-700" /></span><span>Section: <span className="inline-block w-[20mm] border-b border-slate-700" /></span></div>}
            {(plain(header.instructions) || header.instructions_ur) && (
                <div className="mt-3 border border-slate-300 px-3 py-2 text-[9.5pt]">
                    {urFirst && header.instructions_ur && <Ur>{header.instructions_ur}</Ur>}
                    {plain(header.instructions) && <div><b>Instructions:</b> <span dangerouslySetInnerHTML={{ __html: cleanHtml(header.instructions) }} /></div>}
                    {!urFirst && header.instructions_ur && <Ur>{header.instructions_ur}</Ur>}
                </div>
            )}
            {sections.map((s) => {
                const marks = s.questions.reduce((n, q) => n + (Number(q.marks) || 0), 0);
                return (
                    <div key={s.id} className="mt-5">
                        {(s.title || s.title_ur) && <div className="flex items-center justify-between border-y border-slate-400 bg-slate-100 px-2 py-1 font-bold"><span>{s.title}{marks > 0 && <span className="font-normal"> ({marks} marks)</span>}</span>{s.title_ur && <Ur block={false}>{s.title_ur}</Ur>}</div>}
                        {s.attempt && <div className="my-1 text-[9.5pt] font-bold italic">{s.attempt}</div>}
                        {plain(s.instructions) && <div className="my-1 text-[9.5pt] italic" dangerouslySetInnerHTML={{ __html: cleanHtml(s.instructions) }} />}
                        {s.instructions_ur && <Ur>{s.instructions_ur}</Ur>}
                        {s.questions.map((q) => {
                            qn += 1;
                            return (
                                <div key={q.id} className="mt-2.5 flex gap-2 break-inside-avoid">
                                    <span className="w-[9mm] shrink-0 font-bold">{qn}.</span>
                                    <div className="min-w-0 flex-1">
                                        {urFirst && q.text_ur && <Ur>{q.text_ur}</Ur>}
                                        {plain(q.text) ? <div className="[&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5" dangerouslySetInnerHTML={{ __html: cleanHtml(q.text) }} /> : !q.text_ur && <div className="text-slate-400 italic">Question text…</div>}
                                        {!urFirst && q.text_ur && <Ur>{q.text_ur}</Ur>}
                                        {q.image && images[q.image] && <img src={images[q.image]} alt="" className="mt-1.5 max-h-[70mm] max-w-[110mm]" />}
                                        {q.options && <div className="mt-1 grid grid-cols-2 gap-x-4 gap-y-0.5">{q.options.map((o, i) => <div key={i}>({letters[i]}) {o.text}{o.text_ur && <> <Ur block={false}>{o.text_ur}</Ur></>}</div>)}</div>}
                                        {q.pairs && (
                                            <table className="mt-1.5 w-[92%] border-collapse text-[9.5pt]"><thead><tr><th className="w-1/2 border border-slate-400 bg-slate-50 px-2 py-1">Column A</th><th className="border border-slate-400 bg-slate-50 px-2 py-1">Column B</th></tr></thead>
                                                <tbody>{q.pairs.map((p, i) => <tr key={i}><td className="border border-slate-400 px-2 py-1">{i + 1}. {p.left}{p.left_ur && <> <Ur block={false}>{p.left_ur}</Ur></>}</td><td className="border border-slate-400 px-2 py-1">{letters[i] ?? String.fromCharCode(97 + i)}. {p.right}{p.right_ur && <> <Ur block={false}>{p.right_ur}</Ur></>}</td></tr>)}</tbody></table>
                                        )}
                                        {header.show_answer_lines !== false && q.lines > 0 && <div>{Array.from({ length: q.lines }, (_, i) => <div key={i} className="h-[7.5mm] border-b border-dotted border-slate-400" />)}</div>}
                                    </div>
                                    <span className="w-[12mm] shrink-0 text-right text-[9.5pt] font-bold">{q.marks ? `[${q.marks}]` : ''}</span>
                                </div>
                            );
                        })}
                    </div>
                );
            })}
            <div className="mt-8 text-center text-[9pt] text-slate-500">— End of paper —</div>
            <span className="hidden">{paper.id}</span>
        </div>
    );
}

function ScaledPreview(props: Parameters<typeof Preview>[0]) {
    const wrap = useRef<HTMLDivElement>(null);
    const inner = useRef<HTMLDivElement>(null);
    const [scale, setScale] = useState(0.6);
    const [height, setHeight] = useState(1123);
    useEffect(() => {
        const ro = new ResizeObserver(() => {
            if (wrap.current) setScale(Math.min(1, wrap.current.clientWidth / 794));
            if (inner.current) setHeight(inner.current.scrollHeight);
        });
        if (wrap.current) ro.observe(wrap.current);
        if (inner.current) ro.observe(inner.current);
        return () => ro.disconnect();
    }, []);
    const pages = Math.max(1, Math.ceil(height / 1123));
    return (
        <div ref={wrap} className="w-full">
            <div className="relative overflow-hidden rounded-md border bg-white shadow-sm" style={{ height: height * scale }}>
                <div ref={inner} className="absolute top-0 left-0 origin-top-left" style={{ transform: `scale(${scale})`, width: 794 }}>
                    <Preview {...props} />
                    {Array.from({ length: pages - 1 }, (_, i) => <div key={i} className="pointer-events-none absolute left-0 w-full border-t-2 border-dashed border-sky-400/70" style={{ top: (i + 1) * 1123 }}><span className="absolute right-1 -top-5 rounded bg-sky-100 px-1.5 text-[11px] text-sky-700">Page {i + 2}</span></div>)}
                </div>
            </div>
            <p className="mt-1.5 text-xs text-muted-foreground">Live A4 preview · about {pages} {pages === 1 ? 'page' : 'pages'}. Page breaks are approximate.</p>
        </div>
    );
}

/* -------------------------- Editor -------------------------- */
export default function QuestionPaperEditor({ paper: initial, institution, types, classes, subjects, exams, bankSubjects, levels, can }: Props) {
    const slug = usePage().props.tenant?.slug ?? '';
    const base = tenantUrl(slug, 'question-papers');
    const url = `${base}/${initial.id}`;
    const editable = can.edit;

    const [meta, setMeta] = useState({ title: initial.title, class_id: initial.class_id, subject_id: initial.subject_id, exam_id: initial.exam_id, status: initial.status });
    const [header, setHeader] = useState<Header>(initial.header);
    const [sections, setSections] = useState<Section[]>(initial.content.sections?.length ? initial.content.sections : [{ id: uid(), title: 'Section A', title_ur: '', instructions: '', instructions_ur: '', questions: [] }]);
    const [images, setImages] = useState<Record<string, string>>(initial.images ?? {});
    const [state, setState] = useState<SaveState>('saved');
    const [error, setError] = useState<string | null>(null);
    const [conflict, setConflict] = useState(false);
    const [tab, setTab] = useState<'edit' | 'preview'>('edit');
    const [drag, setDrag] = useState<{ s: number; q: number } | null>(null);
    const [uploading, setUploading] = useState<string | null>(null);
    // Question bank: where "Replace" and "Add from bank" look, and which dialog is open.
    const [bank, setBank] = useState<BankContext>(initial.bank ?? { subject_id: null, level: null });
    const [picker, setPicker] = useState<{ mode: 'replace' | 'add'; si: number; qi: number; type: QType | null } | null>(null);
    const [saving, setSaving] = useState<{ si: number; qi: number } | null>(null);
    const [swapping, setSwapping] = useState<string | null>(null);
    const updatedAt = useRef(initial.updated_at);
    const timer = useRef<number | null>(null);
    const first = useRef(true);
    useBreadcrumbs([{ title: 'Question papers', href: base }, { title: meta.title || 'Untitled' }]);

    const total = useMemo(() => Math.round(sections.reduce((n, s) => n + s.questions.reduce((m, q) => m + (Number(q.marks) || 0), 0), 0) * 100) / 100, [sections]);
    const qCount = sections.reduce((n, s) => n + s.questions.length, 0);
    const className = classes.find((c) => c.id === meta.class_id)?.name ?? null;
    const subjectName = subjects.find((c) => c.id === meta.subject_id)?.name ?? null;

    const snapshot = useRef({ meta, header, sections, bank });
    snapshot.current = { meta, header, sections, bank };
    const bankIds = useMemo(() => sections.flatMap((s) => s.questions.map((q) => q.bank_id)).filter((x): x is number => !!x), [sections]);

    const save = useCallback(async () => {
        if (!editable || conflict) return;
        if (timer.current) { window.clearTimeout(timer.current); timer.current = null; }
        const { meta: m, header: h, sections: s, bank: b } = snapshot.current;
        if (!m.title.trim()) { setState('error'); setError('Give the paper a title.'); return; }
        setState('saving');
        try {
            const r = await sendJson<{ paper: Paper }>(url, 'PUT', { ...m, header: h, content: { sections: s }, updated_at: updatedAt.current, bank_subject_id: b.subject_id, bank_level: b.level });
            updatedAt.current = r.paper.updated_at;
            setError(null);
            setState((cur) => (cur === 'saving' ? 'saved' : cur));
        } catch (e) {
            const err = e as HttpError;
            if (err.status === 409) setConflict(true);
            setError(err.message);
            setState('error');
        }
    }, [url, editable, conflict]);

    useEffect(() => {
        if (first.current) { first.current = false; return; }
        if (!editable) return;
        setState('dirty');
        if (timer.current) window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => { timer.current = null; void save(); }, 1800);
    }, [meta, header, sections, bank, editable, save]);

    const stateRef = useRef(state);
    stateRef.current = state;
    useEffect(() => {
        const before = (e: BeforeUnloadEvent) => { if (stateRef.current !== 'saved') e.preventDefault(); };
        window.addEventListener('beforeunload', before);
        return () => window.removeEventListener('beforeunload', before);
    }, []);
    // Ctrl/Cmd+S saves now.
    useEffect(() => {
        const k = (e: KeyboardEvent) => { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); void save(); } };
        window.addEventListener('keydown', k);
        return () => window.removeEventListener('keydown', k);
    }, [save]);

    const setSection = (i: number, patch: Partial<Section>) => setSections((ss) => ss.map((s, j) => (j === i ? { ...s, ...patch } : s)));
    // Changing the wording of a bank question marks it as the teacher's own version ("Changed").
    const setQuestion = (si: number, qi: number, patch: Partial<Question>) => setSections((ss) => ss.map((s, j) => (j === si ? { ...s, questions: s.questions.map((q, k) => (k === qi ? { ...q, ...patch, ...(q.bank_id && ('text' in patch || 'text_ur' in patch || 'options' in patch || 'pairs' in patch) ? { custom: true } : {}) } : q)) } : s)));
    /** Put a bank question in place of another, keeping its marks, lines and place. */
    const fromBank = (bq: BankItem['question'], keep?: Question): Question => ({ ...(bq as Question), id: keep?.id ?? uid(), marks: keep ? keep.marks : bq.marks, lines: keep ? keep.lines : bq.lines, image: null, custom: false });
    const replaceWith = (si: number, qi: number, item: BankItem) => {
        const prev = sections[si]?.questions[qi];
        if (!prev) return;
        setSections((ss) => ss.map((s, j) => (j === si ? { ...s, questions: s.questions.map((q, k) => (k === qi ? fromBank(item.question, q) : q)) } : s)));
        toast.success('Question replaced', { action: { label: 'Undo', onClick: () => setSections((ss) => ss.map((s, j) => (j === si ? { ...s, questions: s.questions.map((q) => (q.id === prev.id ? prev : q)) } : s))) } });
    };
    const quickSwap = async (si: number, qi: number) => {
        const q = sections[si].questions[qi];
        if (!bank.subject_id || bank.level === null) { setPicker({ mode: 'replace', si, qi, type: q.type }); return; }
        setSwapping(q.id);
        try {
            const r = await getJson<{ question: BankItem }>(`${base}/bank/swap`, { subject: bank.subject_id, level: bank.level, type: q.type, like: q.bank_id ?? null, exclude: bankIds.join(',') });
            replaceWith(si, qi, r.question);
        } catch (e) {
            toast.error((e as HttpError).message);
        } finally {
            setSwapping(null);
        }
    };
    const moveSection = (i: number, d: number) => setSections((ss) => { const a = [...ss]; const t = i + d; if (t < 0 || t >= a.length) return ss; [a[i], a[t]] = [a[t], a[i]]; return a; });
    const moveQuestion = (from: { s: number; q: number }, to: { s: number; q: number }) => setSections((ss) => {
        const a = ss.map((s) => ({ ...s, questions: [...s.questions] }));
        const [item] = a[from.s].questions.splice(from.q, 1);
        if (!item) return ss;
        const idx = Math.max(0, Math.min(a[to.s].questions.length, to.q));
        a[to.s].questions.splice(idx, 0, item);
        return a;
    });
    const addQuestion = (si: number, type: QType) => setSections((ss) => ss.map((s, j) => (j === si ? { ...s, questions: [...s.questions, newQuestion(type)] } : s)));
    const removeQuestion = (si: number, qi: number) => setSections((ss) => ss.map((s, j) => (j === si ? { ...s, questions: s.questions.filter((_, k) => k !== qi) } : s)));
    const duplicateQuestion = (si: number, qi: number) => setSections((ss) => ss.map((s, j) => (j === si ? { ...s, questions: [...s.questions.slice(0, qi + 1), { ...structuredClone(s.questions[qi]), id: uid() }, ...s.questions.slice(qi + 1)] } : s)));
    const addSection = () => setSections((ss) => [...ss, { id: uid(), title: `Section ${String.fromCharCode(65 + ss.length)}`, title_ur: '', instructions: '', instructions_ur: '', questions: [] }]);

    const upload = async (si: number, qi: number, file: File | undefined, qid: string) => {
        if (!file) return;
        setUploading(qid);
        try {
            const r = await uploadFile(`${base}/images`, file, 'image');
            setImages((m) => ({ ...m, [r.uuid]: r.url }));
            setQuestion(si, qi, { image: r.uuid });
        } catch (e) {
            setError((e as HttpError).message);
        } finally {
            setUploading(null);
        }
    };

    const saveEl = {
        saved: <span className="flex items-center gap-1 text-success"><Check className="size-3.5" /> Saved</span>,
        dirty: <span className="text-muted-foreground">Unsaved changes…</span>,
        saving: <span className="flex items-center gap-1 text-muted-foreground"><Loader2 className="size-3.5 animate-spin" /> Saving…</span>,
        error: <span className="flex items-center gap-1 text-destructive"><CloudOff className="size-3.5" /> Not saved</span>,
    }[state];

    const preview = <ScaledPreview paper={initial} institution={institution} header={header} sections={sections} images={images} className={className} subject={subjectName} total={total} />;

    return (
        <>
            <Head title={meta.title || 'Question paper'} />
            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div className="min-w-0 flex-1">
                        <Input aria-label="Paper title" value={meta.title} disabled={!editable} onChange={(e) => setMeta((m) => ({ ...m, title: e.target.value }))} className="h-10 max-w-xl border-transparent px-1 text-h3 font-semibold shadow-none hover:border-input focus-visible:border-input" />
                        <p className="px-1 text-small text-muted-foreground">{qCount} {qCount === 1 ? 'question' : 'questions'} · {total} marks</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2 text-small">
                        {editable && saveEl}
                        {editable && <label className="flex items-center gap-2 rounded-md border px-2.5 py-1.5"><Switch checked={meta.status === 'final'} onCheckedChange={(v) => setMeta((m) => ({ ...m, status: v ? 'final' : 'draft' }))} /> {meta.status === 'final' ? 'Final' : 'Draft'}</label>}
                        {editable && <Button size="sm" variant="outline" onClick={() => void save()} disabled={state === 'saving' || conflict}>Save</Button>}
                        <Button size="sm" variant="outline" asChild><a href={`${url}/print`} target="_blank" rel="noopener" onClick={() => { if (state !== 'saved') void save(); }}><Printer /> Print</a></Button>
                        <Button size="sm" variant="outline" asChild><a href={`${url}/print?pdf=1`} target="_blank" rel="noopener" onClick={() => { if (state !== 'saved') void save(); }}><FileDown /> PDF</a></Button>
                        <Button size="sm" variant="outline" asChild title="Answers and marks for teachers"><a href={`${url}/answer-key`} target="_blank" rel="noopener" onClick={() => { if (state !== 'saved') void save(); }}><KeyRound /> Answer key</a></Button>
                        {can.create && <Button size="sm" variant="ghost" onClick={async () => { if (state !== 'saved') await save(); router.post(`${url}/duplicate`); }}><Copy /> Duplicate</Button>}
                    </div>
                </div>
                {error && <Alert variant="destructive"><AlertCircle /><AlertDescription className="flex flex-wrap items-center gap-2">{error}{conflict && <Button size="sm" variant="outline" onClick={() => router.reload()}>Reload</Button>}</AlertDescription></Alert>}
                {!editable && <Alert><AlertDescription>You can view and print this paper. You do not have permission to edit question papers.</AlertDescription></Alert>}

                <div className="flex gap-1 rounded-lg border p-1 lg:hidden">
                    {(['edit', 'preview'] as const).map((t) => <button key={t} type="button" onClick={() => setTab(t)} className={cn('flex flex-1 items-center justify-center gap-1.5 rounded-md py-1.5 text-small font-medium', tab === t ? 'bg-primary text-primary-foreground' : 'text-muted-foreground')}>{t === 'edit' ? <><Pencil className="size-3.5" /> Edit</> : <><Eye className="size-3.5" /> Preview</>}</button>)}
                </div>

                <div className="grid grid-cols-[minmax(0,1fr)] gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,0.9fr)]">
                    <fieldset disabled={!editable} className={cn('min-w-0 space-y-4', tab === 'preview' && 'hidden lg:block')}>
                        <SectionCard title="Paper details">
                            <div className="grid gap-3 sm:grid-cols-3">
                                <FormField label="Class" htmlFor="qe_c"><NativeSelect id="qe_c" value={meta.class_id ?? ''} onChange={(e) => setMeta((m) => ({ ...m, class_id: e.target.value ? Number(e.target.value) : null }))}><option value="">—</option>{classes.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                                <FormField label="Subject" htmlFor="qe_s"><NativeSelect id="qe_s" value={meta.subject_id ?? ''} onChange={(e) => setMeta((m) => ({ ...m, subject_id: e.target.value ? Number(e.target.value) : null }))}><option value="">—</option>{subjects.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                                <FormField label="Exam" htmlFor="qe_e"><NativeSelect id="qe_e" value={meta.exam_id ?? ''} onChange={(e) => setMeta((m) => ({ ...m, exam_id: e.target.value ? Number(e.target.value) : null }))}><option value="">—</option>{exams.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}</NativeSelect></FormField>
                                <FormField label="Heading on paper" htmlFor="qe_h" className="sm:col-span-3"><Input id="qe_h" value={header.exam_title} onChange={(e) => setHeader((h) => ({ ...h, exam_title: e.target.value }))} placeholder="e.g. First Term Examination 2026" /></FormField>
                                <FormField label="Time allowed" htmlFor="qe_t"><Input id="qe_t" value={header.time_allowed} onChange={(e) => setHeader((h) => ({ ...h, time_allowed: e.target.value }))} placeholder="e.g. 2 hours" /></FormField>
                                <FormField label="Date" htmlFor="qe_d"><Input id="qe_d" value={header.date} onChange={(e) => setHeader((h) => ({ ...h, date: e.target.value }))} placeholder="e.g. 12 March 2027" /></FormField>
                                <div className="flex flex-col justify-end gap-2 text-small">
                                    <label className="flex items-center gap-2"><Switch checked={header.show_logo} onCheckedChange={(v) => setHeader((h) => ({ ...h, show_logo: v }))} /> School logo</label>
                                    <label className="flex items-center gap-2"><Switch checked={header.show_student_fields} onCheckedChange={(v) => setHeader((h) => ({ ...h, show_student_fields: v }))} /> Name / roll no. lines</label>
                                    <label className="flex items-center gap-2" title="Turn off when students write on a separate answer sheet"><Switch checked={header.show_answer_lines !== false} onCheckedChange={(v) => setHeader((h) => ({ ...h, show_answer_lines: v }))} /> Answer lines (turn off for a separate answer sheet)</label>
                                </div>
                                <div className="sm:col-span-3"><span className="mb-1.5 block text-small font-medium">Instructions</span><RichText label="Instructions" value={header.instructions} onChange={(v) => setHeader((h) => ({ ...h, instructions: v }))} placeholder="e.g. Attempt all questions. Write neatly." /></div>
                                <div className="sm:col-span-3"><span className="mb-1.5 block text-small font-medium">Instructions in Urdu <span className="font-normal text-muted-foreground">(optional)</span></span><UrduInput multiline label="Instructions in Urdu" value={header.instructions_ur} onChange={(v) => setHeader((h) => ({ ...h, instructions_ur: v }))} placeholder="تمام سوالات حل کریں۔" /></div>
                                <label className="flex items-center gap-2 text-small sm:col-span-3"><Switch checked={header.urdu_first} onCheckedChange={(v) => setHeader((h) => ({ ...h, urdu_first: v }))} /> Show Urdu text before English</label>
                            </div>
                        </SectionCard>

                        {sections.map((s, si) => (
                            <SectionCard key={s.id} title={<span className="flex items-center gap-2">{s.title || `Section ${si + 1}`}<span className="text-small font-normal text-muted-foreground">{s.questions.length} q · {s.questions.reduce((n, q) => n + (Number(q.marks) || 0), 0)} marks</span></span>}
                                actions={editable && <span className="flex">
                                    <Button size="icon" variant="ghost" aria-label="Move section up" disabled={si === 0} onClick={() => moveSection(si, -1)}><ArrowUp /></Button>
                                    <Button size="icon" variant="ghost" aria-label="Move section down" disabled={si === sections.length - 1} onClick={() => moveSection(si, 1)}><ArrowDown /></Button>
                                    <Button size="icon" variant="ghost" aria-label="Delete section" disabled={sections.length === 1} onClick={() => { if (!s.questions.length || window.confirm(`Delete ${s.title || 'this section'} and its ${s.questions.length} questions?`)) setSections((ss) => ss.filter((_, j) => j !== si)); }}><Trash2 /></Button>
                                </span>}>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <FormField label="Section title" htmlFor={`st_${s.id}`}><Input id={`st_${s.id}`} value={s.title} onChange={(e) => setSection(si, { title: e.target.value })} placeholder="e.g. Section A — Objective" /></FormField>
                                    <FormField label="Title in Urdu" htmlFor={`su_${s.id}`}><UrduInput label="Section title in Urdu" value={s.title_ur} onChange={(v) => setSection(si, { title_ur: v })} placeholder="حصہ اول" /></FormField>
                                    <FormField label="Attempt note" htmlFor={`sa_${s.id}`} className="sm:col-span-2"><Input id={`sa_${s.id}`} value={s.attempt ?? ''} onChange={(e) => setSection(si, { attempt: e.target.value })} placeholder="e.g. Attempt any 5 questions." /></FormField>
                                    <div className="sm:col-span-2"><span className="mb-1.5 block text-small font-medium">Section instructions</span><RichText label="Section instructions" minRows={1} value={s.instructions} onChange={(v) => setSection(si, { instructions: v })} placeholder="Optional" /></div>
                                    {s.instructions_ur !== '' || s.title_ur ? <div className="sm:col-span-2"><UrduInput multiline label="Section instructions in Urdu" value={s.instructions_ur} onChange={(v) => setSection(si, { instructions_ur: v })} /></div> : null}
                                </div>

                                <ol className="mt-4 space-y-3"
                                    onDragOver={(e) => { if (drag && s.questions.length === 0) e.preventDefault(); }}
                                    onDrop={(e) => { if (drag && s.questions.length === 0) { e.preventDefault(); moveQuestion(drag, { s: si, q: 0 }); setDrag(null); } }}>
                                    {s.questions.map((q, qi) => (
                                        <li key={q.id} className={cn('rounded-lg border bg-card p-3', drag?.s === si && drag.q === qi && 'opacity-50')}
                                            onDragOver={(e) => { if (drag) e.preventDefault(); }}
                                            onDrop={(e) => { e.preventDefault(); if (drag) { const after = e.clientY > e.currentTarget.getBoundingClientRect().top + e.currentTarget.offsetHeight / 2; const to = { s: si, q: qi + (after ? 1 : 0) }; if (drag.s === si && drag.q < to.q) to.q -= 1; moveQuestion(drag, to); setDrag(null); } }}>
                                            <div className="flex flex-wrap items-center gap-2">
                                                {editable && <span draggable onDragStart={() => setDrag({ s: si, q: qi })} onDragEnd={() => setDrag(null)} className="cursor-grab text-muted-foreground active:cursor-grabbing" title="Drag to reorder" aria-hidden><GripVertical className="size-4" /></span>}
                                                <span className="text-small font-semibold">Q{sections.slice(0, si).reduce((n, x) => n + x.questions.length, 0) + qi + 1}</span>
                                                <NativeSelect aria-label="Question type" className="h-8 w-40" value={q.type} onChange={(e) => { const t = e.target.value as QType; const fresh = newQuestion(t); setQuestion(si, qi, { type: t, options: (t === 'mcq' && q.options?.length && q.type === 'mcq') ? q.options : fresh.options, pairs: t === 'matching' ? (q.pairs ?? fresh.pairs) : undefined, lines: fresh.lines }); }}>{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</NativeSelect>
                                                <label className="flex items-center gap-1 text-small">Marks <Input aria-label="Marks" type="number" inputMode="decimal" min={0} max={999} step="0.5" className="h-8 w-20" value={q.marks} onChange={(e) => setQuestion(si, qi, { marks: e.target.value === '' ? 0 : Number(e.target.value) })} /></label>
                                                {q.bank_id ? <span className={cn('rounded px-1.5 py-0.5 text-xs', q.custom ? 'bg-amber-50 text-amber-700' : 'bg-primary/10 text-primary')} title={q.custom ? 'Taken from the bank and changed for this paper' : 'Taken from the question bank'}>{q.custom ? 'Changed' : 'From bank'}</span> : null}
                                                {editable && q.type in BANK_PAPER_TYPES && <span className="flex">
                                                    <Button size="sm" variant="outline" className="h-8" title="Put another question from the bank here" onClick={() => void quickSwap(si, qi)} disabled={swapping === q.id}>{swapping === q.id ? <Loader2 className="animate-spin" /> : <Shuffle />} Replace</Button>
                                                    <Button size="sm" variant="ghost" className="h-8" aria-label="Choose a question from the bank" title="Choose from the bank" onClick={() => setPicker({ mode: 'replace', si, qi, type: q.type })}><Library /> Choose</Button>
                                                    {can.save_to_bank && (!q.bank_id || q.custom) && <Button size="icon" variant="ghost" className="size-8" aria-label="Save to question bank" title="Save to our question bank" onClick={() => setSaving({ si, qi })}><BookmarkPlus /></Button>}
                                                </span>}
                                                {editable && <span className="ml-auto flex">
                                                    <Button size="icon" variant="ghost" className="size-8" aria-label="Move up" disabled={qi === 0 && si === 0} onClick={() => moveQuestion({ s: si, q: qi }, qi === 0 ? { s: si - 1, q: sections[si - 1].questions.length } : { s: si, q: qi - 1 })}><ArrowUp /></Button>
                                                    <Button size="icon" variant="ghost" className="size-8" aria-label="Move down" disabled={qi === s.questions.length - 1 && si === sections.length - 1} onClick={() => moveQuestion({ s: si, q: qi }, qi === s.questions.length - 1 ? { s: si + 1, q: 0 } : { s: si, q: qi + 1 })}><ArrowDown /></Button>
                                                    <Button size="icon" variant="ghost" className="size-8" aria-label="Duplicate question" onClick={() => duplicateQuestion(si, qi)}><Copy /></Button>
                                                    <Button size="icon" variant="ghost" className="size-8" aria-label="Delete question" onClick={() => removeQuestion(si, qi)}><Trash2 /></Button>
                                                </span>}
                                            </div>
                                            <div className="mt-2 space-y-2">
                                                <RichText label={`Question ${qi + 1} text`} value={q.text} onChange={(v) => setQuestion(si, qi, { text: v })} placeholder={q.type === 'fill_blank' ? 'Use ______ for the blank' : 'Type the question'} />
                                                <UrduInput multiline label={`Question ${qi + 1} in Urdu`} value={q.text_ur} onChange={(v) => setQuestion(si, qi, { text_ur: v })} placeholder="اردو میں سوال (اختیاری)" />
                                                {q.options && (
                                                    <div className="grid gap-2 sm:grid-cols-2">
                                                        {q.options.map((o, oi) => (
                                                            <div key={oi} className="flex items-center gap-1.5">
                                                                <button type="button" aria-pressed={q.answer_index === oi} aria-label={`(${letters[oi]}) is the correct answer`} title="Mark as the correct answer (for the answer key)"
                                                                    onClick={() => setQuestion(si, qi, { answer_index: q.answer_index === oi ? null : oi })}
                                                                    className={cn('flex size-6 shrink-0 items-center justify-center rounded-full border text-xs', q.answer_index === oi ? 'border-emerald-600 bg-emerald-600 text-white' : 'text-muted-foreground hover:border-emerald-600 hover:text-emerald-700')}>
                                                                    {q.answer_index === oi ? <Check className="size-3.5" /> : letters[oi]}
                                                                </button>
                                                                <Input aria-label={`Option ${letters[oi]}`} className="h-9" value={o.text} placeholder="Option" onChange={(e) => setQuestion(si, qi, { options: q.options!.map((x, k) => (k === oi ? { ...x, text: e.target.value } : x)) })} />
                                                                <Input dir="rtl" lang="ur" aria-label={`Option ${letters[oi]} in Urdu`} className="h-9 w-28 font-urdu" value={o.text_ur} placeholder="اردو" onChange={(e) => setQuestion(si, qi, { options: q.options!.map((x, k) => (k === oi ? { ...x, text_ur: e.target.value } : x)) })} />
                                                                {q.type === 'mcq' && q.options!.length > 2 && <Button size="icon" variant="ghost" className="size-8 shrink-0" aria-label="Remove option" onClick={() => setQuestion(si, qi, { options: q.options!.filter((_, k) => k !== oi), answer_index: q.answer_index == null || q.answer_index === oi ? null : q.answer_index > oi ? q.answer_index - 1 : q.answer_index })}><X /></Button>}
                                                            </div>
                                                        ))}
                                                        {q.type === 'mcq' && q.options.length < 6 && <Button size="sm" variant="ghost" className="justify-self-start" onClick={() => setQuestion(si, qi, { options: [...q.options!, { text: '', text_ur: '' }] })}><Plus /> Option</Button>}
                                                        <p className={cn('text-xs sm:col-span-2', q.answer_index == null ? 'text-amber-700' : 'text-muted-foreground')}>{q.answer_index == null ? 'Tap the letter of the correct answer for the answer key.' : `Correct answer: (${letters[q.answer_index]}). Not printed on the paper.`}</p>
                                                    </div>
                                                )}
                                                {!['mcq', 'true_false'].includes(q.type) && <AnswerBox value={q.answer ?? ''} type={q.type} onChange={(v) => setQuestion(si, qi, { answer: v })} />}
                                                {q.pairs && (
                                                    <div className="space-y-1.5">
                                                        <p className="text-xs text-muted-foreground">Type column B in a mixed-up order — it prints as you enter it.</p>
                                                        {q.pairs.map((p, pi) => (
                                                            <div key={pi} className="grid grid-cols-[1.25rem_1fr_1fr_2rem] items-center gap-1.5">
                                                                <span className="text-small text-muted-foreground">{pi + 1}.</span>
                                                                <Input aria-label={`Column A row ${pi + 1}`} className="h-9" value={p.left} placeholder="Column A" onChange={(e) => setQuestion(si, qi, { pairs: q.pairs!.map((x, k) => (k === pi ? { ...x, left: e.target.value } : x)) })} />
                                                                <Input aria-label={`Column B row ${pi + 1}`} className="h-9" value={p.right} placeholder="Column B" onChange={(e) => setQuestion(si, qi, { pairs: q.pairs!.map((x, k) => (k === pi ? { ...x, right: e.target.value } : x)) })} />
                                                                <Button size="icon" variant="ghost" className="size-8" aria-label="Remove row" disabled={q.pairs!.length <= 2} onClick={() => setQuestion(si, qi, { pairs: q.pairs!.filter((_, k) => k !== pi) })}><X /></Button>
                                                            </div>
                                                        ))}
                                                        {q.pairs.length < 12 && <Button size="sm" variant="ghost" onClick={() => setQuestion(si, qi, { pairs: [...q.pairs!, { left: '', right: '', left_ur: '', right_ur: '' }] })}><Plus /> Row</Button>}
                                                    </div>
                                                )}
                                                <div className="flex flex-wrap items-center gap-3 text-small">
                                                    {q.image && images[q.image] ? (
                                                        <span className="flex items-center gap-2"><img src={images[q.image]} alt="" className="h-14 rounded border object-contain" /><Button size="sm" variant="ghost" onClick={() => setQuestion(si, qi, { image: null })}><X /> Remove image</Button></span>
                                                    ) : editable && (
                                                        <label className="inline-flex cursor-pointer items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-muted-foreground hover:bg-muted">
                                                            {uploading === q.id ? <Loader2 className="size-3.5 animate-spin" /> : <ImagePlus className="size-3.5" />} Image
                                                            <input type="file" accept="image/png,image/jpeg,image/webp" className="sr-only" onChange={(e) => { void upload(si, qi, e.target.files?.[0], q.id); e.target.value = ''; }} />
                                                        </label>
                                                    )}
                                                    {header.show_answer_lines !== false && (<label className="flex items-center gap-1.5 text-muted-foreground">Answer lines <Input aria-label="Answer lines" type="number" min={0} max={30} className="h-8 w-16" value={q.lines} onChange={(e) => setQuestion(si, qi, { lines: Math.max(0, Math.min(30, Number(e.target.value) || 0)) })} /></label>)}
                                                </div>
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                                {editable && (
                                    <div className="mt-3 flex flex-wrap gap-1.5">
                                        <Button size="sm" onClick={() => setPicker({ mode: 'add', si, qi: -1, type: (s.questions[s.questions.length - 1]?.type ?? null) as QType | null })}><Library /> From bank</Button>
                                        {(Object.entries(types) as [QType, string][]).map(([k, v]) => <Button key={k} size="sm" variant="outline" onClick={() => addQuestion(si, k)}><Plus /> {v}</Button>)}
                                    </div>
                                )}
                            </SectionCard>
                        ))}
                        {editable && <Button variant="outline" onClick={addSection}><Plus /> Add section</Button>}
                        <div><Button variant="ghost" asChild><Link href={base}>Back to question papers</Link></Button></div>
                    </fieldset>

                    <div className={cn('min-w-0', tab === 'edit' && 'hidden lg:block')}>
                        <div className="lg:sticky lg:top-16 lg:max-h-[calc(100vh-5rem)] lg:overflow-y-auto">{preview}</div>
                    </div>
                </div>
            </div>
            <BankPicker open={!!picker} onClose={() => setPicker(null)} base={base} context={bank} onContext={setBank} bankSubjects={bankSubjects} levels={levels}
                mode={picker?.mode ?? 'add'} type={picker?.type && picker.type in BANK_PAPER_TYPES ? picker.type : null} exclude={bankIds}
                onPick={(items) => {
                    if (!picker) return;
                    if (picker.mode === 'replace') replaceWith(picker.si, picker.qi, items[0]);
                    else setSections((ss) => ss.map((s, j) => (j === picker.si ? { ...s, questions: [...s.questions, ...items.map((it) => fromBank(it.question))] } : s)));
                    setPicker(null);
                }} />
            {saving && <SaveToBankDialog question={sections[saving.si]?.questions[saving.qi] ?? null} onClose={() => setSaving(null)} base={base} context={bank} bankSubjects={bankSubjects} levels={levels}
                onSaved={(id) => { setSections((ss) => ss.map((s, j) => (j === saving.si ? { ...s, questions: s.questions.map((q, k) => (k === saving.qi ? { ...q, bank_id: id, custom: false } : q)) } : s))); setSaving(null); toast.success('Saved to your question bank.'); }} />}
        </>
    );
}

/** Answer / marking points for the answer key (never printed on the paper). Folded away until used. */
function AnswerBox({ value, type, onChange }: { value: string; type: QType; onChange: (v: string) => void }) {
    const [open, setOpen] = useState(value !== '');
    if (!open) {
        return <Button size="sm" variant="ghost" className="justify-self-start text-muted-foreground" onClick={() => setOpen(true)}><KeyRound /> Add answer for the answer key</Button>;
    }
    const hint = type === 'fill_blank' ? 'The word(s) for the blank' : type === 'matching' ? 'e.g. 1–c, 2–a, 3–b' : 'Model answer or marking points, e.g. 1 mark for definition, 1 mark for example';
    return (
        <label className="grid gap-1 text-small">
            <span className="flex items-center gap-1.5 font-medium"><KeyRound className="size-3.5 text-muted-foreground" /> Answer <span className="font-normal text-muted-foreground">(answer key only, not printed on the paper)</span></span>
            <Textarea className="min-h-14" value={value} placeholder={hint} onChange={(e) => onChange(e.target.value)} maxLength={3000} />
        </label>
    );
}
