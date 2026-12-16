<?php
/** Freno agli invii ripetuti. La soglia è alta perché a un evento molte persone usano lo stesso wifi. */
declare(strict_types=1);

function oltre_limite(string $ip, int $ora, int $max = 40, int $finestra = 3600, ?string $cartella = null): bool
{
    $file = ($cartella ?? sys_get_temp_dir()) . '/sf-iscrizione-' . hash('sha256', 'sf|' . $ip);
    $fh = @fopen($file, 'c+');
    if (!$fh) {
        return false;
    }
    flock($fh, LOCK_EX);
    $invii = array_filter(array_map('intval', explode(',', (string) stream_get_contents($fh))), static fn (int $t): bool => $t > $ora - $finestra);
    $troppi = count($invii) >= $max;
    if (!$troppi) {
        $invii[] = $ora;
    }
    ftruncate($fh, 0);
    rewind($fh);
    fwrite($fh, implode(',', $invii));
    fclose($fh);
    return $troppi;
}
