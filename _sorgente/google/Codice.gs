/**
 * Symphony Factory APS: registro delle domande di iscrizione.
 * Va incollato in Estensioni > Apps Script del foglio Google. Istruzioni in ISTRUZIONI.md.
 * Riceve i dati dal sito (sito/iscrizione/invia.php), salva gli allegati in una cartella privata di Drive,
 * aggiunge la riga e spedisce la tessera.
 */
const FOGLIO = 'Iscrizioni';
const CARTELLA = 'Iscrizioni Symphony Factory - allegati';
const FUSO = 'Europe/Rome';
const COLONNE = [
  'Codice', 'Data domanda', 'Stato', 'Anno', 'Cognome', 'Nome', 'Email', 'Data di nascita', 'Luogo di nascita',
  'Indirizzo', 'CAP', 'Comune', 'Provincia', 'Codice fiscale', 'Minorenne', 'Genitore o tutore', 'Email genitore',
  'Foto e video', 'Dichiarazioni accettate', 'Prova pagamento', 'Carta di identità', 'Tessera inviata',
];
const STATI = ['Approvata', 'Annullata']; // la prima è quella assegnata all'invio

/** Da eseguire una volta a mano: prepara il foglio, crea la chiave e la scrive nel registro di esecuzione. */
function configura() {
  foglio_();
  cartella_();
  const p = PropertiesService.getScriptProperties();
  if (!p.getProperty('CHIAVE')) p.setProperty('CHIAVE', (Utilities.getUuid() + Utilities.getUuid()).replace(/-/g, ''));
  Logger.log('Email disponibili oggi: ' + MailApp.getRemainingDailyQuota());
  Logger.log('CHIAVE da copiare in sf-config.php: ' + p.getProperty('CHIAVE'));
}

function doPost(e) {
  let esito;
  try {
    const r = JSON.parse(e.postData.contents);
    const chiave = PropertiesService.getScriptProperties().getProperty('CHIAVE');
    if (!chiave || r.chiave !== chiave) esito = { ok: false, errore: 'chiave' };
    else if (r.azione === 'registra') esito = registra_(r.dati, r.allegati);
    else if (r.azione === 'email') esito = email_(r);
    else esito = { ok: false, errore: 'azione' };
  } catch (err) {
    console.error(err);
    esito = { ok: false, errore: 'interno' };
  }
  return ContentService.createTextOutput(JSON.stringify(esito)).setMimeType(ContentService.MimeType.JSON);
}

function registra_(d, allegati) {
  // i file si salvano prima del blocco, perché è la parte lenta; se la domanda non passa vanno nel cestino
  const file = {};
  let registrata = false;
  const lock = LockService.getScriptLock();
  try {
    ['pagamento', 'documento'].forEach((k) => {
      const a = allegati[k];
      file[k] = cartella_().createFile(Utilities.newBlob(Utilities.base64Decode(a.base64), a.tipo, a.nome));
    });
    lock.waitLock(30000); // due invii insieme non devono ricevere lo stesso codice
    const f = foglio_();
    const ora = new Date();
    const anno = Utilities.formatDate(ora, FUSO, 'yyyy');
    const righe = righe_(f).filter((r) => String(r['Anno']) === anno);

    const gia = righe.find((r) => r['Codice fiscale'] === d.codice_fiscale);
    if (gia) {
      // stessa persona che ripete l'invio: riceve di nuovo la sua tessera, senza una seconda riga
      if (gia['Email'] !== d.email || gia['Stato'] === 'Annullata') return { ok: false, errore: 'gia_registrato' };
      return { ok: true, codice: gia['Codice'], anno: anno, nome: gia['Nome'], cognome: gia['Cognome'] };
    }

    const ultimo = righe.reduce((m, r) => Math.max(m, Number(String(r['Codice']).split('-')[2]) || 0), 0);
    const codice = 'SF-' + anno + '-' + String(ultimo + 1).padStart(4, '0');
    const valori = {
      'Codice': codice, 'Data domanda': ora, 'Stato': STATI[0], 'Anno': Number(anno),
      'Cognome': d.cognome, 'Nome': d.nome, 'Email': d.email,
      'Data di nascita': d.data_nascita.split('-').reverse().join('/'), 'Luogo di nascita': d.luogo_nascita,
      'Indirizzo': d.indirizzo, 'CAP': d.cap, 'Comune': d.comune, 'Provincia': d.provincia,
      'Codice fiscale': d.codice_fiscale, 'Minorenne': d.minorenne,
      'Genitore o tutore': d.genitore_nome, 'Email genitore': d.genitore_email,
      'Foto e video': d.foto, 'Dichiarazioni accettate': 'si',
      'Prova pagamento': file.pagamento.getUrl(), 'Carta di identità': file.documento.getUrl(), 'Tessera inviata': 'no',
    };
    const n = f.getLastRow() + 1;
    f.getRange(n, 1, 1, COLONNE.length).setValues([COLONNE.map((c) => testo_(valori[c]))]);
    f.getRange(n, COLONNE.indexOf('Stato') + 1)
      .setDataValidation(SpreadsheetApp.newDataValidation().requireValueInList(STATI, true).build());
    SpreadsheetApp.flush();
    registrata = true;
    Object.values(file).forEach((x) => x.setName(codice + ' ' + d.cognome + ' ' + x.getName()));
    return { ok: true, codice: codice, anno: anno, nome: d.nome, cognome: d.cognome };
  } finally {
    lock.releaseLock();
    if (!registrata) Object.values(file).forEach((x) => x.setTrashed(true));
  }
}

