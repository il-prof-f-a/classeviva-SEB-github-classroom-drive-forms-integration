# Redirect ruolo docente/codocente per assignment GitHub

## Intento

Quando un utente apre il link studenti di un assignment GitHub e completa il login GitHub, il sistema deve riconoscere prima il ruolo salvato nell'assignment. Docente e codocente devono essere inviati alla stessa lista repository usata dal pulsante «Link Docente»; gli studenti devono mantenere il flusso attuale.

## Obiettivi

- Riconoscere docente e codocente usando l'ID GitHub stabile e il fallback login già salvati in `github_config_json`.
- Usare un unico generatore di URL per la lista repository docente.
- Preservare il comportamento studente: repository già accettata, accettazione nuova o errore di associazione.
- Eseguire il controllo ruolo prima del matching email/roster dello studente.

## Non obiettivi

- Non cambiare permessi GitHub, collaboratori o repository.
- Non usare cookie, sessione del portale o permessi GitHub come prova del ruolo.
- Non modificare il link di riepilogo/review docente (`url_assignment_teacher`).

## Approccio

Riutilizzare `GitHubAssignmentAccessService::resolveRole()` e `teacherRepositoriesUrl()`. Il router legge `login` e `id` da `GET /user`, verifica il ruolo contro la configurazione dell'assignment e, solo per account non riconosciuti come staff, prosegue con il flusso studente esistente. `uda_tests.php` e `github_assignment_create.php` usano già lo stesso generatore URL.

## Criteri di accettazione

- Docente e codocente riconosciuti vengono reindirizzati all'identico URL prodotto dal pulsante «Link Docente».
- Studente accettato viene reindirizzato alla propria repository.
- Studente non accettato conserva la procedura di accettazione.
- Un account estraneo non viene elevato a docente/codocente.
- Il controllo non considera un semplice username in cookie o una sessione del portale.
