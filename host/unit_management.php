<?php
// Host Unit Management
// Add, edit, delete, and manage host's condo units

include '../includes/session.php';
include '../includes/functions.php';
include_once '../config/db.php';
checkRole(['host', 'manager']);

$host_id = $_SESSION['user_id'];
$action_message = '';
$action_success = false;

if (isset($_SESSION['action_message'])) {
    $action_message = $_SESSION['action_message'];
    $action_success = $_SESSION['action_success'] ?? false;
    unset($_SESSION['action_message']);
    unset($_SESSION['action_success']);
}

/**
 * [Hardening] Secure Image Processing for Units
 * @param int $unit_id
 * @return bool
 */
function processUnitImages($unit_id) {
    global $conn, $host_id;
    
    $upload_dir = '../uploads/unit_images/';
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0755, true);
    
    // 1. Handle Deletions first
    if (!empty($_POST['delete_images'])) {
        $delete_ids = array_map('intval', $_POST['delete_images']);
        $placeholders = implode(',', array_fill(0, count($delete_ids), '?'));
        
        // Fetch paths for cleanup
        $imgs = get_multiple_results("SELECT image_id, image_path FROM unit_images WHERE image_id IN ($placeholders) AND unit_id = ?", [...$delete_ids, $unit_id]);
        foreach ($imgs as $img) {
            $path = '../' . $img['image_path'];
            if (file_exists($path)) @unlink($path);
            execute_query("DELETE FROM unit_images WHERE image_id = ?", [$img['image_id']]);
        }
    }
    
    // 2. Handle New Uploads
    if (!empty($_FILES['unit_images']['name'][0])) {
        $files = $_FILES['unit_images'];
        for ($i = 0; $i < count($files['name']); $i++) {
            if ($files['error'][$i] === 0) {
                $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg', 'jpeg', 'png'])) {
                    // [Security] Obfuscate filename
                    $filename = uniqid('unit_' . $unit_id . '_', true) . '.' . $ext;
                    $target_path = $upload_dir . $filename;
                    $db_path = 'uploads/unit_images/' . $filename;
                    
                    if (move_uploaded_file($files['tmp_name'][$i], $target_path)) {
                        execute_query("INSERT INTO unit_images (unit_id, image_path, created_at) VALUES (?, ?, NOW())", [$unit_id, $db_path]);
                                        }
                                    }
                                }
                            }
                        }

    // 3. Handle Primary Image Update
    if (isset($_POST['primary_image_id'])) {
        $p_id = (int)$_POST['primary_image_id'];
        execute_query("UPDATE unit_images SET is_primary = 0 WHERE unit_id = ?", [$unit_id]);
        execute_query("UPDATE unit_images SET is_primary = 1 WHERE image_id = ? AND unit_id = ?", [$p_id, $unit_id]);
                    } else {
        // [Auto-Primary] If no primary set, pick the first one
        $current_primary = get_single_result("SELECT image_id FROM unit_images WHERE unit_id = ? AND is_primary = 1", [$unit_id]);
        if (!$current_primary) {
            $first_img = get_single_result("SELECT image_id FROM unit_images WHERE unit_id = ? ORDER BY created_at ASC LIMIT 1", [$unit_id]);
            if ($first_img) {
                execute_query("UPDATE unit_images SET is_primary = 1 WHERE image_id = ?", [$first_img['image_id']]);
            }
        }
    }
    
    return true;
}

