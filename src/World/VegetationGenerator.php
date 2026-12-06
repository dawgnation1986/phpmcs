<?php
declare(strict_types=1);

namespace PhpMc\World;

/**
 * 小植被：睡莲、南瓜、藤蔓、蘑菇。
 *
 * 原版这些东西分散在 WorldGenFlowers / WorldGenPumpkin / WorldGenVines /
 * WorldGenLilyPad 里，各自在 decorate 阶段跑一遍。这里合成一个类，
 * 因为它们的逻辑都很短，分开反而多三个文件。
 *
 * 统一约定：用哈希（而不是共享的 JavaRandom）决定位置，这样每个区块
 * 的植被只由 (seed, chunkX, chunkZ) 决定，不受其他装饰的调用顺序影响。
 */
final class VegetationGenerator
{
    private const SALT_LILY = 0x7176;
    private const SALT_PUMP = 0x9B21;
    private const SALT_VINE = 0x3D4C;
    private const SALT_MUSH = 0x8A5F;

    /**
     * @param callable $get function(int $x, int $y, int $z): int
     * @param callable $set function(int $x, int $y, int $z, int $id): void
     * @param int[]    $biomes 16×16
     * @param int[]    $surface 16×16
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
        $this->lilyPads($chunkX, $chunkZ);
        $this->pumpkins($chunkX, $chunkZ);
        $this->vines($chunkX, $chunkZ);
        $this->mushrooms($chunkX, $chunkZ);
    }

    /** 睡莲：沼泽水面，原版每区块 4 次尝试 */
    private function lilyPads(int $cx, int $cz): void
    {
        for ($t = 0; $t < 4; $t++) {
            $r1 = self::hash01($cx, $cz, $this->seed ^ (self::SALT_LILY + $t * 3));
            $r2 = self::hash01($cx, $cz, $this->seed ^ (self::SALT_LILY + $t * 3 + 1));
            if ($r1 > 0.35) {
                continue;
            }
            $x = (int) floor($r2 * 16);
            $z = (int) floor(self::hash01($cx, $cz, $this->seed ^ (self::SALT_LILY + $t * 3 + 2)) * 16);
            $idx = $z * 16 + $x;

            if (!in_array($this->biomes[$idx], [6, 1], true)) {
                continue;   // 沼泽 / 平原（原版平原也有少量）
            }

            // 从地表往上找第一格水
            $top = min(255, $this->surface[$idx] + 3);
            for ($y = $top; $y > 55; $y--) {
                $id = ($this->get)($cx * 16 + $x, $y, $cz * 16 + $z);
                if ($id === 9) {
                    if (($this->get)($cx * 16 + $x, $y + 1, $cz * 16 + $z) === 0) {
                        ($this->set)($cx * 16 + $x, $y + 1, $cz * 16 + $z, 111);
                    }
                    break;
                }
                if ($id !== 0 && $id !== 9) {
                    break;
                }
            }
        }
    }

    /** 南瓜：平原/森林的草地上，原版每区块 10 次尝试、命中率约 1/32 */
    private function pumpkins(int $cx, int $cz): void
    {
        for ($t = 0; $t < 3; $t++) {
            $r = self::hash01($cx, $cz, $this->seed ^ (self::SALT_PUMP + $t * 2));
            if ($r > 0.09) {
                continue;
            }
            $x = (int) floor(self::hash01($cx, $cz, $this->seed ^ (self::SALT_PUMP + $t * 2 + 1)) * 16);
            $z = (int) floor(self::hash01($cx, $cz, $this->seed ^ (self::SALT_PUMP + $t * 2 + 2)) * 16);
            $idx = $z * 16 + $x;
            $h = $this->surface[$idx];

            if (!in_array($this->biomes[$idx], [1, 4, 5, 3, 27], true)) {
                continue;   // 平原/森林/桦木林/山地边/桦木林山丘
            }
            if (($this->get)($cx * 16 + $x, $h, $cz * 16 + $z) !== 2) {
                continue;   // 只长在草上
            }
            if (($this->get)($cx * 16 + $x, $h + 1, $cz * 16 + $z) !== 0) {
                continue;
            }
            ($this->set)($cx * 16 + $x, $h + 1, $cz * 16 + $z, 86);
        }
    }

    /** 藤蔓：丛林树冠下沿垂下来，原版 50 次尝试 */
    private function vines(int $cx, int $cz): void
    {
        for ($t = 0; $t < 6; $t++) {
            $r = self::hash01($cx, $cz, $this->seed ^ (self::SALT_VINE + $t * 3));
            if ($r > 0.22) {
                continue;
            }
            $x = (int) floor(self::hash01($cx, $cz, $this->seed ^ (self::SALT_VINE + $t * 3 + 1)) * 16);
            $z = (int) floor(self::hash01($cx, $cz, $this->seed ^ (self::SALT_VINE + $t * 3 + 2)) * 16);
            $idx = $z * 16 + $x;

            if (!in_array($this->biomes[$idx], [21, 22, 23], true)) {
                continue;   // 丛林三兄弟
            }

            // 从上往下找第一片叶子，叶子正下方挂藤
            $wx = $cx * 16 + $x;
            $wz = $cz * 16 + $z;
            for ($y = min(255, $this->surface[$idx] + 24); $y > $this->surface[$idx]; $y--) {
                if (($this->get)($wx, $y, $wz) === 18) {
                    $len = 2 + ($t % 3);
                    for ($d = 1; $d <= $len; $d++) {
                        if (($this->get)($wx, $y - $d, $wz) === 0) {
                            ($this->set)($wx, $y - $d, $wz, 106);
                        } else {
                            break;
                        }
                    }
                    break;
                }
            }
        }
    }

    /** 蘑菇：蘑菇岛成片长，其他群系只在暗处零星出 */
    private function mushrooms(int $cx, int $cz): void
    {
        for ($t = 0; $t < 8; $t++) {
            $r = self::hash01($cx, $cz, $this->seed ^ (self::SALT_MUSH + $t * 2));
            $x = (int) floor(self::hash01($cx, $cz, $this->seed ^ (self::SALT_MUSH + $t * 2 + 1)) * 16);
            $z = (int) floor(self::hash01($cx, $cz, $this->seed ^ (self::SALT_MUSH + $t * 2 + 2)) * 16);
            $idx = $z * 16 + $x;
            $isMushroomIsland = $this->biomes[$idx] === 14;
            $isDark = $this->biomes[$idx] === 6 || $this->biomes[$idx] === 32 || $this->biomes[$idx] === 33;

            if (!$isMushroomIsland && (!$isDark || $r > 0.35)) {
                continue;
            }

            $wx = $cx * 16 + $x;
            $wz = $cz * 16 + $z;

            // 地表一格或地下暗处
            $h = $this->surface[$idx];
            $spots = [$h + 1];
            for ($d = 1; $d <= 6; $d++) {
                $spots[] = $h - $d;
            }

            foreach ($spots as $y) {
                if ($y < 1 || $y > 254) {
                    continue;
                }
                if (($this->get)($wx, $y, $wz) !== 0) {
                    continue;
                }
                $below = ($this->get)($wx, $y - 1, $wz);
                if ($below !== 1 && $below !== 3 && $below !== 2 && $below !== 110) {
                    continue;
                }
                ($this->set)($wx, $y, $wz, ($t % 2 === 0) ? 39 : 40);   // 棕 / 红蘑菇
                break;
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
