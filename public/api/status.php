<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: public, max-age=30');

$config = require __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../src/minecraft/status.php';

echo json_encode(getMinecraftStatus($config), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
