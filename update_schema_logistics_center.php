<?php
require 'db.php';

if ($pdo) {
    // 1. Add contact_number to users
    try {
        $pdo->exec("ALTER TABLE users ADD COLUMN contact_number VARCHAR(20) NULL");
        echo "Added contact_number to users<br>";
    } catch (Exception $e) { echo "Contact number error: " . $e->getMessage() . "<br>"; }

    // 2. Update Donations Status
    try {
        // Adding 'Received' to the list
        $pdo->exec("ALTER TABLE donations MODIFY COLUMN status ENUM('Pending', 'Assigned', 'Picked Up', 'Received', 'Processed', 'Rejected') DEFAULT 'Pending'");
        echo "Updated donations status ENUM<br>";
    } catch (Exception $e) { echo "Donations status error: " . $e->getMessage() . "<br>"; }

    // 3. Update Requests Status
    try {
        // Adding 'Delivered' to the list
        $pdo->exec("ALTER TABLE requests MODIFY COLUMN status ENUM('Pending', 'Approved', 'Rejected', 'Delivered') DEFAULT 'Pending'");
        echo "Updated requests status ENUM<br>";
    } catch (Exception $e) { echo "Requests status error: " . $e->getMessage() . "<br>"; }

    // 4. Update Inventory Status
    try {
        // Adding 'Disposed' to the list
        $pdo->exec("ALTER TABLE inventory MODIFY COLUMN status ENUM('Available', 'Allocated', 'Disposed') DEFAULT 'Available'");
        echo "Updated inventory status ENUM<br>";
    } catch (Exception $e) { echo "Inventory status error: " . $e->getMessage() . "<br>"; }

} else {
    echo "DB Connection Failed";
}
