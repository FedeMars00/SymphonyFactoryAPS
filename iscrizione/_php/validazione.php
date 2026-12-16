<?php
/** Controllo dei dati del modulo di iscrizione. Nessun effetto: riceve il POST, restituisce dati puliti ed errori. */
declare(strict_types=1);

const ETA_MINIMA = 14;
const MAX_ALLEGATO = 10 * 1024 * 1024;
const TIPI_ALLEGATO = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
const DICHIARAZIONI = ['iscrizione', 'statuto', 'esonero', 'dati', 'veridicita', 'gdpr'];

function pulisci(mixed $v, int $max): string
{
    if (!is_string($v) || !mb_check_encoding($v, 'UTF-8')) {
        return '';
    }
    $v = preg_replace('/[\p{C}\s]+/u', ' ', $v) ?? '';
    return mb_substr(trim($v), 0, $max);
}

function nome_valido(string $v): bool
{
    return (bool) preg_match('/^\p{L}[\p{L}\p{M}\'’.\- ]*$/u', $v);
}

/** Codice fiscale di 16 caratteri, omocodie comprese: formato e carattere di controllo. */
function codice_fiscale_valido(string $cf): bool
{
    if (!preg_match('/^[A-Z]{6}[0-9LMNP-V]{2}[ABCDEHLMPRST][0-9LMNP-V]{2}[A-Z][0-9LMNP-V]{3}[A-Z]$/', $cf)) {
        return false;
    }
    $dispari = [1, 0, 5, 7, 9, 13, 15, 17, 19, 21, 2, 4, 18, 20, 11, 3, 6, 8, 12, 14, 16, 10, 22, 25, 24, 23];
    $somma = 0;
    for ($i = 0; $i < 15; $i++) {
        $n = ctype_digit($cf[$i]) ? (int) $cf[$i] : ord($cf[$i]) - 65;
        $somma += $i % 2 === 0 ? $dispari[$n] : $n;
    }
    return chr(65 + $somma % 26) === $cf[15];
}

/**
 * Controlla un allegato guardando il contenuto, non il nome o il tipo dichiarato dal browser.
 * @return array{file: array{nome: string, tipo: string, base64: string}|null, errore: string|null}
 */
function valida_allegato(mixed $f, string $nome): array
{
    $no = static fn (string $errore): array => ['file' => null, 'errore' => $errore];
    if (!is_array($f) || is_array($f['error'] ?? null) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return $no('Allega un file PDF o un’immagine.');
    }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || ($f['size'] ?? 0) > MAX_ALLEGATO) {
        return $no('Il file supera i 10 MB.');
    }
    if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || $f['size'] === 0) {
        return $no('Caricamento non riuscito: scegli di nuovo il file.');
    }
    $tipo = (string) (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset(TIPI_ALLEGATO[$tipo])) {
        return $no('Formato non accettato: usa PDF, JPG, PNG o WebP.');
    }
    $contenuto = (string) file_get_contents($f['tmp_name']);
    return ['file' => ['nome' => $nome . '.' . TIPI_ALLEGATO[$tipo], 'tipo' => $tipo, 'base64' => base64_encode($contenuto)], 'errore' => null];
}

