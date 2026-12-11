<!DOCTYPE html>
<html lang="it">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Fatturazione</title>

        {{--
            Applica il tema prima che la pagina venga disegnata, per evitare il "lampo" bianco.
            Deve restare allineato con resources/js/stores/theme.js.
            Il nonce serve alla Content-Security-Policy (vedi App\Http\Middleware\SecurityHeaders).
        --}}
        <script nonce="{{ Vite::cspNonce() }}">
            (() => {
                const preference = localStorage.getItem('invoicing.theme');
                const isDark = preference === 'dark' || (preference !== 'light' && window.matchMedia('(prefers-color-scheme: dark)').matches);
                document.documentElement.classList.toggle('dark', isDark);
            })();
        </script>

        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="h-full bg-gray-50 font-sans text-gray-900 antialiased dark:bg-gray-950 dark:text-gray-100">
        {{-- Vue monta qui l'intera applicazione: Laravel non disegna altro. --}}
        <div id="app"></div>
    </body>
</html>
