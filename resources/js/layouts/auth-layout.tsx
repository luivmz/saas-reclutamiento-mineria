import { usePage } from '@inertiajs/react';
import AuthLayoutTemplate from '@/layouts/auth/auth-simple-layout';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const { flujoMinero, name } = usePage().props;

    return (
        <AuthLayoutTemplate
            title={title}
            description={description}
            mining={flujoMinero}
            name={name}
        >
            {children}
        </AuthLayoutTemplate>
    );
}
