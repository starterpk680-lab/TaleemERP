import * as AlertDialog from '@radix-ui/react-alert-dialog';
import { AlertTriangle, Info } from 'lucide-react';
import { createContext, useCallback, useContext, useRef, useState, type ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';

export type ConfirmOptions = {
    title: string;
    description?: ReactNode;
    confirmText?: string;
    cancelText?: string;
    tone?: 'default' | 'danger';
    /** Require the user to type this text before confirming (irreversible actions). */
    typeToConfirm?: string;
    /** Ask for a reason (at least 5 letters) before confirming; read it with useAskReason(). */
    askReason?: string;
};

type ConfirmFn = (options: ConfirmOptions) => Promise<boolean>;
type ReasonFn = (options: ConfirmOptions & { askReason: string }) => Promise<string | null>;

const ConfirmContext = createContext<{ confirm: ConfirmFn; reason: ReasonFn } | null>(null);

/**
 * Promise-based confirmation dialogs — never window.confirm().
 *   const confirm = useConfirm();
 *   if (await confirm({ title: 'Delete branch?', tone: 'danger' })) { ... }
 */
export function ConfirmProvider({ children }: { children: ReactNode }) {
    const [options, setOptions] = useState<ConfirmOptions | null>(null);
    const [typed, setTyped] = useState('');
    const resolver = useRef<((value: boolean) => void) | null>(null);

    const confirm = useCallback<ConfirmFn>((opts) => {
        setTyped('');
        setOptions(opts);
        return new Promise<boolean>((resolve) => {
            resolver.current = resolve;
        });
    }, []);

    const askReason = useCallback<ReasonFn>(async (opts) => ((await confirm(opts)) ? typedRef.current.trim() : null), [confirm]);
    const typedRef = useRef('');
    typedRef.current = typed;

    const close = (value: boolean) => {
        resolver.current?.(value);
        resolver.current = null;
        setOptions(null);
    };

    const danger = options?.tone === 'danger';
    const blocked = (!!options?.typeToConfirm && typed.trim() !== options.typeToConfirm) || (!!options?.askReason && typed.trim().length < 5);

    return (
        <ConfirmContext.Provider value={{ confirm, reason: askReason }}>
            {children}
            <AlertDialog.Root open={options !== null} onOpenChange={(open) => !open && close(false)}>
                <AlertDialog.Portal>
                    <AlertDialog.Overlay className="fixed inset-0 z-[60] bg-slate-950/45 backdrop-blur-[2px] data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:fade-out-0 data-[state=open]:fade-in-0" />
                    <AlertDialog.Content className="fixed inset-x-0 bottom-0 z-[60] grid gap-4 rounded-t-2xl border bg-card p-6 shadow-2xl duration-200 data-[state=open]:animate-in data-[state=closed]:animate-out data-[state=closed]:slide-out-to-bottom data-[state=open]:slide-in-from-bottom sm:inset-x-auto sm:bottom-auto sm:top-1/2 sm:left-1/2 sm:w-full sm:max-w-md sm:-translate-x-1/2 sm:-translate-y-1/2 sm:rounded-2xl sm:data-[state=open]:zoom-in-95 sm:data-[state=closed]:zoom-out-95 sm:data-[state=open]:slide-in-from-bottom-0 sm:data-[state=closed]:slide-out-to-bottom-0">
                        <div className="flex gap-4">
                            <div className={cn('flex size-10 shrink-0 items-center justify-center rounded-full', danger ? 'bg-destructive/10 text-destructive' : 'bg-primary/10 text-primary')}>
                                {danger ? <AlertTriangle className="size-5" /> : <Info className="size-5" />}
                            </div>
                            <div className="grid gap-1.5">
                                <AlertDialog.Title className="font-heading text-lg font-semibold">{options?.title}</AlertDialog.Title>
                                {options?.description && (
                                    <AlertDialog.Description asChild>
                                        <div className="text-small text-muted-foreground">{options.description}</div>
                                    </AlertDialog.Description>
                                )}
                            </div>
                        </div>
                        {options?.typeToConfirm && (
                            <div className="grid gap-2">
                                <label className="text-small text-muted-foreground" htmlFor="confirm-type">
                                    Type <span className="font-semibold text-foreground">{options.typeToConfirm}</span> to confirm
                                </label>
                                <Input id="confirm-type" value={typed} onChange={(e) => setTyped(e.target.value)} autoComplete="off" autoFocus />
                            </div>
                        )}
                        {options?.askReason && (
                            <div className="grid gap-2">
                                <label className="text-small text-muted-foreground" htmlFor="confirm-reason">{options.askReason}</label>
                                <Input id="confirm-reason" value={typed} onChange={(e) => setTyped(e.target.value)} autoComplete="off" autoFocus placeholder="At least 5 letters; kept in the audit log" />
                            </div>
                        )}
                        <div className="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            <AlertDialog.Cancel asChild>
                                <Button variant="outline">{options?.cancelText ?? 'Cancel'}</Button>
                            </AlertDialog.Cancel>
                            <Button variant={danger ? 'destructive' : 'default'} disabled={blocked} onClick={() => close(true)}>
                                {options?.confirmText ?? 'Confirm'}
                            </Button>
                        </div>
                    </AlertDialog.Content>
                </AlertDialog.Portal>
            </AlertDialog.Root>
        </ConfirmContext.Provider>
    );
}

export function useConfirm(): ConfirmFn {
    const ctx = useContext(ConfirmContext);
    if (!ctx) throw new Error('useConfirm must be used inside <ConfirmProvider>');
    return ctx.confirm;
}

/** Asks for a reason (locked records): resolves to the text, or null if cancelled. */
export function useAskReason(): ReasonFn {
    const ctx = useContext(ConfirmContext);
    if (!ctx) throw new Error('useAskReason must be used inside <ConfirmProvider>');
    return ctx.reason;
}
