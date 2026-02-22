DROP DATABASE IF EXISTS empowered_energy;
CREATE DATABASE empowered_energy;
USE empowered_energy;

-- Users Table with Roles
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('retailer', 'lgu', 'partner', 'admin') NOT NULL,
    address TEXT, -- For Retailers/Partners
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Master Data: Material Types
CREATE TABLE material_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
);

-- Master Data: Material Conditions
CREATE TABLE conditions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE
);

-- Donations (From Retailer)
CREATE TABLE donations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    donor_id INT NOT NULL,
    description TEXT,
    pickup_address TEXT NOT NULL,
    material_type_id INT,
    condition_id INT,
    quantity INT DEFAULT 1,
    status ENUM('Pending', 'Picked Up', 'Processed', 'Rejected') DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (donor_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (material_type_id) REFERENCES material_types(id),
    FOREIGN KEY (condition_id) REFERENCES conditions(id)
);

-- Inventory (Managed by LGU)
CREATE TABLE inventory (
    id INT AUTO_INCREMENT PRIMARY KEY,
    donation_id INT, -- Can be null if manual entry
    material_type_id INT,
    condition_id INT,
    quantity INT NOT NULL DEFAULT 1,
    unit VARCHAR(20) DEFAULT 'kg',
    status ENUM('Available', 'Allocated') DEFAULT 'Available',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (donation_id) REFERENCES donations(id) ON DELETE SET NULL,
    FOREIGN KEY (material_type_id) REFERENCES material_types(id),
    FOREIGN KEY (condition_id) REFERENCES conditions(id)
);

-- Requests (From Partners)
CREATE TABLE requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    partner_id INT NOT NULL,
    inventory_id INT NOT NULL,
    status ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (partner_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (inventory_id) REFERENCES inventory(id) ON DELETE CASCADE
);

-- Audit Logs (For Admin)
CREATE TABLE audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT,
    action VARCHAR(255),
    details TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- SEED DATA
-- Password is 'password123' for all seeded users (hash generated via PHP password_hash)
-- $2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi is 'password' (standard laravel default, using simple hash here for example or generating one)
-- Let's use a known hash for 'password': $2y$10$n.9/d2q/../.. (We will set this via PHP setup script to be sure)

INSERT INTO material_types (name) VALUES ('Cotton'), ('Polyester'), ('Denim'), ('Silk'), ('Wool'), ('Mixed');
INSERT INTO conditions (name) VALUES ('New'), ('Good'), ('Fair'), ('Recyclable');

