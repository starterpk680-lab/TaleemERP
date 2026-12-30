/** Small fetch helpers for the few calls that are not Inertia visits (file uploads). */
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export class HttpError extends Error {
    constructor(
        message: string,
        public status: number,
    ) {
        super(message);
    }
}

/** POST a file as multipart form data and return the JSON response. */
export async function uploadFile<T = { uuid: string; url: string }>(url: string, file: File, field = 'file'): Promise<T> {
    const body = new FormData();
    body.append(field, file);
    const res = await fetch(url, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!res.ok) {
        let message = res.status === 413 ? 'The file is too large.' : 'Upload failed. Please try again.';
        try {
            const json = await res.json();
            message = (Object.values(json.errors ?? {})[0] as string[] | undefined)?.[0] ?? json.message ?? message;
        } catch {
            /* not JSON */
        }
        throw new HttpError(message, res.status);
    }
    return res.json() as Promise<T>;
}

/** Send JSON (autosave endpoints). Throws HttpError with the first validation message. */
export async function sendJson<T = unknown>(url: string, method: 'POST' | 'PUT' | 'DELETE', data: unknown): Promise<T> {
    const res = await fetch(url, {
        method,
        body: JSON.stringify(data),
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!res.ok) {
        let message = res.status === 419 ? 'Your session expired. Reload the page and sign in again.' : res.status === 403 ? 'You are not allowed to do this.' : 'Could not save. Check your connection and try again.';
        let errors: Record<string, string[]> = {};
        try {
            const json = await res.json();
            errors = json.errors ?? {};
            message = (Object.values(errors)[0] as string[] | undefined)?.[0] ?? json.message ?? message;
        } catch {
            /* not JSON */
        }
        throw Object.assign(new HttpError(message, res.status), { errors });
    }
    return res.json() as Promise<T>;
}

/** POST a form (files and fields) and return the JSON response. Throws HttpError with the first validation message. */
export async function postForm<T = unknown>(url: string, body: FormData): Promise<T> {
    const res = await fetch(url, {
        method: 'POST',
        body,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken(), 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!res.ok) {
        let message = res.status === 413 ? 'The file is too large.' : res.status === 419 ? 'Your session expired. Reload the page and sign in again.' : 'Something went wrong. Please try again.';
        try {
            const json = await res.json();
            message = (Object.values(json.errors ?? {})[0] as string[] | undefined)?.[0] ?? json.message ?? message;
        } catch {
            /* not JSON */
        }
        throw new HttpError(message, res.status);
    }
    return res.json() as Promise<T>;
}

/** GET JSON. Throws HttpError with the server's message. */
export async function getJson<T = unknown>(url: string, params: Record<string, string | number | null | undefined> = {}): Promise<T> {
    const qs = new URLSearchParams();
    Object.entries(params).forEach(([k, v]) => { if (v !== null && v !== undefined && v !== '') qs.set(k, String(v)); });
    const res = await fetch(qs.toString() ? `${url}?${qs}` : url, { credentials: 'same-origin', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
    if (!res.ok) {
        let message = res.status === 403 ? 'You are not allowed to do this.' : 'Could not load. Check your connection and try again.';
        try {
            const json = await res.json();
            message = (Object.values(json.errors ?? {})[0] as string[] | undefined)?.[0] ?? json.message ?? message;
        } catch {
            /* not JSON */
        }
        throw new HttpError(message, res.status);
    }
    return res.json() as Promise<T>;
}
