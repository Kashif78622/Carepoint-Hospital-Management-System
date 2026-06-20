<?php
// pharmacist/inventory.php - Complete Inventory Management

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'pharmacist') {
    header("Location: ../dashboard.php");
    exit;
}

$pharmacist_name = $_SESSION['full_name'] ?? 'Pharmacist';
$pharmacist_id = $_SESSION['user_identifier'] ?? 'RPH-000';
$pharmacist_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$inventory = [];
$errors = [];
$success = false;
$success_message = '';
$search_query = '';
$filter_category = '';
$filter_status = '';
$current_page = 1;
$per_page = 15;
$total_pages = 1;
$total_records = 0;
$edit_item = null;
$view_item = null;

// Categories
$categories = [
    'Analgesics' => 'Analgesics',
    'Antibiotics' => 'Antibiotics',
    'Antidepressants' => 'Antidepressants',
    'Antihistamines' => 'Antihistamines',
    'Antihypertensives' => 'Antihypertensives',
    'Anti-inflammatory' => 'Anti-inflammatory',
    'Antivirals' => 'Antivirals',
    'Cardiovascular' => 'Cardiovascular',
    'Diabetes' => 'Diabetes',
    'Gastrointestinal' => 'Gastrointestinal',
    'Immunosuppressants' => 'Immunosuppressants',
    'Muscle Relaxants' => 'Muscle Relaxants',
    'Nervous System' => 'Nervous System',
    'Pain Relief' => 'Pain Relief',
    'Respiratory' => 'Respiratory',
    'Vitamins' => 'Vitamins',
    'Other' => 'Other'
];

// Get filters from GET
if (isset($_GET['search'])) {
    $search_query = trim($_GET['search']);
}
if (isset($_GET['category'])) {
    $filter_category = trim($_GET['category']);
}
if (isset($_GET['status'])) {
    $filter_status = trim($_GET['status']);
}
if (isset($_GET['page']) && is_numeric($_GET['page'])) {
    $current_page = intval($_GET['page']);
}

