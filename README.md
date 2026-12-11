# Fatturazione MCP

Gestionale di fatturazione elettronica italiana (FatturaPA / SDI) costruito con Laravel, sviluppato passo passo come percorso di apprendimento sull'architettura software.

## Stack

| Componente | Versione |
|---|---|
| PHP | 8.4 (nel container) |
| Laravel | 13 |
| MySQL | 8.4 |
| Redis | alpine |
| Web server | Nginx |
| Multi-tenancy | `stancl/tenancy` 3.x (installato, non ancora configurato) |
| Dev tooling | Laravel Boost, Pint, PHPUnit |

## Avvio in locale

Tutto gira in Docker: PHP e Composer **non** servono sul Mac.

```sh
cp .env.example .env                              # configurazione già pronta per Docker
docker compose up -d                              # avvia app, nginx, db, redis
docker compose exec app composer install          # dipendenze PHP
docker compose exec app php artisan key:generate  # genera APP_KEY
docker compose exec app php artisan migrate --seed  # crea le tabelle e l'utente di prova
docker compose exec app npm install               # dipendenze frontend
docker compose exec app npm run build             # compila Vue + Tailwind in public/build
```

Apri http://localhost e accedi con `test@example.com` / `password`.

### Sviluppo del frontend

`npm run build` va rilanciato a ogni modifica. Per lavorare sul frontend conviene il dev server di Vite, che aggiorna il browser da solo a ogni salvataggio (hot reload):

```sh
docker compose exec app npm run dev               # lascialo aperto mentre lavori
```

> Quando il dev server è attivo esiste il file `public/hot`: Laravel carica gli asset da Vite (porta 5173) invece che da `public/build`. Fermando il dev server il file sparisce.

I tool MCP di Laravel Boost (`.mcp.json`) girano anch'essi nel container: i container devono essere avviati.

L'app risponde su http://localhost.

### Configurazione `.env`

Dentro Docker i servizi si raggiungono con il **nome del servizio**, non con `127.0.0.1`:

```env
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=secret
```

> La password di root di MySQL viene fissata **solo alla prima creazione** del volume `db_data`. Se la cambi nel `.env` dopo, MySQL continua a usare quella vecchia: o rimetti quella originale, o ricrei il volume con `docker compose down -v` (cancella i dati!).

## Migration: come funzionano

Le migration sono file PHP in `database/migrations/` che descrivono la struttura del database. Non sono dump SQL e non sono Eloquent: usano lo **Schema Builder** (`Schema::create`, `$table->string(...)`).

- `up()` applica la modifica, `down()` la annulla.
- Il prefisso con data e ora nel nome del file stabilisce l'**ordine di esecuzione**. Le tabelle referenziate da una foreign key devono venire prima.
- Laravel registra le migration già eseguite nella tabella `migrations`, quindi `migrate` esegue solo quelle nuove.
- **Una migration già eseguita non si modifica**: per cambiare una tabella si crea una nuova migration.

```sh
docker compose exec app php artisan make:migration create_xxx_table  # nuovo file
docker compose exec app php artisan migrate            # esegue le nuove
docker compose exec app php artisan migrate:status     # cosa è stato eseguito
docker compose exec app php artisan migrate:rollback   # annulla l'ultimo batch
docker compose exec app php artisan migrate:fresh      # cancella tutto e ricrea (solo in locale!)
```

## Database

### Schema attuale

```
customers 1 ──── N invoices 1 ──── N invoice_details
                      │
                      └──── 1 ──── N invoice_statuses N ──── 1 users (changed_by)
```

### `customers`: anagrafica clienti (CessionarioCommittente)

| Colonna | Tipo | Note |
|---|---|---|
| `id` | bigint | PK |
| `company_name` | string(80), null | Denominazione, per le aziende |
| `first_name` / `last_name` | string(60), null | Nome e Cognome, per le persone fisiche (in alternativa a `company_name`) |
| `vat_country` | char(2) | IdPaese della partita IVA. Default `IT` |
| `vat_number` | string(28), null | IdCodice: 11 cifre per l'Italia |
| `tax_code` | string(16), null | CodiceFiscale. Serve almeno uno tra `vat_number` e `tax_code` |
| `sdi_code` | string(7), null | CodiceDestinatario (`0000000` per PEC o privati) |
| `pec` | string(255), null | PECDestinatario |
| `address` / `street_number` | string(60) / string(8), null | Indirizzo e NumeroCivico |
| `postal_code` | string(5) | CAP |
| `city` | string(60) | Comune |
| `province` | char(2), null | Obbligatoria per i clienti italiani |
| `country` | char(2) | Nazione. Default `IT` |
| `created_at` / `updated_at` | timestamp | |

Vincolo: `UNIQUE(vat_country, vat_number)`. Indice su `tax_code` per la ricerca.

