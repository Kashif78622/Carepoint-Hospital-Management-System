<?php
// nurse/appointments.php - View Appointments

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

$appointments = [];
$filter_status = '';
$search_query = '';
$current_page = 1;
$per_page = 15;
$total_pages = 1;
$total_records = 0;

if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
}
if (isset($_GET['status'])) {
    $filter_status = trim($_GET['status']);
}
if (isset($_GET['page']) && is_numeric($_GET['page'])) {
    $current_page = intval($_GET['page']);
}

$query = "
    SELECT a.*, p.full_name as patient_name, p.patient_id, p.phone
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    WHERE 1=1
";
$count_query = "
    SELECT COUNT(*) as total
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    WHERE 1=1
";
$params = [];

if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (p.full_name LIKE ? OR p.patient_id LIKE ?)";
    $count_query .= " AND (p.full_name LIKE ? OR p.patient_id LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
}
if (!empty($filter_status)) {
    $query .= " AND a.status = ?";
    $count_query .= " AND a.status = ?";
    $params[] = $filter_status;
}

try {
    $stmt = $pdo->prepare($count_query);
    $stmt->execute($params);
    $total_records = $stmt->fetch()['total'] ?? 0;
    $total_pages = ceil($total_records / $per_page);
    
    $offset = ($current_page - 1) * $per_page;
    $query .= " ORDER BY a.appointment_date DESC, a.appointment_time DESC LIMIT ? OFFSET ?";
    $params[] = $per_page;
    $params[] = $offset;
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $appointments = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching appointments: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointments - Nurse</title>
    <link rel="icon" type="image/x-icon" href="../favicon.ico">
    <link rel="shortcut icon" href="../favicon.ico">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;700;800&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
    <style>
        /* Same styles as patients page */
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
        .dashboard-container { max-width: 1400px; margin: 0 auto; padding: 20px; }
        .header { background: var(--navy-900); color: #eaf2f1; padding: 20px 30px; border-radius: var(--radius-lg); margin-bottom: 24px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; box-shadow: var(--shadow-card); }
        .header-left { display: flex; align-items: center; gap: 16px; }
        .header-left .brand-icon { font-size: 28px; color: #0e7c7b; }
        .header-left h1 { font-family: var(--font-display); font-size: 24px; font-weight: 800; }
        .header-left h1 span { color: #8fb9b6; font-weight: 500; }
        .header-right { display: flex; align-items: center; gap: 20px; flex-wrap: wrap; }
        .header-right .user-info { font-size: 14px; opacity: 0.8; display: flex; align-items: center; gap: 8px; }
        .header-right .user-info i { color: #0e7c7b; }
        .btn { padding: 8px 18px; border: none; border-radius: var(--radius-sm); font-size: 14px; font-weight: 600; cursor: pointer; transition: all 0.2s; display: inline-flex; align-items: center; gap: 8px; text-decoration: none; color: white; }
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
        .search-wrapper { flex: 1; position: relative; min-width: 200px; }
        .search-wrapper i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--ink-faint); }
        .search-wrapper input { width: 100%; padding: 8px 12px 8px 36px; font-size: 13px; border: 1.5px solid var(--line); border-radius: var(--radius-sm); font-family: var(--font-body); transition: border-color 0.2s, box-shadow 0.2s; background: var(--card); color: var(--ink); }
        .search-wrapper input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-soft); outline: none; }
        .filter-group { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .filter-group label { font-size: 12px; font-weight: 600; color: var(--ink-soft); white-space: nowrap; }
        .filter-group select { padding: 8px 12px; font-size: 13px; border: 1.5px solid var(--line); border-radius: var(--radius-sm); font-family: var(--font-body); transition: border-color 0.2s, box-shadow 0.2s; background: var(--card); color: var(--ink); min-width: 120px; }
        .filter-group select:focus { border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-soft); outline: none; }
        .filters-section { display: flex; gap: 12px; margin-bottom: 20px; flex-wrap: wrap; align-items: center; }
        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        table th { text-align: left; padding: 10px 14px; background: var(--surface); color: var(--ink-soft); font-weight: 600; font-size: 12px; text-transform: uppercase; letter-spacing: 0.5px; border-bottom: 2px solid var(--line); }
        table td { padding: 10px 14px; border-bottom: 1px solid var(--line-soft); color: var(--ink); vertical-align: middle; }
        table tr:hover td { background: var(--surface); }
        .code-badge { font-family: var(--font-mono); background: var(--surface); padding: 2px 8px; border-radius: 4px; font-size: 12px; }
        .status-badge { display: inline-block; padding: 2px 12px; border-radius: 20px; font-size: 11px; font-weight: 600; }
        .status-badge.scheduled { background: #d1ecf1; color: #0c5460; }
        .status-badge.in-progress { background: #fff3cd; color: #856404; }
        .status-badge.completed { background: #d4edda; color: var(--good); }
        .status-badge.cancelled { background: #f8d7da; color: var(--error); }
        .empty-state { text-align: center; padding: 40px 20px; color: var(--ink-faint); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; display: block; }
        .pagination { display: flex; justify-content: center; align-items: center; gap: 8px; margin-top: 20px; flex-wrap: wrap; }
        .pagination .page-btn { padding: 6px 14px; border: 1.5px solid var(--line); border-radius: var(--radius-sm); background: var(--card); color: var(--ink); font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.2s; text-decoration: none; }
        .pagination .page-btn:hover { border-color: var(--accent); background: var(--accent-soft); }
        .pagination .page-btn.active { border-color: var(--accent-dark); background: var(--accent-dark); color: #fff; }
        .pagination .page-btn.disabled { opacity: 0.5; cursor: not-allowed; }
        .pagination .page-info { font-size: 13px; color: var(--ink-soft); }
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
            .filters-section { flex-direction: column; align-items: stretch; }
            .search-wrapper { min-width: 100%; }
        }
        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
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
                    <i class="fas fa-calendar-alt"></i>
                    <div>
                        <h2>Appointments</h2>
                        <p class="subtitle">View all appointments</p>
                    </div>
                </div>
            </div>

            <div class="filters-section">
                <div class="search-wrapper">
                    <i class="fas fa-search"></i>
                    <form method="GET" style="width: 100%;">
                        <input type="text" name="search" placeholder="Search by patient..." 
                               value="<?php echo htmlspecialchars($search_query); ?>"
                               oninput="this.form.submit()">
                    </form>
                </div>
                <div class="filter-group">
                    <label for="status">Status</label>
                    <select name="status" id="status" onchange="this.form.submit()" form="filterForm">
                        <option value="">All</option>
                        <option value="Scheduled" <?php echo $filter_status === 'Scheduled' ? 'selected' : ''; ?>>Scheduled</option>
                        <option value="In Progress" <?php echo $filter_status === 'In Progress' ? 'selected' : ''; ?>>In Progress</option>
                        <option value="Completed" <?php echo $filter_status === 'Completed' ? 'selected' : ''; ?>>Completed</option>
                        <option value="Cancelled" <?php echo $filter_status === 'Cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                    </select>
                </div>
                <form method="GET" id="filterForm">
                    <input type="hidden" name="search" value="<?php echo htmlspecialchars($search_query); ?>">
                </form>
            </div>

            <div class="table-wrapper">
                <?php if (count($appointments) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Patient ID</th>
                            <th>Date</th>
                            <th>Time</th>
                            <th>Type</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($appointments as $apt): ?>
                        <tr>
                            <td><strong><?php echo htmlspecialchars($apt['patient_name']); ?></strong></td>
                            <td><span class="code-badge"><?php echo htmlspecialchars($apt['patient_id']); ?></span></td>
                            <td><?php echo formatDate($apt['appointment_date']); ?></td>
                            <td><?php echo date('h:i A', strtotime($apt['appointment_time'])); ?></td>
                            <td><?php echo htmlspecialchars($apt['type']); ?></td>
                            <td>
                                <span class="status-badge <?php echo strtolower(str_replace(' ', '-', $apt['status'])); ?>">
                                    <?php echo htmlspecialchars($apt['status']); ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-calendar-alt"></i>
                    <p>No appointments found.</p>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                <a href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>" class="page-btn">
                    <i class="fas fa-chevron-left"></i> Previous
                </a>
                <?php else: ?>
                <span class="page-btn disabled"><i class="fas fa-chevron-left"></i> Previous</span>
                <?php endif; ?>
                <span class="page-info">Page <?php echo $current_page; ?> of <?php echo $total_pages; ?></span>
                <?php if ($current_page < $total_pages): ?>
                <a href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>&status=<?php echo urlencode($filter_status); ?>" class="page-btn">
                    Next <i class="fas fa-chevron-right"></i>
                </a>
                <?php else: ?>
                <span class="page-btn disabled">Next <i class="fas fa-chevron-right"></i></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.getElementById('logoutBtn').addEventListener('click', function(e) {
            e.preventDefault();
            const overlay = document.getElementById('dialogOverlay');
            if (overlay.classList.contains('active')) { overlay.classList.remove('active'); }
            showDialog('Confirm Logout', 'Are you sure you want to logout?', 'warning', 'Logout', 'Cancel').then((confirmed) => {
                if (confirmed) { window.location.href = '../logout.php'; }
            });
        });
    </script>
</body>
</html>