// View specific item
if (isset($_GET['view']) && is_numeric($_GET['view'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM pharmacy_inventory WHERE id = ?");
        $stmt->execute([$_GET['view']]);
        $view_item = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching item: " . $e->getMessage());
    }
}

// Edit item - get data
if (isset($_GET['edit']) && is_numeric($_GET['edit'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM pharmacy_inventory WHERE id = ?");
        $stmt->execute([$_GET['edit']]);
        $edit_item = $stmt->fetch();
    } catch (PDOException $e) {
        error_log("Error fetching item for edit: " . $e->getMessage());
    }
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    // ===== ADD NEW ITEM =====
    if ($action === 'add') {
        $medication_name = trim($_POST['medication_name'] ?? '');
        $generic_name = trim($_POST['generic_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $manufacturer = trim($_POST['manufacturer'] ?? '');
        $batch_number = trim($_POST['batch_number'] ?? '');
        $quantity = intval($_POST['quantity'] ?? 0);
        $reorder_level = intval($_POST['reorder_level'] ?? 10);
        $unit_price = floatval($_POST['unit_price'] ?? 0);
        $selling_price = floatval($_POST['selling_price'] ?? 0);
        $expiry_date = trim($_POST['expiry_date'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $status = trim($_POST['status'] ?? 'Active');
        
        // Validate
        if (empty($medication_name)) {
            $errors['medication_name'] = 'Medication name is required';
        }
        if ($quantity < 0) {
            $errors['quantity'] = 'Quantity cannot be negative';
        }
        if ($reorder_level < 0) {
            $errors['reorder_level'] = 'Reorder level cannot be negative';
        }
        if ($unit_price < 0) {
            $errors['unit_price'] = 'Unit price cannot be negative';
        }
        if ($selling_price < 0) {
            $errors['selling_price'] = 'Selling price cannot be negative';
        }
        
        if (empty($errors)) {
            try {
                // Generate inventory ID
                $stmt = $pdo->query("SELECT inventory_id FROM pharmacy_inventory ORDER BY inventory_id DESC LIMIT 1");
                $last = $stmt->fetch();
                $num = $last ? intval(substr($last['inventory_id'], 4)) + 1 : 1;
                $inventory_id = 'INV-' . str_pad($num, 4, '0', STR_PAD_LEFT);
                
                $stmt = $pdo->prepare("
                    INSERT INTO pharmacy_inventory (
                        inventory_id, medication_name, generic_name, category, manufacturer,
                        batch_number, quantity, reorder_level, unit_price, selling_price,
                        expiry_date, location, status
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $inventory_id, $medication_name, $generic_name, $category, $manufacturer,
                    $batch_number, $quantity, $reorder_level, $unit_price, $selling_price,
                    $expiry_date ?: null, $location, $status
                ]);
                $success = true;
                $success_message = "Medication added successfully!";
            } catch (PDOException $e) {
                error_log("Error adding medication: " . $e->getMessage());
                $errors['general'] = 'Failed to add medication. Please try again.';
            }
        }
    }
    
    // ===== UPDATE ITEM =====
    if ($action === 'update') {
        $id = intval($_POST['id'] ?? 0);
        $medication_name = trim($_POST['medication_name'] ?? '');
        $generic_name = trim($_POST['generic_name'] ?? '');
        $category = trim($_POST['category'] ?? '');
        $manufacturer = trim($_POST['manufacturer'] ?? '');
        $batch_number = trim($_POST['batch_number'] ?? '');
        $quantity = intval($_POST['quantity'] ?? 0);
        $reorder_level = intval($_POST['reorder_level'] ?? 10);
        $unit_price = floatval($_POST['unit_price'] ?? 0);
        $selling_price = floatval($_POST['selling_price'] ?? 0);
        $expiry_date = trim($_POST['expiry_date'] ?? '');
        $location = trim($_POST['location'] ?? '');
        $status = trim($_POST['status'] ?? 'Active');
        
        // Validate
        if (empty($medication_name)) {
            $errors['medication_name'] = 'Medication name is required';
        }
        if ($quantity < 0) {
            $errors['quantity'] = 'Quantity cannot be negative';
        }
        if ($reorder_level < 0) {
            $errors['reorder_level'] = 'Reorder level cannot be negative';
        }
        if ($unit_price < 0) {
            $errors['unit_price'] = 'Unit price cannot be negative';
        }
        if ($selling_price < 0) {
            $errors['selling_price'] = 'Selling price cannot be negative';
        }
        
        if (empty($errors)) {
            try {
                $stmt = $pdo->prepare("
                    UPDATE pharmacy_inventory 
                    SET medication_name = ?, generic_name = ?, category = ?, manufacturer = ?,
                        batch_number = ?, quantity = ?, reorder_level = ?, unit_price = ?,
                        selling_price = ?, expiry_date = ?, location = ?, status = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $medication_name, $generic_name, $category, $manufacturer,
                    $batch_number, $quantity, $reorder_level, $unit_price,
                    $selling_price, $expiry_date ?: null, $location, $status,
                    $id
                ]);
                $success = true;
                $success_message = "Medication updated successfully!";
                $edit_item = null;
            } catch (PDOException $e) {
                error_log("Error updating medication: " . $e->getMessage());
                $errors['general'] = 'Failed to update medication. Please try again.';
            }
        }
    }
    
    // ===== UPDATE STOCK =====
    if ($action === 'update_stock') {
        $id = intval($_POST['id'] ?? 0);
        $quantity = intval($_POST['quantity'] ?? 0);
        $operation = $_POST['operation'] ?? 'set';
        
        try {
            if ($operation === 'add') {
                $stmt = $pdo->prepare("UPDATE pharmacy_inventory SET quantity = quantity + ? WHERE id = ?");
                $stmt->execute([$quantity, $id]);
                $success_message = "Stock increased by $quantity!";
            } elseif ($operation === 'subtract') {
                $stmt = $pdo->prepare("UPDATE pharmacy_inventory SET quantity = quantity - ? WHERE id = ? AND quantity >= ?");
                $stmt->execute([$quantity, $id, $quantity]);
                if ($stmt->rowCount() == 0) {
                    $errors['general'] = 'Insufficient stock!';
                } else {
                    $success_message = "Stock decreased by $quantity!";
                }
            } else {
                $stmt = $pdo->prepare("UPDATE pharmacy_inventory SET quantity = ? WHERE id = ?");
                $stmt->execute([$quantity, $id]);
                $success_message = "Stock updated!";
            }
            
            if (!isset($errors['general'])) {
                $success = true;
            }
        } catch (PDOException $e) {
            error_log("Error updating stock: " . $e->getMessage());
            $errors['general'] = 'Failed to update stock.';
        }
    }
    
    // ===== DELETE ITEM =====
    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        try {
            $stmt = $pdo->prepare("DELETE FROM pharmacy_inventory WHERE id = ?");
            $stmt->execute([$id]);
            $success = true;
            $success_message = "Medication deleted successfully!";
        } catch (PDOException $e) {
            error_log("Error deleting medication: " . $e->getMessage());
            $errors['general'] = 'Failed to delete medication.';
        }
    }
}

// Build query for inventory list
$query = "SELECT * FROM pharmacy_inventory WHERE 1=1";
$count_query = "SELECT COUNT(*) as total FROM pharmacy_inventory WHERE 1=1";
$params = [];

if (!empty($search_query)) {
    $search_like = '%' . $search_query . '%';
    $query .= " AND (medication_name LIKE ? OR generic_name LIKE ? OR manufacturer LIKE ? OR batch_number LIKE ?)";
    $count_query .= " AND (medication_name LIKE ? OR generic_name LIKE ? OR manufacturer LIKE ? OR batch_number LIKE ?)";
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
    $params[] = $search_like;
}

if (!empty($filter_category)) {
    $query .= " AND category = ?";
    $count_query .= " AND category = ?";
    $params[] = $filter_category;
}

if (!empty($filter_status)) {
    $query .= " AND status = ?";
    $count_query .= " AND status = ?";
    $params[] = $filter_status;
}

// Get total records
try {
    $stmt = $pdo->prepare($count_query);
    $stmt->execute($params);
    $result = $stmt->fetch();
    $total_records = $result['total'] ?? 0;
    $total_pages = ceil($total_records / $per_page);
    
    $offset = ($current_page - 1) * $per_page;
    $query .= " ORDER BY medication_name ASC LIMIT ? OFFSET ?";
    $params[] = $per_page;
    $params[] = $offset;
    
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $inventory = $stmt->fetchAll();
    
} catch (PDOException $e) {
    error_log("Error fetching inventory: " . $e->getMessage());
    $inventory = [];
}

// Get statistics
$stats = [
    'total' => 0,
    'low_stock' => 0,
    'expiring_soon' => 0,
    'categories' => 0
];

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM pharmacy_inventory WHERE status = 'Active'");
    $stats['total'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM pharmacy_inventory WHERE status = 'Active' AND quantity <= reorder_level");
    $stats['low_stock'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM pharmacy_inventory 
        WHERE status = 'Active' AND expiry_date IS NOT NULL 
        AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY)
    ");
    $stats['expiring_soon'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(DISTINCT category) as total FROM pharmacy_inventory WHERE status = 'Active'");
    $stats['categories'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Inventory - Pharmacist</title>
    
    <link rel="icon" type="image/x-icon" href="../favicon.ico">
    <link rel="shortcut icon" href="../favicon.ico">
    
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@500;700;800&family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500&display=swap" rel="stylesheet">
    
    <style>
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

        body {
            font-family: var(--font-body);
            background: var(--surface);
            color: var(--ink);
            min-height: 100vh;
        }

        .dashboard-container { max-width: 1400px; margin: 0 auto; padding: 20px; }
        .header {
            background: var(--navy-900);
            color: #eaf2f1;
            padding: 20px 30px;
            border-radius: var(--radius-lg);
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            box-shadow: var(--shadow-card);
        }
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
        .btn-sm { padding: 6px 14px; font-size: 12px; }
        .btn-xs { padding: 4px 10px; font-size: 11px; }

        .btn-primary { background: var(--accent-dark); color: #fff; }
        .btn-primary:hover { background: var(--accent); }
        .btn-secondary { background: #5c6770; color: #fff; }
        .btn-secondary:hover { background: #4a545c; }
        .btn-success { background: var(--good); color: #fff; }
        .btn-success:hover { background: #218838; }
        .btn-danger { background: var(--error); color: #fff; }
        .btn-danger:hover { background: #c82333; }
        .btn-warning { background: var(--warning); color: #fff; }
        .btn-warning:hover { background: #d39e00; }
        .btn-info { background: #17a2b8; color: #fff; }
        .btn-info:hover { background: #138496; }

        .logout-btn {
            background: #e2625f;
            color: white;
            padding: 8px 20px;
            border-radius: var(--radius-sm);
            border: none;
            font-weight: 600;
            font-size: 14px;
            cursor: pointer;
            transition: background 0.2s;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .logout-btn:hover { background: #c9534f; }

        .card {
            background: var(--card);
            border-radius: var(--radius-lg);
            padding: 24px 30px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            margin-bottom: 24px;
        }
        .card-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 2px solid var(--line-soft);
            flex-wrap: wrap;
            gap: 12px;
        }
        .card-header .left { display: flex; align-items: center; gap: 12px; }
        .card-header .left i { font-size: 24px; color: var(--accent); }
        .card-header h2 { font-family: var(--font-display); font-weight: 700; color: var(--navy-900); font-size: 20px; }
        .card-header .subtitle { color: var(--ink-soft); font-size: 13px; }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 16px;
            margin-bottom: 24px;
        }
        .stat-card {
            background: var(--card);
            padding: 14px 18px;
            border-radius: var(--radius-md);
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            border-left: 4px solid var(--accent);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(0,0,0,0.1); }
        .stat-card .stat-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 2px; }
        .stat-card .stat-header i { font-size: 18px; color: var(--accent); opacity: 0.6; }
        .stat-card h3 { color: var(--ink-soft); font-size: 11px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .stat-card .number { font-family: var(--font-display); font-size: 24px; font-weight: 800; color: var(--navy-900); }

        .filters-section {
            display: flex;
            gap: 12px;
            margin-bottom: 20px;
            flex-wrap: wrap;
            align-items: center;
        }
        .filter-group { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .filter-group label { font-size: 12px; font-weight: 600; color: var(--ink-soft); white-space: nowrap; }
        .filter-group select {
            padding: 8px 12px;
            font-size: 13px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            background: var(--card);
            color: var(--ink);
            min-width: 120px;
        }
        .filter-group select:focus { border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-soft); outline: none; }
        .search-wrapper {
            flex: 1;
            position: relative;
            min-width: 200px;
        }
        .search-wrapper i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--ink-faint);
        }
        .search-wrapper input {
            width: 100%;
            padding: 8px 12px 8px 36px;
            font-size: 13px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            background: var(--card);
            color: var(--ink);
        }
        .search-wrapper input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-soft); outline: none; }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px 24px;
        }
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
        .form-group input.error, .form-group select.error { border-color: var(--error); }
        .form-group .field-error {
            color: var(--error);
            font-size: 12px;
            margin-top: 4px;
            display: none;
            align-items: center;
            gap: 5px;
        }
        .form-group .field-error.visible { display: flex; }
        .form-actions { grid-column: 1 / -1; display: flex; gap: 10px; padding-top: 16px; border-top: 1px solid var(--line-soft); }

        .table-wrapper { overflow-x: auto; }
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        table th {
            text-align: left;
            padding: 8px 12px;
            background: var(--surface);
            color: var(--ink-soft);
            font-weight: 600;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid var(--line);
        }
        table td { padding: 8px 12px; border-bottom: 1px solid var(--line-soft); color: var(--ink); vertical-align: middle; }
        table tr:hover td { background: var(--surface); }

        .code-badge { font-family: var(--font-mono); background: var(--surface); padding: 2px 8px; border-radius: 4px; font-size: 11px; }
        .status-badge {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .status-badge.active { background: #d4edda; color: var(--good); }
        .status-badge.inactive { background: #f8d7da; color: var(--error); }
        .status-badge.discontinued { background: #e2e3e5; color: #383d41; }
        .stock-badge {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 11px;
            font-weight: 600;
        }
        .stock-badge.high { background: #d4edda; color: var(--good); }
        .stock-badge.medium { background: #fff3cd; color: #856404; }
        .stock-badge.low { background: #f8d7da; color: var(--error); }

        .actions { display: flex; gap: 6px; flex-wrap: wrap; }
        .empty-state { text-align: center; padding: 40px 20px; color: var(--ink-faint); }
        .empty-state i { font-size: 48px; margin-bottom: 12px; display: block; }
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 20px;
            flex-wrap: wrap;
        }
        .pagination .page-btn {
            padding: 6px 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            background: var(--card);
            color: var(--ink);
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
        }
        .pagination .page-btn:hover { border-color: var(--accent); background: var(--accent-soft); }
        .pagination .page-btn.active { border-color: var(--accent-dark); background: var(--accent-dark); color: #fff; }
        .pagination .page-btn.disabled { opacity: 0.5; cursor: not-allowed; }
        .pagination .page-info { font-size: 13px; color: var(--ink-soft); }

        .highlight-edit { animation: highlightPulse 2s ease; }
        @keyframes highlightPulse {
            0% { border-left-color: var(--accent); border-left-width: 4px; }
            50% { border-left-color: var(--accent); border-left-width: 8px; }
            100% { border-left-color: var(--accent); border-left-width: 4px; }
        }

        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            z-index: 10001;
            justify-content: center;
            align-items: center;
            animation: fadeIn 0.3s ease;
            padding: 20px;
        }
        .modal-overlay.active { display: flex !important; }
        .modal-box {
            background: var(--card);
            border-radius: var(--radius-lg);
            padding: 32px;
            max-width: 700px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 24px 80px rgba(0, 0, 0, 0.3);
        }
        .modal-box .modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 20px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--line-soft);
        }
        .modal-box .modal-header h3 { font-family: var(--font-display); font-weight: 700; font-size: 20px; color: var(--navy-900); }
        .modal-box .modal-header .close-modal {
            background: none;
            border: none;
            font-size: 28px;
            color: var(--ink-faint);
            cursor: pointer;
            transition: color 0.2s;
            padding: 0 8px;
        }
        .modal-box .modal-header .close-modal:hover { color: var(--ink); }

        .toast-container {
            position: fixed;
            top: 20px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 9999;
            width: 100%;
            max-width: 500px;
            padding: 0 20px;
            pointer-events: none;
        }
        .toast {
            background: var(--card);
            border-radius: var(--radius-md);
            padding: 16px 20px;
            margin-bottom: 10px;
            box-shadow: 0 8px 32px rgba(0,0,0,0.15);
            display: flex;
            align-items: center;
            gap: 14px;
            transform: translateY(-20px);
            opacity: 0;
            transition: transform 0.4s cubic-bezier(0.34,1.56,0.64,1), opacity 0.3s ease;
            pointer-events: auto;
            border-left: 5px solid var(--good);
            position: relative;
        }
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
        .toast-progress {
            position: absolute;
            bottom: 0;
            left: 0;
            height: 3px;
            background: var(--good);
            border-radius: 0 0 var(--radius-md) var(--radius-md);
            transition: width 3s linear;
            width: 100%;
        }
        .toast.error .toast-progress { background: var(--error); }
        .toast.warning .toast-progress { background: var(--warning); }

        .dialog-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
            backdrop-filter: blur(4px);
            z-index: 10000;
            justify-content: center;
            align-items: center;
            animation: fadeIn 0.3s ease;
        }
        .dialog-overlay.active { display: flex !important; }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .dialog-box {
            background: var(--card);
            border-radius: var(--radius-lg);
            padding: 32px;
            max-width: 440px;
            width: 90%;
            box-shadow: 0 24px 80px rgba(0,0,0,0.3);
        }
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
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .filters-section { flex-direction: column; align-items: stretch; }
            .filter-group { flex-wrap: wrap; }
            .search-wrapper { min-width: 100%; }
            .form-grid { grid-template-columns: 1fr; }
            .dialog-buttons { flex-direction: column; }
            .modal-box { padding: 20px; margin: 10px; }
        }
        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
            .stats-grid { grid-template-columns: 1fr; }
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
        <!-- Header -->
        <div class="header">
            <div class="header-left">
                <i class="fas fa-hospital brand-icon"></i>
                <h1>Carepoint <span>Pharmacist</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-prescription"></i>
                    <?php echo htmlspecialchars($pharmacist_name); ?> · <?php echo htmlspecialchars($pharmacist_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- Page Title -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-boxes"></i>
                    <div>
                        <h2>Inventory Management</h2>
                        <p class="subtitle">Manage pharmacy inventory and stock levels</p>
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" onclick="document.getElementById('itemForm').scrollIntoView({behavior:'smooth'})">
                    <i class="fas fa-plus"></i> Add Medication
                </button>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-boxes"></i> Total Items</h3>
                    <i class="fas fa-boxes" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo $stats['total']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--error);">
                <div class="stat-header">
                    <h3><i class="fas fa-exclamation-triangle"></i> Low Stock</h3>
                    <i class="fas fa-exclamation-triangle" style="color: var(--error);"></i>
                </div>
                <div class="number"><?php echo $stats['low_stock']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--warning);">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> Expiring Soon</h3>
                    <i class="fas fa-calendar-alt" style="color: var(--warning);"></i>
                </div>
                <div class="number"><?php echo $stats['expiring_soon']; ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-tags"></i> Categories</h3>
                    <i class="fas fa-tags" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo $stats['categories']; ?></div>
            </div>
        </div>

        <!-- Filters -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-filter"></i>
                    <div>
                        <h2>Filter Inventory</h2>
                        <p class="subtitle">Search and filter medications</p>
                    </div>
                </div>
                <a href="inventory.php" class="btn btn-secondary btn-sm">
                    <i class="fas fa-undo"></i> Reset Filters
                </a>
            </div>
            <form method="GET" action="inventory.php" id="filterForm">
                <div class="filters-section">
                    <div class="search-wrapper">
                        <i class="fas fa-search"></i>
                        <input type="text" name="search" id="searchInput" 
                               placeholder="Search by name, generic, manufacturer..." 
                               value="<?php echo htmlspecialchars($search_query); ?>">
                    </div>
                    <div class="filter-group">
                        <label for="category"><i class="fas fa-tag"></i> Category</label>
                        <select name="category" id="category">
                            <option value="">All Categories</option>
                            <?php foreach ($categories as $key => $value): ?>
                            <option value="<?php echo $key; ?>" <?php echo $filter_category === $key ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($value); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="filter-group">
                        <label for="status"><i class="fas fa-circle"></i> Status</label>
                        <select name="status" id="status">
                            <option value="">All Status</option>
                            <option value="Active" <?php echo $filter_status === 'Active' ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo $filter_status === 'Inactive' ? 'selected' : ''; ?>>Inactive</option>
                            <option value="Discontinued" <?php echo $filter_status === 'Discontinued' ? 'selected' : ''; ?>>Discontinued</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Apply</button>
                </div>
            </form>
        </div>

        <!-- Add/Edit Item Form -->
        <div class="card <?php echo $edit_item ? 'highlight-edit' : ''; ?>" id="itemForm">
            <div class="card-header">
                <div class="left">
                    <i class="fas <?php echo $edit_item ? 'fa-edit' : 'fa-plus-circle'; ?>"></i>
                    <div>
                        <h2><?php echo $edit_item ? 'Edit Medication' : 'Add New Medication'; ?></h2>
                        <p class="subtitle"><?php echo $edit_item ? 'Update medication details' : 'Add a new medication to inventory'; ?></p>
                    </div>
                </div>
                <?php if ($edit_item): ?>
                <a href="inventory.php" class="btn btn-secondary"><i class="fas fa-times"></i> Cancel Edit</a>
                <?php endif; ?>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="<?php echo $edit_item ? 'update' : 'add'; ?>">
                <?php if ($edit_item): ?>
                <input type="hidden" name="id" value="<?php echo $edit_item['id']; ?>">
                <?php endif; ?>
                <div class="form-grid">
                    <div class="form-group">
                        <label for="medication_name">Medication Name <span class="required">*</span></label>
                        <input type="text" id="medication_name" name="medication_name" 
                               placeholder="e.g., Paracetamol" 
                               value="<?php echo htmlspecialchars($edit_item['medication_name'] ?? ''); ?>" required>
                        <div class="field-error" id="medication_name_error"><i class="fas fa-exclamation-circle"></i><span></span></div>
                    </div>
                    <div class="form-group">
                        <label for="generic_name">Generic Name</label>
                        <input type="text" id="generic_name" name="generic_name" 
                               placeholder="e.g., Acetaminophen" 
                               value="<?php echo htmlspecialchars($edit_item['generic_name'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="category">Category</label>
                        <select id="category" name="category">
                            <option value="">Select Category</option>
                            <?php foreach ($categories as $key => $value): ?>
                            <option value="<?php echo $key; ?>" <?php echo ($edit_item && $edit_item['category'] === $key) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($value); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="manufacturer">Manufacturer</label>
                        <input type="text" id="manufacturer" name="manufacturer" 
                               placeholder="Manufacturer name" 
                               value="<?php echo htmlspecialchars($edit_item['manufacturer'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="batch_number">Batch Number</label>
                        <input type="text" id="batch_number" name="batch_number" 
                               placeholder="Batch/Lot number" 
                               value="<?php echo htmlspecialchars($edit_item['batch_number'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="location">Storage Location</label>
                        <input type="text" id="location" name="location" 
                               placeholder="e.g., Shelf A-1" 
                               value="<?php echo htmlspecialchars($edit_item['location'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="quantity">Quantity <span class="required">*</span></label>
                        <input type="number" id="quantity" name="quantity" 
                               placeholder="0" min="0" 
                               value="<?php echo htmlspecialchars($edit_item['quantity'] ?? 0); ?>" required>
                        <div class="field-error" id="quantity_error"><i class="fas fa-exclamation-circle"></i><span></span></div>
                    </div>
                    <div class="form-group">
                        <label for="reorder_level">Reorder Level</label>
                        <input type="number" id="reorder_level" name="reorder_level" 
                               placeholder="10" min="0" 
                               value="<?php echo htmlspecialchars($edit_item['reorder_level'] ?? 10); ?>">
                    </div>
                    <div class="form-group">
                        <label for="unit_price">Unit Price ($)</label>
                        <input type="number" step="0.01" id="unit_price" name="unit_price" 
                               placeholder="0.00" min="0" 
                               value="<?php echo htmlspecialchars($edit_item['unit_price'] ?? 0); ?>">
                    </div>
                    <div class="form-group">
                        <label for="selling_price">Selling Price ($)</label>
                        <input type="number" step="0.01" id="selling_price" name="selling_price" 
                               placeholder="0.00" min="0" 
                               value="<?php echo htmlspecialchars($edit_item['selling_price'] ?? 0); ?>">
                    </div>
                    <div class="form-group">
                        <label for="expiry_date">Expiry Date</label>
                        <input type="date" id="expiry_date" name="expiry_date" 
                               value="<?php echo htmlspecialchars($edit_item['expiry_date'] ?? ''); ?>">
                    </div>
                    <div class="form-group">
                        <label for="status">Status</label>
                        <select id="status" name="status">
                            <option value="Active" <?php echo ($edit_item && $edit_item['status'] === 'Active') ? 'selected' : ''; ?>>Active</option>
                            <option value="Inactive" <?php echo ($edit_item && $edit_item['status'] === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                            <option value="Discontinued" <?php echo ($edit_item && $edit_item['status'] === 'Discontinued') ? 'selected' : ''; ?>>Discontinued</option>
                        </select>
                    </div>
                    <?php if (isset($errors['general'])): ?>
                    <div class="form-group full-width">
                        <div class="field-error visible" style="color: var(--error); background: var(--error-bg); padding: 10px 14px; border-radius: var(--radius-sm); display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span><?php echo htmlspecialchars($errors['general']); ?></span>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas <?php echo $edit_item ? 'fa-save' : 'fa-plus'; ?>"></i>
                            <?php echo $edit_item ? 'Update Medication' : 'Add Medication'; ?>
                        </button>
                        <?php if ($edit_item): ?>
                        <a href="inventory.php" class="btn btn-secondary"><i class="fas fa-times"></i> Cancel</a>
                        <?php endif; ?>
                    </div>
                </div>
            </form>
        </div>

        <!-- Inventory Table -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-list"></i>
                    <div>
                        <h2>Inventory List</h2>
                        <p class="subtitle">Showing <?php echo count($inventory); ?> of <?php echo number_format($total_records); ?> items</p>
                    </div>
                </div>
            </div>
            <div class="table-wrapper">
                <?php if (count($inventory) > 0): ?>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Medication</th>
                            <th>Category</th>
                            <th>Qty</th>
                            <th>Price</th>
                            <th>Expiry</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($inventory as $item): 
                            $stock_level = 'high';
                            if ($item['quantity'] <= $item['reorder_level']) $stock_level = 'low';
                            elseif ($item['quantity'] <= $item['reorder_level'] * 2) $stock_level = 'medium';
                            $is_expiring = $item['expiry_date'] && strtotime($item['expiry_date']) <= strtotime('+30 days');
                        ?>
                        <tr>
                            <td><span class="code-badge"><?php echo htmlspecialchars($item['inventory_id']); ?></span></td>
                            <td>
                                <strong><?php echo htmlspecialchars($item['medication_name']); ?></strong>
                                <?php if ($item['generic_name']): ?>
                                <br><small style="color: var(--ink-faint);"><?php echo htmlspecialchars($item['generic_name']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($item['category'] ?? '-'); ?></td>
                            <td>
                                <span class="stock-badge <?php echo $stock_level; ?>">
                                    <?php echo $item['quantity']; ?>
                                </span>
                            </td>
                            <td>$<?php echo number_format($item['selling_price'] ?? 0, 2); ?></td>
                            <td>
                                <?php if ($item['expiry_date']): ?>
                                <span style="color: <?php echo $is_expiring ? 'var(--error)' : 'var(--ink)'; ?>;">
                                    <?php echo formatDate($item['expiry_date']); ?>
                                    <?php if ($is_expiring): ?>
                                    <i class="fas fa-exclamation-triangle" style="color: var(--error);"></i>
                                    <?php endif; ?>
                                </span>
                                <?php else: ?>
                                -
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="status-badge <?php echo strtolower($item['status']); ?>">
                                    <?php echo htmlspecialchars($item['status']); ?>
                                </span>
                            </td>
                            <td>
                                <div class="actions">
                                    <button onclick="openStockModal(<?php echo $item['id']; ?>, '<?php echo addslashes($item['medication_name']); ?>', <?php echo $item['quantity']; ?>)" 
                                            class="btn btn-info btn-xs" title="Update Stock">
                                        <i class="fas fa-box"></i>
                                    </button>
                                    <a href="inventory.php?edit=<?php echo $item['id']; ?>" class="btn btn-warning btn-xs" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <button onclick="confirmDelete(<?php echo $item['id']; ?>, '<?php echo addslashes($item['medication_name']); ?>')" 
                                            class="btn btn-danger btn-xs" title="Delete">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-boxes"></i>
                    <p>No medications found matching your criteria.</p>
                    <p style="font-size: 13px; margin-top: 8px;">
                        <a href="inventory.php" style="color: var(--accent);">Clear filters</a> or 
                        <a href="#" onclick="document.getElementById('itemForm').scrollIntoView({behavior:'smooth'}); return false;" 
                           style="color: var(--accent);">add a new medication</a>
                    </p>
                </div>
                <?php endif; ?>
            </div>
            <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <?php if ($current_page > 1): ?>
                <a href="?page=<?php echo $current_page - 1; ?>&search=<?php echo urlencode($search_query); ?>&category=<?php echo urlencode($filter_category); ?>&status=<?php echo urlencode($filter_status); ?>" class="page-btn">
                    <i class="fas fa-chevron-left"></i> Previous
                </a>
                <?php else: ?>
                <span class="page-btn disabled"><i class="fas fa-chevron-left"></i> Previous</span>
                <?php endif; ?>
                <span class="page-info">Page <?php echo $current_page; ?> of <?php echo $total_pages; ?></span>
                <?php if ($current_page < $total_pages): ?>
                <a href="?page=<?php echo $current_page + 1; ?>&search=<?php echo urlencode($search_query); ?>&category=<?php echo urlencode($filter_category); ?>&status=<?php echo urlencode($filter_status); ?>" class="page-btn">
                    Next <i class="fas fa-chevron-right"></i>
                </a>
                <?php else: ?>
                <span class="page-btn disabled">Next <i class="fas fa-chevron-right"></i></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Stock Update Modal -->
    <div class="modal-overlay" id="stockModal">
        <div class="modal-box" style="max-width: 500px;">
            <div class="modal-header">
                <h3><i class="fas fa-box"></i> Update Stock</h3>
                <button class="close-modal" onclick="closeStockModal()">&times;</button>
            </div>
            <form method="POST">
                <input type="hidden" name="action" value="update_stock">
                <input type="hidden" name="id" id="stock_item_id">
                <div class="form-grid" style="grid-template-columns: 1fr;">
                    <div class="form-group">
                        <label>Medication</label>
                        <p id="stock_item_name" style="font-weight: 700; padding: 8px 0;"></p>
                    </div>
                    <div class="form-group">
                        <label>Current Quantity</label>
                        <p id="stock_current_qty" style="font-weight: 700; padding: 8px 0;"></p>
                    </div>
                    <div class="form-group">
                        <label for="stock_operation">Operation</label>
                        <select id="stock_operation" name="operation">
                            <option value="set">Set to exact quantity</option>
                            <option value="add">Add quantity</option>
                            <option value="subtract">Subtract quantity</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="stock_quantity">Quantity <span class="required">*</span></label>
                        <input type="number" id="stock_quantity" name="quantity" min="0" required>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Update Stock</button>
                        <button type="button" class="btn btn-secondary" onclick="closeStockModal()"><i class="fas fa-times"></i> Cancel</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // Toast functions
        function showToast(title, message, type = 'error', duration = 4000) {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = `toast ${type}`;
            let icon = '❌';
            if (type === 'success') icon = '✅';
            if (type === 'warning') icon = '⚠️';
            toast.innerHTML = `
                <div class="toast-icon">${icon}</div>
                <div class="toast-content">
                    <div class="toast-title">${title}</div>
                    <div class="toast-message">${message}</div>
                </div>
                <button class="toast-close">×</button>
                <div class="toast-progress"></div>
            `;
            container.appendChild(toast);
            requestAnimationFrame(() => toast.classList.add('show'));
            const progress = toast.querySelector('.toast-progress');
            progress.style.transition = `width ${duration}ms linear`;
            progress.style.width = '0%';
            let timeoutId = setTimeout(() => dismissToast(toast), duration);
            toast.querySelector('.toast-close').addEventListener('click', () => {
                clearTimeout(timeoutId);
                dismissToast(toast);
            });
            return toast;
        }

        function dismissToast(toast) {
            if (toast.classList.contains('hide')) return;
            toast.classList.remove('show');
            toast.classList.add('hide');
            setTimeout(() => { if (toast.parentNode) toast.parentNode.removeChild(toast); }, 400);
        }

        function showDialog(title, message, type = 'warning', confirmText = 'Confirm', cancelText = 'Cancel') {
            return new Promise((resolve) => {
                const overlay = document.getElementById('dialogOverlay');
                const icon = document.getElementById('dialogIcon');
                const titleEl = document.getElementById('dialogTitle');
                const messageEl = document.getElementById('dialogMessage');
                const confirmBtn = document.getElementById('dialogConfirm');
                const cancelBtn = document.getElementById('dialogCancel');
                icon.className = 'dialog-icon ' + type;
                const icons = { warning: '⚠️', success: '✅', error: '❌', info: 'ℹ️' };
                icon.textContent = icons[type] || 'ℹ️';
                titleEl.textContent = title;
                messageEl.innerHTML = message;
                confirmBtn.textContent = confirmText;
                cancelBtn.textContent = cancelText;
                confirmBtn.className = 'dialog-btn ' + (type === 'danger' ? 'danger' : 'primary');
                overlay.classList.add('active');
                const cleanup = () => {
                    overlay.classList.remove('active');
                    confirmBtn.onclick = null;
                    cancelBtn.onclick = null;
                    overlay.onclick = null;
                };
                confirmBtn.onclick = () => { cleanup(); resolve(true); };
                cancelBtn.onclick = () => { cleanup(); resolve(false); };
                overlay.onclick = (e) => { if (e.target === overlay) { cleanup(); resolve(false); } };
            });
        }

        // Logout
        document.getElementById('logoutBtn').addEventListener('click', function(e) {
            e.preventDefault();
            const overlay = document.getElementById('dialogOverlay');
            if (overlay.classList.contains('active')) { overlay.classList.remove('active'); }
            showDialog('Confirm Logout', 'Are you sure you want to logout?', 'warning', 'Logout', 'Cancel').then((confirmed) => {
                if (confirmed) { window.location.href = '../logout.php'; }
            });
        });

        // Stock Modal
        function openStockModal(id, name, quantity) {
            document.getElementById('stock_item_id').value = id;
            document.getElementById('stock_item_name').textContent = name;
            document.getElementById('stock_current_qty').textContent = quantity;
            document.getElementById('stock_quantity').value = '';
            document.getElementById('stockModal').classList.add('active');
        }

        function closeStockModal() {
            document.getElementById('stockModal').classList.remove('active');
        }

        document.getElementById('stockModal').addEventListener('click', function(e) {
            if (e.target === this) { closeStockModal(); }
        });

        // Delete confirmation
        function confirmDelete(id, name) {
            showDialog('Delete Medication', `Are you sure you want to delete "<strong>${name}</strong>"? This cannot be undone.`, 'danger', 'Delete', 'Cancel')
                .then((confirmed) => {
                    if (confirmed) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.innerHTML = `
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="${id}">
                        `;
                        document.body.appendChild(form);
                        form.submit();
                    }
                });
        }

        // Auto-submit filters
        document.getElementById('category').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });
        document.getElementById('status').addEventListener('change', function() {
            document.getElementById('filterForm').submit();
        });

        // Search debounce
        let searchTimeout;
        document.getElementById('searchInput').addEventListener('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                document.getElementById('filterForm').submit();
            }, 500);
        });

        // Form validation
        function showFieldError(fieldId, message) {
            const errorEl = document.getElementById(fieldId + '_error');
            const inputEl = document.getElementById(fieldId);
            if (errorEl) { errorEl.querySelector('span').textContent = message; errorEl.classList.add('visible'); }
            if (inputEl) { inputEl.classList.add('error'); }
        }
        function clearFieldError(fieldId) {
            const errorEl = document.getElementById(fieldId + '_error');
            const inputEl = document.getElementById(fieldId);
            if (errorEl) { errorEl.classList.remove('visible'); }
            if (inputEl) { inputEl.classList.remove('error'); }
        }

        document.getElementById('medication_name').addEventListener('blur', function() {
            if (!this.value.trim()) { showFieldError('medication_name', 'Medication name is required'); }
            else { clearFieldError('medication_name'); }
        });
        document.getElementById('medication_name').addEventListener('input', function() {
            if (this.value.trim()) { clearFieldError('medication_name'); }
        });

        document.getElementById('quantity').addEventListener('blur', function() {
            if (parseInt(this.value) < 0) { showFieldError('quantity', 'Quantity cannot be negative'); }
            else { clearFieldError('quantity'); }
        });

        // Success toasts
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Success', '<?php echo addslashes($success_message); ?>', 'success');
            <?php if ($edit_item): ?>
            setTimeout(() => { window.location.href = 'inventory.php'; }, 1500);
            <?php endif; ?>
        });
        <?php endif; ?>

        <?php if (!empty($errors) && isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Error', '<?php echo addslashes($errors['general']); ?>', 'error');
        });
        <?php endif; ?>

        <?php if (!empty($errors) && !isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            <?php foreach ($errors as $field => $message): ?>
            showFieldError('<?php echo $field; ?>', '<?php echo addslashes($message); ?>');
            <?php endforeach; ?>
            showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
        });
        <?php endif; ?>

        <?php if ($edit_item): ?>
        window.addEventListener('DOMContentLoaded', function() {
            const form = document.getElementById('itemForm');
            if (form) {
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                form.classList.add('highlight-edit');
            }
        });
        <?php endif; ?>
    </script>
</body>
</html>