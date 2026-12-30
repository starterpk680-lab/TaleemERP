import { Phone } from 'lucide-react';
import { ChildAvatar, PortalPage, type PortalProps } from '@/components/portal/portal-page';
import { formatDate, humanize } from '@/lib/format';

type Props = PortalProps & {
    profile: { name: string; admission_no: string; class: string | null; section: string | null; roll_no: number | null; date_of_birth: string | null; gender: string | null; father_name: string | null; admission_date: string | null; blood_group: string | null; address: string | null; photo: string | null; status: string; guardians: { name: string; relation: string | null; phone: string | null; primary: boolean }[] };
    school: { name: string; phone: string | null; address: string | null };
};

export default function PortalProfile({ portal, profile, school }: Props) {
    const rows: [string, string | null | undefined][] = [
        ['Admission no.', profile.admission_no], ['Class', [profile.class, profile.section].filter(Boolean).join(' – ') || null], ['Roll no.', profile.roll_no ? String(profile.roll_no) : null],
        ['Date of birth', profile.date_of_birth ? formatDate(profile.date_of_birth) : null], ['Gender', profile.gender ? humanize(profile.gender) : null], ["Father's name", profile.father_name],
        ['Admitted on', profile.admission_date ? formatDate(profile.admission_date) : null], ['Blood group', profile.blood_group], ['Address', profile.address],
    ];
    return (
        <PortalPage title="Profile" description="To correct anything here, contact the school office.">
            <div className="flex items-center gap-4 rounded-xl border bg-card p-4">
                {portal.child && <ChildAvatar child={portal.child} className="size-16 text-lg" />}
                <div><p className="text-lg font-semibold">{profile.name}</p><p className="text-small text-muted-foreground">{school.name}</p></div>
            </div>
            <dl className="divide-y rounded-xl border bg-card">{rows.filter(([, v]) => v).map(([k, v]) => <div key={k} className="flex justify-between gap-4 px-4 py-2.5 text-small"><dt className="text-muted-foreground">{k}</dt><dd className="text-right font-medium">{v}</dd></div>)}</dl>
            <section className="rounded-xl border bg-card p-4">
                <h2 className="mb-2 font-semibold">Parents / guardians</h2>
                <ul className="divide-y">{profile.guardians.map((g) => <li key={g.name} className="flex justify-between gap-2 py-2 text-small"><span>{g.name} <span className="text-muted-foreground">· {humanize(g.relation ?? 'guardian')}{g.primary ? ' · main contact' : ''}</span></span><span className="tabular-nums text-muted-foreground">{g.phone}</span></li>)}</ul>
            </section>
            {school.phone && <a href={`tel:${school.phone.replace(/-/g, '')}`} className="flex items-center gap-2 rounded-xl border bg-card p-4 text-small"><Phone className="size-4 text-primary" /> School office: <b>{school.phone}</b>{school.address && <span className="text-muted-foreground">· {school.address}</span>}</a>}
        </PortalPage>
    );
}
