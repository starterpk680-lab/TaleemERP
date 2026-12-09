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