// Handle form submissions (Add / Edit / Delete) - Kept largely original logic for robustness
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        $action = sanitize_input($_POST['action']);
        
        if ($action === 'add_unit' || $action === 'edit_unit') {
            // Core fields
            $unit_id = (int)($_POST['unit_id'] ?? 0);

            // 🔐 Snapshot Integrity: Block edit if unit is pending moderation
            if ($action === 'edit_unit' && $unit_id > 0) {
                $status_check = get_single_result("SELECT approval_status FROM units WHERE unit_id = ? AND host_id = ?", [$unit_id, $host_id]);
                if ($status_check && $status_check['approval_status'] === 'pending') {
                    $_SESSION['action_message'] = "Locked: Cannot edit unit while pending moderation.";
                    $_SESSION['action_success'] = false;
                    header("Location: unit_management.php");
                    exit;
                }
            }
            $unit_name = sanitize_input($_POST['unit_name'] ?? '');
            $branch_id = !empty($_POST['branch_id']) ? (int)$_POST['branch_id'] : null;
            $description = sanitize_input($_POST['description'] ?? '');
            // Price handling: frontend posts a single `price` and `pricing_type`
            $pricing_type = sanitize_input($_POST['pricing_type'] ?? 'nightly');
            $posted_price = isset($_POST['price']) ? (float)$_POST['price'] : 0.0;

            // Server-side hardening to ensure price is valid and greater than 0
            if ($posted_price <= 0) {
                $_SESSION['action_message'] = "Error: Base Price must be greater than zero.";
                $_SESSION['action_success'] = false;
                header("Location: unit_management.php");
                exit;
            }

            $price_per_night = ($pricing_type === 'monthly') ? 0.0 : $posted_price;
            $price_per_month = ($pricing_type === 'monthly') ? $posted_price : 0.0;

            // Capacity mapping: frontend field is named `capacity`
            $capacity = (int)($_POST['capacity'] ?? 1);
            $street_address = sanitize_input($_POST['street_address'] ?? '');
            $unit_number = sanitize_input($_POST['unit_number'] ?? '');
            $city = sanitize_input($_POST['city'] ?? '');
            $latitude = (float)($_POST['latitude'] ?? 0);
            $longitude = (float)($_POST['longitude'] ?? 0);

            // New Airbnb-level metadata with server-side validation
            $prop_type = sanitize_input($_POST['property_type'] ?? 'Condo');
            $bed_config = sanitize_input($_POST['bed_config'] ?? 'Studio');
            $bed_details = sanitize_input($_POST['bed_details'] ?? '');
            $bath_count = (int)($_POST['bathroom_count'] ?? 1);
            $area = !empty($_POST['floor_area']) ? (float)$_POST['floor_area'] : null;
            $check_in = sanitize_input($_POST['check_in_time'] ?? '14:00:00');
            $check_out = sanitize_input($_POST['check_out_time'] ?? '12:00:00');
            $min_stay = (int)($_POST['min_stay'] ?? 1);
            $max_stay = (int)($_POST['max_stay'] ?? 30);
            $deposit = (float)($_POST['security_deposit'] ?? 0.00);
            $rules = sanitize_input($_POST['house_rules'] ?? '');
            $utilities = sanitize_input($_POST['utility_info'] ?? '');
            $parking = sanitize_input($_POST['parking_info'] ?? 'None');
            $booking_type = sanitize_input($_POST['booking_type'] ?? 'instant');
            $visibility = sanitize_input($_POST['status_visibility'] ?? 'active');

            // NEW: Capacity and Extra Guest Fields
            $max_capacity = (int)($_POST['max_capacity'] ?? $capacity);
            $extra_guests = (int)($_POST['extra_guests_allowed'] ?? 0);
            $extra_fee = (float)($_POST['extra_guest_fee'] ?? 0);
            $updated_by_role = $_SESSION['role'];
            $updated_by_id = $_SESSION['user_id'];

            if ($action === 'add_unit') {
                $sql = "INSERT INTO units (
                            unit_name, host_id, branch_id, description, 
                            price_per_night, price_per_month, pricing_type, max_occupancy, 
                            is_available, approval_status, street_address, unit_number, city, 
                            latitude, longitude, property_type, bed_config, bed_details, 
                            bathroom_count, floor_area, check_in_time, check_out_time, 
                            min_stay, max_stay, security_deposit, house_rules, utility_info, 
                            parking_info, booking_type, status_visibility, 
                            max_capacity, extra_guests_allowed, extra_guest_fee, 
                            updated_by_role, updated_by_id, created_at
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 'pending', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("siisddsisssddsssddssiidsssssiidsi", 
                    $unit_name, $host_id, $branch_id, $description, 
                    $price_per_night, $price_per_month, $pricing_type, $capacity, 
                    $street_address, $unit_number, $city, 
                    $latitude, $longitude, $prop_type, $bed_config, $bed_details, 
                    $bath_count, $area, $check_in, $check_out, 
                    $min_stay, $max_stay, $deposit, $rules, $utilities, 
                    $parking, $booking_type, $visibility,
                    $max_capacity, $extra_guests, $extra_fee,
                    $updated_by_role, $updated_by_id
                );
            } else {
                $sql = "UPDATE units SET 
                            unit_name = ?, branch_id = ?, description = ?, 
                            price_per_night = ?, price_per_month = ?, pricing_type = ?, max_occupancy = ?, 
                            street_address = ?, unit_number = ?, city = ?, 
                            latitude = ?, longitude = ?, property_type = ?, bed_config = ?, 
                            bed_details = ?, bathroom_count = ?, floor_area = ?, 
                            check_in_time = ?, check_out_time = ?, min_stay = ?, max_stay = ?, 
                            security_deposit = ?, house_rules = ?, utility_info = ?, 
                            parking_info = ?, booking_type = ?, status_visibility = ?, 
                            max_capacity = ?, extra_guests_allowed = ?, extra_guest_fee = ?,
                            updated_by_role = ?, updated_by_id = ?,
                            approval_status = IF(approval_status = 'rejected', 'rejected', 'pending') 
                        WHERE unit_id = ? AND host_id = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("sisddsisssddsssddssiidsssssiidsiii", 
                    $unit_name, $branch_id, $description, 
                    $price_per_night, $price_per_month, $pricing_type, $capacity, 
                    $street_address, $unit_number, $city, 
                    $latitude, $longitude, $prop_type, $bed_config, 
                    $bed_details, $bath_count, $area, 
                    $check_in, $check_out, $min_stay, $max_stay, 
                    $deposit, $rules, $utilities, 
                    $parking, $booking_type, $visibility,
                    $max_capacity, $extra_guests, $extra_fee,
                    $updated_by_role, $updated_by_id,
                    $unit_id, $host_id
                );
            }

            if ($action === 'add_unit' && empty($_FILES['unit_images']['name'][0])) {
                $_SESSION['action_message'] = "Error: At least 1 image is required for new units.";
                $_SESSION['action_success'] = false;
                header("Location: unit_management.php");
                exit;
            }

            if ($stmt->execute()) {
                $uid = ($action === 'add_unit') ? $stmt->insert_id : $unit_id;
                
                // Sync Amenities
                if (isset($_POST['amenities']) && is_array($_POST['amenities'])) {
                    syncUnitAmenities($uid, array_map('intval', $_POST['amenities']));
                }

                // [Hardening] Process Images
                processUnitImages($uid);

                // [Hard Validation] Final Image Count Check
                $imgCount = get_single_result("SELECT COUNT(*) as count FROM unit_images WHERE unit_id = ?", [$uid]);
                if ($imgCount['count'] == 0) {
                    $action_message = "Error: At least 1 image is required to list a unit.";
                    $action_success = false;
                    // If it was a new unit, we might want to keep it as pending but warn heavily, 
                    // or force it to 'hidden'. For now, we'll just show the error.
                } else {
                    $action_message = "Unit " . ($action === 'add_unit' ? "added" : "updated") . " successfully.";
                    if ($action === 'edit_unit') {
                        $action_message .= " Status remains unchanged.";
                    } else {
                        $action_message .= " It is now pending approval.";
                        
                        @include_once '../includes/email_integration.php';
                        if (function_exists('sendAdminNotificationEmail')) {
                            sendAdminNotificationEmail("New Unit Submission", "Host ID $host_id has submitted a new unit '" . htmlspecialchars($unit_name) . "' for approval. Please check the Pending Units section in the admin dashboard.");
                        }
                    }
                    $action_success = true;
                }
            } else {
                $action_message = "Failed to process unit: " . $stmt->error;
            }
        }
        else if ($action === 'delete_unit') {
            $unit_id = (int)$_POST['unit_id'];

            // 🔐 Snapshot Integrity: Block delete if unit is pending moderation
            $status_check = get_single_result("SELECT approval_status FROM units WHERE unit_id = ? AND host_id = ?", [$unit_id, $host_id]);
            if ($status_check && $status_check['approval_status'] === 'pending') {
                $_SESSION['action_message'] = "Locked: Cannot delete unit while pending moderation.";
                $_SESSION['action_success'] = false;
                header("Location: unit_management.php");
                exit;
            }

            // [Hardening] Cleanup images from server
            $imgs = get_multiple_results("SELECT image_path FROM unit_images WHERE unit_id = ?", [$unit_id]);
            foreach ($imgs as $img) {
                $path = '../' . $img['image_path'];
                if (file_exists($path)) @unlink($path);
            }

            if (execute_query("DELETE FROM units WHERE unit_id = ? AND host_id = ?", [$unit_id, $host_id])) {
                $action_message = "Unit and its assets deleted successfully.";
                $action_success = true;
            }
        }
        
            $_SESSION['action_message'] = $action_message;
            $_SESSION['action_success'] = $action_success;
            header("Location: unit_management.php");
            exit;
    }
}

