<?php
try {
    $pdo = new PDO("sqlite:empowered_energy.db");
    $tables = ['users'];
    
    foreach ($tables as $table) {
        $stmt = $pdo->prepare("SELECT sql FROM sqlite_master WHERE type='table' AND name=:name");
        $stmt->execute(['name' => $table]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        echo "Table: $table\n";
        echo $row['sql'] . "\n\n";
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>