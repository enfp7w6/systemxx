<?php
session_save_path(__DIR__ . '/sessions');
session_start();
require_once 'db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$message = '';

// Handle Actions
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    
    // Create User
    if (isset($_POST['create_user'])) {
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $role = $_POST['role'];
        $password = $_POST['password'];

        if (empty($name) || empty($email) || empty($password)) {
            $message = "Error: All fields are required.";
        } else {
            try {
                // Check if email exists
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                if ($stmt->rowCount() > 0) {
                    $message = "Error: Email already exists.";
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
                    if ($stmt->execute([$name, $email, $hashed_password, $role])) {
                        $message = "User created successfully.";
                    }
                }
            } catch (PDOException $e) {
                $message = "Error creating user: " . $e->getMessage();
            }
        }
    }

    // Update User
    if (isset($_POST['update_user'])) {
        $id = $_POST['user_id'];
        $name = trim($_POST['name']);
        $email = trim($_POST['email']);
        $role = $_POST['role'];
        $password = $_POST['password'];

        try {
            $sql = "UPDATE users SET name = :name, email = :email, role = :role";
            $params = ['name' => $name, 'email' => $email, 'role' => $role, 'id' => $id];

            if (!empty($password)) {
                $sql .= ", password = :password";
                $params['password'] = password_hash($password, PASSWORD_DEFAULT);
            }

            $sql .= " WHERE id = :id";
            $stmt = $pdo->prepare($sql);
            
            if ($stmt->execute($params)) {
                $message = "User updated successfully.";
            }
        } catch (PDOException $e) {
            $message = "Error updating user: " . $e->getMessage();
        }
    }

    // Delete User
    if (isset($_POST['delete_user'])) {
        $id = $_POST['user_id'];
        // Prevent deleting self
        if ($id == $_SESSION['user_id']) {
            $message = "Error: You cannot delete your own account.";
        } else {
            try {
                $stmt = $pdo->prepare("DELETE FROM users WHERE id = :id");
                if ($stmt->execute(['id' => $id])) {
                    $message = "User deleted successfully.";
                }
            } catch (PDOException $e) {
                $message = "Error deleting user: " . $e->getMessage();
            }
        }
    }
}

// Fetch Stats
$total_users = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);
$total_donations = $pdo->query("SELECT COUNT(*) FROM donations")->fetchColumn();
$total_inventory = $pdo->query("SELECT COUNT(*) FROM inventory")->fetchColumn();

