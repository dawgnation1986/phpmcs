chcp 65001 > $null
$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

$Port  = 25565
$Motd  = 'PHP 写的 1.8.9 - 新的世界'

# 有 server.properties 就以它为准（端口/motd/存档目录）
$propFile = Join-Path $PSScriptRoot 'server.properties'
if (Test-Path $propFile) {
    foreach ($line in Get-Content -LiteralPath $propFile -Encoding UTF8) {
        $t = $line.Trim()
        if ($t -eq '' -or $t.StartsWith('#')) { continue }
        $i = $t.IndexOf('=')
        if ($i -lt 1) { continue }
        $k = $t.Substring(0, $i).Trim()
        $v = $t.Substring($i + 1).Trim()
        switch ($k) {
            'server-port' { if ($v -match '^\d+$') { $Port = [int]$v } }
            'motd'        { if ($v -ne '') { $Motd = $v } }
            'level-name'  { if ($v -ne '') { $WorldName = $v } }
        }
    }
}
if (-not $WorldName) { $WorldName = 'world' }
$World = Join-Path $PSScriptRoot $WorldName
$Php   = 'php'

$phpCmd = Get-Command php -ErrorAction SilentlyContinue
if ($phpCmd) {
    $Php = $phpCmd.Source
} elseif (Test-Path 'D:\php\php.exe') {
    $Php = 'D:\php\php.exe'
} else {
    Write-Host '[x] 找不到 php.exe，请把 PHP 加入 PATH，或修改本脚本里的 $Php。'
    Read-Host
    exit 1
}

Write-Host "[start] 检查端口 $Port ..."
$listeners = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue
if ($listeners) {
    $pids = $listeners.OwningProcess | Sort-Object -Unique
    foreach ($procId in $pids) {
        Write-Host "[start] 端口 $Port 被 PID $procId 占用，强制结束..."
        try {
            Stop-Process -Id $procId -Force -ErrorAction Stop
        } catch {
            Write-Host "[warn] 结束 PID $procId 失败：$($_.Exception.Message)"
        }
    }

    for ($i = 0; $i -lt 30; $i++) {
        if (-not (Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue)) {
            break
        }
        Start-Sleep -Milliseconds 100
    }
}

Write-Host "[start] 启动服务端：端口 $Port，存档 $World"
# 地形生成是数值密集的，opcache + tracing JIT 能快三倍
# （实测 189ms/区块 -> 62ms/区块）。只作用于本次进程，不动 php.ini。
& $Php -d zend_extension=php_opcache.dll -d opcache.enable_cli=1 `
       -d opcache.jit=tracing -d opcache.jit_buffer_size=128M `
       -d memory_limit=512M 'bin\server.php' $Port $Motd $World

Write-Host ''
Write-Host '服务端已退出。'
Read-Host
