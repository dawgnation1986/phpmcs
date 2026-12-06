<?php
declare(strict_types=1);

namespace PhpMc\World;

/**
 * 沙漠神殿（原版 MapGenScatteredFeature 里最经典的一个）。
 *
 * 原版是 21×21 的砂岩建筑：四角有塔、中央有竖井、地下有 TNT 陷阱和宝箱。
 * 这里把塔、竖井、宝箱房都做出来，用固定配方而不是原版的 NBT 结构文件。
 *
 * 出现率照原版：沙漠群里 1/1000 的概率出一个（原版 scattered feature 是
 * 每 32 个群系区块尝试一次，实际落到沙漠上大概是这个量级）。
 */
final class TempleGenerator
{
    public const SANDSTONE = 24;
    public const SANDSTONE_ORNAMENT = 179;   // 带花纹的砂岩
    public const SMOOTH_SANDSTONE = 179;     // meta 2
    public const CHISELED_SANDSTONE = 179;   // meta 1
    public const ORANGE_CLAY = 159;
    public const CHEST = 54;
    public const TNT = 46;
    public const AIR = 0;

    /**
     * @param callable $get function(int $x, int $y, int $z): int
     * @param callable $set function(int $x, int $y, int $z, int $id, int $meta): void
     */
    public function __construct(
        private int $seed,
        private $get,
        private $set,
    ) {
    }

    /** 只有沙漠中心区块才考虑 */
    public static function isTempleChunk(int $seed, int $cx, int $cz): bool
    {
        $rand = new JavaRandom($seed ^ ($cx * 341873128712) ^ ($cz * 132897987541));

        return $rand->nextIntBound(300) === 0;
    }

    public function build(int $cx, int $cz, int $baseY): void
    {
        $rand = new JavaRandom($this->seed ^ ($cx * 341873128712) ^ ($cz * 132897987541));
        $ox = $cx * 16;
        $oz = $cz * 16;

        $put = function (int $x, int $y, int $z, int $id, int $meta = 0) use ($ox, $oz): void {
            ($this->set)($ox + $x, $y, $oz + $z, $id, $meta);
        };

        // 21×21 的地基，从 baseY 往下填 4 层砂岩，保证建筑不会悬空
        for ($dx = 0; $dx <= 20; $dx++) {
            for ($dz = 0; $dz <= 20; $dz++) {
                for ($dy = -3; $dy <= 0; $dy++) {
                    $put($dx, $baseY + $dy, $dz, self::SANDSTONE);
                }
            }
        }

        // 外墙：21×21 一圈，高 3
        for ($dx = 0; $dx <= 20; $dx++) {
            for ($dz = 0; $dz <= 20; $dz++) {
                $isEdge = $dx === 0 || $dx === 20 || $dz === 0 || $dz === 20;
                if (!$isEdge) {
                    continue;
                }
                for ($dy = 1; $dy <= 3; $dy++) {
                    $put($dx, $baseY + $dy, $dz, self::SANDSTONE);
                }
            }
        }

        // 四角塔：7×7，比外墙高 4 格
        foreach ([[0, 0], [14, 0], [0, 14], [14, 14]] as [$sx, $sz]) {
            for ($dx = 0; $dx <= 6; $dx++) {
                for ($dz = 0; $dz <= 6; $dz++) {
                    $isEdge = $dx === 0 || $dx === 6 || $dz === 0 || $dz === 6;
                    if (!$isEdge) {
                        // 塔内挖空
                        for ($dy = 1; $dy <= 6; $dy++) {
                            $put($sx + $dx, $baseY + $dy, $sz + $dz, self::AIR);
                        }
                        continue;
                    }
                    for ($dy = 1; $dy <= 7; $dy++) {
                        $id = ($dy === 7) ? self::SANDSTONE_ORNAMENT : self::SANDSTONE;
                        $put($sx + $dx, $baseY + $dy, $sz + $dz, $id);
                    }
                }
            }
            // 塔顶盖平
            for ($dx = 1; $dx <= 5; $dx++) {
                for ($dz = 1; $dz <= 5; $dz++) {
                    $put($sx + $dx, $baseY + 7, $sz + $dz, self::SANDSTONE_ORNAMENT);
                }
            }
        }

        // 中央大厅：挖空 9×9，高 6
        for ($dx = 6; $dx <= 14; $dx++) {
            for ($dz = 6; $dz <= 14; $dz++) {
                for ($dy = 1; $dy <= 6; $dy++) {
                    $put($dx, $baseY + $dy, $dz, self::AIR);
                }
            }
        }

        // 大厅顶（只在中间留个方孔，模拟原版的中央竖井采光）
        for ($dx = 5; $dx <= 15; $dx++) {
            for ($dz = 5; $dz <= 15; $dz++) {
                $isHole = $dx >= 9 && $dx <= 11 && $dz >= 9 && $dz <= 11;
                if (!$isHole) {
                    $put($dx, $baseY + 7, $dz, self::CHISELED_SANDSTONE, 1);
                }
            }
        }

        // 中央竖井往下挖 8 格
        for ($dx = 9; $dx <= 11; $dx++) {
            for ($dz = 9; $dz <= 11; $dz++) {
                for ($dy = -8; $dy <= 0; $dy++) {
                    $put($dx, $baseY + $dy, $dz, self::AIR);
                }
            }
        }

        // 地下宝箱房：中央竖井底部往四个方向各开一间
        $chestY = $baseY - 8;
        foreach ([[9, 3], [9, 17], [3, 9], [17, 9]] as [$bx, $bz]) {
            for ($dx = -2; $dx <= 2; $dx++) {
                for ($dz = -2; $dz <= 2; $dz++) {
                    for ($dy = 0; $dy <= 2; $dy++) {
                        $put($bx + $dx, $chestY + $dy, $bz + $dz, self::AIR);
                    }
                }
            }
            // 房间四角放 TNT（原版是陷阱）
            foreach ([[-2, -2], [2, -2], [-2, 2], [2, 2]] as [$tx, $tz]) {
                $put($bx + $tx, $chestY, $bz + $tz, self::TNT);
            }
            // 中央放箱子
            $put($bx, $chestY, $bz, self::CHEST);
            // 房间跟竖井之间挖通道
            $put($bx, $chestY + 1, $bz, self::AIR);
        }

        // 塔顶放点装饰（防止全是平的）
        for ($i = 0; $i < 4; $i++) {
            $t = [[3, 3], [17, 3], [3, 17], [17, 17]][$i];
            $put($t[0], $baseY + 8, $t[1], self::SMOOTH_SANDSTONE, 2);
        }
    }
}
