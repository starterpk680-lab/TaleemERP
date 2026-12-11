import { ArrowLeft, Eye, Lock, MessagesSquare, Plus, Search, Send } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { HttpError, sendJson } from '@/lib/http';
import { cn } from '@/lib/utils';

type Person = { id: number; name: string | null };
export type Thread = { id: number; student: Person; parent: Person; teacher: Person; with: string | null; last_message_at: string | null; last_preview: string | null; unread: number; can_send: boolean; mine: boolean };
type Msg = { id: number; sender_id: number; mine: boolean; body: string; at: string };
type Contact = { student: { id: number; name: string; class: string | null }; people: { user_id: number; name: string; role: string }[] };

export type ChatProps = { base: string; me: number; role: 'parent' | 'teacher' | 'monitor'; canMonitor: boolean; canStart: boolean; schoolCanRead: boolean; open: number | null };

async function getJson<T>(url: string): Promise<T> {
    const res = await fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    if (!res.ok) {
        let message = res.status === 403 ? 'You are not allowed to see this.' : 'Could not load. Check your connection.';
        try { message = (await res.json()).message ?? message; } catch { /* not JSON */ }
        throw new HttpError(message, res.status);
    }
    return res.json() as Promise<T>;
}

const time = (iso: string | null) => {
    if (!iso) return '';
    const d = new Date(iso);
    const today = new Date().toDateString() === d.toDateString();
    return today ? d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' }) : d.toLocaleDateString([], { day: 'numeric', month: 'short' });
};

/** Parent ↔ teacher chat: list on the left, conversation on the right (one at a time on phones). Checks for new messages every few seconds. */
export function ChatView({ base, me, role, canMonitor, canStart, schoolCanRead, open }: ChatProps) {
    const [all, setAll] = useState(false);
    const [q, setQ] = useState('');
    const [threads, setThreads] = useState<Thread[] | null>(null);
    const [current, setCurrent] = useState<number | null>(open);
    const [error, setError] = useState<string | null>(null);
    const [picking, setPicking] = useState(false);

    const loadThreads = useCallback(async () => {
        try {
            const r = await getJson<{ data: Thread[] }>(`${base}/threads?${new URLSearchParams({ ...(all ? { all: '1' } : {}), ...(q ? { q } : {}) })}`);
            setThreads(r.data);
            setError(null);
        } catch (e) {
            setError((e as Error).message);
        }
    }, [base, all, q]);

    useEffect(() => {
        const t = setTimeout(loadThreads, q ? 300 : 0);
        const every = setInterval(() => document.visibilityState === 'visible' && loadThreads(), 20000);
        return () => { clearTimeout(t); clearInterval(every); };
    }, [loadThreads, q]);

    const selected = threads?.find((t) => t.id === current) ?? null;

    return (
        <div className="space-y-3">
            {schoolCanRead && <p className="flex items-center gap-1.5 text-xs text-muted-foreground"><Eye className="size-3.5" /> The school’s owner and principal can read these chats.</p>}
            <div className="grid h-[calc(100dvh-14rem)] min-h-[28rem] overflow-hidden rounded-xl border bg-card md:grid-cols-[20rem_1fr]">
                <aside className={cn('flex min-h-0 flex-col border-r', current !== null && 'hidden md:flex')}>
                    <div className="space-y-2 border-b p-3">
                        <div className="flex gap-2">
                            <div className="relative flex-1"><Search className="pointer-events-none absolute top-2.5 left-2.5 size-4 text-muted-foreground" /><Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search" className="pl-8" aria-label="Search chats" /></div>
                            {canStart && <Button size="icon" onClick={() => setPicking(true)} aria-label="New message"><Plus /></Button>}
                        </div>
                        {canMonitor && (
                            <div className="grid grid-cols-2 gap-1 rounded-lg bg-muted p-1 text-small">
                                {[[false, role === 'monitor' ? 'Mine' : 'My chats'], [true, 'All chats']].map(([v, l]) => (
                                    <button key={String(v)} type="button" onClick={() => setAll(v as boolean)} className={cn('rounded-md px-2 py-1', all === v && 'bg-card font-medium shadow-xs')}>{l as string}</button>
                                ))}
                            </div>
                        )}
                    </div>
                    <ul className="min-h-0 flex-1 overflow-y-auto">
                        {error && <li className="p-3 text-small text-destructive">{error}</li>}
                        {threads?.length === 0 && <li className="p-6"><EmptyState icon={MessagesSquare} title="No chats yet" description={canStart ? (role === 'parent' ? 'Tap + to message your child’s teacher.' : 'Tap + to message a parent of your class.') : 'Chats appear here when someone writes to you.'} /></li>}
                        {threads?.map((t) => (
                            <li key={t.id}>
                                <button type="button" onClick={() => setCurrent(t.id)} className={cn('flex w-full items-start gap-3 border-b px-3 py-2.5 text-left hover:bg-muted/60', current === t.id && 'bg-primary/5')}>
                                    <div className="min-w-0 flex-1">
                                        <p className="flex items-baseline justify-between gap-2"><span className="truncate font-medium">{t.with ?? `${t.parent.name} ↔ ${t.teacher.name}`}</span><span className="shrink-0 text-xs text-muted-foreground">{time(t.last_message_at)}</span></p>
                                        <p className="truncate text-xs text-muted-foreground">About {t.student.name}</p>
                                        <p dir="auto" className="truncate text-small text-muted-foreground">{t.last_preview}</p>
                                    </div>
                                    {t.unread > 0 && <span className="mt-1 rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground">{t.unread}</span>}
                                </button>
                            </li>
                        ))}
                    </ul>
                </aside>
                <section className={cn('flex min-h-0 flex-col', current === null && 'hidden md:flex')}>
                    {current === null ? (
                        <div className="m-auto p-6"><EmptyState icon={MessagesSquare} title="Choose a chat" /></div>
                    ) : (
                        <Conversation key={current} base={base} me={me} id={current} fallback={selected} onBack={() => setCurrent(null)} onChange={loadThreads} />
                    )}
                </section>
            </div>
            {picking && <NewChat base={base} role={role} onClose={() => setPicking(false)} onOpen={(t) => { setPicking(false); setCurrent(t.id); loadThreads(); }} />}
        </div>
    );
}

