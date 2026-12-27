import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, ChevronRight, Loader2, School } from 'lucide-react';
import { useState } from 'react';

type Choice = { slug: string; name: string; city: string | null; logo_url: string | null; role_label: string };

/** "Which school?": the login and password are right in several schools. */
export default function ChooseSchool({ schools }: { schools: Choice[] }) {
    const [opening, setOpening] = useState<string | null>(null);
    const error = usePage().props.errors?.school;

    const choose = (slug: string) => {
        if (opening) return;
        setOpening(slug);
        router.post('/login/school', { school: slug }, { onFinish: () => setOpening(null) });
    };

    return (
        <>
            <Head title="Which school?" />
            <div className="mb-7 space-y-2">
                <h1 className="text-h2 font-heading">Which school?</h1>
                <p className="text-muted-foreground">You have an account in more than one. Choose where to go now.</p>
                <p dir="rtl" lang="ur" className="font-urdu text-sm text-muted-foreground">آپ کس اسکول میں جانا چاہتے ہیں؟</p>
            </div>

            {error && <p role="alert" className="mb-4 text-small text-destructive">{error}</p>}

            <ul className="grid gap-3">
                {schools.map((s) => (
                    <li key={s.slug}>
                        <button
                            type="button"
                            onClick={() => choose(s.slug)}
                            disabled={opening !== null}
                            className="flex w-full items-center gap-3 rounded-xl border bg-card p-4 text-left transition-colors hover:border-primary/50 hover:bg-muted/40 focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/25 focus-visible:outline-none disabled:opacity-60"
                        >
                            {s.logo_url ? (
                                <img src={s.logo_url} alt="" className="size-11 shrink-0 rounded-lg border bg-white object-contain p-1" />
                            ) : (
                                <span className="flex size-11 shrink-0 items-center justify-center rounded-lg bg-primary/10 text-primary"><School className="size-5" /></span>
                            )}
                            <span className="min-w-0 flex-1">
                                <span className="block font-medium break-words">{s.name}</span>
                                <span className="block text-small text-muted-foreground">{[s.role_label, s.city].filter(Boolean).join(' · ')}</span>
                            </span>
                            {opening === s.slug ? <Loader2 className="size-5 shrink-0 animate-spin text-primary" /> : <ChevronRight className="size-5 shrink-0 text-muted-foreground" />}
                        </button>
                    </li>
                ))}
            </ul>

            <Link href="/login" className="mt-6 inline-flex items-center gap-1.5 text-small font-medium text-muted-foreground hover:text-foreground">
                <ArrowLeft className="size-4" /> Use another login
            </Link>
        </>
    );
}
