<?php
/**
 * BookIT Custom Pricing Approval Dashboard
 * 
 * Features:
 * 1. Global visibility of pending unit pricing adjustments.
 * 2. Administrative Control: Approve or Reject requested rates.
 * 3. Authoritative Sync: Approved rates become live instantly via PricingEngine.
 */

include_once '../includes/session.php';
include_once '../includes/functions.php';
include_once '../config/db.php';
@include_once '../includes/email_integration.php';

checkRole(['admin', 'manager']);

$admin_id = (int)($_SESSION['user_id'] ?? 0);
$message = '';
$error = '';

/**
 * Handle POST Actions (Approve/Reject)
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = sanitize_input($_POST['action'] ?? '');
    $id = (int)($_POST['rule_id'] ?? 0);
    
    try {
        if ($action === 'approve') {
            // Update status and activate
            execute_query(
                "UPDATE unit_pricing_rules SET status = 'approved', is_active = 1 WHERE rule_id = ?",
                [$id]
            );
            
            // Fetch context for notification
            $ctx = get_single_result("
                SELECT pr.*, u.unit_name, u.host_id 
                FROM unit_pricing_rules pr 
                JOIN units u ON pr.unit_id = u.unit_id 
                WHERE pr.rule_id = ?", [$id]);
            
            if ($ctx) {
                $msg = "Your custom pricing for " . $ctx['unit_name'] . " (₱" . number_format($ctx['adjustment_value'], 2) . ") has been approved and is now live.";
                sendNotification($ctx['host_id'], 'Pricing Approved', $msg, 'system', 'info');
                
                // Email
                $host = get_single_result("SELECT email, full_name FROM users WHERE user_id = ?", [$ctx['host_id']]);
                if ($host && !empty($host['email'])) {
                    sendPricingApprovalStatusEmail($ctx['host_id'], $host['email'], $host['full_name'], 'Custom Pricing: ' . $ctx['unit_name'], 'Approved');
                }
            }
            
            $message = 'Pricing rule approved and published.';
            
        } elseif ($action === 'reject') {
            $note = sanitize_input($_POST['admin_note'] ?? '');
            
            execute_query(
                "UPDATE unit_pricing_rules SET status = 'rejected', admin_note = ? WHERE rule_id = ?",
                [$note, $id]
            );
            
            $ctx = get_single_result("
                SELECT pr.*, u.unit_name, u.host_id 
                FROM unit_pricing_rules pr 
                JOIN units u ON pr.unit_id = u.unit_id 
                WHERE pr.rule_id = ?", [$id]);
                
            if ($ctx) {
                $msg = "Your custom pricing request for " . $ctx['unit_name'] . " was declined. Reason: " . $note;
                sendNotification($ctx['host_id'], 'Pricing Declined', $msg, 'system', 'warning');
                
                $host = get_single_result("SELECT email, full_name FROM users WHERE user_id = ?", [$ctx['host_id']]);
                if ($host && !empty($host['email'])) {
                    sendPricingApprovalStatusEmail($ctx['host_id'], $host['email'], $host['full_name'], 'Custom Pricing: ' . $ctx['unit_name'], 'Declined', $note);
                }
            }
            
            $message = 'Pricing adjustment rejected.';
        } elseif ($action === 'approve_addon') {
            $addon_id = (int)($_POST['addon_id'] ?? 0);
            execute_query("UPDATE unit_addons SET status = 'approved', is_active = 1 WHERE addon_id = ?", [$addon_id]);
            
            $ctx = get_single_result("SELECT a.*, u.unit_name, u.host_id FROM unit_addons a JOIN units u ON a.unit_id = u.unit_id WHERE a.addon_id = ?", [$addon_id]);
            if ($ctx) {
                $msg = "Your add-on '" . $ctx['name'] . "' for " . $ctx['unit_name'] . " has been approved and is now live.";
                sendNotification($ctx['host_id'], 'Add-on Approved', $msg, 'system', 'info');
                
                $host = get_single_result("SELECT email, full_name FROM users WHERE user_id = ?", [$ctx['host_id']]);
                if ($host && !empty($host['email'])) {
                    sendPricingApprovalStatusEmail($ctx['host_id'], $host['email'], $host['full_name'], 'Add-on: ' . $ctx['name'], 'Approved');
                }
            }
            $message = 'Add-on approved and published.';
        } elseif ($action === 'reject_addon') {
            $addon_id = (int)($_POST['addon_id'] ?? 0);
            $note = sanitize_input($_POST['admin_note'] ?? '');
            
            execute_query("UPDATE unit_addons SET status = 'rejected', admin_note = ? WHERE addon_id = ?", [$note, $addon_id]);
            
            $ctx = get_single_result("SELECT a.*, u.unit_name, u.host_id FROM unit_addons a JOIN units u ON a.unit_id = u.unit_id WHERE a.addon_id = ?", [$addon_id]);
            if ($ctx) {
                $msg = "Your add-on '" . $ctx['name'] . "' for " . $ctx['unit_name'] . " was declined. Reason: " . $note;
                sendNotification($ctx['host_id'], 'Add-on Declined', $msg, 'system', 'warning');
                
                $host = get_single_result("SELECT email, full_name FROM users WHERE user_id = ?", [$ctx['host_id']]);
                if ($host && !empty($host['email'])) {
                    sendPricingApprovalStatusEmail($ctx['host_id'], $host['email'], $host['full_name'], 'Add-on: ' . $ctx['name'], 'Declined', $note);
                }
            }
            $message = 'Add-on rejected.';
        }
    } catch (Exception $e) {
        $error = "Transaction Failed: " . $e->getMessage();
    }
}

/**
 * Fetch Pending Requests
 */
