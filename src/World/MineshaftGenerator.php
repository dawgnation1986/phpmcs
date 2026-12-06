<?php
declare(strict_types=1);

namespace PhpMc\World;

/**
 * 废弃矿井（原版 MapGenMineshaft 的思路，简化成「一条主巷道 + 若干横巷」）。
 *
 * 原版是一棵递归生长的小树：走廊会转弯、会分叉、会接房间和楼梯，
 * 而且可能跨好几个区块。这里限制在一个区块内，做一条主巷道加两条横巷 ——
 * 观感上足够认出「这是个矿井」，但不会跨区块，省掉一大堆接缝处理。
 *
 * 出现率照原版：1/100 的区块。
 */
final class MineshaftGenerator
{
    private const PLANKS = 5;
    private const FENCE = 85;
    private const RAIL = 66;
    private const AIR = 0;

    /**
     * @param callable $get function(int $x, int $y, int $z): int
     * @param callable $set function(int $x, int $y, int $z, int $id): void
     */
    public function __construct(
        private int $seed,
        private $get,
        private $set,
    ) {
    }

    public static function isMineshaftChunk(int $seed, int $cx, int $cz): bool
    {
        $rand = new JavaRandom($seed ^ ($cx * 341873128712) ^ ($cz * 132897987541));

        return $rand->nextIntBound(100) === 0;
    }

    public function build(int $cx, int $cz): void
    {
        $rand = new JavaRandom($this->seed ^ ($cx * 341873128712) ^ ($cz * 132897987541));

        // 主巷道高度：原版 10~40
        $y = 10 + $rand->nextIntBound(30);

        // 走向：0 = 沿 x，1 = 沿 z
        $alongX = $rand->nextIntBound(2) === 0;

        // 主巷道从区块一侧穿到另一侧
        $startZ = $alongX ? 2 + $rand->nextIntBound(12) : 0;
        $startX = $alongX ? 0 : 2 + $rand->nextIntBound(12);

        $len = 12 + $rand->nextIntBound(5);

        for ($i = 0; $i < $len; $i++) {
            $x = $alongX ? $i : $startX;
            $z = $alongX ? $startZ : $i;
            if ($x > 15 || $z > 15) {
                break;
            }

            // 巷道本体：3 宽 3 高
            for ($dx = -1; $dx <= 1; $dx++) {
                for ($dz = -1; $dz <= 1; $dz++) {
                    $lx = $x + $dx;
                    $lz = $z + $dz;
                    if ($lx < 0 || $lx > 15 || $lz < 0 || $lz > 15) {
                        continue;
                    }
                    for ($dy = 0; $dy <= 2; $dy++) {
                        ($this->set)($cx * 16 + $lx, $y + $dy, $cz * 16 + $lz, self::AIR);
                    }
                }
            }

            // 每 5 格一个支撑柱（两根木头）
            if ($i % 5 === 2) {
                for ($dy = 0; $dy <= 2; $dy++) {
                    ($this->set)($cx * 16 + $x - 1, $y + $dy, $cz * 16 + $z + 1, self::PLANKS);
                    ($this->set)($cx * 16 + $x + 1, $y + $dy, $cz * 16 + $z - 1, self::PLANKS);
                }
                // 顶上搭横梁
                ($this->set)($cx * 16 + $x - 1, $y + 2, $cz * 16 + $z + 1, self::PLANKS);
                ($this->set)($cx * 16 + $x + 1, $y + 2, $cz * 16 + $z - 1, self::PLANKS);
            }

            // 地面铺铁轨（每格一根）
            if ($i % 2 === 0) {
                $prev = $alongX ? $cz * 16 + $z + 0 : $cx * 16 + $x;
                ($this->set)($cx * 16 + $x, $y - 1, $cz * 16 + $z, self::RAIL);
            }
        }

        // 两条横巷
        for ($t = 0; $t < 2; $t++) {
            $bx = $alongX ? 3 + $rand->nextIntBound(10) : $startX;
            $bz = $alongX ? $startZ : 3 + $rand->nextIntBound(10);
            $dir = $rand->nextIntBound(4);
            $dx = [1, -1, 0, 0][$dir];
            $dz = [0, 0, 1, -1][$dir];

            for ($k = 0; $k < 6; $k++) {
                $lx = $bx + $dx * $k;
                $lz = $bz + $dz * $k;
                if ($lx < 0 || $lx > 15 || $lz < 0 || $lz > 15) {
                    break;
                }
                for ($w = -1; $w <= 1; $w++) {
                    $ax = $lx + ($dz !== 0 ? $w : 0);
                    $az = $lz + ($dx !== 0 ? $w : 0);
                    if ($ax < 0 || $ax > 15 || $az < 0 || $az > 15) {
                        continue;
                    }
                    for ($dy = 0; $dy <= 2; $dy++) {
                        ($this->set)($cx * 16 + $ax, $y + $dy, $cz * 16 + $az, self::AIR);
                    }
                }
            }
        }
    }
}
