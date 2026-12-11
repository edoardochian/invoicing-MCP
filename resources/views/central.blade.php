<!DOCTYPE html>
<html lang="it">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Fatturazione</title>

        @vite(['resources/css/app.css'])
    </head>
    <body class="grid min-h-screen place-items-center bg-gray-50 px-6 font-sans text-gray-900 antialiased dark:bg-gray-950 dark:text-gray-100">
        <main class="max-w-md text-center">
            <h1 class="text-2xl font-bold tracking-tight">Fatturazione</h1>
            <p class="mt-3 text-sm text-gray-600 dark:text-gray-400">
                Ogni azienda ha il suo indirizzo, ad esempio <span class="font-medium text-gray-900 dark:text-gray-100">nomeazienda.{{ request()->getHost() }}</span>.
                Accedi da lì con le credenziali che ti ha dato il tuo amministratore.
            </p>
        </main>
    </body>
</html>
