<?php
declare(strict_types=1);

namespace PhpMc;

/**
 * 玩家附加数据：钱、家、统计之类的持久化。
 *
 * 存在 data/players.json，格式：
 *
 *   {
 *     "<uuid>": {
 *       "name": "Rain_0vO",
 *       "money": 1200,
 *       "homes": { "main": [100.5, 64, -20.5], "mine": [...] }
 *     }
 *   }
 *
 * 为什么所有玩家一个文件：人数不多，一次读写整张表最简单，
 * 而且能一眼看出谁有多少钱。人多了再拆。
 */
final class PlayerData
{
    /** @var array<string, array> */
    private array $rows = [];

    private bool $dirty = false;

    public function __construct(private string $file)
    {
        if (is_file($file)) {
            $json = json_decode((string) @file_get_contents($file), true);
            if (is_array($json)) {
                $this->rows = $json;
            }
        }
    }

    /** 取一个玩家的一整行，没有就建 */
    public function row(string $uuid, string $name = ''): array
    {
        if (!isset($this->rows[$uuid])) {
            $this->rows[$uuid] = ['name' => $name, 'money' => 0, 'homes' => []];
            $this->dirty = true;
        } elseif ($name !== '' && ($this->rows[$uuid]['name'] ?? '') !== $name) {
            $this->rows[$uuid]['name'] = $name;
            $this->dirty = true;
        }

        return $this->rows[$uuid];
    }

    public function get(string $uuid, string $key, mixed $default = null): mixed
    {
        return $this->rows[$uuid][$key] ?? $default;
    }

    public function set(string $uuid, string $key, mixed $value): void
    {
        $this->rows[$uuid][$key] = $value;
        $this->dirty = true;
    }

    // ---------------- 经济 ----------------

    public function money(string $uuid, string $name = ''): int
    {
        return (int) ($this->row($uuid, $name)['money'] ?? 0);
    }

    public function addMoney(string $uuid, int $delta, string $name = ''): int
    {
        $this->row($uuid, $name);
        $now = max(0, (int) ($this->rows[$uuid]['money'] ?? 0) + $delta);
        $this->rows[$uuid]['money'] = $now;
        $this->dirty = true;

        return $now;
    }

    /** 扣钱，钱不够返回 false 且不扣 */
    public function takeMoney(string $uuid, int $amount, string $name = ''): bool
    {
        if ($amount <= 0) {
            return true;
        }
        $this->row($uuid, $name);
        $now = (int) ($this->rows[$uuid]['money'] ?? 0);
        if ($now < $amount) {
            return false;
        }
        $this->rows[$uuid]['money'] = $now - $amount;
        $this->dirty = true;

        return true;
    }

    /** 排行榜：[名字, 钱]，从多到少 */
    public function topMoney(int $limit = 10): array
    {
        $list = [];
        foreach ($this->rows as $row) {
            $list[] = [(string) ($row['name'] ?? '?'), (int) ($row['money'] ?? 0)];
        }
        usort($list, static fn ($a, $b) => $b[1] <=> $a[1]);

        return array_slice($list, 0, $limit);
    }

    // ---------------- 家 / 传送点 ----------------

    public function setHome(string $uuid, string $home, float $x, float $y, float $z, string $name = ''): void
    {
        $this->row($uuid, $name);
        $this->rows[$uuid]['homes'][$home] = [$x, $y, $z];
        $this->dirty = true;
    }

    /** @return array{0:float,1:float,2:float}|null */
    public function home(string $uuid, string $home): ?array
    {
        $h = $this->rows[$uuid]['homes'][$home] ?? null;

        return is_array($h) && count($h) === 3 ? [(float) $h[0], (float) $h[1], (float) $h[2]] : null;
    }

    public function delHome(string $uuid, string $home): bool
    {
        if (!isset($this->rows[$uuid]['homes'][$home])) {
            return false;
        }
        unset($this->rows[$uuid]['homes'][$home]);
        $this->dirty = true;

        return true;
    }

    /** 家的数量上限，默认 1 */
    public function homeLimit(string $uuid, string $name = ''): int
    {
        $this->row($uuid, $name);

        return (int) ($this->rows[$uuid]['homeLimit'] ?? 1);
    }

    public function setHomeLimit(string $uuid, int $limit, string $name = ''): void
    {
        $this->row($uuid, $name);
        $this->rows[$uuid]['homeLimit'] = max(0, $limit);
        $this->dirty = true;
    }

    /** @return string[] */
    public function homes(string $uuid): array
    {
        return array_keys($this->rows[$uuid]['homes'] ?? []);
    }

    /**
     * 所有玩家的完整信息，给管理面板用。
     *
     * @return array<int, array{name:string, money:int, homeLimit:int, homes:int}>
     */
    public function all(): array
    {
        $out = [];
        foreach ($this->rows as $row) {
            $out[] = [
                'name' => (string) ($row['name'] ?? ''),
                'money' => (int) ($row['money'] ?? 0),
                'homeLimit' => (int) ($row['homeLimit'] ?? 1),
                'homes' => count($row['homes'] ?? []),
            ];
        }
        usort($out, static fn ($a, $b) => $b['money'] <=> $a['money']);

        return $out;
    }

    // ---------------- 存盘 ----------------

    public function save(bool $force = false): void
    {
        if (!$this->dirty && !$force) {
            return;
        }
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        $json = json_encode($this->rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json !== false) {
            @file_put_contents($this->file, $json);
            $this->dirty = false;
        }
    }
}
