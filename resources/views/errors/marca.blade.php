{{--
    Plantilla de las páginas de error (DEF-28).

    Es HTML autónomo: estilos en línea, marca en SVG en línea y fuentes del sistema. No usa Vite, la base de datos,
    la caché ni la sesión, así que también se muestra cuando esos servicios fallan (la página 500 depende de eso).
    El tema sigue la cookie `appearance` (no cifrada) o, si no existe, la preferencia del sistema.
--}}
@php
    try {
        $tema = request()->cookie('appearance');
    } catch (\Throwable) {
        $tema = null;
    }
    $tema = in_array($tema, ['light', 'dark'], true) ? $tema : null;
@endphp
<!DOCTYPE html>
<html lang="es" @if ($tema) class="{{ $tema }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') - {{ config('app.name', 'El Castor') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <style>
        :root {
            --fondo: #f7f6f3; --texto: #2b2927; --tenue: #5e5a55; --tarjeta: #ffffff; --borde: #e2dfda;
            --primario: #9a4c1e; --sobre-primario: #ffffff; color-scheme: light;
        }
        @media (prefers-color-scheme: dark) {
            :root:not(.light) {
                --fondo: #1c1a18; --texto: #efece8; --tenue: #b4aea6; --tarjeta: #24221f; --borde: #3a3733;
                --primario: #e8a33d; --sobre-primario: #22201e; color-scheme: dark;
            }
        }
        :root.dark {
            --fondo: #1c1a18; --texto: #efece8; --tenue: #b4aea6; --tarjeta: #24221f; --borde: #3a3733;
            --primario: #e8a33d; --sobre-primario: #22201e; color-scheme: dark;
        }
        * { box-sizing: border-box; }
        html, body { margin: 0; }
        body {
            min-height: 100vh; background: var(--fondo); color: var(--texto);
            font: 16px/1.6 'IBM Plex Sans', system-ui, -apple-system, 'Segoe UI', sans-serif;
            display: flex; align-items: center; justify-content: center; padding: 32px 16px;
        }
        main { width: 100%; max-width: 34rem; }
        .marca {
            display: inline-flex; align-items: center; gap: 10px; margin-bottom: 20px; color: var(--texto);
            text-decoration: none; font: 700 17px/1.2 'IBM Plex Sans Condensed', 'Arial Narrow', sans-serif;
            text-transform: uppercase; letter-spacing: 0.06em;
        }
        .baldosa {
            display: inline-flex; width: 36px; height: 36px; border-radius: 8px; align-items: center;
            justify-content: center; background: #2a2826; color: #e8a33d;
        }
        .tarjeta { background: var(--tarjeta); border: 1px solid var(--borde); border-radius: 14px; padding: 28px 24px; }
        .codigo { margin: 0 0 6px; color: var(--tenue); font-size: 14px; }
        h1 { margin: 0 0 10px; font: 700 clamp(24px, 6vw, 30px)/1.2 'IBM Plex Sans Condensed', 'Arial Narrow', sans-serif; }
        .mensaje { margin: 0 0 22px; color: var(--tenue); }
        .acciones { display: flex; flex-wrap: wrap; gap: 10px; }
        .boton {
            display: inline-flex; align-items: center; justify-content: center; min-height: 44px; padding: 10px 16px;
            border-radius: 8px; border: 1px solid var(--borde); color: var(--texto); background: transparent;
            font-weight: 600; font-size: 15px; text-decoration: none;
        }
        .boton.primario { background: var(--primario); border-color: var(--primario); color: var(--sobre-primario); }
        .boton:hover { text-decoration: underline; text-underline-offset: 3px; }
        a:focus-visible { outline: 3px solid var(--primario); outline-offset: 3px; }
        @media (max-width: 420px) { .boton { flex: 1 1 100%; } .tarjeta { padding: 24px 18px; } }
    </style>
</head>
<body>
    <main>
        <a class="marca" href="/">
            <span class="baldosa" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="currentColor" focusable="false">
                    <rect x="8.5" y="4.5" width="7" height="3.2" rx="0.8"/><rect x="5" y="10.4" width="14" height="3.2" rx="0.8"/>
                    <rect x="1.5" y="16.3" width="21" height="3.2" rx="0.8"/>
                </svg>
            </span>
            {{ config('app.name', 'El Castor') }}
        </a>
        <section class="tarjeta" aria-labelledby="titulo-error">
            <p class="codigo">Error @yield('code')</p>
            <h1 id="titulo-error">@yield('heading')</h1>
            <p class="mensaje">@yield('message')</p>
            <nav class="acciones" aria-label="Cómo continuar">
                @yield('actions')
            </nav>
        </section>
    </main>
</body>
</html>
