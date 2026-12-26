import { Check, Minus, Plus, X } from 'lucide-react';
import { cn } from '@/lib/utils';

export type MatrixPerm = { name: string; action: string; label: string };
export type Matrix = { key: string; name: string; groups: { resource: string; label: string; permissions: MatrixPerm[] }[] }[];

const ACTIONS = ['view', 'create', 'edit', 'delete'] as const;
const ACTION_LABEL: Record<string, string> = { view: 'View', create: 'Create', edit: 'Edit', delete: 'Delete' };

type Cell = { perm: MatrixPerm; on: boolean; state?: 'role' | 'grant' | 'deny' | 'none'; locked?: boolean };

/**
 * Grid of permissions by module and resource.
 * - role mode: plain on/off per permission.
 * - user mode: shows what the roles give, and lets you add (grant) or remove (deny) individually.
 */
export function PermissionGrid({ matrix, cell, onToggle, readOnly = false }: { matrix: Matrix; cell: (perm: MatrixPerm) => Cell; onToggle: (perm: MatrixPerm) => void; readOnly?: boolean }) {
    return (
        <div className="space-y-5">
            {matrix.map((m) => {
                const crud = m.groups.filter((g) => g.permissions.every((p) => ACTIONS.includes(p.action as never)));
                const other = m.groups.filter((g) => !crud.includes(g));
                return (
                    <section key={m.key} className="surface-card overflow-hidden">
                        <h3 className="border-b bg-muted/40 px-4 py-2.5 font-heading font-semibold">{m.name}</h3>
                        {crud.length > 0 && (
                            <div className="overflow-x-auto">
                                <table className="w-full text-small">
                                    <thead><tr className="text-muted-foreground"><th className="px-4 py-2 text-left font-medium">Area</th>{ACTIONS.map((a) => <th key={a} className="w-20 px-2 py-2 font-medium">{ACTION_LABEL[a]}</th>)}</tr></thead>
                                    <tbody className="divide-y">
                                        {crud.map((g) => (
                                            <tr key={g.resource}>
                                                <td className="px-4 py-2">{g.label}</td>
                                                {ACTIONS.map((a) => {
                                                    const perm = g.permissions.find((p) => p.action === a);
                                                    return <td key={a} className="px-2 py-1.5 text-center">{perm ? <Toggle c={cell(perm)} onClick={() => onToggle(perm)} readOnly={readOnly} /> : <span className="text-muted-foreground/40">—</span>}</td>;
                                                })}
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {other.length > 0 && (
                            <ul className={cn('grid gap-x-6 sm:grid-cols-2', crud.length > 0 && 'border-t')}>
                                {other.flatMap((g) => g.permissions).map((perm) => (
                                    <li key={perm.name} className="flex items-center justify-between gap-3 border-b px-4 py-2 text-small last:border-b-0 sm:[&:nth-last-child(2):nth-child(odd)]:border-b-0">
                                        <span>{perm.label}</span>
                                        <Toggle c={cell(perm)} onClick={() => onToggle(perm)} readOnly={readOnly} />
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                );
            })}
        </div>
    );
}

function Toggle({ c, onClick, readOnly }: { c: Cell; onClick: () => void; readOnly: boolean }) {
    const state = c.state ?? (c.on ? 'grant' : 'none');
    const title = { role: 'From role — click to remove for this person', grant: c.state ? 'Added for this person — click to block' : 'Allowed', deny: 'Blocked for this person — click to reset', none: 'Not allowed — click to add' }[state];
    return (
        <button
            type="button"
            onClick={onClick}
            disabled={readOnly || c.locked}
            title={c.locked ? 'You can only give permissions you have yourself' : title}
            aria-label={`${c.perm.label}: ${title}`}
            aria-pressed={c.on}
            className={cn(
                'inline-flex size-7 items-center justify-center rounded-md border transition-colors disabled:cursor-not-allowed disabled:opacity-40',
                state === 'role' && 'border-primary/30 bg-primary/15 text-primary',
                state === 'grant' && 'border-primary bg-primary text-primary-foreground',
                state === 'deny' && 'border-destructive/40 bg-destructive/10 text-destructive',
                state === 'none' && 'bg-card text-transparent hover:border-primary/50 hover:text-muted-foreground',
            )}
        >
            {state === 'role' ? <Check className="size-4" /> : state === 'grant' ? (c.state ? <Plus className="size-4" /> : <Check className="size-4" />) : state === 'deny' ? <X className="size-4" /> : <Minus className="size-3.5" />}
        </button>
    );
}