// Fetch Data
$units = get_multiple_results("
    SELECT u.*, b.branch_name, COUNT(r.reservation_id) as active_bookings
    FROM units u
    JOIN branches b ON u.branch_id = b.branch_id
    LEFT JOIN reservations r ON u.unit_id = r.unit_id AND r.status IN ('confirmed', 'checked_in')
    WHERE u.host_id = ?
    GROUP BY u.unit_id
", [$host_id]);

$branches = get_multiple_results("SELECT branch_id, branch_name, city FROM branches WHERE is_active = 1");
$amenities_catalog = get_multiple_results("SELECT * FROM amenities ORDER BY name ASC");

$page_title = 'Unit Management';
include '../templates/host_layout_header.php';
?>

            <style>
            /* Custom View Toggle Styles */
            .view-toggle-btn {
                border-color: #dee2e6;
                color: #6c757d;
                background-color: #fff;
                transition: all 0.2s ease;
                display: flex;
                align-items: center;
                justify-content: center;
                width: 40px;
                height: 40px;
            }
            .view-toggle-btn:hover {
                background-color: #f8f9fa;
                color: #495057;
            }
            .view-toggle-btn.active {
                background-color: var(--primary, #0f172a);
                color: #fff;
                border-color: var(--primary, #0f172a);
            }

            /* List View Card Adjustments */
            #unitsGridContainer.list-view-active .unit-col {
                flex: 0 0 100%;
                max-width: 100%;
            }
            @media (min-width: 992px) {
                #unitsGridContainer.list-view-active .unit-card {
                    flex-direction: row !important;
                    min-height: 220px !important;
                }
                #unitsGridContainer.list-view-active .unit-img-container {
                    width: 300px !important;
                    height: auto !important;
                    min-height: 100%;
                    flex-shrink: 0;
                }
                #unitsGridContainer.list-view-active .unit-img-container img,
                #unitsGridContainer.list-view-active .unit-img-container .bg-light {
                    border-radius: 16px 0 0 16px !important;
                }
                #unitsGridContainer.list-view-active .card-rest-wrapper {
                    flex-direction: row !important;
                    align-items: stretch !important;
                    width: calc(100% - 300px);
                }
                #unitsGridContainer.list-view-active .card-body-wrapper {
                    border-bottom: none !important;
                    border-right: 1px solid rgba(0,0,0,0.05);
                }
                #unitsGridContainer.list-view-active .card-action-wrapper {
                    width: 250px;
                    flex-shrink: 0;
                    display: flex;
                    flex-direction: column;
                    justify-content: center;
                    margin-top: 0 !important;
                }
            }
            </style>

            <div class="page-header">
    <div>
        <h1 class="page-title mb-1"><i class="fas fa-building me-2"></i>My Units</h1>
        <p class="text-muted">Manage your property listings and approval status</p>
    </div>
    <div class="page-actions d-flex align-items-center gap-3">
                    <div class="btn-group shadow-sm" role="group" aria-label="View layout toggle">
                        <button type="button" class="btn view-toggle-btn active" id="btnGridView" onclick="setUnitView('grid')" title="Grid View">
                            <i class="fas fa-th-large"></i>
                        </button>
                        <button type="button" class="btn view-toggle-btn" id="btnListView" onclick="setUnitView('list')" title="List View">
                            <i class="fas fa-list"></i>
                        </button>
                    </div>
                    <button class="btn btn-primary shadow-sm" onclick="openAddUnitModal()" style="height: 40px; display: flex; align-items: center;">
            <i class="fas fa-plus me-2"></i> Add New Unit
                    </button>
                </div>
            </div>
            
            <?php if ($action_message): ?>
    <div class="alert alert-<?php echo $action_success ? 'success' : 'danger'; ?> alert-dismissible fade show">
        <?php echo $action_message; ?>
        <button class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
