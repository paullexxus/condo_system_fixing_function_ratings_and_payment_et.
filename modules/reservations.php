<?php
// Admin Reservation Management Module
// SECURITY FIX: Proper role checking and session validation

// Include session first to validate user
include_once dirname(__FILE__) . '/../includes/session.php';
include_once dirname(__FILE__) . '/../includes/functions.php';
include_once dirname(__FILE__) . '/../config/db.php';

// CRITICAL: Check that only admins can access this page
checkRole(['admin']);

// Get user info from session
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

$db_connected = true;
$error_message = '';

// Get filter parameters
$branch_filter = $_GET['branch'] ?? '';
$status_filter = $_GET['status'] ?? '';
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';
$search_term = $_GET['search'] ?? '';

// Try to get real data if database is connected
$reservations = [];
$total_count = 0;
$stats = [
    'pending' => 0,
    'approved' => 0,
    'confirmed' => 0,
    'checked_in' => 0,
    'checked_out' => 0,
    'completed' => 0,
    'cancelled' => 0,
];

// Get branches for filter (Admin only)
$branches = [];
if ($db_connected && $user_role === 'admin') {
    try {
        $branches_query = "SELECT branch_id, branch_name FROM branches ORDER BY branch_name";
        $branches = get_multiple_results($branches_query);
    } catch (Exception $e) {
        $branches_error = $e->getMessage();
    }
}

if ($db_connected) {
    try {
        // Build query with filters
        $query = "SELECT 
            r.reservation_id,
            r.check_in_date,
            r.check_out_date,
            r.total_amount,
            r.payment_status,
            r.status as reservation_status,
            r.created_at,
            r.user_id,
            r.unit_id,
            r.branch_id,
            r.special_requests,
            r.host_notes,
            r.admin_notes,
            r.cancellation_reason,
            r.approved_by,
            r.approved_at,
            u.unit_name,
            b.branch_name,
            usr.full_name as renter_name,
            host.full_name as host_name
        FROM reservations r
        LEFT JOIN units u ON r.unit_id = u.unit_id
        LEFT JOIN branches b ON r.branch_id = b.branch_id
        LEFT JOIN users usr ON r.user_id = usr.user_id
        LEFT JOIN users host ON u.host_id = host.user_id
        WHERE 1=1";
        
        $params = [];
        
        // Apply filters
        if ($user_role === 'host') {
            // Host can only see their own units' reservations
            $query .= " AND u.host_id = ?";
            $params[] = $user_id;
        }
        
        if (!empty($branch_filter)) {
            $query .= " AND r.branch_id = ?";
            $params[] = $branch_filter;
        }
        
        if (!empty($status_filter)) {
            $query .= " AND r.status = ?";
            $params[] = $status_filter;
        }
        
        if (!empty($date_from)) {
            $query .= " AND r.check_in_date >= ?";
            $params[] = $date_from;
        }
        
        if (!empty($date_to)) {
            $query .= " AND r.check_out_date <= ?";
            $params[] = $date_to;
        }
        
        if (!empty($search_term)) {
            $query .= " AND (r.reservation_id LIKE ? OR usr.full_name LIKE ? OR u.unit_name LIKE ?)";
            $search_like = "%$search_term%";
            $params[] = $search_like;
            $params[] = $search_like;
            $params[] = $search_like;
        }
        
        $query .= " ORDER BY r.created_at DESC LIMIT 50";
        
        $reservations = get_multiple_results($query, $params);

        // Get total count
        $count_query = "SELECT COUNT(*) as total FROM reservations r 
                       LEFT JOIN units u ON r.unit_id = u.unit_id WHERE 1=1";
        $count_params = [];
        
        if ($user_role === 'host') {
            $count_query .= " AND u.host_id = ?";
            $count_params[] = $user_id;
        }
        
        $count_result = get_single_result($count_query, $count_params);
        $total_count = $count_result['total'] ?? 0;

        // Get status counts
        $stats_query = "SELECT status, COUNT(*) as count FROM reservations r 
                       LEFT JOIN units u ON r.unit_id = u.unit_id WHERE 1=1";
        $stats_params = [];
        
        if ($user_role === 'host') {
            $stats_query .= " AND u.host_id = ?";
            $stats_params[] = $user_id;
        }
        
        $stats_query .= " GROUP BY status";
        $status_counts = get_multiple_results($stats_query, $stats_params);

        foreach ($status_counts as $row) {
            // DB uses underscores (checked_in); UI historically used hyphens
            $status_key = strtolower(str_replace('-', '_', (string)$row['status']));
            $stats[$status_key] = (int)$row['count'];
        }

    } catch (Exception $e) {
        $db_error = $e->getMessage();
    }
}

