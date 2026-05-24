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

// --- HANDLE DELETE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) {
    $delete_id = (int)$_POST['delete_id'];

    // Make sure the workout belongs to this user before deleting
    $stmt = $pdo->prepare("DELETE FROM workouts WHERE id = ? AND user_id = ?");
    $stmt->execute([$delete_id, $user_id]);

    if ($stmt->rowCount() > 0) {
        $success = "Workout deleted successfully.";
    } else {
        $error = "Could not delete that workout.";
    }
}

// --- FILTER ---
$filter_type = trim($_GET['type'] ?? '');
$filter_from = trim($_GET['from'] ?? '');
$filter_to   = trim($_GET['to'] ?? '');

// Build query dynamically based on filters
$query  = "SELECT * FROM workouts WHERE user_id = ?";
$params = [$user_id];

if (!empty($filter_type)) {
    $query  .= " AND workout_type = ?";
    $params[] = $filter_type;
}

if (!empty($filter_from)) {
    $query  .= " AND date >= ?";
    $params[] = $filter_from;
}

if (!empty($filter_to)) {
    $query  .= " AND date <= ?";
    $params[] = $filter_to;
}

$query .= " ORDER BY date DESC, created_at DESC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$workouts = $stmt->fetchAll();

// Get distinct workout types for filter dropdown
$stmt = $pdo->prepare("SELECT DISTINCT workout_type FROM workouts WHERE user_id = ? ORDER BY workout_type");
$stmt->execute([$user_id]);
$types = $stmt->fetchAll();

// Summary totals for filtered results
$total_duration = array_sum(array_column($workouts, 'duration'));
$total_calories = array_sum(array_column($workouts, 'calories'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Workouts - FitTrack</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .filter-bar {
            background: white;
            border-radius: 10px;
            padding: 20px 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 24px;
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            align-items: flex-end;
        }

        .filter-bar .form-group {
            margin-bottom: 0;
            flex: 1;
            min-width: 150px;
        }

        .filter-bar label {
            font-size: 0.82rem;
            color: #555;
            margin-bottom: 5px;
            display: block;
            font-weight: 600;
        }

        .filter-bar input,
        .filter-bar select {
            padding: 8px 12px;
            border: 1px solid #ccc;
            border-radius: 6px;
            font-size: 0.9rem;
            width: 100%;
        }

        .filter-bar .btn {
            padding: 9px 20px;
            font-size: 0.9rem;
            white-space: nowrap;
        }

        .summary-strip {
            display: flex;
            gap: 16px;
            margin-bottom: 20px;
            flex-wrap: wrap;
        }

        .summary-pill {
            background: #e3f2fd;
            color: #1a73e8;
            border-radius: 20px;
            padding: 6px 16px;
            font-size: 0.88rem;
            font-weight: 600;
        }

        .delete-btn {
            background: none;
            border: none;
            color: #e53935;
            cursor: pointer;
            font-size: 0.85rem;
            padding: 4px 8px;
            border-radius: 4px;
            transition: background 0.2s;
        }

        .delete-btn:hover {
            background-color: #fdecea;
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

        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            background-color: #e3f2fd;
            color: #1a73e8;
        }

        .no-data {
            text-align: center;
            color: #999;
            padding: 30px 0;
            font-size: 0.95rem;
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
        <h2>🏋️ My Workouts</h2>
        <a href="add_workout.php" class="btn btn-primary">+ Log Workout</a>
    </div>

    <?php if ($success): ?>
        <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <!-- Filter Bar -->
    <form method="GET" action="workouts.php">
        <div class="filter-bar">
            <div class="form-group">
                <label>Workout Type</label>
                <select name="type">
                    <option value="">All Types</option>
                    <?php foreach ($types as $t): ?>
                        <option value="<?= htmlspecialchars($t['workout_type']) ?>"
                            <?= $filter_type === $t['workout_type'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($t['workout_type']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label>From Date</label>
                <input type="date" name="from" value="<?= htmlspecialchars($filter_from) ?>">
            </div>

            <div class="form-group">
                <label>To Date</label>
                <input type="date" name="to" value="<?= htmlspecialchars($filter_to) ?>">
            </div>

            <button type="submit" class="btn btn-primary">Filter</button>
            <a href="workouts.php" class="btn" style="background:#eee; color:#333;">Clear</a>
        </div>
    </form>

    <!-- Summary Strip -->
    <?php if (count($workouts) > 0): ?>
        <div class="summary-strip">
            <span class="summary-pill">📋 <?= count($workouts) ?> workout(s)</span>
            <span class="summary-pill">⏱ <?= $total_duration ?> mins total</span>
            <span class="summary-pill">🔥 <?= number_format($total_calories) ?> kcal total</span>
        </div>
    <?php endif; ?>

    <!-- Workouts Table -->
    <div class="table-container">
        <?php if (count($workouts) > 0): ?>
            <table>
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Type</th>
                        <th>Duration</th>
                        <th>Calories</th>
                        <th>Date</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($workouts as $i => $w): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><span class="badge"><?= htmlspecialchars($w['workout_type']) ?></span></td>
                            <td><?= $w['duration'] ?> mins</td>
                            <td><?= number_format($w['calories']) ?> kcal</td>
                            <td><?= date('M j, Y', strtotime($w['date'])) ?></td>
                            <td>
                                <form method="POST" action="workouts.php"
                                    onsubmit="return confirm('Delete this workout?')">
                                    <input type="hidden" name="delete_id" value="<?= $w['id'] ?>">
                                    <button type="submit" class="delete-btn">🗑 Delete</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <p class="no-data">
                <?= (!empty($filter_type) || !empty($filter_from) || !empty($filter_to))
                    ? 'No workouts match your filter.'
                    : 'No workouts logged yet. <a href="add_workout.php">Log your first one!</a>' ?>
            </p>
        <?php endif; ?>
    </div>

</div>

<footer>
    <p>&copy; <?= date('Y') ?> FitTrack &mdash; Final Year Project</p>
</footer>

<script src="../assets/js/main.js"></script>
</body>
</html>