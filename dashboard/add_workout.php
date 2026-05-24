<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../config/db.php';

$user_id = $_SESSION['user_id'];
$error   = '';
$success = '';

// Common workout types
$workout_types = [
    'Running', 'Walking', 'Cycling', 'Swimming',
    'Weight Training', 'Yoga', 'HIIT', 'Jump Rope',
    'Football', 'Basketball', 'Other'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $workout_type = trim($_POST['workout_type'] ?? '');
    $custom_type  = trim($_POST['custom_type'] ?? '');
    $duration     = (int)($_POST['duration'] ?? 0);
    $calories     = (int)($_POST['calories'] ?? 0);
    $date         = trim($_POST['date'] ?? '');

    // If user picked "Other", use the custom input
    if ($workout_type === 'Other' && !empty($custom_type)) {
        $workout_type = $custom_type;
    }

    // Validate
    if (empty($workout_type)) {
        $error = "Please select or enter a workout type.";

    } elseif ($duration <= 0 || $duration > 600) {
        $error = "Duration must be between 1 and 600 minutes.";

    } elseif ($calories <= 0 || $calories > 10000) {
        $error = "Calories must be between 1 and 10,000.";

    } elseif (empty($date)) {
        $error = "Please select a date.";

    } elseif (strtotime($date) > strtotime(date('Y-m-d'))) {
        $error = "Date cannot be in the future.";

    } else {
        $stmt = $pdo->prepare("
            INSERT INTO workouts (user_id, workout_type, duration, calories, date)
            VALUES (?, ?, ?, ?, ?)
        ");
        $stmt->execute([$user_id, $workout_type, $duration, $calories, $date]);

        $success = "Workout logged successfully!";

        // Clear values after success
        $workout_type = '';
        $duration     = '';
        $calories     = '';
        $date         = '';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Log Workout - FitTrack</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .custom-type-group {
            display: none;
            margin-top: 12px;
        }

        .hint {
            font-size: 0.82rem;
            color: #888;
            margin-top: 4px;
        }

        .form-container {
            max-width: 500px;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 16px;
            color: #1a73e8;
            text-decoration: none;
            font-size: 0.9rem;
        }

        .back-link:hover { text-decoration: underline; }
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
    <a href="index.php" class="back-link">← Back to Dashboard</a>

    <div class="form-container" style="margin: 0 auto;">
        <h2>🏋️ Log a Workout</h2>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>

        <form method="POST" action="add_workout.php">

            <!-- Workout Type -->
            <div class="form-group">
                <label for="workout_type">Workout Type</label>
                <select id="workout_type" name="workout_type" onchange="toggleCustom(this)" required>
                    <option value="">-- Select type --</option>
                    <?php foreach ($workout_types as $type): ?>
                        <option value="<?= $type ?>" <?= (isset($workout_type) && $workout_type === $type) ? 'selected' : '' ?>>
                            <?= $type ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Custom type (shown only if "Other" selected) -->
            <div class="form-group custom-type-group" id="custom_type_group">
                <label for="custom_type">Specify Workout</label>
                <input
                    type="text"
                    id="custom_type"
                    name="custom_type"
                    placeholder="e.g. Badminton, Boxing..."
                    maxlength="100"
                >
            </div>

            <!-- Duration -->
            <div class="form-group">
                <label for="duration">Duration (minutes)</label>
                <input
                    type="number"
                    id="duration"
                    name="duration"
                    placeholder="e.g. 45"
                    min="1"
                    max="600"
                    value="<?= htmlspecialchars($duration ?? '') ?>"
                    required
                >
                <p class="hint">How long did you exercise?</p>
            </div>

            <!-- Calories -->
            <div class="form-group">
                <label for="calories">Calories Burned</label>
                <input
                    type="number"
                    id="calories"
                    name="calories"
                    placeholder="e.g. 300"
                    min="1"
                    max="10000"
                    value="<?= htmlspecialchars($calories ?? '') ?>"
                    required
                >
                <p class="hint">Estimate if unsure — use a fitness app or calculator.</p>
            </div>

            <!-- Date -->
            <div class="form-group">
                <label for="date">Date</label>
                <input
                    type="date"
                    id="date"
                    name="date"
                    max="<?= date('Y-m-d') ?>"
                    value="<?= htmlspecialchars($date ?? date('Y-m-d')) ?>"
                    required
                >
            </div>

            <button type="submit" class="btn btn-primary">Save Workout</button>

        </form>
    </div>
</div>

<footer>
    <p>&copy; <?= date('Y') ?> FitTrack &mdash; Final Year Project</p>
</footer>

<script src="../assets/js/main.js"></script>
<script>
    function toggleCustom(select) {
        const customGroup = document.getElementById('custom_type_group');
        const customInput = document.getElementById('custom_type');

        if (select.value === 'Other') {
            customGroup.style.display = 'block';
            customInput.required = true;
        } else {
            customGroup.style.display = 'none';
            customInput.required = false;
            customInput.value = '';
        }
    }
</script>
</body>
</html>