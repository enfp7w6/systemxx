<?php
require 'db.php';

try {
    $tables = ['users', 'material_types', 'conditions', 'donations', 'inventory', 'requests', 'audit_logs'];
    echo "Checking tables...\n";
    foreach ($tables as $table) {
        $stmt = $pdo->query("SELECT count(*) FROM $table");
        $count = $stmt->fetchColumn();
        echo "Table '$table' exists. Count: $count\n";
        
        // Check columns
        $stmt = $pdo->query("PRAGMA table_info($table)");
        $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
        echo "  Columns: " . implode(", ", array_column($columns, 'name')) . "\n";
    }
    echo "Database check complete.\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
