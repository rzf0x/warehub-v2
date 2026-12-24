export function taskJsonHeaders(): Record<string, string> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (typeof document !== 'undefined') {
        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
        if (token) {
            headers['X-CSRF-TOKEN'] = token;
        }
    }

    return headers;
}

/**
 * Lightweight JSON request helper for Team To-Do endpoints (no Inertia page reload).
 */
export async function taskRequest<T = any>(
    url: string,
    method: 'GET' | 'POST' | 'PATCH' | 'DELETE' = 'GET',
    body?: unknown
): Promise<T> {
    const res = await fetch(url, {
        method,
        headers: taskJsonHeaders(),
        credentials: 'same-origin',
        body: body !== undefined ? JSON.stringify(body) : undefined,
    });

    if (!res.ok) {
        throw new Error(`HTTP ${res.status}`);
    }

    return (await res.json()) as T;
}
