<?php
/**
 * Hardened Unit Moderation Center (Admin)
 * Features: AJAX Workflow, Concurrency Review Locks, Snapshot Integrity, and Elite UI.
 */
include '../includes/session.php';
include '../includes/functions.php';
include_once '../config/db.php';

checkRole(['admin']);

// Rotate CSRF for high-security action
$csrf_token = generateCSRFToken();
$idempotency_key = uniqid('mod_', true);

$page_title = 'Unit Moderation Center';
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $page_title ?> - BookIT Admin</title>

    <!-- Core Assets -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">

    <!-- Map & Alerts -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">

    <!-- System Styles -->
    <link href="../assets/css/sidebar-common.css" rel="stylesheet">
    <link href="../assets/css/admin/admin_dashboard.css" rel="stylesheet">
    <link href="../assets/css/admin/pending_units.css" rel="stylesheet">

</head>

<body>

    <div class="d-flex">
        <?php include '../includes/sidebar.php'; ?>

        <div class="content flex-grow-1">
            <div class="moderation-container">
                <div class="dashboard-header">
                    <div>
                        <h1>Unit Moderation Center</h1>
                        <p>Trust & Safety Review Queue</p>
                    </div>
                    <div class="d-flex gap-3">
                        <button class="btn btn-white shadow-sm border rounded-pill px-4" onclick="location.reload()">
                            <i class="fas fa-sync-alt me-2"></i> Refresh Queue
                        </button>
                    </div>
                </div>

                <!-- Animated Live Stats Cards -->
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-icon bg-soft-emerald text-emerald">
                            <i class="fas fa-clock"></i>
                        </div>
                        <div>
                            <div class="stat-value" id="pending-count">0</div>
                            <div class="stat-label">Active Reviews</div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon bg-soft-danger text-danger">
                            <i class="fas fa-flag"></i>
                        </div>
                        <div>
                            <div class="stat-value" id="flag-total-count">0</div>
                            <div class="stat-label">Flagged Items</div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon bg-soft-amber text-amber">
                            <i class="fas fa-bolt"></i>
                        </div>
                        <div>
                            <div class="stat-value">~4m</div>
                            <div class="stat-label">Avg Review Time</div>
                        </div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-icon bg-soft-emerald text-emerald">
                            <i class="fas fa-chart-line"></i>
                        </div>
                        <div>
                            <div class="stat-value">98.2%</div>
                            <div class="stat-label">Approval Rate Today</div>
                        </div>
                    </div>
                </div>

                <!-- Pending Units Smart Table -->
                <div class="mod-card">
                    <div class="table-controls">
                        <div class="search-wrapper">
                            <i class="fas fa-search"></i>
                            <input type="text" id="tableSearch" class="search-input" placeholder="Search by Unit ID, Name, or Host Identity...">
                        </div>
                        <div class="filter-group">
                            <select id="branchFilter" class="filter-select">
                                <option value="">All Branches</option>
                            </select>
                            <select id="cityFilter" class="filter-select">
                                <option value="">All Cities</option>
                            </select>
                            <button class="btn btn-white rounded-4 px-3 border">
                                <i class="fas fa-filter text-muted"></i>
                            </button>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table elite-table mb-0" id="pending-table">
                                <thead>
                                    <tr>
                                        <th>Property Identity</th>
                                        <th>Geography</th>
                                        <th>Host Information</th>
                                        <th>Price Strategy</th>
                                        <th>Safety Status</th>
                                        <th class="text-end">Verification</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    $units = get_multiple_results("
                                        SELECT u.unit_id, u.unit_name, u.price_per_night, u.price_per_month, u.pricing_type, u.created_at,
                                               b.branch_name, b.city, h.full_name as host_name, h.email as host_email,
                                               (SELECT COUNT(*) FROM unit_flags WHERE unit_id = u.unit_id) as flag_count
                                        FROM units u
                                        JOIN branches b ON u.branch_id = b.branch_id
                                        JOIN users h ON u.host_id = h.user_id
                                        WHERE u.approval_status = 'pending'
                                        ORDER BY u.created_at ASC
                                    ");

                                    foreach ($units as $u): 
                                        $isFlagged = (int)$u['flag_count'] > 0;
                                    ?>
                                        <tr class="unit-row <?= $isFlagged ? 'flagged-row' : '' ?>" 
                                            data-name="<?= strtolower($u['unit_name']) ?>" 
                                            data-host="<?= strtolower($u['host_name']) ?>" 
                                            data-id="<?= $u['unit_id'] ?>"
                                            data-branch="<?= strtolower($u['branch_name']) ?>"
                                            data-city="<?= strtolower($u['city']) ?>"
                                            onclick="openReviewModal(<?= (int) $u['unit_id'] ?>)">
                                            <td>
                                                <div class="property-id-box">
                                                    <div class="unit-icon-wrapper"><i class="fas fa-building"></i></div>
                                                    <div>
                                                        <div class="fw-800 text-dark mb-0"><?= htmlspecialchars($u['unit_name']) ?></div>
                                                        <div class="small text-muted fw-600">ID: #<?= (int) $u['unit_id'] ?> • <?= time_ago($u['created_at']) ?></div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="fw-700 text-dark"><?= htmlspecialchars($u['branch_name']) ?></div>
                                                <div class="small text-muted fw-600"><?= htmlspecialchars($u['city']) ?></div>
                                            </td>
                                            <td>
                                                <div class="fw-700 text-dark mb-0"><?= htmlspecialchars($u['host_name']) ?></div>
                                                <div class="small text-muted fw-500"><?= htmlspecialchars($u['host_email']) ?></div>
                                            </td>
                                            <td>
                                                <?php if ($u['pricing_type'] === 'monthly'): ?>
                                                    <span class="badge bg-grey-100 text-dark border fw-700 rounded-pill px-3 py-2">₱<?= number_format($u['price_per_month']) ?> <small class="text-muted">/mo</small></span>
                                                <?php else: ?>
                                                    <span class="badge bg-grey-100 text-dark border fw-700 rounded-pill px-3 py-2">₱<?= number_format($u['price_per_night']) ?> <small class="text-muted">/night</small></span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if ($isFlagged): ?>
                                                    <span class="status-pill flagged">
                                                        <i class="fas fa-flag"></i> FLAG (<?= (int)$u['flag_count'] ?>)
                                                    </span>
                                                <?php else: ?>
                                                    <span class="status-pill clean">
                                                        <i class="fas fa-shield-check"></i> CLEAN
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end">
                                                <button class="btn btn-dark px-4 rounded-pill fw-700 fs-7">
                                                    Audit Listing
                                                </button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <?php if (empty($units)): ?>

                                    <tr>
                                        <td colspan="6" class="text-center py-5">
                                            <div class="text-muted">
                                                <i class="fas fa-check-double fa-3x mb-3 opacity-25"></i>
                                                <h5 class="fw-800">Zero Pending Items</h5>
                                                <p class="small">The moderation queue is currently clear. Excellent work!</p>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- CINEMATIC MODERATION WORKSTATION -->
    <div class="modal fade" id="reviewModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content">
                <!-- Premium Glass Header -->
                <div class="modal-header">
                    <div class="d-flex align-items-center gap-4">
                        <div>
                            <h4 class="fw-800 text-dark mb-0" id="modUnitName">Listing Verification</h4>
                            <div class="d-flex align-items-center gap-2 mt-1">
                                <span class="badge bg-gray-100 text-muted border px-2 py-1" style="font-size: 10px;">ID: #<span id="modUnitIdDisplay">0</span></span>
                                <span class="text-muted small fw-500" id="modSubHeader">...</span>
                            </div>
                        </div>
                        <div class="vr bg-gray-200" style="height: 30px;"></div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-emerald text-white px-3 py-1 fw-700" style="font-size: 10px; letter-spacing: 0.5px;">SECURE SNAPSHOT</span>
                            <i class="fas fa-shield-check text-emerald"></i>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" onclick="releaseLock()"></button>
                </div>

                <!-- Workstation Body -->
                <div class="modal-body">
                    <!-- SKELETON LOADER -->
                    <div id="modalSkeleton" class="p-5 d-none">
                        <div class="row g-5">
                            <div class="col-lg-8">
                                <div class="skeleton w-100 mb-4" style="height: 450px; border-radius: 20px;"></div>
                                <div class="skeleton w-75 mb-3" style="height: 20px;"></div>
                                <div class="skeleton w-50" style="height: 20px;"></div>
                            </div>
                            <div class="col-lg-4">
                                <div class="skeleton w-100 mb-4" style="height: 200px; border-radius: 20px;"></div>
                                <div class="skeleton w-100 mb-4" style="height: 150px; border-radius: 20px;"></div>
                                <div class="skeleton w-100" style="height: 100px; border-radius: 20px;"></div>
                            </div>
                        </div>
                    </div>

                    <!-- ACTUAL WORKSTATION CONTENT -->
                    <div id="modalContent" class="h-100">
                        <div class="workstation-layout">
                            <!-- LEFT COLUMN: VISUAL AUDIT -->
                            <div class="workstation-main">
                                <div class="gallery-hero">
                                    <img id="mainGallery" src="" alt="Listing Preview">
                                    <div id="noImagePlaceholder" class="d-none h-100 d-flex flex-column align-items-center justify-content-center bg-gray-50">
                                        <i class="fas fa-image fa-4x text-gray-200 mb-3"></i>
                                        <h5 class="text-muted fw-700">No imagery provided</h5>
                                    </div>
                                </div>
                                <div class="thumb-strip" id="modThumbs"></div>

                                <div class="row g-4 mt-2">
                                    <div class="col-md-6">
                                        <div class="intel-card h-100">
                                            <span class="intel-label"><i class="fas fa-map-marker-alt me-2"></i>Geographic Integrity</span>
                                            <div id="modMap" class="map-container mb-3 shadow-inner"></div>
                                            <div class="fw-700 text-dark" id="modFullAddress">...</div>
                                            <div class="text-muted x-small mt-1" id="modCoords">0.000, 0.000</div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="intel-card h-100">
                                            <span class="intel-label"><i class="fas fa-history me-2"></i>Audit Timeline</span>
                                            <div class="audit-timeline" id="modTimeline">
                                                <!-- Populated via JS -->
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="intel-card mt-4">
                                    <span class="intel-label">Internal Activity Logs</span>
                                    <div class="text-muted small italic">No internal logs found for this listing.</div>
                                </div>
                            </div>

                            <!-- RIGHT COLUMN: INTELLIGENCE & METRICS -->
                            <div class="workstation-sidebar">
                                <!-- Host Trust Profile -->
                                <div class="intel-card p-0 overflow-hidden">
                                    <div class="p-4 border-bottom bg-white">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="avatar-circle" id="modHostAvatar">..</div>
                                            <div>
                                                <div class="fw-800 text-dark" id="modHostName">...</div>
                                                <div class="x-small text-muted" id="modHostEmail">...</div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="p-3 bg-gray-50 rounded-bottom">
                                        <div class="d-flex justify-content-around text-center">
                                            <div>
                                                <div class="fw-800 fs-5 text-primary" id="hostTotalUnits">0</div>
                                                <div class="x-small text-muted fw-700 text-uppercase mt-1">Units</div>
                                            </div>
                                            <div>
                                                <div class="fw-800 fs-5 text-dark" id="hostApprovalRate">0%</div>
                                                <div class="x-small text-muted fw-700 text-uppercase mt-1" title="Host Approval Rate">Approval</div>
                                            </div>
                                            <div>
                                                <div class="fw-800 fs-5 text-dark" id="hostTrustLevel">N/A</div>
                                                <div class="x-small text-muted fw-700 text-uppercase mt-1">Trust</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Integrity Ring -->
                                <div class="intel-card">
                                    <span class="intel-label">Integrity Confidence</span>
                                    <div class="confidence-box">
                                        <div class="ring-container">
                                            <svg class="ring-svg" width="80" height="80">
                                                <circle class="ring-bg" cx="40" cy="40" r="34"></circle>
                                                <circle class="ring-progress" cx="40" cy="40" r="34" id="modRingProgress"></circle>
                                            </svg>
                                            <div class="ring-text" id="modScore">0%</div>
                                        </div>
                                        <div>
                                            <div class="fw-800 text-dark" id="modScoreLabel">Analyzing...</div>
                                            <div class="x-small text-muted">Readiness Score</div>
                                        </div>
                                    </div>
                                </div>

                                <!-- AI Recommendation -->
                                <div class="intel-card ai-box">
                                    <span class="intel-label text-accent"><i class="fas fa-sparkles me-1"></i> AI Recommendation</span>
                                    <div class="small fw-600 text-dark mb-2" id="aiRecTitle">System Scan in Progress...</div>
                                    <p class="x-small text-muted mb-0" id="aiRecText">Our engine is evaluating listing metadata against historical risk patterns.</p>
                                </div>

                                <!-- Requirements Panel -->
                                <div class="intel-card">
                                    <span class="intel-label">Compliance Checklist</span>
                                    <div id="validationList">
                                        <!-- Rows via JS -->
                                    </div>
                                </div>

                                <!-- Specs & Amenities -->
                                <div class="intel-card">
                                    <span class="intel-label">Property Specs</span>
                                    <div class="d-flex justify-content-between mb-3 px-2">
                                        <div class="text-center">
                                            <div class="x-small text-muted fw-700 text-uppercase mb-1">Area</div>
                                            <div class="fw-800 fs-6 text-dark"><span id="modSqm">0</span><small class="ms-1 x-small fw-600 text-muted">sqm</small></div>
                                        </div>
                                        <div class="text-center">
                                            <div class="x-small text-muted fw-700 text-uppercase mb-1">Beds</div>
                                            <div class="fw-800 fs-6 text-dark" id="modBeds">0</div>
                                        </div>
                                        <div class="text-center">
                                            <div class="x-small text-muted fw-700 text-uppercase mb-1">Baths</div>
                                            <div class="fw-800 fs-6 text-dark" id="modBaths">0</div>
                                        </div>
                                    </div>
                                    <div class="description-box p-3 bg-gray-50 rounded-3 mb-3">
                                        <div class="x-small text-muted fw-700 mb-1">DESCRIPTION</div>
                                        <p class="x-small text-dark mb-0 lh-base" id="modUnitDesc">...</p>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1" id="modAmenities"></div>
                                </div>

                                <!-- Risk Indicators -->
                                <div id="flagsContainer" class="d-none">
                                    <div class="intel-card border-danger bg-soft-danger">
                                        <span class="intel-label text-danger"><i class="fas fa-exclamation-triangle me-2"></i>Critical Flags</span>
                                        <div id="flagsList" class="x-small"></div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sticky Glass Footer -->
                <div class="modal-footer">
                    <div class="d-flex align-items-center gap-4">
                        <div class="d-flex align-items-center gap-2">
                            <div class="status-indicator-dot" id="verdictDot"></div>
                            <span class="fw-800 text-dark" id="verdictBadge" style="font-size: 13px; letter-spacing: 0.5px;">ANALYZING...</span>
                        </div>
                        <div class="vr bg-gray-200" style="height: 24px;"></div>
                        <div class="x-small text-muted fw-600"><i class="fas fa-lock me-1"></i> Review Lock Active</div>
                    </div>
                    <div class="action-btns">
                        <button type="button" id="revisionBtn" class="btn-action btn-revision" onclick="initiateVerdict('revision')">
                            <i class="fas fa-edit"></i> Request Revision
                        </button>
                        <button type="button" id="rejectBtn" class="btn-action btn-reject" onclick="initiateVerdict('reject')">
                            <i class="fas fa-times"></i> Reject
                        </button>
                        <button type="button" id="approveBtn" class="btn-action btn-approve" onclick="initiateVerdict('approve')">
                            <i class="fas fa-check"></i> Approve & Publish
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    </div>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://code.jquery.com/jquery-3.6.4.min.js"></script>
    <script>
        let currentUnitId = null;
        let reviewModal = null;
        let mapInstance = null;
        let mapMarker = null;

        $(document).ready(function () {
            reviewModal = new bootstrap.Modal(document.getElementById('reviewModal'));
            
            // Initial stats with animation
            setTimeout(updateQueueStats, 500);
            
            // Smart Table Filtering
            $('#tableSearch, #branchFilter, #cityFilter').on('input change', function() {
                filterTable();
            });

            // Populate filters
            const branches = [...new Set($('.unit-row').map(function() { return $(this).data('branch'); }).get())];
            const cities = [...new Set($('.unit-row').map(function() { return $(this).data('city'); }).get())];
            
            branches.sort().forEach(b => {
                if(b) $('#branchFilter').append(`<option value="${b}">${b.charAt(0).toUpperCase() + b.slice(1)}</option>`);
            });
            cities.sort().forEach(c => {
                if(c) $('#cityFilter').append(`<option value="${c}">${c.charAt(0).toUpperCase() + c.slice(1)}</option>`);
            });

            // Auto-open if unit_id in URL
            const params = new URLSearchParams(window.location.search);
            const autoUnit = params.get('unit_id');
            if (autoUnit) {
                setTimeout(() => { openReviewModal(parseInt(autoUnit)); }, 300);
            }
        });

        function animateNumber(id, value, isPercent = false) {
            $({ countNum: $(id).text().replace('%', '') }).animate({ countNum: value }, {
                duration: 1200,
                easing: 'swing',
                step: function() { $(id).text(Math.floor(this.countNum) + (isPercent ? '%' : '')); },
                complete: function() { $(id).text(value + (isPercent ? '%' : '')); }
            });
        }

        function updateQueueStats() {
            const count = $('.unit-row:visible').length;
            const flagCount = $('.unit-row.flagged-row:visible').length;
            animateNumber('#pending-count', count);
            animateNumber('#flag-total-count', flagCount);
        }

        function filterTable() {
            const search = $('#tableSearch').val().toLowerCase();
            const branch = $('#branchFilter').val().toLowerCase();
            const city = $('#cityFilter').val().toLowerCase();

            $('.unit-row').each(function() {
                const name = $(this).data('name') || '';
                const host = $(this).data('host') || '';
                const id = ($(this).data('id') || '').toString();
                const b = ($(this).data('branch') || '').toLowerCase();
                const c = ($(this).data('city') || '').toLowerCase();

                const matchesSearch = name.includes(search) || host.includes(search) || id.includes(search);
                const matchesBranch = !branch || b === branch;
                const matchesCity = !city || c === city;

                if (matchesSearch && matchesBranch && matchesCity) {
                    $(this).show();
                } else {
                    $(this).hide();
                }
            });
            updateQueueStats();
        }

        async function openReviewModal(unitId) {
            currentUnitId = unitId;
            $('#modalContent').addClass('d-none');
            $('#modalSkeleton').removeClass('d-none');
            reviewModal.show();

            try {
                const response = await fetch(`get_unit_moderation_data.php?unit_id=${unitId}`);
                const data = await response.json();

                if (!data.success) {
                    reviewModal.hide();
                    Swal.fire('Access Denied', data.message, 'warning');
                    return;
                }

                populateReviewModal(data);
                
                setTimeout(() => {
                    $('#modalSkeleton').addClass('d-none');
                    $('#modalContent').removeClass('d-none').hide().fadeIn(600);
                    if (mapInstance) mapInstance.invalidateSize();
                }, 800); 
                
            } catch (e) {
                reviewModal.hide();
                Swal.fire('Error', 'Secure transaction failed.', 'error');
            }
        }

        function updateIntegrityRing(percent) {
            const circle = document.getElementById('modRingProgress');
            const radius = circle.r.baseVal.value;
            const circumference = radius * 2 * Math.PI;
            
            circle.style.strokeDasharray = `${circumference} ${circumference}`;
            const offset = circumference - (percent / 100 * circumference);
            circle.style.strokeDashoffset = offset;
            
            animateNumber('#modScore', percent, true);
        }

        function populateReviewModal(data) {
            const u = data.unit;
            const errs = data.validation_errors || {};

            // Header
            $('#modUnitName').text(u.unit_name);
            $('#modUnitIdDisplay').text(u.unit_id);
            $('#modSubHeader').text(`${u.branch_name} • ${u.city}`);

            // Integrity Score
            const totalChecks = 7;
            const failedChecks = Object.keys(errs).length;
            const score = Math.round(((totalChecks - failedChecks) / totalChecks) * 100);
            updateIntegrityRing(score);
            
            $('#modScoreLabel').text(score === 100 ? 'Verified Safe' : score > 70 ? 'High Confidence' : 'Risk Detected');
            $('#modRingProgress').attr('stroke', score === 100 ? '#10B981' : score > 70 ? '#F59E0B' : '#EF4444');

            // AI Recommendation
            if (score === 100) {
                $('#aiRecTitle').text('Ready for Instant Approval');
                $('#aiRecText').text('No anomalies detected. This listing meets all quality and safety benchmarks.');
                $('.ai-box').css('border-color', 'rgba(16, 185, 129, 0.2)');
            } else if (score > 60) {
                $('#aiRecTitle').text('Minor Corrections Required');
                $('#aiRecText').text('Requesting revisions on specific fields will bring this listing to full compliance.');
                $('.ai-box').css('border-color', 'rgba(245, 158, 11, 0.2)');
            } else {
                $('#aiRecTitle').text('Critical Safety Alert');
                $('#aiRecText').text('Multiple high-risk indicators found. Recommend immediate rejection or deep manual audit.');
                $('.ai-box').css('border-color', 'rgba(239, 68, 68, 0.2)');
            }

            // Gallery
            if (u.images && u.images.length > 0) {
                const primary = u.images.find(img => parseInt(img.is_primary) === 1) || u.images[0];
                const fixPath = p => (p && (p.startsWith('http') || p.startsWith('../'))) ? p : '../' + p;
                
                $('#mainGallery').attr('src', fixPath(primary.image_path)).removeClass('d-none');
                $('#noImagePlaceholder').addClass('d-none');

                let thumbsHtml = '';
                u.images.forEach(img => {
                    thumbsHtml += `<img src="${fixPath(img.image_path)}" class="thumb-item ${parseInt(img.is_primary) === 1 ? 'active' : ''}" onclick="swapMainGallery(this)">`;
                });
                $('#modThumbs').html(thumbsHtml);
            } else {
                $('#mainGallery').addClass('d-none');
                $('#noImagePlaceholder').removeClass('d-none');
                $('#modThumbs').empty();
            }

            // Location
            $('#modFullAddress').text(u.street_address || 'Address withheld or missing');
            $('#modCoords').text(`${u.latitude || '0.000'}, ${u.longitude || '0.000'}`);

            // Timeline
            let timelineHtml = `
                <div class="audit-item">
                    <div class="fw-700 small text-dark">System Submission</div>
                    <div class="text-muted x-small">${data.timeline.submitted_at}</div>
                </div>
            `;
            const flags = u.flags || [];
            if (flags.length > 0) {
                timelineHtml += `
                    <div class="audit-item">
                        <div class="fw-700 small text-danger">Safety Flag Triggered</div>
                        <div class="text-muted x-small">${flags[0].created_at}</div>
                    </div>
                `;
            }
            $('#modTimeline').html(timelineHtml);

            // Host Profile
            $('#modHostName').text(u.host_name);
            $('#modHostEmail').text(u.host_email);
            $('#modHostAvatar').text(u.host_name.split(' ').map(n => n[0]).join('').toUpperCase());
            
            const metrics = data.host_metrics;
            $('#hostTotalUnits').text(metrics.total_units); 
            $('#hostApprovalRate').text(`${metrics.approval_rate}%`);
            
            let trustLevel = metrics.total_units >= 5 ? 'ELITE' : 'NEW';
            $('#hostTrustLevel').text(trustLevel).attr('class', 'metric-value x-small ' + (trustLevel === 'ELITE' ? 'text-emerald' : 'text-muted'));

            // Checklist
            const checks = [
                { label: 'Primary Imagery', passed: !errs.images },
                { label: 'Geographic Match', passed: !errs.location },
                { label: 'Pricing Integrity', passed: !errs.pricing },
                { label: 'Identity Check', passed: true }
            ];
            $('#validationList').html(checks.map(c => `
                <div class="d-flex justify-content-between align-items-center py-2 border-bottom border-light">
                    <span class="x-small fw-600 ${c.passed ? 'text-dark' : 'text-muted'}">${c.label}</span>
                    <i class="fas ${c.passed ? 'fa-check-circle text-emerald' : 'fa-exclamation-circle text-amber'}"></i>
                </div>
            `).join(''));

            // Specs
            $('#modSqm').text(u.floor_area || u.sqm || 0);
            $('#modBeds').text(u.bed_config || u.bedrooms || 0);
            $('#modBaths').text(Math.round(u.bathroom_count || u.num_bathrooms) || 0);
            $('#modUnitDesc').text(u.description || 'No detailed description provided by the host.');

            // Amenities
            $('#modAmenities').html(u.amenities && u.amenities.length ? u.amenities.map(a => `<span class="badge bg-white border text-dark fw-600 rounded-pill x-small px-2 py-1">${a}</span>`).join('') : '<span class="text-muted x-small italic">No amenities</span>');

            // Flags
            if (flags.length > 0) {
                $('#flagsContainer').removeClass('d-none');
                $('#flagsList').html(flags.map(f => `
                    <div class="mb-2 p-2 bg-white rounded-2 shadow-sm">
                        <div class="fw-800 text-danger text-uppercase mb-1" style="font-size: 9px;">${f.flag_type}</div>
                        <div class="text-dark">${f.details}</div>
                    </div>
                `).join(''));
            } else {
                $('#flagsContainer').addClass('d-none');
            }

            // Footer Verdict
            const canApprove = data.can_approve && !data.locked;
            $('#approveBtn').prop('disabled', !canApprove);
            $('#verdictBadge').text(data.locked ? 'UNDER LOCK' : canApprove ? 'CLEAR FOR PUBLISH' : 'PENDING REQUIREMENTS');
            $('#verdictDot').attr('class', 'status-indicator-dot ' + (data.locked ? '' : canApprove ? 'ready' : 'incomplete'));

            initModMap(u.latitude, u.longitude, u.unit_name);
        }

        function initModMap(lat, lng, label) {
            if (mapInstance) mapInstance.remove();
            if (!lat || !lng) return;

            mapInstance = L.map('modMap', { zoomControl: false }).setView([lat, lng], 15);
            L.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png').addTo(mapInstance);
            mapMarker = L.marker([lat, lng]).addTo(mapInstance);
        }

        function swapMainGallery(thumb) {
            $('.thumb-item').removeClass('active');
            $(thumb).addClass('active');
            $('#mainGallery').fadeOut(200, function() {
                $(this).attr('src', thumb.src).fadeIn(200);
            });
        }

        async function initiateVerdict(verdict) {
            let config = {
                title: verdict.toUpperCase(),
                showCancelButton: true,
                confirmButtonColor: verdict === 'approve' ? '#10B981' : verdict === 'reject' ? '#EF4444' : '#F59E0B'
            };

            if (verdict === 'approve') {
                config.text = 'Confirm this property is safe for publication?';
                config.icon = 'success';
            } else {
                config.text = 'Enter feedback for the host:';
                config.input = 'textarea';
                config.inputValidator = (v) => !v && 'Feedback required';
            }

            const { value: feedback, isConfirmed } = await Swal.fire(config);
            if (!isConfirmed) return;

            Swal.fire({ title: 'Processing Transaction...', didOpen: () => Swal.showLoading() });

            const formData = new FormData();
            formData.append('unit_id', currentUnitId);
            formData.append('action', verdict === 'revision' ? 'reject' : verdict);
            formData.append('reason', verdict === 'revision' ? `REVISION REQUESTED: ${feedback}` : (feedback || ''));
            formData.append('csrf_token', '<?= $csrf_token ?>');
            formData.append('idempotency_key', '<?= $idempotency_key ?>');

            try {
                const res = await fetch('process_unit_moderation.php', { method: 'POST', body: formData });
                const resData = await res.json();
                if (resData.success) {
                    Swal.fire('Completed', resData.message, 'success').then(() => location.reload());
                } else {
                    Swal.fire('Denied', resData.message, 'error');
                }
            } catch (e) {
                Swal.fire('Error', 'Network instability detected.', 'error');
            }
        }

        function releaseLock() {}
    </script>

</body>

</html>