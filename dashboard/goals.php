


<?php
session_start();
 
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
 
require_once '../config/db.php';
 
$user_id = $_SESSION['user_id'];
$success = '';
$error   = '';
 
// --- HANDLE FORM SUBMISSION ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
 
    $target_weight   = trim($_POST['target_weight'] ?? '');
    $target_calories = trim($_POST['target_calories'] ?? '');
    $deadline        = trim($_POST['deadline'] ?? '');
 
    // At least one goal field must be filled
    if (empty($target_weight) && empty($target_calories)) {
        $error = "Please enter at least a target weight or a daily calorie goal.";
 
    } elseif (!empty($target_weight) && (!is_numeric($target_weight) || $target_weight <= 0 || $target_weight > 500)) {
        $error = "Target weight must be a number between 1 and 500 kg.";
 
    } elseif (!empty($target_calories) && (!is_numeric($target_calories) || $target_calories <= 0 || $target_calories > 10000)) {
        $error = "Daily calorie target must be between 1 and 10,000.";
 
    } elseif (!empty($deadline) && strtotime($deadline) <= strtotime(date('Y-m-d'))) {
        $error = "Deadline must be a future date.";
 
    } else {
        // Convert empties to NULL for the DB
        $target_weight   = $target_weight   !== '' ? (float)$target_weight   : null;
        $target_calories = $target_calories !== '' ? (int)$target_calories   : null;
        $deadline        = $deadline        !== '' ? $deadline               : null;
 
        // Check if user already has a goal row — update it, otherwise insert
        $stmt = $pdo->prepare("SELECT id FROM goals WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
        $stmt->execute([$user_id]);
        $existing = $stmt->fetch();
 
        if ($existing) {
            $stmt = $pdo->prepare("
                UPDATE goals
                SET target_weight = ?, target_calories = ?, deadline = ?
                WHERE id = ?
            ");
            $stmt->execute([$target_weight, $target_calories, $deadline, $existing['id']]);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO goals (user_id, target_weight, target_calories, deadline)
                VALUES (?, ?, ?, ?)
            ");
            $stmt->execute([$user_id, $target_weight, $target_calories, $deadline]);
        }
 
        $success = "Goal saved successfully!";
    }
}
 
// --- LOAD CURRENT GOAL ---
$stmt = $pdo->prepare("SELECT * FROM goals WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
$stmt->execute([$user_id]);
$goal = $stmt->fetch();
 
// --- PROGRESS: total calories burned this month ---
$stmt = $pdo->prepare("
    SELECT SUM(calories) as monthly_cal
    FROM workouts
    WHERE user_id = ?
      AND MONTH(date) = MONTH(CURDATE())
      AND YEAR(date)  = YEAR(CURDATE())
");
$stmt->execute([$user_id]);
$monthly_cal = $stmt->fetch()['monthly_cal'] ?? 0;
 
// --- PROGRESS: average daily calories (days with at least one workout this month) ---
$stmt = $pdo->prepare("
    SELECT AVG(daily_total) as avg_cal
    FROM (
        SELECT SUM(calories) as daily_total
        FROM workouts
        WHERE user_id = ?
          AND MONTH(date) = MONTH(CURDATE())
          AND YEAR(date)  = YEAR(CURDATE())
        GROUP BY date
    ) AS daily_sums
");
$stmt->execute([$user_id]);
$avg_daily_cal = round($stmt->fetch()['avg_cal'] ?? 0);
 
// --- Days until deadline ---
$days_left = null;
if ($goal && $goal['deadline']) {
    $diff = (strtotime($goal['deadline']) - strtotime(date('Y-m-d'))) / 86400;
    $days_left = (int)ceil($diff);
}
 
// --- Calorie goal progress % ---
$cal_percent = 0;
if ($goal && $goal['target_calories'] && $avg_daily_cal > 0) {
    $cal_percent = min(100, round(($avg_daily_cal / $goal['target_calories']) * 100));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Goals - FitTrack</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .goals-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 28px;
        }
 
        @media (max-width: 700px) {
            .goals-grid { grid-template-columns: 1fr; }
        }
 
        .goal-form-card,
        .progress-card {
            background: white;
            border-radius: 10px;
            padding: 28px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
 
        .goal-form-card h3,
        .progress-card h3 {
            margin-bottom: 20px;
            color: #1a73e8;
        }
 
        .hint {
            font-size: 0.82rem;
            color: #888;
            margin-top: 4px;
        }
 
        /* Progress bar */
        .progress-item {
            margin-bottom: 22px;
        }
 
        .progress-label {
            display: flex;
            justify-content: space-between;
            font-size: 0.88rem;
            font-weight: 600;
            color: #555;
            margin-bottom: 7px;
        }
 
        .progress-bar-bg {
            background: #e8eaf6;
            border-radius: 20px;
            height: 14px;
            overflow: hidden;
        }
 
        .progress-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, #1a73e8, #42a5f5);
            border-radius: 20px;
            transition: width 0.6s ease;
        }
 
        .progress-bar-fill.green {
            background: linear-gradient(90deg, #43a047, #81c784);
        }
 
        .stat-row {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            margin-top: 18px;
        }
 
        .mini-stat {
            flex: 1;
            min-width: 110px;
            background: #f0f4f8;
            border-radius: 8px;
            padding: 14px;
            text-align: center;
        }
 
        .mini-stat .val {
            font-size: 1.4rem;
            font-weight: bold;
            color: #1a73e8;
        }
 
        .mini-stat .lbl {
            font-size: 0.78rem;
            color: #666;
            margin-top: 4px;
        }
 
        .deadline-badge {
            display: inline-block;
            padding: 5px 14px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 600;
            margin-top: 10px;
        }
 
        .deadline-badge.soon  { background: #fff3e0; color: #e65100; }
        .deadline-badge.ok    { background: #e8f5e9; color: #2e7d32; }
        .deadline-badge.past  { background: #fdecea; color: #c62828; }
 
        .no-goal-msg {
            text-align: center;
            color: #999;
            font-size: 0.92rem;
            padding: 20px 0;
        }
 
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
        }
 
        .page-header h2 {
            color: #1a73e8;
            margin: 0;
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
 
    <div class="page-header">
        <h2>🎯 My Fitness Goals</h2>
    </div>
 
    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
 
    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>
 
    <div class="goals-grid">
 
        <!-- SET / UPDATE GOAL FORM -->
        <div class="goal-form-card">
            <h3>✏️ <?= $goal ? 'Update Goal' : 'Set a Goal' ?></h3>
 
            <form method="POST" action="goals.php">
 
                <div class="form-group">
                    <label for="target_weight">Target Weight (kg)</label>
                    <input
                        type="number"
                        id="target_weight"
                        name="target_weight"
                        placeholder="e.g. 75"
                        min="1"
                        max="500"
                        step="0.1"
                        value="<?= htmlspecialchars($goal['target_weight'] ?? '') ?>"
                    >
                    <p class="hint">Leave blank if not tracking weight.</p>
                </div>
 
                <div class="form-group">
                    <label for="target_calories">Daily Calorie Burn Target (kcal)</label>
                    <input
                        type="number"
                        id="target_calories"
                        name="target_calories"
                        placeholder="e.g. 500"
                        min="1"
                        max="10000"
                        value="<?= htmlspecialchars($goal['target_calories'] ?? '') ?>"
                    >
                    <p class="hint">How many calories do you aim to burn per active day?</p>
                </div>
 
                <div class="form-group">
                    <label for="deadline">Deadline (optional)</label>
                    <input
                        type="date"
                        id="deadline"
                        name="deadline"
                        min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                        value="<?= htmlspecialchars($goal['deadline'] ?? '') ?>"
                    >
                </div>
 
                <button type="submit" class="btn btn-primary">
                    <?= $goal ? 'Update Goal' : 'Save Goal' ?>
                </button>
 
            </form>
        </div>
 
        <!-- PROGRESS CARD -->
        <div class="progress-card">
            <h3>📊 Progress This Month</h3>
 
            <?php if ($goal): ?>
 
                <!-- Calorie Goal Progress -->
                <?php if ($goal['target_calories']): ?>
                    <div class="progress-item">
                        <div class="progress-label">
                            <span>Avg Daily Burn vs Target</span>
                            <span><?= $avg_daily_cal ?> / <?= number_format($goal['target_calories']) ?> kcal</span>
                        </div>
                        <div class="progress-bar-bg">
                            <div class="progress-bar-fill <?= $cal_percent >= 100 ? 'green' : '' ?>"
                                 style="width: <?= $cal_percent ?>%"></div>
                        </div>
                        <p class="hint" style="margin-top:6px;">
                            <?php if ($cal_percent >= 100): ?>
                                ✅ You're hitting your daily burn target!
                            <?php else: ?>
                                <?= $cal_percent ?>% of daily calorie goal (based on active days)
                            <?php endif; ?>
                        </p>
                    </div>
                <?php endif; ?>
 
                <!-- Mini stats -->
                <div class="stat-row">
                    <div class="mini-stat">
                        <div class="val"><?= number_format($monthly_cal) ?></div>
                        <div class="lbl">kcal this month</div>
                    </div>
                    <div class="mini-stat">
                        <div class="val"><?= number_format($avg_daily_cal) ?></div>
                        <div class="lbl">avg kcal/active day</div>
                    </div>
                    <?php if ($goal['target_weight']): ?>
                        <div class="mini-stat">
                            <div class="val"><?= $goal['target_weight'] ?></div>
                            <div class="lbl">kg target</div>
                        </div>
                    <?php endif; ?>
                </div>
 
                <!-- Deadline countdown -->
                <?php if ($days_left !== null): ?>
                    <div style="margin-top: 18px;">
                        <?php
                            if ($days_left < 0):
                                $badge_class = 'past';
                                $badge_text  = 'Deadline passed ' . abs($days_left) . ' day(s) ago';
                            elseif ($days_left <= 7):
                                $badge_class = 'soon';
                                $badge_text  = '⚠️ ' . $days_left . ' day(s) left!';
                            else:
                                $badge_class = 'ok';
                                $badge_text  = '🗓 ' . $days_left . ' day(s) until deadline';
                            endif;
                        ?>
                        <span class="deadline-badge <?= $badge_class ?>"><?= $badge_text ?></span>
                    </div>
                <?php endif; ?>
 
            <?php else: ?>
                <p class="no-goal-msg">No goal set yet. Fill in the form to get started!</p>
            <?php endif; ?>
        </div>
 
    </div>
 
</div>
 
<footer>
    <p>&copy; <?= date('Y') ?> FitTrack &mdash; Final Year Project</p>
</footer>
 
<script src="../assets/js/main.js"></script>
</body>
</html>
 