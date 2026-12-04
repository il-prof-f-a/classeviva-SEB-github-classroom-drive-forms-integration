# GitHub App per docente — Design

**Stato:** approvato e implementato sul branch `branch/github-app-per-docente`

## Intento

Permettere a ogni docente di configurare dalla pagina `public/user_integrations.php` una GitHub App installata sull’organizzazione di riferimento. Le operazioni tecniche sugli assignment devono usare l’identità della GitHub App, mentre il token OAuth personale del docente deve restare disponibile per login, riconoscimento dell’account e operazioni che richiedono l’identità dell’utente.

L’obiettivo principale è eliminare la dipendenza delle nuove accettazioni dal token personale del docente senza rompere assignment, repository e dati già esistenti.

## Stato attuale rilevante

- `public/user_integrations.php` salva già configurazioni per utente tramite `UserIntegrationManager`.
- `INTEGRAZIONI_UTENTE.config_json` viene cifrato da `EncryptionHelper` con `ENCRYPTION_KEY`.
- Il provider `github` contiene attualmente Client ID e Client Secret OAuth.
- Il token OAuth personale viene mantenuto in sessione e serve a `getUser()`, `getUserEmails()`, elenco organizzazioni, template e identificazione docente/studente.
- Gli assignment esistenti possono contenere `teacher_token` cifrato dentro `github_config_json`.
- `accept_assignment.php` ricostruisce già le integrazioni del docente proprietario quando il link pubblico viene aperto; questo è il punto naturale per caricare anche la configurazione `github_app`.
- Creazione assignment, sincronizzazione collaboratori, cancellazione di repository e accettazione studente eseguono mutazioni GitHub con il token attualmente selezionato dal flusso.
- `GitHubProjectService` usa il token per creare/collegare Project V2 e usa separatamente il node ID dell’utente autenticato; questo caso non va convertito alla cieca.

## Obiettivi

1. Configurazione GitHub App indipendente e isolata per ogni docente.
2. Cifratura della chiave privata e dei dati sensibili senza renderli nell’HTML, nei log o nei messaggi di errore.
3. Generazione lato server di installation token temporanei, senza salvare il token in assignment o sessione.
4. Uso dell’App per le mutazioni di organizzazione/repository.
5. Conservazione dell’OAuth personale per identità, login e operazioni user-scoped.
6. Compatibilità con gli assignment legacy tramite fallback controllato al `teacher_token` già cifrato.
7. Test completi locali, statici, di sicurezza, Docker/MySQL e smoke test stage.

## Non-obiettivi

- Sostituire il login OAuth GitHub del docente o dello studente.
- Modificare o riscrivere gli assignment già presenti nel database.
- Creare una configurazione GitHub App globale condivisa da tutti i docenti.
- Eliminare immediatamente `teacher_token` dagli assignment storici.
- Rendere pubblica o leggibile la chiave privata tramite API, HTML, cookie o sessione.

## Approcci considerati

### A — GitHub App per docente, scelta approvata

Ogni docente salva nel provider `github_app` il proprio App ID, Installation ID e private key PEM. La configurazione è cifrata nel database; il sistema genera un JWT breve e richiede un installation token a GitHub per la richiesta corrente. L’App viene usata per le mutazioni, l’OAuth personale resta per l’identità.

È l’approccio scelto perché soddisfa il requisito per-docente, non dipende dalla scadenza del token OAuth personale e non richiede una migrazione strutturale del database.

### B — Personal Access Token per docente

Sarebbe più semplice da integrare, ma il token resterebbe legato a un account umano, richiederebbe rotazione manuale e non fornirebbe un’identità tecnica separata. Non è coerente con la decisione di usare una GitHub App.

### C — Installation token inserito manualmente

Da evitare: l’installation token scade dopo circa un’ora e non può essere trattato come una credenziale permanente. La pagina deve ricevere la chiave della App e generare il token automaticamente.

## Configurazione per docente

Il nuovo provider sarà `github_app`, senza alterare il provider OAuth `github`:

```json
{
  "enabled": true,
  "app_id": "<APP_ID>",
  "installation_id": "<INSTALLATION_ID>",
  "private_key_pem": "<PEM_PRIVATA_REDACTED>"
}
```

Il token temporaneo non sarà scritto nel database. Potrà vivere solo in memoria per la durata della richiesta; il rinnovo avverrà automaticamente. Se in futuro servirà una cache, dovrà avere scadenza esplicita, essere cifrata e non essere mai copiata in `github_config_json`.

La pagina manterrà la chiave già salvata quando il campo PEM viene lasciato vuoto e offrirà una cancellazione esplicita. Nessun campo segreto sarà valorizzato nel markup restituito.

## Flusso di autenticazione

```text
Docente OAuth -> identità, ruoli, elenco risorse, node ID docente
        |
        +--> GitHub App per docente -> JWT -> installation token -> mutazioni

Studente OAuth -> login, email verificate, matching roster
        |
        +--> GitHub App del docente proprietario -> membership/collaborator
```

La selezione del token sarà esplicita per operazione:

- `/user`, `/user/emails`, `/user/orgs` e identità: token OAuth;
- creazione repository, collaboratori, membership e cleanup: App token;
- assignment legacy senza App configurata: fallback al token docente storico;
- Project V2: App token per la mutazione, token OAuth o node ID docente per l’identità del collaboratore quando necessario e compatibile con GitHub.

## Permessi GitHub App da verificare

