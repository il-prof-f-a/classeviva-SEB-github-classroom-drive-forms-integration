# GitHub App per docente Implementation Plan

> Stato: implementazione completata e verificata localmente sul branch `branch/github-app-per-docente`; stage e remoto non sono stati modificati.

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** permettere a ogni docente di configurare una GitHub App installata nell’organizzazione, generando automaticamente token di installazione temporanei per le operazioni di gestione degli assignment, mantenendo l’OAuth personale per identificare l’utente GitHub.

**Architecture:** le credenziali della GitHub App (`app_id`, `installation_id`, chiave privata PEM) vengono salvate nel provider per-utente `github_app`, già cifrato da `UserIntegrationManager`. `GitHubAppTokenProvider` firma un JWT breve e scambia il JWT con un installation token; il token non viene scritto nel database né in sessione. `GitHubAuthorizationService` applica il token a un’istanza `GitHubIntegration` solo per la richiesta corrente. Se il docente non ha una configurazione App completa, i flussi legacy continuano a usare l’OAuth di sessione o il `teacher_token` storico; se la configurazione App è presente ma invalida, il flusso fallisce senza degradare silenziosamente al token personale.

**Tech Stack:** PHP 8.2, Composer, `firebase/php-jwt` v7, OpenSSL, cURL, MySQL, Docker Compose, runner PHP esistente in `tests/run.php`.

**Global constraints:**

- lavorare esclusivamente nella directory principale già aperta;
- branch corrente: `branch/github-app-per-docente`; nessun worktree e nessun push in questa fase;
- usare TDD per ogni modifica di produzione: prima test RED osservato, poi implementazione, poi GREEN;
- non stampare chiavi private, JWT, installation token, OAuth token o configurazioni sensibili nei log, negli errori, nell’HTML o nei test;
- non modificare né cancellare le credenziali locali/stage;
- mantenere compatibilità con assignment storici che contengono `teacher_token` cifrato;
- il Project V2 mantiene l’OAuth personale per l’identità del docente e per il collaborator del Project, salvo verifica esplicita di compatibilità con il token App;
- ogni operazione GitHub mutativa deve preferire la GitHub App quando configurata; in assenza di App usa il fallback esistente.

---

## Task 0 — Setup, baseline e ledger

- [ ] Verificare branch, working tree e commit base senza modificare file applicativi.
- [ ] Creare il ledger con `scripts/sdd-workspace` associato a questo piano e registrare il commit base `23a21dc`.
- [ ] Eseguire i test di baseline disponibili localmente; se manca Composer o il database, avviare Docker Compose e registrare il risultato reale.
- [ ] Registrare nel ledger le interfacce condivise: `UserIntegrationManager` produce config cifrate per `github_app`; `GitHubAuthorizationService` consuma quella config; le pagine di creazione/accettazione/modifica/cancellazione consumano il servizio; `GitHubIntegration` resta il gateway HTTP.

**Expected:** branch `branch/github-app-per-docente`, working tree contenente al massimo specifica/piano, baseline documentata e nessun segreto nell’output.

**Verification:**

```powershell
git branch --show-current
git status --short
php -l src/Integration/GitHubIntegration.php
php tests/run.php
```

Se PHP/Composer non sono disponibili sull’host:

```powershell
docker compose up -d --build
docker compose exec -T app php tests/run.php
```

**Commit:** nessun commit di codice; il piano e il ledger restano artefatti di lavoro.

## Task 1 — Configurazione App e generazione sicura del token

### RED

- [ ] Aggiungere `tests/domain/github_app_config.php` per verificare: App ID e Installation ID numerici e positivi; chiave PEM RSA valida; configurazione disabilitata/non completa; chiave non presente in output di redazione/errori.
- [ ] Aggiungere `tests/integration/github_app_token_provider.php` con trasporto HTTP fake: verificare JWT `RS256`, `iat` con margine di clock, `exp` non oltre 10 minuti, endpoint installation, header GitHub, parsing della risposta e rifiuto di risposte prive di token.
- [ ] Aggiungere `tests/integration/github_authorization_service.php` per i casi App completa, App assente, App incompleta e App configurata ma token endpoint fallito; verificare che il fallback non sia attivato nel quarto caso e che il token non venga persistito.
- [ ] Registrare i test nel runner e osservarne il fallimento perché le classi non esistono.

### GREEN

- [ ] Aggiungere `src/Core/GitHubAppConfig.php` come value object immutabile con normalizzazione e validazione della configurazione, senza esporre la chiave privata in `toString`, eccezioni o redazioni.
- [ ] Aggiungere `src/Integration/GitHubAppTokenProvider.php` usando `Firebase\\JWT\\JWT`, OpenSSL/cURL e un trasporto iniettabile per i test. Firmare un JWT con `iat = now - 60` e `exp <= now + 540`, chiamare `POST /app/installations/{installation_id}/access_tokens`, usare timeout, User-Agent e API version, e restituire solo token/metadata in memoria.
- [ ] Aggiungere `src/Core/GitHubAuthorizationService.php` con `hasAppConfiguration`, `configureAppToken` e distinzione esplicita tra “config assente” e “config invalida/fallita”. Il servizio deve applicare il token tramite `GitHubIntegration::setAccessToken` e non deve scrivere sessione o database.
- [ ] Aggiungere `firebase/php-jwt` come dipendenza diretta in `composer.json` e aggiornare `composer.lock` tramite Composer nel container, senza aggiornamenti non pertinenti.
- [ ] Eseguire i test Task 1, quindi `php -l` sui nuovi file e `composer validate --strict --no-check-publish`.

