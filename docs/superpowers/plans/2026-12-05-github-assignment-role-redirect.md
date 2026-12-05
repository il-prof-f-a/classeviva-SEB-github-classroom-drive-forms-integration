# GitHub Assignment Role Redirect Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Inviare docente e codocente dal link studenti alla stessa lista repository del link docente, mantenendo invariato il flusso studenti.

**Architecture:** Il router pubblico usa `GitHubAssignmentAccessService::resolveRole()` con `login` e ID GitHub ottenuti da OAuth. Per il redirect staff riusa `GitHubAssignmentAccessService::teacherRepositoriesUrl()` già usato dalla lista UDA; il ramo studente rimane il fallback per ogni account non riconosciuto.

**Tech Stack:** PHP 8+, API OAuth GitHub, database adapter esistente, test PHP statici/domain, deploy FTPS incrementale.

**Spec:** `docs/superpowers/specs/2026-12-05-github-assignment-role-redirect-design.md`

## Global Constraints

- Operare nella directory principale del repository; non creare worktree.
- Non usare cookie o sessione del portale per autenticare un docente/codocente.
- Non modificare permessi o collaboratori GitHub.
- Non modificare `url_assignment_teacher`, che resta il link al riepilogo/review.
- Il deploy non deve includere `vendor/`.

## Review Focus

- ID GitHub del docente corretto anche con login cambiato: coperto dal test domain esistente.
- ID/login codocente non autorizzato: coperto dal test domain esistente.
- URL docente uguale tra pagina UDA e router pubblico: coperto dal test statico e dalla funzione comune.
- Studente accettato/non accettato non intercettato dal ramo staff: coperto dal test statico del router e dai test esistenti.
- Working tree già modificata: verificare `git diff --check`, test e tag prima del deploy.

---

### Task 1: Aggiornare i test del router

**Files:**
- Modify: `tests/public/github_assignment_teacher_access.php`
- Test: `tests/domain/github_assignment_access.php`

**Interfaces:**
- Consumes: `GitHubAssignmentAccessService::resolveRole()` e `teacherRepositoriesUrl()`.
- Produces: verifica che il router usi ID/login GitHub e il generatore URL comune prima del flusso studente.

- [ ] **Step 1: Rendere il test statico coerente con il comportamento richiesto**

Richiedere `use App\\Core\\GitHubAssignmentAccessService`, l'ID letto da `$user['id']`, la chiamata `resolveRole`, il ramo per `ROLE_MANAGER`/`ROLE_COLLABORATOR` e la chiamata a `teacherRepositoriesUrl`. Mantenere le asserzioni che vietano cookie e sessione portale.

- [ ] **Step 2: Eseguire i test mirati e verificare il fallimento atteso**

Eseguire `php tests/domain/github_assignment_access.php` e `php tests/public/github_assignment_teacher_access.php`; il test statico del router deve fallire finché il ramo non viene reinserito.

### Task 2: Ripristinare il redirect staff nel router pubblico

**Files:**
- Modify: `public/accept_assignment.php`

**Interfaces:**
- Consumes: configurazione `github_config_json`, `GET /user`, righe `GITHUB_ASSIGNMENT_STUDENT_LINKS`.
- Produces: redirect staff all'URL canonico della lista repository o fallback al flusso studente.

- [ ] **Step 1: Importare `GitHubAssignmentAccessService` e leggere l'ID GitHub**

Dopo `getUser()`, leggere `login` e `id`, quindi chiamare `resolveRole($username, $cfg, $githubUserId)`.

- [ ] **Step 2: Applicare il redirect docente/codocente prima del matching studenti**

Per i ruoli `ROLE_MANAGER` e `ROLE_COLLABORATOR`, raccogliere gli URL delle repository dell'assignment e chiamare `teacherRepositoriesUrl($cfg, $repositoryUrls)`. Reindirizzare all'URL restituito; se la configurazione è invalida, mostrare un errore esplicito.

- [ ] **Step 3: Lasciare invariato il fallback studente**

Per `null` o ruoli non staff, mantenere il matching email/roster, il riconoscimento dello username già accettato, l'accettazione e il redirect alla repository personale.

- [ ] **Step 4: Eseguire lint e test mirati**

Eseguire `php -l public/accept_assignment.php`, `php tests/domain/github_assignment_access.php` e `php tests/public/github_assignment_teacher_access.php`; tutti devono terminare con `PASS`.

### Task 3: Rilascio, tag e deploy stage

**Files:**
- Release: modifiche applicative già presenti nel repository + patch dei Task 1-2.

- [ ] **Step 1: Eseguire la suite PHP e i controlli di sicurezza proporzionati**

Eseguire `php tests/run.php`, `git diff --check` e il controllo deploy offline disponibile.

- [ ] **Step 2: Creare un commit di rilascio**

Stagiare esplicitamente le modifiche applicative, i test e la documentazione del piano; non includere file del repository padre o segreti.

- [ ] **Step 3: Aggiornare il tag di stage**

Creare un nuovo tag annotato incrementale `stage-2026.12.05` sul commit di rilascio e verificare che punti al commit appena creato.

- [ ] **Step 4: Eseguire audit e deploy FTPS**

Eseguire prima l'audit, poi `scripts/deploy_stage.py --mode deploy --confirm` senza `--include-vendor`, verificando manifest, commit e lista file modificati.

- [ ] **Step 5: Verificare lo stage**

Controllare la pagina UDA e il router assignment in modalità read-only; non usare un account studente reale per testare un redirect docente senza autorizzazione.
