<?php

/**
 * PHPUnit bootstrap: loads CodeIgniter's test bootstrap, then (re)creates the test database
 * from tests/_support/Database/schema.sql once per run.
 *
 * The test database is set in phpunit.dist.xml (database.tests.*). It is wiped on every run,
 * so it must never be the real `nexus` database.
 */

require __DIR__ . '/../vendor/codeigniter4/framework/system/Test/bootstrap.php';

(static function (): void {
    $env = static fn (string $key, string $default = '') => (string) ($_ENV[$key] ?? getenv($key) ?: $default);

    $host = $env('database.tests.hostname', 'localhost');
    $user = $env('database.tests.username', 'root');
    $pass = $env('database.tests.password');
    $port = (int) $env('database.tests.port', '3306');
    $name = $env('database.tests.database', 'nexus_test');

    if ($name === '' || strtolower($name) === 'nexus' || ! str_contains(strtolower($name), 'test')) {
        fwrite(STDERR, "Refusing to run: the test database name must contain 'test' (got '{$name}').\n");

        exit(1);
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

    try {
        $db = new mysqli($host, $user, $pass, '', $port);
    } catch (mysqli_sql_exception $e) {
        fwrite(STDERR, "Cannot connect to MySQL at {$host}:{$port} ({$e->getMessage()}). Is XAMPP's MySQL running?\n");

        exit(1);
    }

    $db->set_charset('utf8mb4');
    $db->query("DROP DATABASE IF EXISTS `{$name}`");
    $db->query("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $db->select_db($name);

    $schema = file_get_contents(__DIR__ . '/_support/Database/schema.sql');
    $db->query('SET FOREIGN_KEY_CHECKS = 0');
    $db->multi_query($schema);
    while ($db->more_results()) {
        $db->next_result();
    }
    $db->query('SET FOREIGN_KEY_CHECKS = 1');
    $db->close();
})();
