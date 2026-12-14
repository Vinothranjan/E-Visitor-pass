<?php
declare(strict_types=1);

namespace Cvms\Pass;

use InvalidArgumentException;
use RuntimeException;

/**
 * Zero-dependency pure-PHP ISO/IEC 18004 QR Code matrix, SVG, and PNG encoder (M-6, M-26).
 * Supports Byte-mode payloads (Versions 1..10, Error Correction Level M).
 */
final class QrMatrixEncoder
{
    /**
     * Version parameters for EC Level M:
     * [maxByteLen, totalDataCodewords, ecPerBlock, [[blockCount, dataPerBlock], ...], alignmentCoords, remainderBits]
     */
    private const VERSION_SPEC_M = [
        1  => [14,  16,  10, [[1, 16]],            [],          0],
        2  => [26,  28,  16, [[1, 28]],            [6, 18],     7],
        3  => [42,  44,  26, [[1, 44]],            [6, 22],     7],
        4  => [64,  64,  18, [[2, 32]],            [6, 26],     7],
        5  => [84,  86,  24, [[2, 43]],            [6, 30],     7],
        6  => [106, 108, 16, [[4, 27]],            [6, 34],     7],
        7  => [122, 124, 18, [[4, 31]],            [6, 22, 38], 0],
        8  => [152, 154, 22, [[2, 38], [2, 39]],   [6, 24, 42], 0],
        9  => [180, 182, 22, [[3, 36], [2, 37]],   [6, 26, 46], 0],
        10 => [213, 216, 26, [[4, 43], [1, 44]],   [6, 28, 50], 3],
    ];

    /**
     * Generates a 2D boolean square QR matrix (true = dark module, false = light module).
     *
     * @return array<int, array<int, bool>>
     */
    public function encode(string $payload): array
    {
        $bytes = array_values(unpack('C*', $payload) ?: []);
        $len = count($bytes);
        $version = $this->selectVersion($len);
        [$_, $totalDataCw, $ecPerBlock, $blockGroups, $alignCoords, $remainderBits] = self::VERSION_SPEC_M[$version];

        $dataCodewords = $this->buildDataCodewords($bytes, $version, $totalDataCw);
        $allBits = $this->interleaveBlocksToBits($dataCodewords, $blockGroups, $ecPerBlock, $remainderBits);

        $size = ($version * 4) + 17;
        $modules = array_fill(0, $size, array_fill(0, $size, false));
        $isFunction = array_fill(0, $size, array_fill(0, $size, false));

        $this->drawFunctionPatterns($modules, $isFunction, $version, $size, $alignCoords);
        $this->drawCodewords($modules, $isFunction, $size, $allBits);

        $bestMask = 0;
        $bestPenalty = PHP_INT_MAX;
        for ($mask = 0; $mask < 8; $mask++) {
            $candidate = $modules;
            $this->applyMask($candidate, $isFunction, $size, $mask);
            $this->drawFormatBits($candidate, $isFunction, $size, $mask);
            $penalty = $this->computePenaltyScore($candidate, $size);
            if ($penalty < $bestPenalty) {
                $bestPenalty = $penalty;
                $bestMask = $mask;
            }
        }

        $this->applyMask($modules, $isFunction, $size, $bestMask);
        $this->drawFormatBits($modules, $isFunction, $size, $bestMask);
        if ($version >= 7) {
            $this->drawVersionBits($modules, $size, $version);
        }

        return $modules;
    }

