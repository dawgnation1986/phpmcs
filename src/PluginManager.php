<?php
declare(strict_types=1);

namespace PhpMc;

/**
 * 插件系统。
 *
 * 一个插件是一个**文件夹**：
 *
 *   plugins/
 *     example/
 *       plugin.php      ← 必须，返回配置数组
 *       data.json       ← 可选，插件自己的数据
 *       lib/Foo.php     ← 可选，插件自己的类
 *
 * plugin.php 返回：
 *
 *   return [
 *       'name'    => '示例',
 *       'version' => '1.0',
 *       'onJoin'  => fn($s, $p) => ...,
 *       'onInterval' => [
 *           [1.0, fn($s) => ...],    // 每 1 秒
 *           [60.0, fn($s) => ...],   // 每 60 秒
 *       ],
 *   ];
 *
 * 单文件插件（plugins/xxx.php）也还支持，向后兼容。
 */
final class PluginManager
{
    /** @var array<string, array<int, callable>> */
    private array $handlers = [];

    /** @var array<int, array{next:float, every:float, fn:callable}> */
    private array $timers = [];

    /** @var array<string, array{dir:string, meta:array}> */
    private array $loaded = [];

    /** @var array<string, array{desc:string, fn:callable, op:bool}> 插件注册的斜杠命令 */
    private array $commands = [];

    private const META = ['name', 'version', 'author', 'description', 'onInterval'];

    public function __construct(private Server $server)
    {
    }

    public function loadDir(string $root): void
    {
        if (!is_dir($root)) {
            return;
        }

        // 文件夹形式的插件
        foreach (glob(rtrim($root, '/\\') . DIRECTORY_SEPARATOR . '*', GLOB_ONLYDIR) ?: [] as $sub) {
            $entry = $sub . DIRECTORY_SEPARATOR . 'plugin.php';
            if (is_file($entry)) {
                $this->load($entry, $sub);
            }
        }

        // 兼容老的单文件式
        foreach (glob(rtrim($root, '/\\') . DIRECTORY_SEPARATOR . '*.php') ?: [] as $f) {
            $this->load($f, dirname($f));
        }
    }

    private function load(string $file, string $dir): bool
    {
        try {
            $def = require $file;
        } catch (\Throwable $e) {
            error_log(sprintf('[plugin] 载入失败 %s: %s', basename($dir), $e->getMessage()));

            return false;
        }

        if (!is_array($def)) {
            error_log(sprintf('[plugin] %s 没有返回数组', basename($dir)));

            return false;
        }

        $name = (string) ($def['name'] ?? basename($dir));
        $s = $this->server;

        foreach ($def as $key => $fn) {
            if ($key === 'onInterval') {
                foreach ((array) $fn as $row) {
                    if (is_array($row) && count($row) >= 2 && is_numeric($row[0]) && is_callable($row[1])) {
                        $this->timers[] = [
                            'next' => microtime(true) + (float) $row[0],
                            'every' => (float) $row[0],
                            'fn' => $row[1],
                        ];
                    }
                }
                continue;
            }
            if ($key === 'commands') {
                foreach ((array) $fn as $cmdName => $def) {
                    $n = strtolower((string) $cmdName);
                    if (is_array($def) && isset($def['fn']) && is_callable($def['fn'])) {
                        $this->commands[$n] = [
                            'desc' => (string) ($def['desc'] ?? ''),
                            'fn' => $def['fn'],
                            'op' => (bool) ($def['op'] ?? false),
                        ];
                    } elseif (is_callable($def)) {
                        $this->commands[$n] = ['desc' => '', 'fn' => $def, 'op' => false];
                    }
                }
                continue;
            }
            if (in_array($key, self::META, true) || !str_starts_with((string) $key, 'on') || !is_callable($fn)) {
                continue;
            }
            $this->handlers[$key][] = $fn;
        }

        $this->loaded[$name] = ['dir' => $dir, 'meta' => $def];

        return true;
    }

    /**
     * 广播事件。
     *
     * **返回值可以否决**：任何一个处理函数返回 false，整体就返回 false。
     * 调用方看到 false 就该中止原流程（比如取消这次方块破坏）。
     *
     * @return bool false = 有插件否决
     */
    public function emit(string $event, mixed ...$args): bool
    {
        $allow = true;

        foreach ($this->handlers[$event] ?? [] as $i => $fn) {
            try {
                if ($fn(...$args) === false) {
                    $allow = false;
                }
            } catch (\Throwable $e) {
                error_log(sprintf('[plugin] %s #%d: %s @ %s:%d',
                    $event, $i + 1, $e->getMessage(), $e->getFile(), $e->getLine()));
            }
        }

        return $allow;
    }

    /** 每拍调一次，跑定时器 */
    public function tick(float $now): void
    {
        foreach ($this->timers as &$t) {
            if ($now < $t['next']) {
                continue;
            }
            $t['next'] = $now + $t['every'];
            try {
                ($t['fn'])($this->server);
            } catch (\Throwable $e) {
                error_log('[plugin] 定时器: ' . $e->getMessage());
            }
        }
        unset($t);
    }

    /** 插件文件夹路径，用来读自己的数据文件 */
    public function dirOf(string $name): ?string
    {
        return $this->loaded[$name]['dir'] ?? null;
    }

    public function count(): int
    {
        return count($this->loaded);
    }

    /** @return string[] */
    public function names(): array
    {
        return array_keys($this->loaded);
    }

    /** @return string[] */
    public function events(): array
    {
        return array_keys($this->handlers);
    }

    public function timerCount(): int
    {
        return count($this->timers);
    }

    // ---------------- 插件命令 ----------------

    /** @return array<string, array{desc:string, fn:callable, op:bool}> */
    public function commandList(): array
    {
        return $this->commands;
    }

    public function hasCommand(string $name): bool
    {
        return isset($this->commands[strtolower($name)]);
    }

    /**
     * 跑一个插件命令。$args 是命令名后面的参数数组。
     */
    public function runCommand(string $name, Connection $player, array $args): bool
    {
        $cmd = $this->commands[strtolower($name)] ?? null;
        if ($cmd === null) {
            return false;
        }
        if ($cmd['op'] && !$player->isOp) {
            $player->send((new Writer())
                ->string(json_encode(['text' => '你没有权限'], JSON_UNESCAPED_UNICODE))
                ->byte(1), 0x02);

            return true;
        }
        try {
            ($cmd['fn'])($this->server, $player, $args);
        } catch (\Throwable $e) {
            error_log(sprintf('[plugin] 命令 /%s: %s', $name, $e->getMessage()));
        }

        return true;
    }
}