$sql = "SELECT pr.*, u.unit_name, u.unit_number, u.pricing_type, u.price_per_night, u.price_per_month, h.full_name as host_name
        FROM unit_pricing_rules pr
        JOIN units u ON pr.unit_id = u.unit_id
        JOIN users h ON u.host_id = h.user_id
        WHERE pr.status = 'pending'
        ORDER BY pr.created_at ASC";
$requests = get_multiple_results($sql);

$addons_sql = "SELECT a.*, u.unit_name, h.full_name as host_name 
               FROM unit_addons a 
               JOIN units u ON a.unit_id = u.unit_id 
               JOIN users h ON u.host_id = h.user_id 
               WHERE a.status = 'pending' 
               ORDER BY a.created_at ASC";
$pending_addons = get_multiple_results($addons_sql);

$page_title = 'Pricing & Add-on Approvals';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $page_title; ?> - BookIT Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="../assets/css/sidebar-common.css" rel="stylesheet">
    <link href="../assets/css/admin/admin_dashboard.css" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; background: #f8fafc; margin: 0; }
        .content-wrapper { 
            margin-left: 230px; 
            padding: 40px; 
            min-height: 100vh;
            width: calc(100% - 230px);
            box-sizing: border-box;
        }
        @media (max-width: 1200px) {
            .content-wrapper { margin-left: 210px; width: calc(100% - 210px); }
        }
        @media (max-width: 768px) {
            .content-wrapper { margin-left: 0; width: 100%; padding: 20px; }
        }
        .pricing-card { border: 0; border-radius: 16px; box-shadow: 0 10px 15px -3px rgba(0,0,0,0.05); border: 1px solid rgba(0,0,0,0.05); overflow: hidden; transition: 0.3s; background: white; }
        .pricing-card:hover { transform: translateY(-5px); box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1); }
        .status-ribbon { position: absolute; top: 12px; right: 12px; z-index: 10; }
        .base-rate-box { background: #f8fafc; border-radius: 12px; padding: 12px; border: 1px dashed #e2e8f0; }
        .new-rate-box { background: #f0fdf4; border-radius: 12px; padding: 12px; border: 1px solid #bbf7d0; }
        .bg-soft-primary { background: #eff6ff; color: #3b82f6; }
        .bg-soft-info { background: #f0f9ff; color: #0ea5e9; }

    </style>
</head>
<body>

<div class="d-flex">
    <?php include '../includes/sidebar.php'; ?>
    
    <div class="content-wrapper flex-grow-1">
        <div class="page-header d-flex justify-content-between align-items-center mb-5">
            <div>
                <h1 class="fw-bold text-dark mb-1">Pricing & Add-on Approvals</h1>
                <p class="text-muted"><i class="fas fa-balance-scale-left me-2"></i> Review and authorize custom unit rates and add-ons proposed by hosts.</p>
            </div>
            <div class="d-none d-md-block">
                <span class="badge bg-primary rounded-pill px-4 py-2 shadow-sm"><?php echo count($requests) + count($pending_addons); ?> Pending Requests</span>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success border-0 shadow-sm mb-4 d-flex align-items-center">
                <i class="fas fa-check-circle fs-4 me-3"></i> <div><?php echo $message; ?></div>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="alert alert-danger border-0 shadow-sm mb-4 d-flex align-items-center">
                <i class="fas fa-exclamation-triangle fs-4 me-3"></i> <div><?php echo $error; ?></div>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <?php if (empty($requests)): ?>
                <div class="col-12 text-center py-5">
                    <div class="text-muted mb-4" style="opacity: 0.3;"><i class="fas fa-chess-queen fa-5x"></i></div>
                    <h4 class="fw-bold text-muted">All Clear</h4>
                    <p class="text-secondary">No pricing adjustments are currently awaiting verification.</p>
                </div>
            <?php else: ?>
                <?php foreach ($requests as $r): ?>
                <div class="col-xl-4 col-md-6">
                    <div class="card pricing-card h-100 position-relative">
                        <div class="status-ribbon">
                            <span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i> Under Review</span>
                        </div>
                        
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center gap-3 mb-4">
                                <div class="bg-soft-primary p-3 rounded-3 text-primary">
                                    <i class="fas fa-tag fs-3"></i>
                                </div>
                                <div>
                                    <h5 class="fw-bold mb-0"><?php echo htmlspecialchars($r['unit_name']); ?></h5>
                                    <div class="text-muted small">Host: <?php echo htmlspecialchars($r['host_name']); ?></div>
                                </div>
                            </div>

                            <div class="row mb-4">
                                <div class="col-6">
                                    <div class="base-rate-box">
                                        <small class="text-muted d-block mb-1">Current Base</small>
                                        <span class="fw-bold text-dark">₱<?php echo number_format($r['pricing_type']==='monthly' ? $r['price_per_month'] : $r['price_per_night'], 2); ?></span>
                                    </div>
                                </div>
                                <div class="col-6">
                                    <div class="new-rate-box text-center">
                                        <small class="text-success d-block mb-1">Requested Rate</small>
                                        <span class="fw-bold text-success fs-5">₱<?php echo number_format($r['adjustment_value'], 2); ?></span>
                                    </div>
                                </div>
                            </div>

                            <div class="alert bg-soft-info border-0 p-3 rounded-lg mb-4">
                                <div class="small fw-bold text-info text-uppercase mb-1"><i class="far fa-calendar-check me-1"></i> Validity Period</div>
                                <div class="text-dark small">
                                    <?php echo date('F d, Y', strtotime($r['start_date'])); ?> 
                                    <i class="fas fa-arrow-right mx-2 text-muted px-1"></i> 
                                    <?php echo date('F d, Y', strtotime($r['end_date'])); ?>
                                </div>
                            </div>

                            <div class="d-flex gap-2">
                                <button class="btn btn-outline-danger flex-grow-1 py-2" data-bs-toggle="modal" data-bs-target="#rejectModal<?php echo $r['rule_id']; ?>">
                                    <i class="fas fa-times me-1"></i> Decline
                                </button>
                                <button class="btn btn-primary flex-grow-1 py-2" data-bs-toggle="modal" data-bs-target="#approveModal<?php echo $r['rule_id']; ?>">
                                    <i class="fas fa-check me-1"></i> Authorize
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Approval Modal -->
                <div class="modal fade" id="approveModal<?php echo $r['rule_id']; ?>" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
                            <input type="hidden" name="action" value="approve">
                            <input type="hidden" name="rule_id" value="<?php echo $r['rule_id']; ?>">
                            <div class="modal-header border-0 pb-0 pt-4 px-4">
                                <h5 class="modal-title fw-bold">Confirm Authorization</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body p-4">
                                <p class="text-muted">By approving this, the unit rate for <strong><?php echo htmlspecialchars($r['unit_name']); ?></strong> will be overridden to <strong>₱<?php echo number_format($r['adjustment_value'], 2); ?></strong> for the selected dates.</p>
                                <div class="p-3 bg-light rounded-3 d-flex align-items-center gap-3">
                                    <i class="fas fa-info-circle text-primary fs-3"></i>
                                    <div class="small text-dark">Renter side will update instantly upon confirmation.</div>
                                </div>
                            </div>
                            <div class="modal-footer border-0 p-4">
                                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary px-4">Approve & Publish</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Reject Modal -->
                <div class="modal fade" id="rejectModal<?php echo $r['rule_id']; ?>" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
                            <input type="hidden" name="action" value="reject">
                            <input type="hidden" name="rule_id" value="<?php echo $r['rule_id']; ?>">
                            <div class="modal-header border-0 pb-0 pt-4 px-4">
                                <h5 class="modal-title fw-bold text-danger">Decline Pricing Request</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body p-4">
                                <label class="form-label fw-bold small uppercase text-muted">Internal Note / Feedback for Host</label>
                                <textarea name="admin_note" class="form-control border-0 bg-light p-3" rows="3" placeholder="e.g. This rate is too high for the area..." required></textarea>
                            </div>
                            <div class="modal-footer border-0 p-4">
                                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-danger px-4">Confirm Rejection</button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <h4 class="fw-bold text-dark mb-4 mt-5"><i class="fas fa-puzzle-piece me-2 text-primary"></i> Pending Add-ons</h4>
        <div class="row g-4 mb-5">
            <?php if (empty($pending_addons)): ?>
                <div class="col-12 text-center py-4">
                    <div class="text-muted mb-3" style="opacity: 0.3;"><i class="fas fa-check-circle fa-4x"></i></div>
                    <p class="text-secondary">No add-ons are currently awaiting verification.</p>
                </div>
            <?php else: ?>
                <?php foreach ($pending_addons as $addon): ?>
                <div class="col-xl-4 col-md-6">
                    <div class="card pricing-card h-100 position-relative">
                        <div class="status-ribbon">
                            <span class="badge bg-warning text-dark"><i class="fas fa-clock me-1"></i> Under Review</span>
                        </div>
                        
                        <div class="card-body p-4">
                            <div class="d-flex align-items-center gap-3 mb-4">
                                <div class="bg-soft-info p-3 rounded-3 text-info">
                                    <i class="fas fa-plus-circle fs-3"></i>
                                </div>
                                <div>
                                    <h5 class="fw-bold mb-0"><?php echo htmlspecialchars($addon['name']); ?></h5>
                                    <div class="text-muted small">Unit: <?php echo htmlspecialchars($addon['unit_name']); ?></div>
                                    <div class="text-muted small">Host: <?php echo htmlspecialchars($addon['host_name']); ?></div>
                                </div>
                            </div>

                            <div class="mb-4">
                                <div class="new-rate-box text-center">
                                    <small class="text-success d-block mb-1">Requested Add-on Price</small>
                                    <span class="fw-bold text-success fs-5">₱<?php echo number_format($addon['price'], 2); ?></span>
                                </div>
                            </div>

                            <div class="d-flex gap-2">
                                <button class="btn btn-outline-danger flex-grow-1 py-2" data-bs-toggle="modal" data-bs-target="#rejectAddonModal<?php echo $addon['addon_id']; ?>">
                                    <i class="fas fa-times me-1"></i> Decline
                                </button>
                                <button class="btn btn-primary flex-grow-1 py-2" data-bs-toggle="modal" data-bs-target="#approveAddonModal<?php echo $addon['addon_id']; ?>">
                                    <i class="fas fa-check me-1"></i> Authorize
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Approval Modal (Addon) -->
                <div class="modal fade" id="approveAddonModal<?php echo $addon['addon_id']; ?>" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
                            <input type="hidden" name="action" value="approve_addon">
                            <input type="hidden" name="addon_id" value="<?php echo $addon['addon_id']; ?>">
                            <div class="modal-header border-0 pb-0 pt-4 px-4">
                                <h5 class="modal-title fw-bold">Confirm Authorization</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body p-4">
                                <p class="text-muted">By approving this, the add-on <strong><?php echo htmlspecialchars($addon['name']); ?> (₱<?php echo number_format($addon['price'], 2); ?>)</strong> for <strong><?php echo htmlspecialchars($addon['unit_name']); ?></strong> will become active and available to renters.</p>
                            </div>
                            <div class="modal-footer border-0 p-4">
                                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary px-4">Approve & Publish</button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Reject Modal (Addon) -->
                <div class="modal fade" id="rejectAddonModal<?php echo $addon['addon_id']; ?>" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <form method="POST" class="modal-content border-0 shadow-lg" style="border-radius: 20px;">
                            <input type="hidden" name="action" value="reject_addon">
                            <input type="hidden" name="addon_id" value="<?php echo $addon['addon_id']; ?>">
                            <div class="modal-header border-0 pb-0 pt-4 px-4">
                                <h5 class="modal-title fw-bold text-danger">Decline Add-on Request</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body p-4">
                                <label class="form-label fw-bold small uppercase text-muted">Internal Note / Feedback for Host</label>
                                <textarea name="admin_note" class="form-control border-0 bg-light p-3" rows="3" placeholder="e.g. This seems too expensive, please renegotiate." required></textarea>
                            </div>
                            <div class="modal-footer border-0 p-4">
                                <button type="button" class="btn btn-light px-4" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-danger px-4">Confirm Rejection</button>
                            </div>
                        </form>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

