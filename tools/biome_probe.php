<?php
declare(strict_types=1);

/**
 * 群系探针：查任意坐标的群系，也能和真实存档逐格比对。
 *
 * 用法：
 *   php tools/biome_probe.php at 5822312952726424627 100 -200
 *       查方块坐标 (100, -200) 的群系
 *
 *   php tools/biome_probe.php chunk 5822312952726424627 5 -3
 *       查区块 (5, -3) 整块的 256 格群系分布
 *
 *   php tools/biome_probe.php cmp 5822312952726424627 world_real
 *       拿存档里的 Biomes 和生成器逐格比，并扫坐标偏移
 */

foreach (['Nbt/Tag', 'Nbt/Nbt', 'World/Chunk', 'World/LongMath', 'World/JavaRandom',
          'World/NoiseGeneratorImproved', 'World/NoiseGeneratorOctaves'] as $f) {
    require __DIR__ . '/../src/' . $f . '.php';
}
foreach (glob(__DIR__ . '/../src/World/Layer/*.php') as $f) {
    require $f;
}
foreach (['DensityField', 'SurfaceRules', 'CaveGenerator', 'RavineGenerator', 'LakeGenerator',
          'VegetationGenerator', 'MineshaftGenerator', 'TempleGenerator', 'OreDecorator',
          'VillageGenerator', 'TerrainGenerator'] as $f) {
    require __DIR__ . '/../src/World/' . $f . '.php';
}

const NAMES = [
    0 => '海洋', 1 => '平原', 2 => '沙漠', 3 => '极度丘陵', 4 => '森林', 5 => '针叶林',
    6 => '沼泽', 7 => '河流', 8 => '地狱', 9 => '末地', 10 => '冻洋', 11 => '冻河',
    12 => '冰原', 13 => '雪山', 14 => '蘑菇岛', 15 => '蘑菇岛岸', 16 => '沙滩',
    17 => '沙漠丘陵', 18 => '森林丘陵', 19 => '针叶林丘陵', 20 => '山地边缘',
    21 => '丛林', 22 => '丛林丘陵', 23 => '丛林边缘', 24 => '深海', 25 => '石滩',
    26 => '冷沙滩', 27 => '桦木林', 28 => '桦木林丘陵', 29 => '深色橡木林',
    30 => '冷针叶林', 31 => '冷针叶林山', 32 => '巨型针叶林', 33 => '巨型针叶林山',
    34 => '极度丘陵+', 35 => '热带草原', 36 => '热带高原', 37 => '台地',
    38 => '台地高原', 39 => '台地高原F',
];

function name(int $id): string
{
    return NAMES[$id] ?? ('#' . $id);
}

$mode = $argv[1] ?? '';
$seed = (int) ($argv[2] ?? 0);
if ($seed === 0) {
    fwrite(STDERR, "需要 seed\n");
    exit(1);
}

$gen = new PhpMc\World\TerrainGenerator($seed);

if ($mode === 'at') {
    $x = (int) ($argv[3] ?? 0);
    $z = (int) ($argv[4] ?? 0);
    $b = $gen->biomeArea($x, $z, 1, 1)[0];
    printf("(%d, %d) → %s（id %d）\n", $x, $z, name($b), $b);
    exit(0);
}

if ($mode === 'chunk') {
    $cx = (int) ($argv[3] ?? 0);
    $cz = (int) ($argv[4] ?? 0);
    $grid = $gen->biomeGrid($cx, $cz);
    $c = [];
    foreach ($grid as $b) {
        $c[$b] = ($c[$b] ?? 0) + 1;
    }
    arsort($c);
    printf("区块 (%d, %d)：\n", $cx, $cz);
    foreach ($c as $b => $n) {
        printf("  %-12s %3d 格\n", name($b), $n);
    }
    // 打印 16x16 的 ID 矩阵，方便肉眼对
    echo "\n";
    for ($z = 0; $z < 16; $z++) {
        $row = [];
        for ($x = 0; $x < 16; $x++) {
            $row[] = sprintf('%2d', $grid[$z * 16 + $x]);
        }
        echo '  ' . implode(' ', $row) . "\n";
    }
    exit(0);
}

if ($mode === 'cmp') {
    $dir = $argv[3] ?? '';
    if ($dir === '' || !is_dir($dir)) {
        fwrite(STDERR, "需要一个存档目录\n");
        exit(1);
    }
    foreach (['NetherCaveGenerator', 'NetherGenerator', 'EndGenerator', 'AnvilWorld'] as $f) {
        require __DIR__ . '/../src/World/' . $f . '.php';
    }
    require __DIR__ . '/../src/World/ChestStore.php';

    $world = new PhpMc\World\AnvilWorld($dir);
    $total = 0;
    $hit = 0;
    $rows = [];

    for ($cx = 0; $cx < 8; $cx++) {
        for ($cz = 0; $cz < 8; $cz++) {
            $disk = $world->chunk($cx, $cz)->biomes();
            if ($disk === null || strlen($disk) !== 256) {
                continue;
            }
            $mine = $gen->biomeGrid($cx, $cz);
            $d = 0;
            for ($i = 0; $i < 256; $i++) {
                if (ord($disk[$i]) !== $mine[$i]) {
                    $d++;
                }
            }
            $total++;
            if ($d === 0) {
                $hit++;
            } elseif ($d > 200) {
                $rows[] = sprintf('  (%d,%d) 差 %d/256', $cx, $cz, $d);
            }
        }
    }

    printf("比对 %d 个区块，完全一致 %d 个\n", $total, $hit);

    // 扫平移偏移：看生成器在 (cx+dx, cz+dz) 时能不能对上存档 (cx,cz)
    echo "\n扫坐标偏移（取第一个有存档的区块）:\n";
    for ($cx = 0; $cx < 8; $cx++) {
        for ($cz = 0; $cz < 8; $cz++) {
            $disk = $world->chunk($cx, $cz)->biomes();
            if ($disk === null || strlen($disk) !== 256 || count($rows) === 0) {
                continue;
            }
            $best = -1;
            $bestD = 0;
            for ($dx = -2; $dx <= 2; $dx++) {
                for ($dz = -2; $dz <= 2; $dz++) {
                    $m = $gen->biomeGrid($cx + $dx, $cz + $dz);
                    $d = 0;
                    for ($i = 0; $i < 256; $i++) {
                        if (ord($disk[$i]) === $m[$i]) {
                            $d++;
                        }
                    }
                    if ($d > $bestD) {
                        $bestD = $d;
                        $best = [$dx, $dz];
                    }
                }
            }
            printf("  存档 (%d,%d) 最佳偏移 (%+d,%+d) 匹配 %d/256\n", $cx, $cz, $best[0], $best[1], $bestD);

            return;
        }
    }
    exit(0);
}

echo "用法:\n";
echo "  php tools/biome_probe.php at <seed> <x> <z>\n";
echo "  php tools/biome_probe.php chunk <seed> <cx> <cz>\n";
echo "  php tools/biome_probe.php cmp <seed> <存档目录>\n";
