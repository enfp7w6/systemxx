<?php
require 'db.php';

// Drop existing tables
$tables = ['user_vouchers', 'vouchers', 'requests', 'inventory', 'donations', 'conditions', 'material_types', 'users', 'audit_logs'];
foreach ($tables as $t) {
    $pdo->exec("DROP TABLE IF EXISTS $t");
}

// Create Tables
try {
    $pdo->exec("
    CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE,
        email TEXT NOT NULL UNIQUE,
        password TEXT NOT NULL,
        role TEXT CHECK(role IN ('retailer', 'lgu', 'partner', 'admin', 'picker')) NOT NULL,
        address TEXT,
        contact_number TEXT,
        points INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    );

    CREATE TABLE material_types (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE
    );

    CREATE TABLE conditions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL UNIQUE
    );

    CREATE TABLE donations (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        donor_id INTEGER NOT NULL,
        description TEXT,
        pickup_address TEXT NOT NULL,
        material_type_id INTEGER,
        condition_id INTEGER,
        quantity INTEGER DEFAULT 1,
        status TEXT CHECK(status IN ('Pending', 'Assigned', 'Picked Up', 'Received', 'Processed', 'Rejected')) DEFAULT 'Pending',
        assigned_to INTEGER,
        points_awarded INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (donor_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (material_type_id) REFERENCES material_types(id),
        FOREIGN KEY (condition_id) REFERENCES conditions(id),
        FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
    );

    CREATE TABLE inventory (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        donation_id INTEGER,
        material_type_id INTEGER,
        condition_id INTEGER,
        quantity INTEGER NOT NULL DEFAULT 1,
        unit TEXT DEFAULT 'kg',
        status TEXT CHECK(status IN ('Available', 'Allocated', 'Disposed')) DEFAULT 'Available',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (donation_id) REFERENCES donations(id) ON DELETE SET NULL,
        FOREIGN KEY (material_type_id) REFERENCES material_types(id),
        FOREIGN KEY (condition_id) REFERENCES conditions(id)
    );

    CREATE TABLE requests (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        partner_id INTEGER NOT NULL,
        inventory_id INTEGER NOT NULL,
        status TEXT CHECK(status IN ('Pending', 'Approved', 'Rejected', 'Delivered')) DEFAULT 'Pending',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (inventory_id) REFERENCES inventory(id) ON DELETE CASCADE
    );

    CREATE TABLE audit_logs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        action TEXT,
        details TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
    );

    CREATE TABLE vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code TEXT NOT NULL UNIQUE,
        description TEXT NOT NULL,
        cost INTEGER NOT NULL
    );

    CREATE TABLE user_vouchers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        voucher_id INTEGER NOT NULL,
        status TEXT DEFAULT 'Active',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (voucher_id) REFERENCES vouchers(id) ON DELETE CASCADE
    );
    ");

    // Seed Data
    $password = password_hash('default', PASSWORD_DEFAULT);

    // Users
    $users = [
        ['Admin User', 'admin@refabrique.com', 'admin'],
        ['LGU Staff', 'lgu@refabrique.com', 'lgu'],
        ['Ukay Champions', 'shop@ukay.com', 'retailer', '123 Service Rd, Bicutan', '0917-123-4567', 500],
        ['Community Hope', 'charity@partner.com', 'partner', '101 Charity Lane, Taguig', '0918-987-6543'],
        ['LGU Picker 1', 'picker1@lgu.gov', 'picker'],
        ['LGU Picker 2', 'picker2@lgu.gov', 'picker']
    ];

    foreach ($users as $u) {
        $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role, address, contact_number, points) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$u[0], $u[1], $password, $u[2], $u[3] ?? null, $u[4] ?? null, $u[5] ?? 0]);
    }

    // Materials
    $pdo->exec("INSERT INTO material_types (name) VALUES ('Cotton'), ('Polyester'), ('Denim'), ('Silk'), ('Wool'), ('Mixed')");

    // Conditions
    $pdo->exec("INSERT INTO conditions (name) VALUES ('Wearable'), ('Usable'), ('Waste/Unusable')");

    // Seed Donations (Pending)
    // Donor ID 3 is Retailer
    // Condition 2 is Usable, 3 is Waste
    $pdo->exec("INSERT INTO donations (donor_id, description, pickup_address, material_type_id, condition_id, quantity, status) VALUES 
    (3, '3 Bales of Cotton', '123 Service Rd, Bicutan', 1, 2, 25, 'Pending'),
    (3, '5 Sacks Mixed', '456 Main St, North Signal', 6, 3, 40, 'Pending')");

    // Seed Inventory (Available)
    $pdo->exec("INSERT INTO inventory (material_type_id, condition_id, quantity, unit, status) VALUES 
    (1, 1, 50, 'kg', 'Available'),
    (3, 2, 20, 'kg', 'Available'),
    (6, 3, 15, 'kg', 'Available')"); // Waste item

    // Seed Requests (Approved -> Ready for Delivery)
    // Partner ID 4
    $pdo->exec("INSERT INTO inventory (material_type_id, condition_id, quantity, unit, status) VALUES (1, 2, 100, 'kg', 'Allocated')");
    $inv_id = $pdo->lastInsertId();
    $pdo->exec("INSERT INTO requests (partner_id, inventory_id, status) VALUES (4, $inv_id, 'Approved')");

    // Seed Vouchers
    // 1 kg of material approx 10 points. 
    // Small rewards: 50-100 pts (5-10kg donation)
    // Medium rewards: 200-500 pts (20-50kg donation)
    // Large rewards: 800-1500 pts (80-150kg donation)
    $pdo->exec("INSERT INTO vouchers (code, description, cost) VALUES 
    ('GROCERY_500', 'P500 Grocery Voucher (Puregold/Savemore)', 200),
    ('RICE_5KG', '5kg Rice Sack', 150),
    ('CANNED_GOODS', 'Assorted Canned Goods Pack', 80),
    ('MEDICINE_DISCOUNT', '20% Discount at Generic Pharmacy', 50),
    ('ELEC_BILL_100', 'P100 off Electricity Bill', 100),
    ('TAX_DISCOUNT_20', '20% Discount on Business Permit Renewal', 400),
    ('ECO_CERT', 'Green Business Certification Fee Waiver', 300),
    ('WASTE_COLL_FREE', 'Free Special Waste Collection Service', 150)");

    echo "Database initialized successfully with SQLite.";

} catch (PDOException $e) {
    echo "DB Error: " . $e->getMessage();
}