**Expected:** test RED prima delle classi, poi test GREEN; JWT e token non compaiono nell’output; configurazione incompleta produce errore esplicito; Composer lock coerente.

**Commit:** `feat: add per-teacher GitHub App token service`

## Task 2 — Integrazione del gateway e bootstrap per-utente

### RED

- [ ] Aggiungere `tests/integration/github_app_installation_api.php` per verificare che il gateway esponga una lettura innocua dell’installazione (`/installation/repositories`) utile al test UI senza loggare token.
- [ ] Estendere i test bootstrap/statici per verificare che solo il provider `github_app` venga caricato dall’utente corrente e che `client_id/client_secret` OAuth restino compatibili.

### GREEN

- [ ] Aggiungere a `GitHubIntegration` un metodo read-only per verificare l’installazione corrente con il token App, mantenendo tutta la gestione HTTP centralizzata in `apiRequest`.
- [ ] Aggiornare `bootstrap.php` per caricare la config `github_app` dell’utente corrente in memoria, senza copiarla in output, cookie o sessione.
- [ ] Verificare che gli errori GitHub restino sanitizzati e che il contesto diagnostico non contenga token o chiavi.
- [ ] Eseguire test nuovi e regressivi, `php -l` sui file modificati e `git diff --check`.

**Expected:** una config `github_app` cifrata viene letta dal docente corrente; il provider OAuth esistente non cambia; il gateway non serializza credenziali.

**Commit:** `feat: load GitHub App configuration per user`

## Task 3 — UI `user_integrations.php`

### RED

- [ ] Aggiungere `tests/public/user_integrations_github_app.php` per verificare: provider separato `github_app`; campi App ID/Installation ID/chiave privata; chiave privata mai valorizzata nell’HTML; campo vuoto preserva la chiave esistente; test App genera un installation token e verifica l’installazione; CSRF obbligatorio.
- [ ] Aggiungere un controllo security/statico che vieti `private_key_pem`, JWT e installation token nei messaggi HTML o in `error_log`.
- [ ] Osservare il RED prima della modifica della pagina.

### GREEN

- [ ] In `public/user_integrations.php`, mantenere invariata la sezione OAuth e aggiungere una sezione “GitHub App per gestione assignment” con App ID, Installation ID, textarea PEM vuota per default, checkbox attiva e pulsanti Salva/Test.
- [ ] Salvare `github_app` tramite `UserIntegrationManager`; se la chiave arriva vuota, mantenere quella cifrata già presente; non mostrare mai la chiave salvata.
- [ ] Per il test, validare la configurazione, generare un token in memoria e chiamare la lettura dell’installazione; mostrare solo esito, identificativo non segreto e conteggio repository, mai token/JWT/PEM.
- [ ] Aggiornare stato e hint della tab GitHub distinguendo OAuth e App; spiegare nella UI i permessi minimi richiesti e l’installazione sull’organizzazione.
- [ ] Eseguire test, PHP lint e uno smoke HTML locale senza credenziali reali.

**Expected:** il docente può salvare e testare la propria App; un refresh non ripopola la chiave privata; una chiave non valida non viene salvata come attiva e non viene mostrata.

**Commit:** `feat: add per-teacher GitHub App settings`

## Task 4 — Creazione assignment con autenticazione duale

### RED

- [ ] Aggiungere `tests/public/github_assignment_app_auth.php` per verificare che il docente OAuth venga usato per `getUser`/identità e lista organizzazioni, mentre repository sorgente, profili collaboratori, creazione, aggiunta collaboratori e cleanup usino un client configurato con installation token.
- [ ] Verificare che, quando App è attiva, il record `github_config_json` salvi `teacher_auth_mode = github_app` e non salvi un nuovo `teacher_token`; in assenza App deve restare il fallback storico.
- [ ] Verificare che un errore nella generazione App interrompa la creazione senza usare il token OAuth per le operazioni mutative.

### GREEN

- [ ] In `public/github_assignment_create.php`, mantenere `$github` OAuth per identità, organizzazioni, template Project e `GitHubProjectService`.
- [ ] Creare un client di gestione separato, preferendo `GitHubAuthorizationService::configureAppToken`; se App assente usare il client OAuth attuale; se App presente ma non utilizzabile propagare un errore esplicito.
- [ ] Usare il client di gestione per metadati template, lookup collaboratori, `createRepositoryFromTemplate`, `addCollaborator` e cancellazioni di cleanup.
- [ ] Salvare l’autenticazione dell’assignment come `github_app` senza persistere OAuth quando App è attiva; mantenere `teacher_token` cifrato solo per assegnazioni legacy/fallback.
- [ ] Verificare che i Project V2 continuino a ricevere l’identità OAuth del docente e che il comportamento precedente resti disponibile.
- [ ] Eseguire i test di creazione, collaboratori, Project e suite regressiva.