// Get analytics data for admin
$analytics = [];
if ($db_connected && $user_role === 'admin') {
    try {
        // Monthly reservations
        $monthly_query = "SELECT 
            DATE_FORMAT(created_at, '%Y-%m') as month,
            COUNT(*) as count
        FROM reservations 
        WHERE created_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY month 
        ORDER BY month DESC 
        LIMIT 6";
        $analytics['monthly'] = get_multiple_results($monthly_query);
        
        // Top branches
        $branches_query = "SELECT 
            b.branch_name,
            COUNT(*) as reservation_count
        FROM reservations r
        JOIN branches b ON r.branch_id = b.branch_id
        WHERE r.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY b.branch_id, b.branch_name
        ORDER BY reservation_count DESC 
        LIMIT 5";
        $analytics['top_branches'] = get_multiple_results($branches_query);
        
    } catch (Exception $e) {
        $analytics_error = $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reservation Management - <?php echo ucfirst($user_role); ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
<link href="https://cdn.datatables.net/1.13.5/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css" rel="stylesheet">
<link href="../assets/css/modules/reservations.css" rel="stylesheet">
<style>
    /* Professional Export Snapshot container */
    #exportSnapshot { 
        position: absolute;
        left: -9999px;
        top: 0;
        width: 1100px; /* Force a wide layout for better PDF/Print results */
        background: white;
        z-index: -1;
    }
    @media print {
        body.exporting-active #exportSnapshot { 
            position: static !important;
            display: block !important; 
            left: auto !important;
        }
        body.exporting-active .sidebar, 
        body.exporting-active .content,
        body.exporting-active .modal,
        body.exporting-active .modal-backdrop { display: none !important; }
    }
</style>
</head>
<body>
    <?php
    $flashOk = isset($_SESSION['flash_success']) ? trim((string)$_SESSION['flash_success']) : '';
    if ($flashOk !== ''):
        unset($_SESSION['flash_success']);
    ?>
        <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm mx-3 mt-3" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?php echo htmlspecialchars($flashOk); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
    <?php
    $flashErr = isset($_SESSION['flash_error']) ? trim((string)$_SESSION['flash_error']) : '';
    if ($flashErr !== ''):
        unset($_SESSION['flash_error']);
    ?>
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mx-3 mt-3" role="alert">
            <i class="fas fa-exclamation-circle me-2"></i>
            <?php echo htmlspecialchars($flashErr); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
<!-- Sidebar -->
<?php include '../includes/sidebar.php'; ?>

