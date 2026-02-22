<?php
require 'db.php';

if ($pdo) {
    try {
        // 1. Update Users Role Enum
        // Note: Modifying ENUM in MySQL requires listing all values again
        $pdo->exec("ALTER TABLE users MODIFY COLUMN role ENUM('retailer', 'lgu', 'partner', 'admin', 'picker') NOT NULL");
        echo "Updated users role ENUM\n";
    } catch (Exception $e) { echo "Role update error (might already exist): " . $e->getMessage() . "\n"; }

    try {
        // 2. Update Donations Status Enum
        $pdo->exec("ALTER TABLE donations MODIFY COLUMN status ENUM('Pending', 'Assigned', 'Picked Up', 'Processed', 'Rejected') DEFAULT 'Pending'");
        echo "Updated donations status ENUM\n";
    } catch (Exception $e) { echo "Status update error (might already exist): " . $e->getMessage() . "\n"; }

    try {
        // 3. Add assigned_to column
        $pdo->exec("ALTER TABLE donations ADD COLUMN assigned_to INT NULL");
        $pdo->exec("ALTER TABLE donations ADD CONSTRAINT fk_assigned_to FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL");
        echo "Added assigned_to column\n";
    } catch (Exception $e) { echo "Assigned_to error (might already exist): " . $e->getMessage() . "\n"; }

    // 4. Seed Pickers
    try {
        $password = password_hash('default', PASSWORD_DEFAULT);
        
        // Picker 1
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute(['picker1@lgu.gov']);
        if (!$stmt->fetch()) {
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'picker')");
            $stmt->execute(['LGU Picker 1', 'picker1@lgu.gov', $password]);
            echo "Created Picker 1\n";
        }

        // Picker 2
        $stmt->execute(['picker2@lgu.gov']);
        if (!$stmt->fetch()) {
            $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, 'picker')");
            $stmt->execute(['LGU Picker 2', 'picker2@lgu.gov', $password]);
            echo "Created Picker 2\n";
        }

    } catch (Exception $e) { echo "Seeding error: " . $e->getMessage() . "\n"; }

} else {
    echo "DB Connection Failed\n";
}
?>