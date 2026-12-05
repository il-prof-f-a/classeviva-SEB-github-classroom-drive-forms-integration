# GitHub App first, OAuth docente fallback

## Intent

Rendere robusti i flussi GitHub quando la GitHub App per-docente è assente,
incompleta, non valida, non riesce a generare un installation token o non ha i
permessi necessari. Il sistema deve provare prima la GitHub App e tornare al
token OAuth del docente, come nel flusso precedente, senza interrompere le
operazioni compatibili.

## Goals

- Usare la GitHub App come autorizzazione primaria quando è configurata e
  utilizzabile.
- Usare il token OAuth del docente come fallback per le letture ProjectV2 e per
  le operazioni di gestione quando l’autorizzazione App fallisce prima della
  chiamata operativa.
- Per l’accettazione studente, usare come fallback il token OAuth del docente
  cifrato nell’assignment, senza usare il token dello studente per mutazioni
  sull’organizzazione o sulle repository.
- Gestire i permessi insufficienti della App sulle letture ProjectV2 provando
  una sola volta il fallback OAuth.
- Non salvare installation token, JWT o token OAuth aggiuntivi e non inserirli
  nei log o nei messaggi pubblici.

## Non-goals e vincoli

- Non modificare automaticamente gli scope OAuth o i permessi della GitHub App.
- Non ritentare automaticamente una mutazione dopo una risposta ambigua o un
  timeout dell’API: potrebbe aver già creato, eliminato o modificato risorse.
- Non cambiare il formato dei dati già salvati negli assignment.
- Se App e OAuth falliscono entrambi, mostrare un errore redatto con richiesta
  di riautorizzazione GitHub, senza esporre il dettaglio del token.

## Approaches considered

1. Fallback implementato separatamente nelle singole pagine: modifica piccola,
   ma rischio di comportamenti diversi tra template, assignment e accettazione.
2. Selettore centralizzato App → OAuth, scelto: mantiene una sola politica e
   consente di distinguere letture ritentabili da mutazioni non ritentabili.
3. Solo controllo degli scope OAuth: non copre chiave App mancante, PEM
   invalida, installation non raggiungibile o permessi Projects insufficienti.

## Design

`GitHubAuthorizationService` fornirà un percorso centralizzato per:

1. catturare il token OAuth di fallback già disponibile;
2. validare la configurazione App senza rendere fatale una configurazione
   assente o incompleta;
3. applicare l’installation token solo in memoria;
4. ripristinare il token OAuth quando l’autorizzazione App fallisce;
5. per il catalogo ProjectV2, ritentare la sola lettura con OAuth dopo un
   errore App di autenticazione o permessi.

La pagina dei template e l’endpoint AJAX useranno il token OAuth per ottenere
   l’elenco delle organizzazioni dell’utente, poi proveranno la GitHub App per
   la query ProjectV2. Se la App non è disponibile o la query non è autorizzata,
   la stessa query verrà eseguita una volta con OAuth.

Le pagine di creazione, gestione, modifica e accettazione assignment useranno
   il selettore centralizzato per il preflight. Una mutazione già iniziata non
   verrà ripetuta automaticamente con l’altro token; questo evita duplicati e
   cancellazioni inattese. Nell’accettazione, il fallback sarà esclusivamente
   il token docente cifrato associato all’assignment.

## Test e verifica

- Test unitari del selettore: App valida, config assente/incompleta, errore di
  emissione token, token OAuth disponibile e nessun fallback disponibile.
- Test del catalogo ProjectV2: errore App seguito da successo OAuth; errore di
  entrambi con messaggio redatto.
- Aggiornamento dei test statici dei flussi assignment per verificare il
  fallback senza token studente.
- `php -l` sui file PHP modificati e suite mirata GitHub.
- Verifica browser sullo stage della pagina `github_repo_templates.php` e del
  caricamento ProjectV2 dopo il deploy.
