<?php
session_start();

// Block access if not logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../config/db.php';

$user_id   = $_SESSION['user_id'];
$user_name = $_SESSION['user_name'];

// --- STATS ---

// Total workouts
$stmt = $pdo->prepare("SELECT COUNT(*) as total FROM workouts WHERE user_id = ?");
$stmt->execute([$user_id]);
$total_workouts = $stmt->fetch()['total'];

// Total calories burned
$stmt = $pdo->prepare("SELECT SUM(calories) as total FROM workouts WHERE user_id = ?");
$stmt->execute([$user_id]);
$total_calories = $stmt->fetch()['total'] ?? 0;

// Total minutes exercised
$stmt = $pdo->prepare("SELECT SUM(duration) as total FROM workouts WHERE user_id = ?");
$stmt->execute([$user_id]);
$total_minutes = $stmt->fetch()['total'] ?? 0;

// Active days (distinct dates)
$stmt = $pdo->prepare("SELECT COUNT(DISTINCT date) as total FROM workouts WHERE user_id = ?");
$stmt->execute([$user_id]);
$active_days = $stmt->fetch()['total'];

// --- RECENT WORKOUTS (last 5) ---
$stmt = $pdo->prepare("
    SELECT workout_type, duration, calories, date 
    FROM workouts 
    WHERE user_id = ? 
    ORDER BY date DESC, created_at DESC 
    LIMIT 5
");
$stmt->execute([$user_id]);
$recent_workouts = $stmt->fetchAll();

// --- ACTIVE GOAL ---
$stmt = $pdo->prepare("
    SELECT target_weight, target_calories, deadline 
    FROM goals 
    WHERE user_id = ? 
    ORDER BY created_at DESC 
    LIMIT 1
");
$stmt->execute([$user_id]);
$goal = $stmt->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - FitTrack</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .welcome-bar {
            background: linear-gradient(135deg, #1a73e8, #0d47a1);
            color: white;
            padding: 24px 30px;
            border-radius: 10px;
            margin-bottom: 28px;
        }

        .welcome-bar h2 {
            color: white;
            margin-bottom: 4px;
        }

        .welcome-bar p {
            opacity: 0.85;
            font-size: 0.95rem;
        }

        .quick-links {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 32px;
        }

        .goal-card {
            background: white;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 28px;
        }

        .goal-card h3 {
            margin-bottom: 14px;
            color: #333;
        }

        .goal-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #eee;
            font-size: 0.92rem;
        }

        .goal-item:last-child { border-bottom: none; }

        .goal-item span:first-child { color: #666; }
        .goal-item span:last-child  { font-weight: 600; color: #1a73e8; }

        .no-data {
            color: #999;
            font-size: 0.9rem;
            text-align: center;
            padding: 20px 0;
        }

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            background-color: #e3f2fd;
            color: #1a73e8;
        }
    </style>
</head>
<body>

<nav>
    <a href="../index.php" class="logo">💪 FitTrack</a>
    <div>
        <a href="index.php">Dashboard</a>
        <a href="workouts.php">Workouts</a>
        <a href="goals.php">Goals</a>
        <a href="../auth/logout.php">Logout</a>
    </div>
</nav>

<div class="dashboard-wrapper">

    <!-- Welcome Bar -->
    <div class="welcome-bar">
        <h2>Welcome back, <?= htmlspecialchars($user_name) ?>! 👋</h2>
        <p><?= date('l, F j, Y') ?></p>
    </div>

    <!-- Stats Grid -->
    <div class="stats-grid">
        <div class="stat-card">
            <div class="stat-number"><?= $total_workouts ?></div>
            <div class="stat-label">Total Workouts</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?= number_format($total_calories) ?></div>
            <div class="stat-label">Calories Burned</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?= $total_minutes ?></div>
            <div class="stat-label">Minutes Exercised</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?= $active_days ?></div>
            <div class="stat-label">Active Days</div>
        </div>
    </div>

    <!-- Quick Links -->
    <div class="quick-links">
        <a href="add_workout.php" class="btn btn-primary">+ Log Workout</a>
        <a href="workouts.php" class="btn btn-primary">View All Workouts</a>
        <a href="goals.php" class="btn btn-primary">My Goals</a>
    </div>

    <!-- Active Goal -->
    <div class="goal-card">
        <h3>🎯 Current Goal</h3>
        <?php if ($goal): ?>
            <div class="goal-item">
                <span>Target Weight</span>
                <span><?= $goal['target_weight'] ? htmlspecialchars($goal['target_weight']) . ' kg' : 'Not set' ?></span>
            </div>
            <div class="goal-item">
                <span>Daily Calorie Target</span>
                <span><?= $goal['target_calories'] ? number_format($goal['target_calories']) . ' kcal' : 'Not set' ?></span>
            </div>
            <div class="goal-item">
                <span>Deadline</span>
                <span><?= $goal['deadline'] ? date('M j, Y', strtotime($goal['deadline'])) : 'No deadline' ?></span>
            </div>
            <br>
            <a href="goals.php" class="btn btn-primary">Update Goal</a>
        <?php else: ?>
            <p class="no-data">No goal set yet.</p>
            <br>
            <a href="goals.php" class="btn btn-primary">Set a Goal</a>
        <?php endif; ?>
    </div>

    <!-- Recent Workouts -->
    <div class="table-container">
        <h3>Recent Workouts</h3>
        <?php if (count($recent_workouts) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>Type</th>
                        <th>Duration</th>
                        <th>Calories</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_workouts as $w): ?>
                        <tr>
                            <td><span class="badge"><?= htmlspecialchars($w['workout_type']) ?></span></td>
                            <td><?= $w['duration'] ?> mins</td>
                            <td><?= number_format($w['calories']) ?> kcal</td>
                            <td><?= date('M j, Y', strtotime($w['date'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <br>
            <a href="workouts.php" class="btn btn-primary">View All</a>
        <?php else: ?>
            <p class="no-data">No workouts logged yet. <a href="add_workout.php">Log your first one!</a></p>
        <?php endif; ?>
    </div>

</div>

<footer>
    <p>&copy; <?= date('Y') ?> FitTrack &mdash; Final Year Project</p>
</footer>

<script src="../assets/js/main.js"></script>
</body>
</html>