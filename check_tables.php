<?php
require 'db.php';

if ($pdo === null) {
    echo "DB Error: " . $db_error . "\n";
    exit;
}

function show_columns($pdo, $table) {
    echo "Table: $table\n";
    try {
        $stmt = $pdo->query("DESCRIBE $table");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo "- " . $row['Field'] . " (" . $row['Type'] . ")\n";
        }
    } catch (PDOException $e) {
        echo "Error describing table: " . $e->getMessage() . "\n";
    }
    echo "\n";
}

show_columns($pdo, 'donations');
show_columns($pdo, 'requests');
show_columns($pdo, 'inventory');
show_columns($pdo, 'users');
