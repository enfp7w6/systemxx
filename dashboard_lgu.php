<?php
session_save_path(__DIR__ . '/sessions');
session_start();
require_once 'db.php';

// Allow LGU and Picker roles
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['lgu', 'picker', 'admin'])) {
    header("Location: login.php");
    exit;
}

$view = $_GET['view'] ?? 'overview';
$message = '';

// Handle Actions
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // 1. Logistics: Mark as Collected (Inbound)
    if (isset($_POST['mark_collected'])) {
        $id = $_POST['donation_id'];
        try {
            $stmt = $pdo->prepare("UPDATE donations SET status = 'Received' WHERE id = ?");
            $stmt->execute([$id]);
            $message = "Donation #$id marked as Collected (Received at Facility).";
        } catch (Exception $e) { $message = "Error: " . $e->getMessage(); }
    }

    // 2. Logistics: Confirm Delivery (Outbound - Partner)
    if (isset($_POST['confirm_delivery'])) {
        $req_id = $_POST['request_id'];
        try {
            $pdo->beginTransaction();
            // Update Request Status
            $stmt = $pdo->prepare("UPDATE requests SET status = 'Delivered' WHERE id = ?");
            $stmt->execute([$req_id]);
            
            // Get Inventory ID to mark as 'Allocated' (already allocated, but maybe we want to keep it or mark as Delivered/Gone?)
            // Inventory status 'Allocated' is fine, or we can add 'Delivered' to inventory too?
            // For now, keeping inventory as 'Allocated' is fine, or maybe 'Disposed' if it's gone?
            // Let's leave inventory as 'Allocated' as per schema, or maybe we don't touch it.
            
            $pdo->commit();
            $message = "Delivery confirmed for Request #$req_id.";
        } catch (Exception $e) { 
            $pdo->rollBack();
            $message = "Error: " . $e->getMessage(); 
        }
    }

    // 3. Logistics: Confirm Disposal (Outbound - Waste)
    if (isset($_POST['confirm_disposal'])) {
        $inv_id = $_POST['inventory_id'];
        try {
            $stmt = $pdo->prepare("UPDATE inventory SET status = 'Disposed' WHERE id = ?");
            $stmt->execute([$inv_id]);
            $message = "Inventory #$inv_id marked as Disposed.";
        } catch (Exception $e) { $message = "Error: " . $e->getMessage(); }
    }

    // 4. Overview: Process Donation (Received -> Processed)
    if (isset($_POST['process_donation'])) {
        $donation_id = $_POST['donation_id'];
        $points = $_POST['points'] ?? 0;
        
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare("SELECT material_type_id, condition_id, quantity FROM donations WHERE id = ?");
            $stmt->execute([$donation_id]);
            $donation = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($donation) {
                // Add to Inventory
                $stmt = $pdo->prepare("INSERT INTO inventory (donation_id, material_type_id, condition_id, quantity) VALUES (?, ?, ?, ?)");
                $stmt->execute([$donation_id, $donation['material_type_id'], $donation['condition_id'], $donation['quantity']]);
                
                // Update Donation (Status + Points)
                $stmt = $pdo->prepare("UPDATE donations SET status = 'Processed', points_awarded = ? WHERE id = ?");
                $stmt->execute([$points, $donation_id]);
    
                // Award Points to User
                $stmt = $pdo->prepare("UPDATE users SET points = points + ? WHERE id = (SELECT donor_id FROM donations WHERE id = ?)");
                $stmt->execute([$points, $donation_id]);
                
                $pdo->commit();
                $message = "Donation #$donation_id processed into Inventory. Points awarded: $points";
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            $message = "Error: " . $e->getMessage();
        }
    }

    // 5. Partner Mgmt: Handle Requests
    if (isset($_POST['handle_request'])) {
        $request_id = $_POST['request_id'];
        $action = $_POST['request_action'];
        
        try {
            if ($action === 'approve') {
                $stmt = $pdo->prepare("SELECT inventory_id FROM requests WHERE id = ?");
                $stmt->execute([$request_id]);
                $inv_id = $stmt->fetchColumn();
                
                $pdo->beginTransaction();
                $pdo->prepare("UPDATE requests SET status = 'Approved' WHERE id = ?")->execute([$request_id]);
                $pdo->prepare("UPDATE inventory SET status = 'Allocated' WHERE id = ?")->execute([$inv_id]);
                $pdo->commit();
                $message = "Request Approved.";
            } elseif ($action === 'decline') {
                $pdo->prepare("UPDATE requests SET status = 'Rejected' WHERE id = ?")->execute([$request_id]);
                $message = "Request Declined.";
            }
        } catch (Exception $e) { $message = "Error: " . $e->getMessage(); }
    }
}

