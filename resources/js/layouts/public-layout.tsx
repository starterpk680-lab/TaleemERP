import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Logo } from '@/components/brand/logo';
import { ThemeToggle } from '@/components/shell/theme-toggle';
import { useFlashToast } from '@/hooks/use-flash-toast';

/** Layout for public forms (registration, quotation requests). */
export default function PublicLayout({ children }: { children: ReactNode }) {
    useFlashToast();
    return (
        <div className="relative min-h-dvh overflow-x-clip bg-background">
            <div className="pointer-events-none absolute inset-x-0 top-0 h-[28rem] bg-[radial-gradient(50rem_22rem_at_80%_-10%,color-mix(in_oklab,var(--primary)_16%,transparent),transparent_70%)]" aria-hidden />
            <header className="relative mx-auto flex h-16 max-w-6xl items-center justify-between px-5 sm:px-8">
                <Link href="/">
                    <Logo />
                </Link>
                <div className="flex items-center gap-1">
                    <Link href="/login" className="rounded-lg px-3 py-2 text-small font-medium text-muted-foreground hover:text-foreground">
                        Sign in
                    </Link>
                    <ThemeToggle />
                </div>
            </header>
            <main className="relative mx-auto max-w-6xl px-5 pt-6 pb-16 sm:px-8 lg:pt-10">{children}</main>
        </div>
    );
}
