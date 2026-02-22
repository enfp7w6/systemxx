<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

$pdo = null;
$db_error = null;

try {
    // Use SQLite
    $pdo = new PDO("sqlite:" . __DIR__ . "/empowered_energy.db");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    // Enable foreign keys
    $pdo->exec("PRAGMA foreign_keys = ON;");
} catch (PDOException $e) {
    $db_error = $e->getMessage();
    die("Database Connection Error: " . $db_error);
}
