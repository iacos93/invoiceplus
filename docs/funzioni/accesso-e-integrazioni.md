# Accesso e integrazioni

Chi entra, con quali permessi, e i canali con cui l'applicazione parla con
l'esterno.

## Utenti e ruoli

Tre tipi di account (il secondo si regola per area, vedi sotto):

- **amministratore** (`user_type` 1): vede tutta l'area amministrativa
  dell'azienda attiva;
- **accesso limitato per area** (`user_type` 3): per chi deve guardare, e al più
  scrivere in un solo ambito, per esempio un commercialista. Vede fatture, preventivi, incassi,
  IVA, report e registro modifiche dell'azienda attiva, scarica i PDF e può
  cambiare azienda e anno, esportare, gestire la propria sicurezza e la propria
  password. Ogni scrittura è rifiutata («Con un account di sola consultazione
  non puoi modificare i dati») e le pagine con i segreti — impostazioni, utenti,
  chiave MCP, caselle di posta, scarico dei backup — non si aprono nemmeno in
  lettura. La regola sta nel filtro d'accesso, non nelle singole pagine: una
  pagina nuova è protetta da subito. Nella scheda utente si sceglie, per ognuna
  delle aree (documenti, anagrafiche, spese, fisco, banca, gestione, report),
  tra **nessun accesso** (le pagine non si aprono e le voci spariscono dal menu), **sola
  lettura** (il default) e **lettura e modifica**. Chi non può scrivere in
  un'area non vede nemmeno i pulsanti «Nuovo», «Modifica», «Elimina» e simili;
  il rifiuto resta comunque lato server;
- **utente cliente** (`user_type` 2): entra nell'**area guest** e vede solo i
  documenti dei clienti a cui è collegato.

Gli utenti si gestiscono da **Impostazioni > Utenti**: creazione, modifica,
cambio password, collegamento ai clienti, eliminazione. Un amministratore può
anche **azzerare l'MFA** di un utente che ha perso il dispositivo.

Il primo amministratore si crea da riga di comando:

```console
php spark users:create
```

La pagina `sessions/setup` fa la stessa cosa dal browser, ma risponde solo
quando nel database non esiste ancora nessun utente. Il recupero password
passa dalla casella email di sistema: senza quella configurata, il link non
parte.

## Area guest e link pubblici

Due modi per far vedere i documenti a un cliente:

- **account guest**: l'utente è collegato a uno o più clienti e vede solo
  fatture, preventivi e pagamenti che li riguardano;
- **link pubblico**: fatture e preventivi hanno una chiave nell'URL
  (`guest/view/invoice/...`, `guest/view/quote/...`) che non richiede login.
  Il link può essere protetto da password, impostata sul documento; senza
  password chiunque abbia l'URL vede il documento.

Dal link pubblico il cliente scarica il PDF, e per i preventivi può approvare
o rifiutare. Aprire il documento lo segna come "visto" (se era ancora
"inviato").

## Sicurezza dell'account

