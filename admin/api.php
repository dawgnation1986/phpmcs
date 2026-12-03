<?php
declare(strict_types=1);

/**
 * 管理面板的后端。用 PHP 内置服务器跑：
 *
 *   php -S 0.0.0.0:8080 -t admin
 *
 * 它不碰游戏世界，只读写 data/ 下的几个 json：
 *   status.json    主服务端每 3 秒写（在线玩家、插件、OP）
 *   features.json  面板写，功能开关
 *   cmd.json       面板写，主服务端收走执行
 */

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$dataDir = dirname(__DIR__) . '/data';
if (!is_dir($dataDir)) {
    @mkdir($dataDir, 0777, true);
}

$read = static function (string $file, $default) use ($dataDir) {
    $path = $dataDir . '/' . $file;
    if (!is_file($path)) {
        return $default;
    }
    $json = json_decode((string) @file_get_contents($path), true);

    return $json === null ? $default : $json;
};

$action = $_GET['a'] ?? 'status';

switch ($action) {
    case 'status':
        echo json_encode(
            $read('status.json', ['online' => [], 'count' => 0, 'plugins' => [], 'players' => []]),
            JSON_UNESCAPED_UNICODE
        );
        break;

    case 'features':
        echo json_encode($read('features.json', new stdClass()), JSON_UNESCAPED_UNICODE);
        break;

    case 'setfeature':
        $key = trim((string) ($_POST['k'] ?? ''));
        $val = (int) ($_POST['v'] ?? 0);
        if ($key === '') {
            echo '{"ok":false,"msg":"缺少 k"}';
            break;
        }
        $features = $read('features.json', []);
        if (!is_array($features)) {
            $features = [];
        }
        $features[$key] = $val;
        @file_put_contents(
            $dataDir . '/features.json',
            json_encode($features, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
        );
        echo json_encode(['ok' => true, 'features' => $features], JSON_UNESCAPED_UNICODE);
        break;

    case 'cmd':
        $cmd = trim((string) ($_POST['cmd'] ?? ''));
        $as = trim((string) ($_POST['as'] ?? ''));
        if ($cmd === '') {
            echo '{"ok":false,"msg":"缺少 cmd"}';
            break;
        }
        $queue = $read('cmd.json', []);
        if (!is_array($queue)) {
            $queue = [];
        }
        $queue[] = ['as' => $as, 'cmd' => $cmd];
        @file_put_contents($dataDir . '/cmd.json', json_encode($queue, JSON_UNESCAPED_UNICODE));
        echo json_encode(['ok' => true, 'queued' => $cmd], JSON_UNESCAPED_UNICODE);
        break;

    default:
        echo '{"ok":false,"msg":"未知操作"}';
}