function Conversation({ base, me, id, fallback, onBack, onChange }: { base: string; me: number; id: number; fallback: Thread | null; onBack: () => void; onChange: () => void }) {
    const [thread, setThread] = useState<Thread | null>(fallback);
    const [msgs, setMsgs] = useState<Msg[]>([]);
    const [older, setOlder] = useState(false);
    const [text, setText] = useState('');
    const [sending, setSending] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const end = useRef<HTMLDivElement>(null);
    const last = msgs.length ? msgs[msgs.length - 1].id : 0;

    useEffect(() => {
        getJson<{ thread: Thread; messages: Msg[]; has_older: boolean }>(`${base}/threads/${id}`)
            .then((r) => { setThread(r.thread); setMsgs(r.messages); setOlder(r.has_older); onChange(); })
            .catch((e) => setError((e as Error).message));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [base, id]);

    // New messages every 5 seconds while this chat is open and the tab is visible.
    useEffect(() => {
        const every = setInterval(async () => {
            if (document.visibilityState !== 'visible') return;
            try {
                const r = await getJson<{ messages: Msg[] }>(`${base}/threads/${id}?after=${last}`);
                if (r.messages.length) setMsgs((m) => [...m, ...r.messages.filter((x) => !m.some((y) => y.id === x.id))]);
            } catch { /* try again next time */ }
        }, 5000);
        return () => clearInterval(every);
    }, [base, id, last]);

    useEffect(() => { end.current?.scrollIntoView({ block: 'end' }); }, [last]);

    const loadOlder = async () => {
        const r = await getJson<{ messages: Msg[]; has_older: boolean }>(`${base}/threads/${id}?before=${msgs[0]?.id ?? 0}`);
        setMsgs((m) => [...r.messages, ...m]);
        setOlder(r.has_older);
    };

    const send = async () => {
        const body = text.trim();
        if (!body || sending) return;
        setSending(true);
        setError(null);
        try {
            const r = await sendJson<{ message: Msg }>(`${base}/threads/${id}/messages`, 'POST', { body });
            setMsgs((m) => [...m, r.message]);
            setText('');
            onChange();
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setSending(false);
        }
    };

    return (
        <>
            <header className="flex items-center gap-2 border-b p-3">
                <Button size="icon" variant="ghost" className="md:hidden" onClick={onBack} aria-label="Back to chats"><ArrowLeft /></Button>
                <div className="min-w-0">
                    <p className="truncate font-semibold">{thread?.with ?? (thread ? `${thread.parent.name} ↔ ${thread.teacher.name}` : '…')}</p>
                    {thread && <p className="truncate text-xs text-muted-foreground">About {thread.student.name}{!thread.mine && ' · reading only'}</p>}
                </div>
            </header>
            <div className="min-h-0 flex-1 space-y-2 overflow-y-auto bg-muted/30 p-3">
                {older && <div className="text-center"><Button size="sm" variant="ghost" onClick={loadOlder}>Show earlier messages</Button></div>}
                {msgs.map((m) => {
                    const mine = m.sender_id === me;
                    const who = !thread?.mine && thread ? (m.sender_id === thread.parent.id ? thread.parent.name : thread.teacher.name) : null;
                    return (
                        <div key={m.id} className={cn('flex', mine ? 'justify-end' : 'justify-start')}>
                            <div className={cn('max-w-[80%] rounded-2xl px-3 py-2 shadow-xs', mine ? 'rounded-br-sm bg-primary text-primary-foreground' : 'rounded-bl-sm bg-card')}>
                                {who && <p className="text-xs font-medium opacity-70">{who}</p>}
                                <p dir="auto" className="text-small break-words whitespace-pre-line">{m.body}</p>
                                <p className={cn('mt-0.5 text-right text-[0.7rem]', mine ? 'text-primary-foreground/70' : 'text-muted-foreground')}>{time(m.at)}</p>
                            </div>
                        </div>
                    );
                })}
                <div ref={end} />
            </div>
            {error && <p className="px-3 pt-2 text-small text-destructive">{error}</p>}
            {thread?.can_send ? (
                <form onSubmit={(e) => { e.preventDefault(); send(); }} className="flex items-end gap-2 border-t p-3">
                    <Textarea dir="auto" value={text} onChange={(e) => setText(e.target.value.slice(0, 2000))} onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); send(); } }} placeholder="Write a message" className="max-h-32 min-h-10 flex-1 resize-none" rows={1} aria-label="Message" />
                    <Button type="submit" size="icon" loading={sending} disabled={!text.trim()} aria-label="Send"><Send /></Button>
                </form>
            ) : thread ? (
                <p className="flex items-center gap-1.5 border-t p-3 text-small text-muted-foreground"><Lock className="size-4" />{thread.mine ? 'This chat is closed: the teacher no longer teaches this child.' : 'You can read this chat but not write in it.'}</p>
            ) : null}
        </>
    );
}

