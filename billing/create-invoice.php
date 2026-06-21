<?php
// billing/create-invoice.php - Create Invoice with full functionality

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: ../index.html");
    exit;
}

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'billing') {
    header("Location: ../dashboard.php");
    exit;
}

$billing_name = $_SESSION['full_name'] ?? 'Billing Officer';
$billing_id = $_SESSION['user_identifier'] ?? 'BIL-000';
$billing_user_id = $_SESSION['user_id'] ?? 0;

require_once __DIR__ . '/../config.php';

$pdo = getDBConnection();

// Initialize variables
$errors = [];
$success = false;
$success_message = '';
$patients = [];
$invoice_items = [];
$form_data = [
    'invoice_id' => '',
    'patient_id' => '',
    'patient_name' => '',
    'patient_phone' => '',
    'invoice_date' => date('Y-m-d'),
    'due_date' => date('Y-m-d', strtotime('+30 days')),
    'subtotal' => 0,
    'tax' => 0,
    'discount' => 0,
    'total_amount' => 0,
    'tax_rate' => 0,
    'notes' => ''
];

// Get all patients for dropdown
try {
    $stmt = $pdo->query("SELECT id, patient_id, full_name, phone FROM patients ORDER BY full_name ASC");
    $patients = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log("Error fetching patients: " . $e->getMessage());
}

// Get default tax rate from settings
$tax_rate = 0;
try {
    $stmt = $pdo->query("SELECT tax_rate FROM billing_settings WHERE id = 1");
    $settings = $stmt->fetch();
    if ($settings) {
        $tax_rate = $settings['tax_rate'];
    }
} catch (PDOException $e) {
    error_log("Error fetching tax rate: " . $e->getMessage());
}
$form_data['tax_rate'] = $tax_rate;

// Get the next invoice ID
function getNextInvoiceId($pdo) {
    try {
        $stmt = $pdo->query("SELECT invoice_id FROM invoices ORDER BY invoice_id DESC LIMIT 1");
        $last = $stmt->fetch();
        
        if ($last) {
            $num = intval(substr($last['invoice_id'], 4)) + 1;
        } else {
            $num = 1;
        }
        
        return 'INV-' . str_pad($num, 6, '0', STR_PAD_LEFT);
    } catch (PDOException $e) {
        error_log("Failed to generate invoice ID: " . $e->getMessage());
        return 'INV-' . str_pad(rand(1, 999999), 6, '0', STR_PAD_LEFT);
    }
}

$form_data['invoice_id'] = getNextInvoiceId($pdo);

