# Fatturazione MCP

Gestionale di fatturazione elettronica italiana (FatturaPA / SDI) costruito con Laravel, sviluppato passo passo come percorso di apprendimento sull'architettura software. È multi-tenant: ogni azienda ha il suo dominio e il suo database.

## Indice

1. [Stack](#stack)
2. [Prima installazione](#prima-installazione)
3. [Docker: avviare, fermare, entrare nel container](#docker-avviare-fermare-entrare-nel-container)
4. [Backend: Composer, Artisan, cache e build](#backend-composer-artisan-cache-e-build)
5. [Frontend: npm e Vite](#frontend-npm-e-vite)
6. [Test, formattazione e debug](#test-formattazione-e-debug)
7. [Tenant](#tenant)
8. [Migration](#migration)
9. [Seeder](#seeder)
10. [Database: accesso diretto](#database-accesso-diretto)
11. [Procedure complete](#procedure-complete)
12. [Problemi frequenti](#problemi-frequenti)
13. [Multi-tenancy: come funziona](#multi-tenancy-come-funziona)
14. [Ruoli e permessi](#ruoli-e-permessi)
15. [Server MCP](#server-mcp)
16. [Sicurezza](#sicurezza)
17. [Database](#database), [Scelte architetturali](#scelte-architetturali), [Diario dei lavori](#diario-dei-lavori), [Prossimi passi](#prossimi-passi)

## Stack

| Componente | Versione |
|---|---|
| PHP | 8.4 (nel container) |
| Laravel | 13 |
| MySQL | 8.4 |
| Redis | alpine (cache) |
| Web server | Nginx |
| Frontend | Vue 3, Vue Router, Tailwind v4, Vite |
| Multi-tenancy | `stancl/tenancy` 3.x, un database per ogni tenant, tenant riconosciuto dal dominio |
| Server MCP | `laravel/mcp` 1.x, un server per tenant su `/mcp` |
| Dev tooling | Laravel Boost (MCP), Pint, PHPUnit, Xdebug |

Tutto gira in Docker: PHP, Composer e Node **non** servono sul computer. Ogni comando di questa guida si lancia dalla cartella del progetto.

| Servizio | Cosa fa | Porta sul computer |
|---|---|---|
| `app` | PHP-FPM, Composer, Node/Vite | 5173 (Vite) |
| `nginx` | web server | 80 |
| `db` | MySQL | 3306 |
| `redis` | cache | 6379 |

## Prima installazione

```sh
cp .env.example .env                                   # configurazione già pronta per Docker
docker compose up -d                                   # avvia app, nginx, db, redis (la prima volta costruisce l'immagine)
docker compose exec app composer install               # dipendenze PHP
docker compose exec app php artisan key:generate       # genera APP_KEY
docker compose exec app php artisan migrate --seed     # database centrale + tenant "demo" con i suoi dati demo
docker compose exec app npm install                    # dipendenze frontend
docker compose exec app npm run build                  # compila Vue + Tailwind in public/build
```

Apri **http://demo.localhost** e accedi con `test@example.com` / `password`.

| Indirizzo | Cosa trovi |
|---|---|
| http://demo.localhost | l'app del tenant `demo` |
| http://localhost | dominio centrale: solo una pagina informativa |
| http://qualsiasialtro.localhost | 404 (nessun tenant con quel dominio) |

> I sottodomini di `localhost` puntano già al computer in Chrome, Firefox e `curl`. Se un browser (es. Safari) non li risolve, aggiungi `127.0.0.1 demo.localhost` a `/etc/hosts`.

Utenti demo, tutti con password `password` (vedi [Ruoli e permessi](#ruoli-e-permessi)):

| Email | Ruolo |
|---|---|
| `test@example.com`, `giulia.rossi@example.com` | Amministratore |
| `marco.bianchi@example.com`, `sara.esposito@example.com` | Operatore |
| `luca.ferrari@example.com` | Sola lettura |

### Configurazione `.env`

Dentro Docker i servizi si raggiungono con il **nome del servizio**, non con `127.0.0.1`:

```env
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=laravel          # il database CENTRALE; quelli dei tenant si chiamano tenant<id>
DB_USERNAME=root             # root serve: la tenancy deve poter creare i database dei tenant
DB_PASSWORD=secret

CACHE_STORE=redis            # obbligatorio con la tenancy (la cache usa i tag)
REDIS_HOST=redis
```

> La password di root di MySQL viene fissata **solo alla prima creazione** del volume `db_data`. Se la cambi nel `.env` dopo, MySQL continua a usare quella vecchia: o rimetti quella originale, o ricrei il volume con `docker compose down -v` (cancella i dati!).

Dopo ogni modifica al `.env`: `docker compose exec app php artisan config:clear`.

## Docker: avviare, fermare, entrare nel container

```sh
docker compose up -d                    # avvia i container in background
docker compose ps                       # stato dei container
docker compose stop                     # ferma i container (i dati restano)
docker compose down                     # ferma e rimuove i container (i dati restano nei volumi)
docker compose restart app              # riavvia solo PHP (es. dopo aver cambiato docker/php/xdebug.ini)
docker compose logs -f nginx            # log di un servizio in tempo reale
docker compose exec app bash            # shell dentro il container PHP
docker compose up -d --build            # ricostruisce l'immagine (dopo modifiche al Dockerfile)
docker compose down -v                  # ⚠️ rimuove anche i volumi: cancella TUTTI i database
```

Per scrivere meno, puoi aggiungere degli alias al tuo `~/.zshrc`:

```sh
alias dca='docker compose exec app'
alias art='docker compose exec app php artisan'
# poi: art migrate, art test, dca npm run dev ...
```

## Backend: Composer, Artisan, cache e build

### Composer

```sh
docker compose exec app composer install                  # installa le dipendenze da composer.lock
docker compose exec app composer show --direct            # pacchetti installati e versioni
docker compose exec app composer dump-autoload            # rigenera l'autoload (dopo aver spostato classi)
docker compose exec app composer update vendor/pacchetto  # aggiorna un solo pacchetto
```

### Artisan: esplorare l'applicazione

```sh
docker compose exec app php artisan list                         # tutti i comandi
docker compose exec app php artisan route:list --except-vendor   # tutte le rotte (API, SPA, centrali)
docker compose exec app php artisan route:list --path=api/v1/invoices
docker compose exec app php artisan config:show database         # configurazione corrente
docker compose exec app php artisan about                        # riepilogo ambiente, driver, cache
docker compose exec app php artisan tinker                       # console PHP (gira sul database CENTRALE, vedi Tenant)
```

### Creare file

Si usano sempre i generatori di Artisan, con `--no-interaction`:

```sh
docker compose exec app php artisan make:model Product --factory --seed --policy -n
docker compose exec app php artisan make:controller Api/V1/ProductController --api -n
docker compose exec app php artisan make:request StoreProductRequest -n
docker compose exec app php artisan make:resource ProductResource -n
docker compose exec app php artisan make:test --phpunit ProductApiTest -n
docker compose exec app php artisan make:command NomeComando -n
```

### Cache del framework e "build" del backend

In sviluppo Laravel rilegge config e rotte a ogni richiesta. In produzione si mettono in cache:

```sh
docker compose exec app php artisan optimize          # cache di config, rotte, eventi e viste (build di produzione)
docker compose exec app php artisan optimize:clear    # svuota tutte le cache del framework (in sviluppo)
docker compose exec app php artisan config:clear      # solo la config (es. dopo aver toccato il .env)
docker compose exec app php artisan route:clear       # solo le rotte
docker compose exec app php artisan view:clear        # solo le viste Blade compilate
docker compose exec app php artisan cache:clear       # svuota la cache applicativa (Redis)
```

> Con la config in cache il `.env` **non viene più letto**: se cambi il `.env` dopo un `optimize`, lancia `config:clear` o `optimize` di nuovo.

### Coda

I job vengono salvati nella tabella `jobs` del database **centrale** e riattivano da soli il loro tenant quando partono.

```sh
docker compose exec app php artisan queue:work          # elabora i job (lascialo aperto)
docker compose exec app php artisan queue:failed        # job falliti
docker compose exec app php artisan queue:retry all     # riprova i job falliti
docker compose exec app php artisan queue:restart       # riavvia i worker dopo un deploy
```

## Frontend: npm e Vite

```sh
docker compose exec app npm install       # dipendenze (da package-lock.json)
docker compose exec app npm run build     # build di produzione in public/build
docker compose exec app npm run dev       # dev server con hot reload (lascialo aperto mentre lavori)
```

- **`npm run build`** va rilanciato a ogni modifica a `resources/js` o `resources/css`, altrimenti il browser vede la versione vecchia.
- **`npm run dev`** aggiorna il browser da solo a ogni salvataggio. Finché è attivo esiste il file `public/hot`: Laravel carica gli asset da Vite (porta 5173) invece che da `public/build`. Fermando il dev server il file sparisce.
- Se fermi `npm run dev` in modo brusco e la pagina resta bianca, cancella `public/hot` e lancia `npm run build`.

## Test, formattazione e debug

### Test (PHPUnit)

```sh
docker compose exec app php artisan test --compact                                # tutta la suite
docker compose exec app php artisan test --compact tests/Feature/CustomerApiTest.php  # un file
docker compose exec app php artisan test --compact --filter=test_draft_can_be_issued  # un test
docker compose exec -e XDEBUG_MODE=coverage app php artisan test --coverage       # copertura del codice
```

I test non toccano MySQL: il database centrale è SQLite in memoria e ogni test crea un tenant con un suo database SQLite (un file in `database/`, cancellato a fine test). Vedi `tests/TestCase.php`.

### Formattazione (Pint)

```sh
docker compose exec app vendor/bin/pint --dirty     # formatta solo i file modificati
docker compose exec app vendor/bin/pint             # formatta tutto il progetto
```

### Debug con Xdebug

Xdebug è attivo di default (porta 9003, `idekey=VSCODE`, server `invoicing-mcp`). Rallenta PHP: spegnilo quando non ti serve.

```sh
XDEBUG_MODE=off docker compose up -d      # riavvia l'app con Xdebug spento
docker compose up -d                      # riavvia con Xdebug acceso (debug)
```

### Laravel Boost (MCP)

I tool MCP di Laravel Boost (`.mcp.json`) girano nel container: i container devono essere avviati.
Sono strumenti per l'agente che **sviluppa** il progetto; il server MCP **dell'applicazione**, usato dagli agenti che lavorano sulle fatture, è un'altra cosa (vedi [Server MCP](#server-mcp)).

## Tenant

Un tenant è un'azienda: ha una riga nella tabella `tenants` del database centrale, uno o più domini nella tabella `domains` e un database tutto suo chiamato `tenant<id>`.

### Gestione

```sh
# Crea un tenant: database, migration e dominio. --seed aggiunge i dati demo.
docker compose exec app php artisan tenants:create acme acme.localhost --name="Acme Srl" --seed

# Tenant vuoto con il suo primo amministratore: la password è generata e mostrata una volta sola
docker compose exec app php artisan tenants:create acme acme.localhost --name="Acme Srl" --admin-email=mario@acme.it --admin-name="Mario Rossi"

docker compose exec app php artisan tenants:list        # elenco tenant e domini
```

L'`id` deve essere minuscolo, con lettere, cifre e trattini (`acme`, `rossi-srl`); il database si chiamerà `tenantacme`. Il nuovo tenant risponde su http://acme.localhost. Senza `--seed` né `--admin-email` non ha utenti, quindi nessuno può entrare.

```sh
# Aggiungere un secondo dominio a un tenant
docker compose exec app php artisan tinker --execute 'App\Models\Tenant::find("acme")->domains()->create(["domain" => "acme.test"]);'

# Eliminare un tenant: ⚠️ cancella anche il suo database
docker compose exec app php artisan tinker --execute 'App\Models\Tenant::find("acme")->delete();'
```

### Lavorare "dentro" un tenant

Fuori da una richiesta HTTP (tinker, comandi, script) **nessun tenant è attivo** e le query vanno sul database centrale, dove le tabelle di fatture e clienti non esistono. Il tenant va attivato esplicitamente:

```sh
# Un'istruzione dentro un tenant
docker compose exec app php artisan tinker --execute 'echo App\Models\Tenant::find("demo")->run(fn () => App\Models\Invoice::count());'

# Un comando Artisan su uno o tutti i tenant
docker compose exec app php artisan tenants:run db:show --tenants=demo
docker compose exec app php artisan tenants:run cache:clear            # su tutti i tenant
```

Dentro `tinker` interattivo:

```php
tenancy()->initialize(App\Models\Tenant::find('demo'));   // da qui le query vanno su tenantdemo
App\Models\Customer::count();
tenancy()->end();                                          // torna al database centrale
```

## Migration

Le migration sono file PHP che descrivono la struttura del database con lo **Schema Builder** (`Schema::create`, `$table->string(...)`).

- `up()` applica la modifica, `down()` la annulla.
- Il prefisso con data e ora nel nome del file stabilisce l'**ordine di esecuzione**. Le tabelle referenziate da una foreign key devono venire prima.
- Laravel registra le migration già eseguite nella tabella `migrations` (una per database), quindi `migrate` esegue solo quelle nuove.
- **Una migration già eseguita non si modifica**: per cambiare una tabella si crea una nuova migration.

Con la multi-tenancy ci sono **due cartelle e due comandi**:

| Cartella | Contiene | Comando |
|---|---|---|
| `database/migrations/` | tabelle della piattaforma: `tenants`, `domains`, `jobs`, `cache` | `migrate` (solo database centrale) |
| `database/migrations/tenant/` | tabelle di ogni azienda: utenti, clienti, fatture… | `tenants:migrate` (su ogni database tenant) |

Regola pratica: tutto ciò che appartiene a un'azienda va in `migrations/tenant/`.

### Database centrale

```sh
docker compose exec app php artisan make:migration create_plans_table -n   # nuova migration centrale
docker compose exec app php artisan migrate                                 # esegue le nuove
docker compose exec app php artisan migrate:status                          # cosa è stato eseguito
docker compose exec app php artisan migrate:rollback                        # annulla l'ultimo batch
```

### Database dei tenant

```sh
# Nuova migration per i tenant: va creata nella cartella tenant/
docker compose exec app php artisan make:migration create_products_table --path=database/migrations/tenant -n

docker compose exec app php artisan tenants:migrate                     # esegue le nuove su TUTTI i tenant
docker compose exec app php artisan tenants:migrate --tenants=demo      # solo su un tenant
docker compose exec app php artisan tenants:rollback --tenants=demo     # annulla l'ultimo batch di un tenant
docker compose exec app php artisan tenants:run migrate:status --tenants=demo --argument="--path=database/migrations/tenant"   # stato delle migration di un tenant
docker compose exec app php artisan tenants:migrate-fresh --tenants=demo        # ⚠️ ricrea da zero le tabelle di un tenant
```

> I nuovi tenant ricevono già tutte le migration alla creazione: `tenants:migrate` serve per portare **quelli esistenti** all'ultima versione.

## Seeder

| Seeder | Dove gira | Cosa fa |
|---|---|---|
| `DatabaseSeeder` | database centrale | crea il tenant `demo` (`demo.localhost`) e lo riempie con `TenantDatabaseSeeder` |
| `TenantDatabaseSeeder` | dentro un tenant | chiama `UserSeeder`, `CustomerSeeder`, `InvoiceSeeder` |
| `UserSeeder` | dentro un tenant | 5 utenti demo (2 amministratori, 2 operatori, 1 in sola lettura), password `password` |
| `CustomerSeeder` | dentro un tenant | 10 clienti: aziende, clienti via PEC, privati |
| `InvoiceSeeder` | dentro un tenant | 30 fatture degli ultimi 14 mesi, con righe e storico stati coerenti |

```sh
docker compose exec app php artisan db:seed                                 # seeder centrale: crea il tenant demo (fallisce se esiste già)
docker compose exec app php artisan tenants:seed --tenants=acme             # dati demo completi in un tenant
docker compose exec app php artisan tenants:seed --tenants=acme --class="Database\Seeders\CustomerSeeder"   # un solo seeder

# ⚠️ Svuotare un tenant e ricaricare i dati demo
docker compose exec app php artisan tenants:migrate-fresh --tenants=demo
docker compose exec app php artisan tenants:seed --tenants=demo
```

## Database: accesso diretto

```sh
docker compose exec db mysql -uroot -psecret laravel        # console MySQL sul database centrale
docker compose exec db mysql -uroot -psecret tenantdemo     # console MySQL sul database del tenant demo
docker compose exec db mysql -uroot -psecret -e "SHOW DATABASES LIKE 'tenant%'"   # elenco dei database tenant
```

Da un client grafico (TablePlus, DBeaver…): host `127.0.0.1`, porta `3306`, utente `root`, password `secret`.

```sh
# Backup e ripristino di un singolo tenant
docker compose exec db mysqldump -uroot -psecret tenantdemo > backup-tenantdemo.sql
docker compose exec -T db mysql -uroot -psecret tenantdemo < backup-tenantdemo.sql
```

## Procedure complete

### Dopo un `git pull`

```sh
docker compose exec app composer install          # se è cambiato composer.lock
docker compose exec app npm install               # se è cambiato package-lock.json
docker compose exec app php artisan migrate       # nuove migration centrali
docker compose exec app php artisan tenants:migrate   # nuove migration dei tenant
docker compose exec app npm run build             # ricompila il frontend
docker compose exec app php artisan optimize:clear
```

### Reset completo dell'ambiente locale

`migrate:fresh` svuota solo il database centrale: i database dei tenant resterebbero orfani. Prima si eliminano i tenant (che cancellano i loro database), poi si ricrea tutto:

```sh
docker compose exec app php artisan tinker --execute 'App\Models\Tenant::all()->each->delete();'   # ⚠️ cancella i database di tutti i tenant
docker compose exec app php artisan migrate:fresh --seed                                            # ricrea il centrale e il tenant demo
```

Reset ancora più drastico, se il database è in uno stato incoerente: `docker compose down -v && docker compose up -d`, poi di nuovo `migrate --seed` (⚠️ cancella tutti i dati MySQL e Redis).

### Aggiungere una nuova tabella per le aziende (esempio: prodotti)

```sh
docker compose exec app php artisan make:migration create_products_table --path=database/migrations/tenant -n
docker compose exec app php artisan make:model Product --factory --seed --policy -n
# ...scrivi migration, model, factory, seeder, controller, rotte in routes/api.php, test...
docker compose exec app php artisan tenants:migrate          # porta la tabella su tutti i tenant esistenti
docker compose exec app php artisan test --compact
docker compose exec app vendor/bin/pint --dirty
```

### Build di produzione

Una checklist di riferimento: il progetto non ha ancora un ambiente di produzione.

```sh
composer install --no-dev --optimize-autoloader   # dipendenze PHP senza quelle di sviluppo
npm ci && npm run build                           # frontend compilato in public/build
php artisan migrate --force                       # migration centrali
php artisan tenants:migrate --force               # migration di tutti i tenant
php artisan optimize                              # cache di config, rotte, eventi, viste
php artisan queue:restart                         # i worker ricaricano il codice nuovo
```

In produzione: `APP_ENV=production`, `APP_DEBUG=false`, i domini centrali reali in `config/tenancy.php` (`central_domains`) e, con molti tenant, la creazione dei database in coda (`shouldBeQueued(true)` nel `TenancyServiceProvider`).

## Problemi frequenti

| Sintomo | Causa e soluzione |
|---|---|
| `Unable to locate file in Vite manifest` | Frontend non compilato: `npm run build` (oppure avvia `npm run dev`) |
| Pagina bianca, asset che non caricano | È rimasto `public/hot` di un `npm run dev` interrotto: cancellalo e lancia `npm run build` |
| Le modifiche a Vue non si vedono | Rilancia `npm run build`, o lavora con `npm run dev` |
| 404 su `xxx.localhost` | Il dominio non è registrato: `tenants:list` per vedere quelli esistenti |
| 404 su `localhost/invoices` | Normale: `localhost` è il dominio centrale, l'app sta su `demo.localhost` |
| `Table 'laravel.invoices' doesn't exist` | Codice eseguito senza tenant attivo (tinker, comando, job): usa `$tenant->run(...)` o `tenants:run` |
| `This cache store does not support tagging` | `CACHE_STORE` deve essere `redis` nel `.env`, poi `config:clear` |
| Il `.env` sembra ignorato | Config in cache: `php artisan config:clear` |
| `Access denied for user 'root'` | Password diversa da quella con cui è nato il volume `db_data` (vedi Configurazione `.env`) |
| `TenantDatabaseAlreadyExistsException` | Esiste già un database `tenant<id>` orfano: eliminalo da MySQL (`DROP DATABASE tenant<id>`) o usa un altro id |
| PHP lentissimo | Xdebug acceso: `XDEBUG_MODE=off docker compose up -d` |

## Multi-tenancy: come funziona

Ogni azienda (tenant) ha il **suo database MySQL**, chiamato `tenant` + id (es. `tenantdemo`). Il tenant si riconosce dal **dominio** della richiesta: `demo.localhost` → tenant `demo`.

```
MySQL
├── laravel             ← CENTRALE: tenants, domains, jobs, cache, migrations
├── tenantdemo          ← tenant "demo": users, personal_access_tokens, sessions,
│                          customers, invoices, invoice_details, invoice_statuses
└── tenantacme          ← un altro tenant: stesse tabelle, dati suoi
```

Il percorso di una richiesta a `http://demo.localhost/api/v1/invoices`:

1. Il dominio non è centrale, quindi vale `routes/tenant.php` (API e SPA). I domini centrali (`config/tenancy.php` → `central_domains`) servono solo `routes/web.php`.
2. `PreventAccessFromCentralDomains` blocca con 404 le rotte tenant sui domini centrali.
3. `InitializeTenancyByDomain` cerca `demo.localhost` nella tabella `domains` del centrale e attiva il tenant `demo`. Dominio sconosciuto → 404.
4. Il `DatabaseTenancyBootstrapper` crea la connessione `tenant` verso `tenantdemo` e la rende quella di default.
5. Login, token Sanctum, model binding e query lavorano sul database del tenant: controller, model e policy non sanno nulla della tenancy.

| Connessione | Punta a | Chi la usa |
|---|---|---|
| `mysql` | sempre `laravel` (centrale) | `Tenant`, `Domain`, coda, cache `database` |
| `tenant` | il database del tenant attivo | tutti gli altri model, quando un tenant è attivo |

Cosa comporta:

- **Fuori da una richiesta HTTP non c'è nessun tenant attivo**: in tinker, comandi e script va attivato a mano (vedi [Tenant](#tenant)).
- **Niente query tra aziende**: un report su tutti i tenant richiede un ciclo sui database.
- **Gli utenti appartengono a un tenant**: la stessa email in due aziende sono due account distinti, e un token di `demo` non vale su `acme`.
- **I vincoli valgono per azienda**: la numerazione delle fatture riparte da 1 in ogni tenant.
- **Backup e ripristino per singola azienda**.

Accorgimenti di configurazione:

- **Cache su Redis** (`CACHE_STORE=redis`): la tenancy isola la cache di ogni tenant con i tag, che lo store `database` non supporta.
- **Coda e cache `database` sul database centrale** (`config/queue.php`, `config/cache.php`): i job finiscono nella tabella `jobs` centrale anche se dispatchati dentro un tenant, e il `QueueTenancyBootstrapper` riattiva il tenant quando il job parte.
- **`asset_helper_tenancy` disattivato**: altrimenti `asset()`, e quindi `@vite`, punterebbe ai file privati del tenant invece che a `public/build`.
- **La SPA usa una closure, non `Route::view()`**: il controller di `Route::view()` aprirebbe la sessione prima che il tenant sia attivo, cioè sul database centrale.

## Ruoli e permessi

Ogni utente ha un ruolo dentro la sua azienda (colonna `users.role`). La griglia è fissa nel codice, in `App\Enums\Role::permissions()`; i permessi sono in `App\Enums\Permission`.

| Permesso | Amministratore | Operatore | Sola lettura |
|---|:-:|:-:|:-:|
| Vedere clienti e fatture | ✓ | ✓ | ✓ |
| Creare, modificare, eliminare clienti | ✓ | ✓ | |
| Creare, modificare, eliminare fatture in bozza | ✓ | ✓ | |
| Emettere fatture | ✓ | ✓ | |
| Cambiare lo stato delle fatture | ✓ | ✓ | |
| Registrare gli esiti SDI | ✓ | | |
| Vedere e gestire utenti, assegnare ruoli | ✓ | | |

- Il proprio account (vedere, modificare, eliminare) è accessibile a tutti i ruoli.
- Le policy controllano prima il ruolo (trait `App\Policies\Concerns\ChecksPermissions`), poi le regole di dominio. Senza permesso: 403 "Il tuo ruolo (…) non consente questa operazione."
- `role` non è fillable: lo assegna solo chi ha `users.manage` (`POST /api/v1/users`, `PATCH /api/v1/users/{id}` con `role`). Senza `role` un nuovo utente è operatore.
- L'ultimo amministratore non può essere declassato né eliminato.
- `GET /api/v1/me` restituisce `role`, `role_label` e `permissions`: la SPA li usa con `auth.can('invoices.manage')` per nascondere pulsanti e pagine. Il controllo vero resta nel backend.
- Per ora i ruoli si assegnano solo via API: nella SPA non c'è ancora una pagina utenti.

## Server MCP

Il gestionale espone un server [MCP](https://modelcontextprotocol.io) per gli agenti AI (`App\Mcp\Servers\InvoicingServer`, `laravel/mcp`).

- **Indirizzo**: `POST http://<dominio-del-tenant>/mcp`, es. http://demo.localhost/mcp. Ogni azienda ha il suo server e vede solo i suoi dati.
- **Autenticazione**: lo stesso token Bearer dell'API (`POST /api/v1/login`). Senza token: 401.
- **Permessi**: l'agente ha esattamente i permessi del ruolo dell'utente. I tool non consentiti non compaiono in `tools/list`.

| Tool | Cosa fa | Permesso |
|---|---|---|
| `list-invoices` | elenco fatture, filtri per stato e cliente | `invoices.view` |
| `get-invoice` | dettaglio con righe, storico e stati raggiungibili | `invoices.view` |
| `create-invoice-draft` | crea una bozza (totali calcolati dal server) | `invoices.manage` |
| `issue-invoice` | emette una bozza: numero progressivo e data | `invoices.issue` |
| `change-invoice-status` | pagata, scaduta, contestata… | `invoices.change-status` |
| `record-sdi-outcome` | registra a mano un esito SDI (simulazione) | `invoices.change-sdi-status` |
| `list-customers` | ricerca clienti | `customers.view` |
| `create-customer` | crea un cliente | `customers.manage` |

I tool fanno girare le **stesse Form Request dell'API** (validazione, normalizzazione, messaggi) tramite il trait `App\Mcp\Tools\Concerns\UsesAppRules`, e la logica condivisa sta nel model (`Invoice::createDraft()`, `Invoice::issue()`): REST e MCP non possono divergere.

Prova veloce con `curl`:

```sh
TOKEN=$(curl -s -X POST http://demo.localhost/api/v1/login -H 'Accept: application/json' -H 'Content-Type: application/json' \
  -d '{"email":"marco.bianchi@example.com","password":"password","device_name":"mcp"}' | python3 -c 'import sys,json;print(json.load(sys.stdin)["token"])')

curl -s -X POST http://demo.localhost/mcp -H 'Content-Type: application/json' -H 'Accept: application/json, text/event-stream' \
  -H "Authorization: Bearer $TOKEN" -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}'
```

Collegarlo a Claude Code (provato): crea un token dedicato e registra il server solo per te (`--scope local`, finisce in `~/.claude.json`, non nel repository).

```sh
TOKEN=$(docker compose exec app php artisan tinker --execute 'echo App\Models\Tenant::find("demo")->run(fn () => App\Models\User::where("email","marco.bianchi@example.com")->sole()->createToken("claude-code-mcp")->plainTextToken);' | tail -1)
claude mcp add --scope local --transport http fatturazione http://demo.localhost/mcp --header "Authorization: Bearer $TOKEN"
claude mcp get fatturazione          # Status: ✔ Connected
claude mcp remove fatturazione -s local
```

L'agente ha i permessi dell'utente del token (qui un operatore). Un token creato così **non scade**: revocalo da `DELETE /api/v1/tokens/{id}` o eliminandolo dal database quando non serve più.

## Sicurezza

| Difesa | Dove |
|---|---|
| Debug sempre spento con `APP_ENV=production`, qualunque valore abbia `APP_DEBUG` | `config/app.php` |
| Content-Security-Policy con nonce: il browser esegue solo gli script del nostro dominio marcati con il nonce della richiesta. Gli script inline vanno scritti con `nonce="{{ Vite::cspNonce() }}"` | `App\Http\Middleware\SecurityHeaders` |
| `Referrer-Policy`, `Permissions-Policy`; `Strict-Transport-Security` solo su HTTPS | `App\Http\Middleware\SecurityHeaders` |
| `X-Frame-Options`, `X-Content-Type-Options` | `docker/nginx/default.conf` |
| Login: 5 tentativi/minuto per email + IP e 20/minuto per IP | `AppServiceProvider` (limiter `login`) |
| API e MCP: 120 richieste/minuto per utente, 30 per IP se anonimo | `AppServiceProvider` (limiter `api`) |
| Login a tempo costante: la password si verifica anche se l'email non esiste | `AuthController::login()` |
| Isolamento tra aziende: un database per tenant, token validi solo nel proprio tenant | [Multi-tenancy](#multi-tenancy-come-funziona) |

I limiti di frequenza hanno l'id del tenant nella chiave, perché utenti di aziende diverse possono avere lo stesso id. Test in `tests/Feature/SecurityTest.php`.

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
| `status` | string(30) | Stato del ciclo di vita, indicizzato. Default `draft` |
| `sdi_status` | string(30), null | Esito della trasmissione SDI, indicizzato. Null = non ancora trasmessa |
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
| `field` | string(20) | Quale asse è cambiato: `status` o `sdi_status` |
| `from_status` | string(30), null | Null per il primo stato |
| `to_status` | string(30) | |
| `reason` | text, null | Motivo del cambio |
| `changed_by` | FK → `users`, null | Null se il cambio è automatico (notifica SDI, job). `ON DELETE SET NULL` |
| `created_at` | timestamp | Solo creazione: un log non si aggiorna |

Indice: `(invoice_id, created_at)` per leggere velocemente lo storico di una fattura.

### Stati

Una fattura ha due stati indipendenti, ciascuno con la sua computerchina a stati in un Enum PHP:

| Asse | Enum | Valori |
|---|---|---|
| Ciclo di vita (`status`) | `App\Enums\InvoiceStatus` | `draft`, `issued`, `partially_paid`, `paid`, `overdue`, `disputed`, `uncollectible`, `credited` |
| Trasmissione SDI (`sdi_status`) | `App\Enums\SdiStatus` | `sent`, `rejected` (NS), `delivered` (RC), `not_delivered` (MC), `accepted` (NE EC01), `refused` (NE EC02), `deadline_passed` (DT) |

Le transizioni ammesse sono definite negli Enum; `Invoice::transitionTo()` e `transitionSdiTo()` le controllano e scrivono lo storico.

## Scelte architetturali

1. **Importi in `decimal`, mai `float`.** I float sono approssimati e generano errori di arrotondamento, inaccettabili sugli importi.
2. **Lo stato è salvato in due posti (denormalizzazione voluta).** `invoices.status` serve alle query veloci ("tutte le fatture scadute"), `invoice_statuses` serve all'audit ("chi l'ha approvata e quando"). Il costo è che le due cose vanno aggiornate sempre insieme, nella stessa transazione.
3. **Stato come `string`, non `ENUM` di MySQL.** Con un ENUM, aggiungere uno stato richiederebbe una migration. L'elenco dei valori validi vive negli Enum PHP, insieme alla logica delle transizioni.
4. **Numero e anno nullable.** In Italia la numerazione progressiva si assegna al momento dell'emissione, non quando si crea la bozza.
5. **Nessun soft delete sulle fatture.** Una fattura emessa non si cancella: si annulla con una nota di credito (`TD04`).
6. **Clienti sì, fornitori no (per ora).** Nelle fatture attive il fornitore (CedentePrestatore) è l'azienda che emette: i suoi dati staranno nel tenant, non in una tabella `suppliers`. Quella servirà solo per le fatture passive ricevute dallo SDI.
7. **Un cliente con fatture non si elimina.** Lo nega la `CustomerPolicy` e, come rete di sicurezza, la foreign key con `restrictOnDelete`.
8. **Ruoli fissi nel codice, non configurabili da interfaccia.** Cambiare un permesso richiede un deploy, ma è sempre chiaro (e testato) chi può fare cosa, senza tabelle di permessi né dipendenze in più.
9. **MCP come seconda "porta" sulle stesse regole.** I tool MCP non hanno validazione né logica proprie: usano le Form Request e i metodi del model dell'API REST, e le stesse policy.
10. **CSP identica in sviluppo e in produzione.** Anche il logger di Laravel Boost usa il nonce di Vite, quindi non serve una policy più larga in locale: se qualcosa si rompe per la CSP, si vede subito.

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

### Step 7: multi-tenancy

- Configurato `stancl/tenancy` con un database per tenant (`tenancy:install`, `TenancyServiceProvider` registrato in `bootstrap/providers.php`).
- Model `App\Models\Tenant` con la colonna `name`; le migration applicative spostate in `database/migrations/tenant/`.
- Rotte: API e SPA in `routes/tenant.php` (tenant identificato dal dominio), `routes/web.php` solo per i domini centrali.
- Comando `tenants:create`, seeder centrale che crea il tenant `demo` (`demo.localhost`) e `TenantDatabaseSeeder` con i dati demo.
- Test: ogni test gira in un tenant con un database proprio; `tests/Feature/TenancyTest.php` verifica dominio centrale, domini sconosciuti, separazione dei dati e dei token tra tenant.

### Step 8: ruoli e permessi

- Enum `Role` (amministratore, operatore, sola lettura) e `Permission`, colonna `users.role` (gli utenti già esistenti diventano amministratori).
- Policy riscritte: prima il permesso del ruolo, poi le regole di dominio. L'ultimo amministratore è protetto.
- `/me` espone ruolo e permessi; la SPA nasconde le azioni non consentite e mostra la scheda cliente in sola lettura.
- Test in `tests/Feature/RolePermissionTest.php` (griglia ruolo × azione via HTTP), verifica anche nel browser.

### Step 9: sicurezza

- Debug forzato a spento in produzione, Content-Security-Policy con nonce e altri header (`SecurityHeaders`), rate limit per IP sul login e su tutta l'API, login a tempo costante.
- Test in `tests/Feature/SecurityTest.php`.

### Step 10: primo amministratore e server MCP

- `tenants:create --admin-email` crea il primo amministratore di un'azienda nuova.
- Server MCP con `laravel/mcp`: 8 tool su fatture e clienti, visibili in base al ruolo. Creazione ed emissione delle fatture spostate nel model `Invoice` per condividerle tra REST e MCP.
- Test in `tests/Feature/McpServerTest.php`, verifica via HTTP sul tenant `demo`.

## Prossimi passi

- [x] Tabella `customers` (P.IVA, codice fiscale, Codice Destinatario / PEC, indirizzo) e FK su `invoices`
- [x] Model Eloquent con relazioni (`$invoice->details`, `$invoice->statusHistory`)
- [x] Enum PHP `InvoiceStatus` con le transizioni ammesse
- [x] Factory e test
- [x] Seeder
- [x] Configurazione multi-tenancy (`stancl/tenancy`): un database per tenant, migration in `database/migrations/tenant/`
- [ ] Dati dell'azienda emittente (CedentePrestatore: P.IVA, regime fiscale, sede) sul tenant
- [ ] Creazione dei tenant in coda (`shouldBeQueued(true)`) e registrazione self-service dal dominio centrale
- [x] Stati di notifica SDI (`RC`, `NS`, `MC`, `NE`, `DT`…)
- [ ] Dati del cliente "fotografati" sulla fattura all'emissione: oggi modificare un cliente cambia anche le fatture già emesse
- [ ] Generazione dell'XML FatturaPA
- [ ] Invio reale allo SDI (tramite intermediario o canale ufficiale): oggi gli esiti si registrano a mano
- [x] Ruoli e permessi (amministratore, operatore, sola lettura)
- [ ] Pagina utenti nella SPA (oggi i ruoli si assegnano via API)
- [x] Server MCP per gli agenti AI
- [x] Server MCP provato con un client vero (Claude Code)
