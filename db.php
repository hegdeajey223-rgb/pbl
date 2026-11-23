<?php

$databaseDriver = "mariadb";

$host = getenv("DB_HOST") ?: "localhost";
$user = getenv("DB_USER") ?: "root";
$password = getenv("DB_PASSWORD") !== false ? getenv("DB_PASSWORD") : "";
$database = getenv("DB_NAME") ?: "scholarship_portal";
$port = (int) (getenv("DB_PORT") ?: 3306);

try {
    $socket = @fsockopen($host, $port, $socketErrorNumber, $socketError, 0.15);
    if ($socket === false) {
        throw new RuntimeException("Database server is unavailable.");
    }
    fclose($socket);
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $conn = mysqli_init();
    $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 1);
    if (!$conn->real_connect($host, $user, $password, "", $port)) {
        throw new RuntimeException("Database connection failed.");
    }
    if ($databaseDriver === "mariadb") {
        $conn->set_charset("utf8mb4");
        $safeDatabase = str_replace("`", "``", $database);
        $conn->query("CREATE DATABASE IF NOT EXISTS `$safeDatabase` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->select_db($database);
    }
} catch (Throwable $error) {
    $databaseDriver = "sqlite";
    $sqliteDirectory = __DIR__ . DIRECTORY_SEPARATOR . "private_data";
    if (!is_dir($sqliteDirectory) && !mkdir($sqliteDirectory, 0700, true) && !is_dir($sqliteDirectory)) {
        throw new RuntimeException("Unable to prepare local application storage.");
    }
    $conn = new PDO(
        "sqlite:" . $sqliteDirectory . DIRECTORY_SEPARATOR . "scholarship_portal.sqlite",
        null,
        null,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
}