/** Spedisce la tessera all'indirizzo scritto nel foglio: chi chiama non può sceglierne un altro. */
function email_(r) {
  const f = foglio_();
  const riga = righe_(f).find((x) => x['Codice'] === r.codice);
  if (!riga) return { ok: false, errore: 'codice' };
  MailApp.sendEmail({
    to: riga['Email'],
    cc: riga['Email genitore'] || '',
    name: 'Symphony Factory APS',
    replyTo: 'info@symphonyfactory.it',
    subject: 'La tua tessera Symphony Factory ' + riga['Codice'],
    body: [
      'Ciao ' + riga['Nome'] + ',',
      '',
      'la tua iscrizione a Symphony Factory APS è approvata: ti diamo il benvenuto!',
      'In allegato trovi la tessera ' + riga['Anno'] + ', valida fino al 31 dicembre. Il tuo codice è ' + riga['Codice'] + '.',
      '',
      'Per qualsiasi dubbio rispondi a questa email.',
      'Symphony Factory APS',
    ].join('\n'),
    attachments: [Utilities.newBlob(Utilities.base64Decode(r.pdf), 'application/pdf', r.file)],
  });
  f.getRange(riga.n, COLONNE.indexOf('Tessera inviata') + 1).setValue('si');
  return { ok: true };
}

/** Cartella di Drive non condivisa: la vede solo l'account che ha creato lo script. */
function cartella_() {
  const p = PropertiesService.getScriptProperties();
  const id = p.getProperty('CARTELLA_ID');
  if (id) return DriveApp.getFolderById(id);
  const c = DriveApp.createFolder(CARTELLA);
  p.setProperty('CARTELLA_ID', c.getId());
  return c;
}

function foglio_() {
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  let f = ss.getSheetByName(FOGLIO);
  if (!f) {
    f = ss.insertSheet(FOGLIO);
    f.getRange(1, 1, 1, COLONNE.length).setValues([COLONNE]).setFontWeight('bold');
    f.setFrozenRows(1);
  }
  return f;
}

/** Righe come oggetti, lette dai titoli: si possono aggiungere colonne in fondo senza rompere nulla. */
function righe_(f) {
  const v = f.getDataRange().getValues();
  return v.slice(1).map((r, i) => {
    const o = { n: i + 2 };
    v[0].forEach((c, j) => { o[c] = r[j]; });
    return o;
  });
}

/** L'apostrofo iniziale fa trattare il valore come testo: niente formule e niente CAP senza zeri. */
function testo_(v) {
  return typeof v === 'string' && v !== '' ? "'" + v : v;
}