function NewChat({ base, role, onClose, onOpen }: { base: string; role: ChatProps['role']; onClose: () => void; onOpen: (t: Thread) => void }) {
    const [q, setQ] = useState('');
    const [rows, setRows] = useState<Contact[] | null>(null);
    const [error, setError] = useState<string | null>(null);
    useEffect(() => {
        const t = setTimeout(() => getJson<{ data: Contact[] }>(`${base}/contacts${q ? `?q=${encodeURIComponent(q)}` : ''}`).then((r) => setRows(r.data)).catch((e) => setError((e as Error).message)), q ? 300 : 0);
        return () => clearTimeout(t);
    }, [base, q]);
    const start = async (student: number, user: number) => {
        try {
            const r = await sendJson<{ thread: Thread }>(`${base}/threads`, 'POST', { student_id: student, user_id: user });
            onOpen(r.thread);
        } catch (e) {
            setError((e as Error).message);
        }
    };
    return (
        <Dialog open onOpenChange={(v) => !v && onClose()}>
            <DialogContent className="max-h-[85dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>New message</DialogTitle>
                    <DialogDescription>{role === 'parent' ? 'Choose your child’s teacher.' : 'Find a student of your classes, then choose the parent.'}</DialogDescription>
                </DialogHeader>
                {role !== 'parent' && <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Student name" aria-label="Student name" />}
                {error && <p className="text-small text-destructive">{error}</p>}
                {rows?.length === 0 && <p className="text-small text-muted-foreground">{role === 'parent' ? 'No teachers are linked to your child’s class yet.' : 'No students found, or their parents do not have a login yet.'}</p>}
                <ul className="space-y-3">
                    {rows?.map((c) => (
                        <li key={c.student.id} className="rounded-lg border p-3">
                            <p className="font-medium">{c.student.name}</p>
                            {c.student.class && <p className="text-xs text-muted-foreground">{c.student.class}</p>}
                            <div className="mt-2 flex flex-wrap gap-2">
                                {c.people.length === 0 && <span className="text-xs text-muted-foreground">No teachers linked yet.</span>}
                                {c.people.map((p) => <Button key={p.user_id} size="sm" variant="outline" onClick={() => start(c.student.id, p.user_id)}>{p.name} <span className="text-muted-foreground">· {p.role}</span></Button>)}
                            </div>
                        </li>
                    ))}
                </ul>
            </DialogContent>
        </Dialog>
    );
}
