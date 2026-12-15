<?php
require __DIR__ . '/../includes/db.php';

[$_, $u, $p] = $argv + [null, null, null];
if (!$u || !$p) {
    exit("usage: php tools/create_admin.php user password\n");
}

db()->prepare('INSERT INTO admins (username, password_hash) VALUES (?, ?) ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)')
    ->execute([$u, password_hash($p, PASSWORD_DEFAULT)]);

echo "OK: $u\n";
