# Test nel browser

I test PHPUnit non eseguono il JavaScript: tema chiaro/scuro, ricerca nelle
liste e scorciatoie vivono nel browser. Qui Playwright guida Chrome come
farebbe una persona, sull'applicazione avviata da `php spark serve`.

## Cosa coprono

- accesso con email e password, fino alla Bacheca;
- cambio tema dal menu utente, con la scelta che sopravvive al ricaricamento;
- una sola ricerca per pagina: le liste di configurazione non hanno la casella
  «Cerca» nella testata della card, solo i filtri;
- `Ctrl+K` / `Cmd+K` che porta il focus nella ricerca globale;
- menu utente che si apre senza spostarsi (un'animazione su `transform` lo
  faceva saltare);
- barra dei mesi: istruzioni dietro la «i» e pagina ferma al cambio mese;
- «i» del titolo dopo una navigazione parziale (`stock.spec.ts`): Magazzino,
  una fattura da caricare, indietro, sempre una «i» sola con il testo della
  pagina guardata, e la «i» che torna se la testata viene ridisegnata. Serve
  una spesa con righe da caricare: la mette `tests/fixtures/ci_seed.sql`;
- impaginazione di tutte le pagine a 1280 e 375px (`ui.spec.ts`): nessuno
  scorrimento orizzontale nei due temi, pulsanti e tendine alle altezze di
  sistema, pulsanti in fila con un campo alti come il campo, pulsanti affiancati
  della stessa altezza e non attaccati. Una pagina nuova va
  aggiunta all'elenco nel file;
- Sicurezza account (`security.spec.ts`): attivazione e disattivazione della
  verifica in due passaggi, codici di recupero, registrazione, accesso ed
  eliminazione di una passkey con l'autenticatore virtuale di Chromium.

I test girano uno alla volta (`workers: 1`): condividono lo stesso utente, che
`security.spec.ts` modifica e rimette com'era. Se l'utente di prova ha già la
verifica in due passaggi attiva, quel test viene saltato.

## In locale

Servono un database di prova con l'utente `admin@example.com` e la password
`e2e-password` (oppure `E2E_EMAIL` / `E2E_PASSWORD`), e Redis in ascolto:
sessioni e cache passano da lì, quindi senza Redis il login non conserva la
sessione. Il server parte da solo su `http://localhost:8080`; se ne hai già uno
su quella porta viene riusato.

```sh
cd tests/browser
npm install
npx playwright install chromium
npx playwright test
```

Il primo `npx playwright install` scarica il browser (circa 150 MB).

## In CI

Il job `browser` del workflow prepara PostgreSQL e Redis, applica le migrazioni
e il seed, imposta la password dell'utente di prova e lancia gli stessi test.
Playwright avvia il server, quindi non serve una macchina già in ascolto.
