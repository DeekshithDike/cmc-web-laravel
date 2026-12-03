<?php

namespace App\Support;

/**
 * QR Code bitmap rendered as SVG. Byte mode, versions 1–6, error correction L.
 * Enough for a custody deposit address. No network call.
 */
class QrSvg
{
    private const ECC_FORMAT = [
        1 => 0x77c4, 2 => 0x72f3, 3 => 0x7daa, 4 => 0x789d, 5 => 0x662f, 6 => 0x6318,
    ];

    private const VERSION_INFO = [
        1 => [19, 7],
        2 => [34, 10],
        3 => [55, 15],
        4 => [80, 20],
        5 => [108, 26],
        6 => [136, 18],
    ];

    public static function render(string $text): string
    {
        $bytes = array_values(unpack('C*', $text) ?: []);
        $version = 6;
        foreach (self::VERSION_INFO as $candidate => [$capacity]) {
            if (count($bytes) + 2 <= $capacity) {
                $version = $candidate;
                break;
            }
        }

        $size = 17 + ($version * 4);
        $modules = array_fill(0, $size, array_fill(0, $size, null));
        self::finder($modules, 0, 0);
        self::finder($modules, $size - 7, 0);
        self::finder($modules, 0, $size - 7);
        self::timing($modules, $size);
        if ($version > 1) {
            self::alignment($modules, $size);
        }
        for ($i = 0; $i < 8; $i++) {
            if ($modules[8][$i] === null) {
                $modules[8][$i] = false;
            }
            if ($modules[$i][8] === null) {
                $modules[$i][8] = false;
            }
            if ($modules[8][$size - 1 - $i] === null) {
                $modules[8][$size - 1 - $i] = false;
            }
            if ($modules[$size - 1 - $i][8] === null) {
                $modules[$size - 1 - $i][8] = false;
            }
        }
        $modules[$size - 8][8] = true;

        $data = self::pack($bytes, self::VERSION_INFO[$version][0], self::VERSION_INFO[$version][1]);
        self::place($modules, $data, $size);
        self::mask($modules, $size);
        self::format($modules, $size, self::ECC_FORMAT[$version] ?? self::ECC_FORMAT[1]);

        $rects = '';
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($modules[$y][$x]) {
                    $rects .= '<rect x="'.$x.'" y="'.$y.'" width="1" height="1"/>';
                }
            }
        }

        $dim = $size + 8;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="-4 -4 '.$dim.' '.$dim.'" role="img" aria-label="Deposit address QR">'
            .'<rect x="-4" y="-4" width="'.$dim.'" height="'.$dim.'" fill="#fff"/>'
            .'<g fill="#111827">'.$rects.'</g></svg>';
    }

    /**
     * @param  array<int, array<int, bool|null>>  $modules
     */
    private static function finder(array &$modules, int $x, int $y): void
    {
        for ($dy = -1; $dy <= 7; $dy++) {
            for ($dx = -1; $dx <= 7; $dx++) {
                $xx = $x + $dx;
                $yy = $y + $dy;
                if (! isset($modules[$yy][$xx]) && ($yy < 0 || $xx < 0 || $yy >= count($modules))) {
                    continue;
                }
                if ($yy < 0 || $xx < 0 || $yy >= count($modules) || $xx >= count($modules)) {
                    continue;
                }
                $on = $dx >= 0 && $dx <= 6 && $dy >= 0 && $dy <= 6
                    && ($dx === 0 || $dx === 6 || $dy === 0 || $dy === 6 || ($dx >= 2 && $dx <= 4 && $dy >= 2 && $dy <= 4));
                $modules[$yy][$xx] = $on;
            }
        }
    }

    /**
     * @param  array<int, array<int, bool|null>>  $modules
     */
    private static function timing(array &$modules, int $size): void
    {
        for ($i = 8; $i < $size - 8; $i++) {
            $modules[6][$i] = $i % 2 === 0;
            $modules[$i][6] = $i % 2 === 0;
        }
    }

    /**
     * @param  array<int, array<int, bool|null>>  $modules
     */
    private static function alignment(array &$modules, int $size): void
    {
        $c = $size - 7;
        for ($dy = -2; $dy <= 2; $dy++) {
            for ($dx = -2; $dx <= 2; $dx++) {
                $modules[$c + $dy][$c + $dx] = max(abs($dx), abs($dy)) !== 1;
            }
        }
    }

    /**
     * @param  list<int>  $bytes
     * @return list<int>
     */
    private static function pack(array $bytes, int $capacity, int $ecc): array
    {
        $bits = [0, 1, 0, 0];
        $len = count($bytes);
        for ($i = 7; $i >= 0; $i--) {
            $bits[] = ($len >> $i) & 1;
        }
        foreach ($bytes as $byte) {
            for ($i = 7; $i >= 0; $i--) {
                $bits[] = ($byte >> $i) & 1;
            }
        }
        $max = $capacity * 8;
        $terminator = min(4, $max - count($bits));
        for ($i = 0; $i < $terminator; $i++) {
            $bits[] = 0;
        }
        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }
        $pad = [0xEC, 0x11];
        $pi = 0;
        while (count($bits) < ($capacity - $ecc) * 8) {
            foreach ([7, 6, 5, 4, 3, 2, 1, 0] as $shift) {
                $bits[] = ($pad[$pi] >> $shift) & 1;
            }
            $pi ^= 1;
        }

        $data = [];
        for ($i = 0; $i < count($bits); $i += 8) {
            $value = 0;
            for ($b = 0; $b < 8; $b++) {
                $value = ($value << 1) | ($bits[$i + $b] ?? 0);
            }
            $data[] = $value;
        }
        while (count($data) < $capacity) {
            $data[] = 0;
        }

        return $data;
    }

    /**
     * @param  array<int, array<int, bool|null>>  $modules
     * @param  list<int>  $data
     */
    private static function place(array &$modules, array $data, int $size): void
    {
        $bitCount = count($data) * 8;
        $i = 0;
        $up = true;
        for ($x = $size - 1; $x > 0; $x -= 2) {
            if ($x === 6) {
                $x--;
            }
            for ($y = 0; $y < $size; $y++) {
                $yy = $up ? $size - 1 - $y : $y;
                foreach ([$x, $x - 1] as $xx) {
                    if ($modules[$yy][$xx] !== null) {
                        continue;
                    }
                    $on = false;
                    if ($i < $bitCount) {
                        $on = (($data[intdiv($i, 8)] >> (7 - ($i % 8))) & 1) === 1;
                    }
                    $modules[$yy][$xx] = $on;
                    $i++;
                }
            }
            $up = ! $up;
        }
    }

    /**
     * @param  array<int, array<int, bool|null>>  $modules
     */
    private static function mask(array &$modules, int $size): void
    {
        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if (($x + $y) % 2 === 0 && self::isData($modules, $x, $y, $size)) {
                    $modules[$y][$x] = ! $modules[$y][$x];
                }
            }
        }
    }

    /**
     * @param  array<int, array<int, bool|null>>  $modules
     */
    private static function isData(array $modules, int $x, int $y, int $size): bool
    {
        if ($y <= 8 && $x <= 8) {
            return false;
        }
        if ($y <= 8 && $x >= $size - 8) {
            return false;
        }
        if ($y >= $size - 8 && $x <= 8) {
            return false;
        }
        if ($y === 6 || $x === 6) {
            return false;
        }

        return $modules[$y][$x] !== null;
    }

    /**
     * @param  array<int, array<int, bool|null>>  $modules
     */
    private static function format(array &$modules, int $size, int $format): void
    {
        $bits = [];
        for ($i = 0; $i < 15; $i++) {
            $bits[] = (($format >> $i) & 1) === 1;
        }
        $positions = [
            [8, 0], [8, 1], [8, 2], [8, 3], [8, 4], [8, 5], [8, 7], [8, 8],
            [7, 8], [5, 8], [4, 8], [3, 8], [2, 8], [1, 8], [0, 8],
        ];
        foreach ($positions as $i => [$y, $x]) {
            $modules[$y][$x] = $bits[14 - $i] ?? false;
        }
    }
}
