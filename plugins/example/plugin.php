<?php
declare(strict_types=1);

/**
 * 示例插件 —— 同时是格式说明书。
 *
 * 位置：plugins/example/plugin.php
 * 自己需要的额外文件（数据、类）就放在同一个文件夹里，
 * 用 __DIR__ 拿路径。
 */

return [
    'name' => '示例',
    'version' => '1.0',

    // 进服
    'onJoin' => function ($s, $p) {
        $s->apiChat($p, '欢迎回来，' . $p->username);
    },

    // 聊天：!在线 列人，!统计 报挖了多少方块
    'onChat' => function ($s, $p, $text) {
        if ($text === '!在线') {
            $names = [];
            foreach ($s->apiPlayers() as $pp) {
                $names[] = $pp->username;
            }
            $s->apiChat($p, count($names) . ' 人在线：' . implode('、', $names));
        }
    },

    // 挖方块
    'onBlockBreak' => function ($s, $p, $x, $y, $z, $id) {
        if ($id === 87 && random_int(1, 8) === 1) {
            $s->apiGiveItem($p, 264, 1);
            $s->apiChat($p, '这块地狱岩里居然有钻石');
        }
    },

    // 定时器：[间隔秒数, 回调]，回调第一个参数是 Server
    'onInterval' => [
        [30.0, function ($s) {
            $n = count($s->apiPlayers());
            if ($n > 0) {
                $s->apiLog("在线 {$n} 人，tick 正常");
            }
        }],
    ],
];
