# GitHub App First, OAuth Docente Fallback Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task.

**Goal:** Provare prima la GitHub App per le operazioni GitHub e usare in modo sicuro il token OAuth del docente quando App, chiave, installation o permessi non sono utilizzabili.

**Architecture:** Centralizzare la scelta dell’autorizzazione in `GitHubAuthorizationService`. Le letture ProjectV2 possono essere ritentate una sola volta con OAuth; le mutazioni usano OAuth solo se il preflight App fallisce, senza ritentare una mutazione dopo una risposta ambigua.

**Tech Stack:** PHP esistente, GitHub REST/GraphQL, PHPUnit-like test script PHP già presente nel repository, sessione OAuth e `UserIntegrationManager`.

**Spec:** `docs/superpowers/specs/2026-12-04-github-app-oauth-fallback-design.md`

## Global Constraints

- L’installation token e il JWT della GitHub App restano solo in memoria per la richiesta.
- Nessun token, PEM o scope sensibile nei messaggi pubblici o nei log.
- Il token OAuth docente resta il fallback legacy; il token dello studente non può essere usato per mutazioni docente.
- Nessun retry automatico di mutazioni dopo un errore API ambiguo.
- Nessun deploy o modifica allo stage in questo piano.

## Review Focus

- Configurazione App assente, disabilitata, incompleta o con PEM invalida: deve passare a OAuth senza errore fatale quando il fallback esiste. Test: Task 1.
- Installation token App non ottenibile: deve passare a OAuth senza persistere il token App. Test: Task 1.
- Query ProjectV2 rifiutata per permessi App: la sola lettura deve essere ripetuta con OAuth. Test: Task 2.
- App configurata per un assignment ma non più disponibile: creazione/modifica/accettazione devono usare il token docente legacy prima di fallire. Test: Task 3.
- App e OAuth entrambi indisponibili: errore redatto e nessuna autenticazione parziale. Test: Task 1 e Task 4.

### Task 1: Central authorization fallback

**Files:**
- Modify: `src/Core/GitHubAuthorizationService.php`
- Test: `tests/integration/github_authorization_fallback.php`
- Update registration: `tests/run.php`

**Interfaces:**
- Produces `configureAppTokenWithFallback(GitHubIntegration $github, array $appConfig, ?string $fallbackToken): bool`, true only when the App token is active and false when OAuth fallback or no App configuration is used.
- Produces `runReadWithAppFallback(GitHubIntegration $github, array $appConfig, ?string $fallbackToken, callable $operation): mixed`, which retries the read operation once with OAuth after an App setup or read failure.

- [ ] Write the failing fallback test with dummy RSA material and injected token transports. Cover App success, invalid/missing App config, token issuance failure, read failure followed by OAuth success, and both credentials unavailable.
- [ ] Run `php tests/integration/github_authorization_fallback.php` and verify it fails because the new interfaces are absent.
- [ ] Implement the two service methods, keeping fallback tokens request-scoped and redacting exception details.
- [ ] Run the test again and verify all fallback cases pass.

### Task 2: Project template catalog App-first behavior

**Files:**
- Modify: `public/github_repo_templates.php`
- Modify: `public/ajax_github_project_templates.php`
- Test: `tests/public/github_repo_templates_fallback.php`

**Interfaces:**
- Consumes the Task 1 read fallback service.
- The OAuth client remains responsible for the authenticated teacher’s organization list; the ProjectV2 catalog client tries the GitHub App first and falls back to OAuth.

- [ ] Add static regression assertions for App-first selection, OAuth fallback, and unchanged repository-template catalog.
- [ ] Run the regression test and verify it fails before the page changes.
- [ ] Update both page and AJAX endpoint to use the central read fallback for `listOrganizationProjectTemplates()`.
- [ ] Ensure the fallback is performed at most once and errors remain generic/redacted.
- [ ] Run the regression test and verify it passes.

### Task 3: Existing assignment flows

**Files:**
- Modify: `public/github_assignment_create.php`
- Modify: `public/github_assignments.php`
- Modify: `public/github_assignment_edit.php`
- Modify: `public/accept_assignment.php`
- Update tests: `tests/public/github_assignment_app_auth.php`, `tests/public/github_assignment_app_lifecycle.php`

**Interfaces:**
- Management pages pass the current teacher session OAuth token as fallback.
- Student acceptance passes only the encrypted teacher OAuth token associated with the assignment as fallback.

- [ ] Add assertions that App authorization is wrapped by the fallback service and that the student OAuth token is never used for teacher mutations.
- [ ] Run the lifecycle tests and verify the new expectations fail against the current strict App-only paths.
- [ ] Replace fatal App-only setup failures with the central preflight fallback. Do not retry mutations after an API call has started and failed ambiguously.
- [ ] Run the lifecycle tests and verify they pass.

### Task 4: OAuth scope guidance and verification

**Files:**
- Modify: `public/user_integrations.php`
- Test: `tests/public/github_oauth_scope_guidance.php`

- [ ] Add a failing assertion that the GitHub OAuth UI explicitly lists `project` among the requested scopes used by ProjectV2.
- [ ] Run the test and verify the current UI fails the assertion.
- [ ] Align the UI guidance with the actual authorization request, without displaying any client secret or token.
- [ ] Run the test and verify it passes.

### Task 5: Full local verification

**Files:**
- No additional source files.

- [ ] Run `php -l` on every modified PHP file.
- [ ] Run all targeted authorization, ProjectV2, assignment lifecycle, and UI tests.
- [ ] Run the existing GitHub integration tests registered in `tests/run.php`.
- [ ] Inspect `git diff --check` and `git status --short`; confirm no secrets, vendor changes, or stage deploy artifacts were added.