<!-- Main Content -->
<div class="content">
    <div class="container-fluid">
        <!-- Header -->
        <div class="reservation-header border-0 shadow-sm mb-4 py-3">
            <div class="d-flex align-items-center">
                <div class="header-icon bg-primary text-white rounded-circle p-3 me-3">
                    <i class="fas fa-calendar-check fa-lg"></i>
                </div>
                <div>
                    <h1 class="h3 mb-0 fw-bold text-dark">
                        Reservation Management
                        <span class="badge bg-soft-primary text-primary border border-primary-subtle fs-6 ms-2" style="background-color: rgba(13, 110, 253, 0.1); border: 1px solid rgba(13, 110, 253, 0.2) !important; color: #0d6efd !important;"><?php echo ucfirst($user_role); ?></span>
                    </h1>
                    <p class="text-muted small mb-0">Manage all bookings and reservations system-wide</p>
                </div>
            </div>
            <div class="text-end border-start ps-4 d-none d-md-block">
                <div class="text-dark fw-bold mb-0"><?php echo htmlspecialchars($_SESSION['user_name'] ?? $_SESSION['fullname'] ?? 'User'); ?></div>
                <div class="text-muted small">Welcome back, Admin</div>
            </div>
        </div>

        <!-- Database Status (Hidden in production unless error) -->
        <?php if (isset($db_error)): ?>
        <div class="alert alert-danger shadow-sm border-0 mb-4">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <strong>System Error:</strong> <?php echo $db_error; ?>
        </div>
        <?php endif; ?>

        <!-- ADMIN ANALYTICS DASHBOARD -->
        <?php if ($user_role === 'admin' && $db_connected): ?>
        <div class="analytics-section mb-4">
            <div class="row">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-chart-line me-2"></i>Reservation Trends (Last 6 Months)</h5>
                        </div>
                        <div class="card-body">
                            <div class="chart-container" style="position: relative; height: 320px; width: 100%;">
                                <canvas id="reservationChart"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="card">
                        <div class="card-header">
                            <h5 class="mb-0"><i class="fas fa-star me-2"></i>Top Branches (Last 30 Days)</h5>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($analytics['top_branches'])): ?>
                                <?php foreach ($analytics['top_branches'] as $branch): ?>
                                <div class="d-flex justify-content-between align-items-center mb-2 p-2 border rounded">
                                    <span><?php echo htmlspecialchars($branch['branch_name']); ?></span>
                                    <span class="badge bg-primary"><?php echo $branch['reservation_count']; ?> bookings</span>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <p class="text-muted">No data available</p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Quick Stats -->
        <div class="stats-container mb-4">
            <div class="stat-card py-3 px-2">
                <div class="stat-number h2 mb-1"><?php echo $db_connected ? $total_count : '0'; ?></div>
                <div class="stat-label small">Total</div>
                <i class="fas fa-calendar-alt stat-icon opacity-25" style="font-size: 1.5em; position: absolute; right: 15px; bottom: 15px;"></i>
            </div>
            <div class="stat-card py-3 px-2" style="border-left-color: #ffc107;">
                <div class="stat-number h2 mb-1 text-warning"><?php echo $db_connected ? $stats['pending'] : '0'; ?></div>
                <div class="stat-label small">Pending</div>
            </div>
            <div class="stat-card py-3 px-2" style="border-left-color: #198754;">
                <div class="stat-number h2 mb-1 text-success"><?php echo $db_connected ? ($stats['confirmed'] ?? 0) : '0'; ?></div>
                <div class="stat-label small">Confirmed</div>
            </div>
            <div class="stat-card py-3 px-2" style="border-left-color: #0dcaf0;">
                <div class="stat-number h2 mb-1 text-info"><?php echo $db_connected ? ($stats['checked_in'] ?? 0) : '0'; ?></div>
                <div class="stat-label small">Checked-in</div>
            </div>
            <div class="stat-card py-3 px-2" style="border-left-color: #6c757d;">
                <div class="stat-number h2 mb-1 text-secondary"><?php echo $db_connected ? ($stats['checked_out'] ?? 0) : '0'; ?></div>
                <div class="stat-label small">Checked-out</div>
            </div>
            <div class="stat-card py-3 px-2" style="border-left-color: #dc3545;">
                <div class="stat-number h2 mb-1 text-danger"><?php echo $db_connected ? ($stats['cancelled'] ?? 0) : '0'; ?></div>
                <div class="stat-label small">Cancelled</div>
            </div>
        </div>

        <!-- VIEW TOGGLE: List View / Calendar View -->
        <div class="card mb-4">
            <div class="card-header">
                <ul class="nav nav-tabs card-header-tabs">
                    <li class="nav-item">
                        <button class="nav-link active" id="list-tab" data-bs-toggle="tab" data-bs-target="#list-view">
                            <i class="fas fa-list me-2"></i>List View
                        </button>
                    </li>
                    <li class="nav-item">
                        <button class="nav-link" id="calendar-tab" data-bs-toggle="tab" data-bs-target="#calendar-view">
                            <i class="fas fa-calendar-alt me-2"></i>Calendar View
                        </button>
                    </li>
                </ul>
            </div>
            
            <div class="card-body">
                <div class="tab-content">
                    <!-- LIST VIEW TAB -->
                    <div class="tab-pane fade show active" id="list-view">
                        <!-- ADVANCED FILTERS -->
                        <div class="card mb-4">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-filter me-2"></i>Advanced Filters</h5>
                            </div>
                            <div class="card-body">
                                <form method="GET" class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label">Search</label>
                                        <input type="text" name="search" class="form-control" placeholder="Search reservations..." value="<?php echo htmlspecialchars($search_term); ?>">
                                    </div>
                                    <?php if ($user_role === 'admin'): ?>
                                    <div class="col-md-2">
                                        <label class="form-label">Branch</label>
                                        <select name="branch" class="form-control">
                                            <option value="">All Branches</option>
                                            <?php foreach ($branches as $branch): ?>
                                            <option value="<?php echo $branch['branch_id']; ?>" <?php echo $branch_filter == $branch['branch_id'] ? 'selected' : ''; ?>>
                                                <?php echo htmlspecialchars($branch['branch_name']); ?>
                                            </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <?php endif; ?>
                                    <div class="col-md-2">
                                        <label class="form-label">Status</label>
                                        <select name="status" class="form-control">
                                            <option value="">All Status</option>
                                            <option value="pending" <?php echo $status_filter == 'pending' ? 'selected' : ''; ?>>Pending</option>
                                            <option value="confirmed" <?php echo $status_filter == 'confirmed' ? 'selected' : ''; ?>>Confirmed</option>
                                            <option value="checked_in" <?php echo $status_filter == 'checked_in' ? 'selected' : ''; ?>>Checked-in</option>
                                            <option value="checked_out" <?php echo $status_filter == 'checked_out' ? 'selected' : ''; ?>>Checked-out</option>
                                            <option value="completed" <?php echo $status_filter == 'completed' ? 'selected' : ''; ?>>Completed</option>
                                            <option value="cancelled" <?php echo $status_filter == 'cancelled' ? 'selected' : ''; ?>>Cancelled</option>
                                        </select>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Date From</label>
                                        <input type="date" name="date_from" class="form-control" value="<?php echo htmlspecialchars($date_from); ?>">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Date To</label>
                                        <input type="date" name="date_to" class="form-control" value="<?php echo htmlspecialchars($date_to); ?>">
                                    </div>
                                    <div class="col-md-1">
                                        <label class="form-label">&nbsp;</label>
                                        <button type="submit" class="btn btn-primary w-100">Filter</button>
                                    </div>
                                    <div class="col-md-1">
                                        <label class="form-label">&nbsp;</label>
                                        <a href="reservations.php" class="btn btn-secondary w-100">Clear</a>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Reservations Table -->
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">
                                    <i class="fas fa-list-alt me-2"></i>
                                    <?php echo $user_role === 'admin' ? 'All Reservations' : 'My Unit Reservations'; ?>
                                    <small style="color: white;">(Showing <?php echo count($reservations); ?> records)</small>
                                </h5>
                                <div class="btn-group">
                                    <button class="btn btn-outline-primary" onclick="reservationManager.refreshReservations()">
                                        <i class="fas fa-sync-alt me-2"></i>Refresh
                                    </button>
                                </div>
                            </div>
                            <div class="card-body p-0">
                                <div class="table-responsive p-3">
                                    <table id="reservationsTable" class="table table-hover table-striped mb-0 w-100">
                                        <thead>
                                            <tr>
                                                <th>Reservation ID</th>
                                                <th>Renter Name</th>
                                                <th>Unit Name</th>
                                                <th>Branch</th>
                                                <?php if ($user_role === 'admin'): ?>
                                                <th>Host Name</th>
                                                <?php endif; ?>
                                                <th>Check-in</th>
                                                <th>Check-out</th>
                                                <th>Total Amount</th>
                                                <th>Payment Status</th>
                                                <th>Reservation Status</th>
                                                <th>Created Date</th>
                                                <th>Actions</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if ($db_connected && !empty($reservations)): ?>
                                            <?php foreach ($reservations as $res): ?>
                                            <tr>
                                                <td>
                                                    <strong>RES-<?php echo $res['reservation_id']; ?></strong>
                                                    <br>
                                                    <small class="text-muted">ID: <?php echo $res['reservation_id']; ?></small>
                                                </td>
                                                <td><?php echo htmlspecialchars($res['renter_name'] ?? 'User ID: ' . $res['user_id']); ?></td>
                                                <td><?php echo htmlspecialchars($res['unit_name'] ?? 'Unit ID: ' . $res['unit_id']); ?></td>
                                                <td><?php echo htmlspecialchars($res['branch_name'] ?? 'Branch ID: ' . $res['branch_id']); ?></td>
                                                <?php if ($user_role === 'admin'): ?>
                                                <td><?php echo htmlspecialchars($res['host_name'] ?? 'N/A'); ?></td>
                                                <?php endif; ?>
                                                <td><?php echo date('M j, Y', strtotime($res['check_in_date'])); ?></td>
                                                <td><?php echo date('M j, Y', strtotime($res['check_out_date'])); ?></td>
                                                <td>₱<?php echo number_format($res['total_amount'], 2); ?></td>
                                                <td>
                                                    <?php
                                                    $payment_badge_class = [
                                                        'paid' => 'badge-paid',
                                                        'pending' => 'badge-pending-payment',
                                                        'partial' => 'badge-pending-payment',
                                                        'completed' => 'badge-paid',
                                                        'refunded' => 'badge-refunded',
                                                    ][strtolower((string)($res['payment_status'] ?? ''))] ?? 'badge-secondary';
                                                    ?>
                                                    <span class="status-badge <?php echo $payment_badge_class; ?>">
                                                        <?php echo ucfirst($res['payment_status']); ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <?php
                                                    $status_mapping = [
                                                        'pending' => 'badge-pending',
                                                        'approved' => 'badge-confirmed',
                                                        'confirmed' => 'badge-confirmed',
                                                        'checked_in' => 'badge-checked-in',
                                                        'checked_out' => 'badge-checked-out',
                                                        'cancelled' => 'badge-cancelled',
                                                        'completed' => 'badge-completed',
                                                    ];

                                                    $status_value = strtolower(str_replace('-', '_', (string)$res['reservation_status']));
                                                    $status_badge_class = $status_mapping[$status_value] ?? 'badge-secondary';
                                                    ?>
                                                    <span class="status-badge <?php echo $status_badge_class; ?>">
                                                        <?php echo ucfirst(str_replace('-', ' ', $status_value)); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo date('M j, Y', strtotime($res['created_at'])); ?></td>
                                                <td>
                                                    <div class="btn-group btn-group-sm">
                                                        <!-- Server-side action forms (no AJAX) -->
                                                        <form method="POST" action="process_reservation.php" style="display:inline-block;">
                                                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                            <input type="hidden" name="reservation_id" value="<?php echo $res['reservation_id']; ?>">
                                                            <button type="submit" name="action" value="view" class="btn btn-outline-primary" title="View Details">
                                                                <i class="fas fa-eye"></i>
                                                            </button>
                                                        </form>

                                                        <form method="GET" action="edit_reservation.php" style="display:inline-block;">
                                                            <input type="hidden" name="id" value="<?php echo $res['reservation_id']; ?>">
                                                            <button type="submit" class="btn btn-outline-warning" title="Edit">
                                                                <i class="fas fa-edit"></i>
                                                            </button>
                                                        </form>

                                                        <!-- Approve/Reject (server-side) -->
                                                        <?php if (in_array($res['reservation_status'], ['awaiting_approval','pending'])): ?>
                                                            <form method="POST" action="process_reservation.php" style="display:inline-block;">
                                                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                                <input type="hidden" name="reservation_id" value="<?php echo $res['reservation_id']; ?>">
                                                                <button type="submit" name="action" value="approve" class="btn btn-success" title="Approve">
                                                                    <i class="fas fa-check"></i>
                                                                </button>
                                                            </form>
                                                            <form method="POST" action="process_reservation.php" style="display:inline-block;">
                                                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                                <input type="hidden" name="reservation_id" value="<?php echo $res['reservation_id']; ?>">
                                                                <button type="submit" name="action" value="reject" class="btn btn-danger" title="Reject">
                                                                    <i class="fas fa-times"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>

                                                        <form method="POST" action="process_reservation.php" style="display:inline-block;">
                                                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                            <input type="hidden" name="reservation_id" value="<?php echo $res['reservation_id']; ?>">
                                                            <button type="submit" name="action" value="notes" class="btn btn-outline-info" title="View/Add Notes">
                                                                <i class="fas fa-sticky-note"></i>
                                                            </button>
                                                        </form>

                                                        <?php if (!empty($res['special_requests'])): ?>
                                                            <button class="btn btn-outline-warning view-requests" title="View Special Requests" data-requests="<?php echo htmlspecialchars($res['special_requests']); ?>">
                                                                <i class="fas fa-comment-alt"></i>
                                                            </button>
                                                        <?php endif; ?>

                                                        <?php if (in_array($res['reservation_status'], ['pending', 'confirmed'])): ?>
                                                            <form method="POST" action="process_reservation.php" style="display:inline-block;">
                                                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                                <input type="hidden" name="reservation_id" value="<?php echo $res['reservation_id']; ?>">
                                                                <input type="hidden" name="new_status" value="checked_in">
                                                                <button type="submit" name="action" value="update_status" class="btn btn-outline-success" title="Check-in">
                                                                    <i class="fas fa-sign-in-alt"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>

                                                        <?php if ($res['reservation_status'] === 'checked_in'): ?>
                                                            <form method="POST" action="process_reservation.php" style="display:inline-block;">
                                                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                                <input type="hidden" name="reservation_id" value="<?php echo $res['reservation_id']; ?>">
                                                                <input type="hidden" name="new_status" value="checked_out">
                                                                <button type="submit" name="action" value="update_status" class="btn btn-outline-info" title="Check-out">
                                                                    <i class="fas fa-sign-out-alt"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>

                                                        <?php if (in_array($res['reservation_status'], ['pending', 'confirmed', 'checked_in'], true)): ?>
                                                            <form method="POST" action="process_reservation.php" style="display:inline-block;">
                                                                <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                                                <input type="hidden" name="reservation_id" value="<?php echo $res['reservation_id']; ?>">
                                                                <input type="hidden" name="new_status" value="cancelled">
                                                                <button type="submit" name="action" value="update_status" class="btn btn-outline-danger" title="Cancel">
                                                                    <i class="fas fa-times"></i>
                                                                </button>
                                                            </form>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- CALENDAR VIEW TAB -->
                    <!-- Calendar View Tab -->