    public function toSvg(string $payload, int $modulePx = 7, int $quietZone = 4): string
    {
        $matrix = $this->encode($payload);
        $dim = count($matrix);
        $fullDim = ($dim + ($quietZone * 2)) * $modulePx;

        $rects = [];
        for ($y = 0; $y < $dim; $y++) {
            for ($x = 0; $x < $dim; $x++) {
                if ($matrix[$y][$x]) {
                    $px = ($x + $quietZone) * $modulePx;
                    $py = ($y + $quietZone) * $modulePx;
                    $rects[] = "<rect x=\"{$px}\" y=\"{$py}\" width=\"{$modulePx}\" height=\"{$modulePx}\"/>";
                }
            }
        }

        $pathXml = implode('', $rects);
        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %d %d" width="%d" height="%d" role="img" aria-label="Visitor Campus Pass QR Code"><rect width="100%%" height="100%%" fill="#ffffff"/><g fill="#0b172a">%s</g></svg>',
            $fullDim,
            $fullDim,
            $fullDim,
            $fullDim,
            $pathXml
        );
    }

    /**
     * Generates a valid PNG binary without requiring ext-gd (uses ext-zlib + CRC32).
     */
    public function toPngBinary(string $payload, int $modulePx = 8, int $quietZone = 4): string
    {
        if (!function_exists('gzcompress')) {
            throw new RuntimeException('PHP zlib extension is required for PNG QR generation.');
        }

        $matrix = $this->encode($payload);
        $dim = count($matrix);
        $totalModules = $dim + ($quietZone * 2);
        $imgSize = $totalModules * $modulePx;

        $rawScanlines = '';
        $whiteRow = str_repeat("\xFF", $imgSize);

        for ($py = 0; $py < $imgSize; $py++) {
            $modY = intdiv($py, $modulePx) - $quietZone;
            if ($modY < 0 || $modY >= $dim) {
                $rawScanlines .= "\x00" . $whiteRow;
                continue;
            }
            $rowPixels = '';
            $row = $matrix[$modY];
            for ($modX = -$quietZone; $modX < $dim + $quietZone; $modX++) {
                $dark = ($modX >= 0 && $modX < $dim) && $row[$modX];
                $byte = $dark ? "\x0B" : "\xFF";
                $rowPixels .= str_repeat($byte, $modulePx);
            }
            $rawScanlines .= "\x00" . $rowPixels;
        }

        $compressed = gzcompress($rawScanlines, 6);
        if ($compressed === false) {
            throw new RuntimeException('Failed compressing PNG QR scanlines.');
        }

        $ihdr = pack('NNCCCCC', $imgSize, $imgSize, 8, 0, 0, 0, 0);
        return "\x89PNG\r\n\x1a\n"
            . $this->pngChunk('IHDR', $ihdr)
            . $this->pngChunk('IDAT', $compressed)
            . $this->pngChunk('IEND', '');
    }

    private function pngChunk(string $type, string $data): string
    {
        $crc = crc32($type . $data) & 0xFFFFFFFF;
        return pack('N', strlen($data)) . $type . $data . pack('N', $crc);
    }

    private function selectVersion(int $byteLength): int
    {
        foreach (self::VERSION_SPEC_M as $ver => $spec) {
            if ($byteLength <= $spec[0]) {
                return $ver;
            }
        }
        throw new InvalidArgumentException('QR payload exceeds supported Version 10 capacity.');
    }

    private function buildDataCodewords(array $bytes, int $version, int $totalDataCw): array
    {
        $bits = [];
        $pushBits = static function (int $val, int $width) use (&$bits): void {
            for ($i = $width - 1; $i >= 0; $i--) {
                $bits[] = ($val >> $i) & 1;
            }
        };

        // Byte mode indicator (0100) + character count
        $pushBits(0b0100, 4);
        $pushBits(count($bytes), $version >= 10 ? 16 : 8);
        foreach ($bytes as $b) {
            $pushBits($b, 8);
        }

        $capacityBits = $totalDataCw * 8;
        $terminator = min(4, $capacityBits - count($bits));
        for ($i = 0; $i < $terminator; $i++) {
            $bits[] = 0;
        }
        while ((count($bits) % 8) !== 0) {
            $bits[] = 0;
        }

        $cw = [];
        $bitCount = count($bits);
        for ($i = 0; $i < $bitCount; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $cw[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($cw) < $totalDataCw) {
            $cw[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        return $cw;
    }

    private function interleaveBlocksToBits(array $dataCw, array $blockGroups, int $ecLen, int $remainderBits): array
    {
        $gen = $this->rsGeneratorPoly($ecLen);
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        $maxDataLen = 0;

        foreach ($blockGroups as [$count, $blockDataLen]) {
            for ($i = 0; $i < $count; $i++) {
                $block = array_slice($dataCw, $offset, $blockDataLen);
                $offset += $blockDataLen;
                $dataBlocks[] = $block;
                $ecBlocks[] = $this->rsComputeRemainder($block, $gen, $ecLen);
                $maxDataLen = max($maxDataLen, $blockDataLen);
            }
        }

        $interleaved = [];
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $interleaved[] = $block[$i];
                }
            }
        }
        for ($i = 0; $i < $ecLen; $i++) {
            foreach ($ecBlocks as $ec) {
                $interleaved[] = $ec[$i];
            }
        }

        $bits = [];
        foreach ($interleaved as $byte) {
            for ($b = 7; $b >= 0; $b--) {
                $bits[] = ($byte >> $b) & 1;
            }
        }
        for ($r = 0; $r < $remainderBits; $r++) {
            $bits[] = 0;
        }
        return $bits;
    }

    private function rsGeneratorPoly(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $factor = $this->gfPow2($i);
            foreach ($poly as $idx => $coeff) {
                $next[$idx] ^= $coeff;
                $next[$idx + 1] ^= $this->gfMul($coeff, $factor);
            }
            $poly = $next;
        }
        return $poly;
    }

    private function rsComputeRemainder(array $data, array $gen, int $ecLen): array
    {
        $rem = array_fill(0, $ecLen, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ $rem[0];
            array_shift($rem);
            $rem[] = 0;
            for ($i = 0; $i < $ecLen; $i++) {
                $rem[$i] ^= $this->gfMul($gen[$i + 1], $factor);
            }
        }
        return $rem;
    }

    private function gfPow2(int $exp): int
    {
        $val = 1;
        for ($i = 0; $i < $exp; $i++) {
            $val <<= 1;
            if (($val & 0x100) !== 0) {
                $val ^= 0x11D;
            }
        }
        return $val;
    }

    private function gfMul(int $a, int $b): int
    {
        $res = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $res ^= $a;
            }
            $carry = ($a & 0x80) !== 0;
            $a = ($a << 1) & 0xFF;
            if ($carry) {
                $a ^= 0x1D;
            }
            $b >>= 1;
        }
        return $res;
    }

    private function drawFunctionPatterns(array &$m, array &$fn, int $version, int $size, array $alignCoords): void
    {
        // Timing patterns
        for ($i = 0; $i < $size; $i++) {
            $dark = ($i % 2) === 0;
            $this->setFunctionModule($m, $fn, 6, $i, $dark);
            $this->setFunctionModule($m, $fn, $i, 6, $dark);
        }

        // Finder patterns + separators
        $this->drawFinder($m, $fn, $size, 3, 3);
        $this->drawFinder($m, $fn, $size, $size - 4, 3);
        $this->drawFinder($m, $fn, $size, 3, $size - 4);

        // Alignment patterns
        $numAlign = count($alignCoords);
        for ($i = 0; $i < $numAlign; $i++) {
            for ($j = 0; $j < $numAlign; $j++) {
                $isCornerFinder = ($i === 0 && $j === 0)
                    || ($i === 0 && $j === $numAlign - 1)
                    || ($i === $numAlign - 1 && $j === 0);
                if ($isCornerFinder) {
                    continue;
                }
                $this->drawAlignment($m, $fn, $alignCoords[$i], $alignCoords[$j]);
            }
        }

        // Format info reserve & fixed dark module
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $this->setFunctionModule($m, $fn, 8, $i, false);
                $this->setFunctionModule($m, $fn, $i, 8, false);
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $this->setFunctionModule($m, $fn, $size - 1 - $i, 8, false);
            if ($i < 7) {
                $this->setFunctionModule($m, $fn, 8, $size - 1 - $i, false);
            }
        }
        $this->setFunctionModule($m, $fn, 8, $size - 8, true);

        // Version info reserve (versions 7+)
        if ($version >= 7) {
            for ($i = 0; $i < 6; $i++) {
                for ($j = 0; $j < 3; $j++) {
                    $this->setFunctionModule($m, $fn, $size - 11 + $j, $i, false);
                    $this->setFunctionModule($m, $fn, $i, $size - 11 + $j, false);
                }
            }
        }
    }

    private function drawFinder(array &$m, array &$fn, int $size, int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; $dy++) {
            for ($dx = -4; $dx <= 4; $dx++) {
                $xx = $cx + $dx;
                $yy = $cy + $dy;
                if ($xx >= 0 && $xx < $size && $yy >= 0 && $yy < $size) {
                    $dist = max(abs($dx), abs($dy));
                    $dark = ($dist !== 2 && $dist !== 4);
                    $this->setFunctionModule($m, $fn, $xx, $yy, $dark);
                }
            }
        }
    }

    private function drawAlignment(array &$m, array &$fn, int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $dist = max(abs($dx), abs($dy));
                $this->setFunctionModule($m, $fn, $cx + $dx, $cy + $dy, $dist !== 1);
            }
        }
    }

    private function setFunctionModule(array &$m, array &$fn, int $x, int $y, bool $dark): void
    {
        $m[$y][$x] = $dark;
        $fn[$y][$x] = true;
    }

    private function drawCodewords(array &$m, array $fn, int $size, array $bits): void
    {
        $bitIdx = 0;
        $totalBits = count($bits);

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5;
            }
            for ($vert = 0; $vert < $size; $vert++) {
                for ($j = 0; $j < 2; $j++) {
                    $x = $right - $j;
                    $upward = ((($right + 1) & 2) === 0);
                    $y = $upward ? ($size - 1 - $vert) : $vert;
                    if (!$fn[$y][$x] && $bitIdx < $totalBits) {
                        $m[$y][$x] = ($bits[$bitIdx] === 1);
                        $bitIdx++;
                    }
                }
            }
        }
    }

    private function applyMask(array &$m, array $fn, int $size, int $mask): void
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($fn[$y][$x]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($x + $y) % 2) === 0,
                    1 => ($y % 2) === 0,
                    2 => ($x % 3) === 0,
                    3 => (($x + $y) % 3) === 0,
                    4 => ((intdiv($y, 2) + intdiv($x, 3)) % 2) === 0,
                    5 => (($x * $y) % 2 + ($x * $y) % 3) === 0,
                    6 => (((($x * $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    7 => (((($x + $y) % 2) + (($x * $y) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $m[$y][$x] = !$m[$y][$x];
                }
            }
        }
    }

    private function drawFormatBits(array &$m, array &$fn, int $size, int $mask): void
    {
        // EC Level M indicator bits = 00
        $data = (0 << 3) | $mask;
        $rem = $data;
        for ($i = 0; $i < 10; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 9) & 1) * 0x537);
        }
        $bits = (($data << 10) | $rem) ^ 0x5412;

        for ($i = 0; $i <= 5; $i++) {
            $m[$i][8] = (($bits >> $i) & 1) !== 0;
        }
        $m[7][8] = (($bits >> 6) & 1) !== 0;
        $m[8][8] = (($bits >> 7) & 1) !== 0;
        $m[8][7] = (($bits >> 8) & 1) !== 0;
        for ($i = 9; $i < 15; $i++) {
            $m[8][14 - $i] = (($bits >> $i) & 1) !== 0;
        }

        for ($i = 0; $i < 8; $i++) {
            $m[8][$size - 1 - $i] = (($bits >> $i) & 1) !== 0;
        }
        for ($i = 8; $i < 15; $i++) {
            $m[$size - 15 + $i][8] = (($bits >> $i) & 1) !== 0;
        }
        $m[$size - 8][8] = true;
    }

    private function drawVersionBits(array &$m, int $size, int $version): void
    {
        $rem = $version;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 11) & 1) * 0x1F25);
        }
        $bits = ($version << 12) | $rem;
        for ($i = 0; $i < 18; $i++) {
            $dark = (($bits >> $i) & 1) !== 0;
            $a = $size - 11 + ($i % 3);
            $b = intdiv($i, 3);
            $m[$b][$a] = $dark;
            $m[$a][$b] = $dark;
        }
    }

    private function computePenaltyScore(array $m, int $size): int
    {
        $score = 0;
        // Rule 1: horizontal/vertical 5+ consecutive modules
        for ($y = 0; $y < $size; $y++) {
            $run = 0;
            $prev = null;
            for ($x = 0; $x < $size; $x++) {
                $c = $m[$y][$x];
                $run = ($c === $prev) ? ($run + 1) : 1;
                if ($run === 5) {
                    $score += 3;
                } elseif ($run > 5) {
                    $score += 1;
                }
                $prev = $c;
            }
        }
        for ($x = 0; $x < $size; $x++) {
            $run = 0;
            $prev = null;
            for ($y = 0; $y < $size; $y++) {
                $c = $m[$y][$x];
                $run = ($c === $prev) ? ($run + 1) : 1;
                if ($run === 5) {
                    $score += 3;
                } elseif ($run > 5) {
                    $score += 1;
                }
                $prev = $c;
            }
        }
        // Rule 2: 2x2 uniform blocks
        for ($y = 0; $y < $size - 1; $y++) {
            for ($x = 0; $x < $size - 1; $x++) {
                $c = $m[$y][$x];
                if ($c === $m[$y][$x + 1] && $c === $m[$y + 1][$x] && $c === $m[$y + 1][$x + 1]) {
                    $score += 3;
                }
            }
        }
        // Rule 4: dark ratio deviation from 50%
        $dark = 0;
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($m[$y][$x]) {
                    $dark++;
                }
            }
        }
        $total = $size * $size;
        $k = (int) floor(abs(($dark * 20 / $total) - 10));
        $score += $k * 10;

        return $score;
    }
}
