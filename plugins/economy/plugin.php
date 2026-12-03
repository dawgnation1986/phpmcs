<?php
declare(strict_types=1);

/**
 * 经济插件。
 *
 * 命令（会出现在 /help 里）：
 *   /money          看自己余额
 *   /pay <玩家> <金额>  转账
 *   /top            富豪榜
 *
 * 家的功能在服务端内置了（/sethome /home /homes /del /sethome-limit），
 * 这里不重复实现。
 */

return [
    'name' => '经济',
    'version' => '2.0',

    'commands' => [
        'money' => [
            'desc' => '看余额',
            'fn' => function ($s, $p, array $args) {
                $s->apiChat($p, '你有 ' . $s->apiMoney($p) . ' 金币');
            },
        ],

        'pay' => [
            'desc' => '/pay <玩家> <金额>',
            'fn' => function ($s, $p, array $args) {
                $target = $args[0] ?? '';
                $amount = (int) ($args[1] ?? 0);

                if ($target === '' || $amount <= 0) {
                    $s->apiChat($p, '用法：/pay <玩家> <金额>');

                    return;
                }
                if (strcasecmp($target, $p->username) === 0) {
                    $s->apiChat($p, '不能转给自己');

                    return;
                }

                $to = null;
                foreach ($s->apiPlayers() as $pp) {
                    if (strcasecmp($pp->username, $target) === 0) {
                        $to = $pp;
                        break;
                    }
                }
                if ($to === null) {
                    $s->apiChat($p, "没找到 {$target}");

                    return;
                }

                if (!$s->apiTakeMoney($p, $amount)) {
                    $s->apiChat($p, '钱不够，你只有 ' . $s->apiMoney($p));

                    return;
                }
                $s->apiAddMoney($to, $amount);
                $s->apiChat($p, "转给 {$to->username} {$amount}，剩 " . $s->apiMoney($p));
                $s->apiChat($to, "{$p->username} 转给你 {$amount} 金币");
                $s->apiLog("{$p->username} -> {$to->username} {$amount}");
            },
        ],

        'top' => [
            'desc' => '富豪榜',
            'fn' => function ($s, $p, array $args) {
                $rows = $s->apiTopMoney(5);
                if ($rows === []) {
                    $s->apiChat($p, '还没有人有钱');

                    return;
                }
                $lines = [];
                foreach ($rows as $i => [$name, $money]) {
                    $lines[] = ($i + 1) . ". {$name} {$money}";
                }
                $s->apiChat($p, implode('　', $lines));
            },
        ],
    ],

    'onJoin' => function ($s, $p) {
        $s->apiChat($p, '余额 ' . $s->apiMoney($p) . ' 金币，/money 查看');
    },

    // 挖地狱岩给 3 金币，挖末地石给 1，金色提示
    'onBlockBreak' => function ($s, $p, $x, $y, $z, $id) {
        $earn = [87 => 3, 121 => 1][$id] ?? 0;
        if ($earn > 0) {
            $total = $s->apiAddMoney($p, $earn);
            $s->apiChat($p, "+{$earn} 金币（共 {$total}）", 'gold');
        }
    },
];
