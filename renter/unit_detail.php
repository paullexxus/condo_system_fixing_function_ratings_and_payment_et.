<?php
include_once '../includes/functions.php';
include_once '../includes/auth.php';
include_once '../includes/session.php';

$unitId = isset($_GET['unit_id']) ? (int) $_GET['unit_id'] : 0;
$branchId = isset($_GET['branch_id']) ? (int) $_GET['branch_id'] : 0;
$checkIn = isset($_GET['check_in']) ? $_GET['check_in'] : '';
$checkOut = isset($_GET['check_out']) ? $_GET['check_out'] : '';

if ($unitId <= 0) {
    header('Location: reserve_unit.php');
    exit;
}

$unit = get_single_result("SELECT * FROM units WHERE unit_id = ? AND (approval_status = 'approved' OR approval_status IS NULL)", [$unitId]);
if (!$unit) {
    header('Location: reserve_unit.php');
    exit;
}

$branch = get_single_result("SELECT * FROM branches WHERE branch_id = ?", [$unit['branch_id']]);

// Host lookup
$hostName = 'Host';
if (!empty($unit['host_id'])) {
    $host = get_single_result("SELECT full_name FROM users WHERE user_id = ?", [$unit['host_id']]);
    if ($host) $hostName = $host['full_name'];
} elseif (!empty($branch['manager_name'])) {
    $hostName = $branch['manager_name'];
}

$images = get_multiple_results("SELECT image_path FROM unit_images WHERE unit_id = ? ORDER BY is_primary DESC, created_at DESC", [$unitId]);
$main_image = !empty($images) ? '../' . $images[0]['image_path'] : '../assets/images/logo/bookit.png';

$amenities = getUnitAmenities($unitId);
$reviews = get_multiple_results("SELECT r.*, u.full_name FROM reviews r JOIN users u ON r.user_id = u.user_id WHERE r.unit_id = ? AND r.is_approved = 1 ORDER BY r.created_at DESC", [$unitId]);
$unit_addons = get_multiple_results("SELECT * FROM unit_addons WHERE unit_id = ? AND is_active = 1", [$unitId]);
$blackouts = get_multiple_results("SELECT start_date, end_date, reason FROM unit_blackouts WHERE unit_id = ?", [$unitId]);
$pricing_rules = get_multiple_results("SELECT * FROM unit_pricing_rules WHERE unit_id = ? AND is_active = 1", [$unitId]);

$pricing_type = $unit['pricing_type'] ?? 'nightly';
$nightly = in_array($pricing_type, ['nightly', 'daily']) ? (float)($unit['price_per_night'] ?? 0) : (float)($unit['price_per_month'] / 30);
$cleaningFee = (float)($unit['cleaning_fee'] ?? 0);
$serviceFee = (float)($unit['service_fee'] ?? 0);

// Check if user already has a pending reservation for this unit
$userId = $_SESSION['user_id'] ?? 0;
$pendingReservation = null;
if ($userId > 0) {
    $pendingReservation = get_single_result(
        "SELECT reservation_id, hold_expiry FROM reservations 
         WHERE user_id = ? AND unit_id = ? 
         AND status = 'pending' 
         AND payment_status = 'pending'
         AND (hold_expiry IS NULL OR hold_expiry > NOW()) 
         ORDER BY created_at DESC LIMIT 1",
        [$userId, $unitId]
    );
}

$bName = trim($unit['building_name'] ?? '');
$sAddr = trim($unit['street_address'] ?? '');
$buildingStr = !empty($bName) ? $bName : (!empty($sAddr) ? $sAddr : 'Independent Units');

$buildingUnitCount = get_single_result("SELECT COUNT(*) as c FROM units WHERE branch_id = ? AND is_available = 1 AND approval_status = 'approved' AND COALESCE(NULLIF(TRIM(building_name), ''), NULLIF(TRIM(street_address), ''), 'Independent Units') = ?", [$unit['branch_id'], $buildingStr])['c'] ?? 1;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($unit['unit_name'] ?? $unit['unit_type'] . ' #' . $unit['unit_number']); ?> — BookIT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"/>
    <style>
        body { font-family: 'Inter', sans-serif; }
        .map-container { height: 350px; border-radius: 12px; z-index: 10; }
        .legend-dot { width: 10px; height: 10px; border-radius: 50%; display: inline-block; }
        .flatpickr-day.blackout-day, .flatpickr-day.blackout-day.flatpickr-disabled { 
            background: #fee2e2 !important; 
            color: #dc2626 !important; 
            border: 1px solid #fca5a5 !important;
            border-radius: 4px; 
            opacity: 1 !important; 
            cursor: not-allowed !important;
        }
        .flatpickr-day.custom-pricing-day:not(.flatpickr-disabled) {
            background: #e0f2fe !important;
            color: #0284c7 !important;
            border: 1px solid #7dd3fc !important;
            border-radius: 4px;
            font-weight: bold;
        }
    </style>
