<?php

use Illuminate\Support\Facades\Route;

/*
 * Single Page Application: ogni URL non-API restituisce la stessa pagina,
 * poi è Vue Router (nel browser) a decidere quale schermata mostrare.
 */
Route::view('/{any?}', 'app')
    ->where('any', '^(?!api|up).*$')
    ->name('spa');
