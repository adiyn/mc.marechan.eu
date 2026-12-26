<?php
declare(strict_types=1);

function e(string $str): string
{
    return htmlspecialchars($str, ENT_QUOTES, 'UTF-8');
}

function fetchRawServerStatus(string $host, string $cacheFile, int $ttl): ?array
{
    if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < $ttl) {
        $cached = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($cached)) {
            return $cached;
        }
    }

    $ctx = stream_context_create([
        'http' => [
            'method'  => 'GET',
            'timeout' => 3,
            'header'  => "User-Agent: mc.marechan.eu-status/1.0\r\n",
        ],
    ]);

    $raw = @file_get_contents('https://api.mcsrvstat.us/3/' . rawurlencode($host), false, $ctx);
    if ($raw !== false) {
        $data = json_decode($raw, true);
        if (is_array($data)) {
            $dir = dirname($cacheFile);
            if (!is_dir($dir)) {
                @mkdir($dir, 0755, true);
            }
            @file_put_contents($cacheFile, $raw, LOCK_EX);
            return $data;
        }
    }

    if (is_file($cacheFile)) {
        $stale = json_decode((string) file_get_contents($cacheFile), true);
        if (is_array($stale)) {
            return $stale;
        }
    }

    return null;
}

function getMinecraftStatus(array $config): array
{
    $raw = fetchRawServerStatus(
        $config['server_host'],
        $config['cache_file'],
        $config['cache_ttl']
    );

    if ($raw === null) {
        return [
            'available' => false,
            'online'    => false,
            'players'   => ['online' => 0, 'max' => 0, 'list' => []],
            'motd'      => 'Fabric ' . $config['mc_version'],
            'icon'      => null,
        ];
    }

    $motd = 'Fabric ' . $config['mc_version'];
    if (!empty($raw['motd']['clean']) && is_array($raw['motd']['clean'])) {
        $line = trim((string) ($raw['motd']['clean'][0] ?? ''));
        if ($line !== '') {
            $motd = $line;
        }
    }

    $icon = null;
    if (!empty($raw['icon']) && is_string($raw['icon'])) {
        if (preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $raw['icon'])) {
            $icon = $raw['icon'];
        }
    }

    $names = [];
    foreach (($raw['players']['list'] ?? []) as $player) {
        $name = is_array($player) ? ($player['name'] ?? '') : (string) $player;
        if ($name !== '') {
            $names[] = $name;
        }
    }

    return [
        'available' => true,
        'online'    => (bool) ($raw['online'] ?? false),
        'players'   => [
            'online' => (int) ($raw['players']['online'] ?? 0),
            'max'    => (int) ($raw['players']['max'] ?? 0),
            'list'   => $names,
        ],
        'motd'      => $motd,
        'icon'      => $icon,
    ];
}
