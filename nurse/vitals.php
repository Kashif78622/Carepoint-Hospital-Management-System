<?php
// nurse/vitals.php - Record and View Vital Signs

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'nurse') {
    header("Location: ../dashboard.php");
    exit;
}

$nurse_name = $_SESSION['full_name'] ?? 'Nurse';
$nurse_id = $_SESSION['user_identifier'] ?? 'RN-0000';
$nurse_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Create vitals table if not exists
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS patient_vitals (
            id INT AUTO_INCREMENT PRIMARY KEY,
            vital_id VARCHAR(20) UNIQUE NOT NULL,
            patient_id INT NOT NULL,
            nurse_id INT NOT NULL,
            blood_pressure_systolic INT,
            blood_pressure_diastolic INT,
            heart_rate INT,
            respiratory_rate INT,
            temperature DECIMAL(4,1),
            oxygen_saturation INT,
            weight DECIMAL(6,2),
            height DECIMAL(6,2),
            notes TEXT,
            recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_patient (patient_id),
            INDEX idx_nurse (nurse_id),
            INDEX idx_date (recorded_at)
        )
    ");
} catch (PDOException $e) {
    error_log("Error creating vitals table: " . $e->getMessage());
}

// Get patients for dropdown
$patients = [];
try {
    $stmt = $pdo->query("SELECT id, patient_id, full_name FROM patients ORDER BY full_name ASC");
    $patients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_id = trim($_POST['patient_id'] ?? '');
    $blood_pressure_systolic = trim($_POST['blood_pressure_systolic'] ?? '');
    $blood_pressure_diastolic = trim($_POST['blood_pressure_diastolic'] ?? '');
    $heart_rate = trim($_POST['heart_rate'] ?? '');
    $respiratory_rate = trim($_POST['respiratory_rate'] ?? '');
    $temperature = trim($_POST['temperature'] ?? '');
    $oxygen_saturation = trim($_POST['oxygen_saturation'] ?? '');
    $weight = trim($_POST['weight'] ?? '');
    $height = trim($_POST['height'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    
    if ($patient_id) {
        try {
            $stmt = $pdo->query("SELECT vital_id FROM patient_vitals ORDER BY vital_id DESC LIMIT 1");
            $last = $stmt->fetch();
            $num = $last ? intval(substr($last['vital_id'], 4)) + 1 : 1;
            $vital_id = 'VIT-' . str_pad($num, 4, '0', STR_PAD_LEFT);
            
            $stmt = $pdo->prepare("
                INSERT INTO patient_vitals (
                    vital_id, patient_id, nurse_id, 
                    blood_pressure_systolic, blood_pressure_diastolic, 
                    heart_rate, respiratory_rate, temperature, 
                    oxygen_saturation, weight, height, notes
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([
                $vital_id, $patient_id, $nurse_user_id,
                $blood_pressure_systolic ?: null, $blood_pressure_diastolic ?: null,
                $heart_rate ?: null, $respiratory_rate ?: null, $temperature ?: null,
                $oxygen_saturation ?: null, $weight ?: null, $height ?: null,
                $notes ?: null
            ]);
            $success = true;
            $success_message = "Vital signs recorded successfully!";
        } catch (PDOException $e) {
            error_log("Error recording vitals: " . $e->getMessage());
        }
    }
}

// Get recent vitals
$vitals = [];
try {
    $stmt = $pdo->prepare("
        SELECT v.*, p.full_name as patient_name, p.patient_id 
        FROM patient_vitals v
        JOIN patients p ON v.patient_id = p.id
        WHERE v.nurse_id = ?
        ORDER BY v.recorded_at DESC
        LIMIT 20
    ");
    $stmt->execute([$nurse_user_id]);
    $vitals = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching vitals: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vitals - Nurse</title>
    <link rel="icon" type="image/x-icon" href="../favicon.ico">
    <link rel="shortcut icon" href="../favicon.ico">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;700;800&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
    <style>
        /* Same styles as previous pages */
        :root {
            --navy-950: #081a26;
            --navy-900: #0a2540;
            --navy-800: #123257;
            --surface: #f3f7f8;
            --card: #ffffff;
            --ink: #13242b;
            --ink-soft: #5b6b73;
            --ink-faint: #8a98a0;
            --line: #dde5e8;
            --line-soft: #eaf0f1;
            --good: #2f9e64;
            --accent: #0e7c7b;
            --accent-soft: #0e7c7b1a;
            --accent-dark: #0b5f5e;
            --error: #dc3545;
            --error-bg: #f8d7da;
            --warning: #f0ad4e;
            --warning-bg: #fff3cd;
            --radius-lg: 18px;
            --radius-md: 12px;
            --radius-sm: 8px;
            --shadow-card: 0 24px 60px -28px rgba(8, 26, 38, 0.35);
            --font-display: 'Manrope', system-ui, sans-serif;
            --font-body: 'Inter', system-ui, sans-serif;
            --font-mono: 'JetBrains Mono', ui-monospace, monospace;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: var(--font-body); background: var(--surface); color: var(--ink); min-height: 100vh; }
        .dashboard-container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .header { background: var(--navy-900); color: #eaf2f1; padding: 20px 30px; border-radius: var(--radius-lg); margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; box-shadow: var(--shadow-card); }
        .header-left { display: flex; align-items: center; gap: 16px; }
        .header-left .brand-icon { font-size: 28px; color: #0e7c7b; }
        .header-left h1 { font-family: var(--font-display); font-size: 24px; font-weight: 800; }
        .header-left h1 span { color: #8fb9b6; font-weight: 500; }
        .header-right { display: flex; align-items: center; gap: 20px; flex-wrap: wrap; }
        .header-right .user-info { font-size: 14px; opacity: 0.8; display: flex; align-items: center; gap: 8px; }
        .header-right .user-info i { color: #0e7c7b; }
        .btn {
            padding: 8px 18px;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            color: white;
        }
        .btn:hover { transform: translateY(-1px); }
        .btn-primary { background: var(--accent-dark); color: #fff; }
        .btn-primary:hover { background: var(--accent); }
        .btn-secondary { background: #5c6770; color: #fff; }
        .btn-secondary:hover { background: #4a545c; }
        .btn-sm { padding: 6px 14px; font-size: 12px; }
        .btn-xs { padding: 4px 10px; font-size: 11px; }
        .logout-btn { background: #e2625f; color: white; padding: 8px 20px; border-radius: var(--radius-sm); border: none; font-weight: 600; font-size: 14px; cursor: pointer; transition: background 0.2s; display: flex; align-items: center; gap: 8px; }
        .logout-btn:hover { background: #c9534f; }
        .card { background: var(--card); border-radius: var(--radius-lg); padding: 24px 30px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); margin-bottom: 24px; }
        .card-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 20px; padding-bottom: 16px; border-bottom: 2px solid var(--line-soft); flex-wrap: wrap; gap: 12px; }
        .card-header .left { display: flex; align-items: center; gap: 12px; }
        .card-header .left i { font-size: 24px; color: var(--accent); }
        .card-header h2 { font-family: var(--font-display); font-weight: 700; color: var(--navy-900); font-size: 20px; }
        .card-header .subtitle { color: var(--ink-soft); font-size: 13px; }
        .form-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; }
        .form-group { display: flex; flex-direction: column; }
        .form-group.full-width { grid-column: 1 / -1; }
        .form-group label { font-size: 13px; font-weight: 600; color: var(--ink); margin-bottom: 5px; }
        .form-group label .required { color: var(--error); margin-left: 4px; }
        .form-group input, .form-group select, .form-group textarea {
            padding: 9px 12px;
            font-size: 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
        }
        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }
        .form-actions { grid-column: 1 / -1; display: flex; gap: 10px; padding-top: 16px; border-top: 1px solid var(--line-soft); }
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        table th { text-align: left; padding: 8px 12px; background: var(--surface); color: var(--ink-soft); font-weight: 600; font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid var(--line); }
        table td { padding: 8px 12px; border-bottom: 1px solid var(--line-soft); color: var(--ink); vertical-align: middle; }
        table tr:hover td { background: var(--surface); }
        .code-badge { font-family: var(--font-mono); background: var(--surface); padding: 2px 6px; border-radius: 4px; font-size: 11px; }
        .empty-state { text-align: center; padding: 40px 20px; color: var(--ink-faint); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; display: block; }
        .toast-container { position: fixed; top: 20px; left: 50%; transform: translateX(-50%); z-index: 9999; width: 100%; max-width: 500px; padding: 0 20px; pointer-events: none; }
        .toast { background: var(--card); border-radius: var(--radius-md); padding: 16px 20px; margin-bottom: 10px; box-shadow: 0 8px 32px rgba(0,0,0,0.15); display: flex; align-items: center; gap: 14px; transform: translateY(-20px); opacity: 0; transition: transform 0.4s cubic-bezier(0.34,1.56,0.64,1), opacity 0.3s ease; pointer-events: auto; border-left: 5px solid var(--good); position: relative; }
        .toast.show { transform: translateY(0); opacity: 1; }
        .toast.hide { transform: translateY(-20px); opacity: 0; }
        .toast.error { border-left-color: var(--error); }
        .toast.success { border-left-color: var(--good); }
        .toast.warning { border-left-color: var(--warning); }
        .toast-icon { flex-shrink: 0; width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 16px; }
        .toast.error .toast-icon { background: #f8d7da; color: var(--error); }
        .toast.success .toast-icon { background: #d4edda; color: var(--good); }
        .toast.warning .toast-icon { background: #fff3cd; color: #856404; }
        .toast-content { flex: 1; }
        .toast-title { font-weight: 700; font-size: 14px; color: var(--ink); margin-bottom: 2px; }
        .toast-message { font-size: 13px; color: var(--ink-soft); }
        .toast-close { background: none; border: none; color: var(--ink-faint); cursor: pointer; padding: 4px; font-size: 18px; }
        .toast-close:hover { color: var(--ink); }
        .toast-progress { position: absolute; bottom: 0; left: 0; height: 3px; background: var(--good); border-radius: 0 0 var(--radius-md) var(--radius-md); transition: width 3s linear; width: 100%; }
        .toast.error .toast-progress { background: var(--error); }
        .toast.warning .toast-progress { background: var(--warning); }
        .dialog-overlay { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); backdrop-filter: blur(4px); z-index: 10000; justify-content: center; align-items: center; animation: fadeIn 0.3s ease; }
        .dialog-overlay.active { display: flex !important; }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .dialog-box { background: var(--card); border-radius: var(--radius-lg); padding: 32px; max-width: 440px; width: 90%; box-shadow: 0 24px 80px rgba(0,0,0,0.3); }
        .dialog-icon { width: 56px; height: 56px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 16px; font-size: 28px; }
        .dialog-icon.warning { background: #fff3cd; color: #856404; }
        .dialog-icon.success { background: #d4edda; color: var(--good); }
        .dialog-icon.error { background: #f8d7da; color: var(--error); }
        .dialog-icon.info { background: #d1ecf1; color: #0c5460; }
        .dialog-title { font-family: var(--font-display); font-weight: 700; font-size: 20px; text-align: center; margin-bottom: 8px; color: var(--ink); }
        .dialog-message { text-align: center; color: var(--ink-soft); font-size: 14px; line-height: 1.6; margin-bottom: 20px; }
        .dialog-buttons { display: flex; gap: 12px; }
        .dialog-btn { flex: 1; padding: 11px; border: none; border-radius: var(--radius-sm); font-size: 14px; font-weight: 600; cursor: pointer; transition: background .15s, transform .1s; }
        .dialog-btn:hover { transform: translateY(-1px); }
        .dialog-btn.primary { background: var(--accent-dark); color: #fff; }
        .dialog-btn.primary:hover { background: var(--accent); }
        .dialog-btn.danger { background: var(--error); color: #fff; }
        .dialog-btn.danger:hover { background: #c82333; }
        .dialog-btn.secondary { background: var(--line); color: var(--ink); }
        .dialog-btn.secondary:hover { background: var(--line-soft); }
        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .card { padding: 16px 18px; }
            .form-grid { grid-template-columns: 1fr 1fr; }
        }
        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
            .form-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="toast-container" id="toastContainer"></div>
    <div class="dialog-overlay" id="dialogOverlay">
        <div class="dialog-box">
            <div class="dialog-icon" id="dialogIcon">⚠️</div>
            <h3 class="dialog-title" id="dialogTitle">Confirm Action</h3>
            <p class="dialog-message" id="dialogMessage">Are you sure you want to proceed?</p>
            <div class="dialog-buttons">
                <button class="dialog-btn secondary" id="dialogCancel">Cancel</button>
                <button class="dialog-btn danger" id="dialogConfirm">Confirm</button>
            </div>
        </div>
    </div>

    <div class="dashboard-container">
        <div class="header">
            <div class="header-left">
                <i class="fas fa-hospital brand-icon"></i>
                <h1>Carepoint <span>Nurse</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-user-nurse"></i>
                    <?php echo htmlspecialchars($nurse_name); ?> · <?php echo htmlspecialchars($nurse_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-heartbeat"></i>
                    <div>
                        <h2>Record Vital Signs</h2>
                        <p class="subtitle">Record and track patient vitals</p>
                    </div>
                </div>
            </div>

            <form method="POST" style="margin-bottom: 24px;">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="patient_id">Patient <span class="required">*</span></label>
                        <select id="patient_id" name="patient_id" required>
                            <option value="">Select Patient</option>
                            <?php foreach ($patients as $patient): ?>
                            <option value="<?php echo $patient['id']; ?>"><?php echo htmlspecialchars($patient['patient_id'] . ' - ' . $patient['full_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="blood_pressure_systolic">Systolic BP</label>
                        <input type="number" id="blood_pressure_systolic" name="blood_pressure_systolic" placeholder="e.g., 120">
                    </div>
                    <div class="form-group">
                        <label for="blood_pressure_diastolic">Diastolic BP</label>
                        <input type="number" id="blood_pressure_diastolic" name="blood_pressure_diastolic" placeholder="e.g., 80">
                    </div>
                    <div class="form-group">
                        <label for="heart_rate">Heart Rate</label>
                        <input type="number" id="heart_rate" name="heart_rate" placeholder="BPM">
                    </div>
                    <div class="form-group">
                        <label for="respiratory_rate">Respiratory Rate</label>
                        <input type="number" id="respiratory_rate" name="respiratory_rate" placeholder="Breaths/min">
                    </div>
                    <div class="form-group">
                        <label for="temperature">Temperature (°C)</label>
                        <input type="number" step="0.1" id="temperature" name="temperature" placeholder="e.g., 36.5">
                    </div>
                    <div class="form-group">
                        <label for="oxygen_saturation">Oxygen Saturation (%)</label>
                        <input type="number" id="oxygen_saturation" name="oxygen_saturation" placeholder="e.g., 98">
                    </div>
                    <div class="form-group">
                        <label for="weight">Weight (kg)</label>
                        <input type="number" step="0.1" id="weight" name="weight" placeholder="e.g., 70">
                    </div>
                    <div class="form-group">
                        <label for="height">Height (cm)</label>
                        <input type="number" step="0.1" id="height" name="height" placeholder="e.g., 175">
                    </div>
                    <div class="form-group full-width">
                        <label for="notes">Notes</label>
                        <textarea id="notes" name="notes" rows="2" placeholder="Additional notes"></textarea>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Record Vitals</button>
                    </div>
                </div>
            </form>

            <div class="table-wrapper">
                <h4 style="margin-bottom: 12px; color: var(--navy-900);">Recent Vitals</h4>
                <?php if (count($vitals) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>BP</th>
                            <th>HR</th>
                            <th>RR</th>
                            <th>Temp</th>
                            <th>O2</th>
                            <th>Recorded</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($vitals as $vital): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($vital['patient_name']); ?></strong></td>
                            <td><?php echo $vital['blood_pressure_systolic'] ? $vital['blood_pressure_systolic'] . '/' . $vital['blood_pressure_diastolic'] : '-'; ?></td>
                            <td><?php echo htmlspecialchars($vital['heart_rate'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($vital['respiratory_rate'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($vital['temperature'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($vital['oxygen_saturation'] ?? '-'); ?></td>
                            <td><?php echo formatDateTime($vital['recorded_at']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-heartbeat"></i>
                    <p>No vitals recorded yet. Record vitals above.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script>
        <?php if (isset($success) && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
        });
        <?php endif; ?>
    </script>
</body>
</html>