import { cn } from '@/lib/utils';

/**
 * Ilustración de la portada de El Castor: las banquetas de un tajo abierto,
 * un volquete cargado en la rampa y un castillete al fondo.
 *
 * Es un dibujo propio en SVG (sin imágenes externas ni licencias de terceros):
 * pesa unos pocos KB, escala sin perder nitidez y no carga nada de la red. Es
 * decorativo: no lleva información, se oculta a la tecnología asistiva y no
 * recibe eventos. Sus colores son fijos porque siempre va sobre la banda
 * grafito (`.castor-band`), igual en tema claro y oscuro.
 */
export function MineIllustration({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 600 380"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            focusable="false"
            className={cn('pointer-events-none select-none', className)}
            data-cy="mine-illustration"
        >
            {/* Banquetas del fondo. */}
            <polygon
                points="0,300 0,214 70,214 70,176 150,176 150,138 240,138 240,104 330,104 330,138 420,138 420,170 500,170 500,204 600,204 600,300"
                fill="oklch(0.31 0.009 65)"
            />
            <g
                fill="none"
                stroke="oklch(0.42 0.01 70)"
                strokeWidth="2"
                strokeLinecap="round"
            >
                <path d="M70 176h80M150 138h90M330 138h90M420 170h80" />
            </g>

            {/* Castillete: dos patas, travesaño y la polea en ámbar. */}
            <g
                stroke="oklch(0.6 0.012 70)"
                strokeWidth="4"
                strokeLinecap="round"
                fill="none"
            >
                <path d="M448 170 472 92M512 170 488 92M456 140h48M460 118h40" />
            </g>
            <circle
                cx="480"
                cy="86"
                r="13"
                fill="none"
                stroke="oklch(0.79 0.15 72)"
                strokeWidth="4"
            />
            <circle cx="480" cy="86" r="3" fill="oklch(0.79 0.15 72)" />

            {/* Banquetas del frente, más oscuras. */}
            <polygon
                points="0,380 0,292 92,292 92,258 196,258 196,228 312,228 312,252 416,252 416,282 600,282 600,380"
                fill="oklch(0.255 0.008 65)"
            />
            <path
                d="M92 258h104M196 228h116M312 252h104"
                stroke="oklch(0.36 0.01 70)"
                strokeWidth="2"
                fill="none"
            />
            {/* Bermas de seguridad en la rampa: señalización ámbar. */}
            <path
                d="M200 228h108"
                stroke="oklch(0.79 0.15 72)"
                strokeWidth="2"
                strokeDasharray="10 8"
                fill="none"
            />

            {/* Volquete sobre la banqueta central. */}
            <g transform="translate(206 152)">
                <polygon
                    points="10,8 30,0 52,6 66,4 70,14 8,16"
                    fill="oklch(0.47 0.02 60)"
                />
                <polygon
                    points="0,14 74,10 80,48 6,48"
                    fill="oklch(0.79 0.15 72)"
                />
                <path
                    d="M10 22 72 19M12 34 74 31"
                    stroke="oklch(0.66 0.14 66)"
                    strokeWidth="2"
                />
                <rect
                    x="82"
                    y="22"
                    width="24"
                    height="26"
                    rx="2"
                    fill="oklch(0.69 0.14 66)"
                />
                <rect
                    x="88"
                    y="27"
                    width="13"
                    height="9"
                    rx="1"
                    fill="oklch(0.3 0.01 65)"
                />
                <rect
                    x="2"
                    y="48"
                    width="106"
                    height="9"
                    rx="2"
                    fill="oklch(0.19 0.006 65)"
                />
                <circle cx="24" cy="62" r="14" fill="oklch(0.16 0.005 65)" />
                <circle cx="88" cy="62" r="14" fill="oklch(0.16 0.005 65)" />
                <circle cx="24" cy="62" r="5" fill="oklch(0.52 0.012 70)" />
                <circle cx="88" cy="62" r="5" fill="oklch(0.52 0.012 70)" />
            </g>
        </svg>
    );
}