/** @return array{dati: array<string,string>, errori: array<string,string>} */
function valida(array $post, DateTimeImmutable $oggi): array
{
    $d = [];
    $e = [];
    $testo = static function (string $campo, int $max, string $errore) use ($post, &$d, &$e): void {
        $d[$campo] = pulisci($post[$campo] ?? '', $max);
        if ($d[$campo] === '') {
            $e[$campo] = $errore;
        }
    };
    $nome = static function (string $campo, int $max, string $errore) use ($testo, &$d, &$e): void {
        $testo($campo, $max, $errore);
        if ($d[$campo] !== '' && !nome_valido($d[$campo])) {
            $e[$campo] = 'Usa solo lettere, spazi, apostrofi e trattini.';
        }
    };
    $email = static function (string $campo, string $errore) use ($testo, &$d, &$e): void {
        $testo($campo, 160, $errore);
        $d[$campo] = mb_strtolower($d[$campo]);
        if ($d[$campo] !== '' && !filter_var($d[$campo], FILTER_VALIDATE_EMAIL)) {
            $e[$campo] = 'Controlla l’indirizzo email: sembra incompleto.';
        }
    };

    $nome('nome', 60, 'Scrivi il tuo nome.');
    $nome('cognome', 60, 'Scrivi il tuo cognome.');
    $email('email', 'Scrivi la tua email: è lì che arriva la tessera.');
    $testo('luogo_nascita', 80, 'Scrivi il luogo di nascita.');
    $testo('indirizzo', 120, 'Scrivi via e numero civico.');
    $testo('cap', 10, 'Scrivi il CAP.');
    $testo('comune', 80, 'Scrivi il comune di residenza.');
    $testo('provincia', 2, 'Scrivi la sigla della provincia.');
    $d['provincia'] = mb_strtoupper($d['provincia']);
    if ($d['provincia'] !== '' && !preg_match('/^[A-Z]{2}$/', $d['provincia'])) {
        $e['provincia'] = 'Usa la sigla di due lettere, per esempio BO.';
    }
    if ($d['cap'] !== '' && !preg_match($d['provincia'] === 'EE' ? '/^[A-Za-z0-9 \-]{2,10}$/' : '/^\d{5}$/', $d['cap'])) {
        $e['cap'] = 'Il CAP ha 5 cifre.';
    }

    $d['codice_fiscale'] = strtoupper((string) preg_replace('/\s+/', '', pulisci($post['codice_fiscale'] ?? '', 40)));
    if ($d['codice_fiscale'] === '') {
        $e['codice_fiscale'] = 'Scrivi il codice fiscale.';
    } elseif (!codice_fiscale_valido($d['codice_fiscale'])) {
        $e['codice_fiscale'] = 'Il codice fiscale non torna: ricontrolla i 16 caratteri.';
    }

    $d['data_nascita'] = pulisci($post['data_nascita'] ?? '', 10);
    $nato = DateTimeImmutable::createFromFormat('!Y-m-d', $d['data_nascita'], $oggi->getTimezone());
    $minorenne = false;
    if (!$nato || $nato->format('Y-m-d') !== $d['data_nascita'] || $nato > $oggi || (int) $nato->format('Y') < 1900) {
        $e['data_nascita'] = 'Scrivi la data di nascita completa.';
    } else {
        $eta = $nato->diff($oggi)->y;
        if ($eta < ETA_MINIMA) {
            $e['data_nascita'] = 'Per iscriversi bisogna aver compiuto 14 anni.';
        }
        $minorenne = $eta >= ETA_MINIMA && $eta < 18;
    }
    $d['minorenne'] = $minorenne ? 'si' : 'no';
    $d['genitore_nome'] = '';
    $d['genitore_email'] = '';
    if ($minorenne) {
        $nome('genitore_nome', 120, 'Scrivi nome e cognome di un genitore o tutore.');
        $email('genitore_email', 'Scrivi l’email di un genitore o tutore.');
        if (($post['genitore_conferma'] ?? '') !== 'si') {
            $e['genitore_conferma'] = 'Serve la conferma di un genitore o tutore.';
        }
    }

    foreach (DICHIARAZIONI as $campo) {
        if (($post[$campo] ?? '') !== 'si') {
            $e[$campo] = 'Per iscriverti serve questa conferma.';
        }
    }
    $d['foto'] = is_string($post['foto'] ?? null) ? $post['foto'] : '';
    if (!in_array($d['foto'], ['si', 'no'], true)) {
        $e['foto'] = 'Scegli sì o no: puoi iscriverti in entrambi i casi.';
    }

    return ['dati' => $d, 'errori' => $e];
}
