<?php
session_save_path(__DIR__ . '/sessions');
session_start();
require_once 'db.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Refabrique - Textile Recycling Solution</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

    <!-- Decorative Sidebar -->
    <div class="side-bar">
        <div class="checkerboard"></div>
        <div class="checkerboard" style="margin-top: 10px;"></div>
        <div class="checkerboard" style="margin-top: 10px;"></div>
    </div>

    <header>
        <div class="logo">
            <!-- Recycle Logo SVG -->
            <svg viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 2L2 7L12 12L22 7L12 2Z" stroke="#00C853" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M2 17L12 22L22 17" stroke="#00C853" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M2 12L12 17L22 12" stroke="#00C853" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <span>Refabrique</span>
        </div>

        <div class="deco-striped-box"></div>



        <!-- Globe Wireframe SVG -->
        <div class="deco-globe">
            <svg viewBox="0 0 100 100" fill="none" stroke="#fff" stroke-width="1">
                <circle cx="50" cy="50" r="48" />
                <ellipse cx="50" cy="50" rx="48" ry="20" />
                <ellipse cx="50" cy="50" rx="20" ry="48" />
                <path d="M2,50 L98,50" />
                <path d="M50,2 L50,98" />
            </svg>
        </div>

        <?php if (isset($_SESSION['user_id'])): ?>
             <div style="display: flex; gap: 1rem; align-items: center;">
                <span style="color: var(--accent-green); font-weight: 600;">Hi, <?php echo htmlspecialchars($_SESSION['username']); ?></span>
                <a href="logout.php" class="btn-signin" style="background-color: transparent; border: 1px solid var(--accent-green);">Logout</a>
            </div>
        <?php else: ?>
            <a href="login.php" class="btn-signin">Sign in</a>
        <?php endif; ?>
    </header>

    <main>
        <div class="hero-container">
            <!-- Left Column -->
            <div class="image-card-wrapper">
                <div class="image-card">
                    <h3>Recycle for a Life Cycle!</h3>
                    
                    <!-- Refabrique Illustration: Textile Recycling -->
                    <div class="placeholder-svg-container" style="background: transparent; aspect-ratio: auto; height: auto;">
                        <img src="hero_image.jpg" alt="Recycling Life Cycle" style="width: 100%; height: auto; border-radius: 20px;">
                    </div>

                    <p class="card-text">
                        Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore magna aliqua. Quis ipsum.
                    </p>
                </div>
            </div>

            <!-- Right Column -->
            <div class="content-wrapper">
                <h1 class="hero-title">
                    <span class="highlight">Recycling</span><br>
                    is the Best<br>
                    <span class="highlight">Solution</span>
                </h1>
            </div>
        </div>

        <!-- Decorative Plus Signs -->
        <div class="deco-plus-group">
            <div class="plus-sign"></div>
            <div class="plus-sign"></div>
            <div class="plus-sign"></div>
        </div>
    </main>

</body>
</html>