// Fetch All Users
$users = $pdo->query("SELECT id, name, email, role, created_at FROM users ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard - Refabrique</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .dashboard-container { padding: 2rem 5%; }
        .stats-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 1.5rem; margin-bottom: 3rem; }
        .stat-card { background: #1a1a1c; padding: 1.5rem; border-radius: 15px; border: 1px solid #333; text-align: center; }
        .stat-val { font-size: 2.5rem; font-weight: 800; color: var(--accent-green); margin: 0.5rem 0; }
        table { width: 100%; border-collapse: collapse; background: #1a1a1c; border-radius: 10px; overflow: hidden; }
        th, td { padding: 1rem; text-align: left; border-bottom: 1px solid #333; }
        th { background: #222; }
    </style>
</head>
<body>
    <header>
        <div class="logo">
            <span>Refabrique<br>System Admin</span>
        </div>
        <div style="display: flex; gap: 1rem; align-items: center;">
            <span>Administrator</span>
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
        
        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <h3>Retailers</h3>
                <div class="stat-val"><?php echo $total_users['retailer'] ?? 0; ?></div>
            </div>
            <div class="stat-card">
                <h3>Partners</h3>
                <div class="stat-val"><?php echo $total_users['partner'] ?? 0; ?></div>
            </div>
            <div class="stat-card">
                <h3>Donations</h3>
                <div class="stat-val"><?php echo $total_donations; ?></div>
            </div>
            <div class="stat-card">
                <h3>Inventory Items</h3>
                <div class="stat-val"><?php echo $total_inventory; ?></div>
            </div>
        </div>

        <!-- User Management -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
            <h2 style="margin-bottom: 0; border-bottom: none;">User Management</h2>
            <button class="btn-signin" onclick="openCreateModal()" style="padding: 0.5rem 1rem;">+ Add User</button>
        </div>
        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Joined</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td>#<?php echo $u['id']; ?></td>
                        <td><?php echo htmlspecialchars($u['name']); ?></td>
                        <td><?php echo htmlspecialchars($u['email']); ?></td>
                        <td><span style="text-transform: capitalize; color: var(--accent-green);"><?php echo $u['role']; ?></span></td>
                        <td><?php echo date('Y-m-d', strtotime($u['created_at'])); ?></td>
                        <td>
                            <button class="btn-signin" style="padding: 0.2rem 0.5rem; font-size: 0.8rem; background: #333;" onclick='openEditModal(<?php echo json_encode($u); ?>)'>Edit</button>
                            <?php if ($u['id'] != $_SESSION['user_id']): ?>
                                <form method="POST" style="display:inline;" onsubmit="return confirm('Are you sure you want to delete this user?');">
                                    <input type="hidden" name="delete_user" value="1">
                                    <input type="hidden" name="user_id" value="<?php echo $u['id']; ?>">
                                    <button type="submit" class="btn-signin" style="padding: 0.2rem 0.5rem; font-size: 0.8rem; background: #990000;">Del</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <!-- Edit User Modal -->
        <div id="editModal" class="message-overlay" style="display: none;">
            <div class="message" style="text-align: left; max-width: 500px; background: #121214; border: 1px solid #333; position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); animation: none;">
                <h2 style="margin-bottom: 1.5rem; color: var(--accent-green); text-align: center;">Edit User</h2>
                <form method="POST">
                    <input type="hidden" name="update_user" value="1">
                    <input type="hidden" name="user_id" id="edit_user_id">
                    
                    <div class="input-group">
                        <label>Full Name</label>
                        <input type="text" name="name" id="edit_name" required>
                    </div>
                    
                    <div class="input-group">
                        <label>Email</label>
                        <input type="email" name="email" id="edit_email" required>
                    </div>
                    
                    <div class="input-group">
                        <label>Role</label>
                        <select name="role" id="edit_role" style="width: 100%; background: #050507; border: 1px solid #333; color: #fff; padding: 1rem; border-radius: 10px;" required>
                            <option value="retailer">Retailer</option>
                            <option value="lgu">LGU Staff</option>
                            <option value="partner">Partner</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    
                    <div class="input-group">
                        <label>New Password (Optional)</label>
                        <input type="password" name="password" placeholder="Leave blank to keep current">
                    </div>
                    
                    <div style="display: flex; gap: 1rem;">
                        <button type="button" class="btn-signin" style="background: #333;" onclick="closeEditModal()">Cancel</button>
                        <button type="submit" class="btn-signin" style="flex: 1;">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Create User Modal -->
        <div id="createModal" class="message-overlay" style="display: none;">
            <div class="message" style="text-align: left; max-width: 500px; background: #121214; border: 1px solid #333; position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); animation: none;">
                <h2 style="margin-bottom: 1.5rem; color: var(--accent-green); text-align: center;">Create New User</h2>
                <form method="POST">
                    <input type="hidden" name="create_user" value="1">
                    
                    <div class="input-group">
                        <label>Full Name</label>
                        <input type="text" name="name" required>
                    </div>
                    
                    <div class="input-group">
                        <label>Email</label>
                        <input type="email" name="email" required>
                    </div>
                    
                    <div class="input-group">
                        <label>Role</label>
                        <select name="role" style="width: 100%; background: #050507; border: 1px solid #333; color: #fff; padding: 1rem; border-radius: 10px;" required>
                            <option value="retailer">Retailer</option>
                            <option value="lgu">LGU Staff</option>
                            <option value="partner">Partner</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    
                    <div class="input-group">
                        <label>Password</label>
                        <input type="password" name="password" required>
                    </div>
                    
                    <div style="display: flex; gap: 1rem;">
                        <button type="button" class="btn-signin" style="background: #333;" onclick="closeCreateModal()">Cancel</button>
                        <button type="submit" class="btn-signin" style="flex: 1;">Create User</button>
                    </div>
                </form>
            </div>
        </div>

        <script>
            function openCreateModal() {
                document.getElementById('createModal').style.display = 'block';
                document.body.classList.add('no-scroll');
            }

            function closeCreateModal() {
                document.getElementById('createModal').style.display = 'none';
                document.body.classList.remove('no-scroll');
            }
            function openEditModal(user) {
                document.getElementById('edit_user_id').value = user.id;
                document.getElementById('edit_name').value = user.name;
                document.getElementById('edit_email').value = user.email;
                document.getElementById('edit_role').value = user.role;
                
                document.getElementById('editModal').style.display = 'block';
                document.body.classList.add('no-scroll');
            }

            function closeEditModal() {
                document.getElementById('editModal').style.display = 'none';
                document.body.classList.remove('no-scroll');
            }
        </script>

    </main>
</body>
</html>