// Data Fetching based on View
// Common: Metrics for Header/Sidebar?
// Let's fetch data specifically for the view to optimize.

// LOGISTICS VIEW DATA
$logistics_inbound = [];
$logistics_outbound_partners = [];
$logistics_outbound_waste = [];
$metrics = ['pickups' => 0, 'deliveries' => 0, 'disposal' => 0];

if ($view === 'logistics') {
    // 1. Inbound (Pending Pickups)
    $logistics_inbound = $pdo->query("SELECT d.*, u.name as donor_name, u.contact_number, m.name as mat_name, c.name as cond_name 
        FROM donations d 
        JOIN users u ON d.donor_id = u.id 
        LEFT JOIN material_types m ON d.material_type_id = m.id 
        LEFT JOIN conditions c ON d.condition_id = c.id
        WHERE d.status IN ('Pending', 'Assigned') 
        ORDER BY d.created_at ASC")->fetchAll(PDO::FETCH_ASSOC);

    // 2. Outbound Partners (Approved Requests)
    $logistics_outbound_partners = $pdo->query("SELECT r.*, u.name as partner_name, u.address as delivery_address, m.name as mat_name, i.quantity, i.unit 
        FROM requests r 
        JOIN users u ON r.partner_id = u.id 
        JOIN inventory i ON r.inventory_id = i.id 
        JOIN material_types m ON i.material_type_id = m.id 
        WHERE r.status = 'Approved' 
        ORDER BY r.created_at ASC")->fetchAll(PDO::FETCH_ASSOC);

    // 3. Outbound Waste (Inventory Waste & Available)
    $logistics_outbound_waste = $pdo->query("SELECT i.*, m.name as mat_name, c.name as cond_name 
        FROM inventory i 
        JOIN material_types m ON i.material_type_id = m.id 
        JOIN conditions c ON i.condition_id = c.id 
        WHERE c.name = 'Waste/Unusable' AND i.status = 'Available' 
        ORDER BY i.created_at ASC")->fetchAll(PDO::FETCH_ASSOC);

    $metrics['pickups'] = count($logistics_inbound);
    $metrics['deliveries'] = count($logistics_outbound_partners);
    $metrics['disposal'] = count($logistics_outbound_waste); // Or count batches?
}

// OVERVIEW DATA
$overview_donations = [];
$overview_requests = [];
if ($view === 'overview') {
    // Incoming Donations (Received at Facility, waiting for processing)
    $overview_donations = $pdo->query("SELECT d.*, u.name as donor_name, m.name as mat_name, c.name as cond_name 
        FROM donations d 
        JOIN users u ON d.donor_id = u.id 
        LEFT JOIN material_types m ON d.material_type_id = m.id 
        LEFT JOIN conditions c ON d.condition_id = c.id
        WHERE d.status = 'Received' 
        ORDER BY d.created_at ASC")->fetchAll(PDO::FETCH_ASSOC);
        
    // Partner Requests (Pending Approval)
    $overview_requests = $pdo->query("SELECT r.*, u.name as partner_name, m.name as mat_name, i.quantity 
        FROM requests r 
        JOIN users u ON r.partner_id = u.id 
        JOIN inventory i ON r.inventory_id = i.id 
        JOIN material_types m ON i.material_type_id = m.id 
        WHERE r.status = 'Pending'")->fetchAll(PDO::FETCH_ASSOC);
}

// INVENTORY DATA
$inventory_items = [];
if ($view === 'inventory') {
    $inventory_items = $pdo->query("SELECT i.*, m.name as mat_name, c.name as cond_name, d.description as origin 
        FROM inventory i 
        JOIN material_types m ON i.material_type_id = m.id 
        JOIN conditions c ON i.condition_id = c.id 
        LEFT JOIN donations d ON i.donation_id = d.id 
        ORDER BY i.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>LGU Dashboard - Refabrique</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-container { padding: 2rem 5%; }
        .nav-tabs { display: flex; gap: 1rem; margin-bottom: 2rem; border-bottom: 1px solid #333; padding-bottom: 0.5rem; }
        .nav-link { color: #888; text-decoration: none; padding: 0.5rem 1rem; border-radius: 5px; transition: all 0.3s; }
        .nav-link:hover, .nav-link.active { color: #fff; background: #333; }
        .nav-link.active { color: var(--accent-green); font-weight: bold; border-bottom: 2px solid var(--accent-green); }
        
        .section { margin-bottom: 3rem; }
        .card { background: #1a1a1c; padding: 1.5rem; border-radius: 15px; border: 1px solid #333; margin-bottom: 1rem; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 0.8rem; text-align: left; border-bottom: 1px solid #333; font-size: 0.9rem; }
        h2 { color: var(--accent-green); margin-bottom: 1rem; border-bottom: 2px solid #333; padding-bottom: 0.5rem; }
        
        .metric-cards { display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; margin-bottom: 2rem; }
        .metric-card { background: #222; padding: 1rem; border-radius: 10px; text-align: center; border: 1px solid #444; }
        .metric-val { font-size: 2rem; font-weight: bold; color: #fff; }
        .metric-label { font-size: 0.9rem; color: #aaa; }
    </style>
</head>
<body>
    <header>
        <div class="logo">
            <span>Refabrique<br>LGU / Operations</span>
        </div>
        <div style="display: flex; gap: 1rem; align-items: center;">
            <span>Hi, <?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></span>
            <a href="logout.php" class="btn-signin" style="background: transparent; border: 1px solid var(--accent-green);">Logout</a>
        </div>
    </header>

    <main class="dashboard-container">
        
        <!-- Navigation -->
        <nav class="nav-tabs">
            <a href="?view=overview" class="nav-link <?php echo $view=='overview'?'active':''; ?>">Dashboard Overview</a>
            <a href="?view=inventory" class="nav-link <?php echo $view=='inventory'?'active':''; ?>">Inventory Management</a>
            <a href="?view=logistics" class="nav-link <?php echo $view=='logistics'?'active':''; ?>">Logistics Center</a>

        </nav>

        <?php if ($message): ?>
            <div class="message-overlay" onclick="this.remove()">
                <div class="message success" onclick="this.parentElement.remove()">
                    <?php echo $message; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- LOGISTICS CENTER VIEW -->
        <?php if ($view === 'logistics'): ?>
            <div class="metric-cards">
                <div class="metric-card">
                    <div class="metric-val"><?php echo $metrics['pickups']; ?></div>
                    <div class="metric-label">Pickups Pending</div>
                </div>
                <div class="metric-card">
                    <div class="metric-val"><?php echo $metrics['deliveries']; ?></div>
                    <div class="metric-label">Deliveries Ready</div>
                </div>
                <div class="metric-card">
                    <div class="metric-val"><?php echo $metrics['disposal']; ?></div>
                    <div class="metric-label">Disposal Trip Needed</div>
                </div>
            </div>

            <!-- 1. Inbound -->
            <div class="section">
                <h2>Inbound Logistics - Pickups from Donors</h2>
                <div class="card">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Retailer/Shop</th>
                                <th>Address</th>
                                <th>Contact</th>
                                <th>Estimated Items</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logistics_inbound as $d): ?>
                            <tr>
                                <td>DON-<?php echo str_pad($d['id'], 3, '0', STR_PAD_LEFT); ?></td>
                                <td><?php echo htmlspecialchars($d['donor_name']); ?></td>
                                <td><?php echo htmlspecialchars($d['pickup_address']); ?></td>
                                <td><?php echo htmlspecialchars($d['contact_number'] ?? 'N/A'); ?></td>
                                <td><?php echo $d['quantity']; ?> kg (<?php echo $d['mat_name']; ?>)</td>
                                <td>
                                    <form method="POST">
                                        <input type="hidden" name="donation_id" value="<?php echo $d['id']; ?>">
                                        <button type="submit" name="mark_collected" class="btn-signin" style="padding: 0.3rem 0.8rem; font-size: 0.8rem;">Mark as Collected</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($logistics_inbound)): ?><tr><td colspan="6" style="text-align:center; color:#666;">No pending pickups.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 2. Outbound Partners -->
            <div class="section">
                <h2>Outbound Logistics - Deliveries to Partners (The Usable)</h2>
                <div class="card">
                    <table>
                        <thead>
                            <tr>
                                <th>Alloc ID</th>
                                <th>Partner Name</th>
                                <th>Delivery Address</th>
                                <th>Materials</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logistics_outbound_partners as $r): ?>
                            <tr>
                                <td>ALLOC-<?php echo str_pad($r['id'], 3, '0', STR_PAD_LEFT); ?></td>
                                <td><?php echo htmlspecialchars($r['partner_name']); ?></td>
                                <td><?php echo htmlspecialchars($r['delivery_address'] ?? 'N/A'); ?></td>
                                <td><?php echo $r['quantity'] . ' ' . $r['unit'] . ' ' . $r['mat_name']; ?></td>
                                <td>
                                    <form method="POST">
                                        <input type="hidden" name="request_id" value="<?php echo $r['id']; ?>">
                                        <button type="submit" name="confirm_delivery" class="btn-signin" style="padding: 0.3rem 0.8rem; font-size: 0.8rem;">Confirm Delivery</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($logistics_outbound_partners)): ?><tr><td colspan="5" style="text-align:center; color:#666;">No pending deliveries.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 3. Outbound Waste -->
            <div class="section">
                <h2>Outbound Logistics - Waste Disposal (The Trash)</h2>
                <div class="card">
                    <table>
                        <thead>
                            <tr>
                                <th>Batch ID</th>
                                <th>Total Weight</th>
                                <th>Materials Summary</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($logistics_outbound_waste as $i): ?>
                            <tr>
                                <td>DISP-<?php echo str_pad($i['id'], 3, '0', STR_PAD_LEFT); ?></td>
                                <td><?php echo $i['quantity'] . ' ' . $i['unit']; ?></td>
                                <td><?php echo $i['mat_name']; ?> (<?php echo $i['cond_name']; ?>)</td>
                                <td>
                                    <form method="POST">
                                        <input type="hidden" name="inventory_id" value="<?php echo $i['id']; ?>">
                                        <button type="submit" name="confirm_disposal" class="btn-signin" style="padding: 0.3rem 0.8rem; font-size: 0.8rem; background-color: #ff5252;">Confirm Disposal</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($logistics_outbound_waste)): ?><tr><td colspan="4" style="text-align:center; color:#666;">No waste for disposal.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- OVERVIEW VIEW -->
        <?php if ($view === 'overview'): ?>
            <div class="section">
                <h2>Processing Queue (Received at Facility)</h2>
                <p style="color: #888; margin-bottom: 1rem;">Donations collected by logistics, waiting for sorting/processing.</p>
                <div class="card">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Donor</th>
                                <th>Details</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($overview_donations as $d): ?>
                            <tr>
                                <td>#<?php echo $d['id']; ?></td>
                                <td><?php echo htmlspecialchars($d['donor_name']); ?></td>
                                <td><?php echo $d['quantity']; ?> kg <?php echo $d['mat_name']; ?></td>
                                <td><span style="color: var(--accent-green);"><?php echo $d['status']; ?></span></td>
                                <td>
                                    <form method="POST" style="display:flex; gap: 0.5rem; align-items:center;">
                                        <input type="hidden" name="process_donation" value="1">
                                        <input type="hidden" name="donation_id" value="<?php echo $d['id']; ?>">
                                        <input type="number" name="points" placeholder="Pts" style="width: 60px; padding: 0.3rem; background: #222; border: 1px solid #444; color: #fff; border-radius: 4px;" required>
                                        <button type="submit" class="btn-signin" style="padding: 0.3rem 0.8rem;">Process</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if(empty($overview_donations)): ?><tr><td colspan="5" style="text-align:center; color:#666;">No items waiting for processing.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="section">
                <h2>Partner Requests (Pending)</h2>
                <div class="card">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Partner</th>
                                <th>Item</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($overview_requests as $r): ?>
                            <tr>
                                <td>#<?php echo $r['id']; ?></td>
                                <td><?php echo htmlspecialchars($r['partner_name']); ?></td>
                                <td><?php echo $r['quantity']; ?> kg <?php echo $r['mat_name']; ?></td>
                                <td><?php echo $r['status']; ?></td>
                                <td>
                                    <form method="POST">
                                        <input type="hidden" name="handle_request" value="1">
                                        <input type="hidden" name="request_id" value="<?php echo $r['id']; ?>">
                                        <button type="submit" name="request_action" value="approve" class="btn-signin" style="padding: 0.2rem 0.5rem;">Approve</button>
                                        <button type="submit" name="request_action" value="decline" class="btn-signin" style="padding: 0.2rem 0.5rem; background:#555;">Decline</button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- INVENTORY VIEW -->
        <?php if ($view === 'inventory'): ?>
            <div class="section">
                <h2>Central Inventory</h2>
                <div class="card">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Material</th>
                                <th>Condition</th>
                                <th>Qty</th>
                                <th>Status</th>
                                <th>Origin</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($inventory_items as $i): ?>
                            <tr>
                                <td>#<?php echo $i['id']; ?></td>
                                <td><?php echo $i['mat_name']; ?></td>
                                <td><?php echo $i['cond_name']; ?></td>
                                <td><?php echo $i['quantity'] . ' ' . $i['unit']; ?></td>
                                <td><?php echo $i['status']; ?></td>
                                <td><?php echo $i['donation_id'] ? "Donation #{$i['donation_id']}" : 'Manual'; ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>



    </main>
</body>
</html>