<!-- Units Grid -->
<div class="row g-4" id="unitsGridContainer"> <!-- Grid Logic with List Toggle -->
    <?php foreach ($units as $unit): 
        $status_class = match($unit['approval_status']) { 'approved' => 'success', 'pending' => 'warning', 'rejected' => 'danger', default => 'secondary' };
    ?>
    <div class="col-12 col-md-6 col-lg-4 col-xl-3 d-flex unit-col">
        <div class="unit-card card-modern w-100 p-0 overflow-hidden d-flex flex-column align-items-stretch hover-lift transition shadow-sm border-0" style="min-height: 460px; border-radius: 16px;">
            <div class="position-relative unit-img-container" style="height: 200px; flex-shrink: 0;">
                <?php 
                $img = get_single_result("SELECT image_path FROM unit_images WHERE unit_id = ? ORDER BY is_primary DESC LIMIT 1", [$unit['unit_id']]);
                if ($img):
                ?>
                <img src="../<?php echo htmlspecialchars($img['image_path']); ?>" 
                     class="w-100 h-100 shadow-sm" 
                     style="object-fit: cover; border-radius: 12px 12px 0 0;"
                     onerror="this.src='../assets/images/placeholder-unit.jpg'; this.onerror=null;">
                <?php else: ?>
                <div class="w-100 h-100 bg-light d-flex flex-column align-items-center justify-content-center" style="border-radius: 12px 12px 0 0;">
                    <i class="fas fa-image fa-3x text-muted opacity-25 mb-2"></i>
                    <span class="small text-muted fw-bold">No Image Available</span>
                </div>
                <?php endif; ?>
                <div class="position-absolute top-0 end-0 m-3 d-flex flex-column gap-2">
                    <span class="badge bg-<?php echo $status_class; ?> shadow-sm px-3 py-2 rounded-pill fw-bold" style="font-size: 0.7rem; letter-spacing: 0.5px;">
                        <?php echo strtoupper($unit['approval_status']); ?>
                    </span>
                </div>
            </div>
            
            <div class="d-flex flex-column flex-grow-1 card-rest-wrapper">
                <div class="p-4 flex-grow-1 border-bottom card-body-wrapper">
                    <div class="d-flex justify-content-between align-items-start mb-1">
                        <h5 class="mb-0 fw-bold"><?php echo htmlspecialchars($unit['unit_name']); ?></h5>
                        <?php if ($unit['approval_status'] === 'rejected'): ?>
                            <span class="badge bg-danger rounded-pill ms-2" style="font-size: 0.65rem;">REJECTED</span>
                        <?php endif; ?>
                    </div>
                    <p class="text-muted small mb-3"><i class="fas fa-map-marker-alt me-1"></i> <?php echo htmlspecialchars($unit['branch_name']); ?> • #<?php echo $unit['unit_number']; ?></p>
                    
                    <?php if ($unit['approval_status'] === 'rejected' && !empty($unit['rejection_reason'])): ?>
                    <div class="small p-3 bg-danger bg-opacity-10 border border-danger border-opacity-10 rounded-3 mb-4">
                        <div class="d-flex align-items-center gap-2 text-danger mb-1">
                            <i class="fas fa-exclamation-circle"></i>
                            <span class="fw-bold small uppercase">Admin Feedback</span>
                        </div>
                        <div class="text-dark small italic" style="line-height: 1.4;">"<?php echo htmlspecialchars($unit['rejection_reason']); ?>"</div>
                    </div>
                    <?php endif; ?>
                    
                    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
                        <div class="text-primary fw-bold" style="font-size: 1.25rem;">
                            ₱<?php echo number_format($unit['price_per_night'] ?: $unit['price_per_month'], 0); ?>
                            <small class="text-muted fw-normal" style="font-size: 0.8rem;">/<?php echo $unit['pricing_type']; ?></small>
                        </div>
                        <div class="small text-muted bg-light px-2 py-1 rounded-pill mt-1 mt-sm-0"><i class="fas fa-users me-1"></i> <?php echo $unit['max_occupancy']; ?> Max</div>
                    </div>
                    
                    <div class="small p-2 bg-light rounded border">
                        <div class="d-flex justify-content-between mb-1"><span>Active Bookings</span><span class="badge bg-info text-dark"><?php echo $unit['active_bookings']; ?></span></div>
                        <div class="d-flex justify-content-between"><span>Availability</span><span class="text-<?php echo $unit['is_available'] ? 'success' : 'danger'; ?>"><?php echo $unit['is_available'] ? 'Online' : 'Hidden'; ?></span></div>
                    </div>
                </div>
                
                <div class="p-4 mt-auto card-action-wrapper">
                    <div class="d-grid gap-2">
                        <a href="property_settings.php?unit_id=<?php echo $unit['unit_id']; ?>" class="btn btn-primary btn-sm rounded-pill shadow-sm">
                            <i class="fas fa-cog me-1"></i> Pricing & Config
                        </a>
                        
                        <?php if ($unit['approval_status'] === 'pending'): ?>
                            <button class="btn btn-outline-secondary w-100 btn-sm rounded-pill mt-2" title="Locked: Under moderation review" disabled>
                                <i class="fas fa-lock me-1"></i> Locked (Pending)
                            </button>
                        <?php elseif ($unit['approval_status'] === 'rejected'): ?>
                            <div class="d-flex flex-column gap-2 mt-2">
                                <button class="btn btn-outline-primary w-100 btn-sm rounded-pill py-2" onclick="openEditModal(<?php echo $unit['unit_id']; ?>)">
                                    <i class="fas fa-edit me-2"></i> Edit Details
                                </button>
                                <button class="btn btn-primary w-100 btn-sm rounded-pill shadow-sm py-2 fw-bold" onclick="resubmitUnit(<?php echo $unit['unit_id']; ?>)">
                                    <i class="fas fa-paper-plane me-2"></i> Resubmit
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="d-flex gap-2 mt-2">
                                <button class="btn btn-outline-secondary flex-grow-1 btn-sm rounded-pill py-2" onclick="openEditModal(<?php echo $unit['unit_id']; ?>)">
                                    <i class="fas fa-edit me-2"></i> Edit Details
                                </button>
                                <button class="btn btn-outline-danger btn-sm rounded-pill px-3 py-2" onclick="openDeleteConfirm(<?php echo $unit['unit_id']; ?>, '<?php echo addslashes($unit['unit_name']); ?>')">
                                    <i class="fas fa-trash-alt"></i>
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; if (empty($units)) echo '<div class="col-12 text-center py-5"><i class="fas fa-building fa-5x text-muted mb-3 opacity-25"></i><p class="h4 text-muted">No units found. Click "Add New Unit" to begin.</p></div>'; ?>
</div>
    
