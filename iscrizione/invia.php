<?php
/** Riceve il modulo di iscrizione, registra la domanda nel foglio Google e restituisce la tessera in PDF. */
declare(strict_types=1);

ini_set('display_errors', '0');
date_default_timezone_set('Europe/Rome');
set_time_limit(200);

require __DIR__ . '/_php/validazione.php';
require __DIR__ . '/_php/google.php';
require __DIR__ . '/_php/limite.php';
require __DIR__ . '/_php/tessera.php';

const SCRIVICI = 'Scrivici a info@symphonyfactory.it.';

function rispondi(int $stato, array $corpo): never
{
    http_response_code($stato);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    echo json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Location: /iscrizione/', true, 303);
    exit;
}

$origine = parse_url($_SERVER['HTTP_ORIGIN'] ?? '', PHP_URL_HOST);
$host = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST);
if ($origine && $origine !== $host) {
    rispondi(403, ['ok' => false, 'messaggio' => 'Richiesta non valida.']);
}
// oltre post_max_size PHP scarta tutto il modulo
if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    rispondi(413, ['ok' => false, 'messaggio' => 'Gli allegati sono troppo pesanti: al massimo 10 MB ciascuno.']);
}
// campo invisibile alle persone: se è pieno, ha scritto un bot
if (($_POST['sito_web'] ?? '') !== '') {
    rispondi(400, ['ok' => false, 'messaggio' => 'Invio non riuscito. ' . SCRIVICI]);
}

$oggi = new DateTimeImmutable('now');
['dati' => $dati, 'errori' => $errori] = valida($_POST, $oggi);
// primo passo del modulo: controlla i dati senza registrare nulla
if (($_POST['verifica'] ?? '') === '1') {
    rispondi(200, ['ok' => true, 'errori' => (object) $errori]);
}
$allegati = [];
foreach (['pagamento' => 'prova-pagamento', 'documento' => 'carta-identita'] as $campo => $nome) {
    ['file' => $allegati[$campo], 'errore' => $errore] = valida_allegato($_FILES[$campo] ?? null, $nome);
    if ($errore) {
        $errori[$campo] = $errore;
    }
}
if ($errori) {
    rispondi(422, ['ok' => false, 'messaggio' => 'Manca qualcosa: controlla i campi segnati.', 'errori' => $errori]);
}

$config = leggi_config();
if (!$config) {
    error_log('iscrizione: sf-config.php mancante o incompleto');
    rispondi(503, ['ok' => false, 'messaggio' => 'Le iscrizioni online non sono ancora attive. ' . SCRIVICI]);
}
if (oltre_limite($_SERVER['REMOTE_ADDR'] ?? '', time())) {
    rispondi(429, ['ok' => false, 'messaggio' => 'Troppi invii da questa connessione. Riprova tra un’ora.']);
}

try {
    $r = chiama_google($config, 'registra', ['dati' => $dati, 'allegati' => $allegati]);
} catch (Throwable $ex) {
    error_log('iscrizione: ' . $ex->getMessage());
    rispondi(502, ['ok' => false, 'messaggio' => 'Non siamo riusciti a registrare la domanda. I tuoi dati sono ancora nel modulo: riprova tra qualche minuto.']);
}
if (!$r['ok']) {
    if (($r['errore'] ?? '') === 'gia_registrato') {
        rispondi(409, ['ok' => false, 'messaggio' => 'Per quest’anno c’è già una domanda con questo codice fiscale. ' . SCRIVICI]);
    }
    error_log('iscrizione: risposta del foglio: ' . ($r['errore'] ?? '?'));
    rispondi(502, ['ok' => false, 'messaggio' => 'Non siamo riusciti a registrare la domanda. Riprova tra qualche minuto.']);
}
unset($allegati);

$esito = [
    'ok' => true,
    'codice' => $r['codice'],
    'email' => $dati['email'],
    'email_inviata' => false,
    'pdf' => null,
    'file' => 'tessera-' . $r['codice'] . '.pdf',
];
// Da qui la domanda è registrata: un problema con PDF o email non deve sembrare un'iscrizione fallita.
try {
    $pdf = base64_encode(crea_tessera($r['nome'], $r['cognome'], $r['codice'], (int) $r['anno']));
    $esito['pdf'] = $pdf;
    $esito['email_inviata'] = (bool) chiama_google($config, 'email', ['codice' => $r['codice'], 'pdf' => $pdf, 'file' => $esito['file']])['ok'];
} catch (Throwable $ex) {
    error_log('iscrizione ' . $r['codice'] . ': ' . $ex->getMessage());
}
rispondi(200, $esito);