<div class="tab-pane fade" id="calendar-view">
    <div class="calendar-container">
        <div class="card calendar-card">
            <div class="card-header">
                <h5 class="mb-0">
                    <i class="fas fa-calendar-alt me-2"></i>Booking Calendar
                    <small class="opacity-75">- All Reservations</small>
                </h5>
            </div>
            <div class="card-body">
                <div id="booking-calendar"></div>
            </div>
        </div>
    </div>
                    </div> <!-- End Calendar View Tab -->
                </div> <!-- End Tab Content -->
            </div> <!-- End Main Card Body -->
        </div> <!-- End Main Card -->

        <!-- Reports Section for Admin -->
        <?php if ($user_role === 'admin'): ?>
        <div class="card mt-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-chart-bar me-2"></i>Reports & Analytics</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-body text-center">
                                <i class="fas fa-file-excel fa-3x text-success mb-3"></i>
                                <h5>Export to Excel</h5>
                                <p class="text-muted">Download reservation data in Excel format</p>
                                <button class="btn btn-success" onclick="reservationManager.exportToExcel()">
                                    <i class="fas fa-file-excel me-2"></i>Download Excel
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-body text-center">
                                <i class="fas fa-file-pdf fa-3x text-danger mb-3"></i>
                                <h5>Export to PDF</h5>
                                <p class="text-muted">Generate PDF report of reservations</p>
                                <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#exportOptionsModal" onclick="document.getElementById('exportType').value='pdf'">
                                    <i class="fas fa-file-pdf me-2"></i>Export PDF
                                </button>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card h-100">
                            <div class="card-body text-center">
                                <i class="fas fa-envelope fa-3x text-primary mb-3"></i>
                                <h5>Send Notifications</h5>
                                <p class="text-muted">Send status updates to renters</p>
                                <button class="btn btn-primary" onclick="reservationManager.showNotificationModal()">
                                    <i class="fas fa-paper-plane me-2"></i>Send Notifications
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- All Modals and Snapshots (Outside content to avoid stacking issues) -->
<div id="exportSnapshot" class="d-none"></div>

