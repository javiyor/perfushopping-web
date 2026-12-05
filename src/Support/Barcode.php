<?php
declare(strict_types=1);

namespace Perfushopping\Web\Support;

final class Barcode
{
    public static function ean13(int $idcodgusto): string
    {
        $digits = str_pad((string)$idcodgusto, 12, '9', STR_PAD_LEFT);
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $digit = (int)$digits[$i];
            $sum += ($i % 2 === 0) ? $digit : $digit * 3;
        }
        $check = (10 - ($sum % 10)) % 10;
        return $digits . $check;
    }

    public static function ean13Svg(string $ean, int $barHeight = 38): string
    {
        if (strlen($ean) !== 13 || !ctype_digit($ean)) {
            $ean = str_pad($ean, 13, '0');
        }

        $left = [
            '0' => '0001101', '1' => '0011001', '2' => '0010011', '3' => '0111101', '4' => '0100011',
            '5' => '0110001', '6' => '0101111', '7' => '0111011', '8' => '0110111', '9' => '0001011',
        ];
        $leftG = [
            '0' => '0100111', '1' => '0110011', '2' => '0011011', '3' => '0100001', '4' => '0011101',
            '5' => '0111001', '6' => '0000101', '7' => '0010001', '8' => '0001001', '9' => '0010111',
        ];
        $right = [
            '0' => '1110010', '1' => '1100110', '2' => '1101100', '3' => '1000010', '4' => '1011100',
            '5' => '1001110', '6' => '1010000', '7' => '1000100', '8' => '1001000', '9' => '1110100',
        ];
        $parity = ['LLLLLL', 'LLGLGG', 'LLGGLG', 'LLGGGL', 'LGLLGG', 'LGGLLG', 'LGGGLL', 'LGLGLG', 'LGLGGL', 'LGGLGL'];

        // EAN-13: la primera cifra determina la paridad de las seis cifras izquierdas.
        $bits = '101';
        $leftParity = $parity[(int)$ean[0]];
        for ($i = 1; $i <= 6; $i++) {
            $digit = $ean[$i];
            $bits .= $leftParity[$i - 1] === 'L' ? $left[$digit] : $leftG[$digit];
        }
        $bits .= '01010';
        for ($i = 7; $i <= 12; $i++) {
            $bits .= $right[$ean[$i]];
        }
        $bits .= '101';

        $scale = 2;
        $quietZoneModules = 11;
        $barsOffset = $quietZoneModules * $scale;
        $svgWidth = (strlen($bits) + $quietZoneModules * 2) * $scale;
        $rects = '';
        for ($i = 0, $length = strlen($bits); $i < $length; $i++) {
            if ($bits[$i] === '1') {
                $rects .= '<rect x="' . ($barsOffset + $i * $scale) . '" y="0" width="' . $scale . '" height="' . $barHeight . '"/>';
            }
        }

        $humanReadableFontSize = 14;
        $humanReadableSixDigitsWidth = 6 * $humanReadableFontSize * 0.6;
        $leftDigitsX = $barsOffset + 3 * $scale + ((42 * $scale - $humanReadableSixDigitsWidth) / 2);
        $rightDigitsX = $barsOffset + 50 * $scale + ((42 * $scale - $humanReadableSixDigitsWidth) / 2);
        $textY = $barHeight + 16;
        $totalSvgHeight = $barHeight + 22;
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $svgWidth . ' ' . $totalSvgHeight . '" style="display:block;width:100%;max-width:' . $svgWidth . 'px;height:auto" shape-rendering="crispEdges" aria-label="Código EAN-13 ' . $ean . '">
            <rect x="0" y="0" width="' . $svgWidth . '" height="' . $totalSvgHeight . '" fill="#fff"/>
            <g fill="#000">' . $rects . '</g>
            <text x="' . (($quietZoneModules * $scale - $humanReadableFontSize * 0.6) / 2) . '" y="' . ($textY - 2) . '" font-family="monospace" font-size="' . $humanReadableFontSize . '" fill="#000">' . $ean[0] . '</text>
            <text x="' . $leftDigitsX . '" y="' . ($textY - 2) . '" font-family="monospace" font-size="' . $humanReadableFontSize . '" fill="#000">' . substr($ean, 1, 6) . '</text>
            <text x="' . $rightDigitsX . '" y="' . ($textY - 2) . '" font-family="monospace" font-size="' . $humanReadableFontSize . '" fill="#000">' . substr($ean, 7, 6) . '</text>
        </svg>';
    }
}
