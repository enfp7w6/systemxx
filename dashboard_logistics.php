<?php
session_save_path(__DIR__ . '/sessions');
session_start();
require_once 'db.php';

// Access Control: LGU or Admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['lgu', 'admin', 'picker'])) {
    header("Location: login.php");
    exit;
}

$message = '';

// Handle Assignment
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['assign_picker'])) {
    $donation_id = $_POST['donation_id'];
    $picker_id = $_POST['picker_id'];
    
    if ($picker_id) {
        $stmt = $pdo->prepare("UPDATE donations SET assigned_to = ?, status = 'Assigned' WHERE id = ?");
        if ($stmt->execute([$picker_id, $donation_id])) {
            $message = "Donation #$donation_id assigned to picker.";
        }
    }
}

// Handle Status Update (Mark Picked Up)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['mark_picked_up'])) {
    $donation_id = $_POST['donation_id'];
    $stmt = $pdo->prepare("UPDATE donations SET status = 'Picked Up' WHERE id = ?");
    if ($stmt->execute([$donation_id])) {
        $message = "Donation #$donation_id marked as Picked Up.";
    }
}

// Fetch Pickers
$pickers = $pdo->query("SELECT id, name FROM users WHERE role = 'picker'")->fetchAll(PDO::FETCH_ASSOC);