<!-- Export Options Modal -->
<div class="modal fade" id="exportOptionsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-file-export me-2"></i>Export Options</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-start">
                <form id="exportForm">
                    <input type="hidden" id="exportType" value="pdf">
                    <div class="mb-4">
                        <label class="form-label fw-bold">Record Limit</label>
                        <select class="form-select border-primary-subtle" id="exportLimit">
                            <option value="10">Top 10 Records</option>
                            <option value="25" selected>Top 25 Records</option>
                            <option value="50">Top 50 Records</option>
                            <option value="100">Top 100 Records</option>
                            <option value="all">All Filtered Records</option>
                        </select>
                        <small class="text-muted mt-1 d-block">Snapshot will respect your current table sorting and filters.</small>
                    </div>
                </form>
            </div>
            <div class="modal-footer bg-light p-3">
                <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary px-4" id="confirmExport">
                    <i class="fas fa-check me-2"></i>Generate Export
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Notification Modal -->
<div class="modal fade" id="notificationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title"><i class="fas fa-paper-plane me-2"></i>Send System Notification</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-start">
                <form id="notificationForm">
                    <div class="mb-3">
                        <label class="form-label fw-bold">Target Audience</label>
                        <select class="form-select border-primary-subtle" id="notifTarget">
                            <option value="all">All Active Renters</option>
                            <option value="pending">Renters with Pending Reservations</option>
                            <option value="confirmed">Renters with Confirmed Bookings</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-bold">Message Subject</label>
                        <input type="text" class="form-control" id="notifSubject" placeholder="e.g., Booking Update">
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-bold">Message Content</label>
                        <textarea class="form-control" id="notifMessage" rows="4" placeholder="Type your message here..."></textarea>
                    </div>
                </form>
            </div>
            <div class="modal-footer bg-light p-3">
                <button type="button" class="btn btn-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary px-4" id="sendNotifBtn">
                    <i class="fas fa-paper-plane me-2"></i>Send Now
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Modals Container (For dynamic modals) -->
<div id="modals-container"></div>

