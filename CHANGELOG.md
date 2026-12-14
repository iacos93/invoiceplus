# Registro delle modifiche

Le versioni seguono [Semantic Versioning](https://semver.org/): la patch sale
per le correzioni, il numero minore quando cambia qualcosa di visibile. Il
progetto è ancora in sviluppo (0.x), quindi il maggiore resta 0.

Le regole per scrivere le voci e preparare una release sono in
[docs/changelog.md](docs/changelog.md).

## [Non pubblicata]

### Aggiunto
- **Codice cliente generato (CLI001, PA001 per le PA).** Ogni cliente ha ora un suo codice, generato alla creazione e modificabile dalla scheda: prefisso CLI per aziende e persone fisiche, PA per le pubbliche amministrazioni, progressivo unico dentro l'azienda attiva. Sostituisce l'id grezzo finora mostrato nella scheda; a chi esisteva già lo assegna la migrazione con lo stesso schema. Il codice sta nella scheda, nella colonna dell'elenco — da cui si può anche ordinare — e nella ricerca globale, e lo trova pure la ricerca dei clienti. Lasciarlo vuoto in creazione lo fa generare; in modifica un valore vuoto non lo cambia.
- **Righe lette anche dalla quietanza già allegata.** Aprendo un F24 con quietanza allegata ma senza tributi salvati, la sezione Tributi si mostra compilata dal PDF già conservato — con data e protocollo nei campi — invece di restare vuota; se il PDF non si lascia leggere, la scheda dice perché (scansione senza testo, sezioni non riconosciute) invece di tacere. Le righe compaiono per la sola vista e si salvano solo salvando la delega; quelle già salvate non vengono mai rilette.
- **Quietanza letta nel modulo F24.** Scegliendo il PDF della quietanza nella scheda della delega, i tributi con anno e importi a debito/credito, l'importo totale, la data di versamento e il protocollo si compilano dal documento — le righe solo se il loro saldo torna al centesimo con il totale, come nell'importazione — e si possono correggere prima di salvare; lo stesso ripiego vale al salvataggio quando la lettura dal vivo non è partita. Nella sezione Documenti del modulo, modello e quietanza già allegati hanno ora i pulsanti con icona «Scarica» e «Visualizza nel browser».
- **Documenti F24 scaricabili e apribili nel browser.** Nella pagina «Importa quietanze» l'esito di ogni file caricato e l'elenco delle quietanze da abbinare hanno i pulsanti «Scarica» e «Visualizza nel browser», e la stessa coppia sta nella scheda della delega (modello e quietanza) e nell'elenco F24: la quietanza si controlla senza scaricarla sul disco, in una scheda nuova che lascia la pagina com'è. La visualizzazione serve il file con `Content-Disposition: inline`, dietro autenticazione e perimetro azienda come il download; solo PDF e immagini si aprono nel browser, gli altri tipi restano un download.
- **DDT creato insieme alla fattura.** Nel form della nuova fattura la spunta «Crea anche il DDT» fa nascere il documento di trasporto con le stesse righe — senza prezzi, perché il DDT descrive cosa viaggia — e già collegato alla fattura, nella stessa transazione: se una delle due scritture viene rifiutata non resta né una fattura senza DDT né un DDT senza fattura. Il DDT nasce senza serie, così la numerazione delle fatture non salta: serie e dati di trasporto si completano dalla sua scheda.
- **Prima nota su tutti i conti insieme e filtro entrate/uscite.** Il conto si sceglie nella testata della card, con saldo e numero di movimenti: da «Tutti i conti» si passa a un conto solo senza perdere periodo e filtro. La tabella aggregata ha la colonna Conto con un unico saldo progressivo, e «Tutto / Entrate / Uscite» filtra le righe senza alterare i totali.
- **«Scegli documento» in Riconciliazione.** Quando il movimento non ha candidati utili — per esempio cita «fatture 80 e 81» ma la banca scrive un nome diverso — si può cercare una fattura o una spesa esistente per numero, cliente o fornitore e abbinarla come fa il pulsante «Abbina». La ricerca resta nell'azienda attiva.
- **Note fiscali sul PDF e nell'anteprima della fattura.** In fondo al documento, sotto note e condizioni, compaiono le diciture che riguardano quella fattura e non le altre: la nota «Questa fattura applica lo Split Payment…» solo con esigibilità IVA «S», e la nota «Documento privo di valenza fiscale…» solo quando lo SdI ha davvero la fattura — una ricevuta di consegna, un invio automatico partito o una fattura importata da un altro gestionale — mai dopo uno scarto o su un invio manuale ancora senza esito, dove l'originale telematico non esiste. Sono testi calcolati alla stampa, non scritti nelle condizioni del documento, quindi una fattura già emessa non se li porta dietro se cambia la trasmissione; la proforma non le ha. Anteprima e PDF escono dallo stesso modello, quindi dicono la stessa cosa.

### Modificato
- **Riconciliazione: lo stesso movimento con un'altra causale non entra due volte.** Lo stesso mese scaricato da due canali — l'estratto della banca e l'export dell'app, o due formati diversi — scrive la stessa operazione con causali diverse («… - MILANO» e «… — Acquisto online»), e il controllo dei doppioni, che confronta anche la causale, le importava entrambe: le uscite finivano contate due volte nel saldo del conto e in prima nota. Ora un movimento con stesso conto, giorno e importo di uno già presente non si importa, e il messaggio dell'import dice quali sono stati tenuti fuori e con quale causale erano già in archivio (avviso giallo, non più verde). Due operazioni vere dello stesso importo nello stesso giorno restano due: si salta solo un arrivo per ogni movimento già presente, e quelle nuove dello stesso file si importano tutte.
- **Prima nota: conto e tipo di movimento sono i menu dei filtri, come nelle altre liste.** Prima il conto era una tendina che si inviava da sola al cambio e il tipo una striscia di tre pulsanti; ora sono due menu nella testata della card, con il valore scelto sul pulsante e, sul telefono, chiusi dietro «Filtra». Il pulsante del periodo si chiama «Applica», per non avere due «Filtra» uno sotto l'altro.
- **Riconciliazione: gli incassi di fatture del gestionale precedente si riconoscono.** Quando la causale cita una fattura con la sua data («Fatt. n. 109 del 11-12-2025») e quella data è anteriore alla prima fattura in archivio, la riga dice «Fattura del 11/12/2025, precedente all'archivio» invece di «Nessun documento corrispondente», e «Classifica» arriva con l'etichetta «Incasso fatture 2025» già scritta. Gli incassi di fatture presenti in archivio si abbinano come prima.
- **Riconciliazione: i comandi di ogni movimento cadono sempre nello stesso punto, tutti disegnati come pulsanti.** «Prima nota», che c'è solo sulle uscite, stava in mezzo ai comandi e spostava di una posizione «Classifica» ed «Elimina» da una riga all'altra: ora apre la fila, e «Scegli documento», «Classifica» ed «Elimina» (o «Annulla abbinamento») sono allineati in tutta la lista. I quadrati di sola icona hanno sempre bordo e fondo, invece di comparire solo al passaggio del mouse sulla riga: accanto a «Prima nota», disegnato, sembravano icone sparse e non comandi. «Scegli documento» è secondario anche quando non c'è una proposta, così il blu resta all'«Abbina» di un riscontro vero e la lista non è più una colonna di blocchi blu. Sul telefono «Prima nota» diventa un quadrato come «Classifica» e i quattro comandi delle uscite stanno su una riga, mentre prima il cestino ne occupava una da solo.
- **Riconciliazione: la colonna dei comandi non viene più tagliata al bordo della card.** La traccia della colonna azioni misurava `minmax(342px, 42%)`: il minimo era scritto a mano sotto il peso reale dei pulsanti (due di testo, due quadrati di sola icona, divisore e rientro: ~355px) e il massimo cresceva con la card, lasciando un vuoto sempre più largo prima di comandi parcheggiati al bordo — e dove il 42% si risolve in modo più stringato i comandi sforavano la traccia e la card li tagliava. Ora il minimo è il contenuto stesso (`min-content`: la traccia non può essere più stretta di ciò che contiene) e il massimo è fisso a 24rem, quindi il vuoto resta lo stesso a ogni larghezza e la descrizione riprende la larghezza che il 42% le rubava. Con quel minimo, però, contava anche la proposta: dove i documenti candidati erano più d'uno la tendina misurava quanto la voce più lunga — documento, importo e tutti i motivi — e la colonna arrivava a mille pixel, la descrizione spariva e i comandi uscivano dalla card. Ora la proposta parte larga zero e prende lo spazio che resta, e con più candidati ha la stessa casella della proposta singola: nella tendina documento e importo, sotto il perché della voce scelta, che cambia con la scelta insieme al peso del pulsante «Abbina» (attenuato quando il documento regge sul solo importo).
- **Suggerimenti sui pulsanti con la veste dell'app.** I comandi a sola icona (copia, preferito, chiudi, espandi…) e quelli la cui etichetta non dice tutto (gli export, «Non caricare», il cestino delle righe) mostravano il `title` nativo del browser: lento, senza tema e muto da tastiera. Ora il suggerimento è il tooltip Bootstrap già stilizzato nel tema, acceso anche dal focus e sulle righe aggiunte dopo il caricamento (righe documento, voci fiscali, campo file e navigazione del datepicker), con il `title` che resta nel markup come riserva senza JavaScript. Le frecce del calendario dicono il mese che aprono, quelle della dashboard si scambiano nome e suggerimento con lo stato («Espandi»/«Comprimi», «Mostra il grafico»/«Nascondi il grafico») e le × delle modali sono uniformate a «Chiudi». I pulsanti con l'etichetta completa («Salva», «Elimina le rate») non hanno suggerimento: ripeterla sarebbe rumore.
- **Elenchi fatture e spese: «Da incassare» e «Da pagare» invece di «Saldo».** La voce balance del riepilogo in testa, l'intestazione di colonna (e l'ordinamento, nelle fatture) e il nome nel piede dei totali dicono che cosa è la cifra: il residuo ancora aperto — da incassare dal cliente, da pagare al fornitore — non il saldo di un conto, che nelle spese si leggeva anche al contrario. Gli importi non cambiano; il nome lo passano le due liste ai partial condivisi, che per le altre restano sul generico.
- **Riconciliazione: riepiloghi riferiti all'intero filtro.** La lista dei movimenti è paginata e usa il piè standard; conteggio, movimenti da abbinare, entrate e uscite restano calcolati sull'intero filtro di stato e anno, non sulle sole righe visibili. «Elimina tutti» rispetta l'anno scelto e la conferma lo specifica.
- **«Utile e imposte» senza «Registra F24».** Il pulsante nella card «Stima imposte» è stato rimosso: la cifra stimata resta nel prospetto come riferimento per l'accantonamento, e la delega si registra dalla sezione F24.
- **Elenco F24: i comandi del documento separati.** Nella colonna Documenti «Scarica» e «Visualizza nel browser» stavano dentro un `.btn-group`, con gli angoli in comune: sembravano le parti di un solo comando segmentato. Ora sono comandi distinti — quadrati di sola icona da 30px (44 sul tocco) con 6px fra loro, due per il modello e due per la quietanza — e la colonna Documenti si ferma a 196px, senza far scorrere orizzontalmente la tabella dentro la card.
- **Scheda F24: i totali delle righe in una striscia, non una riga di testo.** Sotto i blocchi dei tributi il saldo era una riga sola allineata a destra («Saldo: 2.034,76») senza le due somme da cui nasce, e con i crediti in eccesso il numero restava 0,00 senza dire perché. Ora c'è una striscia con «Totali delle righe» e le tre cifre — a debito, a credito, saldo — che compare appena una riga ha un importo e si aggiorna mentre si scrive; l'avviso «I crediti superano i debiti.» sta sotto la striscia invece di essere appeso al saldo. La testata continua a mostrare il totale della delega, cioè il saldo.
- **Allegati F24 riassunti con stato e protocollo.** Nella sezione Documenti il modello e la quietanza già salvati mostravano solo un segno di graffetta con «File già allegato», accanto al campo che serve a sostituirli. Ora ognuno ha il proprio riepilogo — «Allegato salvato», con il protocollo della quietanza in mono — e i pulsanti «Scarica», «Anteprima» e «Rimuovi»; le due etichette portano l'icona del documento (graffetta per il modello, ricevuta per la quietanza), così i due campi non si distinguono solo dal testo. Il riquadro dei documenti riusa la griglia dei campi dell'app: due colonne sugli schermi larghi, una sul telefono.
- **Tributi: i campi occupano la larghezza della riga.** Il codice tributo aveva una misura fissa di 208px e tutto lo spazio che avanzava finiva nella colonna del cestino: a 1280 restavano 90px di vuoto fra il campo «A credito» e il pulsante, sotto campi larghi la metà della tabella. Ora le quattro colonne dei campi si dividono la larghezza e l'ultima si ferma al cestino (colonna da 41px, 19px di stacco dal campo): la riga si legge da sinistra a destra senza salti e il pulsante resta a filo del bordo destro.
- **«Salva» non si taglia più sul telefono.** Nella testata il gruppo dei pulsanti poteva stringersi sotto la misura del loro testo e a 393px il pulsante verde usciva mozzato di 2px, con l'etichetta incompleta. Ora totale e azioni non si stringono: quando non ci stanno vanno a capo, come già faceva la testata.
- **Scheda F24: la delega nel titolo e il totale in testata.** La barra dice ora «F24 del 02/10/2026» — o «Nuovo F24» — e porta accanto a Salva il totale della delega, che segue le righe dei tributi mentre si scrivono: scorrendo fino in fondo si sa ancora quale delega si sta guardando e quanto vale, senza risalire al campo Importo. I sei campi dei «Dati della delega» stanno su tre colonne quando lo schermo è largo abbastanza, invece di allargarsi a mezzo metro per una data; la «i» accanto a Importo spiega che con dei tributi in elenco è il saldo delle righe, e il periodo suggerisce anche il formato che scrive l'importazione («10/2026»).
- **Tributi F24 ridisegnati.** La sezione è ora una pila di pannelli per tipologia — Erario, INPS, INAIL, Regioni, IMU, Altri enti — ognuno con il titolo e «Aggiungi tributo» in testa; le righe sono una tabella di campi compatti, con gli estremi identificativi sotto il codice, anno e importi subito dopo il codice e il cestino al bordo destro della tabella. Su telefono ogni riga resta una scheda con l'etichetta sopra ogni campo. Così codice e anno non si allargano più con la finestra, e un blocco senza righe resta un titolo con il suo comando invece di una testata di colonne sul vuoto.
- **Estremi identificativi correggibili.** La matricola INPS o INAIL sotto il codice tributo è ora un campo, non più testo in sola lettura: la quietanza continua a compilarla, e chi la trova letta male la corregge prima di salvare. Resta facoltativa e viaggia con la riga.
- **Debito e credito nell'elenco F24.** L'elenco mostra per ogni delega i totali a debito e a credito delle sue righe tributi, tra il periodo e l'importo, con i totali dell'elenco in piè di tabella: si vede quanto si è versato e quanto si è compensato senza aprire la scheda. Una delega senza righe resta col tratto, come per i documenti assenti.
- **Dati della delega compilati dalla quietanza quando mancano.** Ovunque la quietanza viene letta — scelta del file nel modulo, salvataggio, riapertura della scheda con ricevuta allegata, importazione e abbinamento manuale — i campi vuoti dei «Dati della delega» si riempiono dal documento e quelli già scritti non si sovrascrivono mai: scadenza presunta uguale alla data di versamento, periodo il suo mese, conto di addebito ricavato dalla filiale ABI/CAB stampata in quietanza quando in azienda c'è un unico conto con quell'IBAN.
- **Estremi identificativi sulle righe dei tributi.** Le righe lette dalla quietanza conservano gli estremi identificativi della colonna del dettaglio (la matricola INPS o INAIL, posizione assicurativa compresa del suffisso): nel modulo si leggono sotto il codice tributo e si salvano con la delega, così la causale dice anche su quale posizione si è pagato.
- **Tributi raggruppati per sezione nel modulo F24.** La sezione Tributi è ora divisa in blocchi per tipologia — Erario, INPS, INAIL, Regioni, IMU, Altri enti — come nel dettaglio della quietanza dell'Agenzia: le righe lette dal PDF finiscono nel blocco della loro sezione, che si salva con la delega, e «CF» o «902026|P» si leggono per quello che sono. La causale INAIL si mostra completa del suffisso dopo «|» e, quando il periodo è vuoto nella stampa, l'anno si ricava dal suffisso dell'estremità identificativa; le righe già registrate vengono classificate dal codice (quattro cifre all'Erario, causale in lettere all'INPS, causale lunga o col suffisso all'INAIL).
- **Pulsante «Prima nota» direttamente sul movimento.** In Riconciliazione la spesa senza fattura stava in fondo al pannello di «Classifica», dietro un pulsante con la sola icona delle etichette: ora ogni uscita da abbinare ha il suo pulsante, che apre il modulo con fornitore e categoria.
- **«Scegli documento» mette davanti il documento più probabile.** La finestra ripete in testa il movimento che si sta abbinando; ogni documento mostra data, importo e stato (da saldare, residuo, saldato, importo uguale). Prima vengono quelli che corrispondono alla ricerca, con lo stesso importo e ancora aperti; quelli già coperti da un altro movimento stanno in fondo e non si possono scegliere.
- **Prima nota: export CSV nel piè della card.** Il pulsante «Esporta CSV» è passato dalla testata della pagina al footer della lista, accanto al selettore delle righe e al pager, come nelle altre liste; segue la vista e i filtri attivi.
- **Nome e importo abbinano da soli in Riconciliazione.** Prima serviva il numero del documento nella causale: un addebito con fornitore e importo esatti restava «Solo importo» e andava confermato a mano. Ora il nome del cliente/fornitore nella causale è un segnale forte quanto il numero, purché l'importo chiuda esattamente il residuo e nessun altro documento con lo stesso nome chiuda lo stesso importo. Quando c'è solo l'importo con un nome diverso la proposta resta debole e va verificata.
- **«Scegli documento» mostra subito i documenti plausibili.** All'apertura cerca già la prima parola utile della causale e i documenti con lo stesso importo del movimento, ordinando prima quelli che corrispondono per nome o numero e segnalando «Solo importo» quelli trovati per la sola cifra.
- **Hover sulle icone della sidebar: ingrandimento invece di spostamento.** Al passaggio del mouse l'icona della voce si ingrandisce appena attorno al suo centro invece di scivolare di 2px verso il testo: la colonna dell'icona, la riga e il testo restano al loro posto e si muove solo il segno.

