<?php
/** Disegna la tessera: una pagina PDF in formato carta di credito (85,6 x 54 mm). */
declare(strict_types=1);

require_once __DIR__ . '/tfpdf/tfpdf.php';
require_once __DIR__ . '/tfpdf/font/unifont/ttfonts.php'; // tFPDF 1.34 lo lascia all'autoload di Composer

/** National Park copre l'italiano; per gli altri alfabeti (polacco, rumeno, cirillico…) si usa DejaVu. */
function font_per_nome(string $nome): string
{
    return preg_match('/^[\x{20}-\x{7E}\x{A0}-\x{FF}’]*$/u', $nome) ? 'Park' : 'DejaVu';
}

function crea_tessera(string $nome, string $cognome, string $codice, int $anno): string
{
    $vinaccia = [0x58, 0x2c, 0x36];
    $scuro = [0x48, 0x22, 0x2b];
    $crema = [0xf8, 0xf4, 0xec];
    $sabbia = [0xed, 0xe1, 0xcd];
    $azzurro = [0xa8, 0xd0, 0xff];

    $pdf = new tFPDF('L', 'mm', [54, 85.6]);
    $pdf->AddFont('Park', '', 'NationalPark-ExtraBold.ttf', true);
    $pdf->AddFont('Mono', '', 'DMMono-Medium.ttf', true);
    $pdf->SetTitle("Tessera $anno $codice", true);
    $pdf->SetAuthor('Symphony Factory APS', true);
    $pdf->SetMargins(0, 0, 0);
    // Cell lascia 1 mm di margine interno: i testi partono 1 mm prima per allinearsi al logo
    $pdf->SetAutoPageBreak(false);
    $pdf->AddPage();

    $pdf->SetFillColor(...$vinaccia);
    $pdf->Rect(0, 0, 85.6, 54, 'F');
    // solchi del vinile, come nella home
    $pdf->SetDrawColor(...$scuro);
    $pdf->SetLineWidth(0.5);
    for ($r = 10; $r <= 34; $r += 3) {
        cerchio($pdf, 80, 25, $r);
    }

    $pdf->Image(__DIR__ . '/logo-tessera.png', 6, 6, 30);

    $pdf->SetTextColor(...$sabbia);
    $pdf->SetFont('Mono', '', 6.5);
    $pdf->SetXY(45, 6);
    $pdf->Cell(35.6, 3, "TESSERA $anno", 0, 0, 'R');

    $intero = trim("$nome $cognome");
    $font = font_per_nome($intero);
    if ($font === 'DejaVu') {
        $pdf->AddFont('DejaVu', '', 'DejaVuSans-Bold.ttf', true);
    }
    $righe = [$intero];
    $corpo = 16.0;
    $pdf->SetFont($font, '', $corpo);
    if ($pdf->GetStringWidth($intero) > 73) { // nomi lunghi: nome e cognome su due righe
        $righe = [$nome, $cognome];
        $corpo = 13.0;
    }
    foreach ($righe as $riga) {
        $pdf->SetFont($font, '', $corpo);
        while ($corpo > 5 && $pdf->GetStringWidth($riga) > 73) {
            $corpo -= 0.5;
            $pdf->SetFont($font, '', $corpo);
        }
    }
    $pdf->SetTextColor(...$crema);
    $alto = 5.4;
    $y = 33.5 - $alto * count($righe);
    foreach ($righe as $riga) {
        $pdf->SetXY(5, $y);
        $pdf->Cell(73, $alto, $riga);
        $y += $alto;
    }

    $pdf->SetTextColor(...$azzurro);
    $pdf->SetFont('Mono', '', 10);
    $pdf->SetXY(5, 35);
    $pdf->Cell(50, 5, $codice);

    $pdf->SetFont('Mono', '', 5.6);
    $pdf->SetTextColor(...$sabbia);
    $pdf->SetXY(5, 45);
    $pdf->Cell(40, 3.4, "Valida fino al 31/12/$anno");

    $etichetta = 'Iscrizione approvata';
    $largo = $pdf->GetStringWidth($etichetta) + 4;
    $pdf->SetFillColor(...$azzurro);
    $pdf->Rect(79.6 - $largo, 44.4, $largo, 4.6, 'F');
    $pdf->SetTextColor(...$vinaccia);
    $pdf->SetXY(79.6 - $largo, 45);
    $pdf->Cell($largo, 3.4, $etichetta, 0, 0, 'C');

    return $pdf->Output('S');
}

/** FPDF non ha i cerchi: poligono di 72 segmenti. */
function cerchio(tFPDF $pdf, float $cx, float $cy, float $r): void
{
    $px = $cx + $r;
    $py = $cy;
    for ($i = 1; $i <= 72; $i++) {
        $a = $i * M_PI / 36;
        $x = $cx + $r * cos($a);
        $y = $cy + $r * sin($a);
        $pdf->Line($px, $py, $x, $y);
        [$px, $py] = [$x, $y];
    }
}