<!-- Rejection Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content shadow-lg" style="border: 2px solid #dc3545; border-radius: 10px;">
            <div class="modal-header" style="background: linear-gradient(135deg, #dc3545, #c82333); color: white;">
                <h5 class="modal-title" id="rejectModalLabel">
                    <i class="fas fa-ban me-2"></i>Reject Reservation
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4 text-start">
                <input type="hidden" id="rejectReservationId">
                <div class="alert alert-warning small border-0 shadow-sm">
                    <i class="fas fa-exclamation-triangle me-2"></i> This action cannot be undone.
                </div>
                <div class="mb-3">
                    <label for="rejectionReason" class="form-label fw-bold">Reason <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="rejectionReason" placeholder="Explain why..." required style="min-height: 80px;"></textarea>
                </div>
            </div>
            <div class="modal-footer bg-light p-2">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-sm btn-danger" id="confirmRejectBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.5/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/xlsx/0.18.5/xlsx.full.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script src="../assets/js/modules/reservations.js?v=<?php echo time(); ?>"></script>

<script>
// Initialize page
$(document).ready(function() {
    // Pass PHP data to JavaScript
    reservationManager.init({
        userRole: '<?php echo $user_role; ?>',
        monthlyData: <?php echo json_encode($analytics['monthly'] ?? []); ?>,
        branches: <?php echo json_encode($branches); ?>
    });
    
    // Initialize calendar if on calendar tab
    const calendarTab = document.getElementById('calendar-tab');
    if (calendarTab) {
        calendarTab.addEventListener('shown.bs.tab', function() {
            setTimeout(() => {
                reservationManager.initializeBookingCalendar();
            }, 100);
        });
    }
});
</script>
</body>
</html>