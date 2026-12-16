# Collegare il modulo di iscrizione al foglio Google

Serve l'account Google **dell'associazione**: il foglio e gli allegati saranno suoi e le email partiranno da lì.

## 1. Foglio e script
1. Crea un foglio Google vuoto, per esempio "Iscrizioni Symphony Factory". Non condividerlo con link pubblico: contiene dati personali.
2. Apri **Estensioni > Apps Script**, cancella quello che c'è e incolla tutto `Codice.gs`. Salva.
3. In alto scegli la funzione `configura` e premi **Esegui**. Autorizza l'accesso quando lo chiede.
4. Lo script crea in Drive la cartella "Iscrizioni Symphony Factory - allegati". Non condividerla con link pubblico: contiene ricevute e documenti di identità.
5. Nel registro di esecuzione compare la **CHIAVE**: copiala. È come una password.

## 2. Pubblicare lo script
1. **Esegui il deployment > Nuovo deployment**, tipo **App web**.
2. Esegui come: **Me**. Chi può accedere: **Chiunque** (senza la chiave lo script non fa nulla).
3. Copia l'**URL dell'app web**, che finisce con `/exec`.

Se in futuro modifichi lo script: **Gestisci deployment > Modifica > Nuova versione**. Così l'URL resta lo stesso.

## 3. File su Hostinger
Nel File Manager crea `sf-config.php` nella cartella **sopra** `public_html` (non dentro):

```php
<?php
return [
    'google_url' => 'https://script.google.com/macros/s/…/exec',
    'google_chiave' => 'LA CHIAVE',
];
```

Questo file non va mai messo su GitHub: il repository è pubblico. Serve PHP 8.1 o superiore.

## 4. Prova
Compila il modulo su `/iscrizione/` con i tuoi dati: deve comparire una riga nel foglio e arrivare l'email con la tessera. Poi cancella la riga e i due file in Drive.

## Da sapere
- Ogni iscrizione nasce **Approvata**. Se una non va bene (per esempio manca il pagamento) metti **Annullata** nella colonna Stato: quella persona non potrà reinviare il modulo nello stesso anno. Cambiare lo stato non invia email.
- Non rinominare il foglio "Iscrizioni", non spostare e non rinominare le colonne. Se ne servono altre, aggiungile in fondo.
- Un account Gmail gratuito può inviare circa 100 email al giorno con questo metodo. Oltre, la domanda viene registrata lo stesso e la tessera si scarica dalla pagina, ma l'email non parte (colonna "Tessera inviata": no).
