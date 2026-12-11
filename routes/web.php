<?php

use Illuminate\Support\Facades\Route;

/*
 * Rotte del dominio centrale (es. localhost). Qui non c'è nessun tenant attivo:
 * per ora solo una pagina che rimanda al dominio della propria azienda.
 * Niente middleware "web": la pagina è statica e non serve una sessione.
 */
Route::view('/', 'central');
