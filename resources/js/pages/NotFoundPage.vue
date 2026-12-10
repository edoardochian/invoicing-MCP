<template>
    <div class="flex flex-col items-center gap-3 py-24 text-center">
        <p class="text-sm font-semibold text-brand-600 dark:text-brand-400">404</p>
        <h1 class="text-2xl font-bold tracking-tight">Pagina non trovata</h1>
        <p class="text-sm text-gray-500 dark:text-gray-400">L'indirizzo che hai aperto non esiste.</p>
        <RouterLink :to="{ name: 'invoices.index' }" class="btn-primary mt-3">Torna alle fatture</RouterLink>
    </div>
</template>
