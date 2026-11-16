import type { Auth } from '@/types/auth';
import type { CompanySummary } from '@/types/company';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            company: CompanySummary | null;
            companies: CompanySummary[];
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
