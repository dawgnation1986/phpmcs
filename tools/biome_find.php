<?php
declare(strict_types=1);

/**
 * 群系定位：在给定 seed 里扫一片区域，找出目标群系出现在哪。
 *
 * 用法：
 *   php tools/biome_find.php <seed> <群系ID或名字> [半径区块]
 *
 * 例：
 *   php tools/biome_find.php 5822312952726424627 丛林 60
 *   php tools/biome_find.php 5822312952726424627 12 80
 *
 * 1.8.9 没有 /locatebiome，客户端里只能靠走路 + F3 找。
 * 这个脚本用同一套群系层算，结果和游戏里看到的一致（前提是群系层没 bug）。
 */

foreach (['Nbt/Tag', 'Nbt/Nbt', 'World/Chunk', 'World/LongMath', 'World/JavaRandom',
          'World/NoiseGeneratorImproved', 'World/NoiseGeneratorOctaves'] as $f) {
    require __DIR__ . '/../src/' . $f . '.php';
}
foreach (glob(__DIR__ . '/../src/World/Layer/*.php') as $f) {
    require $f;
}
require __DIR__ . '/../src/World/DensityField.php';
require __DIR__ . '/../src/World/SurfaceRules.php';
require __DIR__ . '/../src/World/TerrainGenerator.php';

const NAMES = [
    0 => '海洋', 1 => '平原', 2 => '沙漠', 3 => '极度丘陵', 4 => '森林', 5 => '针叶林',
    6 => '沼泽', 7 => '河流', 10 => '冻洋', 11 => '冻河', 12 => '冰原', 13 => '雪山',
    14 => '蘑菇岛', 16 => '沙滩', 17 => '沙漠丘陵', 18 => '森林丘陵', 19 => '针叶林丘陵',
    20 => '山地边缘', 21 => '丛林', 22 => '丛林丘陵', 23 => '丛林边缘', 24 => '深海',
    25 => '石滩', 27 => '桦木林', 29 => '深色橡木林', 30 => '冷针叶林', 32 => '巨型针叶林',
    35 => '热带草原', 36 => '热带高原', 37 => '台地', 38 => '台地高原', 39 => '台地高原F',
];

$seed = (int) ($argv[1] ?? 0);
$target = $argv[2] ?? '';
$radius = (int) ($argv[3] ?? 50);

if ($seed === 0 || $target === '') {
    fwrite(STDERR, "用法: php tools/biome_find.php <seed> <群系ID或名字> [半径区块]\n");
    fwrite(STDERR, "可选群系: " . implode('、', array_unique(array_values(NAMES))) . "\n");
    exit(1);
}

// 名字转 ID
$ids = [];
if (ctype_digit($target)) {
    $ids = [(int) $target];
} else {
    foreach (NAMES as $id => $name) {
        if ($name === $target || str_contains($name, $target)) {
            $ids[] = $id;
        }
    }
}
if ($ids === []) {
    fwrite(STDERR, "没找到群系「{$target}」\n");
    exit(1);
}

printf("在 seed %d 的 ±%d 区块范围里找 %s（ID %s）...\n",
    $seed, $radius, $target, implode(',', $ids));

$gen = new PhpMc\World\TerrainGenerator($seed);
$t0 = microtime(true);
$found = [];
$scanned = 0;

for ($cx = -$radius; $cx <= $radius; $cx++) {
    for ($cz = -$radius; $cz <= $radius; $cz++) {
        $grid = $gen->biomeGrid($cx, $cz);
        $scanned++;

        // 统计这个区块里目标群系占多少格
        $cnt = 0;
        $sumX = 0;
        $sumZ = 0;
        for ($i = 0; $i < 256; $i++) {
            if (in_array($grid[$i], $ids, true)) {
                $cnt++;
                $sumX += ($i & 15);
                $sumZ += ($i >> 4);
            }
        }
        if ($cnt >= 64) {   // 至少四分之一是目标群系才算
            $found[] = [
                'cx' => $cx,
                'cz' => $cz,
                'n' => $cnt,
                'x' => $cx * 16 + (int) round($sumX / $cnt),
                'z' => $cz * 16 + (int) round($sumZ / $cnt),
            ];
        }
    }
    if ($cx % 10 === 0) {
        printf("  扫到 x=%d，已发现 %d 处，用时 %.0f 秒\n", $cx, count($found), microtime(true) - $t0);
    }
}

usort($found, static fn ($a, $b) => $b['n'] <=> $a['n']);

printf("\n扫了 %d 个区块，%.0f 秒，找到 %d 处\n", $scanned, microtime(true) - $t0, count($found));
if ($found === []) {
    echo "这片区域里没有。把半径调大试试（比如 150）。\n";
    exit(0);
}

echo "\n前 12 处（按区块内占比排序）：\n";
foreach (array_slice($found, 0, 12) as $f) {
    printf("  坐标 %6d, %6d   区块 %4d,%4d   %3d/256 格\n",
        $f['x'], $f['z'], $f['cx'], $f['cz'], $f['n']);
}

// 再给一个「最近的」
$nearest = $found[0];
$best = PHP_INT_MAX;
foreach ($found as $f) {
    $d = $f['x'] * $f['x'] + $f['z'] * $f['z'];
    if ($d < $best) {
        $best = $d;
        $nearest = $f;
    }
}
printf("\n离原点最近: %d, %d（约 %d 格）\n", $nearest['x'], $nearest['z'], (int) sqrt($best));
