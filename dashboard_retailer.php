<?php
session_save_path(__DIR__ . '/sessions');
session_start();
require_once 'db.php';

// Access Control
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'retailer') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';

// Fetch Current User Data (Initial)
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
$stmt->execute(['id' => $user_id]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

// Handle Actions
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // Update Profile
    if (isset($_POST['update_profile'])) {
        $name = trim($_POST['name']);
        $address = trim($_POST['address']);
        $new_password = $_POST['new_password'];
        
        // Build Update Query
        $sql = "UPDATE users SET name = :name, address = :address";
        $params = ['name' => $name, 'address' => $address, 'id' => $user_id];
        
        if (!empty($new_password)) {
            $sql .= ", password = :password";
            $params['password'] = password_hash($new_password, PASSWORD_DEFAULT);
        }
        
        $sql .= " WHERE id = :id";
        
        try {
            $stmt = $pdo->prepare($sql);
            if ($stmt->execute($params)) {
                $message = "Profile updated successfully.";
                $user['name'] = $name;
                $user['address'] = $address; 
            }
        } catch (PDOException $e) {
            $message = "Error updating profile: " . $e->getMessage();
        }
    }

    // Submit Donation
    if (isset($_POST['submit_donation'])) {
        $type_id = $_POST['material_type'];
        $cond_id = $_POST['condition'];
        $quantity = $_POST['quantity'];
        $notes = trim($_POST['notes']);
        $address = trim($_POST['pickup_address']);
        
        // Fetch Master Data for description
        $types = $pdo->query("SELECT * FROM material_types")->fetchAll(PDO::FETCH_ASSOC);
        $conditions = $pdo->query("SELECT * FROM conditions")->fetchAll(PDO::FETCH_ASSOC);
        
        $type_name = 'Unknown';
        $cond_name = 'Unknown';
        foreach($types as $t) if($t['id'] == $type_id) $type_name = $t['name'];
        foreach($conditions as $c) if($c['id'] == $cond_id) $cond_name = $c['name'];
        
        $description = "Material: $type_name | Condition: $cond_name | Qty: $quantity kg";
        if ($notes) $description .= " | Notes: $notes";
        
        if ($address) {
            $stmt = $pdo->prepare("INSERT INTO donations (donor_id, description, pickup_address, material_type_id, condition_id, quantity) VALUES (:id, :desc, :addr, :type, :cond, :qty)");
            if ($stmt->execute(['id' => $user_id, 'desc' => $description, 'addr' => $address, 'type' => $type_id, 'cond' => $cond_id, 'qty' => $quantity])) {
                $message = "Donation submitted successfully!";
            } else {
                $message = "Error submitting donation.";
            }
        }
    }

    // Redeem Voucher
    if (isset($_POST['redeem_voucher'])) {
        $voucher_id = $_POST['voucher_id'];
        $cost = $_POST['cost'];

        if ($user['points'] >= $cost) {
            $pdo->beginTransaction();
            try {
                // Deduct Points
                $stmt = $pdo->prepare("UPDATE users SET points = points - ? WHERE id = ?");
                $stmt->execute([$cost, $user_id]);

                // Add Voucher to User
                $stmt = $pdo->prepare("INSERT INTO user_vouchers (user_id, voucher_id) VALUES (?, ?)");
                $stmt->execute([$user_id, $voucher_id]);

                $pdo->commit();
                $message = "Voucher redeemed successfully!";
                
                // Refresh User Data (Points)
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id");
                $stmt->execute(['id' => $user_id]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "Error redeeming voucher: " . $e->getMessage();
            }
        } else {
            $message = "Insufficient points to redeem this voucher.";
        }
    }
}

// Fetch Master Data
$types = $pdo->query("SELECT * FROM material_types")->fetchAll(PDO::FETCH_ASSOC);
$conditions = $pdo->query("SELECT * FROM conditions")->fetchAll(PDO::FETCH_ASSOC);

// Fetch Data
$donations = $pdo->prepare("SELECT * FROM donations WHERE donor_id = :id ORDER BY created_at DESC");
$donations->execute(['id' => $user_id]);
$donations = $donations->fetchAll(PDO::FETCH_ASSOC);

$available_vouchers = $pdo->query("SELECT * FROM vouchers ORDER BY cost ASC")->fetchAll(PDO::FETCH_ASSOC);

$my_vouchers = $pdo->prepare("SELECT uv.*, v.code, v.description FROM user_vouchers uv JOIN vouchers v ON uv.voucher_id = v.id WHERE uv.user_id = :id ORDER BY uv.created_at DESC");
$my_vouchers->execute(['id' => $user_id]);
$my_vouchers = $my_vouchers->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Retailer Dashboard - Refabrique</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-container { padding: 2rem 5%; }
        .dashboard-grid { display: grid; grid-template-columns: 1fr 2fr; gap: 2rem; }
        .card { background: #1a1a1c; padding: 2rem; border-radius: 20px; border: 1px solid #333; margin-bottom: 2rem; }
        .card h2 { color: var(--accent-green); margin-bottom: 1.5rem; display: flex; justify-content: space-between; align-items: center; }
        .table-container { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        th, td { padding: 1rem; text-align: left; border-bottom: 1px solid #333; }
        th { color: var(--gray-text); }
        .status-badge { padding: 0.25rem 0.75rem; border-radius: 50px; font-size: 0.8rem; font-weight: 600; }
        .status-Pending { background: #ff9800; color: #000; }
        .status-Picked { background: #2196f3; color: #fff; }
        .status-Processed { background: var(--accent-green); color: #fff; }
        .status-Rejected { background: #f44336; color: #fff; }
        
        .voucher-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 1rem; }
        .voucher-card { background: #050507; border: 1px solid #333; padding: 1rem; border-radius: 10px; text-align: center; }
        .voucher-cost { color: var(--accent-green); font-weight: 700; font-size: 1.2rem; margin: 0.5rem 0; }
        .points-display { background: var(--accent-green); color: #fff; padding: 0.5rem 1rem; border-radius: 50px; font-weight: 700; }
    </style>
</head>
<body>
    <header>
        <div class="logo">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" width="32" height="32">
                <path d="M4 12c0 4.418 3.582 8 8 8s8-3.582 8-8" stroke="#fff"/>
                <path d="M16 12l-4 4-4-4" stroke="#00C853"/>
            </svg>
            <span>Refabrique<br>Retailer</span>
        </div>
        <div style="display: flex; gap: 1rem; align-items: center;">
            <span class="points-display"><?php echo number_format($user['points']); ?> Pts</span>
            <span><?php echo htmlspecialchars($user['name']); ?></span>
            <a href="logout.php" class="btn-signin" style="background: transparent; border: 1px solid var(--accent-green);">Logout</a>
        </div>
    </header>

    <main class="dashboard-container">
        <?php if ($message): ?>
            <div class="message-overlay" onclick="closeMessage()"></div>
            <div class="message <?php echo strpos($message, 'Error') !== false ? 'error' : 'success'; ?>" onclick="closeMessage()">
                <?php echo $message; ?>
                <div style="font-size: 0.8rem; margin-top: 1rem; opacity: 0.7;">(Tap to dismiss)</div>
            </div>
            <script>
                document.body.classList.add('no-scroll');
                function closeMessage() {
                    const msg = document.querySelector('.message');
                    const overlay = document.querySelector('.message-overlay');
                    if (msg) msg.remove();
                    if (overlay) overlay.remove();
                    document.body.classList.remove('no-scroll');
                }
            </script>
        <?php endif; ?>

        <div class="dashboard-grid">
            <!-- Left Column -->
            <div class="left-col">
                <!-- Profile -->
                <div class="card">
                    <h2>My Profile</h2>
                    <form method="POST">
                        <input type="hidden" name="update_profile" value="1">
                        <div class="input-group">
                            <label>Full Name</label>
                            <input type="text" name="name" value="<?php echo htmlspecialchars($user['name'] ?? ''); ?>" required>
                        </div>
                        <div class="input-group">
                            <label>Default Pickup Address</label>
                            <input type="text" name="address" value="<?php echo htmlspecialchars($user['address'] ?? ''); ?>" placeholder="Enter your shop address" required>
                        </div>
                        <div class="input-group">
                            <label>New Password (leave blank to keep current)</label>
                            <input type="password" name="new_password" placeholder="Min. 6 characters">
                        </div>
                        <button type="submit" class="btn-submit">Update Profile</button>
                    </form>
                </div>

                <!-- New Donation -->
                <div class="card">
                    <h2>Log New Donation</h2>
                    <form method="POST">
                        <input type="hidden" name="submit_donation" value="1">
                        
                        <div class="input-group">
                            <label>Material Type</label>
                            <select name="material_type" style="width: 100%; background: #050507; border: 1px solid #333; color: #fff; padding: 1rem; border-radius: 10px;" required>
                                <option value="">Select Material</option>
                                <?php foreach ($types as $t): ?>
                                    <option value="<?php echo $t['id']; ?>"><?php echo $t['name']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="input-group">
                            <label>Condition</label>
                            <select name="condition" style="width: 100%; background: #050507; border: 1px solid #333; color: #fff; padding: 1rem; border-radius: 10px;" required>
                                <option value="">Select Condition</option>
                                <?php foreach ($conditions as $c): ?>
                                    <option value="<?php echo $c['id']; ?>"><?php echo $c['name']; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="input-group">
                            <label>Estimated Quantity (kg)</label>
                            <input type="number" name="quantity" min="1" step="0.1" style="width: 100%; background: #050507; border: 1px solid #333; color: #fff; padding: 1rem; border-radius: 10px;" placeholder="e.g. 50" required>
                        </div>

                        <div class="input-group">
                            <label>Additional Notes (Optional)</label>
                            <textarea name="notes" rows="2" style="width: 100%; background: #050507; border: 1px solid #333; color: #fff; padding: 1rem; border-radius: 10px;" placeholder="Specific details..."></textarea>
                        </div>

                        <div class="input-group">
                            <label>Pickup Address</label>
                            <input type="text" name="pickup_address" value="<?php echo htmlspecialchars($user['address'] ?? ''); ?>" required>
                        </div>
                        <button type="submit" class="btn-submit">Submit Donation</button>
                    </form>
                </div>
            </div>

            <!-- Right Column -->
            <div class="right-col">
                
                <!-- Rewards Section -->
                <div class="card">
                    <h2>Rewards Center</h2>
                    
                    <h3>Available Vouchers</h3>
                    <div class="voucher-grid" style="margin-bottom: 2rem;">
                        <?php foreach ($available_vouchers as $v): ?>
                            <div class="voucher-card">
                                <div style="font-weight: 600;"><?php echo htmlspecialchars($v['description']); ?></div>
                                <div class="voucher-cost"><?php echo $v['cost']; ?> Pts</div>
                                <form method="POST">
                                    <input type="hidden" name="redeem_voucher" value="1">
                                    <input type="hidden" name="voucher_id" value="<?php echo $v['id']; ?>">
                                    <input type="hidden" name="cost" value="<?php echo $v['cost']; ?>">
                                    <button type="submit" class="btn-signin" style="width: 100%; padding: 0.5rem; font-size: 0.9rem;" <?php echo ($user['points'] < $v['cost']) ? 'disabled style="opacity:0.5; cursor:not-allowed;"' : ''; ?>>Redeem</button>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <h3>My Vouchers</h3>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Description</th>
                                    <th>Redeemed On</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($my_vouchers as $mv): ?>
                                    <tr>
                                        <td style="color: var(--accent-green); font-family: monospace; font-size: 1.1rem;"><?php echo $mv['code']; ?></td>
                                        <td><?php echo htmlspecialchars($mv['description']); ?></td>
                                        <td><?php echo date('M d, Y', strtotime($mv['created_at'])); ?></td>
                                        <td><?php echo $mv['status']; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($my_vouchers)): ?>
                                    <tr><td colspan="4" style="text-align: center; color: var(--gray-text);">No vouchers redeemed yet.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Donation History -->
                <div class="card">
                    <h2>Donation History</h2>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Date</th>
                                    <th>Description</th>
                                    <th>Status</th>
                                    <th>Points</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($donations as $d): ?>
                                    <tr>
                                        <td>#<?php echo $d['id']; ?></td>
                                        <td><?php echo date('M d, Y', strtotime($d['created_at'])); ?></td>
                                        <td><?php echo htmlspecialchars($d['description']); ?></td>
                                        <td><span class="status-badge status-<?php echo explode(' ', $d['status'])[0]; ?>"><?php echo $d['status']; ?></span></td>
                                        <td><?php echo ($d['points_awarded'] > 0) ? '+' . $d['points_awarded'] : '-'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($donations)): ?>
                                    <tr><td colspan="5" style="text-align: center; color: var(--gray-text);">No donations found.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </main>
</body>
</html>