**Impostazioni > Sicurezza account** (per l'utente collegato):

- **MFA TOTP**: si attiva con un'app di autenticazione, si conferma con un
  codice e produce i **codici di backup** da conservare. I codici si vedono una
  volta sola. Il codice è accettato con una tolleranza di due minuti: se viene
  rifiutato nonostante sia corretto, controlla che data e ora del dispositivo
  siano impostate automaticamente.
- **Passkey (WebAuthn)**: registrazione di una o più chiavi (Touch ID, Windows
  Hello, chiave hardware), utilizzabili per l'accesso e come secondo fattore.
  Ogni passkey si può eliminare singolarmente.

L'accesso con password resta sempre disponibile; MFA e passkey si aggiungono.

## Registro modifiche

**Impostazioni > Registro modifiche** elenca chi ha creato, modificato o eliminato
cosa, quando e da dove (interfaccia, server MCP, portale clienti, riga di
comando, sistema). Si può filtrare per tipo di record, azione, utente, periodo e
testo libero; la ricerca guarda numero documento, nome e valori cambiati.

- **Cosa registra:** fatture, preventivi, DDT, pagamenti, spese, F24, clienti,
  fornitori, prodotti, aliquote IVA, aziende, utenti e salvataggi delle
  impostazioni. Per una modifica mostra solo i campi cambiati (prima → dopo); per
  una creazione o un'eliminazione i valori del record. Un salvataggio che non
  cambia nulla non lascia traccia.
- **Cosa non mostra mai:** password, token, chiavi e segreti compaiono come
  «••••», sia prima sia dopo.
- **Righe e importazioni:** le righe di fatture, preventivi e DDT compaiono come
  modifiche del documento («Riga «descrizione» · quantità: 1 → 2»); un'importazione
  di clienti o fornitori lascia una sola voce di riepilogo con il numero di
  record, non una per riga.
- **Cosa non registra:** le impostazioni che il programma aggiorna da solo
  (contatori, orari dell'ultimo giro). La conversione da preventivo a fattura
  registra la fattura creata.
- **Sola lettura:** dall'interfaccia non si modifica né si svuota. Le voci più
  vecchie si tolgono da riga di comando con `php spark audit:prune [mesi]`
  (default 24, minimo 6).
- **Ogni azienda vede le sue voci;** utenti e impostazioni, che non appartengono a
  un'azienda, compaiono come registrati nell'azienda attiva al momento.

## Integrazione MCP

L'endpoint `/mcp` permette a un assistente AI di leggere e scrivere i dati
tramite il protocollo MCP (Streamable HTTP, autenticazione con bearer token).

- La chiave si genera da **Integrazione MCP**; è salvata cifrata e si può
  rigenerare. **Rigenerarla invalida subito i client già configurati.**
- L'integrazione lavora su **una sola azienda**, scelta nella stessa pagina
  (oppure sull'azienda predefinita). Non è un accesso "a tutto".
- Gli strumenti coprono anagrafiche, fatture, preventivi, pagamenti, riepiloghi
  e gli elenchi di supporto (aliquote, gruppi di numerazione, metodi di
  pagamento, voci di costo). Le operazioni di scrittura cambiano davvero i
  dati: la chiave va trattata come una password.

## Automazioni

Gli endpoint di manutenzione sono pubblici ma protetti da una **cron key**
(Impostazioni > Generali):

| Endpoint | Cosa fa |
|---|---|
| `GET /cron/recur/<key>` | genera le fatture ricorrenti scadute |
| `GET /cron/sdi_poll/<key>` | importa le ricevute SdI dalla casella PEC |
| `GET /cron/digest/<key>` | email settimanale con le scadenze |
| `GET /cron/backup/<key>` | dump del database in `writable/backups` |
| `GET /cron/reminders/<key>` | solleciti automatici delle fatture scadute (opzionali, spenti di default) |

Il runner lancia anche due comandi CLI: `php spark backup:verify` prova ogni
giorno il ripristino dell'ultimo dump e `php spark email:prune` elimina le righe di
tracciamento email più vecchie di un anno o di documenti eliminati.

`tools/cron-runner.sh` è il modo consigliato di schedularli: una sola riga di
crontab, con timeout per job, lock contro le sovrapposizioni e log ruotato. In
alternativa `crontab.example` elenca una voce per endpoint.

La chiave si può passare anche dagli header `X-Cron-Key` o `Authorization:
Bearer <key>` (in quest'ordine, prima del parametro nel percorso): è la forma
da preferire, perché gli indirizzi finiscono nei log di accesso del webserver
mentre gli header no. Tutti gli endpoint pubblici (`/mcp`, `cron/*`,
`sdi-coop/*`, `sdi-ricezione/*`) hanno inoltre un **tetto di richieste per
IP**: 120 al minuto per MCP, 30 per i cron, 300 per lo SdI. Oltre il limite
rispondono `429` con `Retry-After`, e i tentativi con token sbagliato contano
come gli altri. Il tetto si disattiva con `app.endpointThrottle = false` in
`.env`; dietro un reverse proxy va impostato `Config\App::$proxyIPs`, altrimenti
tutti i client condividono lo stesso contatore.

I cron girano **senza sessione**, quindi senza "azienda attiva": lavorano su
tutte le aziende. Il backup richiede `pg_dump` o `mysqldump` e `exec()`; i
dump sono dati fiscali in chiaro e non vanno lasciati sotto la document root.

## Email e coda di lavoro

- **Email e mittenti**: casella di sistema (notifiche, reset password, SdI di
  ripiego) e casella PEC per il canale SdI, scelte per azienda.
- **Tracciamento aperture**: le email di fatture e preventivi portano un pixel
  invisibile e la pagina del documento mostra gli invii con data, destinatario
  e prima apertura; nelle liste fatture e preventivi una nota sotto il numero
  dice se l'ultimo invio è stato aperto. Il dato è indicativo — chi blocca le
  immagini non carica il pixel, e alcuni client le scaricano in anticipo — e si
  spegne da **Email e mittenti**. L'IP è salvato in forma anonima, lo user
  agent non viene memorizzato; il cron settimanale elimina le righe più vecchie
  di un anno e quelle di documenti eliminati (`php spark email:prune`). Ogni email che porta il pixel mostra in fondo un'informativa per il destinatario — cosa viene registrato, come è anonimizzato l'IP e per quanto tempo è conservato — ripetuta anche nella versione testuale; le email senza tracciamento restano senza.
- **Template email**: testi e segnaposto per invio documenti, solleciti e
  notifiche. Si modificano da Impostazioni senza toccare il codice.
- **Coda**: esiste l'infrastruttura (Redis, `php spark queue:work` e
  `queue:status`), ma oggi **nessuna funzione accoda lavori**: email e
  documenti partono subito, senza worker.

## Da sapere

- Un utente cliente non è un amministratore con meno voci di menu: è un
  perimetro diverso, con le proprie pagine.
- La cron key e la chiave MCP non vanno nel repository né in un file
  servibile dal web; rigenerarle è la via per revocare un accesso.
