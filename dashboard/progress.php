<?php
session_start();
 
if (!isset($_SESSION['user_id'])) {
    header("Location: ../auth/login.php");
    exit();
}
 
require_once '../config/db.php';
 
$user_id = $_SESSION['user_id'];
 
// --- LAST 7 DAYS: calories per day (for bar chart) ---
$stmt = $pdo->prepare("
    SELECT date, SUM(calories) as total_cal, SUM(duration) as total_dur
    FROM workouts
    WHERE user_id = ?
      AND date >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)
    GROUP BY date
    ORDER BY date ASC
");
$stmt->execute([$user_id]);
$daily_rows = $stmt->fetchAll();
 
// Build a full 7-day array (fill gaps with 0)
$chart_data = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chart_data[$d] = ['calories' => 0, 'duration' => 0];
}
foreach ($daily_rows as $row) {
    $chart_data[$row['date']]['calories'] = (int)$row['total_cal'];
    $chart_data[$row['date']]['duration'] = (int)$row['total_dur'];
}
 
// --- WORKOUT TYPE BREAKDOWN (this month) ---
$stmt = $pdo->prepare("
    SELECT workout_type, COUNT(*) as count, SUM(calories) as cal
    FROM workouts
    WHERE user_id = ?
      AND MONTH(date) = MONTH(CURDATE())
      AND YEAR(date)  = YEAR(CURDATE())
    GROUP BY workout_type
    ORDER BY count DESC
");
$stmt->execute([$user_id]);
$type_breakdown = $stmt->fetchAll();
 
// --- ALL-TIME STATS ---
$stmt = $pdo->prepare("SELECT COUNT(*) as c, SUM(calories) as cal, SUM(duration) as dur FROM workouts WHERE user_id = ?");
$stmt->execute([$user_id]);
$alltime = $stmt->fetch();
 
// --- BEST SINGLE SESSION ---
$stmt = $pdo->prepare("SELECT workout_type, calories, duration, date FROM workouts WHERE user_id = ? ORDER BY calories DESC LIMIT 1");
$stmt->execute([$user_id]);
$best = $stmt->fetch();
 
// --- CURRENT GOAL ---
$stmt = $pdo->prepare("SELECT * FROM goals WHERE user_id = ? ORDER BY created_at DESC LIMIT 1");
$stmt->execute([$user_id]);
$goal = $stmt->fetch();
 
// --- AVG DAILY CALORIES THIS MONTH (active days only) ---
$stmt = $pdo->prepare("
    SELECT AVG(daily_cal) as avg_cal
    FROM (
        SELECT SUM(calories) as daily_cal
        FROM workouts
        WHERE user_id = ? AND MONTH(date)=MONTH(CURDATE()) AND YEAR(date)=YEAR(CURDATE())
        GROUP BY date
    ) t
");
$stmt->execute([$user_id]);
$avg_daily = round($stmt->fetch()['avg_cal'] ?? 0);
 
// --- STREAK: consecutive days with a workout up to today ---
$stmt = $pdo->prepare("
    SELECT DISTINCT date FROM workouts
    WHERE user_id = ?
    ORDER BY date DESC
");
$stmt->execute([$user_id]);
$dates = $stmt->fetchAll(PDO::FETCH_COLUMN);
 
$streak = 0;
$check = date('Y-m-d');
foreach ($dates as $d) {
    if ($d === $check) {
        $streak++;
        $check = date('Y-m-d', strtotime($check . ' -1 day'));
    } else {
        break;
    }
}
 
// Pass chart data to JS
$js_labels   = json_encode(array_map(fn($d) => date('D j', strtotime($d)), array_keys($chart_data)));
$js_calories = json_encode(array_map(fn($v) => $v['calories'], array_values($chart_data)));
$js_duration = json_encode(array_map(fn($v) => $v['duration'], array_values($chart_data)));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Progress - FitTrack</title>
    <link rel="stylesheet" href="../assets/css/style.css">
    <style>
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 12px;
        }
        .page-header h2 { color: #1a73e8; margin: 0; }
 
        /* Summary pills */
        .summary-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 16px;
            margin-bottom: 28px;
        }
        .summary-card {
            background: white;
            border-radius: 10px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        .summary-card .val {
            font-size: 1.9rem;
            font-weight: bold;
            color: #1a73e8;
        }
        .summary-card .lbl {
            font-size: 0.8rem;
            color: #777;
            margin-top: 5px;
        }
        .summary-card.streak .val { color: #f4511e; }
        .summary-card.best  .val { color: #43a047; }
 
        /* Chart card */
        .chart-card {
            background: white;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 28px;
        }
        .chart-card h3 {
            color: #333;
            margin-bottom: 6px;
        }
        .chart-subtitle {
            font-size: 0.82rem;
            color: #888;
            margin-bottom: 20px;
        }
        .chart-toggle {
            display: flex;
            gap: 8px;
            margin-bottom: 16px;
        }
        .toggle-btn {
            padding: 6px 16px;
            border: 1.5px solid #1a73e8;
            border-radius: 20px;
            background: white;
            color: #1a73e8;
            font-size: 0.82rem;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s;
        }
        .toggle-btn.active {
            background: #1a73e8;
            color: white;
        }
 
        /* Canvas bar chart */
        .bar-chart-wrapper {
            position: relative;
            height: 220px;
            display: flex;
            align-items: flex-end;
            gap: 10px;
            padding-bottom: 28px;
        }
        .bar-col {
            flex: 1;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: flex-end;
            height: 100%;
        }
        .bar-val {
            font-size: 0.72rem;
            color: #555;
            margin-bottom: 4px;
            font-weight: 600;
        }
        .bar {
            width: 100%;
            border-radius: 5px 5px 0 0;
            background: linear-gradient(180deg, #42a5f5, #1a73e8);
            min-height: 4px;
            transition: height 0.5s ease;
        }
        .bar.zero { background: #e0e0e0; }
        .bar-label {
            font-size: 0.72rem;
            color: #888;
            margin-top: 6px;
            text-align: center;
        }
        .bar-axis-line {
            position: absolute;
            bottom: 28px;
            left: 0; right: 0;
            height: 1px;
            background: #e0e0e0;
        }
 
        /* Type breakdown */
        .breakdown-card {
            background: white;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 28px;
        }
        .breakdown-card h3 { color: #333; margin-bottom: 18px; }
 
        .breakdown-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 14px;
        }
        .breakdown-name {
            width: 130px;
            font-size: 0.88rem;
            font-weight: 600;
            color: #444;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .breakdown-bar-bg {
            flex: 1;
            background: #e8eaf6;
            border-radius: 20px;
            height: 12px;
            overflow: hidden;
        }
        .breakdown-bar-fill {
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, #1a73e8, #42a5f5);
        }
        .breakdown-meta {
            font-size: 0.8rem;
            color: #777;
            white-space: nowrap;
            width: 100px;
            text-align: right;
        }
        .no-data {
            color: #999;
            font-size: 0.9rem;
            padding: 14px 0;
        }
 
        /* Goal progress */
        .goal-progress-card {
            background: white;
            border-radius: 10px;
            padding: 24px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            margin-bottom: 28px;
        }
        .goal-progress-card h3 { color: #333; margin-bottom: 18px; }
        .gp-row {
            display: flex;
            justify-content: space-between;
            font-size: 0.88rem;
            font-weight: 600;
            color: #555;
            margin-bottom: 7px;
        }
        .gp-bar-bg {
            background: #e8eaf6;
            border-radius: 20px;
            height: 16px;
            overflow: hidden;
            margin-bottom: 6px;
        }
        .gp-bar-fill {
            height: 100%;
            border-radius: 20px;
            background: linear-gradient(90deg, #1a73e8, #42a5f5);
            transition: width 0.7s ease;
        }
        .gp-bar-fill.green { background: linear-gradient(90deg, #43a047, #81c784); }
        .gp-hint { font-size: 0.8rem; color: #888; margin-bottom: 20px; }
    </style>
</head>
<body>
 
<nav>
    <a href="../index.php" class="logo">💪 FitTrack</a>
    <div>
        <a href="index.php">Dashboard</a>
        <a href="workouts.php">Workouts</a>
        <a href="goals.php">Goals</a>
        <a href="progress.php">Progress</a>
        <a href="../auth/logout.php">Logout</a>
    </div>
</nav>
 
<div class="dashboard-wrapper">
 
    <div class="page-header">
        <h2>📈 My Progress</h2>
    </div>
 
    <!-- All-time summary cards -->
    <div class="summary-row">
        <div class="summary-card">
            <div class="val"><?= $alltime['c'] ?></div>
            <div class="lbl">Total Workouts</div>
        </div>
        <div class="summary-card">
            <div class="val"><?= number_format($alltime['cal'] ?? 0) ?></div>
            <div class="lbl">kcal Burned (All Time)</div>
        </div>
        <div class="summary-card">
            <div class="val"><?= number_format($alltime['dur'] ?? 0) ?></div>
            <div class="lbl">Minutes Exercised</div>
        </div>
        <div class="summary-card streak">
            <div class="val"><?= $streak ?></div>
            <div class="lbl">🔥 Day Streak</div>
        </div>
        <?php if ($best): ?>
        <div class="summary-card best">
            <div class="val"><?= number_format($best['calories']) ?></div>
            <div class="lbl">Best Session (kcal)<br><span style="font-size:0.75rem;color:#aaa"><?= htmlspecialchars($best['workout_type']) ?>, <?= date('M j', strtotime($best['date'])) ?></span></div>
        </div>
        <?php endif; ?>
    </div>
 
    <!-- Bar Chart: Last 7 Days -->
    <div class="chart-card">
        <h3>Last 7 Days</h3>
        <p class="chart-subtitle">Toggle between calories burned and minutes exercised.</p>
 
        <div class="chart-toggle">
            <button class="toggle-btn active" onclick="showChart('calories', this)">🔥 Calories</button>
            <button class="toggle-btn" onclick="showChart('duration', this)">⏱ Duration</button>
        </div>
 
        <div class="bar-chart-wrapper" id="barChart">
            <div class="bar-axis-line"></div>
            <!-- Bars injected by JS -->
        </div>
    </div>
 
    <!-- Goal Progress -->
    <?php if ($goal): ?>
    <div class="goal-progress-card">
        <h3>🎯 Goal Progress (This Month)</h3>
 
        <?php if ($goal['target_calories']): 
            $pct = min(100, $avg_daily > 0 ? round(($avg_daily / $goal['target_calories']) * 100) : 0);
        ?>
            <div class="gp-row">
                <span>Avg Daily Burn vs Target</span>
                <span><?= number_format($avg_daily) ?> / <?= number_format($goal['target_calories']) ?> kcal</span>
            </div>
            <div class="gp-bar-bg">
                <div class="gp-bar-fill <?= $pct >= 100 ? 'green' : '' ?>" style="width:<?= $pct ?>%"></div>
            </div>
            <p class="gp-hint">
                <?php if ($pct >= 100): ?>
                    ✅ You're meeting your daily calorie burn target!
                <?php else: ?>
                    <?= $pct ?>% of daily calorie goal reached (based on active days this month)
                <?php endif; ?>
            </p>
        <?php endif; ?>
 
        <?php if ($goal['target_weight']): ?>
            <div class="gp-row">
                <span>Target Weight</span>
                <span><?= htmlspecialchars($goal['target_weight']) ?> kg</span>
            </div>
            <p class="gp-hint">Keep logging workouts to reach your weight goal.</p>
        <?php endif; ?>
 
        <?php if ($goal['deadline']): 
            $days_left = (int)ceil((strtotime($goal['deadline']) - strtotime(date('Y-m-d'))) / 86400);
        ?>
            <p style="font-size:0.88rem; font-weight:600; color: <?= $days_left < 0 ? '#c62828' : ($days_left <= 7 ? '#e65100' : '#2e7d32') ?>">
                <?php if ($days_left < 0): ?>
                    Deadline passed <?= abs($days_left) ?> day(s) ago.
                <?php elseif ($days_left === 0): ?>
                    ⚠️ Deadline is today!
                <?php else: ?>
                    🗓 <?= $days_left ?> day(s) until deadline (<?= date('M j, Y', strtotime($goal['deadline'])) ?>)
                <?php endif; ?>
            </p>
        <?php endif; ?>
 
        <br>
        <a href="goals.php" class="btn btn-primary">Update Goal</a>
    </div>
    <?php else: ?>
    <div class="goal-progress-card">
        <h3>🎯 Goal Progress</h3>
        <p class="no-data">No goal set yet. <a href="goals.php">Set one now!</a></p>
    </div>
    <?php endif; ?>
 
    <!-- Workout Type Breakdown -->
    <div class="breakdown-card">
        <h3>🏷️ Workout Breakdown — This Month</h3>
        <?php if (count($type_breakdown) > 0):
            $max_count = max(array_column($type_breakdown, 'count'));
        ?>
            <?php foreach ($type_breakdown as $t):
                $pct = $max_count > 0 ? round(($t['count'] / $max_count) * 100) : 0;
            ?>
                <div class="breakdown-row">
                    <div class="breakdown-name" title="<?= htmlspecialchars($t['workout_type']) ?>">
                        <?= htmlspecialchars($t['workout_type']) ?>
                    </div>
                    <div class="breakdown-bar-bg">
                        <div class="breakdown-bar-fill" style="width:<?= $pct ?>%"></div>
                    </div>
                    <div class="breakdown-meta">
                        <?= $t['count'] ?> session<?= $t['count'] > 1 ? 's' : '' ?> &bull; <?= number_format($t['cal']) ?> kcal
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <p class="no-data">No workouts logged this month yet.</p>
        <?php endif; ?>
    </div>
 
</div>
 
<footer>
    <p>&copy; <?= date('Y') ?> FitTrack &mdash; Final Year Project</p>
</footer>
 
<script src="../assets/js/main.js"></script>
<script>
    // Chart data from PHP
    const labels   = <?= $js_labels ?>;
    const calories = <?= $js_calories ?>;
    const duration = <?= $js_duration ?>;
 
    let currentMetric = 'calories';
 
    function showChart(metric, btn) {
        currentMetric = metric;
        document.querySelectorAll('.toggle-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        renderChart(metric);
    }
 
    function renderChart(metric) {
        const data    = metric === 'calories' ? calories : duration;
        const maxVal  = Math.max(...data, 1);
        const chartH  = 180; // px available for bars
        const wrapper = document.getElementById('barChart');
 
        // Clear existing bars (keep axis line)
        wrapper.querySelectorAll('.bar-col').forEach(el => el.remove());
 
        data.forEach((val, i) => {
            const barH  = val > 0 ? Math.max(8, Math.round((val / maxVal) * chartH)) : 4;
            const label = metric === 'calories' ? (val > 0 ? val + ' kcal' : '') : (val > 0 ? val + ' min' : '');
 
            const col = document.createElement('div');
            col.className = 'bar-col';
            col.innerHTML = `
                <div class="bar-val">${label}</div>
                <div class="bar ${val === 0 ? 'zero' : ''}" style="height:${barH}px"></div>
                <div class="bar-label">${labels[i]}</div>
            `;
            wrapper.appendChild(col);
        });
    }
 
    // Initial render
    renderChart('calories');
</script>
</body>
</html>