La configurazione effettiva dovrà concedere il minimo necessario, verificando l’installazione sull’organizzazione e sul repository template:

- Metadata: read;
- Contents: read, per leggere il template;
- Repository creation: write, oppure Administration: write se richiesto dall’endpoint;
- Administration: write, per collaboratori e cancellazione controllata;
- Members: write, per aggiungere lo studente all’organizzazione;
- Projects: write, solo se il flusso Project V2 viene validato con installation token.

GitHub documenta che gli installation token possono essere limitati alle repository selezionate e che le API REST/GraphQL vanno verificate singolarmente per permessi e compatibilità. [Autenticazione App installation](https://docs.github.com/en/apps/creating-github-apps/authenticating-with-a-github-app/authenticating-as-a-github-app-installation), [permessi richiesti](https://docs.github.com/en/rest/authentication/permissions-required-for-github-apps)

## Componenti previsti

- `src/Core/GitHubAppConfig.php`: validazione e normalizzazione della configurazione per-docente.
- `src/Integration/GitHubAppTokenProvider.php`: JWT, richiesta installation token, timeout, risposta normalizzata e redazione errori.
- `src/Integration/GitHubIntegration.php`: supporto esplicito alla sostituzione del token per una singola operazione, senza cambiare il flusso OAuth esistente.
- `src/Core/GitHubAuthorizationService.php`: selezione OAuth/App/fallback in base a docente proprietario, assignment e tipo di operazione.
- `public/user_integrations.php`: salvataggio/test/cancellazione del provider `github_app` con CSRF e rendering sicuro.
- `bootstrap.php` e `public/accept_assignment.php`: caricamento della configurazione del docente proprietario senza esporre segreti.
- `public/github_assignment_create.php`, `public/github_assignment_edit.php`, `public/github_assignments.php` e cleanup collegati: uso dell’App per le mutazioni.
- `tests/`: test unitari, contrattuali, statici, di sicurezza e di regressione.
- `composer.json`/`composer.lock`: dichiarazione diretta della libreria JWT già presente nel lockfile, se confermata durante l’implementazione.

## Sicurezza

- La private key viene cifrata con `EncryptionHelper`; `ENCRYPTION_KEY` resta obbligatoria fuori dai test.
- App ID e Installation ID vengono validati come identificativi numerici; la PEM viene validata con OpenSSL/JWT prima del salvataggio.
- Gli errori GitHub non devono contenere Authorization header, JWT, private key o installation token.
- La configurazione viene letta solo per il docente autenticato o per l’`id_utente` proprietario dell’assignment già risolto dal database.
- Il campo segreto non viene ripopolato nel DOM; il valore vuoto significa “mantieni quello esistente”, mentre la cancellazione richiede un’azione distinta.
- I test devono impedire che `teacher_token`, private key o token temporanei finiscano in log, HTML, cookie, URL o JSON di assignment.
- Il test della configurazione deve essere read-only: non crea repository, non invita utenti e non modifica l’organizzazione.

## Strategia di compatibilità e rollback

L’assenza del provider `github_app` mantiene il comportamento precedente. I nuovi assignment useranno l’App quando la configurazione è valida; gli assignment storici continueranno a usare il loro token cifrato. In caso di errore App, il fallback sarà ammesso solo nei percorsi legacy e dovrà essere visibile nei log tecnici senza segreti.

Il rollback consiste nel disabilitare il provider per-docente o tornare al commit precedente. Non sono previste migrazioni distruttive né cancellazioni di dati esistenti.

## Test completi richiesti

### Unit e contratto

- validazione App ID, Installation ID e PEM;
- JWT con claims corretti, durata breve e firma valida;
- richiesta token simulata con trasporto HTTP falso;
- rinnovo automatico e rifiuto di token scaduto;
- isolamento tra due docenti;
- redazione di token e chiavi negli errori;
- selezione OAuth/App/fallback per ogni tipo di operazione.

### Pagina integrazioni e sicurezza

- salvataggio cifrato del provider `github_app`;
- mantenimento della chiave quando il campo è vuoto;
- cancellazione esplicita;
- CSRF e ownership;
- nessuna chiave nel markup, nei redirect o nei messaggi flash;
- test read-only della configurazione.

### Regressione funzionale

- creazione assignment individuale e di gruppo;
- aggiunta codocenti;
- cleanup dopo errore di creazione;
- modifica assignment e sincronizzazione collaboratori;
- cancellazione repository dalla gestione assignment;
- accettazione studente con App del docente;
- login docente e redirect alla lista repository con OAuth personale;
- assignment legacy con e senza token disponibile;
- Project V2, con esito esplicito se un endpoint non accetta installation token.

### Verifica completa

- `php -l` su ogni file PHP modificato;
- `composer validate --strict --no-check-publish`;
- `composer audit --locked`;
- `php tests/run.php` con MySQL Docker;
- test specifici ripetuti in isolamento;
- `git diff --check` e scansione dei secret pattern;
- smoke test stage con un docente di prova e repository/template di prova, senza usare dati reali degli studenti.

## Checkpoint

1. Approvazione di questo design.
2. Piano esecutivo dettagliato salvato in `docs/superpowers/plans/`.
3. Implementazione test-first sul branch `branch/github-app-per-docente`.
4. Verifica locale completa e revisione del diff.
5. Configurazione di un solo docente nello stage e smoke test.
6. Commit e deploy separati, dopo esito verde.