<!-- Modal: Add/Edit Unit -->
<div class="modal fade" id="unitModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
            <form method="POST" id="unitForm" enctype="multipart/form-data">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalTitle">Unit Configuration</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div id="rejectionAlert" class="px-4 pt-3 d-none">
                    <div class="alert alert-danger mb-0 small" style="border-radius: 12px;">
                        <h6 class="fw-bold mb-1"><i class="fas fa-exclamation-triangle me-1"></i> This unit was rejected:</h6>
                        <span id="rejectionReasonText"></span>
                        <hr class="my-2">
                        <div class="x-small">Please address the feedback above before resubmitting for approval.</div>
                    </div>
                </div>
                <div class="modal-body">
                <input type="hidden" name="action" id="formAction" value="add_unit">
                <input type="hidden" name="unit_id" id="unitId">
                
                    <!-- Tabbed Navigation with mobile scroll -->
                    <ul class="nav nav-pills mb-4 bg-light p-2 rounded flex-nowrap overflow-auto" id="unitTabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link active py-2 px-3 small fw-bold text-nowrap" data-bs-toggle="tab" data-bs-target="#tab-general" type="button">1. General</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-2 px-3 small fw-bold text-nowrap" data-bs-toggle="tab" data-bs-target="#tab-config" type="button">2. Configuration</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-2 px-3 small fw-bold text-nowrap" data-bs-toggle="tab" data-bs-target="#tab-rules" type="button">3. Rules & Pricing</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-2 px-3 small fw-bold text-nowrap" data-bs-toggle="tab" data-bs-target="#tab-amenities" type="button">4. Amenities</button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link py-2 px-3 small fw-bold text-nowrap" data-bs-toggle="tab" data-bs-target="#tab-gallery" type="button">5. Gallery</button>
                        </li>
                    </ul>

                    <div class="tab-content" id="unitTabsContent">
                        <!-- TAB 1: GENERAL -->
                        <div class="tab-pane fade show active" id="tab-general">
                            <div class="row g-3">
                                <div class="col-md-7">
                                    <label class="form-label fw-bold small uppercase">Property / Building Name</label>
                                    <input type="text" name="unit_name" id="unitName" class="form-control bg-light" placeholder="e.g. Amaia Skies Tower 1" required>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label fw-bold small uppercase">Branch</label>
                                    <select name="branch_id" id="branchSelect" class="form-select bg-light" required>
                                        <?php foreach ($branches as $b): ?>
                                            <option value="<?php echo $b['branch_id']; ?>"><?php echo htmlspecialchars($b['branch_name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                                <div class="col-12">
                                    <label class="form-label fw-bold small uppercase">Description</label>
                                    <textarea name="description" id="unitDesc" class="form-control bg-light" rows="3" placeholder="Tell guests what makes your place special..."></textarea>
                    </div>
                                <div class="col-md-9">
                                    <label class="form-label fw-bold small uppercase">Street Address</label>
                                    <input type="text" name="street_address" id="streetAddress" class="form-control bg-light" required>
                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold small uppercase">Unit #</label>
                                    <input type="text" name="unit_number" id="unitNumber" class="form-control bg-light" placeholder="e.g. 10B" required>
                    </div>
                                <div class="col-12 mt-4">
                                    <label class="form-label fw-bold small uppercase text-primary border-bottom pb-2 w-100"><i class="fas fa-map-marker-alt me-1"></i> Precise Location Picker</label>
                                    <div id="unitMap" class="map-loading mb-2" style="height: 300px; border-radius: 12px; border: 1px solid #ddd;"></div>
                                    <div class="row g-2">
                                        <div class="col-6"><input type="text" name="latitude" id="latitude" class="form-control form-control-sm bg-light text-center" readonly required placeholder="Lat"></div>
                                        <div class="col-6"><input type="text" name="longitude" id="longitude" class="form-control form-control-sm bg-light text-center" readonly required placeholder="Lng"></div>
                    </div>
                </div>
                    </div>
                </div>
                
                        <!-- TAB 2: CONFIGURATION -->
                        <div class="tab-pane fade" id="tab-config">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold small uppercase">Property Type</label>
                                    <select name="property_type" id="propType" class="form-select bg-light">
                                        <option value="Condo">Condo</option>
                                        <option value="Apartment">Apartment</option>
                                        <option value="Studio">Studio Unit</option>
                                        <option value="House">House</option>
                                        <option value="Room">Room Only</option>
                                    </select>
                        </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold small uppercase">Bed Configuration</label>
                                    <select name="bed_config" id="bedConfig" class="form-select bg-light">
                                        <option value="Studio">Studio Layout</option>
                                        <option value="1BR">1 Bedroom</option>
                                        <option value="2BR">2 Bedroom</option>
                                        <option value="Shared">Shared Room</option>
                                    </select>
                    </div>
                                <div class="col-12">
                                    <label class="form-label fw-bold small uppercase">Sleeping Arrangements</label>
                                    <input type="text" name="bed_details" id="bedDetails" class="form-control bg-light" placeholder="e.g. 1 Queen Bed, 1 Sofa Bed">
                        </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold small uppercase">Bathrooms</label>
                                    <input type="number" step="1" name="bathroom_count" id="bathCount" class="form-control bg-light" value="1">
                        </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold small uppercase">Area (sqm)</label>
                                    <input type="number" name="floor_area" id="floorArea" class="form-control bg-light" placeholder="e.g. 28">
                    </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold small uppercase">Standard Occupancy</label>
                                    <input type="number" name="capacity" id="capacity" class="form-control bg-light" min="1" required>
                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold small uppercase">Max Capacity</label>
                                    <input type="number" name="max_capacity" id="maxCapacity" class="form-control bg-light" min="1">
                    </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold small uppercase">Extra Guests Allowed</label>
                                    <input type="number" name="extra_guests_allowed" id="extraGuests" class="form-control bg-light" min="0" value="0">
                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold small uppercase">Extra Guest Fee (₱)</label>
                                    <input type="number" step="0.01" name="extra_guest_fee" id="extraFee" class="form-control bg-light" min="0" value="0.00">
                    </div>
                                <div class="col-12 mt-3">
                                    <label class="form-label fw-bold small uppercase">Parking Availability</label>
                                    <select name="parking_info" id="parkingInfo" class="form-select bg-light">
                                        <option value="None">No Parking</option>
                                        <option value="Included">Included</option>
                                        <option value="Paid">Paid Parking</option>
                        </select>
                    </div>
                    </div>
                </div>
                
                        <!-- TAB 3: RULES & PRICING -->
                        <div class="tab-pane fade" id="tab-rules">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label fw-bold small uppercase text-primary">Base Price (₱)</label>
                                    <input type="number" name="price" id="price" class="form-control border-primary" required>
                    </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold small uppercase text-primary">Pricing Mode</label>
                                    <select name="pricing_type" id="pricingType" class="form-select border-primary">
                                        <option value="nightly">Per Night</option>
                                        <option value="monthly">Per Month</option>
                        </select>
                    </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold small uppercase">Security Deposit (₱)</label>
                                    <input type="number" name="security_deposit" id="deposit" class="form-control bg-light" value="0">
                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold small uppercase">Booking Type</label>
                                    <select name="booking_type" id="bookingType" class="form-select bg-light">
                                        <option value="instant">Instant Book</option>
                                        <option value="manual">Manual Approval</option>
                                    </select>
                    </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold small uppercase">Min Stay</label>
                                    <input type="number" name="min_stay" id="minStay" class="form-control bg-light" value="1">
                    </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold small uppercase">Max Stay</label>
                                    <input type="number" name="max_stay" id="maxStay" class="form-control bg-light" value="30">
                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold small uppercase">Check-In</label>
                                    <input type="time" name="check_in_time" id="checkIn" class="form-control bg-light" value="14:00">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label fw-bold small uppercase">Check-Out</label>
                                    <input type="time" name="check_out_time" id="checkOut" class="form-control bg-light" value="12:00">
                                </div>
                                <div class="col-12">
                                    <label class="form-label fw-bold small uppercase">House Rules</label>
                                    <textarea name="house_rules" id="houseRules" class="form-control bg-light" rows="2" placeholder="e.g. No smoking, No pets..."></textarea>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label fw-bold small uppercase">Visibility</label>
                                    <select name="status_visibility" id="visibility" class="form-select bg-light">
                                        <option value="active">Active (Visible)</option>
                                        <option value="hidden">Hidden</option>
                        <option value="maintenance">Under Maintenance</option>
                    </select>
                                </div>
                            </div>
                </div>
                
                        <!-- TAB 4: AMENITIES -->
                        <div class="tab-pane fade" id="tab-amenities">
                            <label class="form-label fw-bold small uppercase mb-3">Essentials & Amenities</label>
                            <div class="row g-2">
                                <?php foreach ($amenities_catalog as $a): ?>
                                    <div class="col-md-6 col-lg-4">
                                        <div class="form-check card-modern p-2 px-3 m-0 shadow-none border bg-light d-flex align-items-center gap-2">
                                            <input class="form-check-input ms-0" type="checkbox" name="amenities[]" value="<?php echo $a['id']; ?>" id="am-<?php echo $a['id']; ?>">
                                            <label class="form-check-label small mb-0 fw-bold" for="am-<?php echo $a['id']; ?>">
                                                <?php echo htmlspecialchars($a['name']); ?>
                                            </label>
                        </div>
                        </div>
                                <?php endforeach; ?>
                        </div>
                            <div class="mt-4">
                                <label class="form-label fw-bold small uppercase">Internet & Utilities</label>
                                <textarea name="utility_info" id="utilityInfo" class="form-control bg-light" rows="2" placeholder="e.g. 50Mbps Fiber WiFi, Electricity included..."></textarea>
                        </div>
                        </div>

                        <!-- TAB 5: GALLERY (Hardened) -->
                        <div class="tab-pane fade" id="tab-gallery">
                            <div class="alert alert-info small mb-3">
                                <i class="fas fa-info-circle me-1"></i> Upload at least 1 image. Max 5 images allowed. First image is used as primary by default.
                        </div>
                            
                            <div class="mb-4">
                                <label class="form-label fw-bold small uppercase">Add Photos</label>
                                <input type="file" name="unit_images[]" id="imageInput" class="form-control bg-light" multiple accept="image/*">
                        </div>

                            <div id="imageGallery" class="row g-3">
                                <!-- Existing and New images will be rendered here -->
                        </div>
                            
                            <div id="deleteQueue"></div>
                    </div>
                </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="fas fa-save me-2"></i>Save Listing</button>
                </div>
            </form>
            </div>
        </div>
    </div>
    
<!-- Modal: Delete Confirmation -->
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content border-0">
            <form method="POST">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">Delete Unit?</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body text-center p-4">
                <input type="hidden" name="action" value="delete_unit">
                <input type="hidden" name="unit_id" id="deleteUnitId">
                    <i class="fas fa-trash-alt fa-3x text-danger mb-3 opacity-25"></i>
                    <p class="mb-0">Are you sure you want to delete <b id="deleteUnitName"></b>?<br><small class="text-muted">This cannot be undone.</small></p>
                </div>
                <div class="modal-footer flex-nowrap p-0 border-0">
                    <button type="button" class="btn btn-light w-100 rounded-0" style="padding: 12px;" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger w-100 rounded-0" style="padding: 12px;">Delete</button>
                </div>
            </form>
        </div>
        </div>
    </div>
    
<?php
ob_start();
?>
    <script>
    let unitModal;
    let deleteModal;
    let mapInitialized = false;

    // View Toggling logic
    function setUnitView(view) {
        const gridBtn = document.getElementById('btnGridView');
        const listBtn = document.getElementById('btnListView');
        const container = document.getElementById('unitsGridContainer');

        if (view === 'list') {
            container.classList.add('list-view-active');
            listBtn.classList.add('active');
            gridBtn.classList.remove('active');
        } else {
            container.classList.remove('list-view-active');
            gridBtn.classList.add('active');
            listBtn.classList.remove('active');
        }
        
        localStorage.setItem('bookit_unit_preference', view);
    }

    $(document).ready(function() {
        // Load user's preferred view
        const savedView = localStorage.getItem('bookit_unit_preference') || 'grid';
        setUnitView(savedView);

        unitModal = new bootstrap.Modal(document.getElementById('unitModal'));
        deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));

        // Handle HTML5 validation across Bootstrap tabs
        $('#unitForm').on('submit', function(e) {
            if (!this.checkValidity()) {
                e.preventDefault();
                const firstInvalid = $(this).find(':invalid').first();
                const tabPane = firstInvalid.closest('.tab-pane');
                if (tabPane.length && !tabPane.hasClass('active')) {
                    const tabId = tabPane.attr('id');
                    const tabBtn = $(`button[data-bs-target="#${tabId}"]`);
                    if (tabBtn.length) {
                        const tab = bootstrap.Tab.getInstance(tabBtn[0]) || new bootstrap.Tab(tabBtn[0]);
                        tab.show();
                        setTimeout(() => firstInvalid[0].reportValidity(), 150);
                    }
                }
            }
        });

        // Initialize Map when modal opens. Prefer using existing BookIT.Map if available
        // but fall back to inline Leaflet initialization. Only enable lat/lng inputs
        // and auto-detect via browser geolocation when empty.
        document.getElementById('unitModal').addEventListener('shown.bs.modal', function() {
            if (!mapInitialized) {
                let lat = parseFloat($('#latitude').val());
                let lng = parseFloat($('#longitude').val());

                if (!isFinite(lat) || !isFinite(lng) || (lat === 0 && lng === 0)) {
                    lat = 14.5995; lng = 120.9842;
                }

                // Make inputs editable so hosts can paste exact coords
                $('#latitude, #longitude').prop('readonly', false);

                const tryGeolocation = () => {
                    const latEmpty = !$('#latitude').val() || $('#latitude').val() === '0' || $('#latitude').val() === '';
                    const lngEmpty = !$('#longitude').val() || $('#longitude').val() === '0' || $('#longitude').val() === '';
                    if (latEmpty && lngEmpty && navigator.geolocation) {
                        navigator.geolocation.getCurrentPosition(function(pos) {
                            $('#latitude').val(pos.coords.latitude.toFixed(7));
                            $('#longitude').val(pos.coords.longitude.toFixed(7));
                            // If BookIT.Map provides a setter, use it
                            if (window.BookIT && BookIT.Map && typeof BookIT.Map.setMarker === 'function') {
                                BookIT.Map.setMarker([pos.coords.latitude, pos.coords.longitude]);
                            }
                        }, function() {}, { timeout: 7000 });
                    }
                };

                if (window.BookIT && BookIT.Map && typeof BookIT.Map.init === 'function') {
                    try {
                        BookIT.Map.init('unitMap', { center: [lat, lng], zoom: 15 });
                        if (typeof BookIT.Map.enablePicker === 'function') {
                            BookIT.Map.enablePicker((res) => {
                                $('#latitude').val(parseFloat(res.lat).toFixed(7));
                                $('#longitude').val(parseFloat(res.lng).toFixed(7));
                            }, [lat, lng]);
                        }

                        // Allow manual input to update map if BookIT exposes setters
                        $('#latitude, #longitude').on('change input', function() {
                            const vlat = parseFloat($('#latitude').val());
                            const vlng = parseFloat($('#longitude').val());
                            if (isFinite(vlat) && isFinite(vlng)) {
                                if (typeof BookIT.Map.setMarker === 'function') {
                                    BookIT.Map.setMarker([vlat, vlng]);
                                }
                                if (typeof BookIT.Map.setView === 'function') {
                                    BookIT.Map.setView([vlat, vlng]);
                                }
                            }
                        });

                        tryGeolocation();
                        mapInitialized = true;
                    } catch (e) {
                        console.warn('BookIT.Map initialization failed, falling back to Leaflet:', e);
                        // fall through to leaflet fallback
                    }
                }

                if (!mapInitialized) {
                    // Leaflet fallback (draggable marker + click to select)
                    try {
                        if (window.unitMap && typeof window.unitMap.remove === 'function') {
                            window.unitMap.remove();
                            delete window.unitMap;
                        }
                        if (window.unitMarker) delete window.unitMarker;

                        window.unitMap = L.map('unitMap').setView([lat, lng], 15);
                        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { attribution: '&copy; OpenStreetMap contributors' }).addTo(window.unitMap);
                        window.unitMarker = L.marker([lat, lng], { draggable: true }).addTo(window.unitMap);

                        const updateInputs = (latlng) => {
                            $('#latitude').val(parseFloat(latlng.lat).toFixed(7));
                            $('#longitude').val(parseFloat(latlng.lng).toFixed(7));
                        };

                        window.unitMarker.on('dragend', function(e) { updateInputs(e.target.getLatLng()); });
                        window.unitMap.on('click', function(e) { window.unitMarker.setLatLng(e.latlng); updateInputs(e.latlng); });

                        $('#latitude, #longitude').on('change input', function() {
                            const vlat = parseFloat($('#latitude').val());
                            const vlng = parseFloat($('#longitude').val());
                            if (isFinite(vlat) && isFinite(vlng)) {
                                const ll = L.latLng(vlat, vlng);
                                window.unitMarker.setLatLng(ll);
                                window.unitMap.setView(ll, window.unitMap.getZoom());
                            }
                        });

                                // Debounced geocode when street address changes: auto-fill lat/lng and update map
                                let geocodeTimer = null;
                                $('#streetAddress').on('input', function() {
                                    clearTimeout(geocodeTimer);
                                    const addr = $(this).val();
                                    if (!addr || addr.length < 6) return; // skip short inputs
                                    geocodeTimer = setTimeout(() => {
                                        $.post('../ajax/geocode_address.php', { address: addr })
                                            .done(function(resp) {
                                                if (resp && resp.success) {
                                                    const plat = parseFloat(resp.lat).toFixed(7);
                                                    const plng = parseFloat(resp.lng).toFixed(7);
                                                    $('#latitude').val(plat);
                                                    $('#longitude').val(plng);
                                                    if (window.unitMarker) {
                                                        const ll = L.latLng(parseFloat(plat), parseFloat(plng));
                                                        window.unitMarker.setLatLng(ll);
                                                        window.unitMap.setView(ll, window.unitMap.getZoom());
                                                    } else if (window.BookIT && BookIT.Map && typeof BookIT.Map.setMarker === 'function') {
                                                        BookIT.Map.setMarker([parseFloat(plat), parseFloat(plng)]);
                                                    }
                                                }
                                            }).fail(function() {
                                                // silent fail
                                            });
                                    }, 900); // debounce ~900ms
                                });

                        tryGeolocation();
                        mapInitialized = true;
                    } catch (e) {
                        console.error('Leaflet fallback failed:', e);
                        mapInitialized = true;
                    }
                }
            }
        });
    });

    function openAddUnitModal() {
        $('#unitForm')[0].reset();
        $('#formAction').val('add_unit');
        $('#modalTitle').text('Add New Unit');
        $('#latitude').val('');
        $('#longitude').val('');
        $('#imageGallery').html('<div class="col-12 text-center py-4 text-muted small italic">No images uploaded yet.</div>');
        $('#deleteQueue').empty();
        $('#rejectionAlert').addClass('d-none');
        mapInitialized = false;
        unitModal.show();
    }

    function openEditModal(unitId) {
        fetch(`../ajax/get_unit.php?unit_id=${unitId}`)
            .then(r => r.json())
                        .then(data => {
                if(data.success) {
                    const u = data.unit;
                    $('#unitId').val(unitId);
                    $('#formAction').val('edit_unit');
                    $('#modalTitle').text('Edit: ' + u.unit_name);
                    $('#unitName').val(u.unit_name);
                    $('#branchSelect').val(u.branch_id);
                    $('#streetAddress').val(u.street_address);
                    $('#unitNumber').val(u.unit_number);
                    $('#latitude').val(u.latitude);
                    $('#longitude').val(u.longitude);
                    $('#price').val(u.pricing_type === 'monthly' ? u.price_per_month : u.price_per_night);
                    $('#pricingType').val(u.pricing_type);
                    $('#capacity').val(u.max_occupancy);
                    
                    // New Fields Population
                    $('#unitDesc').val(u.description);
                    $('#propType').val(u.property_type);
                    $('#bedConfig').val(u.bed_config);
                    $('#bedDetails').val(u.bed_details);
                    $('#bathCount').val(Math.round(u.bathroom_count));
                    $('#floorArea').val(u.floor_area);
                    $('#deposit').val(u.security_deposit);
                    $('#bookingType').val(u.booking_type);
                    $('#minStay').val(u.min_stay);
                    $('#maxStay').val(u.max_stay);
                    $('#checkIn').val(u.check_in_time);
                    $('#checkOut').val(u.check_out_time);
                    $('#houseRules').val(u.house_rules);
                    $('#utilityInfo').val(u.utility_info);
                    $('#parkingInfo').val(u.parking_info);
                    $('#visibility').val(u.status_visibility);

                    // Sync New Capacity Fields
                    $('#maxCapacity').val(u.max_capacity);
                    $('#extraGuests').val(u.extra_guests_allowed);
                    $('#extraFee').val(u.extra_guest_fee);

                    // Sync Amenities
                    document.querySelectorAll('[name="amenities[]"]').forEach(cb => {
                        cb.checked = u.amenity_ids.includes(parseInt(cb.value));
                    });

                    // Render Gallery
                    renderGallery(u.images);
                    $('#deleteQueue').empty();

                    // Reset to first tab
                    bootstrap.Tab.getInstance(document.querySelector('#unitTabs button[data-bs-target="#tab-general"]')).show();
                    
                    // Populate rejection alert if applicable
                    if (u.approval_status === 'rejected' && u.rejection_reason) {
                        $('#rejectionAlert').removeClass('d-none');
                        $('#rejectionReasonText').text(u.rejection_reason);
                    } else {
                        $('#rejectionAlert').addClass('d-none');
                    }

                    mapInitialized = false;
                    unitModal.show();
                }
            });
    }

    function renderGallery(images) {
        const container = $('#imageGallery');
        container.empty();
        
        if (!images || images.length === 0) {
            container.html('<div class="col-12 text-center py-4 text-muted small italic">No images uploaded yet.</div>');
            return;
        }

        images.forEach(img => {
            const isPrimary = parseInt(img.is_primary) === 1;
            const col = $(`
                <div class="col-6 col-md-4" id="img-item-${img.image_id}">
                    <div class="card-modern p-0 overflow-hidden position-relative shadow-sm border ${isPrimary ? 'border-primary' : ''}">
                        <img src="../${img.image_path}" class="w-100" style="height: 120px; object-fit: cover;" onerror="this.src='../assets/images/placeholder-unit.jpg'; this.onerror=null;">
                        ${isPrimary ? '<span class="badge bg-primary position-absolute top-0 start-0 m-1">Cover</span>' : ''}
                        <div class="p-2 d-flex gap-1">
                            <button type="button" class="btn btn-xs ${isPrimary ? 'btn-primary disabled' : 'btn-outline-primary'} flex-grow-1 py-1" onclick="setPrimary(${img.image_id})">
                                <i class="fas fa-star"></i>
                            </button>
                            <button type="button" class="btn btn-xs btn-outline-danger py-1" onclick="queueDelete(${img.image_id})">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                        <input type="radio" name="primary_image_id" value="${img.image_id}" ${isPrimary ? 'checked' : ''} class="d-none">
                    </div>
                </div>
            `);
            container.append(col);
        });
    }

    function setPrimary(id) {
        $(`#imageGallery .card-modern`).removeClass('border-primary');
        $(`#imageGallery .btn-primary`).removeClass('btn-primary disabled').addClass('btn-outline-primary');
        $(`#imageGallery .badge`).remove();
        
        const card = $(`#img-item-${id} .card-modern`);
        card.addClass('border-primary');
        card.prepend('<span class="badge bg-primary position-absolute top-0 start-0 m-1">Cover</span>');
        $(`#img-item-${id} .btn-outline-primary`).removeClass('btn-outline-primary').addClass('btn-primary disabled');
        $(`#img-item-${id} input[type="radio"]`).prop('checked', true);
    }

    function queueDelete(id) {
        if (confirm('Remove this image?')) {
            $(`#img-item-${id}`).fadeOut(300, function() {
                $(this).remove();
                $('#deleteQueue').append(`<input type="hidden" name="delete_images[]" value="${id}">`);
                if ($('#imageGallery .col-6').length === 0) {
                    $('#imageGallery').html('<div class="col-12 text-center py-4 text-muted small italic">No images uploaded yet.</div>');
                }
            });
        }
    }

    // Real-time preview for new uploads
    $('#imageInput').on('change', function() {
        const files = this.files;
        if (files.length > 0) {
            // Check if gallery is empty
            if ($('#imageGallery .italic').length > 0) $('#imageGallery').empty();
            
            for (let i = 0; i < files.length; i++) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const tempId = 'new-' + Date.now() + '-' + i;
                    const preview = $(`
                        <div class="col-6 col-md-4 new-upload">
                            <div class="card-modern p-0 overflow-hidden position-relative shadow-sm border border-warning">
                                <img src="${e.target.result}" class="w-100" style="height: 120px; object-fit: cover; opacity: 0.7;">
                                <span class="badge bg-warning text-dark position-absolute top-0 start-0 m-1">New</span>
                                <div class="p-2 text-center">
                                    <small class="text-muted italic" style="font-size: 10px;">Upload pending save</small>
                                </div>
                            </div>
                        </div>
                    `);
                    $('#imageGallery').append(preview);
                }
                reader.readAsDataURL(files[i]);
            }
        }
    });

    function openDeleteConfirm(id, name) {
        $('#deleteUnitId').val(id);
        $('#deleteUnitName').text(name);
        deleteModal.show();
    }
async function resubmitUnit(unitId) {
    const { isConfirmed } = await Swal.fire({
        title: 'Resubmit for Approval?',
        text: 'This will put your unit back in the moderation queue for admin review.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Yes, Resubmit',
        confirmButtonColor: '#10b981'
    });

    if (isConfirmed) {
        Swal.fire({ title: 'Processing...', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
        
        try {
            const response = await fetch('../ajax/resubmit_unit.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: `unit_id=${unitId}`
            });
            const data = await response.json();

            if (data.success) {
                Swal.fire('Success', data.message, 'success').then(() => location.reload());
            } else {
                Swal.fire('Failed', data.message, 'error');
            }
        } catch (e) {
            Swal.fire('Error', 'Communication failed.', 'error');
        }
    }
}
    </script>
<?php
$extra_js = ob_get_clean();
include '../templates/host_layout_footer.php';
?>