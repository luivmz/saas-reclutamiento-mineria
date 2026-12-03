import type { Auth } from '@/types/auth';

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
            notifications: { unread: number };
            sidebarOpen: boolean;
            /** Fase 2B: versión minera de El Castor (el servidor la impone). */
            flujoMinero: boolean;
            [key: string]: unknown;
        };
    }
}
