# jpz_giftcard

Modulo PrestaShop (8.1+/9) per Al Principe Calzature: **buoni regalo venduti online**.

## Come funziona

1. Il cliente compra un prodotto virtuale "Buono regalo" (tagli predefiniti 25, 50, 100, 150 €), in un ordine **senza altri prodotti**.
2. Quando l'ordine passa a uno stato **pagato** (pagamento con carta subito, bonifico quando lo segni come pagato), il modulo crea per ogni buono una **regola carrello** con:
   - codice casuale `AP-XXXX-XXXX-XXXX` (31 caratteri non ambigui, circa 2^59 combinazioni);
   - valore pari al taglio, IVA inclusa;
   - validità di 12 mesi (impostabile);
   - **uso parziale**: se il cliente spende meno del saldo, PrestaShop crea una nuova regola con il residuo e codice `AP-...-2`, `-3` e così via;
   - nessun cliente associato: chi ha il codice lo usa (il buono è da regalare).
3. Il cliente riceve un'email (IT, EN, DE) con il codice, il **PDF** del buono in allegato e il link alla pagina **"Personalizza e stampa"**, dove può scrivere il nome di chi lo riceve, il proprio nome e un messaggio, e scaricare il PDF aggiornato. Il link è protetto da un token casuale a 256 bit e non viene indicizzato.
4. Nella pagina dell'ordine (cliente e back office) compaiono i buoni con il saldo residuo.

## Regole di sicurezza

- **Nessuno sconto sui buoni**: su un carrello che contiene un buono non vale nessuna regola carrello (codici sconto, altri buoni regalo, promozioni automatiche, spedizione gratuita). Hook `actionValidateCartRule`.
- **Buono in un ordine a parte**: con buoni e altri prodotti nello stesso carrello il checkout rimanda al carrello con un avviso. Così il taglio del buono non fa scattare la spedizione gratuita né le soglie delle promozioni.
- **Controllo dell'importo**: se il prezzo pagato per il buono è inferiore al taglio (prezzo cambiato a mano, regola di catalogo, ordine con sconti), il buono viene creato **bloccato** ("Da verificare") e non viene inviato. Lo sblocchi dal back office dopo aver controllato.
- **Annullo e rimborso**: se l'ordine passa ad "Annullato" o "Rimborsato" il buono, se non è mai stato usato, viene disattivato. Se è già stato usato resta attivo e nel registro (Parametri avanzati > Log) compare un avviso da controllare a mano.
- **Niente doppioni**: una chiave unica per riga d'ordine impedisce di emettere due volte lo stesso buono, anche se lo stato "pagato" arriva più volte.
- La disinstallazione **non cancella** le tabelle né le regole carrello: i buoni venduti restano validi.

## IVA

Il modulo gestisce entrambe le impostazioni. La scelta spetta al commercialista (configurazione del modulo, "IVA alla vendita del buono"):

- **Nessuna** (predefinito): buono **multiuso** (art. 6-quater DPR 633/72). La vendita del buono è fuori campo IVA e l'IVA si paga quando il buono viene speso. Attenzione: PrestaShop registra il buono speso come **sconto**, quindi un ordine pagato con il buono mostra un incasso più basso. Per il gestionale e la contabilità l'importo pagato con un codice `AP-` va trattato come **incasso**, non come sconto. La pagina dell'ordine nel back office lo segnala.
- **Regola IVA della merce (es. 22%)**: buono **monouso**. L'IVA si paga alla vendita del buono. Quando il buono viene speso PrestaShop lo tratta come uno sconto e non ricalcola l'IVA, che è il comportamento corretto per il monouso.

Il valore del buono è sempre quello pieno, IVA inclusa. Cambiando l'impostazione il modulo ricalcola il prezzo senza IVA dei prodotti; i buoni già emessi non cambiano.

## Installazione

1. Installa lo zip da Moduli > Gestione moduli > Carica un modulo.
2. Apri la configurazione del modulo e premi **Crea prodotti**: nascono la categoria "Buoni regalo" e un prodotto virtuale per taglio, **disattivati**, con testi IT/EN/DE e immagine.
3. Controlla i prodotti, scegli l'IVA e premi **Pubblica sul sito**.
4. Se usi `jpz_productfeed`, aggiungi la categoria "Buoni regalo" alle categorie escluse dal feed.

## Back office

Configurazione del modulo:

- elenco dei buoni emessi con valore, saldo, scadenza e stato, con ricerca per codice, ordine, email, cognome o destinatario;
- dettaglio del buono: utilizzi (ordine e importo), catena delle regole carrello, PDF, rinvio dell'email, sblocco, annullo;
- prodotti buono (con avviso se il prezzo non corrisponde al taglio), pubblicazione;
- impostazioni: validità in mesi, IVA.

Nella pagina dell'ordine, colonna di destra: i buoni emessi con quell'ordine e i buoni usati per pagarlo.

## Collegamento futuro con il gestionale

Il modulo non comunica con il gestionale, ma è pronto per farlo:

- hook `actionJpzGiftCardIssued` (`gift_card`, `order`) a ogni buono emesso;
- hook `actionJpzGiftCardRedeemed` (`gift_card`, `amount`, `order`) a ogni utilizzo;
- campi `external_ref` e `date_external_sync` sulla tabella `jpz_giftcard`, per salvare l'id del buono nel gestionale;
- tabella `jpz_giftcard_usage` con gli utilizzi per ordine.

Un modulo o un comando di sincronizzazione può ascoltare questi hook e creare o scalare il buono nel gestionale via API.

## Limiti della versione 1.0

- Il buono si usa solo online: il codice non è riconosciuto nei negozi finché non c'è il collegamento con il gestionale.
- Niente invio diretto al destinatario: l'email va a chi compra, che inoltra il PDF o il link.
- I tagli sono fissi (un prodotto per taglio), senza importo libero.
- Il buono non copre le spese di spedizione (come tutte le regole carrello di PrestaShop con importo fisso). In Italia sopra i 100 € la spedizione è comunque gratuita.

## Struttura

```
jpz_giftcard.php                hook e back office
classes/GiftCard.php            ObjectModel del buono
classes/GiftCardRepository.php  tabelle, saldo, utilizzi, ricerca
classes/GiftCardIssuer.php      emissione, annullo, sblocco, utilizzi
classes/GiftCardCatalog.php     categoria e prodotti virtuali
classes/GiftCardMailer.php      email con PDF
classes/GiftCardPdf.php         PDF A5 (TCPDF)
classes/GiftCardTexts.php       testi per il cliente nella lingua dell'ordine
classes/GiftCardSettings.php    impostazioni
controllers/front/card.php      pagina "Personalizza e stampa"
mails/{it,en,de}/               email
translations/{it-IT,de-DE}/     traduzioni dei testi del negozio (sorgente inglese)
```
