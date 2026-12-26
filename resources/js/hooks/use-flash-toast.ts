import { usePage } from '@inertiajs/react';
import { useEffect } from 'react';
import { toast } from 'sonner';

/** Error keys that describe the whole action (not one form field); shown as toasts. */
const GENERAL_ERRORS = ['session', 'class', 'section', 'subject', 'period', 'employee', 'user', 'role', 'staff', 'page', 'font', 'payment', 'guardian', 'student', 'students', 'action', 'head', 'invoice', 'receipt', 'lines', 'scholarship', 'expense', 'installments', 'scope'];

/** Shows server flash messages (session('toast')) and action-level errors as toasts. */
export function useFlashToast(): void {
    const { flash, errors } = usePage().props;

    useEffect(() => {
        const t = flash?.toast;
        if (!t) return;
        const fn = { success: toast.success, error: toast.error, warning: toast.warning, info: toast.info }[t.type] ?? toast;
        fn(t.message);
    }, [flash]);

    useEffect(() => {
        GENERAL_ERRORS.forEach((key) => errors?.[key] && toast.error(errors[key]));
    }, [errors]);
}