**Expected:** la creazione non dipende dal token OAuth per le mutazioni quando l’App è configurata; i record nuovi non contengono token personale; senza App i test legacy continuano a passare.

**Commit:** `feat: use GitHub App for assignment management`

## Task 5 — Accettazione studente, modifica e cancellazione

### RED

- [ ] Aggiungere test per `accept_assignment.php`: OAuth dello studente usato solo per identità/email; config App del proprietario letta da `github_app`; `addOrgMember` e `addCollaborator` eseguiti con token App; assignment storico usa `teacher_token`; App invalida non degrada al token dello studente.
- [ ] Aggiungere test per `github_assignment_edit.php`: App del docente corrente preferita per aggiungere collaboratori; fallback OAuth/sessione e token storico invariato.
- [ ] Aggiungere test per `github_assignments.php`: cancellazione repository preferisce App e non usa il token studente/docente personale quando App è configurata.
- [ ] Osservare il RED con i flussi attuali.

### GREEN

- [ ] In `public/accept_assignment.php`, caricare `github_app` del proprietario tramite `UserIntegrationManager`; creare un client docente separato; mantenere `$github` per il login dello studente; usare il client docente per membership e collaborator.
- [ ] Distinguere assignment nuovi App da assignment legacy; non richiedere più `teacher_token` per i nuovi assignment App.
- [ ] In `public/github_assignment_edit.php`, sostituire la risoluzione stringa del token con una risoluzione client/app-aware, preservando il comportamento storico quando l’App non è configurata.
- [ ] In `public/github_assignments.php`, applicare la stessa policy al delete; non cambiare le letture o l’identità OAuth.
- [ ] Sanitizzare i messaggi di errore per non includere PEM/JWT/token.
- [ ] Eseguire test mirati e suite completa.

**Expected:** uno studente può accettare un assignment nuovo anche quando il token personale del docente non è presente/scaduto; i vecchi assignment continuano a funzionare; nessun token viene scritto in sessione o DB.

**Commit:** `feat: use GitHub App for assignment lifecycle`

## Task 6 — Documentazione, sicurezza e verifica completa

- [ ] Aggiornare README/guida con procedura GitHub App: creazione App, private key, installazione sull’organizzazione, Installation ID, permessi minimi e configurazione per docente nella pagina integrazioni.
- [ ] Aggiungere esplicitamente la nota che la chiave privata viene cifrata nel DB, il token di installazione dura al massimo un’ora e non deve essere copiato in `.env`, log o repository.
- [ ] Verificare `.env.example`, `.gitignore` e scansione segreti senza inserire credenziali d’esempio realistiche.
- [ ] Avviare Docker se non attivo e verificare:

```powershell
docker compose up -d --build
docker compose exec -T app composer validate --strict --no-check-publish
docker compose exec -T app composer audit --locked
docker compose exec -T app php -l src/Core/GitHubAppConfig.php
docker compose exec -T app php -l src/Integration/GitHubAppTokenProvider.php
docker compose exec -T app php -l src/Core/GitHubAuthorizationService.php
docker compose exec -T app php tests/run.php
```

- [ ] Eseguire scan statico mirato senza stampare contenuti sensibili:

```powershell
rg -n --glob '!vendor/**' --glob '!config/.env' 'BEGIN (RSA )?PRIVATE KEY|gh[pousr]_|github_app_token|installation_token|JWT::encode' .
git diff --check
git status --short
```

- [ ] Eseguire smoke test HTTP locale solo su endpoint pubblici senza autenticazione reale; verificare che la pagina integrazioni richieda login e che nessun segreto finisca nella risposta.
- [ ] Eseguire un self-review finale della diff, controllando in particolare: fallback non silenzioso, token mai persistito, CSRF, output HTML, error handling cURL, permessi minimi e compatibilità legacy.
- [ ] Registrare nel ledger eventuali ruling e risultati completi.

**Expected:** lint, audit Composer, test runner e controlli sicurezza passano; nessun segreto nel diff; working tree contiene solo modifiche previste.

**Commit:** `docs: document per-teacher GitHub App setup` seguito, se necessario, da un unico commit di correzione verificata.

## Review focus

- App configurata ma non autorizzata: nessun fallback al token OAuth per una mutazione.
- Chiave PEM con newline/CRLF e chiavi RSA PKCS#1 vs PKCS#8.
- Installation token scaduto o risposta GitHub incompleta.
- Assignment nuovo senza `teacher_token` e assignment vecchio con `teacher_token` cifrato.
- Token studente non usato per creare/cancellare repository o modificare membri dell’organizzazione.
- Project V2 che richiede l’identità personale del docente.
- Errori GitHub e diagnostica privi di credenziali.
