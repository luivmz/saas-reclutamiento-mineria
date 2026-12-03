import type { SVGAttributes } from 'react';

/**
 * Marca de El Castor.
 *
 * Las banquetas escalonadas de un tajo, vistas de perfil: tres bancos que se
 * ensanchan hacia la base. Formas llanas y rectas para que se lea igual a 16 px
 * que en la portada (`public/favicon.svg` repite este dibujo).
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            {...props}
            viewBox="0 0 24 24"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            focusable="false"
        >
            <rect x="8.5" y="4.5" width="7" height="3.2" rx="0.8" />
            <rect x="5" y="10.4" width="14" height="3.2" rx="0.8" />
            <rect x="1.5" y="16.3" width="21" height="3.2" rx="0.8" />
        </svg>
    );
}
