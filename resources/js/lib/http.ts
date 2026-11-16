/**
 * Peticiones JSON para búsquedas puntuales (combobox, consulta DNI/RUC) que
 * no cambian de página. Usan la sesión y el token CSRF de Laravel; los
 * formularios normales van por Inertia.
 */

export class HttpError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly errors: Record<string, string[]> = {},
    ) {
        super(message);
    }

    firstError(): string {
        const first = Object.values(this.errors)[0]?.[0];

        return first ?? this.message;
    }
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function request<T>(url: string, init: RequestInit): Promise<T> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        ...init,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(init.body ? { 'Content-Type': 'application/json' } : {}),
        },
    });

    const body = (await response.json().catch(() => ({}))) as {
        message?: string;
        errors?: Record<string, string[]>;
    };

    if (!response.ok) {
        throw new HttpError(
            body.message ?? 'No se pudo completar la consulta.',
            response.status,
            body.errors ?? {},
        );
    }

    return body as T;
}

export function getJson<T>(url: string, signal?: AbortSignal): Promise<T> {
    return request<T>(url, { method: 'GET', signal });
}

export function postJson<T>(url: string, data: unknown): Promise<T> {
    return request<T>(url, { method: 'POST', body: JSON.stringify(data) });
}
