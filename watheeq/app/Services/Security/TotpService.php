<?php

namespace App\Services\Security;

/**
 * Pure-PHP RFC 6238 TOTP (Time-based One-Time Password) + RFC 4648 Base32 +
 * Recovery Codes + Offline Local QR Code SVG Generator.
 *
 * 100% free, zero subscriptions, zero external API calls, zero SMS costs,
 * compatible with Google Authenticator, Microsoft Authenticator, Apple Passwords, and Authy.
 */
class TotpService
{
    private const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /**
     * Generate a cryptographically random 160-bit (32-char Base32) TOTP secret.
     */
    public static function generateSecret(int $bytes = 20): string
    {
        return self::base32Encode(random_bytes($bytes));
    }

    /**
     * Format a Base32 secret into 4-character groups for easy manual entry.
     */
    public static function formatSecret(string $secret): string
    {
        return trim(chunk_split(strtoupper($secret), 4, ' '));
    }

    /**
     * Build the standard otpauth:// URI scanned by authenticator apps.
     */
    public static function otpauthUri(string $issuer, string $accountLabel, string $secret): string
    {
        $cleanIssuer = rawurlencode($issuer);
        $cleanLabel = rawurlencode($issuer . ':' . $accountLabel);

        return "otpauth://totp/{$cleanLabel}?secret={$secret}&issuer={$cleanIssuer}&algorithm=SHA1&digits=6&period=30";
    }

    /**
     * Compute the 6-digit TOTP code for a given Base32 secret and Unix timestamp.
     */
    public static function getCode(string $secret, ?int $timestamp = null, int $period = 30, int $digits = 6): string
    {
        $time = $timestamp ?? time();
        $counter = intdiv($time, $period);
        $key = self::base32Decode($secret);

        // Pack 64-bit big-endian counter
        $binCounter = pack('N*', 0) . pack('N*', $counter);
        $hash = hash_hmac('sha1', $binCounter, $key, true);

        // RFC 4226 dynamic truncation
        $offset = ord($hash[19]) & 0x0F;
        $binary = ((ord($hash[$offset]) & 0x7F) << 24)
            | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8)
            | (ord($hash[$offset + 3]) & 0xFF);

        $mod = 10 ** $digits;

