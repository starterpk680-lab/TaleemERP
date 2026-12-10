/**
 * One encouraging line per day for the dashboard banner. The same line shows
 * all day for everyone (chosen by the date in Pakistan) and changes at midnight.
 * Words between *stars* are shown in the elegant italic accent.
 */
const LINES = [
    'A little more room for *every child* to grow.',
    'Small steps, taken *every day*, build great schools.',
    'Every register you fill is a *story* of someone growing.',
    'Teach today what *tomorrow* will thank you for.',
    'Good schools are built *one kind word* at a time.',
    'Clear records, *calm minds*, better classrooms.',
    'Behind every bright student is a *patient* teacher.',
    'Today is a fresh page. *Write it well.*',
    'Progress is quiet. *Keep going.*',
    'The best lessons are the ones that *stay*.',
    'Less paperwork, *more teaching*.',
    'Every question a child asks is a *door opening*.',
    'Consistency beats intensity — *show up again*.',
    'A school runs on care, and *you* bring it.',
    'Great futures start in *ordinary* classrooms.',
    'Celebrate the small wins. *They add up.*',
    'Learning never stops — *not for students, not for us*.',
    'Be the reason someone *loves* coming to school.',
    'Organised today, *relaxed* tomorrow.',
    'Patience is a teaching skill *worth practising*.',
    'Every name on the roll is *a whole world*.',
    'Do the next right thing, *then the next*.',
    'Hard work is invisible until it *blooms*.',
    'Kindness is the lesson *everyone* remembers.',
    'A tidy system leaves time for *what matters*.',
    'Encourage effort, and *results* will follow.',
    'Plant ideas today; *shade* comes later.',
    'Every parent trusts you with *their world*.',
    'Curiosity is the *spark*. Keep it lit.',
    'Big change, *small daily habits*.',
    'Listening is half of *good teaching*.',
    'Your work today shapes a *better Pakistan*.',
    'Mistakes are proof that *someone is trying*.',
    'Make it simple, make it clear, *make it happen*.',
    'Steady hands build *strong schools*.',
    'Bright minds need *bright mornings* — welcome them.',
    'A good day at school starts with *a warm hello*.',
    'Measure progress, not perfection — *grow a little*.',
    'Every finished task is *time given back*.',
    'The future is sitting *in your classrooms*.',
    'Help one child today; *that is enough*.',
    'Reading opens doors that *no key can*.',
    'Discipline is remembering *what you want most*.',
    'Teamwork turns a building into *a school*.',
    'Notice the quiet student — *they have ideas too*.',
    'Success is the sum of *small efforts*, repeated.',
    'Light a lamp of learning; *it lights others*.',
    'Today’s effort is tomorrow’s *confidence*.',
    'Respect is taught best *by example*.',
    'Good questions matter more than *quick answers*.',
    'Stay curious, stay kind, *stay steady*.',
    'Every attendance mark says *someone showed up* — honour it.',
    'Dream big for your students — *they will rise*.',
    'One clear plan beats *a hundred worries*.',
    'Education is a gift that *keeps giving*.',
    'Fresh week, fresh energy — *let us begin*.',
    'Where there is care, there is *growth*.',
    'Teach with heart, lead with *patience*.',
    'Your school, *your rhythm* — keep it flowing.',
    'Every report card is a *step forward*.',
];

/** Day number in Pakistan time, so the line changes at local midnight. */
function dayIndex(now = new Date()): number {
    const ymd = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Karachi', year: 'numeric', month: '2-digit', day: '2-digit' }).format(now);
    return Math.floor(Date.parse(`${ymd}T00:00:00Z`) / 86_400_000);
}

export type LinePart = { text: string; accent: boolean };

/** Today's line, split into plain and accented parts. */
export function dailyLine(now = new Date()): LinePart[] {
    const line = LINES[dayIndex(now) % LINES.length];
    return line
        .split(/(\*[^*]+\*)/)
        .filter(Boolean)
        .map((part) => (part.startsWith('*') ? { text: part.slice(1, -1), accent: true } : { text: part, accent: false }));
}
