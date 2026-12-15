<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
$CONFIG = require ROOT . '/config.php';
date_default_timezone_set($CONFIG['timezone']);

ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '1');
session_name('esru_sess');
session_start();

require ROOT . '/includes/ethiopian.php';
require ROOT . '/includes/functions.php';
require ROOT . '/includes/icons.php';
require ROOT . '/includes/billing.php';
require ROOT . '/includes/layout.php';

function db(): PDO {
    static $pdo = null;
    global $CONFIG;
    if ($pdo === null) {
        $c = $CONFIG['db'];
        $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
        try {
            $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $pdo->exec("SET time_zone = '+03:00'");
        } catch (PDOException $e) {
            http_response_code(500);
            exit('<h2 style="font-family:sans-serif">Database connection failed.</h2><p style="font-family:sans-serif">Check the settings in config.php and make sure install.sql was imported.</p>');
        }
    }
    return $pdo;
}
