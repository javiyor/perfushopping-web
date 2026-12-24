<?php
declare(strict_types=1);

namespace Perfushopping\Web\Service;

final class EmpleadoVacacionesPdf
{
    /** @param array<string,mixed> $vacacion @param array<string,mixed> $empresa */
    public static function render(array $vacacion, array $empresa = []): string
    {
        $logoPath = (defined('APP_BASE_DIR') ? (string)APP_BASE_DIR : dirname(__DIR__, 2)) . '/public/assets/brand/logo-banner.jpg';
        $logo = is_file($logoPath) ? @file_get_contents($logoPath) : false;
        $logoInfo = is_string($logo) ? @getimagesize($logoPath) : false;
        $hasLogo = is_string($logo) && is_array($logoInfo) && ($logoInfo[2] ?? 0) === IMAGETYPE_JPEG;

        $content = '';
        $y = 790.0;
        if ($hasLogo) {
            $imageWidth = (int)$logoInfo[0];
            $imageHeight = (int)$logoInfo[1];
            $drawWidth = min(180.0, 180.0);
            $drawHeight = $imageWidth > 0 ? $drawWidth * $imageHeight / $imageWidth : 40.0;
            $drawHeight = min(55.0, $drawHeight);
            $drawWidth = $imageHeight > 0 ? $drawHeight * $imageWidth / $imageHeight : $drawWidth;
            $content .= sprintf("q %.2f 0 0 %.2f 40 %.2f cm /Logo Do Q\n", $drawWidth, $drawHeight, $y - $drawHeight);
            $y -= $drawHeight + 26;
        }

        $companyName = trim((string)($empresa['razon_emp'] ?? 'PERFUSHOPPING S.R.L.'));
        if (!$hasLogo) {
            $content .= self::text(40, $y, 19, 'F2', $companyName, '0.72 0.54 0.18');
            $y -= 32;
        }
        $content .= self::text(40, $y, 16, 'F2', 'NOTIFICACION DE VACACIONES', '0 0 0');
        $y -= 30;
        $content .= self::text(40, $y, 11, 'F1', 'Reconquista, Santa Fe, ' . date('d/m/Y'), '0 0 0');
        $y -= 34;

        $lines = [
            ['text' => 'Senor/a: ' . (string)($vacacion['nombre'] ?? $vacacion['username'] ?? ''), 'size' => 12, 'bold' => true],
            ['text' => 'CUIL: ' . (trim((string)($vacacion['cuil'] ?? '')) ?: 'Pendiente de informar')],
            ['text' => 'Periodo de vacaciones: ' . (int)($vacacion['periodo'] ?? 0)],
            ['text' => 'Fecha de inicio: ' . self::fecha((string)($vacacion['fecha_inicio'] ?? ''))],
            ['text' => 'Fecha de finalizacion: ' . self::fecha((string)($vacacion['fecha_fin'] ?? ''))],
            ['text' => 'Cantidad de dias corridos: ' . (int)($vacacion['dias_corridos'] ?? 0)],
            ['text' => 'Fecha de reincorporacion: ' . self::fecha((string)($vacacion['fecha_reintegro'] ?? ''))],
            ['text' => 'Horario de reincorporacion: ' . (trim((string)($vacacion['hora_reintegro'] ?? '')) ?: 'Pendiente de definir')],
            ['text' => 'Sucursal: ' . (string)($vacacion['sucursal_nombre_snapshot'] ?? 'Sin sucursal configurada')],
            ['text' => 'Observaciones: ' . (trim((string)($vacacion['observaciones'] ?? '')) ?: 'Sin observaciones')],
            ['text' => 'Se deja constancia de la comunicacion del periodo indicado.'],
        ];
        foreach ($lines as $line) {
            $text = self::ascii((string)$line['text']);
            $content .= self::text(40, $y, (float)($line['size'] ?? 11), !empty($line['bold']) ? 'F2' : 'F1', $text, '0 0 0');
            $y -= 24;
        }
        $y -= 38;
        $content .= self::text(40, $y, 10, 'F1', 'Firma del empleador: __________________________', '0 0 0');
        $content .= self::text(330, $y, 10, 'F1', 'Firma del empleado: __________________________', '0 0 0');
        $y -= 32;
        $content .= self::text(40, $y, 10, 'F1', 'Aclaracion: _________________________________', '0 0 0');
        $content .= self::text(330, $y, 10, 'F1', 'Aclaracion: _________________________________', '0 0 0');
        $y -= 32;
        $content .= self::text(40, $y, 10, 'F1', 'Fecha de recepcion: __________________________', '0 0 0');

        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >>'
                . ($hasLogo ? ' /XObject << /Logo 7 0 R >>' : '') . ' >> /Contents 6 0 R >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
            6 => '<< /Length ' . strlen($content) . ">>\nstream\n" . $content . "\nendstream",
        ];
        if ($hasLogo) {
            $channels = (int)($logoInfo['channels'] ?? 3);
            $colorSpace = $channels === 1 ? '/DeviceGray' : ($channels === 4 ? '/DeviceCMYK' : '/DeviceRGB');
            $objects[7] = '<< /Type /XObject /Subtype /Image /Width ' . (int)$logoInfo[0]
                . ' /Height ' . (int)$logoInfo[1] . ' /ColorSpace ' . $colorSpace
                . ' /BitsPerComponent 8 /Filter /DCTDecode /Length ' . strlen((string)$logo) . ">>\nstream\n" . $logo . "\nendstream";
        }

        $out = "%PDF-1.4\n";
        $offsets = [0];
        $count = count($objects);
        for ($number = 1; $number <= $count; $number++) {
            $offsets[$number] = strlen($out);
            $out .= $number . " 0 obj\n" . $objects[$number] . "\nendobj\n";
        }
        $xref = strlen($out);
        $out .= "xref\n0 " . ($count + 1) . "\n0000000000 65535 f \n";
        for ($number = 1; $number <= $count; $number++) $out .= sprintf("%010d 00000 n \n", $offsets[$number]);
        $out .= "trailer\n<< /Size " . ($count + 1) . " /Root 1 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
        return $out;
    }

    private static function text(float $x, float $y, float $size, string $font, string $text, string $color): string
    {
        $escaped = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::ascii($text));
        return $color . " rg\nBT /{$font} " . number_format($size, 1, '.', '') . " Tf "
            . number_format($x, 2, '.', '') . ' ' . number_format($y, 2, '.', '') . " Td (" . $escaped . ") Tj ET\n";
    }

    private static function ascii(string $text): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        return $converted !== false ? (string)$converted : (string)preg_replace('/[^\x20-\x7E]/', '', $text);
    }

    private static function fecha(string $value): string
    {
        return $value !== '' ? date('d/m/Y', strtotime($value)) : 'Pendiente';
    }
}