// Fetch Waste (Trash) Donations
$trash_donations = $pdo->query("
    SELECT d.*, u.name as donor_name, c.name as cond_name, m.name as mat_name, p.name as picker_name 
    FROM donations d 
    JOIN users u ON d.donor_id = u.id 
    JOIN conditions c ON d.condition_id = c.id 
    JOIN material_types m ON d.material_type_id = m.id 
    LEFT JOIN users p ON d.assigned_to = p.id
    WHERE c.name = 'Waste/Unusable' AND d.status IN ('Pending', 'Assigned')
    ORDER BY d.created_at ASC
")->fetchAll(PDO::FETCH_ASSOC);

// Fetch Usable Donations
$usable_donations = $pdo->query("
    SELECT d.*, u.name as donor_name, c.name as cond_name, m.name as mat_name, p.name as picker_name 
    FROM donations d 
    JOIN users u ON d.donor_id = u.id 
    JOIN conditions c ON d.condition_id = c.id 
    JOIN material_types m ON d.material_type_id = m.id 
    LEFT JOIN users p ON d.assigned_to = p.id
    WHERE c.name != 'Waste/Unusable' AND d.status IN ('Pending', 'Assigned')
    ORDER BY d.created_at ASC
")->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Logistics Dashboard - Refabrique</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .logistics-container { padding: 2rem 5%; }
        .grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; }
        .panel { background: #1a1a1c; border-radius: 15px; border: 1px solid #333; overflow: hidden; }
        .panel-header { padding: 1.5rem; border-bottom: 1px solid #333; display: flex; justify-content: space-between; align-items: center; }
        .panel-header h2 { margin: 0; font-size: 1.2rem; display: flex; align-items: center; gap: 10px; }
        .panel-body { padding: 1.5rem; max-height: 600px; overflow-y: auto; }
        
        .donation-card { background: #050507; border: 1px solid #333; padding: 1rem; border-radius: 10px; margin-bottom: 1rem; }
        .donation-card:last-child { margin-bottom: 0; }
        .meta-row { display: flex; justify-content: space-between; margin-bottom: 0.5rem; font-size: 0.9rem; color: #888; }
        .address-box { background: #222; padding: 0.5rem; border-radius: 5px; font-size: 0.9rem; margin: 0.5rem 0; display: flex; align-items: flex-start; gap: 5px; }
        
        .status-badge { padding: 2px 8px; border-radius: 4px; font-size: 0.8rem; font-weight: 600; }
        .status-Pending { background: #ff9800; color: #000; }
        .status-Assigned { background: #2196f3; color: #fff; }
        
        .actions { display: flex; gap: 10px; margin-top: 1rem; align-items: center; }
        select { background: #222; border: 1px solid #444; color: #fff; padding: 5px; border-radius: 4px; }
        
        .waste-header { border-left: 5px solid #ff5252; }
        .usable-header { border-left: 5px solid var(--accent-green); }

        /* Custom Scrollbar */
        ::-webkit-scrollbar { width: 8px; }
        ::-webkit-scrollbar-track { background: #1a1a1c; }
        ::-webkit-scrollbar-thumb { background: #333; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #555; }
    </style>
</head>
<body>
    <header>
        <div class="logo">
            <span>Refabrique<br>Logistics</span>
        </div>
        <div style="display: flex; gap: 1rem; align-items: center;">
            <a href="dashboard_lgu.php" class="btn-signin" style="background: transparent; border: 1px solid #fff;">Back to Operations</a>
            <span><?php echo htmlspecialchars($_SESSION['username']); ?></span>
            <a href="logout.php" class="btn-signin" style="background: transparent; border: 1px solid var(--accent-green);">Logout</a>
        </div>
    </header>

    <main class="logistics-container">
        <?php if ($message): ?>
            <div class="message-overlay" onclick="this.remove()">
                <div class="message success" onclick="this.parentElement.remove()">
                    <?php echo $message; ?>
                    <div style="font-size: 0.8rem; margin-top: 0.5rem; opacity: 0.7;">(Click to dismiss)</div>
                </div>
            </div>
        <?php endif; ?>

        <h1 style="margin-bottom: 2rem; font-size: 2rem;">Pickup & Drop Dashboard</h1>

        <div class="grid-2">
            <!-- WASTE / TRASH PANEL -->
            <div class="panel">
                <div class="panel-header waste-header">
                    <h2>
                        <span style="width: 10px; height: 10px; background: #ff5252; border-radius: 50%;"></span>
                        Textile Waste / Unusable Pickup
                    </h2>
                    <span class="tag"><?php echo count($trash_donations); ?> Pending</span>
                </div>
                <div class="panel-body">
                    <?php if (empty($trash_donations)): ?>
                        <p style="color: #666; text-align: center;">No unusable pickups pending.</p>
                    <?php else: ?>
                        <?php foreach ($trash_donations as $d): ?>
                            <div class="donation-card">
                                <div class="meta-row">
                                    <span style="font-weight: 600; color: #ff5252;">#<?php echo $d['id']; ?> Unusable</span>
                                    <span class="status-badge status-<?php echo $d['status']; ?>"><?php echo $d['status']; ?></span>
                                </div>
                                <div style="margin-bottom: 0.5rem;">
                                    <strong><?php echo htmlspecialchars($d['mat_name']); ?></strong> 
                                    (<?php echo $d['quantity']; ?> kg)
                                </div>
                                <div class="address-box">
                                    <span style="font-size: 1.2rem;">📍</span>
                                    <?php echo htmlspecialchars($d['pickup_address']); ?>
                                </div>
                                
                                <form method="POST" class="actions">
                                    <input type="hidden" name="donation_id" value="<?php echo $d['id']; ?>">
                                    <?php if ($d['status'] === 'Pending'): ?>
                                        <select name="picker_id" required>
                                            <option value="">Select Picker...</option>
                                            <?php foreach ($pickers as $p): ?>
                                                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" name="assign_picker" class="btn-signin" style="padding: 0.4rem 1rem; font-size: 0.8rem;">Assign</button>
                                    <?php else: ?>
                                        <div style="flex: 1; font-size: 0.9rem; color: #2196f3;">
                                            Assigned to: <strong><?php echo htmlspecialchars($d['picker_name']); ?></strong>
                                        </div>
                                        <button type="submit" name="mark_picked_up" class="btn-signin" style="padding: 0.4rem 1rem; font-size: 0.8rem; background: #ff5252;">Picked Up</button>
                                    <?php endif; ?>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- USABLE / WEARABLE PANEL -->
            <div class="panel">
                <div class="panel-header usable-header">
                    <h2>
                        <span style="width: 10px; height: 10px; background: var(--accent-green); border-radius: 50%;"></span>
                        Wearable / Usable Pickup
                    </h2>
                    <span class="tag"><?php echo count($usable_donations); ?> Pending</span>
                </div>
                <div class="panel-body">
                    <?php if (empty($usable_donations)): ?>
                        <p style="color: #666; text-align: center;">No usable pickups pending.</p>
                    <?php else: ?>
                        <?php foreach ($usable_donations as $d): ?>
                            <div class="donation-card">
                                <div class="meta-row">
                                    <span style="font-weight: 600; color: var(--accent-green);">#<?php echo $d['id']; ?> Usable</span>
                                    <span class="status-badge status-<?php echo $d['status']; ?>"><?php echo $d['status']; ?></span>
                                </div>
                                <div style="margin-bottom: 0.5rem;">
                                    <strong><?php echo htmlspecialchars($d['mat_name']); ?></strong> 
                                    - <?php echo htmlspecialchars($d['cond_name']); ?>
                                    (<?php echo $d['quantity']; ?> kg)
                                </div>
                                <div class="address-box">
                                    <span style="font-size: 1.2rem;">📍</span>
                                    <?php echo htmlspecialchars($d['pickup_address']); ?>
                                </div>
                                
                                <form method="POST" class="actions">
                                    <input type="hidden" name="donation_id" value="<?php echo $d['id']; ?>">
                                    <?php if ($d['status'] === 'Pending'): ?>
                                        <select name="picker_id" required>
                                            <option value="">Select Picker...</option>
                                            <?php foreach ($pickers as $p): ?>
                                                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" name="assign_picker" class="btn-signin" style="padding: 0.4rem 1rem; font-size: 0.8rem;">Assign</button>
                                    <?php else: ?>
                                        <div style="flex: 1; font-size: 0.9rem; color: #2196f3;">
                                            Assigned to: <strong><?php echo htmlspecialchars($d['picker_name']); ?></strong>
                                        </div>
                                        <button type="submit" name="mark_picked_up" class="btn-signin" style="padding: 0.4rem 1rem; font-size: 0.8rem;">Picked Up</button>
                                    <?php endif; ?>
                                </form>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>
</body>
</html>