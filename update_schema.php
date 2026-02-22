<?php
require 'db.php';

if ($pdo) {
    try {
        // Add columns if they don't exist
        $pdo->exec("ALTER TABLE donations ADD COLUMN material_type_id INT");
        echo "Added material_type_id\n";
    } catch (Exception $e) { echo $e->getMessage() . "\n"; }

    try {
        $pdo->exec("ALTER TABLE donations ADD COLUMN condition_id INT");
        echo "Added condition_id\n";
    } catch (Exception $e) { echo $e->getMessage() . "\n"; }

    try {
        $pdo->exec("ALTER TABLE donations ADD COLUMN quantity INT DEFAULT 1");
        echo "Added quantity\n";
    } catch (Exception $e) { echo $e->getMessage() . "\n"; }
    
} else {
    echo "DB Connection Failed: " . $db_error;
}
?>