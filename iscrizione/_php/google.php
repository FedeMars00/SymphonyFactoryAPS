<?php
/** Dialogo con lo script del foglio Google. */
declare(strict_types=1);

final class ErroreGoogle extends RuntimeException
{
}

/**
 * Il file con indirizzo e chiave sta FUORI da public_html: il repository è pubblico.
 * @return array{google_url: string, google_chiave: string}|null
 */
function leggi_config(): ?array
{
    $file = getenv('SF_CONFIG') ?: dirname((string) realpath($_SERVER['DOCUMENT_ROOT'] ?? '')) . '/sf-config.php';
    if (!is_file($file)) {
        return null;
    }
    $c = require $file;
    $ok = is_array($c) && !empty($c['google_url']) && !empty($c['google_chiave']);
    return $ok ? $c : null;
}

/** Invia un'azione allo script e restituisce la risposta. Lancia ErroreGoogle se non arriva una risposta valida. */
function chiama_google(array $config, string $azione, array $corpo): array
{
    $ch = curl_init($config['google_url']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['chiave' => $config['google_chiave'], 'azione' => $azione] + $corpo, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true, // Apps Script risponde con un redirect
        CURLOPT_MAXREDIRS => 5,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => 90, // gli allegati possono arrivare a 20 MB
    ]);
    $testo = curl_exec($ch);
    $stato = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $errore = curl_error($ch);
    $risposta = is_string($testo) ? json_decode($testo, true) : null;
    if ($stato !== 200 || !is_array($risposta) || !isset($risposta['ok'])) {
        throw new ErroreGoogle("azione $azione: HTTP $stato $errore");
    }
    return $risposta;
}
