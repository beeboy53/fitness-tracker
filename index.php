<?php
session_start();
$logged_in = isset($_SESSION['user_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>FitTrack - Fitness Tracking System</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<nav>
    <a href="index.php" class="logo">💪 FitTrack</a>
    <div>
        <?php if ($logged_in): ?>
            <a href="dashboard/index.php">Dashboard</a>
            <a href="auth/logout.php">Logout</a>
        <?php else: ?>
            <a href="auth/login.php">Login</a>
            <a href="auth/register.php">Register</a>
        <?php endif; ?>
    </div>
</nav>

<section class="hero">
    <h1>Track Your Fitness Journey</h1>
    <p>Log workouts, set goals, and monitor your progress — all in one place.</p>
    <?php if ($logged_in): ?>
        <a href="dashboard/index.php" class="btn btn-white">Go to Dashboard</a>
    <?php else: ?>
        <a href="auth/register.php" class="btn btn-white">Get Started</a>
        <a href="auth/login.php" class="btn btn-white">Login</a>
    <?php endif; ?>
</section>

<section class="features">
    <div class="feature-card">
        <div class="icon">🏋️</div>
        <h3>Log Workouts</h3>
        <p>Record your exercise type, duration, and calories burned with ease.</p>
    </div>
    <div class="feature-card">
        <div class="icon">🎯</div>
        <h3>Set Goals</h3>
        <p>Define your fitness targets and track how close you are to achieving them.</p>
    </div>
    <div class="feature-card">
        <div class="icon">📈</div>
        <h3>View Progress</h3>
        <p>See your workout history and progress over time in a clear summary.</p>
    </div>
</section>

<footer>
    <p>&copy; <?= date('Y') ?> FitTrack &mdash; Final Year Project</p>
</footer>

<script src="assets/js/main.js"></script>
</body>
</html>