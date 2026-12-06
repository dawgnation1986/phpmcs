<?php
declare(strict_types=1);

namespace PhpMc\World;

/**
 * 湖泊（原版 WorldGenLakes 的思路，按区块内局部坐标重写）。
 *
 * 原版是在 decorate 阶段拿一个随机坐标去挖坑，坑的范围可能跨区块；
 * 这里改成「每个区块自己判断要不要放湖、只放自己地里那部分」，
 * 跨区块的接缝用同一个种子派生，所以相邻区块的湖能接上。
 *
 * 分成三种：
 *   水湖   y 55~70，坑底铺沙
 *   岩浆湖 y 8~40，坑底铺石头
 *   冻湖   冷水群系的水湖，表面结冰
 */
final class LakeGenerator
{
    /** 判定用的盐，和别的装饰错开 */
    private const SALT = 0x1A4E5;

    /**
     * @param callable $get function(int $x, int $y, int $z): int
     * @param callable $set function(int $x, int $y, int $z, int $id): void
     * @param int[]    $biomes 16×16 群系（按 z*16+x）
     * @param int[]    $surface 16×16 地表高度
     */
    public function __construct(
        private int $seed,
        private $get,
        private $set,
        private array $biomes,
        private array $surface,
    ) {
    }

    public function decorate(int $chunkX, int $chunkZ): void
    {
        // 每 6 个区块左右来一个湖
        if (self::hash01($chunkX, $chunkZ, $this->seed ^ self::SALT) > 0.165) {
            return;
        }

        $rand = new JavaRandom($this->seed ^ ($chunkX * 341873128712) ^ ($chunkZ * 132897987541));

        // 湖心：区块内偏中间，避免切半
        $cx = 4 + $rand->nextIntBound(8);
        $cz = 4 + $rand->nextIntBound(8);

        $surf = $this->surface[$cz * 16 + $cx];
        if ($surf < 5 || $surf > 120) {
            return;
        }

        // 水湖要在地表附近，太高就是山顶倒水，太低会埋在地下
        // 岩浆湖：地表低于 55 就有机会，55~62 之间再抽一次 1/6
        $isLava = $surf < 55 || ($surf < 62 && $rand->nextIntBound(6) === 0);
        if (!$isLava && ($surf < 58 || $surf > 74)) {
            return;
        }

        // 岩浆湖不能开在海里：地表低于海平面说明这里本来就是水域，
        // 再铺一层岩浆就成了「海面上漂着一池岩浆」。之前就是这个现象。
        if ($isLava && $surf < 62) {
            return;
        }

        $biome = $this->biomes[$cz * 16 + $cx];
        $icy = in_array($biome, [10, 11, 12, 13, 26, 30, 31], true);

        // 原版：坑的大小 3~6 格半径，深度 2~4
        $rx = 3.0 + $rand->nextFloat() * 3.0;
        $rz = 3.0 + $rand->nextFloat() * 3.0;
        $ry = 2.0 + $rand->nextFloat() * 2.0;

        $cy = (int) round($surf - $ry * 0.4);
        $top = (int) round($cy + $ry);
        $bottom = max(2, (int) round($cy - $ry));

        $waterId = $isLava ? 11 : 9;

        for ($x = 0; $x < 16; $x++) {
            for ($z = 0; $z < 16; $z++) {
                $dx = ($x - $cx) / $rx;
                $dz = ($z - $cz) / $rz;
                $flat = $dx * $dx + $dz * $dz;
                if ($flat >= 1.0) {
                    continue;
                }

                for ($y = $bottom; $y <= $top; $y++) {
                    $dy = ($y - $cy) / $ry;
                    if ($flat + $dy * $dy >= 1.0) {
                        continue;
                    }

                    $here = ($this->get)($chunkX * 16 + $x, $y, $chunkZ * 16 + $z);
                    // 不挖空气、不挖水（已经在里头了）
                    if ($here === 0 || $here === 8 || $here === 9) {
                        continue;
                    }

                    // 坑底那层铺沙（岩浆湖铺石头）
                    if ($y === $bottom) {
                        ($this->set)($chunkX * 16 + $x, $y, $chunkZ * 16 + $z, $isLava ? 1 : 12);
                    } else {
                        ($this->set)($chunkX * 16 + $x, $y, $chunkZ * 16 + $z, $waterId);
                    }
                }

                // 水面结冰（冷水群系，只在最顶一层）
                if (!$isLava && $icy && $flat < 0.75) {
                    $topId = ($this->get)($chunkX * 16 + $x, $top, $chunkZ * 16 + $z);
                    if ($topId === 9) {
                        ($this->set)($chunkX * 16 + $x, $top, $chunkZ * 16 + $z, 79);
                    }
                }
            }
        }
    }

    private static function hash01(int $x, int $z, int $salt): float
    {
        $h = crc32($x . ':' . $z . ':' . $salt);
        if ($h < 0) {
            $h += 4294967296;
        }

        return $h / 4294967296.0;
    }
}