        return str_pad((string) ($binary % $mod), $digits, '0', STR_PAD_LEFT);
    }

    /**
     * Constant-time TOTP verification allowing +/- $window 30-second steps for clock drift.
     */
    public static function verifyCode(string $secret, string $code, int $window = 1, ?int $timestamp = null): bool
    {
        $clean = preg_replace('/\D+/', '', trim($code));
        if (strlen($clean) !== 6) {
            return false;
        }

        $now = $timestamp ?? time();
        for ($i = -$window; $i <= $window; $i++) {
            $expected = self::getCode($secret, $now + ($i * 30));
            if (hash_equals($expected, $clean)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Generate 8 single-use emergency recovery codes (e.g., ABCD-1234) and their SHA-256 hashes.
     *
     * @return array{plain: array<int,string>, hashed: array<int,string>}
     */
    public static function generateRecoveryCodes(int $count = 8): array
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $plain = [];
        $hashed = [];

        for ($i = 0; $i < $count; $i++) {
            $part1 = '';
            $part2 = '';
            for ($j = 0; $j < 4; $j++) {
                $part1 .= $chars[random_int(0, strlen($chars) - 1)];
                $part2 .= $chars[random_int(0, strlen($chars) - 1)];
            }
            $code = "{$part1}-{$part2}";
            $plain[] = $code;
            $hashed[] = hash('sha256', strtoupper($code));
        }

        return ['plain' => $plain, 'hashed' => $hashed];
    }

    /**
     * Check and consume a recovery code. Returns updated remaining hashes array if matched, or null.
     *
     * @param  array<int,string>  $storedHashes
     * @return array<int,string>|null
     */
    public static function consumeRecoveryCode(array $storedHashes, string $input): ?array
    {
        $normalized = strtoupper(trim($input));
        if (!preg_match('/^[A-Z0-9]{4}-[A-Z0-9]{4}$/', $normalized)) {
            return null;
        }
        $inputHash = hash('sha256', $normalized);

        foreach ($storedHashes as $idx => $h) {
            if (is_string($h) && hash_equals($h, $inputHash)) {
                unset($storedHashes[$idx]);
                return array_values($storedHashes);
            }
        }

        return null;
    }

    public static function base32Encode(string $data): string
    {
        if ($data === '') {
            return '';
        }
        $bits = '';
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $chunk = str_pad($chunk, 5, '0', STR_PAD_RIGHT);
            $out .= self::BASE32_ALPHABET[bindec($chunk)];
        }
        return $out;
    }

    public static function base32Decode(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[^A-Z2-7]/', '', $b32));
        $bits = '';
        $len = strlen($b32);
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos(self::BASE32_ALPHABET, $b32[$i]);
            if ($pos === false) {
                continue;
            }
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }
        return $out;
    }

    /**
     * Render a 100% offline, scannable ISO/IEC 18004 QR Code SVG (Byte mode, ECC-L, Version 1..20).
     * Never sends the TOTP secret or invoice TLV to any external server!
     */
    public static function renderQrSvg(string $text, int $size = 200): string
    {
        $matrix = self::buildQrMatrix($text);
        $n = count($matrix);
        $quiet = 4;
        $total = $n + ($quiet * 2);

        $paths = [];
        for ($y = 0; $y < $n; $y++) {
            for ($x = 0; $x < $n; $x++) {
                if ($matrix[$y][$x] === 1) {
                    $px = $x + $quiet;
                    $py = $y + $quiet;
                    $paths[] = "M{$px},{$py}h1v1h-1z";
                }
            }
        }

        $d = implode('', $paths);
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $total . ' ' . $total . '" width="' . $size . '" height="' . $size . '" shape-rendering="crispEdges">'
            . '<rect width="100%" height="100%" fill="#ffffff"/>'
            . '<path d="' . $d . '" fill="#111827"/>'
            . '</svg>';
    }

    /**
     * Minimal ISO/IEC 18004 QR Code matrix builder (Byte mode, EC level L, Versions 1–20 up to 858 bytes).
     *
     * @return array<int, array<int, int>>
     */
    private static function buildQrMatrix(string $data): array
    {
        // Version => [totalCodewords, ecPerBlock, numBlocks, alignPositions]
        // ISO/IEC 18004 Table 7 & Annex E (EC Level L, Versions 1..20)
        $specs = [
            1  => [26,    7, 1, []],
            2  => [44,   10, 1, [6, 18]],
            3  => [70,   15, 1, [6, 22]],
            4  => [100,  20, 1, [6, 26]],
            5  => [134,  26, 1, [6, 30]],
            6  => [172,  18, 2, [6, 34]],
            7  => [196,  20, 2, [6, 22, 38]],
            8  => [242,  24, 2, [6, 24, 42]],
            9  => [292,  30, 2, [6, 26, 46]],
            10 => [346,  18, 4, [6, 28, 50]],
            11 => [404,  20, 4, [6, 30, 54]],
            12 => [466,  24, 4, [6, 32, 58]],
            13 => [532,  26, 4, [6, 34, 62]],
            14 => [581,  30, 4, [6, 26, 46, 66]],
            15 => [655,  22, 6, [6, 26, 48, 70]],
            16 => [733,  24, 6, [6, 26, 50, 74]],
            17 => [815,  28, 6, [6, 30, 54, 78]],
            18 => [901,  30, 6, [6, 30, 56, 82]],
            19 => [991,  28, 7, [6, 30, 58, 86]],
            20 => [1085, 28, 8, [6, 34, 62, 90]],
        ];

        $bytes = array_values(unpack('C*', $data) ?: []);
        $len = count($bytes);

        $ver = null;
        foreach ($specs as $v => [$totCw, $ecCw, $blocks]) {
            $dataCw = $totCw - ($ecCw * $blocks);
            $lenBits = $v <= 9 ? 8 : 16;
            $capBytes = intdiv(($dataCw * 8) - 4 - $lenBits, 8);
            if ($len <= $capBytes) {
                $ver = $v;
                break;
            }
        }

        if ($ver === null) {
            throw new \InvalidArgumentException("QR payload length ({$len} bytes) exceeds Version 20 EC-L capacity.");
        }

        [$totCw, $ecPerBlock, $numBlocks, $align] = $specs[$ver];
        $dataCwCount = $totCw - ($ecPerBlock * $numBlocks);

        // Build bit stream: Mode=0100 (Byte), CharCount, Payload, Terminator, Padding
        $bits = '0100' . str_pad(decbin($len), $ver <= 9 ? 8 : 16, '0', STR_PAD_LEFT);
        foreach ($bytes as $b) {
            $bits .= str_pad(decbin($b), 8, '0', STR_PAD_LEFT);
        }
        $maxBits = $dataCwCount * 8;
        $bits .= str_repeat('0', min(4, $maxBits - strlen($bits)));
        while (strlen($bits) % 8 !== 0) {
            $bits .= '0';
        }
        $pad = ['11101100', '00010001'];
        $pi = 0;
        while (strlen($bits) < $maxBits) {
            $bits .= $pad[$pi % 2];
            $pi++;
        }

        $dataCws = [];
        for ($i = 0; $i < $maxBits; $i += 8) {
            $dataCws[] = bindec(substr($bits, $i, 8));
        }

        // Split data codewords into RS blocks (handles unequal groups like V10)
        $shortBlocks = $numBlocks - ($dataCwCount % $numBlocks);
        $shortLen = intdiv($dataCwCount, $numBlocks);
        $dataBlocks = [];
        $ecBlocks = [];
        $pos = 0;
        for ($b = 0; $b < $numBlocks; $b++) {
            $bLen = $b < $shortBlocks ? $shortLen : ($shortLen + 1);
            $chunk = array_slice($dataCws, $pos, $bLen);
            $pos += $bLen;
            $dataBlocks[] = $chunk;
            $ecBlocks[] = self::rsCompute($chunk, $ecPerBlock);
        }

        // Interleave data then EC codewords
        $finalCws = [];
        $maxDataLen = $shortLen + ($dataCwCount % $numBlocks > 0 ? 1 : 0);
        for ($i = 0; $i < $maxDataLen; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                if (isset($dataBlocks[$b][$i])) {
                    $finalCws[] = $dataBlocks[$b][$i];
                }
            }
        }
        for ($i = 0; $i < $ecPerBlock; $i++) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $finalCws[] = $ecBlocks[$b][$i];
            }
        }

        // Initialize matrix: -1 = empty, 0 = light, 1 = dark
        $size = 17 + (4 * $ver);
        $m = array_fill(0, $size, array_fill(0, $size, -1));
        $func = array_fill(0, $size, array_fill(0, $size, false));

        // Finder patterns + separators
        self::placeFinder($m, $func, 0, 0);
        self::placeFinder($m, $func, $size - 7, 0);
        self::placeFinder($m, $func, 0, $size - 7);

        // Timing patterns
        for ($i = 8; $i < $size - 8; $i++) {
            $vBit = ($i % 2 === 0) ? 1 : 0;
            $m[6][$i] = $vBit;
            $func[6][$i] = true;
            $m[$i][6] = $vBit;
            $func[$i][6] = true;
        }

        // Alignment patterns: exclude ONLY the 3 finder corners so V7–V20 draw alignment
        // patterns centered on timing row/col 6 cleanly (ISO/IEC 18004).
        $alignCount = count($align);
        foreach ($align as $iy => $cy) {
            foreach ($align as $ix => $cx) {
                if (
                    ($ix === 0 && $iy === 0)
                    || ($ix === $alignCount - 1 && $iy === 0)
                    || ($ix === 0 && $iy === $alignCount - 1)
                ) {
                    continue;
                }
                for ($dy = -2; $dy <= 2; $dy++) {
                    for ($dx = -2; $dx <= 2; $dx++) {
                        $dist = max(abs($dx), abs($dy));
                        $m[$cy + $dy][$cx + $dx] = ($dist === 2 || $dist === 0) ? 1 : 0;
                        $func[$cy + $dy][$cx + $dx] = true;
                    }
                }
            }
        }

        // Reserve format info + dark module
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $func[8][$i] = true;
                $func[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $func[8][$size - 1 - $i] = true;
            $func[$size - 1 - $i][8] = true;
        }
        $m[$size - 8][8] = 1;
        $func[$size - 8][8] = true;

        // Version info (V7..V10)
        if ($ver >= 7) {
            $vBits = self::versionInfoBits($ver);
            for ($i = 0; $i < 18; $i++) {
                $bit = ($vBits >> $i) & 1;
                $a = intdiv($i, 3);
                $b = $size - 11 + ($i % 3);
                $m[$a][$b] = $bit;
                $func[$a][$b] = true;
                $m[$b][$a] = $bit;
                $func[$b][$a] = true;
            }
        }

        // Place data bits (Mask 0: (row + col) % 2 === 0)
        $bitStream = '';
        foreach ($finalCws as $cw) {
            $bitStream .= str_pad(decbin($cw), 8, '0', STR_PAD_LEFT);
        }
        $bitIdx = 0;
        $bitTotal = strlen($bitStream);
        $up = true;
        for ($col = $size - 1; $col >= 1; $col -= 2) {
            if ($col === 6) {
                $col = 5;
            }
            for ($step = 0; $step < $size; $step++) {
                $row = $up ? ($size - 1 - $step) : $step;
                for ($cOff = 0; $cOff < 2; $cOff++) {
                    $c = $col - $cOff;
                    if ($func[$row][$c]) {
                        continue;
                    }
                    $bit = ($bitIdx < $bitTotal && $bitStream[$bitIdx] === '1') ? 1 : 0;
                    $bitIdx++;
                    if ((($row + $c) % 2) === 0) {
                        $bit ^= 1;
                    }
                    $m[$row][$c] = $bit;
                }
            }
            $up = !$up;
        }

        // Write Format Information for EC Level L (01) + Mask 0 (000) -> 01000 -> 0x77C4 (15 bits)
        $fmt = 0x77C4;
        for ($i = 0; $i <= 5; $i++) {
            $m[8][$i] = ($fmt >> (14 - $i)) & 1;
        }
        $m[8][7] = ($fmt >> 8) & 1;
        $m[8][8] = ($fmt >> 7) & 1;
        $m[7][8] = ($fmt >> 6) & 1;
        for ($i = 0; $i <= 5; $i++) {
            $m[5 - $i][8] = ($fmt >> (5 - $i)) & 1;
        }
        for ($i = 0; $i < 8; $i++) {
            $m[8][$size - 1 - $i] = ($fmt >> $i) & 1;
        }
        for ($i = 0; $i < 7; $i++) {
            $m[$size - 1 - $i][8] = ($fmt >> (14 - $i)) & 1;
        }

        return $m;
    }

    private static function placeFinder(array &$m, array &$func, int $ox, int $oy): void
    {
        $size = count($m);
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $x = $ox + $dx;
                $y = $oy + $dy;
                if ($x < 0 || $y < 0 || $x >= $size || $y >= $size) {
                    continue;
                }
                $inOuter = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6;
                $isDark = $inOuter && (
                    $dx === 0 || $dx === 6 || $dy === 0 || $dy === 6
                    || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4)
                );
                $m[$y][$x] = $isDark ? 1 : 0;
                $func[$y][$x] = true;
            }
        }
    }

    private static function versionInfoBits(int $ver): int
    {
        $rem = $ver;
        for ($i = 0; $i < 12; $i++) {
            $rem = ($rem << 1) ^ ((($rem >> 11) & 1) * 0x1F25);
        }
        return ($ver << 12) | $rem;
    }

    /** @return array<int,int> */
    private static function rsCompute(array $data, int $ecCount): array
    {
        $gen = [1];
        $root = 1;
        for ($i = 0; $i < $ecCount; $i++) {
            $next = array_fill(0, count($gen) + 1, 0);
            for ($j = 0; $j < count($gen); $j++) {
                $next[$j] ^= $gen[$j];
                $next[$j + 1] ^= self::gfMul($gen[$j], $root);
            }
            $gen = $next;
            $root = self::gfMul($root, 2);
        }

        $res = array_fill(0, $ecCount, 0);
        foreach ($data as $b) {
            $factor = $b ^ array_shift($res);
            $res[] = 0;
            for ($i = 0; $i < $ecCount; $i++) {
                $res[$i] ^= self::gfMul($gen[$i + 1], $factor);
            }
        }
        return $res;
    }

    private static function gfMul(int $a, int $b): int
    {
        $p = 0;
        for ($i = 0; $i < 8; $i++) {
            if (($b & 1) !== 0) {
                $p ^= $a;
            }
            $hi = $a & 0x80;
            $a = ($a << 1) & 0xFF;
            if ($hi !== 0) {
                $a ^= 0x1D; // GF(256) primitive polynomial 0x11D
            }
            $b >>= 1;
        }
        return $p;
    }
}
