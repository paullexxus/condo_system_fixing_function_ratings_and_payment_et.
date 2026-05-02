<?php
/**
 * BookIT Amenity Dispatch System - Host Control Panel
 * 
 * Allows hosts to review and approve/reject paid amenity requests.
 * Production-grade safeguards included: Idempotency, Race Condition Fixes, and Audit Trails.
 */

include '../includes/session.php';
include '../includes/functions.php';
include_once '../config/db.php';
include_once '../includes/auth.php';

checkRole(['host', 'manager']);

$host_id = $_SESSION['user_id'];
$message = '';
$error = '';
$csrf_token = generateCSRFToken();

// Handle Decisions (Approve/Reject)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (!isset($_POST['csrf_token']) || !verifyCSRFToken($_POST['csrf_token'])) {
        $error = "Security validation failed.";
    } else {
        $requestId = (int)$_POST['request_id'];
        $action = $_POST['action']; // 'approve' or 'reject'
        $idempotencyKey = $_POST['idempotency_key'] ?? '';
        
        // 1. Idempotency Protection
        if (checkIdempotency($idempotencyKey, 'amenity_decision')) {
            $error = "This request has already been processed.";
        } else {
            // 2. Race Condition Prevention & Permission Check
            // Verify this request belongs to one of the host's units
            $request = get_single_result("
                SELECT ar.*, r.user_id as renter_id, u.unit_name, a.name as amenity_name 
                FROM amenity_requests ar
                JOIN reservations r ON ar.booking_id = r.reservation_id
                JOIN units u ON r.unit_id = u.unit_id
                JOIN amenities a ON ar.amenity_id = a.id
                WHERE ar.id = ? AND u.host_id = ? AND ar.status = 'pending'
            ", [$requestId, $host_id]);

            if ($request) {
                $newStatus = ($action === 'approve') ? 'approved' : 'rejected';
                
                $conn->begin_transaction();
                try {
                    // Update Request Status
                    $updateSql = "UPDATE amenity_requests SET status = ?, decided_by = ?, decided_at = NOW() WHERE id = ? AND status = 'pending'";
                    if (execute_query($updateSql, [$newStatus, $host_id, $requestId])) {
                        
                        // 3. Financial Recalculation (Authoritative)
                        recalculateBookingTotal($request['booking_id']);
                        
                        // 4. Detailed Audit Logging
                        logAudit(
                            $host_id,
                            'amenity_' . $newStatus,
                            'amenity_request',
                            $requestId,
                            "Amenity: {$request['amenity_name']} | Booking ID: {$request['booking_id']}",
                            'pending',
                            $newStatus
                        );

                        // 5. Notification Integration
                        $notifMsg = ($action === 'approve') ? "Your add-on '{$request['amenity_name']}' has been approved." : "Your add-on '{$request['amenity_name']}' was rejected.";
                        sendNotification($request['renter_id'], 'amenity_' . $newStatus, $notifMsg, 'booking', 'system');
                        
                        // 6. Cache Invalidation
                        clearSystemCache('dashboard_%');

                        $conn->commit();
                        $message = "Request successfully " . $newStatus . ".";
                    } else {
                        throw new Exception("Update failed or request already processed.");
                    }
                } catch (Exception $e) {
                    $conn->rollback();
                    $error = "System error: " . $e->getMessage();
                }
            } else {
                $error = "Request not found, already processed, or unauthorized.";
            }
        }
    }
}

// Fetch Pending Requests for this host
$pending_requests = get_multiple_results("
    SELECT ar.*, r.reservation_id, r.check_in_date, r.check_out_date, u.unit_name, u.unit_number, rs.full_name as renter_name, a.name as amenity_name
    FROM amenity_requests ar
    JOIN reservations r ON ar.booking_id = r.reservation_id
    JOIN units u ON r.unit_id = u.unit_id
    JOIN users rs ON r.user_id = rs.user_id
    JOIN amenities a ON ar.amenity_id = a.id
    WHERE u.host_id = ? AND ar.status = 'pending'
    ORDER BY ar.created_at ASC
", [$host_id]);

$page_title = 'Amenity Dispatch';
include '../templates/host_layout_header.php';
?>

<div class="container-fluid px-4 py-4">
    <div class="row mb-4">
        <div class="col">
            <h1 class="h3"><i class="fas fa-user-shield text-info me-2"></i>Amenity Dispatch System</h1>
            <p class="text-muted">Review and approve paid add-ons requested by renters.</p>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="fas fa-check-circle me-2"></i><?php echo $message; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i><?php echo $error; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card shadow-sm border-0 rounded-3 overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="bg-light">
                    <tr>
                        <th class="ps-4">Amenity</th>
                        <th>Renter</th>
                        <th>Property</th>
                        <th>Stay Period</th>
                        <th>Price</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($pending_requests)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                <i class="fas fa-clipboard-list fa-3x mb-3 opacity-25"></i>
                                <p>No pending amenity requests found.</p>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($pending_requests as $req): ?>
                            <tr>
                                <td class="ps-4">
                                    <div class="fw-bold"><?php echo htmlspecialchars($req['amenity_name']); ?></div>
                                    <small class="text-muted">Requested: <?php echo date('M d, H:i', strtotime($req['created_at'])); ?></small>
                                </td>
                                <td><?php echo htmlspecialchars($req['renter_name']); ?></td>
                                <td>
                                    <div><?php echo htmlspecialchars($req['unit_name']); ?></div>
                                    <small class="text-muted">Unit <?php echo $req['unit_number']; ?></small>
                                </td>
                                <td>
                                    <small><?php echo date('M d', strtotime($req['check_in_date'])); ?> - <?php echo date('M d', strtotime($req['check_out_date'])); ?></small>
                                </td>
                                <td>
                                    <span class="fw-bold">₱<?php echo number_format($req['price'], 2); ?></span>
                                </td>
                                <td class="text-end pe-4">
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?php echo $csrf_token; ?>">
                                        <input type="hidden" name="request_id" value="<?php echo $req['id']; ?>">
                                        <input type="hidden" name="idempotency_key" value="<?php echo bin2hex(random_bytes(16)); ?>">
                                        
                                        <button type="submit" name="action" value="approve" class="btn btn-sm btn-success rounded-pill px-3 me-2">
                                            <i class="fas fa-check me-1"></i> Approve
                                        </button>
                                        <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-danger rounded-pill px-3">
                                            <i class="fas fa-times me-1"></i> Reject
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php 
$extra_js = "";
include '../templates/host_layout_footer.php'; 
?>