// Handle AJAX request for patient data
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_patient' && isset($_GET['patient_id'])) {
    $patient_id = intval($_GET['patient_id']);
    header('Content-Type: application/json');
    
    try {
        $stmt = $pdo->prepare("SELECT id, patient_id, full_name, phone FROM patients WHERE id = ?");
        $stmt->execute([$patient_id]);
        $patient = $stmt->fetch();
        
        if ($patient) {
            // Get outstanding balance for this patient
            $stmt = $pdo->prepare("
                SELECT SUM(total_amount - paid_amount) as outstanding 
                FROM invoices 
                WHERE patient_id = ? AND status != 'Paid'
            ");
            $stmt->execute([$patient_id]);
            $balance = $stmt->fetch();
            
            echo json_encode([
                'success' => true,
                'patient' => [
                    'id' => $patient['id'],
                    'patient_id' => $patient['patient_id'],
                    'full_name' => $patient['full_name'],
                    'phone' => $patient['phone']
                ],
                'outstanding' => $balance['outstanding'] ?? 0
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Patient not found']);
        }
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error']);
    }
    exit;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'create_invoice') {
        // Get form data
        $patient_id = intval($_POST['patient_id'] ?? 0);
        $patient_name = trim($_POST['patient_name'] ?? '');
        $patient_phone = trim($_POST['patient_phone'] ?? '');
        $invoice_date = trim($_POST['invoice_date'] ?? '');
        $due_date = trim($_POST['due_date'] ?? '');
        $subtotal = floatval($_POST['subtotal'] ?? 0);
        $tax = floatval($_POST['tax'] ?? 0);
        $discount = floatval($_POST['discount'] ?? 0);
        $total_amount = floatval($_POST['total_amount'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');
        
        // Get items
        $item_descriptions = $_POST['item_description'] ?? [];
        $item_quantities = $_POST['item_quantity'] ?? [];
        $item_prices = $_POST['item_price'] ?? [];
        $item_totals = $_POST['item_total'] ?? [];
        
        // =============================================
        // VALIDATION
        // =============================================
        
        if ($patient_id <= 0) {
            $errors['patient_id'] = 'Please select a patient';
        }
        
        if (empty($patient_name)) {
            $errors['patient_name'] = 'Patient name is required';
        }
        
        if (empty($invoice_date)) {
            $errors['invoice_date'] = 'Invoice date is required';
        }
        
        if (empty($due_date)) {
            $errors['due_date'] = 'Due date is required';
        } elseif (strtotime($due_date) < strtotime($invoice_date)) {
            $errors['due_date'] = 'Due date cannot be before invoice date';
        }
        
        if ($subtotal <= 0) {
            $errors['items'] = 'Please add at least one invoice item';
        }
        
        // Check if at least one item is added
        $has_item = false;
        foreach ($item_descriptions as $desc) {
            if (!empty(trim($desc))) {
                $has_item = true;
                break;
            }
        }
        
        if (!$has_item) {
            $errors['items'] = 'Please add at least one invoice item';
        }
        
        if (empty($errors)) {
            try {
                // Start transaction
                $pdo->beginTransaction();
                
                // Insert invoice
                $invoice_id = $form_data['invoice_id'];
                $stmt = $pdo->prepare("
                    INSERT INTO invoices (
                        invoice_id, patient_id, patient_name, patient_phone,
                        invoice_date, due_date, subtotal, tax, discount,
                        total_amount, paid_amount, status, notes, created_by
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                
                $stmt->execute([
                    $invoice_id,
                    $patient_id,
                    $patient_name,
                    $patient_phone,
                    $invoice_date,
                    $due_date,
                    $subtotal,
                    $tax,
                    $discount,
                    $total_amount,
                    0,
                    'Unpaid',
                    $notes,
                    $billing_user_id
                ]);
                
                $invoice_db_id = $pdo->lastInsertId();
                
                // Insert invoice items
                $stmt = $pdo->prepare("
                    INSERT INTO invoice_items (
                        invoice_id, item_description, quantity, unit_price, total_price
                    ) VALUES (?, ?, ?, ?, ?)
                ");
                
                foreach ($item_descriptions as $index => $description) {
                    $description = trim($description);
                    if (!empty($description)) {
                        $quantity = intval($item_quantities[$index] ?? 1);
                        $unit_price = floatval($item_prices[$index] ?? 0);
                        $total_price = floatval($item_totals[$index] ?? ($quantity * $unit_price));
                        
                        $stmt->execute([
                            $invoice_db_id,
                            $description,
                            $quantity,
                            $unit_price,
                            $total_price
                        ]);
                    }
                }
                
                $pdo->commit();
                $success = true;
                $success_message = "Invoice <strong>$invoice_id</strong> created successfully!";
                
                // Generate new ID for next invoice
                $form_data['invoice_id'] = getNextInvoiceId($pdo);
                // Clear form data
                $form_data['patient_id'] = '';
                $form_data['patient_name'] = '';
                $form_data['patient_phone'] = '';
                $form_data['invoice_date'] = date('Y-m-d');
                $form_data['due_date'] = date('Y-m-d', strtotime('+30 days'));
                $form_data['subtotal'] = 0;
                $form_data['tax'] = 0;
                $form_data['discount'] = 0;
                $form_data['total_amount'] = 0;
                $form_data['notes'] = '';
                $invoice_items = [];
                
            } catch (PDOException $e) {
                $pdo->rollBack();
                error_log("Error creating invoice: " . $e->getMessage());
                $errors['general'] = 'Failed to create invoice. Please try again.';
            }
        } else {
            // Keep form data for display
            $form_data['patient_id'] = $patient_id;
            $form_data['patient_name'] = $patient_name;
            $form_data['patient_phone'] = $patient_phone;
            $form_data['invoice_date'] = $invoice_date;
            $form_data['due_date'] = $due_date;
            $form_data['subtotal'] = $subtotal;
            $form_data['tax'] = $tax;
            $form_data['discount'] = $discount;
            $form_data['total_amount'] = $total_amount;
            $form_data['notes'] = $notes;
            
            // Store items
            $invoice_items = [];
            foreach ($item_descriptions as $index => $description) {
                if (!empty(trim($description))) {
                    $invoice_items[] = [
                        'description' => trim($description),
                        'quantity' => intval($item_quantities[$index] ?? 1),
                        'unit_price' => floatval($item_prices[$index] ?? 0),
                        'total' => floatval($item_totals[$index] ?? 0)
                    ];
                }
            }
        }
    }
}

// Get statistics
$stats = [
    'total_patients' => 0,
    'today_invoices' => 0,
    'monthly_invoices' => 0
];

try {
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM patients");
    $stats['total_patients'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE DATE(created_at) = CURDATE()");
    $stats['today_invoices'] = $stmt->fetch()['total'];
    
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM invoices WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())");
    $stats['monthly_invoices'] = $stmt->fetch()['total'];
    
} catch (PDOException $e) {
    error_log("Error fetching stats: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Create Invoice - Billing</title>
    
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

        .dashboard-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 20px;
        }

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

        .header-left {
            display: flex;
            align-items: center;
            gap: 16px;
        }

        .header-left .brand-icon {
            font-size: 28px;
            color: #0e7c7b;
        }

        .header-left h1 {
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 800;
        }

        .header-left h1 span { color: #8fb9b6; font-weight: 500; }

        .header-right {
            display: flex;
            align-items: center;
            gap: 20px;
            flex-wrap: wrap;
        }

        .header-right .user-info {
            font-size: 14px;
            opacity: 0.8;
            display: flex;
            align-items: center;
            gap: 8px;
        }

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

        .card-header .left {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .card-header .left i {
            font-size: 24px;
            color: var(--accent);
        }

        .card-header h2 {
            font-family: var(--font-display);
            font-weight: 700;
            color: var(--navy-900);
            font-size: 20px;
        }

        .card-header .subtitle {
            color: var(--ink-soft);
            font-size: 13px;
        }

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

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 24px rgba(0,0,0,0.1);
        }

        .stat-card .stat-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 2px;
        }

        .stat-card .stat-header i {
            font-size: 18px;
            color: var(--accent);
            opacity: 0.6;
        }

        .stat-card h3 {
            color: var(--ink-soft);
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .stat-card .number {
            font-family: var(--font-display);
            font-size: 24px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 16px 24px;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group.full-width { grid-column: 1 / -1; }

        .form-group label {
            font-size: 13px;
            font-weight: 600;
            color: var(--ink);
            margin-bottom: 5px;
        }

        .form-group label .required { color: var(--error); margin-left: 4px; }
        .form-group label .hint { font-weight: 400; color: var(--ink-faint); font-size: 11px; }

        .form-group input,
        .form-group select,
        .form-group textarea {
            padding: 9px 12px;
            font-size: 14px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }

        .form-group input.error,
        .form-group select.error {
            border-color: var(--error);
        }

        .form-group input.error:focus,
        .form-group select.error:focus {
            box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.2);
        }

        .form-group .field-error {
            color: var(--error);
            font-size: 12px;
            margin-top: 4px;
            display: none;
            align-items: center;
            gap: 5px;
        }

        .form-group .field-error.visible { display: flex; }

        .form-group .field-hint {
            font-size: 11px;
            color: var(--ink-faint);
            margin-top: 4px;
        }

        .form-actions {
            grid-column: 1 / -1;
            display: flex;
            gap: 12px;
            padding-top: 20px;
            border-top: 1px solid var(--line-soft);
        }

        .btn .spinner {
            display: none;
            width: 18px;
            height: 18px;
            border: 2px solid rgba(255,255,255,0.3);
            border-top: 2px solid #fff;
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
        }

        .btn.loading .spinner { display: block; }
        .btn.loading .btn-text { display: none; }

        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }

        /* Invoice Items */
        .invoice-item {
            display: grid;
            grid-template-columns: 3fr 1fr 1.5fr 1.5fr 0.5fr;
            gap: 8px;
            align-items: center;
            padding: 10px;
            background: var(--surface);
            border-radius: var(--radius-sm);
            margin-bottom: 8px;
        }

        .invoice-item .remove-btn {
            background: none;
            border: none;
            color: var(--error);
            cursor: pointer;
            font-size: 18px;
            padding: 4px;
            transition: color 0.2s;
        }

        .invoice-item .remove-btn:hover {
            color: #c82333;
        }

        .invoice-item input,
        .invoice-item select {
            padding: 6px 8px;
            font-size: 13px;
            border: 1.5px solid var(--line);
            border-radius: var(--radius-sm);
            font-family: var(--font-body);
            transition: border-color 0.2s, box-shadow 0.2s;
            width: 100%;
        }

        .invoice-item input:focus,
        .invoice-item select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px var(--accent-soft);
            outline: none;
        }

        .add-item-btn {
            grid-column: 1 / -1;
            padding: 8px;
            background: var(--accent-soft);
            border: 2px dashed var(--accent);
            border-radius: var(--radius-sm);
            color: var(--accent-dark);
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 13px;
        }

        .add-item-btn:hover {
            background: var(--accent);
            color: white;
        }

        .totals-section {
            grid-column: 1 / -1;
            display: flex;
            justify-content: flex-end;
            gap: 30px;
            padding-top: 16px;
            border-top: 2px solid var(--line);
            margin-top: 8px;
        }

        .totals-section .total-item {
            text-align: right;
        }

        .totals-section .total-item .label {
            font-size: 12px;
            color: var(--ink-soft);
            font-weight: 600;
            text-transform: uppercase;
        }

        .totals-section .total-item .value {
            font-family: var(--font-display);
            font-size: 20px;
            font-weight: 800;
            color: var(--navy-900);
        }

        .totals-section .total-item .value.total-amount {
            color: var(--accent-dark);
            font-size: 24px;
        }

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
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.15);
            display: flex;
            align-items: center;
            gap: 14px;
            transform: translateY(-20px);
            opacity: 0;
            transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1), opacity 0.3s ease;
            pointer-events: auto;
            border-left: 5px solid var(--good);
            position: relative;
        }

        .toast.show { transform: translateY(0); opacity: 1; }
        .toast.hide { transform: translateY(-20px); opacity: 0; }
        .toast.error { border-left-color: var(--error); }
        .toast.success { border-left-color: var(--good); }
        .toast.warning { border-left-color: var(--warning); }

        .toast-icon {
            flex-shrink: 0;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
        }

        .toast.error .toast-icon { background: #f8d7da; color: var(--error); }
        .toast.success .toast-icon { background: #d4edda; color: var(--good); }
        .toast.warning .toast-icon { background: #fff3cd; color: #856404; }

        .toast-content { flex: 1; }
        .toast-title { font-weight: 700; font-size: 14px; color: var(--ink); margin-bottom: 2px; }
        .toast-message { font-size: 13px; color: var(--ink-soft); }

        .toast-close {
            background: none;
            border: none;
            color: var(--ink-faint);
            cursor: pointer;
            padding: 4px;
            font-size: 18px;
            line-height: 1;
            transition: color 0.2s;
        }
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
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            z-index: 10000;
            justify-content: center;
            align-items: center;
            animation: fadeIn 0.3s ease;
        }

        .dialog-overlay.active { display: flex !important; }

        @keyframes fadeIn {
            from { opacity: 0; transform: scale(0.95); }
            to { opacity: 1; transform: scale(1); }
        }

        .dialog-box {
            background: var(--card);
            border-radius: var(--radius-lg);
            padding: 32px;
            max-width: 440px;
            width: 90%;
            box-shadow: 0 24px 80px rgba(0, 0, 0, 0.3);
        }

        .dialog-icon {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 16px;
            font-size: 28px;
        }

        .dialog-icon.warning { background: #fff3cd; color: #856404; }
        .dialog-icon.success { background: #d4edda; color: var(--good); }
        .dialog-icon.error { background: #f8d7da; color: var(--error); }
        .dialog-icon.info { background: #d1ecf1; color: #0c5460; }

        .dialog-title {
            font-family: var(--font-display);
            font-weight: 700;
            font-size: 20px;
            text-align: center;
            margin-bottom: 8px;
            color: var(--ink);
        }

        .dialog-message {
            text-align: center;
            color: var(--ink-soft);
            font-size: 14px;
            line-height: 1.6;
            margin-bottom: 20px;
        }

        .dialog-buttons {
            display: flex;
            gap: 12px;
        }

        .dialog-btn {
            flex: 1;
            padding: 11px;
            border: none;
            border-radius: var(--radius-sm);
            font-size: 14px;
            font-weight: 600;
            cursor: pointer;
            transition: background .15s, transform .1s;
        }

        .dialog-btn:hover { transform: translateY(-1px); }
        .dialog-btn.primary { background: var(--accent-dark); color: #fff; }
        .dialog-btn.primary:hover { background: var(--accent); }
        .dialog-btn.danger { background: var(--error); color: #fff; }
        .dialog-btn.danger:hover { background: #c82333; }
        .dialog-btn.secondary { background: var(--line); color: var(--ink); }
        .dialog-btn.secondary:hover { background: var(--line-soft); }

        /* Outstanding balance badge */
        .outstanding-badge {
            display: inline-block;
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 600;
        }

        .outstanding-badge.has-balance {
            background: #fff3cd;
            color: #856404;
        }

        .outstanding-badge.no-balance {
            background: #d4edda;
            color: #155724;
        }

        @media (max-width: 768px) {
            .header { flex-direction: column; align-items: flex-start; }
            .header-right { width: 100%; justify-content: space-between; flex-wrap: wrap; }
            .form-grid { grid-template-columns: 1fr; }
            .card { padding: 20px; }
            .form-actions { flex-direction: column; }
            .btn { justify-content: center; }
            .dialog-buttons { flex-direction: column; }
            .invoice-item {
                grid-template-columns: 1fr 1fr;
                gap: 6px;
            }
            .invoice-item .remove-btn {
                grid-column: 1 / -1;
                text-align: right;
            }
            .add-item-btn { grid-column: 1; }
            .totals-section {
                flex-direction: column;
                gap: 12px;
                align-items: flex-end;
            }
        }

        @media (max-width: 480px) {
            .dashboard-container { padding: 10px; }
            .header { padding: 16px 20px; }
            .card { padding: 16px; }
            .stats-grid { grid-template-columns: 1fr; }
            .invoice-item { grid-template-columns: 1fr; }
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
                <h1>Carepoint <span>Billing</span></h1>
            </div>
            <div class="header-right">
                <span class="user-info">
                    <i class="fas fa-calculator"></i>
                    <?php echo htmlspecialchars($billing_name); ?> · <?php echo htmlspecialchars($billing_id); ?>
                </span>
                <a href="dashboard.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <a href="invoices.php" class="btn btn-secondary">
                    <i class="fas fa-file-invoice"></i> View Invoices
                </a>
                <button class="logout-btn" id="logoutBtn">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </button>
            </div>
        </div>

        <!-- Stats -->
        <div class="stats-grid">
            <div class="stat-card" style="border-left-color: #2a5c9a;">
                <div class="stat-header">
                    <h3><i class="fas fa-users"></i> Patients</h3>
                    <i class="fas fa-users" style="color: #2a5c9a;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['total_patients']); ?></div>
            </div>
            <div class="stat-card" style="border-left-color: var(--accent);">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-day"></i> Today</h3>
                    <i class="fas fa-calendar-day" style="color: var(--accent);"></i>
                </div>
                <div class="number"><?php echo number_format($stats['today_invoices']); ?></div>
            </div>
            <div class="stat-card" style="border-left-color: #7c4fa3;">
                <div class="stat-header">
                    <h3><i class="fas fa-calendar-alt"></i> This Month</h3>
                    <i class="fas fa-calendar-alt" style="color: #7c4fa3;"></i>
                </div>
                <div class="number"><?php echo number_format($stats['monthly_invoices']); ?></div>
            </div>
        </div>

        <!-- Create Invoice Form -->
        <div class="card">
            <div class="card-header">
                <div class="left">
                    <i class="fas fa-file-invoice"></i>
                    <div>
                        <h2>Create Invoice</h2>
                        <p class="subtitle">Generate a new invoice for a patient</p>
                    </div>
                </div>
                <span class="code-badge" style="font-size: 14px; padding: 6px 14px;">
                    <?php echo htmlspecialchars($form_data['invoice_id']); ?>
                </span>
            </div>

            <?php if ($success && isset($success_message)): ?>
            <div style="background: #d4edda; padding: 16px; border-radius: var(--radius-sm); margin-bottom: 20px; border-left: 4px solid var(--good);">
                <p style="color: var(--good); font-weight: 600;">
                    <i class="fas fa-check-circle"></i> <?php echo $success_message; ?>
                </p>
                <p style="font-size: 13px; color: var(--ink-soft); margin-top: 4px;">
                    <a href="invoices.php" style="color: var(--accent);">View all invoices</a> or 
                    <a href="create-invoice.php" style="color: var(--accent);">create another invoice</a>
                </p>
            </div>
            <?php endif; ?>

            <?php if (isset($errors['general'])): ?>
            <div style="background: #f8d7da; padding: 16px; border-radius: var(--radius-sm); margin-bottom: 20px; border-left: 4px solid var(--error);">
                <p style="color: var(--error); font-weight: 600;">
                    <i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($errors['general']); ?>
                </p>
            </div>
            <?php endif; ?>

            <form method="POST" id="invoiceForm" novalidate>
                <input type="hidden" name="action" value="create_invoice">
                <input type="hidden" name="subtotal" id="subtotal_input" value="0">
                <input type="hidden" name="tax" id="tax_input" value="0">
                <input type="hidden" name="discount" id="discount_input" value="0">
                <input type="hidden" name="total_amount" id="total_amount_input" value="0">

                <div class="form-grid">
                    <!-- Invoice ID (display only) -->
                    <div class="form-group">
                        <label for="invoice_id_display">Invoice ID</label>
                        <input type="text" id="invoice_id_display" 
                               value="<?php echo htmlspecialchars($form_data['invoice_id']); ?>" 
                               disabled style="background: var(--surface); font-weight: 600;">
                    </div>

                    <!-- Patient Selection -->
                    <div class="form-group">
                        <label for="patient_id">Select Patient <span class="required">*</span></label>
                        <select id="patient_id" name="patient_id">
                            <option value="">Search for patient...</option>
                            <?php foreach ($patients as $patient): ?>
                            <option value="<?php echo $patient['id']; ?>" 
                                    <?php echo $form_data['patient_id'] == $patient['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($patient['patient_id'] . ' - ' . $patient['full_name']); ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="field-error" id="patient_id_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <?php if (count($patients) === 0): ?>
                        <div class="field-hint" style="color: var(--warning);">
                            <i class="fas fa-exclamation-triangle"></i> 
                            No patients found. <a href="../reception/register-patient.php" style="color: var(--accent);">Register a patient</a> first.
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Patient Name (auto-filled) -->
                    <div class="form-group">
                        <label for="patient_name">Patient Name <span class="required">*</span></label>
                        <input type="text" id="patient_name" name="patient_name" 
                               placeholder="Patient name" 
                               value="<?php echo htmlspecialchars($form_data['patient_name']); ?>" 
                               required>
                        <div class="field-error" id="patient_name_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Patient Phone (auto-filled) -->
                    <div class="form-group">
                        <label for="patient_phone">Phone Number</label>
                        <input type="tel" id="patient_phone" name="patient_phone" 
                               placeholder="Patient phone" 
                               value="<?php echo htmlspecialchars($form_data['patient_phone']); ?>">
                    </div>

                    <!-- Outstanding Balance (display) -->
                    <div class="form-group">
                        <label>Outstanding Balance</label>
                        <div id="outstanding_balance_display">
                            <span class="outstanding-badge no-balance">
                                <i class="fas fa-check-circle"></i> No outstanding balance
                            </span>
                        </div>
                    </div>

                    <!-- Invoice Date -->
                    <div class="form-group">
                        <label for="invoice_date">Invoice Date <span class="required">*</span></label>
                        <input type="date" id="invoice_date" name="invoice_date" 
                               value="<?php echo htmlspecialchars($form_data['invoice_date']); ?>" 
                               required>
                        <div class="field-error" id="invoice_date_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Due Date -->
                    <div class="form-group">
                        <label for="due_date">Due Date <span class="required">*</span></label>
                        <input type="date" id="due_date" name="due_date" 
                               value="<?php echo htmlspecialchars($form_data['due_date']); ?>" 
                               required>
                        <div class="field-error" id="due_date_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                        <div class="field-hint">Payment is expected by this date</div>
                    </div>

                    <!-- Tax Rate -->
                    <div class="form-group">
                        <label for="tax_rate">Tax Rate (%)</label>
                        <input type="number" step="0.01" id="tax_rate" name="tax_rate" 
                               value="<?php echo htmlspecialchars($form_data['tax_rate']); ?>" 
                               min="0" max="100">
                        <div class="field-hint">Default tax rate from settings</div>
                    </div>

                    <!-- Discount -->
                    <div class="form-group">
                        <label for="discount_amount">Discount ($)</label>
                        <input type="number" step="0.01" id="discount_amount" name="discount_amount" 
                               value="<?php echo htmlspecialchars($form_data['discount']); ?>" 
                               min="0">
                    </div>

                    <!-- Invoice Items -->
                    <div class="form-group full-width">
                        <label>Invoice Items <span class="required">*</span></label>
                        <div id="itemsContainer">
                            <?php 
                            $items = !empty($invoice_items) ? $invoice_items : [['description' => '', 'quantity' => 1, 'unit_price' => 0, 'total' => 0]];
                            foreach ($items as $index => $item): 
                            ?>
                            <div class="invoice-item" data-index="<?php echo $index; ?>">
                                <input type="text" name="item_description[]" 
                                       placeholder="Item description *" 
                                       value="<?php echo htmlspecialchars($item['description'] ?? ''); ?>">
                                <input type="number" name="item_quantity[]" 
                                       placeholder="Qty" min="1" 
                                       value="<?php echo htmlspecialchars($item['quantity'] ?? 1); ?>">
                                <input type="number" step="0.01" name="item_price[]" 
                                       placeholder="Price" min="0" 
                                       value="<?php echo htmlspecialchars($item['unit_price'] ?? 0); ?>">
                                <input type="number" step="0.01" name="item_total[]" 
                                       placeholder="Total" readonly 
                                       value="<?php echo htmlspecialchars($item['total'] ?? 0); ?>">
                                <button type="button" class="remove-btn" onclick="removeItem(this)" 
                                        <?php echo $index === 0 ? 'style="visibility:hidden;"' : ''; ?>>
                                    <i class="fas fa-times"></i>
                                </button>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="button" class="add-item-btn" onclick="addItem()">
                            <i class="fas fa-plus"></i> Add Item
                        </button>
                        <div class="field-error" id="items_error">
                            <i class="fas fa-exclamation-circle"></i>
                            <span></span>
                        </div>
                    </div>

                    <!-- Totals -->
                    <div class="form-group full-width">
                        <div class="totals-section">
                            <div class="total-item">
                                <div class="label">Subtotal</div>
                                <div class="value" id="display_subtotal">$0.00</div>
                            </div>
                            <div class="total-item">
                                <div class="label">Tax</div>
                                <div class="value" id="display_tax">$0.00</div>
                            </div>
                            <div class="total-item">
                                <div class="label">Discount</div>
                                <div class="value" id="display_discount">$0.00</div>
                            </div>
                            <div class="total-item">
                                <div class="label">Total Amount</div>
                                <div class="value total-amount" id="display_total">$0.00</div>
                            </div>
                        </div>
                    </div>

                    <!-- Notes -->
                    <div class="form-group full-width">
                        <label for="notes">Notes</label>
                        <textarea id="notes" name="notes" rows="2" 
                                  placeholder="Additional notes about this invoice"><?php echo htmlspecialchars($form_data['notes']); ?></textarea>
                    </div>

                    <?php if (isset($errors['items'])): ?>
                    <div class="form-group full-width">
                        <div class="field-error visible" style="color: var(--error); background: var(--error-bg); padding: 10px 14px; border-radius: var(--radius-sm); display: flex; align-items: center; gap: 10px;">
                            <i class="fas fa-exclamation-triangle"></i>
                            <span><?php echo htmlspecialchars($errors['items']); ?></span>
                        </div>
                    </div>
                    <?php endif; ?>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary" id="submitBtn">
                            <span class="btn-text"><i class="fas fa-file-invoice"></i> Create Invoice</span>
                            <span class="spinner"></span>
                        </button>
                        <button type="reset" class="btn btn-secondary" id="resetBtn">
                            <i class="fas fa-undo"></i> Reset Form
                        </button>
                        <a href="dashboard.php" class="btn btn-secondary" style="text-decoration: none;">
                            <i class="fas fa-times"></i> Cancel
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <script>
        // ============================================
        // TOAST NOTIFICATIONS
        // ============================================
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
                <button class="toast-close" aria-label="Close notification">×</button>
                <div class="toast-progress"></div>
            `;

            container.appendChild(toast);

            requestAnimationFrame(() => {
                toast.classList.add('show');
            });

            const progress = toast.querySelector('.toast-progress');
            progress.style.transition = `width ${duration}ms linear`;
            progress.style.width = '0%';

            let timeoutId = setTimeout(() => {
                dismissToast(toast);
            }, duration);

            const closeBtn = toast.querySelector('.toast-close');
            closeBtn.addEventListener('click', () => {
                clearTimeout(timeoutId);
                dismissToast(toast);
            });

            return toast;
        }

        function dismissToast(toast) {
            if (toast.classList.contains('hide')) return;
            toast.classList.remove('show');
            toast.classList.add('hide');
            setTimeout(() => {
                if (toast.parentNode) {
                    toast.parentNode.removeChild(toast);
                }
            }, 400);
        }

        // ============================================
        // DIALOG FUNCTIONS
        // ============================================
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

        // ============================================
        // LOGOUT
        // ============================================
        document.getElementById('logoutBtn').addEventListener('click', function(e) {
            e.preventDefault();
            const overlay = document.getElementById('dialogOverlay');
            if (overlay.classList.contains('active')) {
                overlay.classList.remove('active');
            }
            showDialog(
                'Confirm Logout',
                'Are you sure you want to logout? You will be redirected to the login page.',
                'warning',
                'Logout',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    window.location.href = '../logout.php';
                }
            });
        });

        // ============================================
        // PATIENT SELECT - AUTO FILL
        // ============================================
        document.getElementById('patient_id').addEventListener('change', function() {
            const patientId = this.value;
            const nameInput = document.getElementById('patient_name');
            const phoneInput = document.getElementById('patient_phone');
            const outstandingDisplay = document.getElementById('outstanding_balance_display');

            if (!patientId) {
                nameInput.value = '';
                phoneInput.value = '';
                outstandingDisplay.innerHTML = `
                    <span class="outstanding-badge no-balance">
                        <i class="fas fa-check-circle"></i> No outstanding balance
                    </span>
                `;
                return;
            }

            // Show loading
            outstandingDisplay.innerHTML = '<span style="color: var(--ink-soft);"><i class="fas fa-spinner fa-spin"></i> Loading...</span>';

            fetch(`create-invoice.php?ajax=get_patient&patient_id=${patientId}`)
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        nameInput.value = data.patient.full_name;
                        phoneInput.value = data.patient.phone || '';
                        
                        const outstanding = data.outstanding || 0;
                        if (outstanding > 0) {
                            outstandingDisplay.innerHTML = `
                                <span class="outstanding-badge has-balance">
                                    <i class="fas fa-exclamation-triangle"></i> 
                                    $${outstanding.toFixed(2)} outstanding
                                </span>
                            `;
                        } else {
                            outstandingDisplay.innerHTML = `
                                <span class="outstanding-badge no-balance">
                                    <i class="fas fa-check-circle"></i> No outstanding balance
                                </span>
                            `;
                        }
                    } else {
                        outstandingDisplay.innerHTML = `
                            <span class="outstanding-badge has-balance" style="background: #f8d7da; color: var(--error);">
                                <i class="fas fa-exclamation-circle"></i> Error loading patient
                            </span>
                        `;
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    outstandingDisplay.innerHTML = `
                        <span class="outstanding-badge has-balance" style="background: #f8d7da; color: var(--error);">
                            <i class="fas fa-exclamation-circle"></i> Error loading patient
                        </span>
                    `;
                });
        });

        // ============================================
        // INVOICE ITEMS MANAGEMENT
        // ============================================
        let itemCount = <?php echo !empty($invoice_items) ? count($invoice_items) : 1; ?>;

        function addItem() {
            const container = document.getElementById('itemsContainer');
            const items = container.querySelectorAll('.invoice-item');
            
            // If there are hidden remove buttons (first item), show them
            const firstItem = items[0];
            if (firstItem) {
                const removeBtn = firstItem.querySelector('.remove-btn');
                if (removeBtn && removeBtn.style.visibility === 'hidden') {
                    removeBtn.style.visibility = 'visible';
                }
            }
            
            const newItem = document.createElement('div');
            newItem.className = 'invoice-item';
            newItem.dataset.index = itemCount;
            newItem.innerHTML = `
                <input type="text" name="item_description[]" placeholder="Item description *">
                <input type="number" name="item_quantity[]" placeholder="Qty" min="1" value="1">
                <input type="number" step="0.01" name="item_price[]" placeholder="Price" min="0" value="0">
                <input type="number" step="0.01" name="item_total[]" placeholder="Total" readonly>
                <button type="button" class="remove-btn" onclick="removeItem(this)">
                    <i class="fas fa-times"></i>
                </button>
            `;
            container.appendChild(newItem);
            itemCount++;
            
            // Attach calculation events
            attachItemEvents(newItem);
            calculateTotals();
            
            // Clear error
            const errorEl = document.getElementById('items_error');
            if (errorEl) {
                errorEl.classList.remove('visible');
            }
        }

        function removeItem(button) {
            const item = button.closest('.invoice-item');
            const container = document.getElementById('itemsContainer');
            const items = container.querySelectorAll('.invoice-item');
            
            if (items.length <= 1) {
                showToast('Cannot Remove', 'At least one item is required.', 'warning');
                return;
            }
            
            showDialog(
                'Remove Item',
                'Are you sure you want to remove this item?',
                'warning',
                'Remove',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    item.remove();
                    
                    // If only one item left, hide its remove button
                    const remaining = container.querySelectorAll('.invoice-item');
                    if (remaining.length === 1) {
                        const removeBtn = remaining[0].querySelector('.remove-btn');
                        if (removeBtn) {
                            removeBtn.style.visibility = 'hidden';
                        }
                    }
                    
                    calculateTotals();
                    
                    // Clear error
                    const errorEl = document.getElementById('items_error');
                    if (errorEl) {
                        errorEl.classList.remove('visible');
                    }
                }
            });
        }

        function attachItemEvents(container) {
            const qtyInput = container.querySelector('input[name*="quantity"]');
            const priceInput = container.querySelector('input[name*="price"]');
            const totalInput = container.querySelector('input[name*="total"]');

            function calculateItemTotal() {
                const qty = parseFloat(qtyInput.value) || 0;
                const price = parseFloat(priceInput.value) || 0;
                totalInput.value = (qty * price).toFixed(2);
                calculateTotals();
            }

            qtyInput.addEventListener('input', calculateItemTotal);
            priceInput.addEventListener('input', calculateItemTotal);
        }

        function calculateTotals() {
            const items = document.querySelectorAll('.invoice-item');
            let subtotal = 0;

            items.forEach(item => {
                const totalInput = item.querySelector('input[name*="total"]');
                if (totalInput) {
                    subtotal += parseFloat(totalInput.value) || 0;
                }
            });

            const taxRate = parseFloat(document.getElementById('tax_rate').value) || 0;
            const discount = parseFloat(document.getElementById('discount_amount').value) || 0;

            const tax = subtotal * (taxRate / 100);
            const total = subtotal + tax - discount;

            // Update displays
            document.getElementById('display_subtotal').textContent = '$' + subtotal.toFixed(2);
            document.getElementById('display_tax').textContent = '$' + tax.toFixed(2);
            document.getElementById('display_discount').textContent = '$' + discount.toFixed(2);
            document.getElementById('display_total').textContent = '$' + Math.max(0, total).toFixed(2);

            // Update hidden inputs
            document.getElementById('subtotal_input').value = subtotal.toFixed(2);
            document.getElementById('tax_input').value = tax.toFixed(2);
            document.getElementById('discount_input').value = discount.toFixed(2);
            document.getElementById('total_amount_input').value = Math.max(0, total).toFixed(2);
        }

        // Attach events to existing items
        document.querySelectorAll('.invoice-item').forEach(item => {
            attachItemEvents(item);
        });

        // Tax rate and discount changes
        document.getElementById('tax_rate').addEventListener('input', calculateTotals);
        document.getElementById('discount_amount').addEventListener('input', calculateTotals);

        // Initial calculation
        calculateTotals();

        // ============================================
        // FORM VALIDATION
        // ============================================
        function showFieldError(fieldId, message) {
            const errorEl = document.getElementById(fieldId + '_error');
            const inputEl = document.getElementById(fieldId);
            if (errorEl) {
                errorEl.querySelector('span').textContent = message;
                errorEl.classList.add('visible');
            }
            if (inputEl) {
                inputEl.classList.add('error');
            }
        }

        function clearFieldError(fieldId) {
            const errorEl = document.getElementById(fieldId + '_error');
            const inputEl = document.getElementById(fieldId);
            if (errorEl) {
                errorEl.classList.remove('visible');
            }
            if (inputEl) {
                inputEl.classList.remove('error');
            }
        }

        // Real-time validation
        document.getElementById('patient_id').addEventListener('change', function() {
            if (this.value) {
                clearFieldError('patient_id');
            }
        });

        document.getElementById('patient_name').addEventListener('blur', function() {
            if (!this.value.trim()) {
                showFieldError('patient_name', 'Patient name is required');
            } else {
                clearFieldError('patient_name');
            }
        });

        document.getElementById('patient_name').addEventListener('input', function() {
            if (this.value.trim()) {
                clearFieldError('patient_name');
            }
        });

        document.getElementById('invoice_date').addEventListener('change', function() {
            if (!this.value) {
                showFieldError('invoice_date', 'Invoice date is required');
            } else {
                clearFieldError('invoice_date');
            }
        });

        document.getElementById('due_date').addEventListener('change', function() {
            if (!this.value) {
                showFieldError('due_date', 'Due date is required');
            } else {
                const invoiceDate = document.getElementById('invoice_date').value;
                if (invoiceDate && this.value < invoiceDate) {
                    showFieldError('due_date', 'Due date cannot be before invoice date');
                } else {
                    clearFieldError('due_date');
                }
            }
        });

        // Form submission
        document.getElementById('invoiceForm').addEventListener('submit', function(e) {
            let isValid = true;
            
            const patientId = document.getElementById('patient_id').value;
            const patientName = document.getElementById('patient_name').value.trim();
            const invoiceDate = document.getElementById('invoice_date').value;
            const dueDate = document.getElementById('due_date').value;
            
            // Check items
            const items = document.querySelectorAll('.invoice-item');
            let hasItem = false;
            items.forEach(item => {
                const desc = item.querySelector('input[name*="description"]');
                if (desc && desc.value.trim()) {
                    hasItem = true;
                }
            });
            
            if (!patientId) {
                showFieldError('patient_id', 'Please select a patient');
                isValid = false;
            }
            
            if (!patientName) {
                showFieldError('patient_name', 'Patient name is required');
                isValid = false;
            }
            
            if (!invoiceDate) {
                showFieldError('invoice_date', 'Invoice date is required');
                isValid = false;
            }
            
            if (!dueDate) {
                showFieldError('due_date', 'Due date is required');
                isValid = false;
            } else if (invoiceDate && dueDate < invoiceDate) {
                showFieldError('due_date', 'Due date cannot be before invoice date');
                isValid = false;
            }
            
            if (!hasItem) {
                const errorEl = document.getElementById('items_error');
                if (errorEl) {
                    errorEl.querySelector('span').textContent = 'Please add at least one invoice item';
                    errorEl.classList.add('visible');
                }
                isValid = false;
            }
            
            if (!isValid) {
                e.preventDefault();
                showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
                
                const firstError = document.querySelector('.field-error.visible');
                if (firstError) {
                    firstError.closest('.form-group').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            } else {
                const submitBtn = document.getElementById('submitBtn');
                submitBtn.disabled = true;
                submitBtn.classList.add('loading');
            }
        });

        // ============================================
        // RESET FORM
        // ============================================
        document.getElementById('resetBtn').addEventListener('click', function(e) {
            e.preventDefault();
            
            showDialog(
                'Reset Form',
                'Are you sure you want to reset the form? All entered data will be cleared.',
                'warning',
                'Reset',
                'Cancel'
            ).then((confirmed) => {
                if (confirmed) {
                    window.location.reload();
                }
            });
        });

        // ============================================
        // SHOW SUCCESS/ERROR TOASTS FROM PHP
        // ============================================
        <?php if ($success && isset($success_message)): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Invoice Created Successfully! 🎉', '<?php echo addslashes($success_message); ?>', 'success', 5000);
            document.getElementById('submitBtn').disabled = false;
            document.getElementById('submitBtn').classList.remove('loading');
        });
        <?php endif; ?>

        <?php if (!empty($errors) && !isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            <?php foreach ($errors as $field => $message): ?>
            showFieldError('<?php echo $field; ?>', '<?php echo addslashes($message); ?>');
            <?php endforeach; ?>
            showToast('Validation Error', 'Please fix the highlighted fields.', 'warning');
            document.getElementById('submitBtn').disabled = false;
            document.getElementById('submitBtn').classList.remove('loading');
            
            const firstError = document.querySelector('.field-error.visible');
            if (firstError) {
                setTimeout(() => {
                    firstError.closest('.form-group').scrollIntoView({ behavior: 'smooth', block: 'center' });
                }, 300);
            }
        });
        <?php endif; ?>

        <?php if (isset($errors['general'])): ?>
        window.addEventListener('DOMContentLoaded', function() {
            showToast('Error', '<?php echo addslashes($errors['general']); ?>', 'error');
            document.getElementById('submitBtn').disabled = false;
            document.getElementById('submitBtn').classList.remove('loading');
        });
        <?php endif; ?>
    </script>
</body>
</html>