### `invoices`: testata della fattura

| Colonna | Tipo | Note |
|---|---|---|
| `id` | bigint | PK |
| `customer_id` | FK → `customers`, null | `ON DELETE RESTRICT`. Obbligatorio per salvare una bozza ed emetterla; null solo per le fatture create prima dei clienti |
| `document_type` | string(4) | TipoDocumento SDI: `TD01` fattura, `TD04` nota di credito, `TD05` nota di debito… Default `TD01` |
| `fiscal_year` | smallint, null | Assegnato all'emissione |
| `number` | string(20), null | Numero progressivo, assegnato all'emissione |
| `issue_date` | date, null | Data documento |
| `due_date` | date, null | Scadenza pagamento |
| `currency` | char(3) | Default `EUR` |
| `taxable_amount` | decimal(15,2) | Imponibile |
| `vat_amount` | decimal(15,2) | IVA |
| `total_amount` | decimal(15,2) | Totale documento |
| `status` | string(30) | Stato corrente, indicizzato. Default `draft` |
| `sdi_identifier` | string(50), null | IdentificativoSdI restituito dopo l'invio |
| `sdi_filename` | string(50), null | Nome del file XML inviato |
| `notes` | text, null | |
| `created_at` / `updated_at` | timestamp | |

Vincolo: `UNIQUE(fiscal_year, number)`, per non avere due fatture con lo stesso numero nello stesso anno.

### `invoice_details`: righe della fattura (DettaglioLinee)

| Colonna | Tipo | Note |
|---|---|---|
| `id` | bigint | PK |
| `invoice_id` | FK → `invoices` | `ON DELETE CASCADE` |
| `line_number` | smallint | NumeroLinea |
| `description` | text | |
| `quantity` | decimal(15,4) | Default 1 |
| `unit_of_measure` | string(10), null | |
| `unit_price` | decimal(15,4) | |
| `discount_percentage` | decimal(5,2), null | |
| `total_price` | decimal(15,2) | |
| `vat_rate` | decimal(5,2) | AliquotaIVA |
| `vat_nature` | string(4), null | Natura `N1`…`N7`, obbligatoria con IVA a 0 |
| `created_at` / `updated_at` | timestamp | |

Vincolo: `UNIQUE(invoice_id, line_number)`.

### `invoice_statuses`: storico dei cambi di stato

Log a sola aggiunta: ogni riga è una transizione e non viene mai modificata.

| Colonna | Tipo | Note |
|---|---|---|
| `id` | bigint | PK |
| `invoice_id` | FK → `invoices` | `ON DELETE CASCADE` |
| `from_status` | string(30), null | Null per il primo stato |
| `to_status` | string(30) | |
| `reason` | text, null | Motivo del cambio |
| `changed_by` | FK → `users`, null | Null se il cambio è automatico (notifica SDI, job). `ON DELETE SET NULL` |
| `created_at` | timestamp | Solo creazione: un log non si aggiorna |

Indice: `(invoice_id, created_at)` per leggere velocemente lo storico di una fattura.

### Stati previsti

`draft`, `pending_approval`, `approved`, `issued`, `sent`, `viewed`, `partially_paid`, `paid`, `overdue`, `disputed`, `credited`, `cancelled`, `uncollectible`

## Scelte architetturali

1. **Importi in `decimal`, mai `float`.** I float sono approssimati e generano errori di arrotondamento, inaccettabili sugli importi.
2. **Lo stato è salvato in due posti (denormalizzazione voluta).** `invoices.status` serve alle query veloci ("tutte le fatture scadute"), `invoice_statuses` serve all'audit ("chi l'ha approvata e quando"). Il costo è che le due cose vanno aggiornate sempre insieme, nella stessa transazione.
3. **Stato come `string`, non `ENUM` di MySQL.** Con un ENUM, aggiungere uno stato richiederebbe una migration. L'elenco dei valori validi vivrà in un Enum PHP, insieme alla logica delle transizioni.
4. **Numero e anno nullable.** In Italia la numerazione progressiva si assegna al momento dell'emissione, non quando si crea la bozza.
5. **Nessun soft delete sulle fatture.** Una fattura emessa non si cancella: si annulla con una nota di credito (`TD04`).
6. **Clienti sì, fornitori no (per ora).** Nelle fatture attive il fornitore (CedentePrestatore) è l'azienda che emette: i suoi dati staranno nel tenant, non in una tabella `suppliers`. Quella servirà solo per le fatture passive ricevute dallo SDI.
7. **Un cliente con fatture non si elimina.** Lo nega la `CustomerPolicy` e, come rete di sicurezza, la foreign key con `restrictOnDelete`.

## Diario dei lavori

### Step 1: setup database e tabelle fatture

