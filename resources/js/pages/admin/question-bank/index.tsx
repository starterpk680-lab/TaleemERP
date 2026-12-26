import { Head, router, useForm } from '@inertiajs/react';
import { CheckCircle2, Inbox, Pencil, Plus, X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { EmptyState } from '@/components/empty-state';
import { FormField } from '@/components/form/form-field';
import { PageHeader } from '@/components/page-header';
import { QuestionBank, QuestionForm, type BankProps, type Question } from '@/components/question-bank/question-bank';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useBreadcrumbs } from '@/lib/page-meta';
import { adminUrl } from '@/lib/urls';

type Request = Question & {
    school: string | null;
    check: { same: { id: number; text: string } | null; similar: { id: number; text: string; score: number }[] };
};
type Props = BankProps & { tab: 'bank' | 'requests' | 'chapters'; requests: Request[]; requestCount: number };

/** The shared question bank every school can use, and school questions waiting to join it. */
export default function AdminQuestionBank(props: Props) {
    useBreadcrumbs([{ title: 'Platform' }, { title: 'Question bank' }]);
    const base = adminUrl('question-bank');
    const [tab, setTab] = useState(props.tab);
    const [subject, setSubject] = useState(false);
    const [fixing, setFixing] = useState<Request | null>(null);
    const form = useForm({ name: '', name_ur: '' });
    const addSubject = (e: FormEvent) => { e.preventDefault(); form.post(`${base}/subjects`, { preserveScroll: true, onSuccess: () => { form.reset(); setSubject(false); } }); };
    const decide = (q: Request, decision: 'approve' | 'reject') => router.post(`${base}/requests/${q.id}`, { decision }, { preserveScroll: true });

    return (
        <>
            <Head title="Question bank" />
            <div className="space-y-6">
                <PageHeader title="Shared question bank" description="Questions here are available to every school. Every new question a school adds comes to you under “From schools”: add it as it is, correct it first, or decline. Schools are not shown any review status."
                    actions={<Button variant="outline" onClick={() => setSubject(true)}><Plus /> Subject</Button>} />
                <Tabs value={tab} onValueChange={(v) => setTab(v as Props['tab'])}>
                    <TabsList>
                        <TabsTrigger value="bank">Questions</TabsTrigger>
                        <TabsTrigger value="requests">From schools {props.requestCount > 0 && <Badge className="ml-1.5">{props.requestCount}</Badge>}</TabsTrigger>
                    </TabsList>
                    <TabsContent value="bank" className="mt-4"><QuestionBank base={base} props={props} mode="platform" /></TabsContent>
                    <TabsContent value="requests" className="mt-4">
                        {props.requests.length === 0 ? (
                            <EmptyState icon={Inbox} title="Nothing waiting" description="Questions schools send for the shared bank appear here for your review." />
                        ) : (
                            <ul className="divide-y overflow-hidden rounded-lg border bg-card">
                                {props.requests.map((q) => (
                                    <li key={q.id} className="space-y-2 px-4 py-3">
                                        <p className="text-small text-muted-foreground">{q.school ?? 'A school'} · {q.subject} · {q.level_label}{q.chapter ? ` · ${q.chapter}` : ''} · {q.type_label} · {q.marks} marks{q.by ? ` · by ${q.by}` : ''}</p>
                                        {q.text && <div dangerouslySetInnerHTML={{ __html: q.text }} />}
                                        {q.text_ur && <div dir="rtl" className="font-urdu text-lg leading-loose">{q.text_ur}</div>}
                                        {q.options && <ol className="grid gap-x-6 text-small sm:grid-cols-2">{q.options.map((o, k) => <li key={k} className={q.answer_index === k ? 'font-semibold text-success' : ''}>({String.fromCharCode(97 + k)}) {o.text}</li>)}</ol>}
                                        {q.check.same && <p className="rounded-md bg-destructive/5 p-2 text-small text-destructive">Already in the shared bank: “{q.check.same.text}”</p>}
                                        {!q.check.same && q.check.similar.length > 0 && <p className="rounded-md bg-warning/5 p-2 text-small">Very similar to: “{q.check.similar[0].text}” ({q.check.similar[0].score}% alike)</p>}
                                        <div className="flex gap-2">
                                            <Button size="sm" disabled={!!q.check.same} onClick={() => decide(q, 'approve')}><CheckCircle2 /> Add to shared bank</Button>
                                            <Button size="sm" variant="outline" disabled={!!q.check.same} onClick={() => setFixing(q)}><Pencil /> Edit, then add</Button>
                                            <Button size="sm" variant="outline" onClick={() => decide(q, 'reject')}><X /> Decline</Button>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </TabsContent>
                </Tabs>
            </div>
            {fixing && (
                <QuestionForm base={base} props={props} start={fixing} onClose={() => setFixing(null)}
                    submitTo={`${base}/requests/${fixing.id}?decision=approve&edited=1`} submitLabel="Add to shared bank" />
            )}
            <Dialog open={subject} onOpenChange={setSubject}>
                <DialogContent>
                    <form onSubmit={addSubject} noValidate className="space-y-4">
                        <DialogHeader><DialogTitle>Add a subject</DialogTitle><DialogDescription>Subjects are shared by every school's bank.</DialogDescription></DialogHeader>
                        <FormField label="Name" htmlFor="sb_n" error={form.errors.name} required><Input id="sb_n" autoFocus value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} placeholder="e.g. Home Economics" /></FormField>
                        <FormField label="Name in Urdu" htmlFor="sb_u" error={form.errors.name_ur}><Input id="sb_u" dir="rtl" className="font-urdu" value={form.data.name_ur} onChange={(e) => form.setData('name_ur', e.target.value)} /></FormField>
                        <DialogFooter><Button type="button" variant="outline" onClick={() => setSubject(false)}>Cancel</Button><Button type="submit" loading={form.processing}>Add subject</Button></DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}
