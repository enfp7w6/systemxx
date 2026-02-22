<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_save_path(__DIR__ . '/sessions');
session_start();
require_once 'db.php';

$message = '';
$messageType = '';

if (!$pdo) {
    $message = "Database Error: " . ($db_error ?? 'Connection failed');
    $messageType = "error";
}

// Handle Login or Register
if ($_SERVER["REQUEST_METHOD"] == "POST" && $pdo) {
    $action = $_POST['action'] ?? 'login';
    
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($action === 'register') {
        $role = $_POST['role'] ?? 'retailer';
        // Enforce allowed roles for public registration
        if (!in_array($role, ['retailer', 'partner'])) {
            $role = 'retailer';
        }

        if ($username && $email && $password) {
            // Check if user exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = :email OR name = :username");
            $stmt->execute(['email' => $email, 'username' => $username]);
            if ($stmt->fetch()) {
                $message = "Username or Email already exists.";
                $messageType = "error";
            } else {
                // Create user
                $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (:username, :email, :password, :role)");
                if ($stmt->execute(['username' => $username, 'email' => $email, 'password' => $hashed_password, 'role' => $role])) {
                    // Automatically log in the user
                    $user_id = $pdo->lastInsertId();
                    $_SESSION['user_id'] = $user_id;
                    $_SESSION['username'] = $username;
                    $_SESSION['role'] = $role;

                    // Redirect to the appropriate dashboard
                    switch ($role) {
                        case 'partner':
                            header("Location: dashboard_partner.php");
                            break;
                        case 'retailer':
                        default:
                            header("Location: dashboard_retailer.php");
                            break;
                    }
                    exit;
                } else {
                    $message = "Registration failed.";
                    $messageType = "error";
                }
            }
        } else {
            $message = "All fields are required.";
            $messageType = "error";
        }
    } elseif ($action === 'login') {
        if ($username && $password) { // Allowing username field to be email or username
            $stmt = $pdo->prepare("SELECT * FROM users WHERE name = :username OR email = :username");
            $stmt->execute(['username' => $username]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user && password_verify($password, $user['password'])) {
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['username'] = $user['name'];
                $_SESSION['role'] = $user['role'];
                
                // Redirect based on role
                switch($user['role']) {
                    case 'admin':
                        header("Location: dashboard_admin.php");
                        break;
                    case 'lgu':
                        header("Location: dashboard_lgu.php");
                        break;
                    case 'partner':
                        header("Location: dashboard_partner.php");
                        break;
                    case 'picker':
                        header("Location: dashboard_lgu.php?view=logistics");
                        break;
                    case 'retailer':
                    default:
                        header("Location: dashboard_retailer.php");
                        break;
                }
                exit;
            } else {
                $message = "Invalid credentials.";
                $messageType = "error";
            }
        } else {
            $message = "All fields are required.";
            $messageType = "error";
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In - Refabrique</title>
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-page">

    <!-- Decorative Sidebar -->
    <div class="side-bar">
        <div class="checkerboard"></div>
        <div class="checkerboard" style="margin-top: 10px;"></div>
    </div>

    <header>
        <div class="logo">
             <a href="index.php" style="text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;">
                <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M12 2L2 7L12 12L22 7L12 2Z" stroke="#00C853" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M2 17L12 22L22 17" stroke="#00C853" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M2 12L12 17L22 12" stroke="#00C853" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
                <span>Refabrique</span>
            </a>
        </div>
        <nav>
            <ul>
                <li><a href="index.php">Home</a></li>
            </ul>
        </nav>
    </header>

    <main>
        <div class="auth-container">
            <!-- Toggle Buttons -->
            <div class="auth-toggle">
                <button id="login-btn" class="active" onclick="showLogin()">Sign In</button>
                <button id="register-btn" onclick="showRegister()">Sign Up</button>
            </div>

            <!-- Login Form -->
            <form id="login-form" method="POST" action="login.php" class="auth-form">
                <h2>Welcome Back</h2>
                <input type="hidden" name="action" value="login">
                <div class="input-group">
                    <label for="login-username">Username or Email</label>
                    <input type="text" id="login-username" name="username" required>
                </div>
                <div class="input-group">
                    <label for="login-password">Password</label>
                    <input type="password" id="login-password" name="password" required>
                </div>
                <button type="submit" class="btn-submit">Sign In</button>
            </form>

            <!-- Register Form -->
            <form id="register-form" method="POST" action="login.php" class="auth-form" style="display: none;">
                <h2>Create Account</h2>
                <input type="hidden" name="action" value="register">
                <div class="input-group">
                    <label for="reg-username">Username</label>
                    <input type="text" id="reg-username" name="username" required>
                </div>
                <div class="input-group">
                    <label for="reg-email">Email</label>
                    <input type="email" id="reg-email" name="email" required>
                </div>
                <div class="input-group">
                    <label for="reg-password">Password</label>
                    <input type="password" id="reg-password" name="password" required>
                </div>
                <div class="input-group">
                    <label for="reg-role">I am a...</label>
                    <select id="reg-role" name="role" required style="width: 100%; background-color: #1a1a1c; border: 1px solid #333; padding: 1rem; border-radius: 10px; color: #fff; font-family: inherit;">
                        <option value="retailer">Retailer / Donor</option>
                        <option value="partner">Partner Organization</option>
                    </select>
                </div>
                <button type="submit" class="btn-submit">Sign Up</button>
            </form>

            <?php if ($message): ?>
                <div class="message-overlay" onclick="this.remove()">
                    <div class="message <?php echo $messageType; ?>" onclick="event.stopPropagation()" style="text-align: center; margin-top: 1rem;">
                        <?php echo $message; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </main>

    <script>
        function showLogin() {
            document.getElementById('login-form').style.display = 'flex';
            document.getElementById('register-form').style.display = 'none';
            document.getElementById('login-btn').classList.add('active');
            document.getElementById('register-btn').classList.remove('active');
        }

        function showRegister() {
            document.getElementById('login-form').style.display = 'none';
            document.getElementById('register-form').style.display = 'flex';
            document.getElementById('login-btn').classList.remove('active');
            document.getElementById('register-btn').classList.add('active');
        }

        // Persist form state on error/success if action was register
        <?php if (isset($_POST['action']) && $_POST['action'] === 'register'): ?>
            showRegister();
        <?php endif; ?>
    </script>
</body>
</html>