### Corretto
- **Prima nota: in «Tutti i conti» il filtro Entrate o Uscite non cambia più il saldo.** Il saldo progressivo si ricalcolava sulle sole righe mostrate: con «Uscite» il saldo finale perdeva le entrate e con «Entrate» le uscite, mentre sul conto singolo il filtro sceglieva soltanto le righe. Ora il saldo di ogni riga e quello finale sono gli stessi con e senza filtro.
- **La rotazione dei log non cancella più il segnaposto di `writable/debugbar`.** Eliminava ogni file della cartella più vecchio di quattordici giorni, compreso `index.html`, che sta nel repository: l'albero del server risultava modificato e il deploy successivo si fermava. Ora toglie solo i file scritti dalla toolbar (`debugbar_*.json`).
- **Riconciliazione: il piè dell'elenco dei movimenti ha di nuovo sfondo, filetto e rientro.** «Righe per pagina» e il pager stavano incollati al bordo sinistro, sotto l'ultima riga, senza la fascia che chiude gli altri elenchi: lo stile del piè di card valeva solo dentro una card, e i movimenti stanno in una sezione.
- **F24: i tributi di INPS, INAIL, Regioni, IMU e altri enti si scrivono anche a mano.** Un blocco di sezione nasceva solo dalla quietanza letta: senza, il modulo offriva soltanto l'Erario, e un contributo INPS o l'IMU scritti a mano si salvavano come tributi erariali. Sotto i blocchi c'è ora «Aggiungi sezione», che propone le sezioni non ancora presenti e mette il blocco al suo posto nell'ordine della quietanza; il blocco Erario vuoto di partenza lascia il posto alla sezione scelta e torna nel menu.
- **F24: niente più vuoto fra l'importo a credito e il cestino.** Le colonne dei tributi sommavano l'88% della tabella e il resto andava alla colonna del cestino, larga 131px a 1440 con 90px vuoti prima del pulsante. Ora è la colonna del codice a prendere lo spazio che avanza, e il cestino sta subito dopo il campo.
- **Elenco F24: il piè non mostra «0,00 €» di debito e credito quando nessuna delega ha righe tributi.** Le celle delle righe dicevano «—» e il totale sotto diceva zero, come se si fosse versato e compensato niente: ora il piè segue le celle.
- **Riconciliazione: un movimento non paga più un documento oltre il suo residuo.** L'abbinamento creava l'incasso senza la verifica che il form dei pagamenti fa sempre: un bonifico pari al totale di una fattura già pagata in parte, o di una in split payment (dove la PA versa l'imponibile), la faceva risultare pagata più del dovuto; su una spesa l'eccedenza veniva lasciata cadere e il movimento risultava abbinato per intero, sparendo in parte dalla Prima nota. Ora l'abbinamento si ferma e dice di quanto il movimento supera ciò che resta da saldare, e le proposte confrontano un documento aperto solo con il suo residuo: totale e dovuto valgono soltanto per un documento già saldato, a cui il movimento si collega come prova.
- **Riconciliazione: una fattura in split payment già saldata si collega al bonifico della PA.** Il bonifico (l'imponibile) veniva confrontato con il totale della fattura e rifiutato come «inferiore ai documenti già saldati». Un documento saldato ora pesa quanto ha incassato o pagato davvero, anche nel controllo che impedisce di collegarlo due volte.
- **Le lettere con discendente non si vedono più tagliate nei campi.** Nei campi di una riga — date («gg/mm/aaaa»), importi, testo libero e ricerca globale — le lettere g, j, p, q e y uscivano piatte sul bordo inferiore: Safari ritaglia il testo di un input sul piano della discendente dichiarata dal font, e quella di Epilogue, ritoccata per centrare le maiuscole, arrivava a 288 mentre i glifi scendono a 467. Ora ascendente e discendente del carattere servito coprono i glifi estremi tenendo le maiuscole dov'erano (la baseline non si sposta a nessun `line-height`, così pulsanti e righe non cambiano posizione) e il totale li copre anche nei campi dove il vecchio rimedio CSS non arrivava.
- **Riconciliazione: la tabella dei movimenti rilegge allineata e i pulsanti hanno una gerarchia.** Le righe avevano larghezze al contenuto: importo e comandi partivano da un punto diverso a seconda della cifra, «Nessun documento corrispondente» stava accanto ai pulsanti e li spingeva su una seconda riga, e i quattro comandi erano tutti riquadri bordati uguali. Ora le colonne hanno misure fisse con intestazione (Data, Descrizione, Importo), lo stato sta sotto la causale, «Scegli documento» è il pulsante primario quando non c'è una proposta (come «Abbina» quando c'è) e i quadrati di sola icona — Classifica, Annulla abbinamento, Elimina — si disegnano solo sulla riga sotto il puntatore, come «Opzioni» delle altre liste. Con una proposta la casella del suggerimento va su una riga propria, leggibile per intero.
- **Spese in inversione contabile: l'IVA autoliquidata è segnata con l'autofattura collegata.** Le fatture con Natura N6.x e le autofatture TD17/TD18 importate tenevano l'imposta a zero sulla spesa — correttamente, perché non è un costo e non si paga al fornitore — ma il documento collegato andava creato a mano spesa per spesa, e nessuna lo era stata: nei registri IVA quelle operazioni non comparivano né a debito né a credito. Ora l'importazione crea da sé l'autofattura collegata (TD16 in bozza per gli acquisti N6.x, già inviata per TD17/TD18/TD19 letti dall'XML), la migrazione la crea per le spese già in archivio e la lista spese mostra il collegamento; importi, totale e pagato della spesa non cambiano.
- **Riconciliazione: abbinamenti coerenti con verso e stato.** Un'entrata abbina fatture positive o note di credito di spesa; un'uscita abbina spese positive o note di credito emesse. La selezione manuale esclude bozze e documenti col verso sbagliato, e il servizio applica lo stesso controllo anche agli abbinamenti inviati direttamente.
- **Riconciliazione: la data nella causale distingue gli omonimi.** Una causale che cita numero e data del documento («fatt. n. 80 del 24-08-2025») identifica un documento preciso: la proposta di abbinamento ora esclude i documenti con lo stesso numero ma un'altra data — anche più vicini al movimento o con lo stesso importo, come capita con i servizi che si ripetono ogni anno — e non conta come citazione il numero di un documento datato dopo il movimento, che alla data del pagamento non esisteva ancora. Lo stesso vale quando la causale cita il numero completo con un anno diverso da quello del documento. Il documento indicato dalla causale mostra «data del documento nella causale» fra i motivi della proposta, e l'omonimo non blocca più l'abbinamento automatico di quello giusto.
- **Form utente: il pannello Sicurezza allo stesso passo delle altre schede.** Stava a 28px dall'ultima scheda del form invece che a `--ip-card-gap` (12px) come le altre: il suo margine superiore, 16px scritti a mano, si sommava al margine inferiore della scheda sopra, che chiude il form. Ora lo stacco viene da una sola fonte — quel margine inferiore, dal token — e il pannello non ne aggiunge un altro; il controllo di impaginazione lo misura sulla scheda di un utente esistente.
- **Il salvataggio F24 subito dopo la lettura di una quietanza non è più respinto per CSRF.** La lettura della quietanza è una POST come le altre e rinnovava il token, mentre il modulo aperto continuava a mandare quello vecchio: dopo aver scelto il PDF, «Salva» si fermava con «La pagina era rimasta aperta troppo a lungo o è stata inviata due volte». Ora la lettura restituisce il token nuovo nel JSON (`csrf`, da `csrf_hash()`) e lo script del modulo lo rimette nel campo nascosto prima del salvataggio; la deroga al rinnovo resta solo per l'anteprima di un modello email, che una pagina può chiedere due volte di fila.
- **La deroga al rinnovo del token CSRF vale per la richiesta sola.** `CsrfFilter` spegneva `config('Security')->regenerate` e non lo riaccendeva: la configurazione è un'istanza condivisa, quindi dopo la prima anteprima di un modello nessun POST dello stesso processo rinnovava più il token — e la suite passava solo per quello stato lasciato in giro, mentre `F24ReceiptImportTest` lanciato da solo falliva. Ora il valore si legge prima della deroga e si rimette in `finally`; la prova `testParseReceiptRestituisceIlTokenPerIlSalvataggio` porta il cookie CSRF come il browser e controlla che il rinnovo resti acceso.
- **Ricerca globale: anche la scheda fornitore.** Dalla barra in alto un fornitore si trovava solo come spesa che lo citava come testo libero, mai come anagrafica: ora il gruppo «Fornitori» porta alla sua scheda, e lo si cerca per nome, partita IVA, codice fiscale, email e telefono. Il segnaposto del campo elenca anche i fornitori.
- **Spazi tra le card uniformi nelle schede di cliente e fornitore.** Nella scheda anagrafica ogni blocco distava dal vicino una misura diversa: 12px fra tessera e riepilogo, 16px fra le righe di card e dalla card dell'accesso al portale, 24px fra le piastrelle del riepilogo, 18px sotto la barra delle schede — e in più il rientro della tessera anagrafica era 24px contro i 18px del corpo delle card, così la colonna dei codici non chiudeva sullo stesso filo delle piastrelle del riepilogo. Ora in tutta la scheda il passo è `--ip-card-gap` (12px), in verticale e in orizzontale, colonne impilate sul telefono comprese, e il rientro della tessera è quello del corpo delle card.
- **Campo file: si apre da tutto il riquadro e ha l'altezza degli altri campi.** Cliccare il nome del file — o lo spazio attorno — non faceva nulla, benché il riquadro abbia il cursore a mano: il selettore lo apriva solo «Scegli file». Ora risponde tutta l'area (la «×» conserva il suo gesto). Il riquadro è anche alto 36px, con testo 13px e angoli da 4, come le date e gli importi accanto: prima era 43,5px con testo 14 e sembrava un controllo di un'altra famiglia. Vale per ogni campo file dell'app: quietanze F24, loghi, importazioni.
- **Il cestino dei tributi F24 è un quadrato.** Era un rettangolo di 36,5 × 30 con il rientro della sagoma comune dei pulsanti: ora è un quadrato da 30 come gli altri comandi di sola icona, da 44 sotto il dito, e sul telefono la colonna della riga lo segue invece di lasciarlo sbordare.
- **Il cambio d'anno resta sulla pagina aperta.** Dopo una navigazione senza ricaricare il documento (menu laterale, liste, schede), scegliere l'anno nella topbar riportava alla pagina da cui si era arrivati — quella dell'ultimo caricamento completo — invece di restare dove si stava guardando. La topbar non viene ridisegnata da una navigazione parziale, e il campo che dice dove tornare veniva riallineato solo per i form della barra laterale: ora segue anche il menu dell'anno, quindi l'anno cambia sulla pagina aperta.
- **Pulsante × dei campi file senza più l’aspetto nativo del browser.** La «×» che svuota un campo file è un `<button>` vero e nel CSS non aveva né sfondo né bordo dichiarati: Safari ci disegnava sopra il suo pulsante nativo — scatoletta grigia con ombra, diversa da «Scegli file» accanto e dal resto dell’app. Ora ha sfondo trasparente, niente bordo né aspetto nativo e l’anello di focus da tastiera degli altri controlli; vale per ogni campo file dell’app (quietanze F24, loghi, importazioni).
- **Tributi INAIL letti dalla quietanza, e righe non più segnate «ignorate» per errore.** Una quietanza con righe nella sezione INAIL veniva riconosciuta solo in parte: il parser non conosceva la sezione, la riga mancava e il suo saldo non tornava, quindi i tributi restavano vuoti pur essendo importo, data e protocollo letti dal documento. Ora la causale INAIL entra nelle righe senza il suffisso «|…» che la stampa dell'Agenzia ci attacca — nel modulo il codice tributo è alfanumerico — e l'anno resta vuoto quando il periodo manca nella stampa. Inoltre salvare una delega con quietanza già allegata e nessuna riga nel modulo segnava le righe come ignorate anche quando non erano mai comparse perché il PDF non si lasciava leggere: da quel momento la scheda non le rileggeva più e non avvisava più, e nessuna correzione successiva le avrebbe recuperate. Ora il flag scatta solo se le righe c'erano, lette dal PDF e mostrate nel modulo, e sono state tolte; le deleghe già segnate senza righe salvate tornano a leggere la quietanza alla prossima apertura.
- **Documenti F24 rimovibili dalla scheda.** Il modello e la quietanza allegati a una delega si possono togliere con «Rimuovi» (il file viene eliminato e il riferimento azzerato), senza dover caricare un altro file al posto.
- **Tributi delle sezioni Regioni e IMU letti dalla quietanza.** Una quietanza F24 con righe in queste sezioni — l'IRAP e le addizionali regionali, l'IMU e gli altri tributi locali — viene riconosciuta per intero: codice tributo, anno e importi a debito o a credito entrano nelle righe della delega come quelli dell'Erario e dell'INPS, quando il loro saldo torna al centesimo con il totale della quietanza. Prima queste righe non si leggevano, il saldo non tornava e i tributi andavano trascritti a mano pur essendo nel PDF; resta esclusa solo la sezione Altri enti, senza anno di riferimento, ed è lei ora a essere citata nel messaggio che invita a scriverli a mano.
- **Modulo F24: lettura quietanza più sicura e filtri visibili su telefono.** Una quietanza caricata nel modulo non sovrascrive più l'importo scritto a mano, azzera data e protocollo del documento sostituito e non fa ricomparire i tributi che erano stati cancellati di proposito. Nell'importazione quietanze, delega e tributi letti dal PDF si scrivono insieme (se il salvataggio dei tributi fallisce la quietanza resta da abbinare, senza delega a metà). L'elenco F24 mostra i filtri «Tutti / Da pagare / Pagati» anche su telefono e le icone di scarico e visualizzazione hanno nome e dimensione da pulsante.
- **Reimportare un estratto conto non ricrea i movimenti se la causale cambia ordine.** L'impronta anti-duplicato dei movimenti bancari comprendeva la descrizione così com'era scritta: lo stesso estratto esportato in due formati, con controparte e causale invertite («Fornitore — Fattura 12» e «Fattura 12 — Fornitore»), produceva una copia di ogni riga. Le copie tenevano occupati i documenti nella Riconciliazione, che li mostrava come «Già abbinato» e non li lasciava scegliere. Ora la descrizione conta per le parole che contiene, non per l'ordine né per la punteggiatura; le impronte già salvate vengono riallineate dall'aggiornamento. I doppioni già presenti non si cancellano da soli: vanno eliminati dalla Riconciliazione, oppure restano segnalati nel log.
- **Il regime fiscale segue davvero la forma dell'azienda.** La tendina offriva tutti i codici dell'Allegato A a qualunque forma; il primo filtro lasciava però al forfettario i regimi speciali IVA, che non può adottare, e continuava a proporre codici che nessuna delle forme previste usa. Ora il forfettario ha il solo RF19; l'ordinario e le società hanno RF01 e gli altri codici compatibili (RF04–RF15, RF17, RF18, RF20), che dipendono dall'attività. RF02 (contribuenti minimi, non più accessibili), RF16 (IVA per cassa della P.A., una regola delle fatture alla pubblica amministrazione) e RF21 (forfetario di APS e ODV, ammesso dall'11 gennaio 2027) non compaiono più in nessuna forma. Un codice rimasto da una forma precedente torna automatico — RF19 o RF01 — con un avviso al salvataggio, e anche il tracciato XML lo scarta se non vale per la forma. La voce «Automatico» dice il codice che uscirà davvero («Automatico (RF01)» su una società, «Automatico (RF19)» sul forfettario) ed è una voce dell'elenco come le altre: dopo aver scelto un codice si può tornare indietro senza ricaricare la pagina.
- **Un'azienda creata e mai usata si può eliminare.** Le quattro serie di numerazione create insieme all'azienda contavano come «righe collegate», quindi nessuna azienda si poteva eliminare, nemmeno una appena aggiunta per errore. Ora le serie che nessun documento usa vengono eliminate con l'azienda, nella stessa operazione; e quando l'eliminazione è rifiutata il messaggio dice che cosa la blocca (per esempio «clienti: 3, fatture: 12»).
- **La pagina «Sei offline» ha l'aspetto dell'app.** Usava il carattere di sistema, un pulsante più grande degli altri e seguiva solo il tema del sistema operativo. Ora usa Epilogue (dalla cache, se l'app è già stata aperta), i colori e il pulsante dell'app dentro una card, segue il tema scelto nell'app e si ricarica da sola quando la connessione torna.
- **«Genera» non crea più una chiave MCP inutile quando `mcp.key` è nell'`.env`.** La pagina dell'integrazione mostrava la nuova chiave e aggiornava lo snippet del client, ma il server continuava a confrontare quella dell'`.env`: i client configurati non si collegavano e non c'era modo di capirlo. Ora il pulsante è disabilitato, il testo di aiuto dice dove va cambiata la chiave e la richiesta di rigenerazione viene rifiutata anche se chiamata direttamente.
- **Bonifici che saldano più fatture, anche se una è già pagata.** I numeri brevi dopo «nrr.» in serie («80 e 81») ora sono riconosciuti, e una fattura già saldata citata in causale conta come importo già coperto: il pagamento non finisce tutto sul residuo aperto, sovrappagandolo.

## [v0.38.3] — 2026-12-09

### Corretto
- **Riepilogo in testa alle pagine sempre alla stessa distanza.** La striscia dei totali (Prima nota, Riconciliazione, Progetti, IVA, scadenzario, report) stava a 12, 24, 26, 28, 30 o 32px da quello che aveva sopra, perché il suo spazio interno si sommava ai margini della pagina e dei blocchi vicini. Ora sta al margine della pagina sotto la testata e a 12px, come fra due card, dopo un altro blocco. Il test di impaginazione lo controlla.

## [v0.38.2] — 2026-12-09

### Corretto
- **Stesso spazio sopra e ai lati delle card.** Sopra la prima card c'erano 16px (10 sotto le schede, 12 in Pagamenti, 40 nel Magazzino) contro i 20 dei lati. Ora sono 20 sopra e ai lati, 16 sul telefono, da un solo valore. Il test di impaginazione lo controlla su ogni pagina.
- **Cambiare anno o azienda riapre la pagina in cima.** La pagina riprendeva lo scorrimento di prima, come dopo un'azione su una riga, e in più scendeva da sola di circa 55px a ogni caricamento completo, perché il focus su contenuto la portava sotto la barra in alto.

## [v0.38.1] — 2026-12-09

### Corretto
- **Una linea sola in fondo alle liste.** L'ultima riga della tabella disegnava la sua linea sopra quella del piè con pager ed esportazioni, e si vedevano due righe parallele. Senza piè, la stessa linea si sommava al bordo della card e tracciava una curva dentro l'angolo arrotondato. Ora l'ultima riga non ha linea quando chiude la card. Una lista seguita da un'altra sezione nella stessa card, come nel Magazzino, la tiene. Il test di impaginazione controlla ogni card.
- **Le liste ricordano pagina e posizione dopo un'azione.** «Non caricare» nel Magazzino, il carico di una fattura, le eliminazioni e i comandi in blocco riaprivano la lista dalla prima pagina e dall'alto. Ora il ritorno riprende pagina, righe per pagina, filtri e ordinamento che si stavano guardando, e la pagina torna allo stesso punto. Aprire la lista dal menu la mostra ancora dall'inizio. Nel Magazzino, inoltre, il pager delle fatture da caricare riportava in cima alla lista dei prodotti: ora si ferma sulla sua sezione.
- **Pulsanti della testata più piccoli sul telefono.** Sul tocco i comandi in alto nella pagina erano disegnati a 44px, e «Personalizza finestre» in Bacheca occupava metà della riga accanto al titolo. Ora sono quadrati da 30px come sul computer, «Personalizza finestre» mostra solo l'icona, e l'area che risponde al dito resta di 44px grazie a un margine invisibile attorno al pulsante.

## [v0.38.0] — 2026-12-09

### Corretto
- **Ogni testo sulla scala dei corpi.** Un controllo su tutte le pagine nei due temi (contrasto, distanza fra le card, raggi, rientri, corpi) ha trovato testi fra due gradini della scala: importi a 11,7px con l'opzione «Importi a spaziatura fissa», che usava anche Menlo/Consolas al posto del mono dell'app; titolo di pagina a 19,2px; cifre KPI a 30px; 11,5, 12,5 e 15px nei report; note e codici a 11,4px. Ora sono tutti su un gradino (12, 13, 14, 20 o 28px), e la testata dei filtri dei report rientra di 18px come le altre card. Il test di impaginazione segnala d'ora in poi ogni corpo fuori scala.

## [v0.37.1] — 2026-12-09

### Corretto
- **RiBa ed esito dell'import F24 come le altre liste.** Le fatture da presentare e l'esito dell'importazione delle quietanze F24 stavano in una sezione da documento, con intestazioni, righe e rientri diversi dalle liste. Ora sono nella stessa card delle altre liste; su RiBa la casella resta anche sul telefono, dove ogni fattura diventa una scheda, e IBAN e scadenza non vanno più a capo.

## [v0.37.0] — 2026-12-09

### Modificato
- **«Installa app» spiega in una finestra.** Quando il browser non propone l'installazione (incognito, Safari, Firefox), le istruzioni comparivano in un fumetto sotto il menu utente, chiuso da qualunque clic. Ora si aprono in una finestra con titolo e «Chiudi», che prende il focus e si chiude anche con Esc.

### Corretto
- **Tabelle con un solo stile.** Le intestazioni di colonna di Utile e imposte, Flusso di cassa, bilancino del Controllo di gestione, righe dei documenti e trimestri di Vendite per anno erano in maiuscoletto spaziato, a 10–11px: ora sono come quelle delle liste (12px, peso 600, iniziale maiuscola). Le stesse tabelle passano a celle di 13px con il ritmo verticale delle liste e la stessa linea fra le righe; la colonna di posizione di Vendite per cliente torna sulla scala dei corpi.
- **Spese: l'XLS segue l'ordinamento della lista.** Il file usciva sempre in ordine di data crescente, qualunque colonna fosse scelta nella lista; ora porta colonna e verso scelti, e senza una scelta segue l'ordine predefinito della lista (data, dalla più recente), come fanno già preventivi e pagamenti. L'esportazione per intervallo di date resta in ordine cronologico.

## [v0.36.2] — 2026-12-09

### Corretto
- **Spese: l'XLS rispetta Stato e Magazzino.** «Spese in XLS» esportava periodo e tipo, ma ignorava gli altri due filtri: dalla lista delle sole spese da pagare uscivano anche quelle pagate. Ora il file contiene le righe che la lista mostra.

## [v0.36.1] — 2026-12-09

### Modificato
- **Scadenze, vista Elenco: a pagine.** L'elenco stampava tutte le scadenze aperte in una volta; ora mostra una pagina per volta, con «Righe per pagina» e il pager in fondo all'ultima fascia, come le altre liste. Riepilogo in testa, numero e totale di ogni fascia contano sempre tutte le scadenze, e una pagina a cavallo di due fasce mostra il pezzo di ciascuna.

## [v0.36.0] — 2026-12-09

### Aggiunto
- **Spese: filtro «Magazzino».** Nell'intestazione della lista, accanto a Stato e Tipo, «Da caricare» lascia solo le fatture dei fornitori con righe che il carico non sa abbinare; si combina con gli altri filtri, con i totali del periodo e con le azioni di gruppo su tutte le righe filtrate.

### Modificato
- **Spese: «da caricare» nella colonna Stato.** Il rimando al carico in magazzino sta sotto lo stato del pagamento, come secondo stato della spesa, e non più sotto il numero del documento. Sotto il numero è sparita anche l'etichetta «XML», che quasi ogni riga ripeteva: l'anteprima della fattura elettronica resta nel menu della riga.

## [v0.35.3] — 2026-12-09

### Corretto
- **Scadenze, vista Elenco: colonne allineate fra le fasce.** Ogni card (scadute, entro 7 giorni, …) misurava le sue colonne, e Saldo e Opzioni cadevano in un punto diverso a ogni fascia; ora le colonne hanno le stesse larghezze in tutte.
- **Scadenze: comandi di riga a icona.** «Inserisci pagamento» ripetuto per esteso su ogni riga occupava un terzo della tabella: ora incassa, sollecita e apri sono quadrati con il nome nel titolo e per i lettori di schermo, separati e non più uniti in un gruppo.
- **Scadenze: spazio fra filtri e riepilogo.** Era di 24px, il doppio di quello fra riepilogo e card; ora è 12px come fra tutte le card.

## [v0.35.2] — 2026-12-09

### Corretto
- **Riconciliazione: il filtro «Tutti» funziona.** Puntava allo stesso indirizzo di «Da abbinare», quindi il clic non cambiava la lista; ora mostra tutti i movimenti, abbinati e no.
- **Riconciliazione: uscite in rosso.** L'icona era viola e la cifra del colore del testo, mentre il riepilogo in testa e la Prima nota le mostrano in rosso: ora sono rosse ovunque.
- **Parole delle regole senza rosa.** Il testo in `<code>` (la parola cercata da una regola, il formato dei numeratori) usava il rosa predefinito di Bootstrap, fuori dalla palette; ora segue il colore del testo, e nelle regole sta in monospazio su un fondo appena segnato, in entrambi i temi.
- **«Classifica» con l'icona.** Nel pannello di un movimento il pulsante ha l'icona, come «Registra spesa» accanto.

## [v0.35.1] — 2026-12-09

### Corretto
- **Riconciliazione: riquadri in testa staccati dalla card.** I quattro riquadri di riepilogo (movimenti, da abbinare, entrate, uscite) toccavano la card «Importa estratto conto»: ora stanno a 12px, come in tutte le altre pagine.
- **Riconciliazione: numero accanto al titolo.** Nelle sezioni «Movimenti» e «Regole» il conteggio sta accanto al titolo, come negli elenchi; prima uno finiva accanto al pulsante e l'altro in fondo alla testata. La testata dell'import non ripete più l'elenco dei formati, già scritto nella zona di caricamento.
- **Riconciliazione: eliminare una regola chiede conferma.** Ogni regola ha il cestino in un quadrato come i movimenti, con la conferma; il link «Elimina» in testo la cancellava al primo clic.
- **Esportazioni su telefono.** Sotto i 576px «Spese in XLS» e gli altri pulsanti di esportazione vanno su una riga loro, sotto «Righe per pagina»: affiancati al selettore avevano un'altezza diversa dalla sua.

## [v0.35.0] — 2026-12-09

**Da fare prima di aggiornare:** nulla; il deploy applica le migrazioni della riconciliazione (collegamenti, regole), e gli abbinamenti già fatti restano annullabili. La migrazione `RecomputeStockPending` rifà una volta il conteggio delle righe da caricare sulle spese già salvate: legge l'XML in `writable/uploads/expenses` e non tocca le spese senza XML.

### Aggiunto
- **Non caricare una fattura fornitore senza aprirla.** Nell'elenco «Fatture fornitori con righe da caricare» di Magazzino ogni riga ha il pulsante «Non caricare»: le righe ancora da abbinare si ricordano come ignorate per quel fornitore, come dalla pagina di carico, e la fattura esce dall'elenco. Le righe già abbinate o caricate non cambiano; dalla pagina di carico si può sempre tornare indietro. L'elenco ha ora le intestazioni di colonna e una linea che lo separa dai prodotti.
- **Tipologie di unità modificabili.** Da Modelli > Unità > Tipologie (pulsante «Tipologie di unità» nell'elenco Unità) i gruppi in cui le unità si dividono nei menu — Pezzi, Peso, Lunghezza, Superficie, Volume, Tempo — ora sono dati: si creano, si rinominano e si mettono in ordine, e il menu delle unità in fatture, preventivi, DDT e prodotti segue quell'ordine. «Altro» raccoglie le unità senza tipologia e resta in fondo; una tipologia usata da qualche unità non si elimina finché quelle unità non cambiano tipo. Il codice interno della tipologia non cambia mai, nemmeno rinominandola: è quello che le unità ricordano.
- **Elimina pagamento dalla scheda fattura.** Ogni pagamento nella card «Pagamenti» ha un cestino con conferma, e dopo l'eliminazione si torna alla fattura invece che all'elenco dei pagamenti. Se il pagamento era nato da un movimento bancario, il collegamento si toglie e il movimento torna da abbinare: prima restava «abbinato» a un incasso che non c'era più.
- **Riconciliazione con fatture e spese già saldate.** Un movimento dell'estratto si può collegare a un documento già pagato (per esempio una fattura importata dall'archivio come incassata) senza registrare un secondo incasso: la proposta compare con «(già saldata)» e non viene mai abbinata in automatico. Il documento si propone a un solo movimento, e annullando il collegamento non si tocca il saldo. L'importo atteso tiene conto dello split payment: per una fattura PA da 4.392 con IVA da 792, un bonifico da 3.600 corrisponde.
- **Conto predefinito già scelto all'import dell'estratto.** Nella riconciliazione il conto dell'estratto parte dal predefinito: prima restava «Nessun conto specifico», e i movimenti importati così non comparivano in Prima nota né nel saldo di nessun conto.
- **Eliminare movimenti dalla riconciliazione.** Ogni movimento da abbinare ha un pulsante con il cestino, e la testata dei movimenti un «Elimina da abbinare (N)» che li toglie tutti in un colpo, per ripartire da un nuovo estratto conto. Entrambi chiedono conferma. I movimenti già abbinati o classificati non si eliminano: hanno generato pagamenti o spese, e va prima annullato l'abbinamento.
- **Prodotto del catalogo nelle righe di fattura e preventivo.** Ogni riga ha sopra il nome un selettore del prodotto, con ricerca: scegliendolo, codice, descrizione, prezzo, IVA e unità si compilano nei campi ancora vuoti, mentre il nome scritto per il cliente resta com'è. Il prodotto scelto è il collegamento che fa scaricare il magazzino all'emissione, qualunque nome abbia la riga; vuoto vuol dire riga scritta a mano, che il magazzino non vede. Prima nel form non c'era modo di collegare un prodotto, e le fatture fatte a mano non scaricavano nulla. Il collegamento passa dal preventivo alla fattura nella conversione.
- **Avviso per le righe non collegate.** Salvando una fattura, se una riga senza prodotto porta il nome o il codice di un prodotto a magazzino compare un avviso che la nomina: non scarica, e se deve basta scegliere il prodotto nella riga.
- **Avviso scorta minima.** Ogni giorno il cron controlla i prodotti con una scorta minima e, quando uno ci scende (giacenza uguale o inferiore), scrive al titolare con l'elenco di quelli da riordinare; l'avviso parte una volta per discesa, non ogni giorno finché il prodotto resta sotto, e riparte se risale e riscende. In menu «Magazzino» mostra quanti prodotti sono sotto scorta, e la pagina Magazzino ha il filtro «Sotto scorta» per vederli soli. Se l'email non parte (nessuna casella di invio) il controllo riprova al giro dopo.
- **Resi con le note di credito dei fornitori.** Le righe riconosciute di una nota di credito fornitore (TD04, TD08) escono dal magazzino come reso, all'arrivo o dalla spesa con «Scarica reso a magazzino», con gli stessi abbinamenti e pezzi per unità delle fatture. Se la nota è solo uno sconto sul prezzo e non torna merce, basta lasciare le righe su «Non caricare». Da una nota di credito non si creano prodotti nuovi.
- **Righe da caricare segnalate.** Quando una fattura fornitore porta righe che nessun abbinamento riconosce, la spesa ha il segno «da caricare» nell'elenco spese e compare in Magazzino fra le fatture con righe da caricare, invece di fermarsi in silenzio. Una riga lasciata su «Non caricare» (servizi, trasporti, canoni) si ricorda e non viene più proposta né segnalata.
- **Confezioni e pezzi.** Nell'abbinamento di una riga fornitore si indica «Pezzi per unità»: 2 scatole da 12 caricano 24 pezzi, anche nei carichi automatici successivi, e il prodotto creato dalla riga ha il costo del pezzo.
- **Carico a magazzino automatico dagli acquisti.** In «Carica a magazzino» di una spesa ogni riga della fattura ricevuta si abbina a un prodotto, oppure diventa un prodotto nuovo in catalogo con un clic («Nuovo prodotto da questa riga»: nome, codice articolo e prezzo d'acquisto scontato presi dalla riga). L'abbinamento si ricorda per fornitore, dal codice articolo o, se manca, dalla descrizione: dalla fattura successiva le righe riconosciute si caricano da sole all'arrivo, dallo SdI o dall'import XML, e il messaggio dell'import dice quante. Sconti, premi e spese accessorie non sono merce e restano fuori; una riga già caricata non si carica una seconda volta. Lo scarico resta quello di sempre: le quantità fatturate escono dalla giacenza senza fare nulla.
- **Categorie MePA sempre aggiornate.** Una volta a settimana il cron confronta l'elenco con la pagina di riferimento; se Consip ha aggiunto, tolto o rinominato categorie l'elenco si aggiorna, e una famiglia con il nome di una categoria rinominata prende il nome nuovo quando la corrispondenza è certa (i prodotti restano nella famiglia). La pagina Categorie MePA mostra l'ultimo controllo, l'ultimo cambiamento, le famiglie da rinominare a mano, e ha «Controlla ora». Se la fonte non risponde o è cambiata l'elenco resta quello di prima.
- **Famiglie dalle categorie MePA.** In Famiglie prodotti, «Categorie MePA» elenca le categorie dei bandi Beni, Servizi, Lavori (SOA) e Startup con i nomi del portale Acquisti in Rete: si spuntano quelle per cui si è abilitati e diventano famiglie con lo stesso nome, tutte insieme o nessuna. Le voci già presenti restano spuntate e non si ricreano; la ricerca filtra le circa 290 voci. L'elenco è aggiornato a luglio 2026: quando Consip ripubblica un bando il riferimento resta il suo capitolato.
- **Importa archivio fatture.** Nuova voce in Importa / Esporta: si carica in un colpo solo l'esportazione completa di Fatture in Cloud (o qualunque ZIP con fatture elettroniche), e ogni documento va da solo al posto giusto: le fatture emesse dall'azienda attiva fra le fatture, le ricevute e le autofatture fra le spese, comprese le buste .p7m. PDF, fogli di calcolo e allegati restano ignorati; le fatture della cartella «non inviate» non entrano, perché non sono mai arrivate allo SdI. Ricaricare lo stesso archivio salta i documenti già presenti. Per archivi più grandi del limite di caricamento del server c'è il comando `php spark invoices:import-archive <file.zip>`.
- **Categoria abituale del fornitore.** Nella scheda fornitore si sceglie la categoria delle sue spese. Le spese che arrivano senza una scelta (fatture dallo SdI, import XML senza categoria, spese da movimento bancario) prendono quella del fornitore; se manca, l'ultima usata per lo stesso fornitore; per le fatture dallo SdI, in ultimo la predefinita. La scelta di chi registra vince sempre. Nell'elenco spese le categorie messe in automatico hanno il segno «auto», che sparisce salvando la spesa. Una spesa da movimento bancario si collega anche al fornitore, se in anagrafica ce n'è uno con lo stesso nome.
- **Prima nota.** Nuova voce in Analisi: per un conto e un periodo (di serie l'anno scelto in alto) elenca incassi delle fatture e spese in ordine di data, con saldo iniziale, saldo progressivo riga per riga e saldo finale, ed esporta il tutto in CSV per il commercialista. Usa le stesse cifre del saldo in Conti di saldo, quindi le due pagine non possono dare risultati diversi; i movimenti precedenti alla data di apertura del conto restano nel saldo iniziale, e la pagina lo dice.
- **Spesa da movimento bancario.** Un'uscita senza fattura (carta, farmacia, pedaggio) si registra come spesa dal pannello del movimento in Riconciliazione: fornitore proposto dalla causale, categoria facoltativa. La spesa nasce già pagata alla data e sul conto del movimento, quindi entra nel saldo del conto e nei costi; l'IVA resta a zero perché dalla carta non si ricava. Annullando l'abbinamento la spesa creata così viene eliminata.
- **Spese automatiche dalle regole.** Una regola dei movimenti può ora registrare una spesa invece della sola etichetta: con «Registra come spesa» ogni uscita che contiene la parola (pedaggi, farmacia, abbonamenti) diventa una spesa pagata, con l'etichetta come fornitore e la categoria scelta, all'import e subito su quelli aperti. Le entrate con la stessa parola restano da guardare a mano.

- **Riconciliazione: rendicontazione CBI.** Oltre a CSV e CAMT.053 si importa il file a record fissi «RH» del remote banking; la causale completa del record 63 (ordinante, riferimento della fattura) finisce nella descrizione del movimento.
- **Riconciliazione: abbinamento automatico dei movimenti certi.** All'import (casella accesa di serie) un movimento si abbina da solo solo quando cita il numero del documento e ne chiude esattamente il residuo, senza altri documenti citati; resta segnato «automatico» fra gli abbinati e si annulla come gli altri.
- **Riconciliazione: un bonifico su più fatture.** Se la causale cita due o più documenti, la proposta li raggruppa e ripartisce l'importo sui residui nell'ordine di data; con la somma esatta passa in cima. Annullare toglie tutti i pagamenti creati.
- **Riconciliazione: estratti in Excel e più esportazioni CSV riconosciute.** Si importa direttamente il file .xlsx delle banche che esportano solo in Excel (come Intesa Sanpaolo), saltando le righe di intestatario e saldi e le operazioni non ancora contabilizzate. Si leggono le colonne «Debito», «Credito» e «Importo totale EUR»; «Descrizione estesa» e «Controparte» si aggiungono alla descrizione (negli estratti della carta, dove la descrizione è vuota, l'esercente diventa la descrizione). I file CBI con estensione .cbi o .dat ora vengono accettati.
- **Riconciliazione: fatture con numero di una o due cifre.** «Fattura n.93» o «FT.9» ora trovano la fattura 93 o 9; prima un numero sotto le tre cifre non veniva mai riconosciuto. Un numero breve vale solo subito dopo la parola fattura, per non confonderlo con giorni e quantità.
- **Riconciliazione: regole per i movimenti senza documento.** Commissioni, F24, stipendi si chiudono con un'etichetta, a mano o con una regola («parola nella causale» + verso) applicata all'import e subito ai movimenti aperti. Un movimento che cita un documento non viene mai classificato da una regola.

### Modificato
- **Coda delle liste più ordinata.** In fatture e spese i totali del periodo stanno su una riga sola, «Totali del periodo», con imponibile, IVA, totale e saldo ognuno sotto la sua colonna: prima scendevano a scaletta su tre righe, con l'etichetta lontana dalla cifra. In fatture, preventivi, spese e pagamenti le esportazioni («Spese in XLS», «Archivio XML fatture»…) sono passate nel piè della card accanto a «Righe per pagina» e alle pagine: sotto la tabella c'è una fascia sola invece di due. «Righe per pagina» ha la stessa misura del resto del piè, e nell'elenco spese la categoria viene prima del fornitore, così non resta isolata in fondo a uno spazio vuoto.
- **Magazzino: niente «Crea prima un prodotto» se ci sono fatture da caricare.** Senza prodotti, la tabella vuota e il suo messaggio non compaiono quando l'elenco delle fatture da caricare ha righe: il messaggio contraddiceva le righe mostrate sotto.
- **Magazzino: tutte le fatture da caricare, non solo le prime venti.** L'elenco «Fatture fornitori con righe da caricare» si pagina come gli altri, e il numero in testata è il totale: prima ne mostrava venti e contava quelle venti.
- **Magazzino: «Non caricare» vale per tutte le fatture del fornitore.** Un abbinamento o un «Non caricare» aggiorna anche le altre fatture dello stesso fornitore ancora in elenco: prima restavano con righe già scartate, e cliccando «Non caricare» la fattura usciva senza scartare nulla. Una migrazione rifà il conteggio delle fatture già salvate, dall'XML in archivio.
- **Magazzino: «Nuovo prodotto» nella testata.** Il pulsante per creare un prodotto sta in alto a destra, come «Nuova fattura» nelle fatture, e resta anche nello stato vuoto della lista, dove serve per primo.
- **Focus dei campi senza alone.** Campi, selettori e ricerca mostrano il focus solo con il bordo blu (rosso o verde se il valore non è valido o è valido), con un filo interno di 1px nel tema chiaro e nessuna ombra esterna. Il tema scuro non ha il filo interno.
- **Menu dell'anno senza il lampo blu.** Premendo una voce del menu dell'anno la pressione resta sulla tinta della selezione, come il resto della barra, invece di passare al blu pieno di Bootstrap.
- **Magazzino: titolo e riga vuota.** Il titolo «Fatture fornitori con righe da caricare» prende il colore della testata. Sotto i 576px la riga «nessun prodotto» non ha più due fili e il testo in grassetto; nel tema scuro la data e il conteggio delle righe da caricare sono leggibili.
- **Famiglie e metodi di pagamento nella ricerca in alto.** Le due liste non avevano un filtro proprio e, tolta la casella «Cerca» dalla card, restavano solo da scorrere — con le categorie MePA le famiglie arrivano a centinaia di voci. Ora le trova la ricerca globale della barra in alto, e il risultato apre la voce; per i metodi si cerca anche il codice della modalità SdI («MP05»).
- **Filtri al posto della seconda ricerca nelle liste di configurazione.** Una sola casella «Cerca» per pagina, quella globale della barra in alto: le liste di configurazione non hanno più la seconda nella testata della card, e al suo posto ci sono i filtri che una ricerca non sa fare. Unità: il tipo, dove «Altro» prende le unità senza tipo — le stesse righe che la colonna mostra sotto Altro. Aliquote: la Natura IVA — ordinaria, esente o non imponibile, inversione contabile. Utenti: il tipo (amministratore, cliente, sola lettura). Metodi di pagamento: il conto stampato, proprio o predefinito. Campi personalizzati e loro valori: il documento a cui appartengono. Famiglie, serie dei documenti, conti di saldo e modelli email perdono la ricerca in card: la lista è corta e si trova dalla ricerca in alto. Ogni filtro è un indirizzo, quindi si copia e si conserva, e l'ordinamento scelto resta.
- **Prodotti: filtri al posto della seconda ricerca.** La testata dell'elenco prodotti non ha più la casella «Cerca», che ripeteva la ricerca globale della barra in alto con un altro risultato: il catalogo si cerca da lì, e nella testata restano i filtri che quella ricerca non sa fare — Famiglia, Unità e Imposta, comprese le voci «Senza famiglia», «Senza unità» e «Senza imposta» per i prodotti da sistemare. Ogni scelta è un indirizzo, quindi un elenco filtrato si copia e si conserva, e l'ordinamento scelto resta. Con l'elenco vuoto la riga dice quali filtri sono accesi.
- **Hub dei report più compatto.** La spiegazione dei quattro prospetti non occupa più tre righe sopra le card: sta dietro la «i» accanto al titolo «Report», come gli altri testi d'aiuto lunghi. Le descrizioni delle card stanno su una riga, così le card affiancate hanno la stessa altezza.
- **Elenco spese più compatto.** «XML» e «da caricare» stanno affiancati su una riga sotto il numero (prima uno sotto l'altro, tre righe di testo), e il nome del fornitore resta su una riga con «…» e il nome intero nel suggerimento: le righe sono tutte alte uguali.
- **Prima nota più ordinata.** Le righe di fatture e spese sono alte come quelle dei movimenti, l'icona del documento non è più attaccata al testo, e più pagamenti della stessa spesa nello stesso giorno (per esempio un arrotondamento da 0,01 €) sono una riga sola.
- **Elenco fatture e preventivi più compatto e regolare.** Le righe sono tutte alte uguali (49px, prima 53 o 66): il nome del cliente resta su una riga con «…» e il nome intero nel suggerimento, il numero del documento non somma più due volte lo spazio verticale del suo link, e su una nota di credito la sigla «NC» non manda più a capo l'icona SdI. Numero, sigla e icona hanno la stessa distanza fra loro: i numeri corti come «1» non lasciano più uno spazio vuoto dopo la cifra. Sull'icona della fattura importata, su «NC» e su «SP» il puntatore non diventa più un punto interrogativo.
- **Conferma di «Genera» nella chiave MCP.** Rigenerare la chiave chiedeva conferma con la finestra di sistema del browser; ora usa la stessa modale delle altre conferme dell'app, con il pulsante rosso.
- **Prima nota più leggibile.** Le entrate sono in verde e le uscite in rosso (anche nel riepilogo in alto); solo le righe di una fattura o di una spesa sono un collegamento, con l'icona del documento, mentre un movimento ancora da abbinare resta testo semplice.
- **Un solo calendario per le date.** I campi data che usavano il calendario del browser (riferimenti della fattura elettronica, Prima nota, Registro modifiche) aprono ora lo stesso calendario del resto dell'app, nel formato gg/mm/aaaa; il calendario non si allarga più quanto il campo, nei campi a tutta riga era enorme.
- **Stessa distanza fra le card in tutte le pagine.** Le card sono ora a 12px l'una dall'altra, in orizzontale e in verticale, come in bacheca. Prima ogni pagina aveva il suo passo: 16px nelle liste e nei documenti, 24 fra le colonne dei moduli, appena 4 fra le righe di card di fornitori e clienti (che su telefono si toccavano), 36 nello scadenzario.
- **Barra di caricamento più sottile.** La striscia blu che corre sotto la barra in alto mentre la pagina si carica passa da 3 a 2 pixel.
- **«Codice destinatario SDI».** Il campo del codice destinatario nei dati dell'azienda, del cliente e del fornitore si chiama ora «Codice destinatario SDI».
- **Barra in alto più leggera su telefono.** Sotto i 576px restano menu, ricerca e il riquadro anno · utente, senza marchio, icona del calendario e frecce: la ricerca non è più ridotta a una lettera.
- **Spiegazioni dei campi dietro la «i».** Nei moduli i testi d'aiuto lunghi sotto i campi non occupano più spazio: accanto all'etichetta c'è una «i» che li mostra in un fumetto al passaggio del mouse, con la tastiera o al tocco. Le note brevi e i messaggi di stato restano visibili. Il fumetto non viene tagliato dai bordi della card: si apre sotto la «i», o sopra se sotto non c'è posto.
- **«Installa app» nel menu utente.** Il pulsante lascia la barra in alto e diventa una voce del menu del profilo a ogni larghezza, come già succedeva su telefono.

- **Riconciliazione più compatta e leggibile.** «Classifica» è ora un pulsante con l'icona accanto ad «Abbina», che apre il modulo sotto il movimento; prima ogni movimento aperto aveva una riga in più. Le proposte basate sul solo importo sono attenuate, marcate «Solo importo» e con il pulsante secondario, così si distinguono da quelle con il numero del documento in causale. La colonna dell'abbinamento è più larga e la proposta non è più troncata; i moduli di classificazione e delle regole stanno su una riga.
- **Bordo dei campi a fuoco più sottile.** L'anello attorno al campo attivo (ricerca in alto, campi dei moduli, ricerca negli elenchi e nelle tendine) non c'è più: resta il solo bordo blu di 1 pixel, con l'ombra leggera. Lo stesso filo sottile vale ora per pulsanti, link e controlli a fuoco da tastiera.
- **Azienda nella barra laterale, anno e utente uniti in alto.** In cima alla barra laterale la scheda dell'azienda attiva: nome su una riga, codice SDI (o, se manca, partita IVA) da copiare; la scheda è alta quanto la fascia del titolo, e, con più aziende, la freccia per cambiarla; su telefono resta compatta (l'area di tocco dei pulsantini è più grande del disegno). Nella barra in alto anno e profilo stanno in un riquadro solo, a destra, alto quanto il campo di ricerca. Il pulsante del profilo mostra solo il nome, senza il tassello delle iniziali (su telefono un'icona).

- Riconciliazione: la spiegazione delle regole sta dietro la «i» accanto al titolo della sezione, e l'elenco vuoto dei movimenti non è più un riquadro tratteggiato dentro la card.
- Su telefono le cifre di riepilogo in testa alle pagine stanno in due colonne uguali invece di andare a capo con larghezze diverse.
- **Movimenti come righe della card.** In Riconciliazione ogni movimento era un riquadro con bordo e angoli suoi dentro la card: ora le righe sono divise da un filo, e la proposta di abbinamento ha un bordo pieno invece che tratteggiato.
- **Magazzino in una card sola.** La pagina aveva un avviso, la card delle fatture da caricare, una sezione per il nuovo movimento e la card dei prodotti: quattro riquadri per una cosa sola. Ora è una card con la testata che porta titolo, numero dei prodotti e il filtro «Stato» (tutti, sotto scorta), come negli altri elenchi; dentro, nell'ordine: l'elenco dei prodotti, le fatture da caricare, il modulo del nuovo movimento. La fascia gialla che elencava i prodotti sotto scorta non c'è più: erano le stesse righe della tabella, ed erano ferme mentre si scorreva; al loro posto il filtro, che resta vero anche dopo un movimento. La ricerca dentro la card è stata tolta — i prodotti li trova la ricerca globale — e la spiegazione della pagina, quella delle fatture da caricare e la nota sull'email di sottoscorta stanno dietro una «i». Il modulo del movimento sta su una riga di campi invece di due colonne, perché è un'azione secondaria.
- **Scheda prodotto e Carica a magazzino riviste.** La scheda di un prodotto apre con i movimenti e la giacenza nella testata della card, e solo dopo mette il modulo e la scorta minima; il vecchio «nome · 38,00» in titolo non diceva di che numero si trattava, e il pulsante «Elimina» su ogni riga è diventato l'icona del cestino. In «Carica a magazzino» la data del carico sta nella testata della card con le righe a cui si riferisce: prima era una card a sé per un campo solo, con un titolo «Carico» che ripeteva la pagina.

### Corretto
- **Menu dell'anno senza il blu di Bootstrap al click.** Nel tema chiaro, premendo una voce del menu dell'anno in alto un lampo di blu pieno (quello di Bootstrap) copriva la riga per il tempo del click, e non era il colore della selezione. La pressione ora resta sulla stessa tinta leggera dell'anno scelto.
- **Nessuna sfumatura attorno alla ricerca in alto.** Il campo della ricerca globale portava un'ombra a riposo che sul tema chiaro lasciava una sfumatura grigia attorno al riquadro, mentre la barra sopra non ne ha. Ora lo stacco lo dà il solo bordo; l'ombra compare quando il campo è in uso.
- **Angoli bassi del piè di card arrotondati.** Lo sfondo del piè di card (pager e «Righe per pagina») arrivava squadrato fino al bordo e copriva la curva dei due angoli bassi: la card degli elenchi lascia uscire i menu di riga, quindi non ritaglia i suoi figli. Ora il piè di card prende lo stesso raggio della card, meno il pixel del bordo. La regola vale anche quando il piè sta dentro il contenitore della tabella, come negli elenchi, e non si lascia ingannare dal proprio `<script>`, che lo segue nel DOM.
- **«i» dei testi d'aiuto dopo una navigazione parziale.** Spostando un testo d'aiuto dietro la «i» del titolo, il paragrafo restava segnato come già spostato: se una navigazione parziale ridisegnava la testata senza di lui, la «i» spariva e il fumetto non tornava più. Ora il segno vale solo se la «i» è ancora al suo posto, altrimenti viene ricreata; se invece resta il titolo di prima, il testo nuovo sostituisce il vecchio nel fumetto invece di accodarsi. Vale per Magazzino e Carica a magazzino.
- **Riferimenti e righe vuote della fattura non chiedono più un prodotto.** Molti fornitori scrivono i riferimenti a DDT e ordini («** Rif. Doc. di trasporto 439 del …») e un riempitivo «-» come righe della fattura, a importo zero e senza quantità. Entravano fra le righe da abbinare con un «da abbinare» e restavano segnalate come merce da caricare anche quando la fattura aveva una sola riga vera. Ora una riga senza importo non è merce: la pagina «Carica a magazzino» mostra col selettore e la quantità solo le righe di merce, nomina le altre sotto la tabella, e la spesa smette di risultare «da caricare» per un rimando a un altro documento. La data del carico non occupa più tutta la larghezza della card. L'aggiornamento rifà il conteggio sulle spese già salvate, dall'XML in archivio: quelle segnate continuano a chiedere un prodotto solo se una riga di merce resta davvero da abbinare (quelle senza XML restano come sono).
- **Sfumatura sotto la barra superiore.** La barra aveva un'ombra nera che sul tema chiaro lasciava una sfumatura grigia sopra il titolo della pagina: ora la separa dal contenuto solo il filo di 1px, in entrambi i temi.
- **Errori in console sulle transizioni di pagina.** Quando il browser interrompeva la dissolvenza fra due pagine o fra tema chiaro e scuro (cambio rapido del tema, redirect al login) la console registrava «Uncaught (in promise) InvalidStateError: Transition was aborted»: la pagina funzionava, ma l'errore sembrava un guasto. Ora l'interruzione è gestita in silenzio.
- **Riquadri di riepilogo alla distanza delle card.** In Prima nota, IVA, report e riconciliazione i riquadri erano a 24px fra loro e a 32px dalla card sotto: ora 12px, come le card di tutte le pagine.
- **Lettere tagliate nei campi.** In Safari le discendenti (la «g» di «gg/mm/aaaa») apparivano tagliate a metà nei campi di una riga: ora si vedono intere, senza cambiare l'altezza del campo.
- **Movimento collegato a una fattura o spesa già saldata.** Il collegamento non registra un secondo pagamento, ma se il pagamento esistente non aveva un conto né lui né il movimento comparivano in Prima nota. Ora il pagamento prende il conto del movimento (per una fattura, solo se c'è un unico incasso senza conto di quell'importo); annullando l'abbinamento il conto aggiunto si toglie.
- **Doppio addebito collegato alla stessa spesa.** Un secondo movimento si poteva collegare a una spesa già coperta per intero da un altro movimento: valeva zero e spariva dalla Prima nota, anche se i soldi erano usciti. Ora il collegamento viene rifiutato con la spiegazione: un doppio addebito o uno storno si classifica con un'etichetta.
- **Prima nota e saldi senza i movimenti abbinati.** Abbinando un movimento a una fattura o a una spesa, l'incasso e la spesa non ricevevano il conto del movimento: non entravano in nessun saldo né in Prima nota, e il movimento (già abbinato) nemmeno, così sparivano da entrambi. Ora ricevono il conto del movimento; un conto già scelto sulla spesa non viene cambiato.
- **Spese in Prima nota e nei saldi: importo pagato e data del pagamento.** Si sommava l'importo senza IVA di ogni spesa con un conto, pagata o no, alla data della spesa. Ora contano i pagamenti effettivi, IVA compresa, alla data in cui sono avvenuti, come gli incassi.
- **Note di credito riconoscibili nell'elenco fatture.** Era segnata solo da un «−» dentro il badge dello stato: ora accanto al numero c'è la sigla rossa «NC» (nome completo nel suggerimento) e anche il saldo è in rosso.
- **Solleciti in programma**: la spiegazione del calendario dei solleciti occupava un paragrafo attaccato al bordo della card; ora sta dietro la «i» accanto al titolo.
- **Estratto conto reimportato con o senza conto.** Lo stesso estratto importato una volta senza conto e una con il conto veniva salvato due volte, perché il conto fa parte dell'impronta anti-duplicato: ogni riga aveva una copia, e le copie abbinate a una fattura registravano un secondo incasso (saldo negativo). Ora, importando con un conto, il movimento già presente senza conto non si duplica: prende il conto e viene saltato. Importando senza conto, un movimento già presente su un conto dell'azienda si salta. Lo stesso importo su un altro conto resta un movimento diverso.
- **Esito lungo nella card SdI.** «Trasmessa da altro gestionale» andava a capo dentro il timbro e lo allargava a tutta la colonna del valore: ora sta su una riga sua sotto l'etichetta «Esito», su una riga sola e allineato a destra come gli altri valori.
- **Prima nota e saldo del conto senza i movimenti dell'estratto.** Un estratto conto importato nella riconciliazione lasciava la Prima nota a zero finché ogni movimento non diventava un incasso o una spesa, e le commissioni, gli F24 e gli stipendi chiusi con un'etichetta non comparivano mai. Ora Prima nota e saldo contano anche i movimenti ancora da abbinare (segnati «da abbinare») e quelli chiusi con un'etichetta; quando un movimento viene abbinato sparisce dall'elenco e resta solo il pagamento o la spesa, quindi non si somma due volte. Un incasso registrato a mano e il suo bonifico non ancora abbinato si sommano finché non li abbini.
- **Anno selezionato nel menu della barra.** L'anno attivo era evidenziato con il blu pieno di Bootstrap, l'unica tinta satura della barra. Ora ha lo sfondo tenue del colore primario e il testo primario, in tema chiaro e scuro.
- **Note di credito importate trattate da fatture da incassare.** Le note arrivate dall'import XML o dall'archivio non avevano il segno di nota di credito: in elenco comparivano con il saldo negativo, la scadenza in rosso e fra le «Scadute». Il segno ora si fissa a ogni ricalcolo degli importi, qualunque sia il percorso di salvataggio, e l'aggiornamento lo corregge sulle note già presenti. Una nota di credito non risulta più scaduta.
- **Import CSV di clienti e fornitori con il paese per esteso.** Un foglio con «Italia» nella colonna Paese fermava l'import dei fornitori su MySQL (colonna da cinque caratteri). Ora il paese si salva come codice ISO (IT, DE…), riconoscendo anche i nomi in italiano e in inglese; un paese che non si riconosce resta vuoto ed è indicato riga per riga nell'esito.
- **Segno degli importi negativi.** Con il simbolo della valuta davanti, le uscite si leggevano «€-0,99»: ora «-€0,99».
- **Nota sbagliata sulla sincronizzazione bancaria.** Sotto l'import dell'estratto conto la Riconciliazione rimandava a Impostazioni → Conti di saldo per collegare la banca via PSD2, ma quel collegamento non esiste: i movimenti si caricano solo da file. La nota è stata tolta.
- **Angoli di «Salva» e «Annulla».** I due pulsanti della testata dei moduli avevano gli angoli interni squadrati, come se fossero uniti: ora sono due comandi separati con tutti gli angoli arrotondati.

- **«Fattura elettronica (SdI)» nel menu.** La pagina non aveva una voce nella barra laterale e si raggiungeva solo da un link interno; ora è in Impostazioni, dopo «Email e mittenti».
- **Fattura elettronica (SdI): i titoli dei gruppi non sono più attaccati ai campi.** «Invio via SDICoop», «Ricezione fatture di acquisto» e gli altri titoli di gruppo comparivano a contatto con il campo o il gruppo precedente; ora c'è la stessa distanza che separa le altre sezioni delle impostazioni.
- **Fattura elettronica (SdI) usa tutta la larghezza.** La pagina «Fattura elettronica (SdI)» restava in un contenitore a larghezza massima e metteva i campi in una sola colonna da mezza card, lasciando vuota la metà della pagina; ora la card occupa tutto lo spazio e i campi stanno su due colonne, come nelle altre impostazioni (una colonna su telefono).
- **«Stato del sistema»: l'ora del rilevamento sta accanto ad «Aggiorna».** Prima era una riga sotto il titolo che ingrandiva la barra; ora è nella stessa riga del titolo, a sinistra del pulsante, e su telefono va a capo insieme a lui.
- **Fattura elettronica (SdI): niente spazio doppio sopra la card.** La card partiva più in basso che nelle altre pagine perché al margine del contenuto se ne sommava un secondo; ora la distanza dalla barra del titolo è quella di tutte le altre schermate.

## [v0.34.0] — 2026-12-07

**Da fare prima di aggiornare:** nulla; il deploy applica da solo le due migrazioni (accesso per area, solleciti). I solleciti automatici restano spenti finché non si attivano.

### Aggiunto

- **Ruoli per area.** L'account di consultazione si regola ora area per area (documenti, anagrafiche, spese, fisco, banca, gestione, report): nessun accesso, sola lettura (il default) o lettura e modifica. Le aree senza accesso spariscono dal menu e dalle pagine; dove si può solo leggere, i pulsanti di scrittura («Nuovo», «Modifica», «Elimina»…) non compaiono più, mentre il rifiuto resta lato server.
- **Solleciti automatici, opzionali.** Spenti di default: si attivano in Impostazioni e sulla scheda del singolo cliente. Fatture > Solleciti in programma mostra in anteprima cosa partirebbe, quando e cosa è escluso e perché; un cron (`/cron/reminders/<key>`, nel runner) li invia riusando template, PDF e tracciamento del sollecito manuale, al più 30 per giro, con riepilogo al titolare. Un sollecito mandato a mano conta nel numero.
- **Registro modifiche più completo.** Le righe di fatture, preventivi e DDT compaiono come modifiche del documento; le importazioni di clienti e fornitori lasciano una voce di riepilogo.

## [v0.33.0] — 2026-12-07

### Aggiunto

- **Account di sola consultazione.** Nuovo tipo di utente («Consultazione (sola lettura)», selezionabile in Impostazioni > Utenti e da `php spark users:create`) per chi deve guardare senza toccare, come un commercialista: vede i dati dell'azienda attiva e scarica i PDF, ma ogni scrittura è rifiutata e le pagine con i segreti (impostazioni, utenti, chiave MCP, caselle di posta, scarico dei backup) non si aprono; la sezione Gestione sparisce dal menu. Può cambiare azienda e anno, esportare e gestire la propria sicurezza e password. Il controllo è nel filtro d'accesso, a lista chiusa, quindi una pagina nuova è protetta senza altro lavoro.

## [v0.32.0] — 2026-12-07

### Aggiunto

- **Avviso al titolare quando un cliente decide su un preventivo.** Se il cliente approva o rifiuta dal portale o dal link pubblico, arriva una mail alla casella di sistema con il preventivo, il cliente, il totale (se approvato) e cosa fare; la decisione compare anche nel Registro modifiche, con origine «Portale clienti» o «Link pubblico». Se la mail non può partire (nessuna casella configurata) la decisione del cliente resta valida e l'errore va solo nel log.

## [v0.31.0] — 2026-12-07

### Aggiunto

- **Registro modifiche.** Nuova pagina «Impostazioni > Registro modifiche» che dice chi ha creato, modificato o eliminato fatture, preventivi, DDT, pagamenti, spese, F24, clienti, fornitori, prodotti, aliquote, aziende, utenti e impostazioni, con data, origine (interfaccia, MCP, portale, riga di comando) e, per le modifiche, i soli campi cambiati con il valore prima e dopo. Filtri per tipo, azione, utente, periodo e testo. Password, token e chiavi non compaiono mai in chiaro. È di sola lettura; `php spark audit:prune [mesi]` toglie le voci più vecchie (default 24 mesi). Le righe dei documenti e le importazioni in blocco non sono registrate.

## [v0.30.0] — 2026-12-07

### Aggiunto

- **L'accesso al portale clienti si dà dalla scheda del cliente.** Una nuova sezione «Accesso al portale» mostra chi di quel cliente entra nel portale e in che stato è (Invito inviato, Invito scaduto, Attivo, Disattivato). «Invita al portale» crea l'utente con l'indirizzo indicato (proposto quello del cliente), lo collega al cliente e gli manda un'email con un link per scegliersi la password, valido una settimana: nessuna password passa più per email. Un indirizzo che ha già un accesso al portale si collega anche a questo cliente senza creare un secondo utente; quello di un amministratore si rifiuta. «Reinvia invito» rinnova un link scaduto o perso, «Revoca» toglie l'accesso a quel cliente e, se all'utente non ne resta nessun altro, lo disattiva e annulla il link. Se l'email non parte l'accesso resta salvato e il messaggio lo dice, con il rimedio. Impostazioni > Account utenti resta com'era per i casi particolari.

### Modificato

- **Il nome di una passkey lo compone il programma.** Il campo «Nome della nuova passkey» non c'è più: la passkey si registra col solo pulsante e prende da sola «browser su sistema · data», per esempio «Safari su Mac · 07/12/2026», con un numero in coda se ne esiste già una uguale. Prima chi lasciava il campo vuoto si ritrovava più passkey col proprio nome e cognome, tutte identiche nell'elenco.
- **Il testo nelle card non ha più un limite di larghezza.** Descrizioni, note e aiuti (sezione «Accesso al portale», Impostazioni, importazione ed esportazione, caricamento file, schede documento, passi iniziali, filtri vuoti) andavano a capo a 46–80 caratteri anche con la card larga il doppio; ora seguono la larghezza della card e vanno a capo dove finisce.

### Corretto

- **Le testate delle card hanno tutte la stessa altezza.** Con il solo titolo erano alte 46, 48, 50 o 51 pixel secondo la pagina e il contenuto (un titolo, un'etichetta, il pallino del passo): in Liquidazione IVA, Utile e imposte, Controllo di gestione e Stato del sistema due card vicine non avevano la testata alla stessa altezza. Ora il minimo è un valore solo (`--ip-card-head-h`, 50px); chi ha filtri o pulsanti dentro cresce come prima.
- **La riga dei totali sta nella colonna.** Nelle tabelle dentro una card la riga «Totale» aveva 8px di rientro laterale invece dei 12 di tutte le altre: le sue cifre uscivano 4px fuori dalla colonna che chiudono (Liquidazione IVA, Utile e imposte).
- **Il primo testo di una card parte dal rientro della card.** L'aiuto della card «Comunicazione delle liquidazioni» cominciava a 22px dal bordo della testata invece di 16, perché portava il suo margine di stile sopra il rientro.
- **Su Liquidazione IVA la riga della prossima scadenza si accende per intero al passaggio del mouse.** L'accento tenue della riga non resta più su una cella mentre le altre prendono il fondo dell'hover.

- **Nel portale clienti, su telefono, la scadenza e il saldo hanno la loro etichetta.** Le schede delle fatture mostravano una data rossa senza dire che era la scadenza e due importi uguali senza dire che il secondo era il saldo; preventivi e pagamenti avevano lo stesso difetto sulla data. Ora si legge «Scadenza 31/05/2026» e «Saldo 305,00 €», come nelle liste dell'area riservata.
- **Il pulsante «Logout» del portale clienti non ha più la cornice grigia del browser.** Accanto al tasto del tema, che è piatto, sembrava un controllo di un'altra applicazione; ora i due hanno la stessa forma.

## [v0.29.0] — 2026-12-07

### Modificato

- **La Bacheca dice le cifre una volta sola e compare già ferma.** Ogni finestra ripeteva il suo titolo in un'etichetta sopra la cifra («Ricavi» e poi «Totale fatturato», «Fatture scadute» e poi «Totale scaduto»): ora resta il titolo. Le finestre non salgono più a scaletta all'apertura, le cifre non si «stendono» con una sfocatura, le barre non crescono dal basso e la finestra non si solleva al passaggio del mouse: mezzo secondo d'attesa a ogni apertura per numeri che non dicevano niente di più. Anche le righe delle liste compaiono tutte insieme invece che una alla volta, e i grafici della scheda cliente sono già disegnati.

- **I grafici compaiono solo quando c'è un andamento da leggere.** Le mini-barre della Bacheca e i due grafici della scheda cliente (andamento mensile e ciambella) si disegnano solo con almeno tre periodi la cui barra si vede, cioè sopra il 5% del più alto. Con una fattura sola la scheda cliente mostrava dodici mesi con una barra e un anello al 100% che ripetevano le cifre del riepilogo: ora restano le cifre. La regola sta in `ChartThreshold`, una sola per Bacheca e scheda cliente.

- **L'anteprima «Invoice+» della fattura elettronica è ridisegnata.** Emittente e cliente stanno in due schede affiancate su fondo tenue, con le etichette attenuate e i valori in evidenza; le righe che il foglio lasciava vuote non occupano più spazio. Le tabelle non hanno più la griglia: intestazioni piccole in maiuscoletto su un filo, righe separate da una linea sottile, cifre allineate e in colonna, e la descrizione degli articoli prende metà della larghezza. Il titolo «Riepiloghi IVA e totali» è una riga blu, e il totale documento sta in un riquadro proprio, più grande. Su telefono le due schede vanno una sotto l'altra; in stampa spariscono fondi e ombre e le linee tornano scure. Lo stile si chiama ora `invoiceplus` anche nell'indirizzo dell'anteprima e il file `Foglio_di_stile_InvoicePlus.xsl`: un vecchio link con `?style=asso` non apre più il foglio compatto e va riaperto dalla pagina. Il disegno sta in `FatturaPreview::invoicePlusSheetCss()`, il foglio ministeriale non cambia.

- **Tutti i campi si evidenziano come il filtro della barra in alto.** Il campo di ricerca nella testata, quando lo si sceglie, prende il bordo blu con un anello a contatto e si solleva dalla pagina; gli altri campi avevano invece un contorno staccato di 2px, che su un campo già bordato sembrava un secondo riquadro. Ora campi di testo, aree di testo, tendine (anche quelle della barra laterale), date, caricamento file, ricerca nelle liste e ricerca dentro le tendine usano lo stesso stile, in entrambi i temi; un campo non valido lo prende rosso, uno confermato verde. L'ombra sta in un token solo (`--ip-field-focus-lift`), così il filtro e i campi non possono tornare a divergere. Bottoni, link e voci di menu tengono il contorno staccato: su un bottone pieno un anello a contatto non si vedrebbe.

- **Il portale clienti si usa anche dal telefono.** Sotto i 576px il menu (Bacheca, Fatture, Preventivi, Pagamenti) spariva senza nulla al suo posto: da una fattura si tornava indietro solo col tasto del browser. Ora diventa una barra fissa in fondo allo schermo, con voci alte 44px. La Bacheca del portale non è più fatta di quattro schede uguali, ciascuna con un numero grande e un bottone: è un elenco di quattro righe, ognuna un collegamento con il conteggio a destra. Uno zero resta in grigio, e le fatture scadute sono in rosso solo se ce ne sono.

- **La pagina di accesso non fa più pubblicità.** Il pannello a sinistra apriva con «La tua fatturazione, in ordine.», un sottotitolo «Tutto sotto controllo, senza fogli sparsi» e chiudeva con «Fatturazione per chi lavora bene.»: frasi da pagina di vendita su una schermata che si apre ogni giorno per entrare nel proprio archivio. Ora c'è un titolo che dice cosa contiene il programma, «Fatture elettroniche, incassi e scadenze», sopra l'indice delle tre aree, a metà del pannello.

- **Ritocchi d'aspetto.** I timbri di stato nelle liste (Inviato, Pagato, Scaduto…) e le etichette dei totali in testata non sono più in maiuscolo: il bordo colorato e il tono attenuato bastano a distinguerli. Nella scheda cliente e in quella fornitore il nome non è più ripetuto in grande sotto la testata che lo mostra già, insieme al tipo di cliente. L'iniziale dell'utente in alto a destra perde il riflesso diagonale. Il messaggio «Modello email già esistente!» diventa «Esiste già un modello email con questo nome.».

### Corretto

- **Nel portale clienti il marchio non sparisce più sotto il menu.** Su schermo largo la parte sinistra della barra prendeva la larghezza fissa della barra laterale dell'amministrazione, che il portale non ha: marchio e menu non ci stavano, il marchio si riduceva a zero e «Bacheca» finiva sopra la piastrella. La larghezza fissa vale ora solo dove c'è la ricerca, cioè sopra una barra laterale.

- **Un saldo cliente a zero non è più colorato d'avviso.** Nel riepilogo della scheda cliente «Totale saldo 0,00 €» usciva in arancio come un importo da riscuotere; ora il colore compare solo quando il saldo è maggiore di zero, come già faceva la scheda fornitore.

- **Nella creazione di fatture e preventivi l'etichetta «Cliente» non tocca più la tendina.** Il campo stava in un contenitore suo, accanto all'anteprima del cliente, e non prendeva i 6px fra etichetta e campo che hanno tutti gli altri: misurati i campi di diciannove form, era l'unico a zero. Ora ha la stessa distanza; il link «Nuovo cliente» sotto la tendina resta dov'era.

- **Un allegato che non arriva sul disco non risulta più caricato.** Il caricamento scriveva prima la riga dell'allegato e poi spostava il file, senza guardare l'esito di nessuno dei due: con il disco pieno o la cartella non scrivibile compariva «File caricato correttamente», l'allegato restava in elenco e il download rispondeva 404. Ora il file si sposta per primo e la riga si scrive solo se il file c'è; se è la riga a non passare, il file appena scritto si toglie, così non resta orfano a bloccare un nuovo caricamento con lo stesso nome. In entrambi i casi il messaggio dice che l'allegato non è stato caricato.

### Sicurezza

- **Un logo SVG non può più eseguire codice quando lo si apre da solo.** Il controllo al caricamento leggeva solo i primi 256 KB del file: uno script spinto più in fondo da un commento di riempimento passava, e il logo di accesso — servito all'indirizzo pubblico `logo/login`, sullo stesso dominio dell'app — lo avrebbe eseguito con i permessi dell'app a chi apriva quell'indirizzo. Caricare un logo resta riservato agli amministratori, quindi il rischio era basso, ma il filtro non faceva quello che prometteva. Ora il controllo legge tutto il file (oltre 2 MB l'SVG si rifiuta invece di controllarlo a metà), rifiuta anche i riferimenti numerici con cui si scrive `javascript:` senza le sue lettere e i contenitori `iframe`, `embed` e `object`; e un SVG esce con `Content-Security-Policy: sandbox; default-src 'none'` e `X-Content-Type-Options: nosniff`, che tolgono l'esecuzione anche a uno script che il filtro non riconoscesse. Dentro un `<img>`, dove il logo si usa davvero, il disegno non cambia. I loghi già caricati non vengono ricontrollati: chi ha un logo SVG può ricaricarlo per farlo passare dal filtro nuovo.

- **CodeIgniter aggiornato alla 4.7.7.** La 4.7.6 compariva nel registro delle dipendenze con tredici segnalazioni di sicurezza aperte, fra cui una SQL injection con i segnaposto posizionali dentro stringhe protette da backslash (GHSA-fwrw-3m6c-cwjh): `composer audit` in CI era rosso già da prima. L'aggiornamento è di sola patch, non richiede modifiche al codice né alla configurazione e riporta l'audit a zero; con lui `laminas/laminas-escaper` scende alla 2.18, la serie che la 4.7.7 richiede.

## [v0.28.0] — 2026-12-06

### Aggiunto

- **Informativa privacy nelle email tracciate.** Le fatture e i preventivi che portano il pixel di apertura mostrano ora, in fondo al messaggio, cosa viene registrato (data e ora della prima apertura, numero di aperture e indirizzo IP anonimizzato), che lo user agent non è memorizzato e che i dati sono conservati per un anno. L'informativa compare solo quando il pixel c'è davvero ed è ripetuta nella versione testuale, così la leggono anche i client di posta che non mostrano l'HTML. Chi ha disattivato il tracciamento riceve un'email identica a prima.

- **Il server MCP legge il magazzino.** Un assistente collegato a `/mcp` vedeva clienti, fatture e pagamenti ma non le giacenze, e per sapere cosa sta finendo doveva passare dalla pagina. Quattro tool nuovi: `list_products` elenca il catalogo con giacenza, valore a costo d'acquisto e scorta minima, e con `below_minimum` tiene solo i prodotti da riordinare; `get_product_stock` apre un prodotto con i movimenti recenti e le vendite fatturate; `list_stock_movements` filtra i movimenti per prodotto, tipo e intervallo di date; `stock_summary` dà il conteggio, il valore del magazzino, i prodotti negativi e l'elenco di quelli sotto scorta. La giacenza è lo stesso conto della pagina — carichi e scarichi a mano meno le vendite fatturate, a partire dal primo movimento, così un archivio di fatture importato prima dell'apertura del magazzino non lo manda sotto zero — e passa da `StockService`, non da una formula riscritta per l'occasione: se il criterio cambia, cambia per entrambi. I movimenti si leggono nell'ordine e nel taglio della query, e un prodotto senza movimenti non viene segnalato come sotto scorta solo perché ha una scorta minima impostata: non è ancora entrato in magazzino.

- **Le email partono impaginate, con logo, ragione sociale e recapiti.** Il corpo di un modello arrivava al cliente come testo nudo: nessuna intestazione, nessuna firma, e accanto al messaggio di un fornitore sembrava una nota scritta a mano. Ora ogni invio passa da un guscio comune (`MailLayout`): testata con il logo dell'azienda e la ragione sociale, foglio bianco largo 600 px su una scrivania chiara, piè di pagina con indirizzo, partita IVA, telefono ed email. Il guscio è una tabella con gli stili in linea, perché Gmail e Outlook buttano via i fogli di stile esterni e le griglie: una cella larga 600 px con il padding dentro regge ovunque, e sotto i 620 px il foglio prende la larghezza dello schermo. Il logo non può stare in `writable/uploads` (un client di posta non legge il filesystem, e Gmail non mostra i data URI): la nuova rotta pubblica `logo/company/{id}` serve il marchio dell'azienda che emette il documento, con il ripiego sulle Impostazioni e il `?v=` sull'impronta del file. Un logo SVG viene convertito in PNG quando il server sa farlo (Imagick in produzione, rsvg-convert in sviluppo) e tenuto in cache finché il disegno non cambia, perché i client di posta non disegnano i vettori; se non c'è nessun convertitore la testata resta con la sola ragione sociale, che è meglio di un riquadro rotto. Il corpo del modello resta intatto — un modello già scritto come documento HTML intero continua a partire com'è, senza un secondo documento attorno — e la parte testuale resta quella digitata. Vale per fatture e preventivi inviati a mano, per le fatture ricorrenti dei cron, per il reset password e per le notifiche interne; l'anteprima dei modelli usa lo stesso guscio e l'intestazione dell'azienda attiva — logo compreso — mentre i tag del corpo restano valori di esempio, così quello che si vede nel form è quello che arriva.

### Modificato

- **La ricerca nelle impostazioni c'è anche su telefono e tablet.** Il campo che filtra i campi della pagina stava solo nella testata, che sotto i 992px non ha lo slot dei filtri: chi apriva Impostazioni da un telefono non poteva cercare «pdf» o «IBAN» e doveva scorrere cinque schede a mano. Ora la stessa ricerca compare in una riga fra il titolo e le schede, larga quanto il contenuto e con lo stesso inset della barra, e comanda lo stesso filtro: scrivendo in uno dei due campi l'altro segue, così cambiando la larghezza della finestra non resta un campo vuoto sopra un elenco filtrato. Lo svuotamento riporta alla scheda da cui si era partiti, come già faceva la ricerca della testata.

- **Il selettore delle righe per pagina compare solo dove può cambiare qualcosa.** Il piè di card di ogni elenco mostrava «Righe per pagina» anche su un archivio di cinque righe, dove la tendina non spostava una riga, e offriva «100» accanto a venti righe, cioè la stessa pagina di «25» con un numero più grande scritto sopra. Ora il selettore — e con lui il piè di card, che senza di esso resterebbe un bordo vuoto sotto la tabella — compare solo quando l'elenco supera la misura minima, e le misure proposte si fermano alla prima che contiene tutta la lista: venti righe offrono 15 e 25, cento righe 15, 25, 50 e 100. La misura in uso resta sempre fra le scelte, anche quando è fuori scala, così la tendina mostra il numero che si sta leggendo. Il criterio sta in un punto solo (`ListPagination`) e vale per le liste del gestionale e per quelle del portale cliente; il pager resta a destra anche quando il selettore non c'è.

- **Le pagine non restano coperte dal finto caricamento dopo un cambio di pagina.** L'overlay con la tabella grigia compare se la risposta tarda più di 400 ms: con la navigazione parziale il documento non si ricarica, quindi il timer programmato al click sopravviveva allo scambio del contenuto e mostrava l'overlay *dopo* che la pagina nuova era già pronta, coprendola fino al timeout di sicurezza di dodici secondi — capitava aprendo un modello email dalla lista. Ora ip-pjax annulla l'attesa non appena ha sostituito la pagina: la barra in alto continua a segnalare il caricamento, ma il contenuto vero resta visibile. Un test nel browser riproduce la sequenza e verifica che l'overlay resti chiuso.

- **L'elenco dei metodi di pagamento dice quale conto finisce sul documento.** La colonna «Sul documento» si fermava a «Con le coordinate del conto»: il nome c'era, l'IBAN no — per sapere quali coordinate sarebbero finite su PDF e fattura elettronica bisognava aprire il metodo o ricordarsi il conto predefinito dell'azienda. Ora la riga sotto nomina il conto scelto sul metodo, altrimenti quello predefinito («Conto predefinito: …»), e quando non ce n'è nessuno lo dice invece di lasciar credere che le coordinate ci siano: è lo stesso ripiego che la fattura applica, così l'elenco e il documento raccontano la stessa cosa. Nella colonna «Modalità SdI» la descrizione resta solo quando aggiunge qualcosa: «MP05» non ripete più «Bonifico» accanto alla colonna del nome, mentre sotto un metodo chiamato «Carta di credito» compare ancora «Carta di pagamento», che dice a quale modalità ministeriale corrisponde.

- **La configurazione email si legge come un elenco di impostazioni.** Le tre voci stavano una sotto l'altra in una card larga il doppio del comando: la tendina finiva a metà, l'aiuto le correva sotto per tutta la card e la parte destra restava vuota — sembrava un form lasciato a metà. Ora ogni impostazione è una riga: etichetta e comando a sinistra, l'aiuto alla stessa altezza a destra, un filo leggero fra una riga e l'altra. La casella delle email di sistema resta larga mezza riga come prima e l'aiuto, in mezza card, sta sulle ~85 lettere per riga senza bisogno di un limite suo; sotto i 992px la riga torna a una colonna e l'aiuto va sotto il comando. Anche la frase introduttiva della pagina si ferma a misura di lettura invece di correre per tutta la finestra.

- **Le tessere della scheda cliente e fornitore chiudono sulla stessa riga.** Indirizzo, contatti e dati fiscali sono tre card nella stessa riga: la colonna si allungava quanto la più alta, la card no, e sotto le due più corte restava un vuoto che sembrava una scheda non finita. Ora le tre card prendono l'altezza della riga e finiscono sul filo comune.

- **I testi di aiuto si fermano dove finisce il campo, non a una misura fissa.** La misura da libro (76 caratteri) spezzava la frase a metà scheda quando il campo era largo: sotto le «Voci contributive aggiuntive» della scheda azienda la riga finiva a metà e a destra restava mezza scheda vuota, come un paragrafo troncato. Ora la larghezza la decide il contenitore: nei campi in colonna è quella della colonna, nei campi che occupano la sezione è quella del corpo. Le note che valgono per tutta la sezione o per tutta la card — non l'aiuto di un campo, ma il testo che spiega la numerazione o i due piè di pagina — hanno invece una misura di lettura di 80 caratteri, la stessa delle note del caricamento documenti: senza, su un monitor da 1600 la riga arrivava a circa 190 caratteri e si perdeva il segno. L'aiuto di una casella di spunta è l'eccezione: non descrive un campo largo, e sotto una casella a tutta larghezza — l'incasso buono Carta del Docente nella scheda fattura elettronica — la riga arrivava a 113 caratteri con l'ultima da tre parole. Si ferma a 80ch come le note, mentre dentro una colonna resta largo quanto la colonna. L'aiuto scritto come `<small class="text-muted">` dentro un campo prende la stessa misura e gli stessi a capo degli altri, invece di restare più piccolo e più scuro. Resta a misura fissa il solo aiuto della ripartizione dei pagamenti (78 caratteri): spiega un caso raro in una frase lunga, e a tutta sezione supererebbe i 160 caratteri per riga.

- **L'anteprima di un modello email è un foglio, non un riquadro vuoto.** Il corpo era un rettangolo bianco largo quanto la scheda e alto sempre il 70% della finestra: per l'email di dieci righe di un modello standard restava sotto mezza pagina di bianco, e il messaggio si leggeva con il font con grazie del browser, che nessun client di posta usa. Ora il messaggio sta su un foglio bianco largo al massimo 680 px, centrato su una scrivania che segue il tema (chiara o scura) come nell'anteprima PDF, e l'altezza la misura lo script sul contenuto: un'email corta occupa il suo spazio, una lunga si ferma al 70% della finestra e scorre dentro. Il testo usa un carattere senza grazie da client di posta, le immagini non escono dal foglio e i link si distinguono. È solo presentazione: il testo del modello non cambia, e un modello già scritto come documento HTML intero resta com'è, senza un secondo documento attorno.

### Corretto

- **La barra delle schede resta visibile mentre si scorre.** Nelle pagine a schede lunghe — le impostazioni, la scheda di un cliente o di un fornitore — la barra si agganciava alla stessa quota della testata e, con uno z-index più basso, ci finiva sotto: appena si scorreva spariva del tutto e per cambiare scheda bisognava risalire in cima. Ora si ancora esattamente sotto la testata, alla sua altezza misurata, che cambia da pagina a pagina e quando le azioni vanno a capo; quando la testata scorre via — telefono in orizzontale — la barra risale ad agganciarsi alla barra di navigazione.

- **La scheda del cliente non lascia più mezza scheda vuota in fattura e preventivo.** La griglia a due colonne restava tale anche senza il riquadro con i dati del cliente, che è nascosto finché non se ne sceglie uno: la tendina si fermava a metà card e accanto restava mezza scheda bianca. Senza il riquadro la colonna ora è una e la tendina prende la riga; scelto il cliente il riquadro torna e con lui le due colonne.

- **Nel DDT cliente e luogo di destinazione sono larghi uguali.** La tendina del cliente stava a metà della card con il resto vuoto, mentre il campo sotto correva per tutta la larghezza: una riga a metà e una piena sembravano due schede diverse. Ora prendono la riga intera entrambe, e il campo della destinazione usa la classe della griglia invece di uno stile in linea. Anche una griglia che resta con un solo campo lo fa largo quanto la riga, invece di lasciargli mezza colonna vuota accanto.

- **La nota dei rapporti commerciali della scheda cliente torna nel suo riquadro tratteggiato.** Le regole di quella pagina partivano da `#content form[action*="clients/form"]`, ma il form avvolge `#content` invece di starci dentro: il selettore non trovava nulla, e la nota restava un paragrafo nudo fermo a 76 caratteri in una card da 1162px, con la griglia dei campi al passo standard. Ora il blocco parte dalla classe del form (`.ip-client-form #content`) e tornano il riquadro tratteggiato con il suo riempimento nei due temi, i gutter 16/6 della card e il rientro con la freccia dell'aiuto sul codice destinatario. Il 42ch locale non torna: dentro colonne da 334px accorciava la riga di 47px lasciando un vuoto a destra, e ora la riga la ferma la colonna.

- **L'anteprima di un modello email si riapre quante volte serve.** Il pulsante la manda in una scheda nuova mentre il form resta aperto: la POST faceva ruotare il token CSRF, così il secondo clic — quello di chi corregge il testo e ricontrolla — veniva respinto, e la scheda nuova finiva su «Pagina non trovata» perché il rimando del filtro puntava a un indirizzo che risponde solo in POST. Per quella sola richiesta, che non scrive niente e mostra il corpo dentro un iframe senza script, il token ora si verifica come gli altri ma non si rinnova: il form rimasto aperto continua a valere.

- **La casella email di sistema non mostra più `&lt;` e `&gt;`.** Nella tendina delle impostazioni email l'etichetta del mittente era composta con le entità già scritte e poi passata a `esc()`: venivano codificate una seconda volta e nel browser si leggevano i caratteri `&lt;` e `&gt;` invece delle parentesi angolari attorno all'indirizzo. Ora le parentesi sono caratteri veri, escapati una sola volta insieme al resto del testo, e la riga sta in un partial con il suo testo di regressione.

- **L'autofattura non finisce più con mezza riga vuota.** Nella griglia a due colonne la descrizione stava fra l'indirizzo del fornitore e gli importi, e con la natura in fondo l'ultima riga restava con un campo solo e metà card libera accanto. La descrizione ora chiude la griglia a tutta larghezza — è testo, non un dato breve — e le righe sopra restano in coppia, con aliquota e natura una accanto all'altra. A 375px resta una colonna sola, come prima.

- **Le ultime tre schede che chiudevano con mezza riga vuota ora chiudono piene.** Restavano la serie numerazione del DDT, la password del server SMTP in «Email e mittenti» e, nei conti di saldo, l'intestatario: ognuno era l'ultimo campo di una griglia a due colonne e occupava mezza card con il resto vuoto accanto. Ora prendono la riga intera come la descrizione dell'autofattura, e a 375px restano tutti a una colonna sola.

- **Nel conto di saldo il BIC ha una casella della misura del codice.** Il BIC era finito a tutta riga con la casella larga come la card: un codice di undici caratteri in un campo da 950px, con metà spazio vuoto che lo faceva sembrare senza limite. Ora sta in mezza colonna accanto al codice SIA — i due codici brevi si ricontrollano insieme — e la casella si ferma a 160px, la stessa misura del SIA, mentre l'IBAN resta a tutta riga perché è lungo 27 caratteri. A 375px tornano uno sotto l'altro come il resto della griglia.

- **Su telefono l'intestazione di RiBa si legge in colonna.** «Conto di accredito», la tendina e «Genera flusso» non stanno in 343px: l'etichetta restava a sinistra con la tendina accanto e il pulsante andava a capo sotto l'etichetta, sfalsato rispetto alla tendina che lo precede. Sotto i 576px le tre parti ora si impilano nell'ordine in cui si leggono — etichetta, tendina a tutta riga, pulsante — mentre da tablet in su la testata resta com'era.

### Rimosso

- **L'impostazione delle filigrane PDF non c'è più.** Il campo «Abilita le filigrane nel PDF», nella sezione Stampa PDF della scheda Fatture, non faceva niente: prendeva testo libero e nessun modello lo leggeva, perché Dompdf ignora la marcatura `<watermarktext>` del vecchio template — il timbro «Pagato» adesso sta nel modello. Un campo che accetta un valore e non produce nulla inganna più di un'opzione che non c'è: tolto dal modulo e dall'elenco dei campi salvabili. Il valore eventualmente salvato resta nel database senza essere letto, come le altre chiavi di impostazioni non più esposte.

## [v0.27.0] — 2026-12-05

### Aggiunto

- **Il portale cliente pagina fatture, preventivi e pagamenti.** Gli elenchi caricavano l'archivio intero del cliente: chi ha qualche anno di documenti si trovava una pagina lunghissima da scorrere sul telefono, e la pagina cresceva a ogni anno che passava. Ora ogni elenco legge una pagina (righe per pagina dalle Impostazioni, scelte nel footer della tabella) con il pager in fondo: «Pagina 1 di 2», i numeri, precedente e successiva. Accanto al titolo resta il totale dell'elenco, non le righe della pagina: «17» su due pagine di quindici dice quanti documenti ci sono, «15» no. Il selettore delle righe funziona anche qui, dove `ipOn` del layout riservato non esiste: senza il ripiego il cambio restava muto proprio nel portale, cioè la' dove serviva.

- **La scheda azienda chiede quanto versato a previdenza complementare, e il prospetto lo deduce.** È l'unico dato della scheda che non si ricava dai documenti: il fondo pensione si paga fuori dall'applicazione, e solo chi compila la scheda sa quanto è stato versato nell'anno. Nel regime ordinario il versamento riduce il reddito imponibile IRPEF fino a 5.164,57 € l'anno (art. 8, comma 6, D.Lgs. 252/2005; il tetto sta in `FinanceService` come la soglia dei 200 € dell'addizionale comunale). Sopra il tetto il prospetto avvisa che la deduzione si ferma lì: l'IRPEF calcolata resta identica a quella di chi versa esattamente il tetto, e senza l'avviso il campo sembrerebbe ignorato. Nel forfettario e nelle società di capitali non si deduce — là l'imponibile è una quota dei ricavi o l'utile della società, non il reddito della persona — e anche in questo caso il prospetto lo dice, invece di lasciare il versamento senza effetto e senza spiegazione. Il versato è dell'anno e non della scheda: prima era un campo solo sull'azienda, e l'anno dopo il prospetto continuava a dedurre un versamento fatto l'anno prima, abbassando la stima senza che nulla lo dicesse. Ora la scheda mostra e salva il versato dell'anno in esame — l'anno in etichetta, così cambiando periodo si vede che il valore è un altro — e i versamenti già registrati sono stati spostati sull'anno della migrazione.

- **Scheda azienda, clienti e fornitori controllano partita IVA, codice fiscale e codice destinatario.** Sull'azienda erano tutti `permit_empty`: si poteva salvare «123» e scoprirlo dallo scarto dello SdI, con la fattura già numerata e consegnata. Le stesse regole valgono ora anche per l'anagrafica di clienti e fornitori, dove quei valori finiscono in ogni fattura emessa o ricevuta e il codice destinatario era fermo a `max_length[7]`. Ora la partita IVA passa la cifra di controllo — con il prefisso «IT», gli spazi e i punti che ci sono quando si copia da una visura — e il codice fiscale è verificato a 16 caratteri con la sua lettera di controllo o, per società ed enti, come partita IVA. Il codice destinatario deve essere di sei o sette caratteri alfanumerici: sei sono i codici univoci ufficio delle pubbliche amministrazioni, che lo schema della fattura ammette, e che la vecchia `max_length[7]` lasciava passare anche a cinque. Le partite IVA estere restano accettate con il solo controllo dei caratteri, perché il numero lo assegna il paese d'origine. Un dato già salvato e sbagliato non si corregge da solo: alla prima modifica della scheda la stessa regola lo segnala, invece di lasciarlo arrivare al SdI.

- **La lista fatture filtra per scadenze vicine e per pagamenti parziali.** Trovare gli incassi da inseguire voleva dire scorrere l'elenco e leggere riga per riga saldo e data: due menu nuovi nella testata rispondono alle due domande che si fanno davvero. «Scadenza» tiene le fatture che scadono entro i prossimi 7 o 30 giorni e hanno ancora un residuo — le saldate non scadono e le bozze non sono ancora emesse, quindi restano fuori; chi è già in ritardo resta dentro invece di vivere solo sotto lo stato «Scadute», perché un arretrato è l'incasso più urgente di tutti, non uno che scade domani. «Pagamento» tiene gli acconti: qualcosa incassato, qualcosa ancora aperto, che è la sola differenza fra una fattura saldata e una da incassare. I due filtri si combinano con periodo, stato, tipo, SdI e preferiti, e i totali della barra periodo e dei mesi — «Da incassare» compreso — seguono la stessa selezione invece di raccontare l'intero anno; anche le azioni di gruppo le ricevono, e la riga vuota li nomina. Il giorno limite è calcolato in PHP (una sola funzione, `InvoiceModel::scadenzaEntro()`) perché Postgre e MariaDB scrivono l'aritmetica delle date in due modi diversi.

- **Le azioni di gruppo possono agire su tutte le righe filtrate.** La barra sotto le liste spuntava una pagina per volta: con 25 fatture davanti e 130 sotto, «segna come pagate» ne toccava venticinque e le altre restavano da fare pagina per pagina, proprio a chi aveva appena filtrato l'anno credendo di aver scelto quello. Ora, quando l'elenco filtrato è più lungo della pagina, accanto al conteggio compare «Seleziona tutte le N righe filtrate» e la barra dice quante restano fuori («108 fuori dalla pagina»); con la scelta attiva il conteggio è quello dell'elenco, la somma delle caselle sparisce — sarebbe quella della sola pagina — e la conferma dell'azione chiede su quel numero: «Agirai su tutte le 133 righe filtrate: 108 sono fuori dalla pagina mostrata». Il modulo manda `scope=all` con i filtri accesi e il server rilegge gli id con la stessa query della lista — nessun elenco di caselle in viaggio, e un filtro aggiunto domani vale da sé anche per le azioni. Togliendo una casella, o spuntando «tutte», si torna alla pagina; se tutto è già visibile il comando non compare. Vale per fatture, preventivi, spese e pagamenti.

- **Preventivi e pagamenti si esportano dalla lista.** Le due liste avevano i filtri di fatture e spese ma non il bottone che ne cava il foglio: chi voleva il file filtrato doveva rifare le scelte nel modulo «Esporta», che del periodo tiene conto ma dello stato dei preventivi e del metodo dei pagamenti no. Ora la barra in coda all'elenco — la stessa delle fatture e delle spese — c'è anche qui, e porta con sé i filtri accesi (stato e preferiti per i preventivi, metodo e periodo per gli incassi, ordinamento compreso). Le righe non le rilegge una query gemella scritta apposta per l'esportazione: file e schermo passano dalla stessa query, quella della pagina senza la pagina — `QuoteModel::getAllWithStatus()` e il nuovo `PaymentModel::getAllForList()`, ricavato da `getPage()` — così un filtro aggiunto domani alla lista arriva da sé nel file, e le due cose non possono raccontare storie diverse. Con la lista vuota la barra non compare: non c'è niente da esportare.

- **La lista fatture si filtra per stato SdI.** Lo stato della trasmissione si vedeva solo riga per riga: per sapere cosa non era ancora partito bisognava scorrere l'anno e aprire le fatture una a una. Il menu «SdI» nella testata della lista ha tre voci — «Da inviare» (mai trasmesse, bozze escluse: non hanno ancora un numero e non c'è niente da spedire), «In attesa» (inviate senza esito, comprese quelle del canale manuale) e «Scartate» (ultima trasmissione con scarto: una fattura rinviata con successo non resta nell'elenco). È un taglio della lista, non un'azione: l'invio resta sulla riga, con progressivo, file e conferma propri. Il filtro si combina con stato, tipo, preferiti e periodo, e i totali in testa e sotto i mesi contano le stesse righe, così il riepilogo non dice più di quello che si vede.

- **Note nella fattura.** La fattura ha ora un campo «Note» suo, stampato nel PDF sopra le condizioni e mostrato nel portale cliente. Prima l'unico testo libero era «Condizioni fattura», che nasce dalle condizioni predefinite dell'azienda: una nota per quel documento andava mischiata ai termini di pagamento. Il campo si compila in creazione e nella sezione «Note» della modifica, passa alla copia e alle fatture generate dalle ricorrenti, ed è disponibile anche via MCP (`invoice_notes`). Le note di credito non lo ereditano: una nota scritta per la fattura originale raramente vale per lo storno.

- **Quietanze F24: letto il PDF, detto cosa manca.** Una quietanza che arriva in attesa senza importo e data ora dice il perché, e i due casi sono diversi: se sul server manca `pdftotext` il PDF non viene letto affatto, se il testo c'è ma non contiene importo e data il tracciato è di una banca che usa altre etichette. Il primo si risolve installando poppler, il secondo guardando il file o abbinandolo a mano. Lo stesso controllo compare in Stato del sistema («Lettura delle quietanze F24»), così il guasto si vede prima del primo caricamento invece che da un elenco di PDF senza cifre.
- **Quietanze F24 conservate in attesa di abbinamento.** Le quietanze che l'importazione non riesce ad abbinare — più deleghe con lo stesso importo, dati non riconosciuti, delega presa o eliminata nel frattempo, F24 non creato — non vengono più scartate: restano in un elenco nella pagina di importazione con il file già salvato, l'importo, la data, il protocollo, le righe dei tributi e il motivo per cui sono rimaste fuori. Da lì si scelgono la delega e «Abbina»: la quietanza finisce sulla delega (data, protocollo, file e tributi letti), senza ricaricare il PDF. Una quietanza in attesa si può anche scartare, e il suo file viene eliminato.
- **F24 scaduti distinti da quelli da pagare.** Nell'elenco una delega non pagata con la scadenza passata porta ora il badge rosso con i giorni di ritardo («12 giorni di ritardo»), mentre quelle ancora da versare restano gialle «Da pagare»: prima un F24 scaduto un mese fa e uno che scade fra due mesi si leggevano uguali. Accanto al saldo compare anche quante sono le scadute nell'elenco mostrato, così il totale non nasconde il ritardo. Il giorno della scadenza non è ritardo; una delega pagata non lo è mai.
- **Controllo del credito IVA nel modulo F24.** Sotto i tributi il modulo dice ora quanto credito IVA resta per l'anno della delega — quello con cui l'app chiude l'anno prima, o la cifra scritta a mano in Liquidazione IVA — quanto ne hanno già compensato le altre deleghe dello stesso anno e quanto ne porta quella che si sta compilando. La delega in modifica resta fuori dal totale delle altre, così il suo 6099 non viene contato due volte, e i numeri si aggiornano mentre si scrivono le righe. Se il 6099 supera il credito disponibile compare un avviso con la differenza: il salvataggio non viene bloccato, perché la cifra può arrivare da una dichiarazione che l'app non conosce ancora.
- **Righe dei tributi nelle deleghe F24.** Il modulo F24 ha ora una sezione facoltativa «Tributi»: codice tributo, anno di riferimento, importo a debito e a credito. Con almeno una riga l'importo della delega è il loro saldo, calcolato mentre si scrive e ricontrollato al salvataggio (i crediti non possono superare i debiti). Il credito IVA annuale compensato con il codice 6099 si toglie da solo dal credito riportato nella Liquidazione IVA, senza ricopiarlo nel campo «Credito usato fuori dalla liquidazione», che resta per i rimborsi e per le deleghe registrate senza righe. Le deleghe già salvate restano come sono.
- **Tributi letti dalle quietanze F24.** L'importazione delle quietanze legge ora anche le righe delle sezioni Erario e INPS (codice, anno, debito, credito) e le salva sulla delega abbinata o creata, se non ne ha già. Le righe si prendono solo se debiti meno crediti danno al centesimo il saldo della quietanza: con sezioni che non si riconoscono (Regioni, IMU, altri enti) o righe lette male non si salva nulla e i tributi restano da scrivere a mano. L'esito dell'importazione dice quanti tributi sono stati letti.
- **IVA versata da enti anche nella Liquidazione IVA.** La striscia dei totali in testa alla pagina ha ora la voce «IVA versata da enti»: l'IVA in scissione dei pagamenti dell'anno, esclusa dal debito perché la versa la pubblica amministrazione (il perché è nel suggerimento sull'etichetta). Prima questa cifra esisteva solo nella card IVA della bacheca; senza fatture in split payment la voce non compare.
- **Riga dei totali nella Liquidazione IVA.** Sotto l'ultimo periodo della tabella c'è ora una riga «Totale anno» con IVA a debito, IVA detraibile, da versare nell'anno e credito che resta a dicembre; la striscia in testa resta, così i numeri si leggono anche appena aperta la pagina. La colonna «Riporti» resta vuota: sommare i crediti riportati periodo per periodo non significa niente.
- **Liquidazione IVA più leggibile.** Nella tabella gli importi a zero sono in tono attenuato, la cifra da versare è in grassetto e il periodo con la prossima scadenza è evidenziato con l'etichetta «Prossima», così si vede subito dove c'è qualcosa da fare.
- **La lista pagamenti ha il periodo.** Era l'unica lista senza filtro di periodo: la testata diceva «Incassato» sull'intero archivio anche a chi cercava il solo novembre, e la cifra non seguiva nessuna scelta. Nella testata ci sono ora due menu compatti accanto a quello del metodo, Anno e Mese — gli anni sono quelli in cui è entrato qualcosa, non quelli delle fatture, perché un incasso di gennaio può cadere in un anno senza fatture emesse — e il totale segue la scelta: «Incassato 1.234,00 € · nov 2026 · 3 pagamenti» è la somma delle righe che si leggono sotto, non dell'archivio. Metodo, anno, mese e ordinamento si conservano a vicenda nei link dei menu, e i mesi si possono combinare con l'anno o leggere su tutti gli anni. Su un telefono da 375 px la riga del totale va a capo invece di troncarsi sulla cifra.

### Modificato

- **La scheda azienda si legge più in fretta.** L'identità fiscale passa a tre colonne sui monitor larghi: la griglia a due stendeva un CAP o una provincia su un campo da 800px, e la scheda occupava due schermate per dati che stanno in una. I testi di aiuto si fermano a una misura da libro invece di attraversare tutta la sezione; la nota che vale per l'intera sezione e non per un campo solo — il logo di ripiego, il testo dei piè di pagina — prende invece la larghezza della sezione, invece di restare spezzata a metà colonna con mezza pagina vuota accanto. E il codice esercente Carta del Docente — un codice, non un indirizzo — sta in un campo corto. L'indirizzo prende due colonne e CAP, città e provincia tornano nell'ordine in cui si legge una via, invece del CAP dopo la provincia. Il regime fiscale e il codice Carta del Docente stanno sulla stessa riga: la tendina del regime tiene abbastanza spazio da non troncare nemmeno la voce più lunga («RF21 — Forfetario di APS e ODV…»), il codice prende il resto. Nel blocco dei contributi lo schema INPS passa a tutta riga e aliquota e versamenti si affiancano, così non resta la mezza riga vuota che c'era accanto a «Versamenti a previdenza». Le due addizionali hanno un solo testo di aiuto sotto la coppia, invece di uno appeso alla regionale che lasciava la comunale senza spiegazione. Le «Voci contributive aggiuntive» ora sono un elenco e non un form: testata di colonna su fondo neutro, righe separate da un filetto, «Aggiungi voce» come ultima riga dell'elenco e il comando che cancella una voce in tono neutro finché non ci si passa sopra. L'elenco prende la larghezza della sezione — prima si fermava a 1120px e su un monitor largo restava mezza riga vuota alla sua destra — e cresce solo la colonna del nome: aliquota, base e casella hanno la misura del loro contenuto, invece di allargarsi anche loro riempiendo la colonna «Deducibile» di spazio per un quadratino. La testata dice già «Deducibile», quindi l'etichetta non si ripete su ogni riga; sotto i 900px, dove la testata sparisce, torna a farsi vedere. Prima i campi stavano a giro libero dentro un riquadro grigio, con il pulsante appeso sotto e una ✕ rossa accesa su ogni riga. Le caselle «Azienda predefinita» e «Attiva» chiudono l'identità invece di stare in fondo a «Regime e imposte», dove sembravano le ultime righe della tabella dei contributi. I testi di aiuto vanno a capo senza lasciare una parola sola sull'ultima riga — «amministrazione.», «300x100px.» — e i titoli delle forme si dividono a metà invece di lasciare «ordinario» da solo sotto un rigo pieno: il browser sposta una parola dalla riga prima (`text-wrap`), senza toccare il testo. Nei loghi l'anteprima ha una scacchiera appena percepibile — serve a far vedere che un PNG è trasparente, non a farsi guardare al posto del logo — e la nota sul logo di ripiego sta sotto le due anteprime a cui si riferisce, non in fondo alla sezione accanto alla nota sul piè di pagina.

- **La scheda azienda non butta più il lavoro non salvato.** Si compila in punti distanti, alta più di due schermate: chi aveva cambiato tre campi e cliccava una voce del menu perdeva tutto senza un avviso, perché la navigazione parziale sostituisce solo il contenuto e nessun *unload* segnala l'uscita. Prima di lasciare la pagina con modifiche in sospeso compare la stessa modale delle righe documento («Uscire senza salvare?»), e vale per i link del menu, per «Annulla» e per il ritorno indietro del browser; salvando non chiede nulla. La guardia è un modulo a sé (`ip-dirty-form.js`) agganciato al form con `data-dirty-guard`, non alla singola scheda: basta l'attributo perché valga anche per le altre. Non conta gli eventi ma confronta i valori con quelli iniziali, perché le tendine che si inizializzano riscrivono la propria `select` e facevano risultare modificata una scheda appena aperta.

- **L'elenco delle aziende è fatto di schede.** Un soggetto giuridico si riconosce dai suoi dati, non dal numero di riga: al posto della tabella a quattro colonne c'è una scheda per azienda con ragione sociale, forma, partita IVA, codice fiscale, sede ed email (solo se compilati), i badge «In uso», «Predefinita» e «Sospesa», e le azioni nel piè della scheda. Prima le azioni stavano in una colonna che sotto i 768px spariva, quindi dal telefono non si poteva né passare a un'altra azienda né modificarla; ora «Passa a questa», «Modifica» e il menu delle altre azioni restano lì a ogni larghezza. Le schede si dispongono da sole su due o tre colonne quando c'è spazio, e il conteggio in testa dice quante sono.

- **La riga vuota delle liste dice quali filtri sono accesi.** Diceva solo «Nessuna fattura presente»: chi aveva scelto un mese sbagliato, lasciato acceso «Preferite» o uno stato senza risultati credeva che l'archivio fosse vuoto, e doveva tornare ai menu della testata per capirlo. Ora l'elenco vuoto nomina in parole periodo, stato, tipo e preferiti (per le fatture anche lo stato SdI), e offre «Azzera i filtri» — uno solo — soltanto quando i filtri sono più d'uno: con uno solo il ritorno è già il menu che l'ha acceso, e un secondo comando per la stessa cosa sarebbe il rumore da cui questa riga è nata. L'anno scelto nel selettore in sidebar resta fuori dall'elenco: è il contesto in cui si sta navigando, non un filtro acceso in quella lista, e su un archivio ancora vuoto l'anno in corso resta comunque valido — nominarlo avrebbe fatto credere di aver filtrato qualcosa. Si nominano i mesi, che si scelgono nella barra della lista, e un anno diverso da quello globale, che lì è la lista ad averlo scelto. Vale per fatture, preventivi e spese; la lista pagamenti nominava già il proprio periodo.

- **La barra delle azioni di gruppo dice il totale delle righe scelte.** Mostrava solo quante righe erano spuntate: la cifra si sommava a mano, ed era proprio quella che serve prima di «Segna come pagate» o di un'esportazione. Ora accanto al conteggio c'è la somma (per le fatture anche il residuo, «da incassare …», che è il saldo e non il totale), nelle quattro liste — fatture, preventivi, spese e pagamenti. La somma la fa lo script sulle cifre che ogni casella porta con sé, perché la selezione esiste solo nel browser; la formattazione resta quella delle impostazioni (separatori e posizione del simbolo di `format_currency`), così la cifra si legge come tutte le altre della pagina.

- **Asset versionati con l'impronta del contenuto.** Il `?v=` di CSS, JS e immagini era la data di modifica del file: comoda in sviluppo, sbagliata in produzione, perché un deploy riscrive la data di tutti i file scaricati e quindi cambiava l'indirizzo anche degli asset rimasti identici. Risultato: a ogni rilascio ogni browser riscaricava i circa 300 KB di CSS e tutto il resto, e il service worker buttava e risalvava ogni voce in cache. Ora la versione è l'impronta del contenuto (otto caratteri di md5, gli stessi già usati per i font): l'indirizzo cambia solo quando cambiano i byte, che è quello che la cache di un anno e `immutable` promette.

- **Il periodo della lista pagamenti non parte dall'anno della barra laterale e, se è vuoto, sa uscirne.** Con l'anno scelto nella sidebar la lista poteva aprirsi già vuota, perché non è detto che quell'anno abbia incassi: ora parte da «tutti gli anni» e l'anno si sceglie dal menu della testata (`?year=` continua a valere). Quando il periodo scelto non ha incassi la riga vuota lo nomina («Nessun incasso in dic 2026.») e offre «Togli il periodo», che riporta a tutti gli anni e tutti i mesi tenendo metodo e ordinamento.

- **Il logo prende la versione dal contenuto.** `logo_url()` metteva nell'indirizzo la data di modifica del file, quindi l'indirizzo del logo cambiava a ogni deploy anche restando lo stesso disegno, e i browser lo riscaricavano a ogni rilascio. Ora è l'impronta del contenuto, come per gli altri asset: cambia quando cambia l'immagine.

- **Ordinamento e filtro restano insieme.** Scegliere un filtro non riporta più l'elenco all'ordine predefinito: i menu di stato, tipo, preferiti, metodo di pagamento e anagrafica portano nel loro indirizzo anche la colonna e il verso scelti, quindi una lista ordinata per importo resta ordinata per importo dopo il filtro. Prima il difetto stava in tutte le liste, e chi aveva appena ordinato credeva che l'ordinamento non funzionasse. Vale per fatture, preventivi, spese, pagamenti, clienti e fornitori, e anche per la barra dei mesi: anno e mese si scelgono con link che ora portano con sé anche colonna e verso, compresa la selezione multipla di mesi con Shift e Ctrl (che l'indirizzo lo ricostruisce nello script).

- **Service worker e manifest sempre ricontrollati.** L'app registra il service worker a un indirizzo che porta l'impronta del file e con `updateViaCache: 'none'`: un aggiornamento arriva al primo caricamento invece di restare fermo in una copia in cache — anche quando la copia è quella di una cache intermedia, che per l'indirizzo nudo poteva avere anni di scadenza. Il manifest continua a non essere messo in cache (`no-store`), e ora un test lo verifica sulla risposta vera: le icone non restano quelle di un rilascio precedente su un'app installata.

- **Conversione preventivo → fattura: le note restano note.** Le note del preventivo finivano in «Condizioni fattura» al posto dei termini di pagamento; ora vanno nelle note della fattura, e le condizioni prendono il predefinito dell'azienda come in ogni fattura nuova.
- **Conferma di uscita più chiara.** La modale che compare lasciando un documento con righe non salvate chiede «Uscire senza salvare?» e spiega solo la conseguenza, senza ripetere il titolo. Il pulsante per restare dice «Continua a modificare» invece di «Annulla», che era la stessa parola del pulsante appena premuto in testata, e ha il fuoco: Invio non butta più il lavoro. Tutte le conferme dell'app perdono la ✕ (restano i due pulsanti e Esc) e le icone d'avviso nel testo e nel pulsante, che ripetevano quello che il rosso dice già.

- **Lista pagamenti: in testa quanto è entrato.** La testata della card mostra ora «Incassato» con la somma dei pagamenti (secondo il filtro del metodo scelto) e il numero dei pagamenti come contesto, al posto di un secondo titolo «Pagamenti» con icona e conteggio. La colonna «Stato», che ripeteva «Saldata» su ogni riga, non c'è più: l'eccezione (parziale, rimborsata) compare accanto al numero della fattura. L'importo è l'ultima colonna, accanto alle opzioni, e non resta più isolato a metà riga.
- **Testate delle liste più asciutte.** In tutti gli elenchi la testata della card perde l'icona nel riquadro e il conteggio non è più una pillola colorata ma un numero in tono attenuato accanto al titolo. Le etichette dei filtri a tendina sono in tondo («Metodo di pagamento Tutto») invece che in maiuscolo spaziato. Con il mouse, il pulsante «⋯» delle righe si disegna solo sulla riga sotto il puntatore, quando ha il fuoco o con il menu aperto; sul tocco resta sempre visibile.

- **Filtri anche nella lista pagamenti.** È l'ultima che aveva una casella «Cerca» dentro la card: era la seconda ricerca della pagina, dopo quella globale in topbar, e ora non c'è più. Il metodo di pagamento è un menu nella testata col metodo scelto sul pulsante e «Tutti» in testa, e sotto i 576px il solito «Filtra» col numero dei filtri accesi. Il filtro viaggia come segmento (`payments/method/3`), così paginazione e ordinamento lo conservano.
- **Filtri nella testata anche negli altri elenchi.** Preventivi, spese e anagrafiche hanno i filtri dove li ha l'elenco fatture: menu a tendina col valore scelto sul pulsante dentro la testata della card, e sotto i 576px un solo «Filtra» col numero dei filtri accesi. Sparisce la fascia a due righe sopra la barra dei mesi (circa 100px di comandi prima del primo documento) e sparisce la casella «Cerca» della card: era la seconda ricerca della pagina, dopo quella globale in topbar, che questi elenchi li trova già.
- **«Importata» nell'elenco fatture è un'icona, non una riga.** Sulle fatture arrivate da un altro gestionale la parola stava sotto il numero, e ogni riga importata era alta il doppio per ripetere una cosa uguale su tutte: il numero — la sola informazione che distingue una riga dall'altra — scendeva di una riga. Ora accanto al numero resta una piccola icona di scaricamento, con l'esito e il messaggio dell'importazione nel suggerimento (e nell'etichetta per gli screen reader, che un suggerimento non lo leggono). Le righe importate tornano alte come le altre.
- **Elenco fatture: filtri nella testata della tabella e una sola ricerca.** Stato, tipo e preferiti non occupano più una fascia a due righe sopra la barra dei mesi: sono tre menu a tendina dentro la testata della tabella, con il valore scelto sul pulsante («Stato: Scaduto») e il bordo nel colore d'accento quando un filtro è acceso. A 1280 px la prima fattura sale di circa 100 px. Sul telefono i tre menu stanno chiusi dietro un unico pulsante «Filtra», che porta il numero dei filtri accesi: aperti facevano ricrescere la testata da ~65 a ~159 px, più di quanto avessero tolto. La casella «Cerca» della card è sparita: era la seconda ricerca della pagina, dopo quella globale in topbar, e cercava un'altra cosa con la stessa parola. Preventivi, spese e le altre liste tengono la barra a gruppi di prima.
- **La colonna «Creato» ora si chiama «Data».** Nelle liste di fatture, preventivi e archivio la colonna mostra la data del documento, non quella in cui è stato inserito in archivio: «Creato» era il calco dell'inglese *Created*, e su una fattura datata 3 marzo e registrata il 10 lasciava il dubbio su quale delle due date si stesse leggendo. Anche il filtro di ordinamento porta ora lo stesso nome.
- **Il saldo in scissione dei pagamenti si spiega da solo.** Nell'elenco fatture una fattura con esigibilità IVA «S» ancora da incassare porta accanto al saldo il segno «SP», con il perché nel suggerimento: il saldo è l'imponibile perché l'IVA la versa l'ente, e accanto alle righe ordinarie la colonna sembrava sbagliata di un'IVA. Le fatture già saldate restano senza segno: il loro saldo è zero comunque, e ripetuto su tutte le righe PA sarebbe solo rumore.
- **Riepilogo del periodo in gerarchia.** Nella striscia sotto i mesi delle liste documenti l'IVA è ora in tono attenuato e un gradino più piccola — è una partita di giro — mentre il saldo passa in ambra finché c'è da incassare, e in rosso solo se negativo. Prima le cinque cifre avevano lo stesso peso, e l'unica che è liquidità si leggeva come le altre.
- **Quietanze da abbinare: la delega giusta già scelta.** Nel select di una quietanza in attesa le deleghe con lo stesso importo stanno ora in cima, e la più vicina alla data del versamento è già selezionata: sono le candidate che l'abbinamento automatico ha lasciato aperte, e cercarle fra tutte le deleghe dell'azienda era il lavoro da fare a mano. Le altre restano sotto, nello stesso select, perché il suggerimento si può correggere.
- **Modulo F24 riordinato.** I campi della delega seguono l'ordine in cui si compilano — scadenza e importo, periodo e pagamento, conto di addebito e nota — e modello e quietanza hanno una sezione «Documenti» propria, affiancati. Le righe dei tributi hanno colonne proporzionate al contenuto e, sul telefono, si leggono una scheda per riga invece di cinque caselle strette; scadenza e importo sono dichiarati obbligatori, e il periodo si ferma a 20 caratteri come al salvataggio.
- **Credito IVA riportato da solo all'anno dopo.** Nella Liquidazione IVA il campo «Credito IVA dall'anno prima» lasciato vuoto vale il credito con cui l'app chiude l'anno precedente, che a sua volta risale anno per anno: prima andava ricopiato a mano ogni gennaio, e dimenticarlo falsava tutta la liquidazione. Una cifra scritta, zero compreso, vince sempre: serve quando il credito è stato rimborsato o compensato in F24. Il nuovo campo «Credito usato fuori dalla liquidazione» raccoglie la parte compensata in F24 con altri tributi o chiesta a rimborso e la toglie dal riporto, che resta automatico. Vale anche per la card IVA della bacheca. **Attenzione:** per gli anni in cui il campo non era mai stato salvato il credito iniziale ora non è più zero ma quello calcolato sull'anno prima.
- **Bacheca più sobria.** Le finestre non hanno più il filetto colorato in testa né l'icona tinta: il bordo è neutro per tutte. Le cifre grandi sono nel colore del testo, e restano colorate solo quando segnalano qualcosa (fatture scadute, saldo con scadute, IVA a credito, Indice negativo). Le sparkline hanno un solo tono neutro, e quella del saldo da incassare non scende più sotto la linea nei mesi in cui si incassano fatture vecchie. L'Indice di redditività perde il riquadro verde dentro la card. Nella card IVA la riga «Versata da enti» non va più a capo su tre righe (il perché è nel suggerimento) e neppure le righe del dettaglio come «IVA detraibile».

### Corretto

- **Il pager porta le righe per pagina negli indirizzi che genera.** Il numero di righe vive nell'indirizzo (`?per_page=25&page_ip_invoices=2`): senza, cambiando pagina si torna al valore delle Impostazioni e la pagina che si legge non è quella che si aveva davanti. CodeIgniter ricopia nei link la query della richiesta com'è, quindi finora il numero era quello grezzo: un `per_page` costruito a mano fuori misura restava appeso alle URL mentre la lista ripiegava su 15 righe, e mandate a pagina due di un elenco che di pagine ne ha una il link raccontava una pagina che non esiste. Ora il pager condiviso scrive in ogni link il valore che la lista usa davvero — `list_per_page()`, già validato — e ce lo scrive anche per chi era arrivato senza sceglierlo: il conto delle righe viaggia con il link invece di dipendere da che cosa la richiesta aveva in `$_GET`. Lo stesso vale per i filtri «Aperte», «Pagate» e «Scadute» del portale cliente e per i pulsanti della bacheca («Vedi fatture», «Vedi preventivi», «Vedi pagamenti»): erano link costruiti a mano senza il parametro, quindi cambiando stato la lista tornava alle righe delle Impostazioni; ora passano da `ip_list_url()` e portano con sé il numero di righe che si stava leggendo.

- **L'addizionale comunale non si applica sotto i 200 € di imponibile.** La stima la sommava all'aliquota regionale su qualunque reddito, anche su un imponibile di poche decine di euro, dove non è dovuta: è la soglia minima di esenzione dell'art. 1, comma 4, D.Lgs. 360/1998, che i comuni non possono abbassare. Sopra la soglia resta piena, perché è un'esenzione e non una franchigia da scontare: al centesimo dopo i 200 € torna tutta. Nella riga «Addizionali regionale e comunale» il tasso in etichetta è così quello che si versa davvero, e la sotto-voce della comunale dice «esente fino a 200 € di imponibile» invece di mostrare uno zero senza motivo.
- **Lo schema INPS dice a cosa serve e non sceglie da sé.** L'aiuto sotto il selettore parlava di contributo fisso e minimale anche con «Gestione separata» scelta, dove quel fisso non esiste; e una scheda senza scelta mostrava «Gestione separata» come se fosse stata scelta, portando una ditta individuale artigiana sulla cassa sbagliata senza che nessuno l'avesse deciso. Ora gli aiuti sono due, uno per schema — la gestione separata nomina chi ci rientra (professionisti senza cassa propria, collaboratori, amministratori), gli artigiani avvertono che l'aliquota del campo sopra vale sull'eccedenza e non sul contributo fisso — e la tendina apre su «Da scegliere — intanto la stima usa la gestione separata»: il ripiego del calcolo resta, ma non si presenta più come una scelta fatta.
- **Le icone del manifest PWA si versionano da sole.** `manifest.json` era un file statico con `?v=3` e `?v=2` scritti a mano: rigenerata un'icona, il suo indirizzo non cambiava, quindi chi aveva l'app installata continuava a vederla vecchia finché qualcuno non si ricordava di alzare il numero. Ora il manifest lo costruisce l'app (`app/Services/PwaManifest.php`) e lo serve `/manifest.json` con `no-cache`, e ogni icona porta `?v=<data di modifica>`, come tutti gli altri asset. Il file in `public/` non c'è più: lasciato lì, il webserver lo servirebbe al posto della rotta.
- **Gli asset senza `?v=` non restano più in cache per un anno.** `public/.htaccess` e lo snippet nginx dei documenti davano la cache lunga a qualunque `.css` o `.js`, anche chiesto a indirizzo nudo. Quell'indirizzo non cambia a ogni rilascio: dopo un deploy la copia vecchia restava valida per un anno, e dietro un CDN restava servita anche molto più a lungo di quanto dicesse l'origin. Ora la cache lunga e immutabile vale solo per gli indirizzi con `?v=`, mentre lo stesso file senza versione risponde `no-cache`. Il service worker non precarica più due immagini a indirizzo nudo e, per un asset senza versione, chiede al server invece di servire la copia in cache aggiornandola dopo. Le copie già ferme in un CDN davanti al sito vanno eliminate una volta sola (Purge by URL).
- **L'importo della card IVA apre la liquidazione.** La cifra grande era un testo semplice e il clic non faceva nulla, mentre nelle altre finestre KPI apre il dettaglio: ora porta alla pagina Liquidazione IVA dell'anno mostrato, come il titolo della card.
- **Card IVA della bacheca: le righe tornano col saldo.** Il totale è quello della liquidazione (quanto si versa nell'anno meno il credito che resta a dicembre) e comprende il credito portato dall'anno prima, l'acconto di dicembre e gli interessi trimestrali; il dettaglio mostrava solo IVA a debito e detraibile, quindi le cifre non sommavano al totale. Ora ci sono anche le righe «Credito dall'anno prima», «Acconto versato» e «Interessi trimestrali» (solo quando valgono qualcosa), e l'IVA in split payment compare sotto, come annotazione fuori dal saldo.
- **«Personalizza finestre» senza la finestra IVA per le forfettarie.** La card IVA non compare per un'azienda forfettaria, ma il pannello offriva ancora la voce «IVA»: una finestra da ripristinare che non mostrava niente. Ora la voce c'è solo quando la card esiste.
- **«Scaduto» nell'elenco Scadenze conta solo le fatture.** Il riepilogo sommava nel «Scaduto» anche gli F24 e il bollo da versare, mentre «Da incassare» contava solo le fatture: due cifre vicine che misuravano cose diverse. Ora entrambe riguardano le fatture, e le imposte da versare restano nel totale della loro fascia.
- **Fasce delle Scadenze tradotte.** «Scadute», «Entro 7 giorni», «Entro 30 giorni» e «Oltre 30 giorni» erano scritte solo nel codice: con l'interfaccia inglese restavano in italiano. Ora hanno la traduzione in entrambe le lingue.
- **Le note scritte in creazione arrivano davvero nel documento.** Il form di creazione ha i campi «Note» e «Condizioni fattura», ma il salvataggio copia su DB solo le chiavi che hanno una regola di validazione, e per queste due non c'era: la fattura nasceva con i campi vuoti, senza nessun errore, e il testo digitato spariva (nella modifica invece si salvava, perché lì la scrittura non passa da quel filtro). Ora le due chiavi hanno la loro regola: le note restano e le condizioni, se lasciate vuote, prendono ancora il predefinito dell'azienda.
- **Le note in creazione non toccano più i campi sopra.** I due campi stavano fuori dalla griglia dei dati generali e subito dopo di essa: la griglia non ha margine sotto di sé e il campo non ne ha sopra, quindi l'etichetta «Note» finiva appiccicata all'ultima riga (il suggerimento del conto di saldo), a ogni larghezza. Ora un campo isolato che segue una griglia porta i sedici pixel che separano due campi consecutivi, come c'è già fra le note e le condizioni.
- **Le righe di fattura e preventivo si leggono anche dal telefono.** A 375 px le sei colonne di «Righe» non stanno nei 305 px della scheda e, con gli importi che non vanno a capo per non spezzare le cifre, la tabella sforava il riquadro e quantità, prezzo e totale si accavallavano. Sotto i 576 px ogni riga diventa un blocco: articolo e descrizione a tutta larghezza, poi quantità, prezzo, sconto e totale in due colonne, ognuno con la sua etichetta — «Quantità», «Prezzo», «Sconto», «Totale» — che la tabella ripeteva solo in testa. La quantità smette anche di mostrare il decimale grezzo del database («2.00000000») e passa da `format_amount`, come nel PDF e nel documento del gestionale. Vale per entrambi i documenti del portale cliente, che hanno la stessa tabella: fattura e preventivo. Da 576 px in su resta la tabella di prima.
- **Scrivere nelle note segna la pagina come modificata.** Le due aree di testo della sezione «Note» stanno fuori dal modulo del documento e sono legate a esso solo da un attributo `form`: lo script che segue il documento per sapere se ci sono modifiche non salvate ascoltava gli eventi dentro il modulo e non le vedeva, quindi si usciva dalla fattura senza l'avviso «Uscire senza salvare?» e il testo appena scritto andava perso. Ora gli eventi si leggono dal documento e si riconosce il proprietario del campo, così le note valgono come le altre modifiche (e la modale torna a comparire, con «Continua a modificare» sul pulsante che non butta via niente).
- **I campi della fattura elettronica sono usciti dal gruppo delle forme.** Nella scheda azienda «Regime fiscale» e «Codice esercente Carta del Docente» erano annidati dentro il radiogroup delle tre forme aziendali: per uno screen reader erano opzioni di quella scelta, e la griglia delle forme li impilava come se fossero una quarta scelta. Ora stanno sotto un'intestazione propria, «Fattura elettronica», nel corpo della sezione.
- **Le caselle di fine sezione della scheda azienda vanno a ritmo.** «Predefinita», «Attiva» e «Crea la configurazione iniziale» stavano sciolte, con un margine scritto a mano solo sulla prima; ora formano un blocco solo, staccato dai campi da un filetto, e l'etichetta di due righe dell'ultima resta accanto alla sua casella invece di scendere sotto.
- **Le voci contributive aggiuntive si leggono anche sul telefono.** Impilata, la riga metteva il comando che elimina la voce su una terza riga tutto suo, sotto la casella «Deducibile» — sembrava il comando di quella casella — e a due colonne uguali il select della base tagliava «Imponibile» in «Imponi…». Ora il nome occupa la prima riga con il comando in cima a destra, aliquota e base stanno affiancate e la deducibilità sotto, a tutta riga.
- **IVA «versata da enti» con la regola della liquidazione.** La riga dello split payment si calcolava sui soli clienti PA o con la scissione impostata sul cliente; ora usa la stessa classificazione della liquidazione, che comprende anche l'esigibilità «S» scelta sulla singola fattura: la cifra mostrata è quella che la liquidazione ha escluso dal debito.
- **Il server MCP dice all'agente cosa ha sbagliato, e non si ferma su una richiesta malformata.** Ogni rifiuto previsto da uno strumento — un cliente o una fattura che non esiste, un documento bloccato, uno sconto oltre l'imponibile, una data o uno stato fuori elenco, un parametro mancante — arrivava al client come «Errore interno durante *nome*» con un identificativo da citare al supporto, e la spiegazione restava nel solo log: l'agente non poteva correggere la chiamata. Ora questi errori tornano con il loro messaggio (una nuova `ToolException` li distingue dagli imprevisti, che restano generici e identificati come prima: SQLSTATE e nomi di tabelle non escono dal server). Nello stesso giro: le scritture di `update_client`, `update_invoice`, `update_quote` e `delete_invoice` controllano l'esito del model invece di rispondere «successo» a un salvataggio rifiutato; un batch JSON-RPC con dentro un numero non produce più un 500 ma una risposta `-32600` per quella voce, un batch vuoto viene rifiutato e oltre cento messaggi si fermano prima di girare; le righe di fattura e preventivo devono essere un elenco di oggetti, e un `items` scritto come mappa viene detto invece di fallire a metà scrittura; il campo `bank_account_id` inesistente è un errore esplicito e non un campo tolto in silenzio. `Mcp-Session-Id` viene restituito solo se il client lo manda (prima se ne inventava uno nuovo a ogni risposta, facendo credere che la sessione fosse cambiata) e la descrizione di `list_companies` dice che restituisce la sola azienda dell'integrazione, che è quello che fa dalla chiusura del buco fra aziende. Le liste — clienti, fatture, preventivi, pagamenti e le ultime fatture di `get_client` — si fermano nel database invece di caricare l'archivio e tagliarlo in PHP, e un `limit` assente o non numerico vale il default invece di restituire una riga sola (`limit=0` dava il primo risultato). Il riepilogo fatture filtra l'anno con un intervallo di date invece di `EXTRACT(...)`, così usa l'indice su `invoice_date_created`.

### Rimosso

- **Le rotte `filter/*` con le loro viste parziali e il controller `FilterAjax`.** La ricerca dentro la card degli elenchi non c'è più (resta quella globale in topbar), quindi rotte, metodi e partial non avevano più un chiamante: raggiungibili solo a mano. Resta la ricerca per parole chiave dei modelli (`*::filterByKeywords()`), che usano gli strumenti MCP, e la ricerca live delle liste di configurazione, che filtra nel browser senza passare dal server.

## [v0.26.1] — 2026-12-02

### Corretto

- **Esito «Trasmessa da altro gestionale» fuori dalla card.** Nella pagina di una fattura importata il badge dell'esito, nella card «Sistema di Interscambio», non andava a capo e usciva dal bordo destro; ora resta dentro, anche su telefono. Lo stesso vale per il badge nel titolo, che può andare a capo invece di uscire dalla riga.

## [v0.26.0] — 2026-12-02

### Modificato

- **Card IVA della bacheca allineata alla Liquidazione IVA.** Prima sottraeva dall'IVA delle vendite quella *lorda* degli acquisti, senza quota detraibile, pro rata, IVA per cassa, credito dall'anno prima e acconto: poteva indicare un credito che la liquidazione non riconosceva. Ora il saldo è quello di `Liquidazione IVA` (stesso anno, stessi numeri), le righe si chiamano «IVA a debito» e «IVA detraibile», il titolo porta il link alla liquidazione dell'anno e con «Tutti gli anni» la card mostra l'anno in corso dichiarandolo. Per le imprese forfettarie la card non compare.
- **Scadenzario e Calendario in una pagina sola: «Scadenze».** Erano due pagine sulle stesse scadenze, con due definizioni diverse. Ora c'è una voce di menu e due viste: **Elenco**, con le scadenze aperte per fascia di ritardo (scadute, entro 7 giorni, entro 30, oltre), i totali in testa, un filtro per tipo (fatture, F24, attività) e i comandi «Incassa» e «Sollecita» sulle fatture; **Mese**, la griglia di sempre con le frecce dei mesi. L'elenco legge dalla stessa lista della griglia e del feed `.ics`. Il vecchio indirizzo `/schedule` rimanda all'elenco, quindi i segnalibri continuano a funzionare.


## [v0.25.0] — 2026-12-02

### Aggiunto

- **Pro rata: stima del conguaglio.** Nella pagina della liquidazione IVA compare il pro rata definitivo stimato dalle vendite dell'anno (operazioni con diritto a detrazione sul totale con le esenti, arrotondato all'unità come dice l'art. 19-bis del DPR 633/1972), il confronto con la percentuale provvisoria e l'IVA da detrarre in più o da restituire. È solo una stima e non cambia la tabella; non riconosce le esclusioni del comma 2 (beni ammortizzabili, esenti accessorie).
- **Righe escluse dalle fatture ricorrenti.** Sul modello di una fattura ricorrente ogni riga ha la casella «Non nelle fatture ricorrenti»: la riga resta nel modello e non passa nelle fatture generate. Prima la ricorrente era sempre la copia integrale del modello.
- **Regime fiscale per azienda nella fattura elettronica.** Nella scheda azienda si sceglie il codice di `<RegimeFiscale>` tra quelli dell'Allegato A delle specifiche 1.10, compreso il nuovo RF21 (forfetario di APS e ODV, ammesso dall'11 gennaio 2027). Prima il codice veniva da un campo personalizzato dell'utente legato a una variabile d'ambiente: senza quella configurazione ogni fattura usciva come RF01, anche per un forfettario. Ora, con «Automatico», un'azienda forfettaria esce come RF19; il vecchio campo resta come ripiego. Le anteprime XML mostrano anche la descrizione di RF21.
- **Fornitori ordinabili anche per spese, totale e saldo.** Si calcolano con la stessa somma della lista, scritta come sottoquery, quindi l'ordine vale su tutti i fornitori e non solo sulla pagina mostrata.

### Modificato

- **Barra in alto più semplice su telefono e tablet.** Sotto i 992 px restano menu, marchio, ricerca e utente, tutti alla stessa altezza: il nome accanto al marchio lascia la barra e «Installa app» passa nel menu dell'utente. Il logo nella barra misura 32 px come il pulsante del menu: prima il margine trasparente del disegno lo faceva sembrare più piccolo.
- **Logo con gli angoli dei pulsanti.** La piastrella del marchio aveva angoli molto arrotondati, diversi da pulsanti e campi; ora usa lo stesso raggio, nella barra, nella pagina di accesso, nella favicon, nell'icona dell'app e nel logo del README.
- **Liquidazione IVA: prima il risultato.** La tabella dei periodi stava in fondo, sotto impostazioni e LIPE, e i totali dell'anno non c'erano. Ora la pagina apre con IVA a debito, IVA detraibile, importo da versare nell'anno e credito a fine anno, seguiti dalla tabella; impostazioni e LIPE vanno sotto.

### Corretto

- **«Riduci movimento» non nasconde più gli elementi per qualche istante.** Le entrate a cascata (pagina di accesso, grafici della bacheca, righe delle liste) partono invisibili e compaiono con un ritardo: con la riduzione del movimento la durata era già azzerata, ma il ritardo no, e gli elementi restavano vuoti fino a 600 ms. Ora compaiono subito.
- **Sui dispositivi touch gli elementi non restano spostati dopo un tocco.** Mesi della barra del periodo, stella dei preferiti, icone del menu e freccia della bacheca si spostavano o ingrandivano al passaggio del mouse; su telefono e tablet quello stato restava attivo dopo il tocco. Ora il movimento c'è solo con mouse o trackpad.
- **I pulsanti animano solo colori, ombra e pressione.** Animavano ogni proprietà, dimensioni comprese: cambiando stato un pulsante si allargava sotto gli occhi invece di comparire già pronto.
- **Il collegamento alle fatture nella scheda cliente rispetta «riduci movimento»**: scorre senza animazione quando il sistema lo chiede.

## [v0.24.0] — 2026-12-01

### Aggiunto

- **«Ordina per» sul telefono.** Sotto i 576 px le liste diventano a schede e le intestazioni spariscono: un selettore sopra la lista offre le stesse colonne, in verso crescente o decrescente, e conserva i filtri.
- **Ordinamento per colonna anche nelle altre liste.** Preventivi, pagamenti, spese, clienti, fornitori, prodotti, attività, DDT, F24 e RiBa: ogni intestazione ordinabile mostra un triangolo e un clic inverte il verso. Le colonne calcolate dopo, come spese, totale e saldo dei fornitori, non sono ordinabili.
- **Elenco fatture ordinabile per colonna.** Un clic sull'intestazione ordina per stato, numero, data di creazione, scadenza, cliente, totale o saldo; un secondo clic inverte il verso. Filtri e anno restano, e la lista torna alla prima pagina.

### Corretto

- **Il cron delle ricorrenti segnala i fallimenti.** Se una fattura ricorrente non viene generata, il giro risponde con un errore: `cron-runner.sh` lo registra come fallito, Stato del sistema lo mostra e il giro si ripete al passaggio successivo. Prima rispondeva «riuscito» e il problema si vedeva solo nel log.
- **Email delle ricorrenti non inviate ora lasciano traccia.** Cliente senza indirizzo, nessuna casella di invio, PDF non generato o messaggio rifiutato dal server di posta finiscono nel log, invece di passare in silenzio.
- **Pagina di accesso coerente con il tema.** Il pannello di sinistra restava scuro anche nel tema chiaro, l'unica superficie fuori tema da quando la barra in alto è chiara: ora segue il tema, con i colori presi dai token. Il pulsante del tema ha gli stessi angoli dei comandi dell'app, invece della forma a pillola.
- **Note di credito in coda all'elenco fatture.** Con l'ordine per numero, le note con lettere nel numero (come «NC1») finivano in cima, perché una lettera viene dopo ogni cifra. Ora stanno dopo le fatture dello stesso anno, ordinate per numero tra loro.
- **Spazio tra titolo e timbri.** Nell'intestazione della fattura i timbri di stato (Pagato, Bloccata, esito SdI) erano attaccati al numero: ora c'è lo stesso respiro del resto dell'interfaccia.

- **Esito SdI allo stesso formato dei timbri di stato.** Il badge «Trasmessa da altro gestionale» nell'intestazione e nei dettagli della fattura era più piccolo degli altri stati (10 px contro 11 px). Ora ha la stessa forma.

- **L'elenco delle fatture si ordina per numero.** Prima le fatture comparivano per data, quindi quelle importate da Fatture in Cloud, spesso con la stessa data, risultavano in un ordine senza senso. Ora si ordina per anno e poi per numero, dal più alto: 10 viene prima di 9. Resta invariato l'ordine per data nei ricavi e nella bacheca.
- Fatture e preventivi: un errore durante la creazione o il salvataggio non
  lascia più il documento scritto a metà, con righe e totali che non tornano o
  il numero già consumato. Si annulla tutto e compare un messaggio di errore.
- Anche copia di fatture e preventivi, note di credito e conversione di un
  preventivo in fattura: se qualcosa va storto non resta un documento parziale
  né un numero consumato, e al posto della pagina di errore compare il
  messaggio.
- Fatture e preventivi: una riga con la sola descrizione, senza nome
  dell'articolo, ora viene salvata; prima spariva con un messaggio di successo.
  Vale anche per l'importazione XML delle fatture emesse, la fattura creata da
  un DDT, le copie, le note di credito e le ricorrenti.
- Fatture e preventivi: se una riga non si può salvare (per esempio un codice
  articolo oltre i 60 caratteri) si annulla l'intero salvataggio e il messaggio
  indica quale riga e perché.
- Server MCP: quantità, prezzi e sconti con decimali passati a fatture e
  preventivi nuovi non vengono più moltiplicati (con la virgola come
  separatore decimale, 2.5 diventava 25).
- Server MCP: lo sconto percentuale delle righe di preventivo non va più perso,
  una riga senza quantità vale 1 come dichiarato e le righe di fatture e
  preventivi sono numerate nell'ordine in cui arrivano.
- Fatture ricorrenti: un errore durante la generazione non lascia più una
  fattura inviata vuota o parziale, con il numero consumato e il periodo già
  avanzato, né ferma le ricorrenti successive. Quella fallita si annulla per
  intero e si riprova al giro seguente del cron; l'email parte solo per le
  fatture salvate.
- Server MCP: l'importo con decimali di un pagamento non viene più
  moltiplicato (con il punto per le migliaia, 100.5 diventava 1005), e un
  importo entro il saldo non viene più rifiutato per lo stesso errore. I
  pagamenti già registrati dal server MCP vanno confrontati con l'estratto
  conto: la correzione non li modifica.
- Server MCP: su una nota di credito il rimborso scritto in positivo viene
  registrato negativo, come dal modulo web, e non può superare il residuo.

## [v0.23.0] — 2026-12-01

### Aggiunto

- Liquidazione IVA: esportazione XML della comunicazione delle liquidazioni
  periodiche (LIPE) per trimestre, controllata sullo schema ufficiale.

### Modificato

- La validazione dell'XML usa gli schemi ufficiali della fattura ordinaria,
  1.2.3 oggi e 1.2.4 dall'11 gennaio 2027, al posto del vecchio 1.2.1
  completato a mano.

## [v0.22.1] — 2026-12-01

### Corretto

- «Stato del sistema»: una copia fuori dal server eseguita da un cron di
  sistema non fa più risultare attive le automazioni quando il cron
  dell'applicazione è fermo.

## [v0.22.0] — 2026-12-01

### Aggiunto

- Copia dei backup fuori dal server su uno storage S3 compatibile (per esempio
  Cubbit) con `tools/backup-offsite.sh`: si attiva con `OFFSITE_REMOTE` in
  `writable/cron-runner.conf`, la lancia il cron dopo il backup e «Stato del
  sistema» avvisa se smette di riuscire.

## [v0.21.0] — 2026-12-01

### Aggiunto

- Liquidazione IVA per cassa, con la data del pagamento sulle spese (presa
  dalla riconciliazione o indicata nella scheda).
- Autofatture: invio allo SdI col canale configurato, ricevute abbinate come
  per le fatture, avviso al titolare sugli scarti ed esito registrabile a mano.
- Liquidazione IVA: acconto di dicembre (suggerito col metodo storico, con
  codice tributo e F24, scalato dall'ultimo periodo) e pro rata di
  detraibilità per anno.
- Magazzino: le righe dei DDT possono indicare un prodotto del catalogo e
  scaricano la merce finché non sono fatturate; da una spesa, «Carica a
  magazzino» propone le righe della fattura ricevuta.
- La proforma si stampa anche da una fattura in bozza, con la stessa
  numerazione PF-n/anno di quella dai preventivi.
- Le fatture a rate compaiono in Scadenzario e Calendario con una riga per ogni
  rata aperta.

### Modificato

- Moduli di IVA, rate, magazzino, bonifici e autofattura: campi raccolti in
  sezioni con titolo, pulsanti in una riga propria sotto un filo di
  separazione e distanze uguali fra sezioni ed elenchi.
- Spese: «Anteprima XML», «Autofattura» e «Carica a magazzino» stanno nel menu
  «Altro».
- Tema chiaro: la barra in alto è chiara, in continuità con il menu laterale; la
  pagina di accesso e il tema scuro non cambiano.
- «Utile e imposte»: la riga finale si chiama «Netto dopo gli F24 pagati».

### Corretto

- Fatture a rate: Bacheca, scheda cliente e report dei crediti scaduti contano
  solo le rate già scadute, ognuna nella fascia del proprio ritardo.
- Un cliente con fatture, preventivi, DDT o progetti non si può più eliminare:
  prima i documenti restavano senza intestatario.

## [v0.20.0] — 2026-12-01

### Aggiunto

- «Magazzino» (sotto Prodotti): carichi, scarichi e inventari, scorta minima e
  valore al costo. Le quantità fatturate si scalano da sole dalla data del
  primo movimento.
- «Bonifici SEPA» (sotto Spese): si scelgono le spese da pagare e si scarica
  la distinta pain.001 per l'home banking; le spese in distinta non si
  ripropongono. Il primo file va verificato con la banca.
- Fattura proforma: da un preventivo, «Altro > PDF proforma», con numerazione
  propria (PF-n/anno) e l'avvertenza che non vale ai fini fiscali.
- Autofatture TD16–TD19 dalla scheda di una spesa: numerazione propria, XML
  controllato sullo schema, data di invio. Entrano nei registri IVA fra le
  vendite e gli acquisti. L'invio allo SdI si fa dal portale dell'Agenzia o
  dall'intermediario.
- Pagamento a rate: da una fattura, «Altro > Rate», si crea il piano in parti
  uguali o si correggono date e importi. Le rate compaiono nel PDF, nell'XML
  (TP01, una scadenza per rata) e nel flusso RiBa; la scadenza della fattura
  segue la prima rata aperta.
- «IVA» (in Analisi): liquidazione mensile o trimestrale con credito
  riportato, interessi dei trimestrali, scadenze, codici tributo e delega F24;
  registri di vendite e acquisti per periodo, anche in CSV.
- Categorie di spesa: quota di IVA detraibile (100% se non indicata).
- «Bollo» (sotto F24): importo dovuto per trimestre sulle fatture
  emesse, codice tributo, scadenza e registrazione della delega. I trimestri
  senza delega compaiono in Calendario e nel riepilogo delle scadenze.
- Il piede del menu laterale mostra il numero di versione installata.

### Modificato

- «Utile e imposte»: il pannello «Stima imposte» si apre con l'importo
  stimato, la sua incidenza sull'imponibile e «Registra F24»; azienda e forma
  stanno su tutta la larghezza e la spiegazione del calcolo si apre da «Come è
  calcolata».
- La pagina di accesso è ridisegnata: titolo e pulsante «Accedi», pulsante per
  mostrare la password, «Hai dimenticato la password?» accanto al campo,
  pulsanti alti quanto i campi, marchio visibile anche sul telefono e, a
  sinistra, un indice delle funzioni al posto dell'elenco con le icone.
- «Sicurezza account» ha una nuova impaginazione: verifica in due passaggi e
  passkey in colonna, accanto il livello di protezione con lo stato dei tre
  metodi e il pulsante «Cambia password». L'attivazione è divisa in due passi
  numerati e i codici di recupero appena generati compaiono in cima alla
  pagina; la scheda avvisa quando ne restano due o meno.

### Corretto

- La validazione dell'XML non segnala più come errati i tipi documento da TD16
  in poi, le Nature N2.x, N3.x e N6.x e la modalità di pagamento MP23: lo
  schema incluso era precedente a questi codici.
- Sicurezza account: copiando la chiave segreta l'icona conferma la copia; in
  inglese non restano più scritte in italiano.
- Barra in alto: la scorciatoia «⌘ K» / «Ctrl K» è centrata nel suo riquadro e
  il simbolo del comando ha la stessa altezza della lettera.
- I pulsanti in fila con un campo ne hanno la stessa altezza: Sicurezza
  account, «Assegna voci», ripartizione di un incasso e voci d'imposta
  dell'azienda.
- Interfaccia in inglese: quasi cento scritte restavano in italiano (stato del
  sistema, primi passi, quietanze F24, solleciti, esportazioni, ripartizione
  degli incassi e altre).
- Controllo di gestione: «Piano dei conti» non scorre più di lato, e le opzioni
  di ogni voce restano in vista.
- Pulsanti affiancati dentro una scheda tutti della stessa altezza: in «Importa
  / Esporta» «Esportazione» era più alto di «Utile e imposte».

## [v0.19.0] — 2026-12-01

### Modificato

- Telefono: il pulsante del menu ha la stessa forma degli altri comandi della
  barra in alto e a menu aperto diventa una «X»; prima restava un cerchio
  acceso anche dopo il tocco.
- Telefono, testate: le azioni secondarie passano nel menu «…» o restano di
  sola icona (scheda cliente, anteprima del preventivo, modifica di fatture e
  preventivi, anagrafiche).
- Telefono, Bacheca: indicatori a due a due, grafici da aprire con la freccia
  ed elenchi recenti limitati alle ultime cinque voci, in forma compatta.
- «Assegna voci» mostra 25 documenti per pagina, con «Mostra tutte» per
  assegnare una voce a tutto in un colpo; sul telefono le righe sono compatte.
- Storico pagamenti: i mesi si richiudono toccando l'intestazione; sul
  telefono parte aperto solo il più recente.
- Telefono, liste di fatture, preventivi e spese: i mesi stanno su una riga
  che scorre e i totali su due, così l'elenco comincia molto più in alto.
- Telefono in orizzontale: la testata di pagina scorre via con il contenuto,
  invece di restare fissa e occupare un terzo dello schermo.

### Corretto

- Tema chiaro: il fondo pagina si stacca meglio da card, testata e menu;
  celle vuote dei report, badge delle fasce nei crediti scaduti, zeri del
  bilancino e contatore del filtro attivo si leggono senza sforzo.
- Tema scuro: nei Crediti scaduti e nelle Vendite per anno zeri e celle vuote
  non si confondono più con il fondo.
- Telefono: il logo nella barra in alto non finisce più sotto il campo di
  ricerca.
- Telefono, Bacheca: nei documenti recenti un nome cliente lungo non si riduce
  più ai soli puntini, la riga toccata si evidenzia per intero e le finestre
  senza voci hanno icona, testo e pulsante al centro.
- Telefono, Bacheca: negli elenchi recenti il nome del cliente non compariva
  e ogni documento occupava mezza schermata.
- Pagina di accesso e portale clienti: in produzione caricano il foglio di
  stile ridotto, circa 100 KB in meno da scaricare.

## [v0.18.0] — 2026-11-30

### Modificato

- La linea sfumata sotto la barra in alto diventa una barra di caricamento:
  scorre mentre si cambia pagina e sparisce quando è arrivata; a riposo resta
  il filo di separazione.
- Telefono, righe di fatture, preventivi e DDT: sotto i 768px ogni riga è
  una scheda con il nome sopra ciascun campo; prima la tabella scorreva di
  lato e prezzo, IVA e totale restavano fuori dallo schermo.
- Telefono, liste: i record sono righe di un elenco, separate da un filo, e
  ne stanno molti di più per schermata. Pagamenti e scadenzario mostrano ogni
  record in tre righe con il comando di fianco; negli altri elenchi i campi
  stanno a due a due invece che uno sotto l'altro.
- Telefono, tabelle per mese e per trimestre: la prima colonna resta ferma
  mentre si scorrono le altre.
- Telefono, testata di pagina: titolo, totale e pulsanti condividono la riga
  quando ci stanno, quindi resta più spazio al contenuto.
- Telefono, calendario: il mese sta nello schermo senza scorrere di lato; le
  scadenze sono trattini colorati e toccando il giorno si apre il riquadro con
  titoli e importi.
- Schermi tattili: aree di tocco più grandi per paginazione, mesi, schede,
  sezioni del controllo di gestione, caselle di spunta, comandi delle righe e
  icone della Bacheca.
- La verifica del ripristino gira ogni giorno, subito dopo il backup (prima
  una volta a settimana): `tools/cron-runner.sh` si aggiorna con il codice,
  senza modifiche al crontab. «Stato del sistema» avvisa solo se un dump
  resta non provato e l'ultima verifica ha più di due giorni; prima bastava
  un backup nuovo, quindi l'avviso restava acceso quasi sempre.

### Corretto

- Telefono, schede cliente e fornitore: la pagina non scorre più di lato e
  partita IVA e codice fiscale stanno su una riga.
- Telefono, spese: il menu della riga non copre più lo stato; importi, stati
  e saldi delle liste sono allineati a destra.
- Telefono: la ricerca in alto non ingrandisce più la pagina su iPhone e nelle
  liste i nomi lunghi finiscono con i puntini.
- Importi scritti con del testo (spese, pagamenti, prodotti, attività): il
  form torna con un avviso. Prima il salvataggio di una spesa rispondeva con
  un errore 500.
- Anteprima XML con foglio dell'Agenzia delle Entrate: non chiede più
  un'immagine inesistente (errore 404 a ogni apertura).
- Messaggi di controllo dei campi in italiano anche dove il modulo non ne ha
  uno proprio: prima comparivano in inglese.
- Stato del sistema: dettagli, riquadri «Cosa fare» e note usano tutta la
  larghezza disponibile; prima andavano a capo con mezza riga libera.

## [v0.17.0] — 2026-11-30

### Aggiunto

- Liste: in coda alle tabelle con paginazione c'è il selettore «Righe per
  pagina» (il valore configurato, 15, 25, 50 o 100). La scelta vale per tutte
  le liste, conserva gli altri filtri e riporta alla prima pagina; prima si
  poteva cambiare solo da Impostazioni > Generali.

### Modificato

- Pulsante delle azioni di riga (fatture, spese, clienti e le altre liste): i
  tre puntini al posto dell'ingranaggio, che nell'applicazione indica le
  impostazioni. Anche il menu nella testata di un preventivo usa i puntini.

- Pulsante «Altre azioni» con i tre puntini (aziende, e fatture e preventivi
  su schermo stretto): senza la freccina del menu a tendina accanto.

- Pulsanti di azione uguali in tutta l'applicazione (testata, card, tabelle e
  finestre di dialogo): stessa altezza, stesso corpo del testo, stessi angoli
  e stessa distanza fra icona e scritta; il pulsante delle righe è un quadrato
  alto come gli altri, e «Salva» e «Annulla» sono separati. Su schermi tattili
  restano le aree da 44 px.

- Anteprima XML: il foglio di stile compatto si chiama «Invoice+» (etichetta
  «Compatto»).

- Testi di pulsanti, badge e campi centrati in verticale: il carattere
  dell'interfaccia li disegnava circa un pixel sopra il centro, visibile
  accanto alle icone. La correzione sta nelle metriche del font e vale in
  tutta l'applicazione.

- Pulsante del profilo: le iniziali stanno in un tassello blu incassato nel
  pulsante, con lo stesso margine sopra, sotto e a sinistra, uguale in tema
  chiaro e scuro; su schermo stretto restano tassello e freccia.

- Topbar: «Installa app» e il pulsante del profilo condividono bordo, raggio,
  padding, interlinea e peso del testo, con le etichette centrate allo stesso
  modo. Prima le due sagome differivano e, affiancate, sembravano di due
  sistemi diversi.

- Anteprime dei documenti (fatture, preventivi, DDT, XML e riquadro dei
  pagamenti): lo sfondo attorno al foglio segue il tema, grigio chiaro in tema
  chiaro e quasi nero in tema scuro; il foglio resta bianco. Prima la
  cornice dell'anteprima PDF era scura anche in tema chiaro e quella dell'XML
  chiara anche in tema scuro, con una fascia bianca fra il riquadro e il
  foglio del PDF.

- Dipendenze aggiornate: predis 3.8.0 (Redis) e, per lo sviluppo, PHPUnit
  13.4.8, PHPStan 2.3.7 e PHP-Parser 5.10.0.

### Corretto

- Pulsante delle azioni di riga: l'icona è di nuovo al centro del riquadro;
  stava 3 px a sinistra.

- Spazio fra icona e testo nei pulsanti: 6 px anche nei filtri a schede
  (Clienti/Fornitori e simili) e nei pulsanti accanto a un campo, dove le due
  cose erano più strette che nel resto dell'applicazione.

- Anteprima XML con foglio Invoice+: le colonne si adattano al contenuto e la
  descrizione degli articoli prende lo spazio maggiore; importi e date non
  vanno a capo e le intestazioni non si spezzano a metà parola. Prima su un
  portatile la descrizione era più stretta del codice articolo.

- Anteprima XML, scheda «XML grezzo»: il riquadro del codice si adatta
  all'altezza della finestra. Prima restava alto 480 px anche sugli schermi
  grandi.

- Liste: il pulsante «Opzioni» delle righe ha ora uno sfondo opaco come la card
  e non prende più il colore della riga in hover, così il bordo e il testo
  restano distinguibili senza sembrare che il pulsante cambi colore con la riga.

- Anteprima XML con foglio Invoice+: la tabella resta leggibile con
  indirizzi lunghi e su schermi stretti.

- Anteprima XML con foglio Invoice+: i riferimenti documentali (contratto,
  ordine, DDT e simili) non sono più righe della tabella degli articoli, ma una
  sezione «Tipologia / Dettagli» che la precede. Prima il foglio li stampava
  come articoli senza quantità né prezzo, insieme a una riga di trattini.

- Anteprima e verifica XML (scheda «XML grezzo»): i pulsanti «Copia» e «A capo»
  non funzionavano dopo una navigazione parziale (pjax), perché lo script
  usciva in anticipo non appena `window.ipHighlightXml` era già definito e i
  nuovi blocchi restavano senza listener. Ora l'inizializzazione è protetta per
  blocco (`data-ip-xml-ready`) e viene sempre eseguita. La copia usa il
  fallback `execCommand` quando la Clipboard API viene negata, e in caso di
  blocco seleziona il testo per permettere la copia manuale.

## [v0.16.0] — 2026-11-29

### Aggiunto

- Modelli email: il form ha il pulsante "Anteprima", che apre in una scheda
  il messaggio come lo riceve il cliente, con i tag sostituiti da dati di
  esempio. Il corpo è isolato in un iframe (nessuno script, nessun CSS
  dell'app) e l'anteprima usa la stessa conversione testo → HTML dell'invio,
  così non mostra qualcosa di diverso da ciò che parte.
- Stampa PDF con Gotenberg (Chromium) sul VPS: i documenti vengono resi come
  in un browser, con il motore scelto in Impostazioni > PDF o da `.env`
  (`pdf.engine`). I margini del foglio vengono passati a Chromium e la
  numerazione "Pagina n / totale" la compone lui nel piede, così resta esatta
  anche quando il documento cambia lunghezza. Se Gotenberg non risponde, il
  PDF esce comunque con dompdf e il guasto resta nel log. Nelle installazioni
  esistenti la migrazione non
  tocca nulla: il motore predefinito è Gotenberg, `pdf.engine = dompdf` (o la
  tendina) riporta al vecchio comportamento.
- Metodi di pagamento: l'anagrafica parte con tutte le modalità del tracciato
  FatturaPA (MP01–MP23), non più solo con bonifico, contanti, assegno, carta e
  RiBa. Una migrazione completa anche le installazioni esistenti, aggiungendo
  solo i metodi mancanti e lasciando intatti quelli già presenti o
  rinominati.

### Modificato

- Riconciliazione e Utile e imposte: i pulsanti «Importa estratto conto» e
  «Registra F24» usano la stessa scala compatta degli altri pulsanti delle
  pagine (12 px invece di 16 px), quindi non sovrastano più il riquadro che
  li contiene.
- Utile e imposte: il «Netto» è ora ciò che resta all'azienda dopo gli F24
  pagati con scadenza nell'anno, non dopo l'accantonamento stimato. Le imposte
  stimate restano in prospetto come riferimento, con la loro composizione: non
  vengono sottratte una seconda volta. La stessa cifra compare nel PDF e nel
  CSV. Il prospetto si aggiorna subito quando un F24 viene salvato, modificato,
  cancellato o riceve una quietanza.
- Report (Crediti scaduti, Storico pagamenti, Vendite per anno e Vendite per
  cliente): il titolo della pagina resta da solo, senza la frase di spiegazione
  sotto. Il nome del report dice già cosa mostra e la tabella porta il dettaglio,
  quindi la riga in più rubava spazio alla testata.

- Scheda fornitore: stessa impaginazione della scheda cliente. Tessera con
  partita IVA, codice fiscale, codice destinatario, IBAN e codice fornitore da
  copiare con un clic; riepilogo in quattro cifre (totale speso, pagato,
  saldo, spese registrate); contatti e note in card affiancate. Prima codici,
  contatti e IBAN stavano in un'unica tabella a metà pagina.

- Scheda cliente: tolta la piastrella con le iniziali in testata. Ripeteva il
  nome scritto accanto e sulle ragioni sociali produceva sigle sbagliate,
  prendendo le prime lettere di ogni parola invece del nome.

- Colori: nel calendario le scadenze passate hanno un'icona e la parola
  «Scaduta» per lo screen reader, non solo il rosso; l'etichetta «uscita» della
  riconciliazione passa a un viola leggibile (5,2:1 invece di 4,4:1); nel tema
  scuro bordi e separatori sono un gradino più chiari, e le righe interne di
  griglie e liste tornano visibili.

- Deploy: a aggiornamento riuscito `tools/deploy.sh` elimina anche la copia
  `release-pre-*` appena fatta, così sul server non resta nessun `.env` fuori
  dall'applicazione; se il deploy si ferma a metà la copia resta per
  `tools/rollback.sh`. Per tenerla anche a deploy riuscito:
  `DEPLOY_KEEP_ROLLBACK_COPY=1`, che `tools/deploy-remote.sh` inoltra al server.

- Calendario: nel pannello «Scadenze del mese» totali, sezioni e scadenze
  partono dalla stessa colonna del titolo e i separatori arrivano ai bordi.
  In generale `card-body no-padding` ora toglie davvero il padding del corpo
  della card (calendario, dettaglio progetto).

- Deploy: `tools/deploy.sh`, a aggiornamento riuscito, elimina le copie
  `release-pre-*` dei deploy precedenti e tiene solo quella appena fatta, che
  serve al rollback. Prima si accumulavano sul server, ognuna con il `.env`.

- RiBa: la tendina del conto in testata è larga quanto il nome del conto
  (fra 160 e 240 px) invece di 280 px fissi, con il testo allineato a sinistra.

- Anagrafica clienti: rinominare un cliente non cambia più le fatture, i
  preventivi e i DDT che portano il suo nome. Ogni documento prende copia
  dell'intestazione (nome, indirizzo e dati fiscali) quando nasce, e da lì
  resta quella: una fattura già consegnata mostra il nome con cui è stata
  emessa, anche se in anagrafica il cliente viene corretto, trasferito o gli
  cambia la partita IVA. Email, telefono e lingua restano invece quelli di
  oggi, così un sollecito arriva all'indirizzo attuale. Le bozze invece
  seguono l'anagrafica fino all'invio: una partita IVA corretta prima di
  inviare finisce nel documento, e l'intestazione si ferma al momento
  dell'invio. Cambiando il cliente di un documento la copia si aggiorna, e un
  preventivo già inviato e convertito in fattura le passa la sua intestazione. I documenti già in
  archivio hanno preso copia dai dati attuali dell'anagrafica con la
  migrazione.

- Deploy: `tools/deploy-remote.sh` lancia `tools/deploy.sh` sul server dal
  proprio computer con la chiave SSH, senza password né cambio d'utente a
  mano; host e cartella stanno in `~/.config/invoiceplus/deploy.conf`.

- RiBa: senza fatture da presentare la pagina mostra un riquadro vuoto come
  le altre liste, invece di una tabella con le sole intestazioni.

- Menu conto RiBa: ridotto il distacco dal selettore e il padding verticale della voce, senza alterare le altre tendine.
- RiBa: allargata e centrata la select del conto in testata, così il nome della banca è leggibile e allineato nel controllo.
- RiBa: il selettore del conto in testata mantiene 200 px anche dopo la trasformazione IPSelect e mostra un testo chiaro quando non esistono conti idonei.
- RiBa: il selettore mostra solo i conti aziendali con IBAN e codice SIA; la generazione rifiuta anche richieste con conti non idonei e segnala quando non ce ne sono.
- Schede clienti e fornitori: card e righe di riepilogo seguono un solo passo verticale da 16 px; tolti i margini Bootstrap ridondanti e lo spazio residuo sotto l’ultima riga.
- Bacheca: le finestre KPI mantengono il colore sul filetto, sull'icona e nei
  grafici, mentre sfondi e fondi delle icone restano neutri. Le metriche si
  distinguono ancora senza trasformare la griglia in una parete di campiture.
- Bacheca: ridotto a 12 px lo spazio tra le finestre, mantenendo lo stesso
  passo tra KPI e grafici.
- Interfaccia: l'app prende l'identità grafica della landing di Invoice+ —
  palette «notte e cielo» (canvas #0a0d14 e superficie #131824 in tema scuro,
  carta fredda e cielo profondo #0b6cb0 in chiaro), Epilogue per titoli e
  testo, JetBrains Mono per le cifre, raggi corti come l'angolo `sharp` della
  landing. Cambiano solo i token in `css/src/01-token.css`: card, tabelle,
  form, sidebar e topbar li leggono già, quindi nessuna view è stata toccata.
  I due caratteri sono font variabili serviti da `assets/core/fonts`, così
  non si aggiunge nessuna richiesta a Google Fonts e la CSP resta invariata.
  I contrasti sono stati misurati sui due temi invece che stimati (4.5:1 per
  il testo, 3:1 per i bordi dei controlli, su canvas e superficie): il testo
  passa ovunque, mentre il bordo dei controlli secondari stava a 1.42:1 sul
  canvas chiaro e 1.56:1 sulla superficie scura e ora arriva a 3.30–3.80:1,
  così `.btn-secondary` e `.btn-outline-secondary` hanno un contorno che si
  vede. Lo stesso controllo ha portato il segno di rientro del prospetto da
  2.85:1 a 5.97:1.
- La pagina Importa / Esporta è più semplice: due card, una per importare
  e una per esportare, ognuna con una frase, i file in gioco e il pulsante
  principale, più l'elenco delle anagrafiche importabili dalla loro pagina.
  Usa le stesse card delle altre pagine.
- Importa dati ed Esportazione aprono con una riga di istruzioni invece di
  occhiello e slogan, e i passi non hanno più il binario numerato a
  sinistra. Su telefono i tipi di esportazione stanno su due colonne con il
  solo titolo, così Periodo e Formato arrivano senza scorrere tre schermate.
- "Importa dati" porta direttamente al form finché non c'è nessuna
  importazione, invece che a una cronologia vuota con un solo pulsante. Il
  collegamento "Cronologia importazioni" compare dalla prima importazione.
- Fattura aperta: la testata dice il totale e tiene visibili solo le azioni
  che si usano davvero (PDF e invio al cliente); «Segna come inviata» e
  «Sollecita», i comandi XML, il DDT, la nota di credito, la copia e
  l'eliminazione passano nel menu «Altro», come nella modifica del
  preventivo. Prima erano otto bottoni secondari identici
  sulla stessa riga: a 1440 px andavano su due righe e non dicevano da dove
  cominciare. Con la fattura bloccata il PDF prende il colore pieno, perché è
  l'azione che resta.
- Anteprima documento: le etichette del riepilogo sono a 13 px/500 (a 400
  sparivano accanto al valore) e le righe respirano su 8 px invece di 6.

### Corretto

- Menu utente in alto a destra: l'avatar mostra due iniziali (nome e cognome)
  centrate nel cerchio invece di una sola lettera, e usa il colore primario
  dell'app come gli altri avatar della barra, non il bianco trasparente.
- Pulsanti: le icone sono allineate al centro della scritta, non alla baseline.
  In diversi pulsanti (Crea fattura, Aggiungi nuova riga, Importa estratto
  conto, Salva, Sottoscrivi) l'icona stava circa 1,5 px sopra il centro e il
  testo sembrava più basso; ora le due parti coincidono in tutti i pulsanti.
- Anteprima fattura elettronica (foglio compatto): le celle dell'intestazione
  cedente/cessionario vanno a capo sui valori lunghi (indirizzo, codice fiscale,
  regime) invece di uscire dal bordo, e su schermo stretto il foglio scorre in
  orizzontale invece di essere ritagliato.
- Importa dati ed Esportazione: tutti i riquadri dei passi hanno lo stesso
  raggio della card che li contiene (4 px, `--ip-radius`). Le tessere dei tipi,
  le icone e le aree di trascinamento avevano un raggio di 8 px cablato, quindi
  sembravano card di un altro componente annidate dentro quella del passo. In
  Esportazione anche il bordo delle tre card dei passi è tornato a
  `--ip-border`: la classe `is-active` lo colorava di `--ip-border-strong` solo
  lì, come se quei passi fossero selezionati.
- Importa dati ed Esportazione: anche i colori delle testate seguono quelli
  delle altre card. Lo sfondo non sfuma più verso il canvas ma resta
  `--ip-bg-card`, e le icone dei passi usano il primario dell'app invece di
  tinte verdi, blu e viola scritte a mano (che nel tema scuro non cambiavano).
- Bacheca: nella riga delle prime tre finestre KPI le cifre sono sulla stessa
  linea. L'etichetta «Incassato nel periodo» andava a capo e spingeva la cifra
  centrale 16 px più in basso delle due vicine; ora l'etichetta occupa sempre
  due righe, così il numero parte dallo stesso punto in ogni card della riga.
- Liste (fatture, preventivi, spese, clienti, prodotti, attività e le altre):
  le intestazioni di colonna sono centrate nella riga come le celle sotto,
  invece di appoggiarsi al bordo inferiore. Bootstrap 5.3 allinea in basso la
  testata delle tabelle, quindi con una sola riga di testo l'etichetta finiva
  circa 4 px sotto il centro ottico: in tutte le liste sembrava scivolata
  verso la riga dei dati.
- Utile e imposte: nella tabella dei mesi le celle non sono più allineate in
  alto. La regola che centrava le celle veniva superata da quella delle tabelle
  documento (`.ip-items-table tbody td` per il corpo e `tfoot td` per il
  totale), così il nome del mese stava 5 px sopra il centro, la cifra con la
  barra partiva dal bordo superiore e le cifre del totale erano 2 px più in
  basso della voce «Totale». Ora corpo e piede della tabella sono centrati.
- Bacheca, grafico dell'Indice di redditività: la banda che si tinge al passaggio
  del mouse su un mese era più corta del riquadro (mancavano margine sopra e
  sotto); ora si estende su tutta l'altezza con 4 px di margine per lato, come
  i grafici a barre, così l'area di hover è più ampia.
- Pulsanti divisi (Esporta, Nuovo cliente/fornitore e gli altri con la freccia
  del menu): il filetto interno che separa la freccia dal testo era applicato a
  ogni variante e si sommava al bordo già condiviso dai due pezzi, dando un
  doppio bordo nel mezzo. Ora il filetto compare solo sul pulsante primario
  (dove il bordo è del colore del pulsante e non si vede), mentre sul
  secondario resta il solo bordo di Bootstrap.
- Telefono: i controlli a tendina restano alla scala compatta. La regola che
  porta i campi a 16 px per fermare lo zoom di iOS si applicava anche al
  bottone che sostituisce il select, che è un comando e non un campo: nella
  testata RiBa il selettore del conto aveva il testo a 16 px accanto a
  «Genera flusso» a 12. Ora la regola copre solo i campi veri (il select
  nativo sotto e il campo di ricerca del pannello compresi).
- RiBa: il selettore del conto nella testata ha la stessa altezza e lo stesso
  testo del bottone «Genera flusso». Prendeva le misure dalle regole dei campi
  (35 px e 14 px, e 16 px su 40 con quelle da telefono) e accanto al bottone,
  che è un comando da 30 px con il testo a 12, sembrava un altro controllo.
- Anteprima fattura, preventivo e DDT: il riepilogo passa sotto il foglio
  sotto i 1200 px, non più sotto i 992. Il foglio A4 serve 794 px per stare a
  scala 1 e con 300 px fissi alla colonna laterale, a 1024, il documento
  scendeva al 51% — corpo a 6 px — e si leggeva solo ingrandendo. A 1024 ora
  il foglio è al 91% e il riepilogo segue l'anteprima; da 1200 in su resta
  affiancato come prima. Il pannello del Controllo di gestione, che non ha un
  foglio, non cambia.
- Testata fattura sotto i 480 px: i comandi di sola icona sono larghi 44 px,
  il minimo di un bersaglio tattile; erano 34. Quattro comandi occupano 194 px
  su 350 disponibili, quindi la riga resta una sola.
- Testata fattura sotto i 480 px: i comandi stanno su una riga. Con
  l'etichetta accanto all'icona i tre bottoni occupavano 319 dei 350 px
  disponibili, e «Altre azioni» andava a capo da solo, staccato dal resto.
  Sotto quella soglia restano le sole icone, con il nome dell'azione
  nell'aria-label e nel tooltip; sopra non cambia niente.
- Da tastiera si vede dove si è: l'anello di focus era un nero al 14%,
  circa 1,2:1 sul bianco, sotto il 3:1 che le WCAG chiedono a un indicatore di
  focus — sui bottoni pieni spariva e su quelli chiari si leggeva come un
  bordo. Ora è un outline di 2 px di `--ip-primary` (5,5:1) staccato dal bordo
  di 2 px; sui comandi della topbar, che è scura in entrambi i temi, il colore
  diventa bianco. L'anello non dipende più dal colore della superficie sotto
  l'elemento: era uno strato di ombra colorato come la card e sui fondi scuri
  disegnava una fascia bianca. In più il contorno segue il raggio
  dell'elemento, che non viene più squadrato a 2 px mentre è a fuoco.
- Login: il campo in errore mostra l'anello. La regola aveva una parentesi in
  più (`box-shadow: var(--ip-shadow-focus-danger))`), quindi il browser la
  scartava come invalida e il bordo rosso restava senza contorno.
- Fattura aperta: il timbro dell'esito SdI («Trasmessa da altro gestionale»)
  sta su una riga accanto al numero e si centra sulla riga del titolo. Il
  limite di larghezza che gli faceva chiudere il testo serviva alla colonna
  della lista, e ora vale solo dentro la tabella: nel titolo il timbro andava
  su due righe, alto 33 px contro i 22 degli altri, e scendeva sotto la linea
  del numero e dello stato.
- Menu a tendina: solo le voci che distruggono qualcosa sono rosse. Il colore
  era sulla sola conferma, quindi «Invia a SdI» — che chiede conferma ma non
  elimina niente — si leggeva come un'azione pericolosa; ora lo decide
  `data-confirm-danger`.
- RiBa: il gruppo conto della testata allinea verticalmente etichetta e selettore al centro.
- RiBa: corretto il tag delle opzioni del conto, che non veniva chiuso e lasciava vuota la select anche quando era disponibile un conto idoneo.
- Crea fattura: il metodo di pagamento tiene conto del predefinito scelto in
  Impostazioni > Fatture. Il select nasceva sempre su «Da preferenze cliente» e
  quel valore non leggeva mai `invoice_default_payment_method`: l'impostazione
  si poteva salvare ma non cambiava niente, e la fattura restava senza metodo
  anche con un predefinito configurato. Ora il campo parte sul predefinito,
  la preferenza dell'anagrafica lo scavalca quando c'è, e al salvataggio la
  voce 0 ripiega su cliente → predefinito → nessun metodo.
- Colonne della pagina, tutte le schermate: il filtro anno in testa alla
  sidebar chiude sulla stessa riga del titolo. Il blocco era alto 60px
  (padding 14 sopra e 10 sotto) contro i 56 dell'headerbar, e con una sola
  azienda il selettore stava 4px sotto «Bacheca», con il filo di separazione
  della colonna 4px più in basso di quello della pagina — per giunta di un
  grigio diverso (`--ip-border-soft` contro `--ip-border`). Ora 10+36+10 = 56,
  selettore centrato sulla riga del titolo, e un unico filo.
- Pagine con `headerbar-meta` (Stato del sistema, report): il blocco del filtro
  anno segue l'altezza misurata della headerbar, `--ip-headerbar-height` (79px
  con la riga di contesto), invece di fermarsi a 56. La fascia cresce verso il
  basso e il selettore resta sulla riga del titolo come nelle altre pagine:
  con il meta il suo testo scende di 4px (padding 6 invece di 10), così filtro
  e titolo hanno il centro a 80; i due fili chiudono alla stessa quota.
  Lo script in `layout/base.php` rimisura la headerbar a ogni navigazione
  parziale (`ip:page-ready`) e riaggancia il `ResizeObserver` al nuovo
  elemento: prima il token restava quello della pagina precedente, quindi
  arrivando alla bacheca da una pagina con meta il blocco restava a 79. Con
  azienda e anno entrambi presenti il blocco non viene più compresso dal
  contenitore flex (il secondo selettore sbordava sopra il filo e il menu) e
  il filo è inciso nel blocco, perché una linea esterna cadeva un pixel sotto
  quella della headerbar.
- Bordi, tema chiaro: un solo grigio per il perimetro dei contenitori. Il
  precedente #e3e7ee stava a 1.24:1 sulla card e 1.17:1 sul canvas, mentre le
  due card dei grafici portavano nello stesso momento un contorno #82899a
  (3.50:1): le finestre della bacheca non avevano tutte lo stesso bordo. Ora
  #d5dbe5 (1.39:1 sulla card, 1.31:1 sul canvas) per tutte, e il peso dei
  grafici lo porta la sola ombra. Il filtro anno della sidebar è un controllo
  e passa al bordo dei campi (3.24:1 sul canvas), e la striscia di stato di
  Riconciliazione usa il segno da 3px come `.ip-window--alert` invece dei 4px.
- Bacheca, tema chiaro: il valore verde delle finestre KPI (IVA a credito) usa
  la variante `-text` come i fratelli ambra e rosso. La tinta piena #468847 su
  carta bianca misura 4.31:1 (4.06:1 sul canvas), sotto la soglia del testo,
  ed era l'ultimo testo del tema chiaro rimasto sotto 4.5; ora 5.18:1 sulla
  card e 4.88:1 sul canvas.
- Interfaccia: i testi e i glifi che usavano le tinte piene di stato passano
  alle varianti `-text` (ambra 2.28:1 e verde 4.16:1 sul bianco erano sotto
  4.5, ora 5.42 e 5.18): anteprima XML, stella dei preferiti, conferma del
  codice fiscale, riepilogo di sicurezza e controlli di configurazione. La
  coda del pannello del login sale da 4.21:1 a 6.71:1 (`rgba` da 0.45 a 0.60).
- Backup: `cron/backup` risponde 500 anche quando il dump appena scritto viene
  eliminato dalla rotazione (orologio del server non allineato). Prima
  rispondeva 200 indicando un file che non c'era più, e chi si fida dello stato
  HTTP — `tools/deploy.sh`, il cron-runner con `curl -f` — proseguiva senza
  backup. Il controllo sta nell'endpoint, quindi vale per qualunque versione
  dello script chiamante.
- Bacheca: la doppia riga sotto il totale dell'Indice di redditività ha ora
  due tratti dello stesso spessore. Con un tratto da 1px e uno da 2px il primo,
  sui display con pixel frazionari, risultava più chiaro e più corto, e la
  coppia sembrava sbagliata invece di essere la riga di chiusura del mastro.
- Creare una fattura o un preventivo con il cliente di un'altra azienda viene
  rifiutato: prima il documento nasceva nell'azienda attiva ma intestato
  all'anagrafica altrui, e il dettaglio ne mostrava i dati. La verifica è la
  stessa che il cambio cliente faceva già.
- Impostazioni > Account utente: rimuovere un cliente assegnato controlla che
  l'assegnazione appartenga davvero all'utente indicato nell'indirizzo; prima
  bastava cambiare l'id dell'utente per togliere l'assegnazione a un altro.
- Il PDF del DDT non mostra più la chiave `email_abbr` al posto
  dell'etichetta: la traduzione mancava sia in italiano sia in inglese.
- F24: reimportare una quietanza senza protocollo leggibile non crea più un
  secondo F24 già pagato; viene segnalata come già importata.
- F24: il protocollo delle quietanze non si legge più dentro altre parole
  (es. «cro» in «Microsoftware»), che faceva scartare come doppioni
  quietanze diverse della stessa banca.
- F24: una quietanza si abbina solo a deleghe con scadenza entro un anno dal
  versamento, e l'importo generico «Importo» si usa solo se compare una volta.
- F24: cancellando una delega o sostituendone gli allegati, i file vecchi
  vengono rimossi da `writable/uploads/f24`.
- Form cliente e fornitore: la casella «Attivo» nella testata non è più
  attaccata all'etichetta.
- Importazione delle quietanze F24: se due importazioni scelgono la stessa
  delega nello stesso momento, la seconda non la sovrascrive più — la
  quietanza resta su quella presa per prima e l'altra finisce «Da abbinare a
  mano» con il motivo e il collegamento alla delega, senza lasciare il file
  in writable/. Se la delega non c'è più, il collegamento non viene mostrato
  e il motivo non dichiara una causa che non si può conoscere.
- Importazione delle quietanze F24: quando più deleghe hanno lo stesso
  importo e la data del versamento non basta a scegliere, la quietanza resta
  «Da abbinare a mano» con l'elenco delle deleghe candidate. Prima ne veniva
  creata una nuova: un debito pagato in più, con le deleghe vere ancora
  aperte.
- Importazione delle quietanze F24: se la scrittura viene rifiutata,
  l'esito ora la mostra come «Da abbinare a mano» con il motivo e cancella il
  file appena salvato, invece di dichiararla abbinata lasciandola senza
  protocollo né allegato. Vale sia per la delega trovata sia per l'F24 creato
  dalla quietanza, che prima veniva annunciato con un collegamento a un id 0
  anche quando non era stato scritto.
- Bacheca: la finestra "Indice di redditività" ora porta a "Utile e imposte" dal titolo e dall'importo, come le altre finestre; prima cliccandola non succedeva nulla.
- Nella scheda utente il pulsante "Cambia password" ha la stessa
  dimensione compatta degli altri pulsanti della pagina.
- Un utente eliminato o disattivato da Impostazioni > Account utente non
  resta più dentro con la sessione già aperta: alla richiesta successiva
  l'area admin e il portale cliente distruggono la sessione e rimandano al
  login. Vale anche per un amministratore declassato a cliente.
- Negli elenchi su schermi sotto i 1200 px il menu Opzioni delle ultime
  righe non resta più tagliato dal bordo della tabella: prima voci come
  "Elimina" erano nascoste e non si potevano cliccare.
- Il selettore del progetto nell'attività mostra solo i progetti
  dell'azienda attiva — prima l'elenco comprendeva anche quelli delle
  altre e la scelta veniva poi rifiutata — e una nuova attività parte
  senza progetto scelto invece che sul primo dell'elenco.
- Eliminare l'ultima fattura, l'ultimo preventivo o l'ultimo DDT numerato
  (anche una bozza con numero provvisorio) restituisce il numero alla sua serie: ricreando la fattura,
  per esempio dallo stesso preventivo, riprende lo stesso numero invece di
  lasciare un buco. Un numero in mezzo alla serie non viene riusato.

- Le voci di menu che inviano un modulo — «Logout» nel menu utente, «Approva»
  e «Rifiuta» sui preventivi, «Sospendi»/«Attiva» sulle aziende — hanno lo
  stesso aspetto delle altre voci. Il pulsante sta dentro un `<form>`, quindi
  non era figlio diretto del `<li>` e restava con il padding di Bootstrap:
  riga più bassa, nessuno spazio fra icona e testo, hover senza angoli
  arrotondati. Ora usa `dropdown-button`, la classe già prevista per i
  pulsanti dentro i menu.

- Il passaggio fra tema chiaro e tema scuro è una dissolvenza sola, invece di
  un cambio elemento per elemento. Prima ogni testo, bordo e sfondo cambiava
  per conto suo: a metà strada il testo risultava chiaro su chiaro e per un
  istante non si leggeva, mentre ombre e pannelli sfumati scattavano di colpo.
  Con le View Transitions il browser fotografa la pagina prima e dopo il
  cambio e dissolve le due immagini, quindi ogni fotogramma è una pagina
  completa e leggibile. Il menu utente e il resto dell'interfaccia continuano
  a sfumare normalmente. Chi ha attivato «riduci animazioni» nel sistema vede
  il cambio immediato, e sui browser senza View Transitions non cambia nulla.

## [v0.15.1] — 2026-11-17

### Corretto

- La carta intestata delle pagine dopo la prima compare anche
  nell'anteprima a schermo di fatture, preventivi e DDT, non solo nel PDF
  scaricato: i fogli dal secondo in poi hanno in alto logo e dati
  dell'azienda e il corpo riparte sotto, come su carta.

- Il form dell'F24 non validava niente: una scadenza vuota arrivava al
  database e su PostgreSQL si chiudeva con una pagina d'errore, invece di
  dire cosa mancava; un importo vuoto diventava zero senza dirlo. Il modello
  ora ha le sue regole — scadenza e importo obbligatori, date in formato data,
  importo numerico (zero compreso, per le deleghe interamente compensate),
  periodo e protocollo della quietanza entro la lunghezza della colonna — e il
  form si riapre con l'avviso sul campo che non va bene. Si salva anche la
  delega senza conto di addebito: «Nessuno» mandava la stringa vuota in una
  colonna intera, che il database rifiutava.

- Creando un valore personalizzato la pagina annunciava «Valore
  personalizzato creato correttamente» anche quando la riga non era stata
  scritta: il valore non c'era e non si sapeva perché. Ora l'annuncio arriva
  solo se il salvataggio è andato a buon fine; altrimenti il form si riapre
  con il motivo del rifiuto.

- Un prodotto in omaggio si può salvare: il prezzo 0,00 veniva trattato come
  un campo vuoto, quindi il salvataggio si fermava con «Il prezzo è
  obbligatorio». Vale anche per il prezzo d'acquisto, che a zero restava
  vuoto in tabella invece di dire zero.

## [v0.15.0] — 2026-11-17

### Aggiunto

- Fatture, preventivi e DDT di più pagine hanno la carta intestata dalla
  seconda pagina in poi: in alto il logo dell'azienda, la ragione sociale,
  la partita IVA e l'indirizzo, separati dal corpo da un filo. La prima
  pagina resta com'era, perché logo ed emittente li ha già per esteso. Prima
  un foglio staccato da un documento lungo non diceva di chi fosse.

### Corretto

- Il form dell'attività non offre più «Nessun progetto»: la colonna del
  progetto non ammette un valore vuoto, quindi quel salvataggio si fermava sul
  database e su PostgreSQL si chiudeva con una pagina di errore invece di dire
  cosa mancava. Il progetto ora è obbligatorio e deve essere dell'azienda
  attiva; se non ce n'è ancora nessuno, il form lo dice invece di far
  compilare un'attività che non si può salvare.

- Nelle liste di fatture, preventivi e spese la barra dei mesi somma un anno
  solo anche con «Tutti gli anni» in topbar: gli importi sotto i mesi sono
  quelli dell'anno in corso, non il totale di quel mese su tutti gli anni.
  Prima il dicembre mostrava un importo che era la somma dei dicembre
  dell'archivio (compreso quello dell'anno prima) accanto ai mesi dell'anno in
  corso. Il clic su un mese porta con sé l'anno a cui l'importo si riferisce,
  e il selettore dell'anno in topbar dice l'anno che la pagina sta mostrando
  anche quando arriva dall'URL invece che dalla scelta salvata.

## [v0.14.9] — 2026-11-17

### Corretto

- La fattura creata da un preventivo prende il numero provvisorio dalla
  serie «Bozze fatture» (T-0001, T-0002…), come quella creata a mano. Prima
  la conversione la lasciava senza numero, e in testata compariva «Bozza
  #id».

### Modificato

- In una fattura in bozza il campo «Fattura #» dice «Assegnato
  automaticamente all'emissione» invece di «Non ancora impostato», che
  faceva pensare di dover scrivere il numero a mano: il progressivo lo dà il
  programma quando la fattura esce dalla bozza.

## [v0.14.8] — 2026-11-17

### Corretto

- I tre puntini di «Altre azioni» comparivano ancora su desktop, attaccati
  all'etichetta: la classe che li nasconde su schermo largo mancava dal
  Bootstrap ridotto che l'app serve.

## [v0.14.7] — 2026-11-17

### Modificato

- Il pulsante «Altre azioni» di fatture e preventivi non mostra più i tre
  puntini accanto all'etichetta, che ripetevano la freccia del menu; restano
  solo su schermo stretto, dove l'etichetta è nascosta.

- «Altre azioni» ha lo stesso aspetto di «Visualizza»: bianco con bordo,
  come gli altri pulsanti secondari. Prima era trasparente e sulla barra
  grigia sembrava un pulsante disattivato.

## [v0.14.6] — 2026-11-17

### Corretto

- Un cambio password rifiutato dal database annunciava comunque «Password
  cambiata» e lasciava valida quella vecchia. `UserModel::saveChangePassword()`
  ora restituisce l'id scritto oppure 0, come `saveRecord()`: la scheda utente
  riapre il form con l'errore, e nel reset password il token non viene più
  cancellato se la password non è stata scritta — prima un errore lasciava
  l'utente con la vecchia password e senza il link per sceglierne un'altra.

- L'Indice di redditività lascia mezza banda di spazio ai due lati della
  curva: la banda che evidenzia il mese è larga quanto la distanza fra due
  punti, e quella del primo mese veniva ritagliata sul bordo finendo sopra le
  etichette della scala — si vedeva spostata rispetto al punto che indicava.

## [v0.14.5] — 2026-11-17

### Corretto

- Con un anno scelto l'Indice di redditività cominciava con il dicembre
  dell'anno prima: la finestra a 12 mesi finiva a questo mese, quindi a
  novembre 2026 la serie era dicembre 2025 – novembre 2026 e il primo mese del
  grafico apparteneva a un altro anno. Ora i 12 mesi sono quelli dell'anno
  scelto, da gennaio a dicembre, e l'etichetta dice «12 mesi del 2026». Le
  finestre a 6 mesi continuano a scorrere fino a oggi.

## [v0.14.4] — 2026-11-17

### Corretto

- Una fattura in bozza senza numero lo mostrava come id: in elenco, in
  dashboard e in anteprima compariva `220` al posto del numero, che si legge
  come un progressivo appena assegnato e si finisce per citarlo al cliente. Ora
  si legge `Bozza #220` — il numero quando c'è, altrimenti lo stato con il
  riferimento interno, in un unico punto (`invoice_number_label()`) usato da
  elenco, dashboard, anteprima, scheda, area cliente e registro pagamenti.
- La serie bozze puntata alla serie ufficiale avrebbe dato alle bozze un numero
  provvisorio che provvisorio non è: all'uscita dalla bozza il numero
  definitivo lo sostituisce, quindi il progressivo veniva consumato e perso.
  Ora una serie bozze uguale a quella del documento viene ignorata e la bozza
  resta senza numero, finché non ne esce.

## [v0.14.3] — 2026-11-17

### Corretto

- `IpBaseModel::saveRecord()` restituiva l'id anche quando `update()` falliva,
  quindi ogni form che si fida del valore — fornitori a parte, corretto nella
  v0.14.2 — annunciava «salvato correttamente» su una riga rimasta com'era. Ora
  torna `0` quando non scrive, e i form di clienti, spese, F24, fatture,
  preventivi e documenti di trasporto, e quelli dei vocabolari (unità, famiglie,
  aliquote, prodotti, attività, progetti, metodi e categorie) restano aperti con
  il messaggio dell'errore invece di dichiarare il salvataggio.
- La modifica di un metodo di pagamento non veniva mai scritta: la regola
  `is_unique` con segnaposto arrivava al modello senza l'id della riga, così
  confrontava il metodo con se stesso e rifiutava l'aggiornamento in silenzio.
  Prima lo si scopriva solo perché il nome non cambiava; ora il modello rimette
  l'id nella riga da validare e il salvataggio passa.
- Con un salvataggio rifiutato il conto, la casella e l'azienda predefiniti
  venivano tolti a **tutte** le altre righe, lasciando nessun predefinito: il
  flag ora si aggiorna solo se la riga è stata scritta. Le righe di fattura e
  preventivo non ricalcolano gli importi su un id che non esiste.

## [v0.14.2] — 2026-11-17

### Corretto

- `SupplierModel::saveRecord()` restituiva l'id anche quando non aveva scritto
  niente, per esempio con un'email non valida: il form fornitori annunciava
  «Fornitore aggiornato correttamente» su una riga rimasta com'era, l'import
  delle fatture passive collegava la spesa a un fornitore mai creato e l'errore
  di validazione restava solo in `errors()`, che nessuno leggeva. Ora torna `0`
  quando non salva: il form resta aperto con il messaggio, l'import annulla la
  transazione e la spesa non viene registrata, `suppliers:enrich` dichiara i
  fornitori non salvati.

## [v0.14.1] — 2026-11-17

### Corretto

- Un fornitore la cui fattura riporta due indirizzi email nello stesso nodo
  restava senza anagrafica: il valore intero non superava la validazione e il
  modello non salvava **nessuno** dei campi della riga, indirizzo e CAP
  compresi, senza mostrare un errore. Ora si tiene il primo indirizzo valido, e
  `suppliers:enrich` segnala i fornitori che non è riuscito a salvare invece di
  contarli come aggiornati.

## [v0.14.0] — 2026-11-16

### Aggiunto

- Il comando `suppliers:enrich` riempie i campi vuoti dell'anagrafica fornitori
  — indirizzo, CAP, comune, provincia, nazione, email, telefono, IBAN — leggendo
  gli XML delle fatture elettroniche già importate; con `--dry-run` mostra il
  diff e non scrive niente. Vince il documento più recente, e un campo già
  compilato non viene mai toccato.

### Modificato

- L'importazione di una fattura elettronica di acquisto riempie l'anagrafica del
  fornitore con la sede e i contatti che il documento riporta, invece di fermarsi
  a nome, P.IVA e codice fiscale: prima ogni fornitore nuovo nasceva senza
  indirizzo pur essendo il dato dentro il file appena letto, e un fornitore
  esistente non veniva aggiornato nemmeno nei campi vuoti.

## [v0.13.1] — 2026-11-16

### Corretto

- Il codice SIA del conto di saldo accetta solo cinque caratteri alfanumerici,
  lettera O esclusa, come chiede lo standard CBI dei flussi RiBa, e il messaggio
  d'errore dice qual è il problema. Prima passavano anche la O e i simboli: un
  «5$3T8» copiato dall'home banking veniva ripulito in quattro caratteri,
  salvato senza proteste e poi rifiutato dalla banca insieme all'intera
  distinta — non solo alla ricevuta sbagliata.

## [v0.13.0] — 2026-11-16

### Aggiunto

- Nella lista Fatture l'azione di gruppo «Segna come pagate» registra un incasso
  pari al residuo delle fatture selezionate, con la data di oggi e il metodo di
  pagamento della fattura: lo stato passa a «Pagato» perché segue i pagamenti,
  non perché qualcuno l'ha scritto. Restano fuori le bozze, le fatture già
  saldate e **le RiBa non ancora scadute**, che la banca presenterà alla
  scadenza — prima l'unica via era incassare a mano, fattura per fattura. Il
  riepilogo dice quante righe sono state saltate e quante di queste erano RiBa.

### Corretto

- Nelle liste vuote la chiamata all'azione («Aggiungi il primo conto», «Nuova
  fattura», «Nuova spesa»…) sta su una riga propria sotto il messaggio, com'era
  già nella lista Spese: le righe di stato vuoto la racchiudono in
  `.empty-actions` invece di affidare il capo riga solo al `display: flex`
  dell'ancora. Nella pagina Conti di saldo il pulsante restava attaccato alla
  frase, in linea con il testo.

## [v0.12.0] — 2026-11-16

### Modificato

- La pagina RiBa elenca solo le fatture emesse con pagamento RiBa (metodo con
  modalità MP12), con saldo aperto e non già in distinta; anche la generazione
  del flusso accetta solo quelle. Prima mostrava sotto tutte le altre fatture
  aperte, «presentabili comunque».

- La barra di composizione di «Fatture per stato» e «Preventivi per stato» in
  Bacheca è interattiva come i grafici: ogni segmento è un collegamento
  all'elenco di quello stato, con un tooltip (importo, numero di documenti,
  quota) e raggiungibile da tastiera; la barra è alta 8 px invece di 6, per
  poterla centrare con il puntatore.

- I grafici della Bacheca e della scheda cliente sono interattivi: al
  passaggio del mouse (o con Tab e le frecce, o al tocco) il mese si evidenzia
  e un tooltip mostra i valori già formattati, al posto del tooltip nativo del
  browser. Un clic sul mese di ricavi e costi apre l'elenco di fatture o spese
  di quel mese; il grafico dell'indice apre «Utile e imposte» dell'anno. Le
  voci della legenda dei ricavi accendono e spengono Fatturato e Incassato. Al
  tocco il primo tap mostra i valori e il secondo apre.

- I pulsanti dei filtri (barra e pannello di filtro, mesi, commutatore
  Clienti/Fornitori, invio dei form di filtro) non fanno più scorrere la
  pagina: restano dov'è. Solo il cambio pagina del pager riporta alla cima
  della lista.

- **Meno query a ogni pagina.** Per applicare il perimetro dell'azienda
  l'applicazione chiedeva al database, a ogni richiesta e per ogni tabella
  toccata, se esistesse la colonna `company_id` (fino a quattro interrogazioni
  dello schema sulla Bacheca, le più lente della pagina su PostgreSQL). La
  risposta positiva ora si ricorda fra una richiesta e l'altra; quella negativa
  si ricontrolla sempre, così una migrazione che aggiunge la colonna non può
  lasciare una tabella fuori dal perimetro.
- **Guida al sottodominio:** la configurazione nginx dichiara compressione e
  cache lunga degli asset (sotto nginx `public/.htaccess` non viene letto) e
  la verifica finale controlla le intestazioni e opcache.
- **Conti di saldo e metodi di pagamento: conteggi e saldi solo per le righe
  visibili.** Gli elenchi sono paginati, ma i conteggi d'uso aggregavano tutte
  le fatture, spese, movimenti e F24 e i saldi rileggevano l'intera tabella dei
  conti a ogni pagina; la cancellazione ripeteva le stesse aggregazioni per un
  solo id. Ora i metodi ricevono gli id già caricati dal controller, così il
  filtro usa gli indici e non si conta ciò che non è a schermo. I numeri
  mostrati restano gli stessi.
- **Fornitori, attività, progetti e prodotti: elenchi paginati e totali solo
  per le righe visibili.** Le quattro liste caricavano tutto l'archivio a ogni
  apertura (per i fornitori, una scansione completa di `ip_expenses` con
  GROUP BY; per i progetti, tutta `ip_tasks` aggregata) e non avevano pager.
  Ora leggono una pagina con i collegamenti di paginazione come le altre
  liste, e i totali accessori (spese per fornitore, attività per progetto)
  arrivano da un aggregato filtrato sui soli id della pagina. I numeri
  mostrati restano gli stessi.
- **Barra anagrafiche coi filtri come nelle altre liste.** La barra di
  clienti e fornitori componeva i gruppi a mano, due volte (headerbar e
  sottomenu mobile), e il commutatore Clienti/Fornitori usava i pulsanti
  «grossi» di Bootstrap accanto ai segmenti piatti che usano fatture,
  preventivi e spese: nella stessa riga convivevano due stili. Ora i filtri
  escono da `layout/list_filters`, lo stesso componente delle altre liste
  (gruppi etichettati, segmenti `index-options`), e il pannello si comporta
  come sulle altre liste: aperto su desktop, aperto da «Filtra» su telefono.

- Il riordino delle righe di fatture e preventivi legge l'appartenenza delle
  righe con una sola query invece di una per riga, e salva il nuovo ordine in
  un'unica transazione; anche "Ricalcola tutti gli importi" di fatture e
  preventivi lavora in un'unica transazione, più rapido sugli archivi grandi.

- Su Clienti e Fornitori, il commutatore fra le due anagrafiche non fa più
  scendere la pagina fino alla tabella: cambiare sezione riparte dall'alto,
  mentre filtri di stato e pager continuano ad allineare la lista.

- L'icona dell'app installata (PWA) porta il margine delle icone di sistema
  invece di andare a filo del bordo, così nel Dock, nel menu Start e nel
  launcher ha la stessa misura delle altre app; aggiunta l'icona maskable a
  192 px e versionati gli URL, perché chi ha già installato l'app riceva
  quella nuova.

- Pagina «Primo avvio» rifinita: il titolo del pannello sinistro va a capo
  bilanciato invece di lasciare «ordine.» da solo, la password indica il
  minimo di 8 caratteri, «Esito dei controlli» ha un chevron e un filetto al
  posto del triangolo nativo, e la nota finale è testo normale invece del
  carattere monospazio della riga di stato passkey.

- L'Indice di redditività mostra sempre 12 mesi, mentre Grafico ricavi e
  Grafico costi restano a 6 nella card normale e mostrano tutti i 12 mesi (con
  i loro totali e l'etichetta del periodo) quando la finestra è espansa.
  L'ultimo mese della finestra è lo stesso per le due lunghezze: con i dati
  fermi a gennaio, il 12 mesi non finisce più a oggi.

- La banda che evidenzia il mese nei grafici è traslucida e non più un grigio
  pieno: nel grafico ad area copriva la linea proprio nel mese guardato.

- Lo stato vuoto delle finestre della Bacheca («Preventivi recenti» senza
  preventivi) non si tinge più di grigio al passaggio del mouse e occupa tutto
  lo spazio della finestra, centrato, invece di un blocco grigio nella parte
  alta con il resto bianco.

- La pagina «Sei offline» usa il marchio vero dell'app (le stesse proporzioni
  di pwa-icon.svg): quello in linea era una copia a mano con barre e croce
  diverse. La cache del service worker passa a v4, perché la pagina è
  precaricata.

- Nelle finestre «Fatture per stato» e «Preventivi per stato» della Bacheca la
  barra di composizione ha lo spazio anche sotto (14 px): stava attaccata alla
  prima riga della tabella.

- Nei grafici, uscendo con il mouse da un mese compariva per un istante una
  banda a piena intensità (nera nel tema chiaro, bianca in quello scuro): il
  colore della banda si animava mentre l'opacità cambiava di colpo. Ora si
  anima solo l'opacità, e la banda sfuma in modo continuo.

- Il marcatore «XML» accanto al numero delle spese (scheda fornitore e lista
  Spese) resta il badge standard dell'app ma non si inverte più a colore pieno
  al passaggio del mouse sulla riga, come fanno i timbri di stato: è
  un'etichetta di origine, non uno stato, e invertito gridava più del numero.

- Il badge «XML» delle spese aveva il testo attaccato al bordo: nella scheda
  fornitore una regola per le aree cliccabili delle tabelle azzerava il
  padding orizzontale dei link, badge compresi, e nella lista Spese la riga
  dedicata al badge (display: table) annullava il padding. Ora ha lo stesso
  spazio interno degli altri badge.

- Il badge «XML» accanto al numero della spesa ha un margine proprio (circa 9
  px in tutto) invece del solo spazio della parola, che lo lasciava attaccato
  alle cifre.

- L'import degli XML di fatture emesse collegava la nota di credito alla
  fattura stornata cercando solo il numero: con più anni in archivio la NC
  agganciava la fattura omonima più vecchia, di un altro cliente (la NC 1/2026
  che storna la 21/2026 finiva sulla 21/2025). Ora usa anche la data della
  fattura collegata riportata nel tracciato (o l'anno della nota di credito)
  ed esclude le altre note di credito.

### Corretto

- Nella pagina Integrazione MCP il pulsante Copia della chiave non dice più
  «la chiave è selezionata, premi Ctrl+C» quando la chiave non è mai arrivata:
  una sessione scaduta o un token CSRF consumato da un'altra scheda facevano
  scaricare l'HTML del rimando al posto del JSON, e l'errore finiva nello
  stesso ramo della copia negata, su un campo vuoto. Ora la richiesta
  distingue una risposta non JSON e avvisa di ricaricare la pagina, e anche la
  rigenerazione segnala il fallimento invece di restare muta; se il token CSRF
  è stato consumato, la pagina rilegge il proprio e riprova una volta, invece
  di chiedere di ricaricare. La copia inoltre usa il comando sincrono del
  browser quando l'API Clipboard non è disponibile in un contesto sicuro, e se
  anche quello è negato lascia la chiave a fuoco e selezionata per Ctrl+C.

- Nel Controllo di gestione i pulsanti delle schermate «Prima il piano dei
  conti» (Importa piano standard, Crea una voce, Piano dei conti) avevano la
  misura piena di Bootstrap, più alta e con testo più grande di tutti gli
  altri pulsanti d'azione dell'app: ora sono compatti come il resto.

- I grafici della Bacheca (fatturato e incassato, spese, utile, IVA e le
  sparkline delle card) non si aprono più vuoti quando negli ultimi 6 mesi non
  ci sono movimenti: con un anno scelto in topbar la finestra finisce a
  dicembre di quell'anno, con «Tutti gli anni» segue l'ultimo mese con
  movimenti, e l'etichetta dice «6 mesi fino a MM/AAAA». Prima era sempre «gli
  ultimi 6 mesi da oggi», quindi un archivio fermo a dicembre mostrava grafici
  piatti.

- L'import degli XML di fatture emesse scartava come doppione una nota di
  credito con lo stesso numero di una fattura dello stesso anno (le note di
  credito hanno di solito una serie propria): il fatturato restava gonfiato
  del suo importo. Il controllo dei doppioni ora distingue note di credito e
  fatture.

- I pulsanti divisi (Esporta, Nuovo cliente/fornitore e gli altri con la
  freccia del menu) si mostravano come due pezzi staccati con un doppio bordo:
  il Bootstrap ridotto scartava le regole di unione del gruppo perché nominano
  `.btn-check` dentro `:not()`. Le classi dentro `:not()` non contano più come
  richieste, e un filetto interno separa la freccia anche sul pulsante
  primario.

- Su MySQL la Bacheca dava errore 500 e il cron delle fatture ricorrenti
  falliva a ogni giro: le serie mensili usavano TO_CHAR e il lock del cron
  l'advisory lock, entrambi solo PostgreSQL. Ora le serie passano da
  `sql_year_month()` e il lock usa GET_LOCK() su MySQL; su PostgreSQL un lock
  già preso da un altro giro non risulta più acquisito per errore (`'f'` letto
  come vero). Un test di guardia segnala SQL solo PostgreSQL senza ramo per
  l'altro motore.

- Su MySQL l'installazione pulita si fermava a metà migrazioni: gli indici su
  `passkey_credential_id` e `client_vat_id` (colonne TEXT) ora usano una
  lunghezza di prefisso, che MySQL richiede e MariaDB tollerava.

- **`migrate:rollback` della migrazione del codice SIA falliva su
  PostgreSQL.** Il ramo di ritorno scriveva `bank_account_is_default = 1`, e
  su PostgreSQL i booleani rifiutano il confronto con l'intero (42883): la
  discesa si fermava a metà. Ora usa `IS TRUE`, valido su entrambi i motori.
- **Import CSV dei fornitori: cella «attivo» vuota spegneva il fornitore.**
  `db_bool('')` è false, quindi una colonna presente senza valore importava i
  fornitori come inattivi invece di usare il valore predefinito (attivo).
- **Conti di saldo: il badge «Predefinito» era su tutti.** La lista leggeva
  `bank_account_is_default` con `!empty()`, ma PostgreSQL restituisce i
  booleani come stringa `"t"`/`"f"` e `!empty("f")` è true: anche i conti non
  predefiniti mostravano il badge. Ora il flag passa da `db_bool()`.
- **Booleani letti come stringhe nei form.** Altri due campi arrivavano da
  PostgreSQL come `"t"`/`"f"` e finivano in un controllo di verità: in modifica
  il conto non predefinito mostrava la spunta «Usa come conto predefinito» (e
  un salvataggio senza toccarla lo rendeva davvero predefinito), e il regime
  forfettario agevolato risultava sempre spento perché `(int) "t"` vale 0. Ora
  entrambi passano da `db_bool()`.

## [v0.11.0] — 2026-11-15

**Da fare prima di aggiornare:** `php spark migrate` (aggiunge a ogni azienda
le colonne dei loghi, del piè di pagina dei documenti e del codice destinatario
SdI, il conto di saldo sugli incassi e sui metodi di pagamento, il saldo di
apertura dei conti, porta la settimana del calendario a cominciare di lunedì,
mette gli indici sulle colonne di collegamento e rende univoche le chiavi
d'accesso di preventivi e allegati).

### Aggiunto

- **Rotazione automatica di log e debugbar.** `writable/logs` cresceva di
  200-460 KB al giorno e `writable/debugbar` di qualche MB, e nessuno le
  svuotava: sono le uniche due cartelle che crescevano senza limite, e ce ne si
  accorgeva solo quando il disco era pieno — cioè quando l'applicazione smette
  di scrivere e comincia a sbagliare. Il giro giornaliero del cron, quello che
  fa già i backup, ora comprime i log più vecchi di una settimana (un .log di
  testo si riduce a un decimo) e toglie i compressi oltre sei mesi e i file
  della debugbar oltre due settimane. Il file del giorno non si tocca: si sta
  ancora scrivendo.
- **Saldo di apertura e saldo corrente dei conti.** Ogni conto di saldo dice
  con quanto si apre e da quando: è il numero che si legge dall'estratto conto
  il giorno in cui si comincia a tenere la prima nota. L'elenco dei conti
  mostra il saldo corrente — apertura, più incassi, meno spese — con la data
  di apertura sotto; un conto senza saldo iniziale lo dice ("solo i movimenti
  registrati") invece di far credere che il totale sia quello della banca.
  I movimenti di estratto conto non entrano nella somma: sono la stessa banca
  fotografata, non soldi in più, e contare sia l'incasso sia il bonifico
  gonfierebbe il saldo del doppio. Allo stesso modo restano fuori dal totale
  gli incassi e le spese *precedenti* alla data di apertura: sono già dentro
  il saldo iniziale, che si legge dall'estratto conto quel giorno. È il secondo
  pezzo della prima nota.
- **Il conto di saldo sugli incassi.** Ogni incasso dice ora su quale banca o
  cassa sono entrati i soldi: le spese lo dicevano già, gli incassi no, quindi
  nessun saldo di conto poteva tornare. Il conto lo propone il metodo di
  pagamento — ogni metodo ha il suo in Impostazioni → Metodi di pagamento
  (bonifico sul conto corrente, contanti sulla cassa) e in mancanza vale il
  conto predefinito dell'azienda — e resta modificabile nel form; l'incasso
  rapido dalla fattura e l'import usano la stessa proposta. «Nessun conto» è
  una scelta rispettata, non un campo da riempire d'ufficio. È il primo pezzo
  della prima nota: dal saldo iniziale di ogni conto in poi.
- **Il codice destinatario SdI dell'azienda.** Nella scheda azienda, accanto a
  P.IVA e codice fiscale, c'è ora il codice destinatario con cui l'azienda
  riceve le fatture elettroniche; quando è compilato compare anche in cima alla
  barra laterale, sotto il nome dell'azienda, così si legge e si copia senza
  aprire Impostazioni. Era un dato che esisteva solo per i clienti, cioè per chi
  le fatture le riceve.
- **Codice SdI e codice cliente nella scheda cliente.** Nella tessera
  anagrafica, accanto a P.IVA e codice fiscale, ci sono ora il codice
  destinatario SdI e il codice cliente, ognuno con il pulsante che lo copia
  negli appunti: sono i due dati che si passano di continuo (al cliente, al
  commercialista, nel cassetto fiscale) e prima bisognava aprire il modulo di
  modifica per leggerli. Da tre codici in su la piastra si dispone su due
  colonne, così la tessera non si allunga; un cliente senza SdI o senza P.IVA
  vede solo le righe compilate.
- **Loghi dei documenti per azienda.** Nella scheda di ogni azienda si caricano
  il logo esteso (intestazione) e il solo segno (piè di pagina), stampati su
  fatture, preventivi e DDT di quell'azienda. Prima i due loghi erano unici
  per tutta l'installazione, quindi due aziende uscivano con lo stesso marchio.
  Il logo è quello dell'azienda che emette il documento, anche dal portale
  clienti e dagli invii automatici; un'azienda senza logo proprio continua a
  usare quello di Impostazioni → Fatture.
- **Piè di pagina dei documenti per azienda.** Accanto ai loghi, la scheda
  azienda ha ora il testo a piè di pagina di fatture e DDT e quello dei
  preventivi: contatti e diciture di legge di quel soggetto (per una S.r.l.
  sede, Registro delle imprese, capitale sociale) non finiscono più sui
  documenti di un'altra azienda. Lasciato vuoto, vale il testo delle
  Impostazioni.
- **Installabile come app (PWA).** Da Chrome, Edge o Safari Invoice+ si può
  installare sul computer o sul telefono: si apre in una finestra sua, con la
  sua icona e le scorciatoie «Nuova fattura», «Nuovo preventivo» e
  «Scadenzario». Il service worker tiene in cache solo i file statici (stili,
  script, icone) e mostra una pagina «Sei offline» se manca la rete; pagine e
  dati non vengono mai salvati sul dispositivo. Serve HTTPS (o `localhost`).
- **Primo avvio guidato.** Su un'installazione nuova, prima del modulo per
  creare l'account, Invoice+ controlla PHP, database, schema, cartelle
  scrivibili e ambiente: se qualcosa è guasto lo dice in chiaro e spiega come
  sistemarlo, invece di mostrare un errore. Il database resta da configurare
  a mano nel `.env`, e la pagina spiega perché (una pagina pubblica non deve
  poter scrivere credenziali né puntare l'app a un database altrui).
- **Pagina «Primi passi».** Dopo l'account si arriva a una lista di nove
  cose da sistemare (dati e logo dell'azienda, piè di pagina, aliquote IVA,
  invio allo SdI, chiave per le automazioni, backup, verifica in due
  passaggi, ambiente di produzione): ogni voce porta alla pagina che già
  esiste e lo stato si ricava dai dati. Un promemoria in Bacheca resta finché
  non sono tutte fatte o lo si chiude dalla pagina.
- **Impostazioni non leggibili non bloccano più la pagina.** Con il database
  irraggiungibile o lo schema non creato, la lettura delle impostazioni non
  solleva più un'eccezione (resta nel log): serve alla verifica del primo
  avvio per poter mostrare che cosa manca.
- **Barra del titolo dell'app installata.** Era blu (il colore del marchio) sopra
  la barra scura dell'app; ora ha lo stesso colore della barra, chiaro o
  scuro secondo il tema scelto. Dopo l'aggiornamento il colore cambia
  nella finestra già installata alla riapertura (o reinstallando).
- **Pulsante «Installa app» nella barra.** Sta in alto a destra finché
  l'app non è installata; con Chrome o Edge apre la finestra di installazione,
  negli altri casi (incognito, Safari, Firefox, dove il browser non offre il
  prompt) spiega come installare. Scompare a installazione fatta e non si
  vede nella finestra dell'app.
- **Colonna IVA nei documenti.** Anteprima e PDF di fatture e preventivi
  mostrano l'aliquota di ogni riga («22%», «–» se la riga non ha imposta).
- **Calendario: totali del mese.** Il riepilogo laterale apre con l'importo in
  scadenza nel mese e, se c'è, la parte già scaduta.
- **Logo e contatti anche nei report PDF**: Utile e imposte, Bilancino e i
  report (vendite per cliente, storico pagamenti, scaduto, vendite per anno)
  aprono con il logo esteso e i contatti dell'azienda attiva, gli stessi di
  fatture e preventivi.
- **Calendario a elenco.** Accanto alla griglia mensile c'è ora una vista a
  elenco dello stesso mese: una riga per giorno, in ordine di data, con la data
  scritta giorno/mese/anno e il giorno della settimana nella lingua
  dell'interfaccia — il modo in cui una scadenza si legge qui. Ogni riga porta
  il tipo (fattura, F24, attività), il titolo e l'importo, e in testa restano i
  totali del mese con la quota già scaduta. Si passa dall'una all'altra dalla
  barra in alto, senza perdere il mese aperto: la vista scelta resta anche
  cambiando mese con le frecce, e i due elenchi non sono due pagine da tenere
  allineate.

### Cambiato

- **Una sola `<form>` per riga nelle liste, invece di due o tre.** In fatture,
  preventivi e ricorrenti ogni riga ne aveva una per il preferito (nella sua
  colonna) e una per ciascuna azione del menu (elimina, invia a SdI). Nella
  lista fatture erano 15 × 3 = 45 form più quelle di pagina, ora **15 × 1**;
  nei preventivi da 15 × 2 a 15 × 1. La form della riga sta nella colonna delle
  azioni, contiene una volta sola il token CSRF e il campo «back», e i bottoni
  la raggiungono con `form="ip-row-form-<id>"`: il preferito la invia così
  com'è, «Elimina» e «Invia a SdI» indicano la propria destinazione con
  `data-confirm-action`, che la conferma applica come `formaction` di un
  submitter creato al volo — l'`action` della form resta quella di partenza,
  così un «Elimina» annullato non lascia l'indirizzo sbagliato appiccicato al
  click successivo sul preferito. Nessun comportamento visibile cambia.
- **La stella dei preferiti ora funziona.** Due bug opposti sullo stesso
  campo, invisibili finché si guardava il risultato invece del database: il
  driver Postgre restituisce i booleani come stringa `"t"`/`"f"`, quindi in
  lista `!empty("f")` era sempre vero e **la stella risultava accesa su ogni
  riga** anche con nessun preferito salvato; nel controller `empty("f")` era
  sempre falso, quindi **il click riscriveva sempre `false`** e nessuna riga
  diventava preferita. Ora lo stato si legge con un confronto esplicito e si
  inverte: click sulla stella → preferita, secondo click → no, con l'elenco
  dei preferiti che torna coerente. Corretto per fatture e preventivi.
- **Il codice del guscio viaggia nel bundle, non dentro l'HTML.** Controlli del
  tema chiaro/scuro, sidebar a scomparsa su mobile, tooltip, rientro delle
  schede e conferme delegate occupavano **9,7 KB di `<script>` inline in ogni
  pagina**: identici, mai in cache, riscaricati a ogni navigazione completa.
  Ora sono `js/ip-layout.js`, dentro `ip-app.min.js` (39.961 → 42.690 byte, che
  il browser tiene in cache e il service worker conserva): **−9,7 KB di HTML per
  pagina** dopo il primo caricamento.
  Restano inline le tre cose che devono girare mentre la pagina si costruisce,
  altrimenti si vedono: il ripristino dello scroll della colonna (subito dopo il
  markup, prima del primo disegno), la misura dell'altezza reale della topbar e
  lo stato chiuso/aperto delle sezioni. Spostarle nel bundle vorrebbe dire
  disegnare con i valori sbagliati e correggere dopo, con uno scatto visibile.
  Verificato nel browser: tema chiaro → scuro con la scelta salvata, sidebar a
  scomparsa che si apre e chiude con `aria-expanded` e backdrop, finestra di
  conferma che si apre su «Elimina» con titolo, corpo e bottone rosso, cambio
  scheda nelle impostazioni senza errori in console.
- **Gli stili dei report si caricano solo nei report.** `reports.css` era nel
  `layout/base.php`, quindi **34 KB (9 KB compressi)** su ogni pagina — bacheca,
  fatture, impostazioni — per un foglio che serve a cinque schermate. Ora lo
  carica `reports/partial_style.php`, incluso dai cinque report. Non è però
  nell'`<head>`: la navigazione parziale sostituisce solo `#main-content`,
  quindi un foglio linkato nella testa non arriverebbe aprendo un report dalla
  sidebar e la pagina resterebbe senza stile fino al primo ricaricamento. Viaggia
  col contenuto, che è l'unica parte che il pjax scambia (e `link` dentro il
  body è HTML valido).
  Verificato nel browser: la bacheca non chiede più `reports.css`; aprendo
  «Report» dalla sidebar senza ricaricare la pagina il foglio viene chiesto
  (34 KB) e si applica — la griglia dell'hub, il filtro e la rampa di gravità
  dello scaduto (`--ip-aging-3`), che è definita solo lì, si risolvono.
- **I caratteri dell'interfaccia sono file dell'app, non di Google.** Ogni
  pagina chiedeva un foglio a `fonts.googleapis.com` che ne apriva un altro
  verso `fonts.gstatic.com`: **quattro richieste su due domini esterni**, prima
  di qualsiasi contenuto e fuori da ogni cache dell'applicazione. Ora Figtree,
  Fraunces e IBM Plex Mono sono quattro woff2 in `assets/core/fonts` (**107,7
  KB**: Figtree 20,2 variabile 400-700, Fraunces 67,4 variabile, IBM Plex Mono
  500 e 600 da 10,1), dichiarati con `@font-face` in testa a
  `css/src/01-token.css`. Sono gli stessi sottoinsiemi latini che il browser
  scaricava da Google — italiano e inglese completo, euro e punteggiatura
  tipografica — quindi nessun glifo in meno. Due vantaggi oltre alle richieste
  in meno: il service worker li mette in cache come gli altri asset, così
  l'app installata resta tipografata anche offline, e la policy CSP non deve
  più ammettere due origini esterne (`font-src` ora è solo `self`). Lo `?v=`
  dell'indirizzo lo aggiunge `CssBundle` con l'impronta del file: un font
  sostituito non resta in cache per un anno. Anche le pagine d'errore hanno
  smesso di chiedere i caratteri a Google.
  Un carattere fuori dal sottoinsieme latino (latino esteso, greco, cirillico)
  cade sul fallback di sistema dichiarato nei token, come quando Google non
  rispondeva.
  Verificato nel browser: nessuna richiesta verso altri domini, i tre file
  serviti da `/assets/core/fonts/`, i font calcolati corretti su `body`
  (Figtree) e `h1` (Fraunces), `document.fonts.check` vero per entrambi.
- **L'interfaccia non carica più jQuery.** Erano **85,5 KB (29,6 KB compressi)**
  chiesti in `<head>`, cioè prima di qualsiasi contenuto, su ogni pagina dell'area
  amministrativa e del portale, per il solo `scripts.js`. Le sue trentasette
  chiamate a `$(` sono ora DOM puro: un listener per elemento al posto delle
  selezioni con delega, `fetch` al posto di `$.post`, `hidden` e `classList` al
  posto di `show`/`hide`/`toggle`; le sette view che avevano script inline
  (impostazioni, canale SdI, form utente, assegnazione clienti, integrazione MCP,
  modali di pagamento e attività) fanno lo stesso. Il codice dell'interfaccia
  cresce di 1,7 KB (bundle 39.961 byte contro 38.269), quindi il bilancio per
  pagina è **−83,8 KB e una richiesta in meno** nel percorso critico; il file
  `vendor/jquery.min.js` è stato tolto dal progetto.
  Con jQuery sono sparite due cose che si portava dietro senza far rumore: il
  prefilter CSRF leggeva il token da `document.cookie`, ma il cookie è httponly e
  il token partiva sempre vuoto; e la chiamata `$(...).tooltip()` in
  `scripts.js` non esiste in Bootstrap 5, quindi il blocco di avvio si
  interrompeva lì e l'altezza dei contenuti e il loader a pagina piena non
  venivano mai inizializzati. I tooltip restano quelli di Bootstrap 5 già
  inizializzati da `layout/base.php`, e le due modali usano `bootstrap.Modal`.
  Verificato in una sessione vera nel browser: filtro live e gruppi del canale
  SdI nelle impostazioni, campi amministratore nel form utente, assegnazione di
  tutti i clienti, integrazione MCP, misuratore di password; console senza
  errori e nessuna richiesta a `jquery.min.js`.
- **I font delle icone contengono solo i glifi che l'app disegna.** Il foglio di
  Font Awesome era già filtrato sulle icone in uso, i file dei font no: si
  scaricavano **299.644 byte** in tre file per ~150 glifi. Ora il foglio carica
  tre sottoinsiemi da **16.304 byte in tutto (−94,6 %)**: il font solido da
  156.400 a 11.344 byte, il regular da 25.392 a 4.244, e soprattutto il font dei
  marchi — che nella pagina del calendario pesava 117.852 byte per tre icone
  (Apple, Google, Outlook) — ridotto a **716 byte**. Li produce `pyftsubset`
  (`php tools/subset_icons.php`) dai code point delle sole icone citate dal
  codice; accanto a ogni font resta un manifesto con i glifi che il file
  contiene davvero. Chi installa l'app non ha bisogno di Python: i file sono
  versionati, e si rigenerano solo quando si aggiunge un'icona (senza
  fonttools lo script lo dice invece di produrre un font monco). Se la
  rigenerazione viene dimenticata lo segnala il test, che confronta i manifesti
  con gli usi reali: un'icona nuova non sparisce dalla pagina in silenzio.
- **Bootstrap ridotto alle classi che l'app usa.** Il foglio vendor era 227 KB
  e la pagina ne usa una parte: carousel, spinner, progress, toast, accordion,
  offcanvas e centinaia di utility che nessuna view scrive venivano scaricati e
  analizzati a ogni primo caricamento. Ora `layout` carica
  `bootstrap.subset.min.css` (76.305 byte invece di 232.111: −67%; in gzip
  13,5 KB invece di 31,1), generato da `php tools/subset_bootstrap.php`
  leggendo le classi nei sorgenti di `app/` e del JS, più il bundle di Bootstrap,
  che è dove vivono quelle che i componenti aggiungono da soli (`show`,
  `modal-backdrop`, i `bs-tooltip-*` del posizionamento). Una regola resta solo
  se tutte le classi del suo selettore sono in uso, quindi il foglio non è una
  lista da mantenere a mano: `missingClasses()` è l'asserzione del test, e
  aggiungere una classe in una view senza rigenerare fa fallire la suite invece
  di far sparire quello stile in silenzio.
- **Il PDF di un documento non viene più ristampato a ogni richiesta.** Lo
  stesso documento veniva impaginato da capo ogni volta — due volte, quando il
  piè di pagina porta il totale delle pagine, perché il conteggio dei fogli è un
  passaggio di stampa a sé — e le occasioni non mancano: chi apre la fattura per
  controllarla e poi la scarica, l'allegato della mail, l'export ZIP, un secondo
  invio al cliente. Ora il PDF resta in `writable/cache/pdf`, con la chiave
  presa dall'HTML: se il documento, il cliente, le righe, le impostazioni o il
  logo cambiano, cambia l'HTML e il PDF si ristampa, senza che nessuno debba
  ricordarsi di invalidare qualcosa. Misurato su una fattura vera: 255-383 ms
  per la prima stampa, 2,2 ms quando il PDF c'è già. La cartella tiene al
  massimo 200 file (i più vecchi vengono tolti) e un file troncato non viene
  servito: si ristampa, perché un PDF rotto è peggio di un PDF lento.
- **Asset compressi e messi in cache dal server.** Il `.htaccess` dichiara la
  compressione (deflate) per HTML, CSS, JS, JSON e SVG e una cache di un anno
  `immutable` per CSS, JS, font e immagini: gli URL di questi file portano già
  `?v=filemtime`, quindi cambiano quando cambia il file e la cache lunga non
  può servire una versione vecchia. Le pagine restano fuori dalla cache — sono
  la pagina, e possono contenere i dati di un altro utente. Con Apache il
  guadagno è immediato (un CSS da 168 KB scende a 27,7 KB in rete); con nginx o
  su hosting che non legge `.htaccess` non cambia nulla e non rompe nulla.
- **Il logo dell'accesso non viaggia più dentro l'HTML.** Era incorporato come
  data URI: due copie in base64, circa 33 KB ciascuna, rispedite a ogni
  apertura della pagina di login e mai messe in cache dal browser (il base64
  comprime anche male). Ora lo serve una rotta — `logo/login.<ext>` — con ETag
  e cache lunga, e il nome del file lo decide l'impostazione, non l'URL. Il PDF
  resta sul data URI: dompdf legge dal filesystem e non fa richieste HTTP.
- **Ricerca globale da tre caratteri, con 300 ms di pausa.** Con due caratteri
  ogni parola faceva partire una query su sei tabelle (join e LIKE non
  filtrati) per risultati che nessuno stava ancora cercando; il pannello si
  apriva vuoto perché il campo partiva prima del server. Ora la soglia è la
  stessa nei due punti — campo e endpoint — e la pausa è quella dello
  scheletro di caricamento.
- **Il filtro per mese è un intervallo di date, non `EXTRACT(MONTH FROM ...)`.**
  Su un archivio grande la funzione impediva l'uso dell'indice e il motore
  leggeva tutte le righe dell'anno per mostrarne un mese: misurato su 640.000
  righe, 70.272 letture contro 5.952 dell'intervallo equivalente. Nulla cambia
  per chi guarda — stessi documenti, stessi totali — e la selezione multipla
  resta un OR di intervalli, così i mesi lasciati fuori non rientrano.
- **Le chiavi d'accesso di preventivi e allegati sono UNIQUE.** Sono le uniche
  colonne interrogate da fuori, senza sessione: il cliente che apre il link del
  preventivo o scarica un allegato passa da lì. Un indice semplice le rendeva
  veloci ma non univoche. Dove i duplicati ci sono già (archivio importato da
  CI3) la migrazione non fallisce: lascia l'indice semplice e scrive nel log
  quante chiavi doppie ci sono da correggere.
- **Le iniziali del cliente arrivano a tre.** Il monogramma della tessera si
  fermava alle prime due lettere, e le ragioni sociali lunghe finivano per
  coincidere: «ICS Valle d'Oro», «ICS Giardino Verde» e «ICS Monte
  Chiaro» erano tutte «IC». Ora si prendono le iniziali delle prime tre
  parole che contano («IVO», «IGV», «IMC») e il carattere scende di misura per
  farle stare nella piastrella; chi ha un nome di due parole vede lo stesso
  monogramma di prima. L'articolo eliso non ruba più l'iniziale: «d'Oro»
  conta come «Oro».
- **Azienda e anno fermi in cima alla barra laterale.** I due selettori erano
  già in testa al menu, ma scorrevano via con esso: su una pagina lunga, o con
  le sezioni aperte, cambiarli voleva dire risalire. Ora restano fissi in alto,
  e l'etichetta «Contesto» che li introduceva è sparita — sono due comandi che
  si spiegano da soli, e occupava una riga per dire poco.
- **Elenchi più rapidi sui database grandi.** Stati fattura, righe per
  prodotto e aliquota, pagamenti per metodo, movimenti bancari per fattura e
  spesa, note cliente: erano colonne di collegamento senza indice, e
  PostgreSQL non ne crea uno da sé sulle chiavi esterne, quindi filtrare le
  fatture per stato leggeva la tabella intera. `php spark migrate` aggiunge
  ventinove indici (con dodici fatture non si nota, con qualche migliaio sì);
  `migrate:rollback` li toglie.

- **Nuovo logo e nuovo carattere del nome.** Il segno è ora una piastrella blu
  con le righe di una fattura, l'ultima delle quali finisce in un "+"; il nome
  accanto è in Sora al posto del serif. Compaiono nella barra, nella pagina di
  accesso, nel portale clienti, nella favicon e nel logo del README. Sora è
  servito dal sito stesso (`public/assets/core/fonts/`), quindi non richiede
  modifiche alla Content-Security-Policy. Il logo caricato da Impostazioni per
  la pagina di accesso non cambia.

- **Piè di pagina dei documenti più compatto.** Logo, testo dell'azienda e
  numero di pagina stanno ora su una sola riga (prima erano due, centrate e
  fisse in ogni foglio), con il testo allineato a sinistra come il corpo; il
  markup, copiato in tre modelli, è un solo parziale (`layout/pdf_footer.php`).

- **Barra dei mesi**: l'istruzione della selezione multipla è ora una legenda
  su tre voci (clic, `Shift`+clic, `Ctrl/⌘`+clic) invece di tre frasi con lo
  stesso "con… si…" ripetuto. Stesso contenuto in metà del testo, quindi la
  riga resta una sola anche quando la barra si restringe.

- **Risposta al gesto**: pochi movimenti brevi dove l'interfaccia era muta.
  I mesi della barra periodo si alzano di un pixel sotto il mouse e si
  comprimono alla pressione; il mese appena scelto si accende crescendo dal
  94%; i pannelli del select con ricerca e del calendario compaiono invece di
  saltare fuori all'improvviso; la barra delle azioni di gruppo entra dal
  basso quando si spunta la prima casella, e le righe delle liste entrano a
  scaletta (22 ms di scarto, solo le prime otto) quando il contenuto arriva
  dalla navigazione parziale o dal cambio pagina del pager. La scaletta vale
  per tutte le liste, anche quelle in una card semplice, e resta fuori dalle
  tabelle delle righe documento (lì si aggiungono righe mentre si compila) e
  dalla bacheca, che ha già la sua. Tutto in CSS, su `transform` e `opacity`,
  fra 140 e 300 ms, senza nessuna classe aggiunta dal JS, azzerato da
  `prefers-reduced-motion` e spento anche in stampa.

- **Foglio compatto più sobrio**: la griglia nera piena su ogni cella pesava
  più delle cifre, ora le linee interne sono un grigio freddo e il contorno di
  cedente e committente sta su un pixel; le intestazioni usano una tinta sola
  (prima una era grigio e l'altra ciano), le etichette dei due soggetti sono in
  maiuscoletto e le cifre hanno larghezza fissa, così gli importi restano
  incolonnati anche cambiando le dimensioni dei numeri. In stampa le linee
  tornano nere. Il foglio dell'Agenzia delle Entrate non è toccato.

- **Cambio di pagina e di filtro che non perde il posto**: pager, filtri di
  stato e tipo, barra dei mesi e moduli di ricerca GET non riportano più la
  pagina in cima al documento, con l'elenco fuori vista: si riallinea la cima
  della lista subito sotto le barre fisse, così le righe nuove entrano dove
  stavi guardando e i filtri restano a portata d'occhio. Vale anche tornando
  indietro sulla pagina di un pager; gli altri link si comportano come prima.

- **Intestazione dei documenti allineata.** In fatture, preventivi e DDT il
  logo sta su una riga sua; sotto, i dati di chi emette e quelli del
  destinatario partono alla stessa altezza, ciascuno con la sua etichetta
  («Emittente», «Fattura a»). Prima il logo spingeva in basso l'emittente e il
  riquadro del cliente restava sfalsato.
- **Esportazione con lo stesso impianto di Importazione.** La pagina ha ora i
  passi numerati su un binario (cosa, periodo, formato), ciascuno in una
  scheda con icona e sottotitolo, e in fondo la barra conclusiva col formato
  scelto e il pulsante «Scarica»; la testata tiene solo il ritorno a
  Importa / Esporta, come nella pagina di importazione.
- **Importa / Esporta più asciutta.** Una riga d'introduzione al posto di
  occhiello, slogan e tre righe; un solo pulsante principale per card («Nuova
  importazione», «Esportazione») con la cronologia come strada secondaria; la
  nota sui formati non è più una riga larga quanto lo schermo ma sta, divisa,
  nella card a cui si riferisce.
- **Chiave cron e feed del calendario nelle Impostazioni.** I pulsanti accanto
  ai due campi hanno la misura del campo e lo stile secondario (prima «Genera»
  era un blocco nero più grande del testo); il valore è in monospazio e
  «Copia» conferma con una spunta.
- **Calendario più leggibile.** Oggi è un disco pieno invece di un puntino; i
  giorni passati senza scadenze si attenuano; nella lista laterale i titoli
  vanno a capo invece di essere troncati; la barra di sottoscrizione del feed
  si apre dal pulsante «Sottoscrivi» in testata invece di stare sempre sopra
  la griglia.
- **Cambio mese senza scroll.** Scegliere un mese dalla barra non sposta più
  la pagina: prima la lista veniva allineata sotto le barre fisse e la barra
  dei mesi scappava da sotto il puntatore a ogni clic. Pager e filtri
  continuano a riportare alla cima della lista.
- **Foglio di stile a pezzi.** `custom.css` è ora generato da quindici file in
  `public/assets/core/css/src/`, uniti in ordine da `php tools/minify_css.php`
  (lo stesso comando di prima). Il risultato è identico byte per byte: cambia
  solo dove si scrive. `custom.css` non va più modificato a mano.
- **Istruzioni dei mesi dietro una «i».** La riga «Clic: un mese · Shift+clic…»
  sotto la barra dei mesi non occupa più spazio: resta nascosta e compare al
  passaggio sulla «i», da tastiera o con un clic (Esc o clic fuori la chiudono).
- **Più movimento, dove mancava.** Il "+" del logo ruota al passaggio sul
  brand; la pagina di accesso entra a scaletta; menu utente e sottomenu della
  sidebar si aprono con una breve dissolvenza invece di comparire di colpo.
  Tutto su `transform` e `opacity`, e spento da chi ha `prefers-reduced-motion`.

### Corretto

- **Campo e pulsanti della chiave MCP come negli altri campi segreti.** La
  chiave aveva «Genera» come blocco d'avviso arancione e due pulsanti più
  alti del campo, quindi in quella scheda l'unica azione che si vedeva era
  generare una chiave nuova; l'endpoint aveva una copia di dimensioni diverse.
  Ora il campo usa la stessa forma dei campi segreti delle Impostazioni (chiave
  cron, URL del feed): pulsanti secondari del corpo del campo, valore in
  monospazio perché è una stringa da copiare, e per un attimo l'icona della
  copia diventa una spunta come lì.
- **Il pulsante Copia della chiave MCP non copiava niente.** La chiave è un
  bearer token e per scelta non sta nell'HTML della pagina: dopo averla
  generata e chiusa la scheda non c'era più modo di riprenderla, e l'unica via
  restava rigenerarla — che sconnette tutti i client già configurati. Ora il
  pulsante la chiede al server, la mostra nel campo e la copia: il segreto
  arriva solo quando si preme Copia e solo con la sessione amministrativa
  aperta, e lo snippet di configurazione si aggiorna con la chiave vera invece
  di restare sul segnaposto.
- **Lo stato della chiave MCP dice il vero.** Il campo della chiave mostrava
  sempre «nessuna chiave configurata», anche con una chiave al suo posto — e con
  il badge in cima che diceva «attivo» nella stessa schermata: il testo dello
  stato non arrivava al campo. Ora lo stato lo calcola il campo stesso, legge
  anche la chiave messa in `mcp.key` dentro `.env` (quella che il server
  confronta, prima ignorata) e manda a copiare la chiave che c'è invece di
  rigenerarla.
- **Ogni azienda ha il suo anno, e non lo perde più.** Il filtro anno della
  sidebar era uno solo per tutte le aziende e veniva azzerato a ogni cambio
  azienda: chi lavorava su due soggetti — su una chiudeva il 2025, sull'altra
  emetteva il 2026 — si trovava il periodo cambiato sotto le mani ogni volta.
  Ora il periodo è di ciascuna azienda: cambiando azienda si riprende l'anno in
  cui si lavorava lì, e tornando indietro lo si ritrova com'era; la scelta vive
  in sessione e in un cookie di un anno, quindi sopravvive anche a logout e
  chiusura del browser. Un anno rimasto in memoria ma ormai senza documenti in
  quell'azienda torna a "Tutti gli anni" invece di mostrare un archivio vuoto,
  che sembrerebbe un cambio non riuscito. Chi ha il cookie vecchio (un anno
  solo) non perde nulla: viene attribuito all'azienda in cui rientra.
- **Calendario: settimana all'italiana.** La griglia del mese si apriva con la
  domenica in prima colonna: l'impostazione arrivava dal seme di InvoicePlane
  (domenica primo giorno) e nessuno l'aveva scelta. Ora la settimana comincia
  di lunedì e la domenica chiude la griglia, come si legge un calendario in
  Italia; la migrazione cambia il valore solo se è ancora quello di partenza,
  e la stessa impostazione governa i selettori di data. Chi preferisce la
  domenica la reimposta da Impostazioni → Primo giorno della settimana.
- **Piano dei conti: azioni di riga e intestazione.** Ogni voce aveva due
  pulsanti affiancati (modifica, elimina) diversi da tutte le altre liste, che
  usano un solo pulsante «Opzioni» con il menu: con nomi o note lunghe la coppia
  finiva oltre il bordo destro della scheda. Ora anche qui c'è il menu Opzioni,
  con modifica ed eliminazione e la stessa richiesta di conferma delle altre
  tabelle, e la colonna resta stretta sul pulsante. Con loro sparisce
  l'intestazione che galleggiava dentro le righe (la card era diventata un
  contenitore di scorrimento, e l'intestazione fissa si ancorava a quello invece
  che alla pagina).
- **Favicon**: era l'ultima icona disegnata a parte — due righe invece di tre e
  una croce più grande, per reggere i 16px della scheda del browser — e non
  coincideva con il marchio della barra né con l'icona dell'app installata. Ora
  è lo stesso segno — lo stesso file di disegno delle icone dell'app, con il
  PNG rigenerato dall'SVG — ricentrato sul proprio ingombro come loro.
- **Icona dell'app installata**: le icone della PWA erano un disegno a parte
  rispetto al marchio — due righe invece di tre, la croce che usciva dal bordo
  della piastrella e l'icona Apple già arrotondata, che iOS arrotondava una
  seconda volta. Ora nascono tutte dallo stesso segno dell'app (tre righe
  sfumate e croce dentro la piastrella), con la versione *maskable* raccolta nel
  72% centrale per non farsi tagliare dalla maschera di Android; i due disegni
  stanno accanto ai PNG, con il comando per rigenerarli. La versione della
  cache del service worker cambia, così l'icona nuova arriva anche a chi ha già
  installato l'app. Il disegno è anche ricentrato sul proprio ingombro: nella
  barra, accanto al nome, la croce che sborda in basso a destra non si nota, ma
  in una piastrella da sola faceva sembrare tutto il segno spostato a destra.
  Ora i margini sono uguali sui quattro lati (84px per lato a 512).
- **Logo troppo piccolo nei PDF**: un SVG con `width`/`height` diversi dalla
  `viewBox` (tipico dei file esportati da Illustrator o Inkscape) usciva a circa
  un quarto della grandezza, qualunque fosse lo stile. Ora le dimensioni
  dichiarate vengono allineate alla `viewBox` prima di incorporare il logo.
- **Eliminare un progetto dalla sua scheda**: il pulsante «Elimina» portava a
  una pagina 404 dopo la conferma (era un link, e l'eliminazione accetta solo
  richieste POST). Ora è un modulo, come nella scheda cliente; un test
  impedisce che altre viste ripetano l'errore.
- **README e guida di installazione.** Il logo nuovo in testata (con variante
  per il tema scuro di GitHub) e nella copertina; elenco delle funzioni, passi
  di installazione e comandi di sviluppo aggiornati; nuova guida
  [Installazione su un sottodominio](docs/installazione-su-un-sottodominio.md)
  con configurazione nginx e Apache, `.env`, cron e verifiche.
- **Pagine delle impostazioni dopo la navigazione parziale.** In Impostazioni,
  Fattura elettronica, Utenti, assegnazione clienti, Integrazione MCP e nella
  scelta delle attività, gli script partivano con `DOMContentLoaded`: aprendo la
  pagina dal menu non si agganciavano e «Genera», «Copia» e i campi collegati
  non rispondevano fino a un ricaricamento. Ora usano `ipReady()`; un test
  impedisce che torni il listener nudo nelle viste.
- **Cache degli asset.** `sw.js` non cade più nella cache di un anno del
  `.htaccess` (il service worker deve poter essere aggiornato), e favicon,
  icona per iPhone, logo della pagina di benvenuto e `zxcvbn.js` portano
  `?v=` come gli altri asset, così un'icona o un logo cambiati arrivano
  anche a chi li aveva già in cache.
  Anche i font richiamati dai fogli di stile (Sora e le icone) portano
  l'impronta del file nell'indirizzo: rigenerando il sottoinsieme delle icone,
  chi aveva il file vecchio vede subito quelle nuove. Il collaudo con Apache
  verifica ora anche l'intestazione di `sw.js`.
- **Pulsanti delle conferme**: «Annulla» e «Esci senza salvare» (e le altre
  conferme di eliminazione) erano a 16px, più grandi dei pulsanti del resto
  dell'app; ora hanno la misura dei pulsanti piccoli.
- **Iniziali nella scheda cliente**: «Comune di Monte Alto» mostrava
  «CD», con la preposizione al posto del nome. Articoli e preposizioni ora si
  saltano, le virgolette non contano come iniziale e per le persone si
  prende un'iniziale dal nome e una dal cognome.
- **Saltino del menu utente**: aprendo il menu dell'utente (e i menu di riga)
  nella barra in alto il pannello faceva un piccolo salto. L'animazione di
  comparsa toccava `transform`, che Popper usa per posizionare il menu; ora i
  menu a tendina usano la sola dissolvenza.

- **Errore di schema spiegato**: quando manca indirizzo, CAP o comune di
  cedente o cessionario, la verifica del tracciato mostrava solo il messaggio
  della XSD ("Elemento 'Nazione': non atteso"), che parla dell'elemento
  presente e non di quello mancante, e non dice a chi manca. Ora la pagina
  dice quale scheda aprire — cliente o azienda, con nome e collegamento — e
  lo stesso controllo blocca l'invio allo SdI prima della validazione, con un
  messaggio che dice cosa compilare. La fattura Carta del Docente resta fuori
  dal controllo del cliente: il destinatario del file è l'ufficio del
  Ministero, con indirizzo fisso.

- **Anteprima del foglio compatto leggibile**: il foglio dichiara 800 px fissi per
  ogni tabella, quindi su una pagina da 1000 metà destra restava bianca e le
  colonne dei totali, larghe 50–100 px, mandavano "Data documento" e "Prezzo
  unitario" a capo su due righe. Ora le tabelle occupano la pagina, le cifre e
  le loro intestazioni stanno sullo stesso lato, le righe di una tabella lunga
  hanno un separatore (prima il bordo stava solo sul corpo tabella, quindi due
  articoli si leggevano come una riga sola) e l'intestazione con cedente e
  committente non esce più dal bordo, perché l'altezza fissa delle due celle è
  stata tolta. Le regole della pagina erano scritte per un foglio che non ha
  `#fattura-container`: condizione mai vera, quindi non si applicavano mai e
  l'anteprima usciva senza margine in cima. Il foglio dell'Agenzia delle
  Entrate non è toccato: nessuno dei selettori nuovi compare nel suo markup.

- **Leggibilità**: le etichette sopra le cifre (riepiloghi delle liste, KPI
  della bacheca, "Esporta", legenda del calendario) passano da 10 a 11 px e,
  nei riepiloghi, a un grigio più scuro che rispetta il contrasto minimo. Le
  righe degli stati a zero in bacheca e nelle anagrafiche restano spente ma
  non sono più quasi illeggibili (da 2,2:1 a oltre 4,5:1).
- **Telefono**: la barra delle sezioni del Controllo di gestione mostra
  un'ombra sul lato da cui ci sono altre voci da scorrere.
- **Righe di fatture e preventivi**: su schermi da 1280 px i campi Codice,
  Quantità, Prezzo e Sconto erano più corti del loro contenuto ("1.234,00"
  usciva tagliato). Le colonne sono state ribilanciate: ogni campo contiene il
  suo valore tipico e lo spazio in più va alla descrizione. L'intestazione
  Quantità è abbreviata in "Q.tà".
- **Liste**: fra 1280 e 1399 px la colonna Cliente di fatture, preventivi e
  spese andava a capo anche con nomi brevi; in quella fascia esce la colonna
  secondaria non numerica (data di creazione, categoria) e il nome sta su una
  riga.
- **Accessibilità**: il filtro delle Impostazioni e i campi Articolo e
  Descrizione delle righe di fatture e preventivi hanno ora un nome leggibile
  dagli screen reader.

## [v0.10.0] — 2026-11-14

**Da fare prima di aggiornare:** `php spark migrate` (aggiunge indici e, se
esistono righe anteriori al multi-azienda, assegna quelle senza azienda
all'azienda predefinita: vedi "Dati senza azienda" qui sotto) e un controllo di
`php spark companies:orphans`: da questa versione le righe senza azienda non
compaiono più in nessuna lista, quindi il totale deve essere 0. In produzione la
Content-Security-Policy è ora applicata:
controlla che `app.baseURL` coincida con l'indirizzo del sito e, se una pagina
non funziona, vedi "Header di sicurezza e Content-Security-Policy" in
`docs/installazione-e-aggiornamento.md`.

### Aggiunto

- **Backup dei file caricati**: il giro notturno di `cron/backup` salva ora
  anche `writable/uploads` (XML delle fatture ricevute, allegati, F24, loghi)
  in `files_AAAAMMGG_HHMMSS.zip`, con permessi 0600 e gli ultimi 14. Il dump
  del database non li conteneva: perdere il server voleva dire perdere gli
  originali. Se i file falliscono e il database no, la richiesta non risponde
  500 (il runner rifarebbe l'intero backup a ogni giro e spingerebbe fuori i
  dump buoni): arriva un'email e "Stato del sistema" mostra il nuovo controllo
  "Backup dei file". `.env` e chiave di cifratura non sono nell'archivio, di
  proposito: vanno custoditi a parte.
- **Avvisi per email dallo SdI**: scarto, mancata consegna e impossibilità di
  recapito alla PA arrivano ora al titolare con il motivo e cosa fare, e una
  volta sola anche se lo SdI ripete la notifica. Prima l'unica traccia era la
  riga nella lista fatture.
- **Controllo "Certificato SDICoop" in Stato del sistema**: avvisa 45 giorni
  prima della scadenza del certificato client e segnala come guasto uno
  scaduto, che altrimenti ferma invio e ricezione senza un errore visibile.
- **Fatture bloccate e "Sblocca"**: vedi sotto, in "Corretto".
- **Controllo "Fatture ricevute dallo SdI" in Stato del sistema**: lo SdI
  considera consegnata una fattura appena l'endpoint risponde e non la
  rimanda; se l'importazione non riusciva (partita IVA del committente che non
  corrisponde a nessuna azienda, XML illeggibile) il file restava in
  `writable/uploads/expenses/incoming` e l'unica traccia era una riga nel log.
  Ora la pagina avvisa e dice quale file importare da Spese > Importa XML.
- **Header di sicurezza**: ogni risposta porta `X-Frame-Options`,
  `X-Content-Type-Options` e `Referrer-Policy`. Le anteprime nelle pagine sono
  dello stesso sito e non ne risentono.
- **Content-Security-Policy applicata in produzione**: `app.cspMode` in `.env`
  (`off`, `report`, `enforce`). Il predefinito è `enforce` in produzione e
  `report` (segnala senza bloccare) altrove; un valore sbagliato vale `report`.
  La policy ammette solo lo stesso sito e Google Fonts, chiude plugin, form
  verso altri siti, richieste verso altri host e incorporamento in siti
  esterni. Verificata su circa 48 schermate con i dati demo, senza violazioni.
- **`app.cspReportUri`**: indirizzo facoltativo a cui il browser spedisce una
  segnalazione per ogni violazione della policy, anche in `enforce`.

### Modificato

- **Ricezione fatture di acquisto: dichiarazioni allineate allo stato reale**.
  L'endpoint non è uno scheletro: ricezione, controllo del token, salvataggio
  del file, scelta dell'azienda dal committente e importazione come spesa sono
  realizzati, provati in locale con uno SdI simulato e ora coperti da test
  automatici (token sbagliato o assente, busta illeggibile, committente
  sconosciuto, doppia consegna, nome file con percorsi, decorrenza termini).
  Resta da provare con lo SdI vero, che richiede l'accreditamento SOGEI. Nelle
  impostazioni sono spariti i due campi per l'esito del committente
  (SdIRiceviNotifica), che nessuna parte del programma leggeva: serve solo per
  la PA e non è implementato.
- **Liste e ricalcolo dei totali più rapidi su PostgreSQL**: le tabelle di
  importi, righe, aliquote, pagamenti, ricorrenze e allegati hanno ora un
  indice sulla colonna che le lega al documento. Su MariaDB esistevano già
  (li crea il vincolo), su PostgreSQL no: ogni lista scandiva quelle tabelle
  per intero, e il costo cresceva con l'archivio.
- **Preventivi e pagamenti a pagine**: le due liste rispettano ora "Numero di
  elementi nelle liste" come fatture, spese e clienti, con i numeri di pagina
  in fondo. Prima caricavano l'intero archivio a ogni apertura. Il conteggio
  accanto al titolo e i totali del periodo riguardano sempre tutto l'elenco;
  la ricerca continua a cercare in tutto l'archivio, non solo nella pagina.
- **Meno query a ogni pagina**: gli anni del selettore in alto vengono letti
  una volta per pagina invece che a ogni controllo dell'anno scelto.

- **Una sola azione in evidenza nelle pagine di modifica**: in fattura e
  preventivo "Anteprima" diventa secondario e resta in evidenza solo "Salva";
  prima convivevano un pulsante blu e uno verde.
- **Pulsanti più grandi sui dispositivi touch**: con tablet e telefono i
  pulsanti compatti salgono a 44 px di altezza; con il mouse restano come
  prima.
- **Stati con lo stesso aspetto ovunque**: i badge "Numero provvisorio",
  "Predefinito", "Non impostata", gli esiti di invio email e dei log di
  pagamento, l'approvazione del preventivo nel portale cliente e lo stato
  dell'integrazione MCP usano ora il timbro di stato delle liste, con testo
  sopra la soglia di contrasto.
- **Bordo dei campi più marcato**: il contorno di campi e menu sul fondo grigio
  della pagina era a 3,01:1, appena sopra il minimo; ora è a 3,24:1.

### Sicurezza

- **La CSP non può più perdere gli script in linea per un nonce**: il
  framework, con il debug acceso, chiede un nonce a ogni richiesta, e un solo
  nonce nell'header fa ignorare `'unsafe-inline'` ai browser, cioè smettere di
  eseguire gli script di tutte le pagine. Il servizio CSP dell'app non emette
  più nonce.
- **Il secondo fattore non si può più provare all'infinito**: il tetto di 5
  codici sbagliati era nella sessione e si azzerava a ogni accesso con password
  riuscito, quindi chi conosceva la password poteva ripartire dal login e
  continuare a provare. Ora c'è anche un contatore per utente (10 codici
  sbagliati in 15 minuti, validi per codice dell'app e codici di recupero) che
  si azzera solo con un codice giusto o con il tempo. Conseguenza: chi ha la
  password può bloccare per un quarto d'ora il secondo fattore del titolare.
- **Cookie `Secure` con HTTPS forzato**: `app.forceGlobalSecureRequests`
  faceva il reindirizzamento ma lasciava il cookie di sessione senza
  l'attributo, e un browser lo avrebbe spedito anche su una richiesta in
  chiaro. Ora il cookie è `Secure` quando l'HTTPS è forzato.
- **La password dei documenti guest non è più reversibile**: era cifrata con
  `encrypt_secret()`, quindi un dump o un backup del database la restituiva in
  chiaro. Ora è un hash bcrypt, verificato con `password_verify()`; i valori
  vecchi vengono convertiti al primo sblocco riuscito, senza chiedere di nuovo
  la password al cliente. Nelle schede di fattura e preventivo il campo è
  write-only: la password salvata non è più visibile e lasciarlo vuoto non la
  cancella. L'integrazione MCP non restituisce più l'hash.
- **Il portale guest non accetta più tentativi illimitati**: cinque password
  sbagliate in quindici minuti per lo stesso documento e indirizzo bloccano il
  modulo con un messaggio generico. Il contatore sta nella cache, si azzera al
  primo sblocco riuscito ed è separato per fatture e preventivi.
- **La chiave dei cron è cifrata a riposo e non si vede più**: `cron_key` era
  salvata in chiaro in `ip_settings` e la pagina Impostazioni mostrava il
  ciphertext. Ora è cifrata come i token SdI, il campo è write-only (vuoto =
  non modificare) e la chiave si vede una sola volta, subito dopo averla
  generata.
- **Canale SDI in ingresso: limiti e niente sovrascritture**: body SOAP/MTOM
  fino a 20 MB, singolo XML fino a 10 MB, ZIP con al massimo 50 voci, 50 MB
  decompressi e rapporto di compressione 100:1; i limiti si controllano prima
  di decomprimere. Un `NomeFile` ripetuto non sovrascrive più la copia
  conservata: se il contenuto è identico si riusa, altrimenti si salva con un
  suffisso d'hash; la notifica SDICoop duplicata non riapplica l'esito né
  rimanda l'avviso. `FatturaXml::validate()` usa `LIBXML_NONET`. Il canale API
  di invio rifiuta endpoint non HTTPS, non segue redirect e non mette URL o
  credenziali nei log. La configurazione richiesta al webserver (mTLS,
  allowlist IP SOGEI, limiti) è ora documentata in `docs/sdicoop.md`.
- **Export CSV/XLS: neutralizzate le formule**: le celle che iniziano con `=`,
  `+`, `@`, TAB o CR (e con `-` quando non sono numeri) vengono prefissate con
  un TAB, così Excel le tratta come testo; gli importi negativi restano
  numeri e il giro esporta → reimporta resta coerente.
- **Endpoint pubblici: tetto alle richieste**: `/mcp`, i quattro indirizzi
  `cron/*`, `sdi-coop/*` e `sdi-ricezione/*` non hanno sessione e non avevano
  un limite, quindi i tentativi con token sbagliato si potevano ripetere a
  volontà. Ora c'è un contatore per indirizzo IP e per gruppo di endpoint
  (120 richieste al minuto per MCP, 30 per i cron, 300 per lo SdI, generoso
  perché i lotti arrivano ravvicinati); oltre il tetto la risposta è 429 con
  `Retry-After`, prima ancora del controllo del token, e senza rivelare il
  limite esatto. Il contatore sta nella cache, così sopravvive alla sessione.
- **La chiave dei cron non viaggia più solo nell'URL**: oltre al vecchio
  parametro nel percorso (mantenuto per i cron già installati) si accettano
  gli header `X-Cron-Key` e `Authorization: Bearer`, che le tracce del
  webserver non registrano come un indirizzo. Nessun messaggio di log
  riporta più la chiave.
- **La notifica SDICoop è legata all'azienda giusta**: l'esito veniva cercato
  solo per nome del file, quindi un nome uguale poteva aggiornare la
  trasmissione di un'altra azienda. Ora l'azienda si ricava dalla partita IVA
  nel nome (`IT<partita IVA>_<progressivo>.xml`) e, se restano più
  corrispondenze o nessuna, la notifica viene ignorata e registrata nel log
  invece di scrivere l'esito sulla fattura sbagliata.
- **Import e allegati: tipo e dimensione controllati davvero**: ogni punto di
  ingresso si fidava dell'estensione dichiarata dal browser, quindi un PDF
  rinominato `.csv` passava e un file enorme veniva letto in memoria. Ora un
  unico controllo (`UploadGuard`) verifica il tipo reale con `finfo`, applica
  i limiti (5 MB per i CSV, 10 MB per XML, PDF e allegati) e vale per fatture,
  estratti conto, clienti, fornitori, spese, F24 e l'importazione delle
  fatture emesse. `StatementImporter` ha un tetto di 10 MB anche quando è
  chiamato da codice futuro. La chiave negli indirizzi degli allegati deve
  essere di 32 caratteri esadecimali e corrispondere a un documento
  dell'azienda attiva.
- **La chiave MCP non si vede più in pagina**: la schermata Integrazione MCP
  mostrava il ciphertext salvato. Ora il campo parte vuoto, spiega che la
  chiave non è più visibile e la mostra in chiaro una sola volta, subito dopo
  la generazione, con un pulsante per copiarla. Come per la chiave dei cron,
  ricaricare la pagina non la espone di nuovo.
- **Firma digitale delle fatture ricevute**: i `.p7m` venivano estratti senza
  controllare la firma. Ora la busta CMS viene verificata con i certificati
  che contiene (integrità di digest e firma): una busta manomessa viene
  rifiutata, una con firmatario scaduto viene importata ma segnalata, una che
  OpenSSL non riesce a interpretare — le buste SOGEI a lunghezza indefinita —
  viene accettata con un avviso nel risultato e nel log. Attendibilità della
  CA e revoca restano fuori: quelle le coprono mTLS e accreditamento SOGEI.
- **Gli errori interni non escono più verso l'esterno**: `/mcp` e il backup
  cron restituivano il messaggio dell'eccezione, con possibili nomi di tabelle,
  `SQLSTATE` e percorsi. Ora il client riceve un messaggio generico (per MCP
  con un identificativo di correlazione) e il dettaglio resta nel log e
  nell'email all'amministratore.
- **Dati senza azienda: diagnosi e riassegnazione**: le righe per-azienda con
  `company_id` NULL erano visibili a tutte le aziende. Arrivano un comando
  `php spark companies:orphans` (sola diagnosi; `--fix` riassegna all'azienda
  predefinita), un controllo "Dati senza azienda" in Stato del sistema e una
  migrazione idempotente che copre anche le tabelle nate dopo il primo
  backfill (`ip_suppliers`, `ip_imports`, `ip_costing_accounts`,
  `ip_costing_budgets`). Con il conteggio a zero l'eccezione `company_id IS
  NULL` è stata tolta dalle query (vedi "Perimetro azienda senza eccezioni"):
  una riga che restasse senza azienda non comparirebbe più in nessuna lista, e
  il controllo in Stato del sistema la segnala. Guida in
  `docs/dati-senza-azienda.md`.
- **Perimetro azienda senza eccezioni**: `company_scope_sql()`,
  `scope_builder_to_company()`, `scopeToCompany()`, la ricerca globale, i
  report e i punti che ripetevano la condizione filtrano ora solo per
  `company_id = N`. Restano condivisi, di proposito, gli anni e gli scaglioni
  fiscali con `company_id NULL`, che `FiscalYearModel::scopeEffective()` e
  `FiscalBracketModel::ofCompany()` leggono come modello comune. Effetto:
  dopo il backfill (0 orfani) nessun dato reale sparisce, e un futuro errore
  di scrittura senza azienda diventa visibile invece di finire nei totali di
  tutte le aziende.
- **La coda Redis non deserializza classi arbitrarie**: `RedisQueue::pop()`
  accetta solo `SendEmailJob` e `GenerateFatturaJob`. Un Redis compromesso non
  può più far istanziare al worker classi qualsiasi.
- **Endpoint SDICoop solo in HTTPS**: `sdi_coop_endpoint` viene validato come
  l'endpoint API del trasmittente (schema `https`, URL con host) e curl è
  limitato a HTTPS. Prima un indirizzo `http://` avrebbe spedito XML e
  credenziali in chiaro.
- **Sessione: il vecchio ID muore al ricambio**: con
  `regenerateDestroy = false` l'identificativo precedente restava valido fino
  alla scadenza (due ore) dopo login o secondo fattore. Ora viene distrutto.
- **Reset password con un tetto**: cinque richieste per indirizzo e email in
  un'ora. Prima si poteva far arrivare email a ripetizione a una casella e
  usare la pagina per capire quali indirizzi sono registrati.
- **I tag delle email non portano HTML nel messaggio**: `{{tag}}` viene
  escapato (nome cliente, ragione sociale e altri dati sono testo), mentre
  `{{{tag}}}` resta la sintassi esplicita per inserire markup. Prima un nome
  contenente `<a href=…>` costruiva contenuto attivo nell'email.
- **Permessi più stretti per allegati e log**: la cartella degli allegati
  nasce `0755` (era `0777`) e i file di log `0640` (erano `0644`): contengono
  dati di documenti e clienti.
- **Uscita dalla sessione in POST**: il link "esci" della barra superiore è
  ora un form con token CSRF. Una GET la poteva far partire anche un link di
  terzi o un prefetch, senza un clic vero.
- **Eliminare un'azienda non lascia più dati appesi**: verso `ip_companies`
  non c'è chiave esterna, quindi cancellare la sola riga lasciava clienti,
  fatture e serie con un `company_id` inesistente, invisibili a tutti. Ora
  l'eliminazione viene rifiutata se l'azienda ha righe collegate e propone di
  disattivarla; il controllo usa lo stesso elenco di tabelle di
  `companies:orphans`.
- **Archivio fatture per azienda**: l'elenco e il download in
  `invoices/archive` accettano solo i PDF il cui nome termina con il numero di
  una fattura dell'azienda attiva. La cartella è comune e i nomi non
  contengono l'azienda: prima si poteva scaricare il PDF di un altro soggetto
  giuridico.
- **Esportare le fatture non le segna più come inviate**: `generate_pdf` è una
  GET e con `mark_invoices_sent_pdf` attivo numerava e marcava la fattura come
  inviata; l'export ZIP, che genera i PDF in blocco, le spediva tutte senza
  che nessuno lo chiedesse. La marcatura ora ha un POST esplicito ("Segna come
  inviata" nella scheda del documento) per fatture e preventivi.

### Corretto

- **Gli avvisi di importazione non sparivano più nel nulla**: i messaggi di
  tipo avviso (per esempio le righe saltate durante un import) non avevano un
  toast e non venivano mostrati da nessuna parte. Ora compaiono come gli altri,
  con il contenuto escapato.

- **I toast non eseguono più HTML proveniente dai dati importati**: il
  messaggio veniva stampato senza escaping, quindi un file XML o CSV
  artigianale poteva eseguire JavaScript nella sessione dell'amministratore
  che lo importava (nome del file, P.IVA del committente, errori di
  validazione). Ora ogni messaggio viene escapato e solo i fine riga diventano
  a capo; i messaggi multi-riga delle impostazioni restano su righe separate.
- **La "sola lettura" delle fatture non bloccava niente**: il flag veniva
  scritto (dall'importazione, dall'impostazione "Imposta in sola lettura") ma
  nessuna pagina lo leggeva, quindi una fattura "bloccata" si poteva
  modificare, svuotare delle righe, intestare a un altro cliente o far
  riscrivere dall'integrazione MCP. Ora lo rispettano la modifica, il
  salvataggio, righe, imposte, riordino, cambio cliente, eliminazione (anche
  di gruppo) e l'MCP. Restano possibili pagamenti e note di credito.
  **Effetto sui tuoi dati**: le fatture importate da un altro gestionale
  sono segnate in sola lettura e ora lo sono davvero; per correggerne una c'è
  il pulsante **Sblocca** nella scheda.
- **Una fattura trasmessa allo SdI ora si blocca**: l'invio (canali PEC, API,
  SDICoop) e ogni esito che dice che lo SdI la ha (consegna, mancata consegna,
  notifica, decorrenza termini) la mettono in sola lettura; lo scarto la
  sblocca per correggerla e rinviarla. Con il canale manuale si blocca quando
  registri l'esito. Prima si poteva cambiare una fattura già inviata senza
  accorgersi che l'app e lo SdI non coincidevano più. "Sblocca" non è
  consentito se lo SdI la ha per buona: si emette una nota di credito.
- **L'opzione "Bozza" dell'impostazione di sola lettura bloccava le bozze**
  appena ricalcolate: ora il blocco per stato parte dalla prima emissione.
- **Categoria spesa predefinita della ricezione SdI mai applicata**: il campo
  in Impostazioni > Fattura elettronica > Ricezione si salvava ma nessuno lo
  leggeva, quindi le fatture che arrivano dallo SdI entravano sempre senza
  categoria, proprio quello che il testo sotto il campo diceva di evitare. Ora
  si applica; una categoria cancellata nel frattempo vale "nessuna" e non
  blocca l'importazione.
- **Estratti conto CAMT.053 letti come vuoti**: un file nella forma più comune,
  con `<Document xmlns="urn:iso:...">` senza prefissi, veniva importato con zero
  movimenti e nessun errore, perché il lettore toglieva i prefissi ma non il
  namespace predefinito. Gli estratti con prefisso (`ns2:`) funzionavano.
- **Giorni di ritardo sbagliati su MariaDB**: i giorni trascorsi dalla scadenza
  erano calcolati sottraendo le date come numeri, quindi a cavallo di un cambio
  di mese risultavano gonfiati (dal 28 gennaio al 3 febbraio: 75 invece di 6).
  Il report di anzianità dei crediti metteva le fatture nella fascia sbagliata.
  "Scaduta sì/no" era già corretto; su PostgreSQL il difetto non c'era.
- **Automazioni con più aziende**: nel giro delle fatture ricorrenti le aziende
  dopo la prima usavano le impostazioni della prima (per esempio la serie di
  numerazione), perché l'azienda attiva restava in memoria dall'inizio del
  giro.
- **Testi di avviso poco leggibili**: l'avviso arancione nella pagina del
  secondo fattore e la spunta verde negli elenchi di importazione ed
  esportazione usano ora la tonalità scura prevista per il testo, sopra la
  soglia di contrasto 4,5:1 (prima 2,1:1 e 4,3:1).
- Il badge "Attivo" del secondo fattore nella scheda utente ha lo stesso
  aspetto degli altri stati.

## [v0.9.1] — 2026-11-12

### Corretto

- **Il secondo fattore non rifiuta più codici giusti per pochi secondi di
  scarto**: la verifica accetta due minuti di differenza fra l'orologio del
  server e quello del dispositivo, invece di un minuto. Con una deriva di 30-60
  secondi alcuni tentativi fallivano senza motivo e bisognava aspettare il
  codice successivo. Se lo scarto è più ampio, il messaggio dice di quanto e
  invita ad attivare data e ora automatiche.
- **Un codice già usato non conta più come tentativo sbagliato**: chi conferma
  il secondo fattore e prova subito ad accedere non consuma i cinque tentativi
  e riceve un messaggio che spiega di attendere il codice nuovo. La conferma
  del setup non segna più il codice come "già consumato".

## [v0.9.0] — 2026-11-12

### Aggiunto

- **Prova in locale con dati demo**: guida e script per macOS, Linux e Windows
  che creano un database separato (`invoiceplane_demo`), caricano dati
  inventati e avviano l'applicazione su localhost. Non serve Redis: per la
  prova cache e sessioni usano file. Non tocca il database di lavoro.

### Modificato

- **Email con alternativa testuale**: oltre alla parte HTML parte anche la
  versione `text/plain`, così i client che non mostrano HTML leggono il
  messaggio invece del solo avviso. Il pixel di tracciamento resta nella parte
  HTML: la versione testuale non viene conteggiata.

## [v0.8.0] — 2026-11-12

### Aggiunto

- **Indicatore delle email nelle liste**: fatture e preventivi mostrano sotto
  il numero l'esito dell'ultimo invio — "Aperta" con la data della prima
  apertura, oppure "Non aperta" — così non serve aprire ogni documento per
  sapere quali email sono state lette. Il dettaglio nel tooltip riporta
  destinatario e numero di aperture; i documenti mai inviati non hanno nota.

## [v0.7.1] — 2026-11-12

### Aggiunto

- **Pulizia del tracciamento email**: il cron settimanale elimina le righe più
  vecchie di un anno e quelle di fatture o preventivi eliminati. Prima la
  tabella cresceva a ogni invio e non calava mai, e i documenti cancellati
  lasciavano righe che nessuna pagina poteva più mostrare.

### Modificato

- **Privacy del tracciamento**: l'indirizzo IP viene salvato in forma anonima
  (rete, non singolo host) e lo user agent non viene più memorizzato. Erano
  dati personali che nessuna schermata mostrava.
- **"Prima apertura il …"** invece di "Aperta il …": il pixel dice quando è
  stata rilevata la prima richiesta dell'immagine, non quando la persona ha
  letto il messaggio.

## [v0.7] — 2026-11-12

### Aggiunto

- **Tracciamento delle aperture email** per fatture e preventivi: le email
  portano un pixel invisibile e la pagina del documento mostra gli invii con
  data, destinatario e apertura. Il conteggio è indicativo, perché chi blocca
  le immagini non carica il pixel e alcuni client le scaricano in anticipo;
  la nota è scritta accanto all'elenco. Si spegne da **Email e mittenti**. Se
  il tracciamento non è raggiungibile l'email parte lo stesso, e un invio
  fallito non lascia righe nella pagina del documento.

### Modificato

- **Le email partono in HTML**: i a capo del testo semplice non si perdono e i
  caratteri speciali (`&`, `<`) non vengono interpretati come markup. Prima il
  corpo era inviato così com'era, con i `<br>` del testo semplice visibili in
  alcuni client.

## [v0.6] — 2026-11-12

### Aggiunto

- **Selezione multipla dei mesi** spiegata sotto la barra del periodo in
  fatture, preventivi e spese: un clic sceglie un mese, Shift+clic estende
  l'intervallo, Ctrl/⌘+clic aggiunge o toglie un mese. La funzione c'era già,
  ma senza istruzioni restava invisibile. La riga compare solo con JavaScript
  attivo, perché senza script i mesi sono link singoli.

### Modificato

- **Stato del sistema** separa i controlli che richiedono un intervento da
  quelli regolari: i primi stanno in cima con il comando suggerito in evidenza,
  gli altri in un gruppo a parte. Prima dieci righe dello stesso peso chiedevano
  la stessa attenzione e un guasto si perdeva tra i "regolare".

### Corretto

- **Polling SdI**: quando la casella IMAP non è configurata il job si ferma
  senza scrivere un errore nel log. Prima `cron/sdi_poll` registrava un ERROR a
  ogni giro (ogni 15 minuti) per l'estensione `php-imap` mancante, anche se il
  canale SdI non usava la PEC.
- **Migrazione fornitori**: `BackfillSuppliers` inserisce `true` nella colonna
  `supplier_active`. Su PostgreSQL l'inserimento di `1` in una colonna boolean
  faceva fallire le migrazioni di un database nuovo.
- **Log del download del backup**: riporta il nome del dump scaricato. Il
  segnaposto `{file}` è riservato dal logger di CodeIgniter e veniva sostituito
  con il file del controller (`APPPATH/Controllers/SystemStatus.php`).

### Sicurezza

- **Cron key fuori dal repository**: `tools/cron-runner.sh` legge `BASE_URL` e
  `CRON_KEY` da `writable/cron-runner.conf`, che non è versionato; i file
  tracciati restano con i segnaposto. La chiave non finisce più in un commit.

## [v0.5] — 2026-11-12

### Aggiunto

- **Invia fattura** e **Invia preventivo** per email dalla pagina del documento
  e dall'elenco: apre la schermata con template, mittente, destinatari e PDF
  allegabile. Il Mailer c'era già, ma ci si arrivava solo dallo scadenzario e
  dal sollecito, quindi dalla fattura sembrava che la funzione non esistesse.

## [v0.4] — 2026-11-12

### Aggiunto

- **Gestione > Stato del sistema**: il controllo "Backup del database" offre
  **Scarica l'ultimo backup**, per portare la copia fuori dal server. Il file
  è sempre l'ultimo dump valido (niente percorsi nell'URL), il pulsante compare
  solo se esiste e il download resta riservato agli amministratori.
- Un backup fallito manda una **email** alla casella di sistema (o al primo
  amministratore): prima restava solo nel log e in un HTTP 500. Il freno è di
  dodici ore, azzerato dal primo backup riuscito.
- **Test nel browser** con Playwright (login, tema chiaro/scuro persistente,
  ricerca nelle liste, Ctrl+K) e job dedicato in CI.
- **Misura della copertura** in CI, con soglia minima sotto il valore attuale
  per intercettare un crollo senza bloccare i refactoring.
- `backup.pgDumpPath` e `backup.mysqldumpPath` sono nel `env` di esempio, dove
  chi installa li cerca, oltre che nella guida.

### Modificato

- **Gestione > Stato del sistema**: riepilogo in testa con esito complessivo e
  conteggi per stato; i controlli sono una lista con icona, etichetta,
  dettaglio e suggerimento a tutta larghezza, invece di una tabella a tre
  colonne. Guasti e avvisi salgono in cima; in testa ci sono l'orario del
  rilevamento e il pulsante "Aggiorna".

### Corretto

- Il dettaglio delle migrazioni diceva "1 migrazioni da applicare": ora dice
  "1 migrazione".
- **Errori nel log** leggeva solo gli ultimi 200 KB del file: in una giornata
  piena un errore scritto la mattina restava invisibile e la pagina diceva
  "nessun errore". Ora scorre tutto il file una riga per volta e indica l'ora
  dell'ultimo errore; un log non leggibile è un avviso, non un "tutto ok".

### Sicurezza

- I dump nascono con permessi **0600** invece di 0644: contengono dati
  personali e fiscali e non devono essere leggibili da ogni utente locale.
- Un test verifica che `custom.min.css` corrisponda alla minificazione fresca di
  `custom.css`: in produzione si serve il compilato, e senza questa guardia una
  modifica al foglio poteva non arrivare mai alla pagina.

## [v0.3] — 2026-11-12

### Aggiunto

- `php spark backup:verify`: prova che l'ultimo dump si ripristini davvero.
  Lo carica in un database temporaneo `<database>_verify_<timestamp>`,
  confronta i conteggi delle tabelle principali e il totale fatturato, poi
  elimina la copia; l'esito finisce in `writable/cron/backup_verify.json`.
  Serve un utente con permesso di creazione database (`CREATEDB` su
  PostgreSQL, `CREATE` su MySQL/MariaDB).
- Quattro controlli nuovi in **Gestione > Stato del sistema**: verifica del
  ripristino (con avviso se l'ultimo dump non è stato provato; un permesso di
  creazione database mancante è un avviso, non un guasto), ambiente
  dell'applicazione (`CI_ENVIRONMENT`, per accorgersi di un'installazione con
  dati veri lasciata in sviluppo), spazio libero sul disco, errori nel log di
  oggi.

### Modificato

- `tools/cron-runner.sh` esegue `backup:verify` una volta a settimana dopo il
  backup, con il binario PHP configurabile in `PHP_BIN` (in crontab il PATH è
  ridotto).

### Corretto

- Con utente del database vuoto (connessione come utente di sistema) i comandi
  di dump passavano `-U ''`; la verifica del ripristino perdeva anche il nome
  del database da creare. Ora l'opzione viene omessa quando l'utente non è
  configurato.

## [v0.2] — 2026-11-11

### Aggiunto

- **Gestione > Stato del sistema**: pagina in sola lettura con i controlli che
  possono guastarsi in silenzio — versione di PHP, cartelle scrivibili,
  connessione al database, migrazioni da applicare, età dell'ultimo backup,
  ultima esecuzione delle automazioni. Un backup assente o vecchio, o un
  cron-runner fermo, ora si vedono senza aprire i log del server.
- Il backup automatico funziona anche su MySQL/MariaDB: l'endpoint sceglie
  `pg_dump` o `mysqldump` dal motore configurato (`backup_*.dump` e
  `backup_*.sql`), con rotazione separata per formato. Prima lanciava sempre
  `pg_dump`, quindi su un'installazione MariaDB falliva parlando di PostgreSQL.
  Il binario di `mysqldump` si può indicare in `backup.mysqldumpPath`.
- Test sul comando di dump (argomenti, password fuori dalla riga di comando,
  quotatura dei nomi), sulla rotazione e sui controlli di stato.

### Modificato

- `tools/cron-runner.sh` scrive log e stato dei job in `writable/cron` invece
  che in `~/.invoiceplane-cron` (con ripiego sulla home se la cartella non è
  scrivibile): è il posto da cui la pagina "Stato del sistema" legge se le
  automazioni girano. Un log fuori dall'applicazione non lo guarda nessuno.

## [v0.1.1] — 2026-11-11

### Aggiunto

- Test d'integrazione sugli incassi (eliminazione, modifica dell'importo,
  importo oltre il saldo, fattura inesistente), sulle spese (totale derivato,
  tendine vuote, fornitore digitato a mano, modifica, fornitore mancante) e
  sulla conversione preventivo → fattura (righe, sconto di riga, data e
  collegamento fra i documenti).
- Il fornitore della fixture di test ora ha un'azienda: senza, i test che lo
  cercano nell'azienda attiva lo saltavano.
- Test sul `pg_dump` da usare: versione letta dal server, scelta del primo
  binario abbastanza recente e ripiego sul più nuovo disponibile.
- Analisi statica con PHPStan (livello 3) e `composer audit` in CI, più il
  comando `composer analyse` per eseguirla in locale.
- Guida `docs/installazione-e-aggiornamento.md`: aggiornamento, backup,
  ripristino verificato e checklist da passare sull'ambiente reale.

### Corretto

- `GenerateFatturaJob` chiamava `FatturaXml::generate()`, che non esiste: il
  job in coda sarebbe fallito a ogni esecuzione. Ora usa `FatturaPaXmlService`.
- `ClientModel::delete()` e `InvoiceModel::delete()` non restituivano l'esito
  della cancellazione, quindi un errore del database passava per riuscita.
- La lingua italiana aveva due chiavi `new`: la seconda sovrascriveva la
  prima in silenzio.
- `ProjectModel::getSummary()` usava `get()->getRowArray()` su un metodo del
  model che PHPStan non risolve; ora usa `first()`.
- Documentazione di `set_node()`, `_set_anagr()`, `_to_xml()`, `Cryptor` e
  `Management::csv()` allineata ai parametri e ai tipi reali; `FatturaPA`
  converte esplicitamente a float l'aliquota letta dalla chiave.
- `tools/cron-runner.sh` chiamava `/cron/remind_overdue/`, rotta che non
  esiste: ogni giorno il job finiva in 404 e nel log sembrava un guasto. I
  solleciti si inviano a mano dalla scheda della fattura e la riga è stata
  tolta.
- Il backup automatico non produceva nessun file quando il `pg_dump` nel PATH
  era di versione inferiore al server (16 contro 17.11): ora l'endpoint sceglie
  il binario adatto fra i percorsi installati, e `backup.pgDumpPath` resta la
  scelta esplicita.
- Un backup fallito rispondeva `200` con il messaggio d'errore nel corpo, e il
  cron-runner lo registrava come riuscito: ora risponde `500`, viene annotato
  `FALLITO` e riprovato al giro successivo.

## [v0.1] — 2026-11-11

Prima versione pubblica. Comprende fatture e note di credito con fatturazione
elettronica (XML FatturaPA, PDF, invio allo SdI), preventivi, DDT, incassi,
spese, ritenute, F24, RiBa, bilancino e piano dei conti, gestione multi-azienda,
portale pubblico per i documenti e API per l'automazione.

### Aggiunto

- Test d'integrazione sulle scritture di fatture e preventivi: totali con più
  righe e aliquote diverse, sconti di riga e di documento, modifica e rimozione
  delle righe, duplicazione, eliminazione, incasso parziale, creazione di un
  preventivo con testata e righe. Girano in transazione con rollback e usano il
  token CSRF della pagina del form.
- Job di CI su MariaDB accanto a quello su PostgreSQL, così i rami del codice
  che dipendono dal motore vengono eseguiti almeno una volta a ogni push.
- Fixture `tests/fixtures/ci_seed_mysql.sql`, con gli stessi dati della versione
  PostgreSQL.
- `CHANGELOG.md`, `SECURITY.md` e copertina del progetto nel README.

### Corretto

- La creazione di una fattura senza cliente (o senza data e gruppo di
  numerazione) finiva su `/invoices/view/0` senza spiegazioni: le regole di
  validazione non venivano caricate e, anche caricandole, i campi assenti dal
  POST non venivano controllati. Ora il form si riapre con il motivo.
- Stesso difetto nella creazione di un preventivo senza cliente, che in più
  arrivava a calcolare gli importi di un id inesistente.
- Le migrazioni non si applicavano a un database MySQL/MariaDB vuoto: un
  `DROP INDEX` su un indice mai creato, `CREATE INDEX IF NOT EXISTS` (che MySQL
  non accetta), `UPDATE ... FROM` e cast `::tipo` solo PostgreSQL.
- I conteggi delle ricorrenti (`NOW()::date`) e il progressivo SdI
  (`(setting_value::int + 1)::text`) usavano sintassi PostgreSQL e su MySQL
  fallivano a runtime.

### Rimosso

- Script di verifica una tantum dalla radice (`smoke_test.php`, `test_db.php`),
  il comando temporaneo `audit:check` e la cartella `pg-compat/`, sostituiti
  dai test automatici. `tag_check.php` resta come strumento di sviluppo in
  `tools/`.

[v0.3]: https://github.com/iacos93/invoiceplus/releases/tag/v0.3
[v0.2]: https://github.com/iacos93/invoiceplus/releases/tag/v0.2
[v0.1]: https://github.com/iacos93/invoiceplus/releases/tag/v0.1