- Configurato `.env` per Docker (`DB_HOST=db`, password allineata al volume MySQL esistente).
- Installato **Laravel Boost** (dev) per le linee guida e i tool MCP dell'agente.
- Create le migration `invoices`, `invoice_details`, `invoice_statuses` ed eseguite sul database locale.

### Step 2: model Eloquent

- Creati i model `Invoice`, `InvoiceDetail`, `InvoiceStatus` con `php artisan make:model -f`: annotazioni `@property`, `#[Fillable]`, cast e relazioni.
- Relazioni: `$invoice->details` (ordinate per `line_number`), `$invoice->statusHistory` (dalla più vecchia), `$detail->invoice`, `$status->invoice`, `$status->changedBy`.
- `status` non è fillable: cambierà solo tramite una transizione che scrive anche lo storico.
- Factory per i 3 model (stati `issued()`, `creditNote()`, `vatExempt()`) e test in `tests/Feature/InvoiceModelTest.php`.

### Step 3: API REST

- Installato Sanctum con `php artisan install:api` (autenticazione via token, `routes/api.php`).
- Rotte `/api/v1/invoices` con `Route::apiResource` (index, store, show, update, destroy), protette da `auth:sanctum`.
- Resource `InvoiceResource`, `InvoiceDetailResource`, `InvoiceStatusResource`: contratto JSON verso il frontend.
- `InvoicePolicy`: solo le bozze si modificano o eliminano.
- `StoreInvoiceRequest` / `UpdateInvoiceRequest`: autorizzazione con `Gate::inspect()` e validazione (incluse le regole Natura IVA).
- `Api\V1\InvoiceController`: i totali sono calcolati dal server, la creazione scrive il primo record di storico, tutto in transazione.
- Test in `tests/Feature/InvoiceApiTest.php`.

### Step 4: autenticazione

- `POST /api/v1/login` (restituisce un token Bearer Sanctum valido 30 giorni), `POST /api/v1/logout` (revoca il token corrente), `GET /api/v1/me`.
- Rate limit sul login: 5 tentativi al minuto per email + IP.
- Utente di prova dal seeder: `test@example.com` / `password` (`php artisan db:seed`).
- Default di `Invoice` dichiarati anche nel model (`$attributes`), allineati alla migration.
- Test in `tests/Feature/AuthApiTest.php`.

### Step 5: frontend Vue

- SPA in **Vue 3** + **Vue Router** + **Tailwind v4**, servita da Laravel (`resources/views/app.blade.php`, rotta catch-all in `routes/web.php`).
- Parla con il backend solo tramite `/api/v1`, con token Bearer salvato in `localStorage`.
- Pagine: login, elenco fatture (filtro per stato, paginazione), dettaglio (righe, riepilogo IVA, storico stati), creazione e modifica con righe dinamiche e anteprima dei totali.
- Struttura in `resources/js/`: `api/` (chiamate HTTP), `stores/` (stato di autenticazione), `pages/`, `components/`, `utils/`.
- Backend: `redirectGuestsTo('/login')` corregge il 500 sulle chiamate API non autenticate senza header JSON. Test in `tests/Feature/SpaTest.php`.

### Step 6: clienti

- Tabella `customers` modellata sul CessionarioCommittente FatturaPA e FK `customer_id` su `invoices`.
- API `/api/v1/customers` (CRUD, ricerca con `?search=` su nome, partita IVA e codice fiscale, `invoices_count`). Le fatture si filtrano anche per `?customer_id=`.
- `StoreCustomerRequest`: denominazione oppure nome + cognome, almeno uno tra partita IVA e codice fiscale, formati italiani (P.IVA 11 cifre, CAP, provincia), codici normalizzati in maiuscolo.
- Il cliente è obbligatorio per creare o modificare una bozza, e la `InvoicePolicy` impedisce di emettere una fattura senza cliente.
- Frontend: pagine Clienti (elenco con ricerca, creazione, modifica, eliminazione) e scelta del cliente nel form fattura.
- `CustomerSeeder` con aziende, clienti via PEC e privati. Test in `tests/Feature/CustomerApiTest.php`.

## Prossimi passi

- [x] Tabella `customers` (P.IVA, codice fiscale, Codice Destinatario / PEC, indirizzo) e FK su `invoices`
- [x] Model Eloquent con relazioni (`$invoice->details`, `$invoice->statusHistory`)
- [x] Enum PHP `InvoiceStatus` con le transizioni ammesse
- [x] Factory e test
- [x] Seeder
- [ ] Configurazione multi-tenancy (`stancl/tenancy`): valutare lo spostamento delle migration in `database/migrations/tenant/`
- [x] Stati di notifica SDI (`RC`, `NS`, `MC`, `NE`, `DT`…)
- [ ] Dati del cliente "fotografati" sulla fattura all'emissione: oggi modificare un cliente cambia anche le fatture già emesse
- [ ] Generazione dell'XML FatturaPA