</head>
<body class="bg-slate-50">
    <!-- Navigation (Simplified for focus) -->
    <nav class="sticky top-0 bg-white border-b z-50 py-4"><div class="max-w-7xl mx-auto px-4 flex justify-between items-center"><a href="../public/index.php"><img src="../assets/images/logo/bookit.png" class="h-10"></a></div></nav>

    <main class="max-w-7xl mx-auto px-4 py-8">
        <!-- Breadcrumbs -->
        <nav class="mb-6 flex" aria-label="Breadcrumb">
            <ol class="inline-flex items-center space-x-1 md:space-x-3">
            <li class="inline-flex items-center">
                <a href="../public/index.php" class="inline-flex items-center text-sm font-medium text-slate-500 hover:text-blue-600">
                <i class="fas fa-home mr-2"></i> Home
                </a>
            </li>
            <li>
                <div class="flex items-center">
                <i class="fas fa-chevron-right text-slate-400 text-xs mx-2"></i>
                <a href="../public/browse_units.php?city=<?php echo urlencode($branch['city']); ?>" class="text-sm font-medium text-slate-500 hover:text-blue-600"><?php echo htmlspecialchars($branch['city']); ?></a>
                </div>
            </li>
            <li>
                <div class="flex items-center">
                <i class="fas fa-chevron-right text-slate-400 text-xs mx-2"></i>
                <a href="../public/browse_units.php?city=<?php echo urlencode($branch['city']); ?>&branch_id=<?php echo $branch['branch_id']; ?>" class="text-sm font-medium text-slate-500 hover:text-blue-600"><?php echo htmlspecialchars($branch['branch_name']); ?></a>
                </div>
            </li>
            <li aria-current="page">
                <div class="flex items-center">
                <i class="fas fa-chevron-right text-slate-400 text-xs mx-2"></i>
                <span class="text-sm font-medium text-slate-800 font-bold"><?php echo htmlspecialchars($unit['unit_name'] ?? $unit['unit_number']); ?></span>
                </div>
            </li>
            </ol>
        </nav>

        <div class="mb-8">
            <h1 class="text-3xl md:text-4xl font-bold mb-2"><?php echo htmlspecialchars($unit['unit_name'] ?? $unit['unit_type'] . ' #' . $unit['unit_number']); ?></h1>
            <div class="flex flex-col md:flex-row md:items-center justify-between text-sm text-slate-600 tracking-tight gap-4">
                <div class="flex items-center gap-4">
                    <span><i class="fas fa-star text-yellow-500 mr-1"></i> <?php echo count($reviews) > 0 ? "4.8" : "New"; ?> (<?php echo count($reviews); ?> reviews)</span>
                    <span class="underline"><i class="fas fa-map-marker-alt text-red-500 mr-1"></i> <?php echo htmlspecialchars($branch['branch_name'] . ', ' . $branch['city']); ?></span>
                </div>
                <div class="flex items-center gap-4">
                    <button class="hover:bg-slate-100 px-3 py-2 rounded-lg transition font-semibold"><i class="far fa-share-square mr-2"></i> Share</button>
                    <button class="hover:bg-slate-100 px-3 py-2 rounded-lg transition font-semibold"><i class="far fa-heart mr-2"></i> Save</button>
                </div>
            </div>
        </div>

        <?php if (count($images) >= 5): ?>
        <div class="grid grid-cols-1 md:grid-cols-4 md:grid-rows-2 gap-2 md:h-[450px] mb-12 rounded-2xl overflow-hidden">
            <div class="md:col-span-2 md:row-span-2 relative group h-64 md:h-auto">
                <img src="../<?php echo $images[0]['image_path']; ?>" class="w-full h-full object-cover transition duration-300 group-hover:brightness-90" loading="eager">
            </div>
            <div class="hidden md:block col-span-1 row-span-1 relative group">
                <img src="../<?php echo $images[1]['image_path']; ?>" class="w-full h-full object-cover transition duration-300 group-hover:brightness-90" loading="lazy">
            </div>
            <div class="hidden md:block col-span-1 row-span-1 relative group">
                <img src="../<?php echo $images[2]['image_path']; ?>" class="w-full h-full object-cover transition duration-300 group-hover:brightness-90" loading="lazy">
            </div>
            <div class="hidden md:block col-span-1 row-span-1 relative group">
                <img src="../<?php echo $images[3]['image_path']; ?>" class="w-full h-full object-cover transition duration-300 group-hover:brightness-90" loading="lazy">
            </div>
            <div class="hidden md:block col-span-1 row-span-1 relative group">
                <img src="../<?php echo $images[4]['image_path']; ?>" class="w-full h-full object-cover transition duration-300 group-hover:brightness-90" loading="lazy">
                <?php if(count($images) > 5): ?>
                <div class="absolute inset-0 bg-black/40 flex items-center justify-center transition duration-300 hover:bg-black/50 cursor-pointer">
                    <span class="text-white font-bold text-lg border-2 border-white px-4 py-2 rounded-lg shadow-lg">Show all <?php echo count($images); ?> photos</span>
                </div>
                <?php endif; ?>
            </div>
        </div>
        <?php else: ?>
        <img id="mainPhoto" src="<?php echo htmlspecialchars($main_image); ?>" class="w-full h-[300px] md:h-[450px] object-cover rounded-2xl shadow-lg mb-12" loading="eager">
        <?php endif; ?>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-12">
            <div class="lg:col-span-2">
                
                <div class="mb-10">
                    <h2 class="text-xl font-bold mb-3">About this unit</h2>
                    <p class="text-slate-700 leading-relaxed"><?php echo nl2br(htmlspecialchars($unit['description'] ?? 'No description.')); ?></p>
                </div>

                <div class="mb-10">
                    <h2 class="text-xl font-bold mb-4">Location</h2>
                    <div id="unitMap" class="map-container shadow-sm border mb-4"></div>
                    <a href="https://www.google.com/maps/dir/?api=1&destination=<?php echo $unit['latitude'].','.$unit['longitude']; ?>" target="_blank" class="inline-block px-6 py-2 border border-slate-300 rounded-full text-slate-700 hover:bg-slate-50 transition"><i class="fas fa-directions mr-2"></i> Get Directions</a>
                            </div>

                <div class="mb-10">
                    <h2 class="text-xl font-bold mb-4">Reviews (<?php echo count($reviews); ?>)</h2>
                    <?php foreach($reviews as $rev): ?>
                        <div class="mb-4 p-4 bg-white rounded-xl shadow-sm border border-slate-100">
                            <div class="flex items-center gap-2 mb-2"><div class="w-8 h-8 bg-slate-200 rounded-full flex items-center justify-center font-bold text-xs"><?php echo substr($rev['full_name'],0,1); ?></div><span class="font-semibold text-sm"><?php echo htmlspecialchars($rev['full_name']); ?></span></div>
                            <p class="text-sm text-slate-700"><?php echo htmlspecialchars($rev['comment']); ?></p>
                        </div>
                    <?php endforeach; if(empty($reviews)) echo '<p class="text-slate-400 italic">No reviews yet.</p>'; ?>
                </div>
            </div>

            <!-- Booking Column -->
            <div class="lg:col-span-1">
                <div class="sticky top-24 bg-white p-6 rounded-2xl border shadow-xl">
                    <div class="flex justify-between items-end mb-6">
                        <div><span class="text-2xl font-bold">₱<?php echo number_format($nightly, 2); ?></span> <span class="text-slate-500">/ night</span></div>
                        <div class="text-xs px-2 py-1 bg-green-100 text-green-700 rounded font-bold"><?php echo $unit['max_occupancy']; ?> Max Guests</div>
                    </div>

                    <?php if ($pendingReservation): ?>
                        <!-- Pending Reservation Flow -->
                        <div class="p-4 mb-4 text-sm text-amber-800 rounded-lg bg-amber-50 border border-amber-200" role="alert">
                            <div class="flex items-center mb-2">
                                <i class="fas fa-clock fa-lg mr-2 text-amber-500"></i>
                                <span class="font-bold text-base">Reservation Pending</span>
                            </div>
                            <p class="mb-3">You already reserved this unit. Complete payment before your hold expires.</p>
                            <a href="payment.php?type=reservation&id=<?php echo $pendingReservation['reservation_id']; ?>" class="block w-full text-center py-3 bg-amber-500 hover:bg-amber-600 text-white font-bold rounded-xl transition shadow-md">
                                Continue Payment
                            </a>
                        </div>
                    <?php elseif (!$unit['is_available']): ?>
                        <div class="p-4 mb-4 text-sm text-red-800 rounded-lg bg-red-50 border border-red-200 text-center" role="alert">
                            <i class="fas fa-ban fa-2x mb-3 text-red-400"></i>
                            <p class="font-bold text-base mb-1">Unit Unavailable</p>
                            <p>This unit is currently disabled or undergoing maintenance.</p>
                        </div>
                    <?php else: ?>
                        <?php if ($buildingUnitCount == 1): ?>
                        <div class="mb-4 bg-orange-100 text-orange-800 px-4 py-2 rounded-lg text-sm font-bold flex items-center">
                            <i class="fas fa-fire mr-2 text-orange-600"></i> This is the last available unit in this building!
                        </div>
                        <?php endif; ?>
                        <!-- Booking Flow -->
                        <form id="booking-form" action="booking_summary.php" method="POST" class="space-y-4">
                            <input type="hidden" name="unit_id" value="<?php echo $unitId; ?>">
                            <input type="hidden" name="branch_id" value="<?php echo $branch['branch_id']; ?>">
                            <input type="hidden" name="action_type" id="action_type" value="book">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            
                            <div class="grid grid-cols-2 gap-2">
                                <div><label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Check-in</label><input type="text" id="checkin" name="check_in_date" class="w-full p-2 border rounded-lg text-sm" value="<?php echo $checkIn; ?>" required placeholder="Select date"></div>
                                <div><label class="block text-[10px] font-bold text-slate-500 uppercase mb-1">Check-out</label><input type="text" id="checkout" name="check_out_date" class="w-full p-2 border rounded-lg text-sm" value="<?php echo $checkOut; ?>" required placeholder="Select date"></div>
                            </div>

                            <?php if (!empty($unit_addons)): ?>
                            <div class="py-2">
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-2">Available Add-ons <span class="text-blue-500">(Requires Approval)</span></label>
                                <div class="space-y-2">
                                    <?php foreach($unit_addons as $addon): ?>
                                    <label class="flex items-center justify-between p-2 rounded-lg border border-slate-100 hover:bg-slate-50 cursor-pointer transition">
                                        <div class="flex items-center gap-2">
                                            <input type="checkbox" name="addon_ids[]" value="<?php echo $addon['addon_id']; ?>" class="addon-checkbox w-4 h-4 text-blue-600">
                                            <div>
                                                <span class="text-xs text-slate-700 font-medium block"><?php echo htmlspecialchars($addon['name']); ?></span>
                                                <span class="text-[9px] text-orange-500 font-bold uppercase"><i class="fas fa-user-shield mr-1"></i> Admin Approved Only</span>
                                            </div>
                                        </div>
                                        <span class="text-xs font-bold text-slate-500">₱<?php echo number_format($addon['price'], 0); ?></span>
                                    </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                            <?php endif; ?>

                            <!-- Promo Code Input -->
                            <div class="py-2 border-t border-dashed mt-2 pt-3">
                                <label class="block text-[10px] font-bold text-slate-500 uppercase mb-2">Promo Code</label>
                                <div class="flex gap-2">
                                    <input type="text" id="promo_code" name="promo_code" class="w-full p-2 border rounded-lg text-sm uppercase" placeholder="Enter code">
                                    <button type="button" id="apply-promo-btn" class="px-4 py-2 bg-slate-800 text-white rounded-lg text-sm font-bold hover:bg-slate-900 transition">Apply</button>
                                </div>
                                <div id="promo-message" class="text-xs mt-1 hidden font-medium"></div>
                            </div>

                            <div class="py-3 border-t border-b border-dashed space-y-2">
                                <!-- Placeholder -->
                                <div id="pricing-placeholder" class="text-center py-4">
                                    <p class="text-sm text-slate-500 italic">Select stay dates to calculate total price</p>
                                </div>

                                <!-- Pricing Details (Hidden by default) -->
                                <div id="pricing-details" class="hidden space-y-2">
                                    <div class="flex justify-between text-sm"><span>Stay Duration</span> <span id="nights-count" class="text-slate-500">0 nights</span></div>
                                    <div class="flex justify-between text-sm"><span>Accommodation</span> <span id="subtotal" class="font-medium">₱0.00</span></div>
                                    <div id="addons-summary-row" class="hidden flex justify-between text-sm"><span>Add-ons</span> <span id="addons-total" class="font-medium text-green-600">+₱0.00</span></div>
                                    <div class="flex justify-between text-sm"><span>Cleaning & Service</span> <span id="fees" class="text-slate-500">₱<?php echo number_format($cleaningFee + $serviceFee, 2); ?></span></div>
                                    <div id="discount-row" class="hidden flex justify-between text-sm font-semibold text-green-600"><span>Discount</span> <span id="discount-total">-₱0.00</span></div>
                                    <div class="flex justify-between font-bold pt-2 text-xl border-t border-slate-100"><span>Total</span> <span id="total" class="text-blue-600">₱0.00</span></div>
                                </div>
                            </div>

                            <!-- Error Message Container -->
                            <div id="booking-error" class="hidden p-3 bg-red-50 border border-red-200 rounded-lg text-red-600 text-xs font-medium"></div>

                            <div class="space-y-3 pt-2">
                                <button type="button" id="instant-book-btn" disabled onclick="submitForm('book')" class="w-full py-4 bg-slate-400 text-white rounded-xl font-bold cursor-not-allowed transition shadow-lg opacity-60 flex items-center justify-center gap-2">
                                    <span class="btn-text">Instant Book (Pay Now)</span>
                                    <i class="btn-spinner fas fa-circle-notch fa-spin hidden"></i>
                                </button>
                                
                                <button type="button" id="reserve-btn" disabled onclick="submitForm('reserve')" class="w-full py-3 bg-slate-200 text-slate-400 rounded-xl font-bold cursor-not-allowed transition opacity-60 flex items-center justify-center gap-2 border border-slate-300">
                                    <span class="btn-text">Reserve Unit (10 Min Hold)</span>
                                    <i class="btn-spinner fas fa-circle-notch fa-spin hidden"></i>
                                </button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </main>

    <!-- Modern Mapping Infrastructure -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="../assets/js/map.js?v=<?php echo time(); ?>"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script>
        // Metadata for validation
        const unitMetadata = {
            id: <?php echo $unitId; ?>,
            minStay: <?php echo (int)($unit['min_stay'] ?? 1); ?>,
            maxStay: <?php echo (int)($unit['max_stay'] ?? 30); ?>
        };

        const fixedFees = <?php echo $cleaningFee + $serviceFee; ?>;
        const blackouts = <?php echo json_encode($blackouts); ?>;
        const blackoutRanges = blackouts.map(b => ({ from: b.start_date, to: b.end_date }));
        const pricingRules = <?php echo json_encode($pricing_rules); ?>;

        // UI Control helpers
        const setUIState = (loading = false, error = null) => {
            const btnReserve = document.getElementById('reserve-btn');
            const btnInstant = document.getElementById('instant-book-btn');
            const errorBox = document.getElementById('booking-error');
            const placeholder = document.getElementById('pricing-placeholder');
            const details = document.getElementById('pricing-details');

            if (loading) {
                if(btnReserve) { btnReserve.disabled = true; btnReserve.classList.add('opacity-60', 'cursor-not-allowed'); btnReserve.querySelector('.btn-spinner').classList.remove('hidden'); btnReserve.querySelector('.btn-text').textContent = 'Calculating...'; }
                if(btnInstant) { btnInstant.disabled = true; btnInstant.classList.add('opacity-60', 'cursor-not-allowed'); btnInstant.querySelector('.btn-spinner').classList.remove('hidden'); btnInstant.querySelector('.btn-text').textContent = 'Calculating...'; }
                if(errorBox) errorBox.classList.add('hidden');
            } else {
                if(btnReserve) { btnReserve.querySelector('.btn-spinner').classList.add('hidden'); btnReserve.querySelector('.btn-text').textContent = 'Reserve Unit (10 Min Hold)'; }
                if(btnInstant) { btnInstant.querySelector('.btn-spinner').classList.add('hidden'); btnInstant.querySelector('.btn-text').textContent = 'Instant Book (Pay Now)'; }
                
                if (error) {
                    if(errorBox) { errorBox.textContent = error; errorBox.classList.remove('hidden'); }
                    if(btnReserve) { btnReserve.disabled = true; btnReserve.classList.add('opacity-60', 'cursor-not-allowed'); }
                    if(btnInstant) { btnInstant.disabled = true; btnInstant.classList.add('opacity-60', 'cursor-not-allowed'); }
                    if(details) details.classList.add('hidden');
                    if(placeholder) placeholder.classList.remove('hidden');
                } else {
                    if(btnReserve) { btnReserve.disabled = false; btnReserve.classList.remove('opacity-60', 'cursor-not-allowed'); }
                    if(btnInstant) { btnInstant.disabled = false; btnInstant.classList.remove('opacity-60', 'cursor-not-allowed'); }
                }
            }
        };

        const submitForm = (action) => {
            document.getElementById('action_type').value = action;
            const form = document.getElementById('booking-form');
            if (action === 'reserve') {
                form.action = 'process_reservation.php';
            } else {
                form.action = 'booking_summary.php';
            }
            form.submit();
        };

        // Abort controller for debouncing/cancellation
        let priceRequestController = null;

        const updatePrices = async () => {
            const inDate = document.getElementById('checkin').value;
            const outDate = document.getElementById('checkout').value;
            const selectedAddons = Array.from(document.querySelectorAll('.addon-checkbox:checked')).map(cb => cb.value);
            const promoCode = document.getElementById('promo_code') ? document.getElementById('promo_code').value.trim() : '';

            if(!inDate || !outDate) {
                setUIState(false, null);
                document.getElementById('pricing-details').classList.add('hidden');
                document.getElementById('pricing-placeholder').classList.remove('hidden');
                return;
            }

            // Cancel any pending request
            if (priceRequestController) priceRequestController.abort();
            priceRequestController = new AbortController();

            setUIState(true);

            try {
                const response = await fetch('../ajax/calculate_price.php', {
                    method: 'POST',
                    signal: priceRequestController.signal,
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        unit_id: unitMetadata.id,
                        check_in_date: inDate,
                        check_out_date: outDate,
                        addon_ids: selectedAddons,
                        promo_code: promoCode
                    })
                });
                const data = await response.json();

                if(data.success) {
                    // Check against metadata constraints
                    if (data.nights < unitMetadata.minStay) {
                        throw new Error(`Minimum stay is ${unitMetadata.minStay} night${unitMetadata.minStay > 1 ? 's' : ''}`);
                    }
                    if (data.nights > unitMetadata.maxStay) {
                        throw new Error(`Maximum stay is ${unitMetadata.maxStay} night${unitMetadata.maxStay > 1 ? 's' : ''}`);
                    }

                    // Update UI elements
                    document.getElementById('nights-count').textContent = data.nights + ' night' + (data.nights > 1 ? 's' : '');
                    document.getElementById('subtotal').textContent = '₱' + data.subtotal.toLocaleString(undefined, {minimumFractionDigits: 2});
                    
                    if(data.addons_total > 0) {
                        document.getElementById('addons-summary-row').classList.remove('hidden');
                        document.getElementById('addons-total').textContent = '+₱' + data.addons_total.toLocaleString(undefined, {minimumFractionDigits: 2});
                    } else {
                        document.getElementById('addons-summary-row').classList.add('hidden');
                    }

                    if(data.discount > 0) {
                        document.getElementById('discount-row').classList.remove('hidden');
                        document.getElementById('discount-total').textContent = '-₱' + data.discount.toLocaleString(undefined, {minimumFractionDigits: 2});
                        if (promoCode) {
                            const pMsg = document.getElementById('promo-message');
                            pMsg.textContent = "Promo code applied successfully!";
                            pMsg.className = "text-xs mt-1 font-medium text-green-600";
                        }
                    } else {
                        document.getElementById('discount-row').classList.add('hidden');
                        if (promoCode) {
                            const pMsg = document.getElementById('promo-message');
                            pMsg.textContent = "Invalid or inapplicable promo code.";
                            pMsg.className = "text-xs mt-1 font-medium text-red-600";
                        } else {
                            document.getElementById('promo-message').classList.add('hidden');
                        }
                    }

                    document.getElementById('total').textContent = '₱' + data.total.toLocaleString(undefined, {minimumFractionDigits: 2});

                    // Reveal pricing and enable button
                    document.getElementById('pricing-placeholder').classList.add('hidden');
                    document.getElementById('pricing-details').classList.remove('hidden');
                    
                    const btnInstant = document.getElementById('instant-book-btn');
                    const btnReserve = document.getElementById('reserve-btn');
                    
                    if(btnInstant) {
                        btnInstant.disabled = false;
                        btnInstant.classList.remove('bg-slate-400', 'opacity-60', 'cursor-not-allowed');
                        btnInstant.classList.add('bg-blue-600', 'hover:bg-blue-700', 'btn-active-shadow');
                    }
                    if(btnReserve) {
                        btnReserve.disabled = false;
                        btnReserve.classList.remove('opacity-60', 'cursor-not-allowed');
                        btnReserve.classList.add('hover:bg-slate-300');
                    }
                    
                    setUIState(false, null);
                } else {
                    throw new Error(data.error || "Failed to calculate price");
                }
            } catch (e) { 
                if (e.name === 'AbortError') return;
                console.error("Price update failed", e);
                setUIState(false, e.message);
            }
        };

        // Initialize Callbacks
        document.querySelectorAll('.addon-checkbox').forEach(cb => cb.addEventListener('change', updatePrices));
        if(document.getElementById('apply-promo-btn')) {
            document.getElementById('apply-promo-btn').addEventListener('click', updatePrices);
        }

        const onDayCreateBlackout = function(dObj, dStr, fp, dayElem) {
            const d = dayElem.dateObj;
            const year = d.getFullYear();
            const month = String(d.getMonth() + 1).padStart(2, '0');
            const day = String(d.getDate()).padStart(2, '0');
            const dateStr = `${year}-${month}-${day}`;
            
            const block = blackouts.find(b => dateStr >= b.start_date && dateStr <= b.end_date);
            if(block) {
                dayElem.classList.add('blackout-day');
                dayElem.title = block.reason ? block.reason : 'Blocked Date';
                return;
            }

            const rule = pricingRules.find(r => dateStr >= r.start_date && dateStr <= r.end_date);
            if(rule) {
                dayElem.classList.add('custom-pricing-day');
                dayElem.title = 'Custom Rate: ₱' + parseFloat(rule.adjustment_value).toFixed(2);
            }
        };

        const fpIn = flatpickr("#checkin", { 
            minDate: "today", 
            disable: blackoutRanges,
            dateFormat: "Y-m-d",
            onDayCreate: onDayCreateBlackout,
            onChange: (sd) => { 
                if (sd[0]) {
                    const nextDay = new Date(sd[0]);
                    nextDay.setDate(nextDay.getDate() + 1);
                    fpOut.set('minDate', nextDay);
                }
                updatePrices(); 
            } 
        });
        const fpOut = flatpickr("#checkout", { 
            minDate: "today", 
            disable: blackoutRanges,
            dateFormat: "Y-m-d",
            onDayCreate: onDayCreateBlackout,
            onChange: updatePrices 
        });

        // Add some CSS for the active button shadow dynamically
        const style = document.createElement('style');
        style.innerHTML = '.btn-active-shadow { shadow-lg shadow-blue-200; }';
        document.head.appendChild(style);
        
        if (document.getElementById('checkin').value) updatePrices();
    </script>

    <!-- Mobile Sticky Book Button -->
    <div class="lg:hidden fixed bottom-0 left-0 right-0 bg-white border-t p-4 flex justify-between items-center z-40 shadow-2xl">
        <div>
            <div class="font-bold text-lg">₱<?php echo number_format($nightly, 2); ?> <span class="text-sm font-normal text-slate-500">/ night</span></div>
            <div class="text-xs text-slate-500 font-medium"><?php echo $checkIn && $checkOut ? "$checkIn - $checkOut" : 'Select dates'; ?></div>
        </div>
        <button onclick="document.getElementById('booking-form').scrollIntoView({behavior: 'smooth', block: 'center'})" class="px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl shadow-lg transition">Reserve</button>
    </div>
</body>
</html>