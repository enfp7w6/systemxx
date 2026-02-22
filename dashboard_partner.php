<?php
session_save_path(__DIR__ . '/sessions');
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'partner') {
    header("Location: login.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$message = '';

// Handle Request Submission
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['request_item'])) {
    $inv_id = $_POST['inventory_id'];
    
    // Check if already requested
    $check = $pdo->prepare("SELECT id FROM requests WHERE partner_id = ? AND inventory_id = ?");
    $check->execute([$user_id, $inv_id]);
    
    if ($check->rowCount() == 0) {
        $stmt = $pdo->prepare("INSERT INTO requests (partner_id, inventory_id) VALUES (?, ?)");
        if ($stmt->execute([$user_id, $inv_id])) {
            $message = "Request submitted successfully.";
        }
    } else {
        $message = "You have already requested this item.";
    }
}

// Fetch Available Inventory (Marketplace)
// Filter: Status 'Available' only. Exclude Waste/Unusable.
$inventory = $pdo->query("SELECT i.*, m.name as mat_name, c.name as cond_name FROM inventory i JOIN material_types m ON i.material_type_id = m.id JOIN conditions c ON i.condition_id = c.id WHERE i.status = 'Available' AND c.name != 'Waste/Unusable' ORDER BY i.created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// Fetch My Requests
$my_requests = $pdo->prepare("SELECT r.*, m.name as mat_name, i.quantity, i.unit, r.status as req_status FROM requests r JOIN inventory i ON r.inventory_id = i.id JOIN material_types m ON i.material_type_id = m.id WHERE r.partner_id = ? ORDER BY r.created_at DESC");
$my_requests->execute([$user_id]);
$requests = $my_requests->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Partner Marketplace - Refabrique</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-container { padding: 2rem 5%; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(250px, 1fr)); gap: 1.5rem; }
        .item-card { background: #1a1a1c; border: 1px solid #333; border-radius: 15px; overflow: hidden; transition: transform 0.2s; }
        .item-card:hover { transform: translateY(-5px); border-color: var(--accent-green); }
        .item-header { background: #222; padding: 1rem; border-bottom: 1px solid #333; display: flex; justify-content: space-between; align-items: center; }
        .item-body { padding: 1.5rem; }
        .tag { background: #333; padding: 0.2rem 0.5rem; border-radius: 4px; font-size: 0.8rem; }
        .qty { font-size: 1.5rem; font-weight: 700; color: #fff; margin: 1rem 0; }
        h2 { margin-bottom: 1.5rem; color: #e0e0e0; }
    </style>
</head>
<body>
    <header>
        <div class="logo">
            <span>Refabrique<br>Marketplace</span>
        </div>
        <div style="display: flex; gap: 1rem; align-items: center;">
            <span>Partner: <?php echo htmlspecialchars($_SESSION['username']); ?></span>
            <a href="logout.php" class="btn-signin" style="background: transparent; border: 1px solid var(--accent-green);">Logout</a>
        </div>
    </header>

    <main class="dashboard-container">
        <?php if ($message): ?>
            <div class="message-overlay" onclick="this.remove()">
                <div class="message success" onclick="this.parentElement.remove()">
                    <?php echo $message; ?>
                    <div style="font-size: 0.8rem; margin-top: 0.5rem; opacity: 0.7;">(Click to dismiss)</div>
                </div>
            </div>
        <?php endif; ?>

        <!-- Available Materials -->
        <h2>Available Materials</h2>
        <div class="grid">
            <?php foreach ($inventory as $item): ?>
                <div class="item-card">
                    <div class="item-header">
                        <span style="font-weight: 600;"><?php echo $item['mat_name']; ?></span>
                        <span class="tag"><?php echo $item['cond_name']; ?></span>
                    </div>
                    <div class="item-body">
                        <div class="qty"><?php echo $item['quantity'] . ' ' . $item['unit']; ?></div>
                        <form method="POST">
                            <input type="hidden" name="request_item" value="1">
                            <input type="hidden" name="inventory_id" value="<?php echo $item['id']; ?>">
                            <button type="submit" class="btn-submit" style="margin-top: 0;">Request This</button>
                        </form>
                    </div>
                </div>
            <?php endforeach; ?>
            <?php if (empty($inventory)): ?>
                <p>No materials available at the moment.</p>
            <?php endif; ?>
        </div>

        <!-- My Requests -->
        <h2 style="margin-top: 3rem;">My Request History</h2>
        <div style="background: #1a1a1c; padding: 1rem; border-radius: 10px;">
            <table style="width: 100%; text-align: left; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="padding: 1rem; border-bottom: 1px solid #333;">Date</th>
                        <th style="padding: 1rem; border-bottom: 1px solid #333;">Material</th>
                        <th style="padding: 1rem; border-bottom: 1px solid #333;">Qty</th>
                        <th style="padding: 1rem; border-bottom: 1px solid #333;">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($requests as $r): ?>
                        <tr>
                            <td style="padding: 1rem; border-bottom: 1px solid #333;"><?php echo date('M d', strtotime($r['created_at'])); ?></td>
                            <td style="padding: 1rem; border-bottom: 1px solid #333;"><?php echo $r['mat_name']; ?></td>
                            <td style="padding: 1rem; border-bottom: 1px solid #333;"><?php echo $r['quantity'] . ' ' . $r['unit']; ?></td>
                            <td style="padding: 1rem; border-bottom: 1px solid #333;"><?php echo $r['req_status']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>
</body>
</html>
