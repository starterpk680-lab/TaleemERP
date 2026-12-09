import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';

/** Shows server flash messages (session('toast')) as toasts. */
export function useFlashToast(): void {
    const flash = usePage().props.flash;

    useEffect(() => {
        const t = flash?.toast;
        if (!t) return;
        const fn = { success: toast.success, error: toast.error, warning: toast.warning, info: toast.info }[t.type] ?? toast;
        fn(t.message);
    }, [flash]);
}
