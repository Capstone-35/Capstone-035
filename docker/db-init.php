<?php

declare(strict_types=1);

try {
    $url = getenv('DB_URL') ?: getenv('MYSQL_PUBLIC_URL') ?: getenv('MYSQL_URL') ?: '';
    if ($url !== '') {
        $parts = parse_url($url);
        $host = $parts['host'] ?? '127.0.0.1';
        $port = $parts['port'] ?? 3306;
        $db = ltrim($parts['path'] ?? '/railway', '/');
        $user = isset($parts['user']) ? rawurldecode($parts['user']) : 'root';
        $pass = isset($parts['pass']) ? rawurldecode($parts['pass']) : '';
    } else {
        $host = getenv('DB_HOST') ?: getenv('MYSQLHOST') ?: '127.0.0.1';
        $port = getenv('DB_PORT') ?: getenv('MYSQLPORT') ?: 3306;
        $db = getenv('DB_DATABASE') ?: getenv('MYSQLDATABASE') ?: getenv('MYSQL_DATABASE') ?: 'railway';
        $user = getenv('DB_USERNAME') ?: getenv('MYSQLUSER') ?: 'root';
        $pass = getenv('DB_PASSWORD') ?: getenv('MYSQLPASSWORD') ?: getenv('MYSQL_ROOT_PASSWORD') ?: '';
    }

    $pdo = new PDO("mysql:host={$host};port={$port};dbname={$db}", $user, (string) $pass, [
        PDO::ATTR_TIMEOUT => 5,
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    // Auto-repair missing AUTO_INCREMENT on integer `id` columns (e.g. partial phpMyAdmin SQL import)
    $brokenCols = $pdo->query("
        SELECT TABLE_NAME, COLUMN_TYPE, COLUMN_KEY
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND COLUMN_NAME = 'id'
          AND DATA_TYPE IN ('int', 'bigint', 'mediumint', 'smallint', 'tinyint')
          AND EXTRA NOT LIKE '%auto_increment%'
    ")->fetchAll(PDO::FETCH_ASSOC);

    if (! empty($brokenCols)) {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        $repaired = [];
        foreach ($brokenCols as $col) {
            $tbl = str_replace('`', '', (string) $col['TABLE_NAME']);
            $colType = (string) $col['COLUMN_TYPE'];
            $hasPri = ((string) $col['COLUMN_KEY']) === 'PRI';
            try {
                if ($hasPri) {
                    $pdo->exec("ALTER TABLE `{$tbl}` MODIFY `id` {$colType} NOT NULL AUTO_INCREMENT");
                } else {
                    $pdo->exec("ALTER TABLE `{$tbl}` ADD PRIMARY KEY (`id`), MODIFY `id` {$colType} NOT NULL AUTO_INCREMENT");
                }
                $repaired[] = $tbl;
            } catch (Throwable $alterErr) {
                fwrite(STDERR, "[774 HUB] Gagal repair AUTO_INCREMENT tabel {$tbl}: ".$alterErr->getMessage()."\n");
            }
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        if (! empty($repaired)) {
            fwrite(STDERR, '[774 HUB] AUTO_INCREMENT berhasil diperbaiki pada tabel: '.implode(', ', $repaired)."\n");
        }
    }

    $migCount = (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn();
    $usrCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    $prdCount = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    echo "READY:{$migCount}:{$usrCount}:{$prdCount}";
} catch (Throwable $e) {
    echo 'NEED_MIGRATE';
}
