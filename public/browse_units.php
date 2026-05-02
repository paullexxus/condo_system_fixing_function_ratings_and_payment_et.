<?php
// Browse Units - High-End Real Estate Interface
// Dynamic property listing with split-screen layout, filtering, and map integration

include '../includes/public_session.php';
include '../includes/functions.php';
include '../includes/auth.php';

// Get all active branches
$branches = getAllBranches();

// Initialize variables
$selectedBranch = isset($_GET['branch_id']) ? (int)$_GET['branch_id'] : null;
$selectedCity = isset($_GET['city']) ? trim((string)$_GET['city']) : null;
$priceMin = isset($_GET['price_min']) ? (int)$_GET['price_min'] : null;
$priceMax = isset($_GET['price_max']) ? (int)$_GET['price_max'] : null;
$propertyType = isset($_GET['property_type']) ? $_GET['property_type'] : null;
$bedrooms = isset($_GET['bedrooms']) ? (int)$_GET['bedrooms'] : null;
$checkIn = isset($_GET['check_in']) ? trim((string)$_GET['check_in']) : '';
$checkOut = isset($_GET['check_out']) ? trim((string)$_GET['check_out']) : '';
$guests = isset($_GET['guests']) ? (int)$_GET['guests'] : null;

// Search Abuse Protection (Phase 4.3 Hardening)
$is_searching = !empty($_GET);
$throttled = false;
if ($is_searching) {
    $abuse_check = checkAbuse('search');
    if (!$abuse_check['allowed']) {
        $throttled = true;
    }
}

// If search came from homepage without branch or city selection,
// auto-select first city.
if (!$selectedBranch && !$selectedCity && $checkIn !== '' && $checkOut !== '') {
    $defaultCity = get_single_result(
        "SELECT b.city
         FROM branches b
         JOIN units u ON u.branch_id = b.branch_id
         WHERE b.is_active = 1
         AND u.is_available = 1
         AND u.approval_status = 'approved'
         ORDER BY b.city ASC
         LIMIT 1"
    );

    if (!empty($defaultCity['city'])) {
        $qs = $_GET;
        $qs['city'] = $defaultCity['city'];
        header('Location: browse_units.php?' . http_build_query($qs));
        exit;
    }
}

$availableUnits = [];
$branchDetails = null;
$unitCount = 0;
$unitsForMap = [];

if ($selectedBranch || $selectedCity) {
    if ($selectedBranch) {
        $branchDetails = getBranchById($selectedBranch);
        $branchAmenities = getBranchAmenities($selectedBranch);
        $amenityNames = array_map(function($a) { return $a['amenity_name']; }, $branchAmenities);
    } else {
        $branchDetails = ['city' => $selectedCity, 'branch_name' => $selectedCity . ' Properties'];
        $amenityNames = [];
    }
    
    $userId = isLoggedIn() ? (int)$_SESSION['user_id'] : 0;
    
    // Build dynamic SQL with filters
    $sql = "SELECT u.*, b.branch_name, b.address as branch_address, b.city as branch_city, b.latitude as branch_lat, b.longitude as branch_lng, b.host_id as branch_host_id,
                   (SELECT COUNT(*) FROM save_units su WHERE su.unit_id = u.unit_id) as heart_count,
                   (SELECT COUNT(*) FROM save_units su2 WHERE su2.unit_id = u.unit_id AND su2.user_id = ?) as is_saved
            FROM units u 
            JOIN branches b ON u.branch_id = b.branch_id 
            WHERE u.is_available = 1
            AND u.approval_status = 'approved'";
    $params = [$userId];
    
    if ($selectedBranch) {
        $sql .= " AND u.branch_id = ?";
        $params[] = $selectedBranch;
    } else if ($selectedCity) {
        $sql .= " AND b.city = ?";
        $params[] = $selectedCity;
    }
    
    // Add filters
    if ($priceMin) {
        $sql .= " AND IF(u.pricing_type IN ('nightly', 'daily'), u.price_per_night * 30, u.price_per_month) >= ?";
        $params[] = $priceMin;
    }
    if ($priceMax) {
        $sql .= " AND (
            (u.pricing_type IN ('nightly', 'daily') AND u.price_per_night <= ?) OR 
            (u.pricing_type = 'monthly' AND u.price_per_month <= (? * 30))
        )";
        $params[] = $priceMax;
        $params[] = $priceMax;
    }
    if ($propertyType) {
        $sql .= " AND u.unit_type = ?";
        $params[] = $propertyType;
    }
    if ($bedrooms) {
        $sql .= " AND (u.num_beds = ? OR u.num_beds >= ?)";
        $params[] = $bedrooms;
        $params[] = $bedrooms;
    }
    if ($guests > 1) {
        $sql .= " AND u.max_occupancy >= ?";
        $params[] = $guests;
    }
    
    $sql .= " ORDER BY heart_count DESC, u.created_at DESC";
    $availableUnits = get_multiple_results($sql, $params);
    $unitCount = count($availableUnits);
    
    // Prepare units data for map - Every unit included for cinematic modal
    if (!empty($availableUnits)) {
        foreach ($availableUnits as $u) {
            $lat = !empty($u['latitude']) ? (float)$u['latitude'] : (float)($u['branch_lat'] ?? 0);
            $lng = !empty($u['longitude']) ? (float)$u['longitude'] : (float)($u['branch_lng'] ?? 0);
            
            // Fetch images for each unit
            $unit_images = get_multiple_results("SELECT image_path FROM unit_images WHERE unit_id = ? ORDER BY is_primary DESC, created_at DESC", [$u['unit_id']]);
            $images = !empty($unit_images) ? array_column($unit_images, 'image_path') : ['assets/images/logo/bookit.png'];
            
            // Fetch amenities
            $amenity_rows = get_multiple_results("SELECT a.name FROM unit_amenities ua JOIN amenities a ON ua.amenity_id = a.id WHERE ua.unit_id = ?", [$u['unit_id']]);
            $amenities = !empty($amenity_rows) ? array_column($amenity_rows, 'name') : [];

            $ptype = $u['pricing_type'] ?? 'nightly';
            $unitPrice = in_array($ptype, ['nightly', 'daily']) ? (float)$u['price_per_night'] : (float)($u['price_per_month'] ?? 0);
            $monthlyPrice = !empty($u['price_per_month']) ? (float)$u['price_per_month'] : (!empty($u['price_per_night']) ? (float)$u['price_per_night'] * 30 : 0);

            $unitsForMap[] = [
                'unit_id' => (int)$u['unit_id'],
                'host_id' => (int)(!empty($u['host_id']) ? $u['host_id'] : $u['branch_host_id']),
                'title' => (!empty($u['unit_name']) ? $u['unit_name'] : ($u['unit_number'] ?? 'Unit ' . $u['unit_id'])),
                'lat' => $lat,
                'lng' => $lng,
                'price' => $unitPrice,
                'monthlyPrice' => $monthlyPrice,
                'pricing_type' => $ptype,
                'displayPrice' => "₱" . number_format($unitPrice),
                'image' => $images[0],
                'images' => $images,
                'type' => $u['unit_type'] ?? 'Unit',
                'description' => $u['description'] ?? '',
                'sqm' => $u['floor_area'] ?? $u['sqm'] ?? 0,
                'beds' => (int)($u['num_beds'] ?? 1),
                'baths' => (int)($u['bathroom_count'] ?? $u['num_bathrooms'] ?? 1),
                'amenities' => $amenities,
                'address' => $u['street_address'] ?? $u['branch_address'],
                'city' => $u['city'] ?? $u['branch_city'],
                'branch_id' => (int)$u['branch_id'],
                'branch_name' => $u['branch_name'],
                'heart_count' => (int)$u['heart_count'],
                'is_saved' => (bool)$u['is_saved']
            ];
        }
    }

    $isBuildingView = $selectedCity && !$selectedBranch;
    $buildings = [];
    if ($isBuildingView && !empty($unitsForMap)) {
        foreach ($unitsForMap as $u) {
            $bId = $u['branch_id'];
            $bName = $u['branch_name'];
            if (!isset($buildings[$bId])) {
                $buildings[$bId] = [
                    'id' => $bId,
                    'name' => $bName,
                    'units' => [],
                    'min_price' => $u['price'],
                    'max_price' => $u['price'],
                    'min_guests' => $u['guests'] ?? 1,
                    'max_guests' => $u['guests'] ?? 1,
                    'cover_image' => $u['image'],
                    'lat' => $u['lat'],
                    'lng' => $u['lng'],
                    'amenities' => []
                ];
            }
            $buildings[$bId]['units'][] = $u;
            if ($u['price'] < $buildings[$bId]['min_price']) $buildings[$bId]['min_price'] = $u['price'];
            if ($u['price'] > $buildings[$bId]['max_price']) $buildings[$bId]['max_price'] = $u['price'];
            if (is_array($u['amenities'])) {
                foreach ($u['amenities'] as $am) {
                    $buildings[$bId]['amenities'][$am] = true;
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Browse Properties - BookIT</title>
    <script>
        const originalWarn = console.warn;
        console.warn = function(...args) {
            if (args[0] && typeof args[0] === 'string' && args[0].includes('cdn.tailwindcss.com should not be used in production')) return;
            originalWarn.apply(console, args);
        };
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.css" />
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster@1.4.1/dist/MarkerCluster.Default.css" />
    <!-- Custom Map Styles -->
    <link rel="stylesheet" href="../assets/css/map-styles.css">
    <style>
        * {
            font-family: 'Inter', sans-serif;
        }
        
        h1, h2, h3, h4, h5, h6 {
            font-family: 'Poppins', sans-serif;
            font-weight: 700;
        }

        body {
            background-color: #f8f9fa;
        }

        .soft-shadow {
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
        }

        .soft-shadow-hover:hover {
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.12);
            transform: translateY(-4px);
        }

        .property-card {
            border-radius: 18px;
            overflow: hidden;
            background: white;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            cursor: pointer;
            border: 2px solid transparent;
        }

        .property-card:hover {
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.12);
            transform: translateY(-6px);
        }

        .property-card.active {
            border-color: #e74c3c;
            box-shadow: 0 20px 50px rgba(231, 76, 60, 0.2);
        }

        .custom-scrollbar::-webkit-scrollbar {
            width: 8px;
        }

        .custom-scrollbar::-webkit-scrollbar-track {
            background: #f1f1f1;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb {
            background: #e2e8f0;
            border-radius: 10px;
        }

        .custom-scrollbar::-webkit-scrollbar-thumb:hover {
            background: #cbd5e1;
        }

        .property-image {
            width: 100%;
            height: 240px;
            object-fit: cover;
            transition: transform 0.4s ease;
        }

        .property-card:hover .property-image {
            transform: scale(1.08);
        }

        .price-badge {
            background: linear-gradient(135deg, #e74c3c 0%, #c0392b 100%);
            box-shadow: 0 8px 20px rgba(231, 76, 60, 0.3);
        }

        #map, #mapViewContainer {
            border-radius: 18px;
            overflow: hidden;
            height: 700px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
        }

        .filter-pill {
            border-radius: 50px;
            padding: 10px 20px;
            border: 2px solid #e0e0e0;
            background: white;
            cursor: pointer;
            transition: all 0.3s ease;
            font-weight: 500;
            font-size: 14px;
        }

        .filter-pill:hover {
            border-color: #e74c3c;
            color: #e74c3c;
        }

        .filter-pill.active {
            background: #e74c3c;
            color: white;
            border-color: #e74c3c;
        }

        .unit-card-skeleton {
            background: white;
            border-radius: 18px;
            padding: 16px;
            animation: pulse 1.5s ease-in-out infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.5; }
        }

        @keyframes heart-pop {
            0% { transform: scale(1); }
            50% { transform: scale(1.3); color: #e74c3c; }
            100% { transform: scale(1); color: #e74c3c; }
        }

        .animate-heart-pop {
            animation: heart-pop 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        }

        /* Toast styles */
        #toast-container {
            position: fixed;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 9999;
            pointer-events: none;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .toast {
            background: #2d3748;
            color: #fff;
            padding: 12px 24px;
            border-radius: 50px;
            margin-top: 10px;
            font-size: 14px;
            font-weight: 600;
            box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1);
            opacity: 0;
            transform: translateY(20px);
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .toast.show {
            opacity: 1;
            transform: translateY(0);
        }

        @media (max-width: 1024px) {
            #mapContainer {
                height: 400px;
            }
        }
    </style>
</head>
<body class="bg-gray-50">
    <div id="toast-container"></div>
    <!-- Modern Navigation -->
    <nav class="sticky top-0 z-50 bg-white border-b border-gray-100">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-20">
                <a href="index.php" class="flex items-center gap-3 text-2xl font-bold gradient-text hover:opacity-80 smooth-transition">
                    <img src="../assets/images/logo/bookit.png" alt="BookIT Logo" class="w-16 h-16 rounded-xl object-cover hover:shadow-lg smooth-transition">
                    BookIT
                </a>
                <div class="hidden md:flex items-center gap-8">
                    <a href="index.php" class="text-gray-600 hover:text-gray-900 transition">Home</a>
                    <a href="browse_units.php" class="text-orange-600 font-semibold border-b-2 border-orange-600">Browse</a>
                </div>
                <div class="flex items-center gap-4">
                    <?php if (isLoggedIn()): ?>
                        <div class="relative group">
                            <button class="flex items-center gap-2 px-4 py-2 rounded-lg hover:bg-gray-100 transition">
                                <i class="fas fa-user-circle text-xl text-gray-600"></i>
                                <span class="text-sm text-gray-700"><?php echo htmlspecialchars($_SESSION['fullname']); ?></span>
                            </button>
                            <div class="absolute right-0 mt-0 w-48 bg-white rounded-lg shadow-lg opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all">
                                <a href="../renter/my_bookings.php" class="block px-4 py-3 text-gray-700 hover:bg-gray-100 border-b">
                                    <i class="fas fa-calendar-check text-blue-500 mr-2"></i>My Bookings
                                </a>
                                <a href="../modules/notifications.php" class="block px-4 py-3 text-gray-700 hover:bg-gray-100 border-b">
                                    <i class="fas fa-bell text-orange-500 mr-2"></i>Notifications
                                </a>
                                <a href="logout.php" class="block px-4 py-3 text-red-600 hover:bg-red-50">
                                    <i class="fas fa-sign-out-alt mr-2"></i>Logout
                                </a>
                            </div>
                        </div>
                    <?php else: ?>
                        <a href="login.php" class="px-6 py-2 bg-gradient-to-r from-orange-500 to-red-500 text-white rounded-lg hover:opacity-95 transition font-semibold">Login</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </nav>

    <!-- Hero Section -->
    <div class="bg-gradient-to-r from-blue-600 to-blue-800 py-12">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <h1 class="font-poppins text-4xl md:text-5xl font-bold text-white mb-2 flex items-center gap-3">
                <i class="fas fa-search"></i> Find Your Perfect Property
            </h1>
            <p class="text-blue-100 text-lg">Explore condos in great locations</p>
        </div>
    </div>

    <!-- Main Content -->
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Branch/Location Selector -->
        <div class="bg-white rounded-2xl soft-shadow p-8 mb-8">
            <h2 class="font-poppins text-2xl font-bold text-gray-900 mb-6 flex items-center gap-2">
                <i class="fas fa-map-marker-alt text-orange-500"></i> Select Your Preferred Location
            </h2>
            <form method="GET" class="flex flex-col md:flex-row gap-4">
                <select name="branch_id" class="flex-1 px-6 py-3 border border-gray-300 rounded-xl focus:ring-2 focus:ring-orange-500 focus:border-transparent outline-none">
                    <option value="">Choose a location...</option>
                    <?php foreach ($branches as $branch): ?>
                        <option value="<?php echo $branch['branch_id']; ?>" <?php echo ($selectedBranch == $branch['branch_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($branch['branch_name']); ?> - <?php echo htmlspecialchars($branch['city']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="px-8 py-3 bg-gradient-to-r from-orange-500 to-red-500 text-white font-semibold rounded-xl hover:opacity-95 transition whitespace-nowrap">
                    <i class="fas fa-search mr-2"></i>Search
                </button>
            </form>
        </div>

        <!-- Split Screen Layout -->
        <?php if ($selectedBranch || $selectedCity): ?>
            <!-- Breadcrumbs -->
            <nav class="mb-6 flex" aria-label="Breadcrumb">
              <ol class="inline-flex items-center space-x-1 md:space-x-3">
                <li class="inline-flex items-center">
                  <a href="index.php" class="inline-flex items-center text-sm font-medium text-gray-700 hover:text-orange-600">
                    <i class="fas fa-home mr-2"></i> Home
                  </a>
                </li>
                <li>
                  <div class="flex items-center">
                    <i class="fas fa-chevron-right text-gray-400 text-xs mx-2"></i>
                    <a href="browse_units.php?city=<?php echo urlencode($branchDetails['city']); ?>" class="text-sm font-medium <?php echo $isBuildingView ? 'text-gray-500' : 'text-gray-700 hover:text-orange-600'; ?>"><?php echo htmlspecialchars($branchDetails['city']); ?></a>
                  </div>
                </li>
                <?php if (!$isBuildingView && $selectedBranch): ?>
                <li aria-current="page">
                  <div class="flex items-center">
                    <i class="fas fa-chevron-right text-gray-400 text-xs mx-2"></i>
                    <span class="text-sm font-medium text-gray-500"><?php echo htmlspecialchars($branchDetails['branch_name']); ?></span>
                  </div>
                </li>
                <?php endif; ?>
              </ol>
            </nav>

            <!-- Filter Bar -->
            <div class="bg-white rounded-2xl soft-shadow p-6 mb-8">
                <h3 class="font-poppins text-lg font-bold text-gray-900 mb-4 flex items-center gap-2">
                    <i class="fas fa-sliders-h text-orange-500"></i> Filters
                </h3>
                <form method="GET" id="filterForm" class="flex flex-wrap gap-4 items-center">
                    <input type="hidden" name="branch_id" value="<?php echo $selectedBranch; ?>">
                    
                    <!-- Preferred Price (per night) -->
                    <div class="flex flex-col gap-1 w-48">
                        <label class="text-sm font-semibold text-gray-700">Preferred Price (per night)</label>
                        <select name="price_max" class="px-3 py-2 border border-gray-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-orange-500">
                            <option value="">Any Price</option>
                            <option value="1000" <?php echo ($priceMax == 1000) ? 'selected' : ''; ?>>₱1,000</option>
                            <option value="2000" <?php echo ($priceMax == 2000) ? 'selected' : ''; ?>>₱2,000</option>
                            <option value="5000" <?php echo ($priceMax == 5000) ? 'selected' : ''; ?>>₱5,000</option>
                            <option value="10000" <?php echo ($priceMax == 10000) ? 'selected' : ''; ?>>₱10,000</option>
                        </select>
                    </div>

                    <!-- Capacity (Guests) -->
                    <div class="flex flex-col gap-1 w-48">
                        <label class="text-sm font-semibold text-gray-700 flex justify-between">
                            <span>Capacity (Guests)</span>
                            <span id="guestDisplay" class="text-orange-500 font-bold"><?php echo ($guests && $guests > 1) ? $guests . '+' : 'Any'; ?></span>
                        </label>
                        <input type="range" name="guests" id="guestRange" min="1" max="15" step="1" 
                               value="<?php echo $guests ?: 1; ?>" class="w-full h-2 bg-gray-200 rounded-lg appearance-none cursor-pointer accent-orange-500" oninput="document.getElementById('guestDisplay').innerText = this.value == 1 ? 'Any' : this.value + '+'">
                    </div>

                    <!-- Property Type -->
                    <div class="flex items-center gap-2">
                        <label class="text-sm font-semibold text-gray-700">Type:</label>
                        <select name="property_type" class="px-3 py-2 border border-gray-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-orange-500">
                            <option value="">All</option>
                            <option value="Studio" <?php echo ($propertyType == 'Studio') ? 'selected' : ''; ?>>Studio</option>
                            <option value="1 Bedroom" <?php echo ($propertyType == '1 Bedroom') ? 'selected' : ''; ?>>1 Bedroom</option>
                            <option value="2 Bedroom" <?php echo ($propertyType == '2 Bedroom') ? 'selected' : ''; ?>>2 Bedroom</option>
                            <option value="3 Bedroom" <?php echo ($propertyType == '3 Bedroom') ? 'selected' : ''; ?>>3+ Bedroom</option>
                        </select>
                    </div>

                    <!-- Bedrooms -->
                    <div class="flex items-center gap-2">
                        <label class="text-sm font-semibold text-gray-700">Beds:</label>
                        <select name="bedrooms" class="px-3 py-2 border border-gray-300 rounded-lg text-sm outline-none focus:ring-2 focus:ring-orange-500">
                            <option value="">Any</option>
                            <option value="1" <?php echo ($bedrooms == 1) ? 'selected' : ''; ?>>1+</option>
                            <option value="2" <?php echo ($bedrooms == 2) ? 'selected' : ''; ?>>2+</option>
                            <option value="3" <?php echo ($bedrooms == 3) ? 'selected' : ''; ?>>3+</option>
                        </select>
                    </div>

                    <button type="submit" class="px-6 py-2 bg-orange-500 text-white font-semibold rounded-lg hover:bg-orange-600 transition whitespace-nowrap">
                        Apply Filters
                    </button>
                    <a href="browse_units.php?<?php echo $selectedBranch ? 'branch_id='.$selectedBranch : 'city='.urlencode($selectedCity); ?>" class="px-6 py-2 border border-gray-300 text-gray-700 font-semibold rounded-lg hover:bg-gray-50 transition whitespace-nowrap">
                        Clear
                    </a>
                </form>
            </div>

            <!-- Quick Filters (Bubbles) -->
            <div class="mb-6 flex gap-3 overflow-x-auto pb-2 hide-scrollbar">
                <button type="button" onclick="applyQuickFilter('price_max', 10000)" class="px-4 py-2 border border-gray-300 rounded-full text-sm font-semibold hover:bg-orange-50 hover:border-orange-200 transition whitespace-nowrap text-gray-700"><i class="fas fa-tags text-orange-500 mr-2"></i>Under ₱10k</button>
                <button type="button" onclick="applyQuickFilter('property_type', 'Studio')" class="px-4 py-2 border border-gray-300 rounded-full text-sm font-semibold hover:bg-blue-50 hover:border-blue-200 transition whitespace-nowrap text-gray-700"><i class="fas fa-home text-blue-500 mr-2"></i>Studio</button>
                <button type="button" onclick="applyQuickFilter('bedrooms', 2)" class="px-4 py-2 border border-gray-300 rounded-full text-sm font-semibold hover:bg-green-50 hover:border-green-200 transition whitespace-nowrap text-gray-700"><i class="fas fa-bed text-green-500 mr-2"></i>2+ Beds</button>
                <button type="button" onclick="applyQuickFilter('guests', 4)" class="px-4 py-2 border border-gray-300 rounded-full text-sm font-semibold hover:bg-purple-50 hover:border-purple-200 transition whitespace-nowrap text-gray-700"><i class="fas fa-users text-purple-500 mr-2"></i>Family Size (4+)</button>
            </div>

            <!-- Results Count & View Toggle -->
            <div class="mb-4 flex flex-col md:flex-row justify-between items-center bg-white p-4 rounded-xl soft-shadow">
                <div>
                    <h3 class="font-poppins text-xl font-bold text-gray-900">
                        <i class="fas fa-home text-orange-500 mr-2"></i>Search results <span class="text-orange-600">(<?php echo $unitCount; ?>)</span>
                    </h3>
                    <p class="text-gray-600 text-sm mt-1">
                        Available properties in <strong><?php echo htmlspecialchars($branchDetails['branch_name']); ?></strong>
                    </p>
                </div>
                <div class="mt-4 md:mt-0 flex bg-gray-100 p-1 rounded-lg">
                    <button id="listViewBtn" class="px-4 py-2 bg-white text-gray-900 font-bold rounded-md shadow-sm transition-all" onclick="toggleView('list')"><i class="fas fa-th-large mr-2"></i>List View</button>
                    <button id="mapViewBtn" class="px-4 py-2 text-gray-600 hover:text-gray-900 font-bold rounded-md transition-all" onclick="toggleView('map')"><i class="fas fa-map-marked-alt mr-2"></i>Map View</button>
                </div>
            </div>

            <!-- Full Width Layout: Cards & Map -->
            <div class="w-full relative">
                <!-- Property Cards Grid (List View) -->
                <div id="listViewContainer" class="w-full transition-opacity duration-300">
                    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                        <?php if ($isBuildingView): ?>
                            <?php if (!empty($buildings)): ?>
                                <?php foreach ($buildings as $bId => $bData): ?>
                                <div class="property-card soft-shadow cursor-pointer group transition-all" onclick="window.location.href='browse_units.php?city=<?php echo urlencode($selectedCity); ?>&branch_id=<?php echo $bId; ?>'">
                                    <div class="relative overflow-hidden">
                                        <img src="<?php echo htmlspecialchars($bData['cover_image'] ? '../' . $bData['cover_image'] : '../assets/images/logo/bookit.png'); ?>" class="property-image w-full h-64 object-cover" loading="lazy">
                                        <div class="absolute top-4 left-4 price-badge text-white px-4 py-2 rounded-lg font-bold text-lg">
                                            From ₱<?php echo number_format($bData['min_price']); ?>/nt
                                        </div>
                                        <div class="absolute top-4 right-4 bg-white/90 text-gray-800 px-3 py-1 rounded-lg font-bold text-xs shadow-sm uppercase">
                                            <?php echo count($bData['units']); ?> Units
                                        </div>
                                    </div>
                                    <div class="p-5">
                                        <h4 class="font-poppins font-bold text-gray-900 text-lg mb-1">
                                            <?php echo htmlspecialchars($bData['name']); ?>
                                        </h4>
                                        <p class="text-gray-600 text-sm mb-3 flex items-center gap-1">
                                            <i class="fas fa-map-marker-alt text-orange-500"></i>
                                            <?php echo htmlspecialchars($branchDetails['city']); ?>
                                        </p>
                                        <div class="flex gap-4 text-sm text-gray-600 border-t border-gray-100 pt-3">
                                            <div class="flex items-center gap-1">
                                                <i class="fas fa-users text-blue-500"></i>
                                                <span><?php echo $bData['min_guests'] . '-' . $bData['max_guests']; ?> Guests</span>
                                            </div>
                                            <div class="flex items-center gap-1">
                                                <i class="fas fa-star text-yellow-500"></i>
                                                <span>Top Rated</span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="col-span-full bg-white p-8 rounded-xl text-center shadow-sm">
                                    <i class="fas fa-search text-gray-300 text-5xl mb-4"></i>
                                    <h3 class="text-xl font-bold text-gray-700">No properties found</h3>
                                    <p class="text-gray-500">Try adjusting your filters or location.</p>
                                </div>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php if (!empty($availableUnits)): ?>
                            <?php foreach ($availableUnits as $unit):
                                $unit_images = get_multiple_results(
                                    "SELECT image_path FROM unit_images WHERE unit_id = ? ORDER BY is_primary DESC, created_at DESC LIMIT 1",
                                    [$unit['unit_id']]
                                );
                                $image_path = !empty($unit_images) ? '../' . $unit_images[0]['image_path'] : '../assets/images/logo/bookit.png';
                                $ptype = $unit['pricing_type'] ?? 'nightly';
                                $unitPricePerNight = in_array($ptype, ['nightly', 'daily']) ? $unit['price_per_night'] : (!empty($unit['price_per_month']) ? round($unit['price_per_month'] / 30) : null);
                                
                                $isPopular = (isset($unit['heart_count']) && $unit['heart_count'] >= 5) || ($unit['booking_count'] ?? 0) > 10;
                                $isNew = (isset($unit['created_at']) && (time() - strtotime($unit['created_at'])) < (30 * 24 * 60 * 60));
                                $isBestValue = $unitPricePerNight > 0 && $unitPricePerNight <= 1500;
                            ?>
                            <div class="property-card soft-shadow cursor-pointer group transition-all" data-unit-id="<?php echo $unit['unit_id']; ?>" onclick="selectUnit(<?php echo $unit['unit_id']; ?>)">
                                <!-- Image -->
                                <div class="relative overflow-hidden">
                                    <?php if ($image_path): ?>
                                        <img src="<?php echo htmlspecialchars($image_path); ?>" alt="<?php echo htmlspecialchars($unit['unit_number']); ?>" class="property-image w-full" loading="lazy">
                                    <?php else: ?>
                                        <div class="w-full h-60 bg-gray-100 flex items-center justify-center">
                                            <i class="fas fa-image text-gray-400 text-3xl"></i>
                                        </div>
                                    <?php endif; ?>
                                    
                                    <!-- Badges -->
                                    <div class="absolute top-4 left-4 flex flex-col gap-2">
                                        <div class="price-badge text-white px-4 py-2 rounded-lg font-bold text-lg shadow-md">
                                            ₱<?php echo in_array($ptype, ['nightly', 'daily']) ? number_format((float)($unit['price_per_night'] ?? 0)) . '/night' : number_format((float)($unit['price_per_month'] ?? 0)) . '/month'; ?>
                                        </div>
                                        <?php if ($isPopular): ?>
                                            <span class="bg-gradient-to-r from-orange-500 to-red-500 text-white text-[10px] font-bold px-2 py-1 rounded-md shadow-sm self-start uppercase tracking-wider"><i class="fas fa-fire mr-1"></i> Popular</span>
                                        <?php elseif ($isNew): ?>
                                            <span class="bg-gradient-to-r from-blue-500 to-blue-600 text-white text-[10px] font-bold px-2 py-1 rounded-md shadow-sm self-start uppercase tracking-wider"><i class="fas fa-sparkles mr-1"></i> New</span>
                                        <?php elseif ($isBestValue): ?>
                                            <span class="bg-gradient-to-r from-green-500 to-emerald-600 text-white text-[10px] font-bold px-2 py-1 rounded-md shadow-sm self-start uppercase tracking-wider"><i class="fas fa-tag mr-1"></i> Best Value</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <div class="absolute top-4 right-4 bg-white/90 text-gray-800 px-3 py-1 rounded-lg font-bold text-xs shadow-sm uppercase tracking-wide backdrop-blur-sm">
                                        <?php echo in_array($ptype, ['nightly', 'daily']) ? 'Nightly Stay' : 'Monthly Rental'; ?>
                                    </div>
                                </div>

                                <!-- Content -->
                                <div class="p-5">
                                    <h4 class="font-poppins font-bold text-gray-900 text-lg mb-1">
                                        <?php echo htmlspecialchars(!empty($unit['unit_name']) ? $unit['unit_name'] : $unit['unit_number']); ?>
                                    </h4>
                                    <p class="text-gray-600 text-sm mb-3 flex items-center gap-1">
                                        <i class="fas fa-map-marker-alt text-orange-500"></i>
                                        <?php echo htmlspecialchars(!empty($unit['unit_name']) ? (!empty($unit['unit_type']) ? $unit['unit_type'] . ' · ' . $unit['unit_number'] : $unit['unit_number']) : ($unit['unit_type'] ?? 'Unit')); ?>
                                    </p>

                                    <!-- Features -->
                                    <div class="flex gap-4 text-sm text-gray-600 border-t border-gray-100 pt-3">
                                        <?php 
                                        $display_sqm = $unit['floor_area'] ?? $unit['sqm'] ?? 0;
                                        if (!empty($display_sqm)): ?>
                                            <div class="flex items-center gap-1">
                                                <i class="fas fa-ruler-combined text-blue-500"></i>
                                                <span><?php echo $display_sqm; ?> sqm</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php if (!empty($unit['num_beds'])): ?>
                                            <div class="flex items-center gap-1">
                                                <i class="fas fa-bed text-green-500"></i>
                                                <span><?php echo $unit['num_beds']; ?> bed</span>
                                            </div>
                                        <?php endif; ?>
                                        <?php 
                                        $display_baths = $unit['bathroom_count'] ?? $unit['num_bathrooms'] ?? 0;
                                        if (!empty($display_baths)): ?>
                                            <div class="flex items-center gap-1">
                                                <i class="fas fa-bath text-yellow-500"></i>
                                                <span><?php echo (int)$display_baths; ?> bath</span>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <!-- Heart Count -->
                                        <?php if (!empty($unit['heart_count'])): ?>
                                            <div class="flex items-center gap-1 text-red-500 font-medium w-full mt-2">
                                                <i class="fas fa-heart"></i>
                                                <span class="text-xs"><?php echo $unit['heart_count']; ?> user<?php echo $unit['heart_count'] > 1 ? 's' : ''; ?> saved this</span>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="col-span-full bg-white rounded-2xl soft-shadow p-12 text-center">
                                <i class="fas fa-inbox text-gray-300 text-5xl mb-4"></i>
                                <h4 class="font-poppins font-bold text-gray-900 mb-2">No properties found</h4>
                                <p class="text-gray-600 text-lg">Try adjusting your filters to see more results</p>
                            </div>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Map View Container -->
                <div id="mapViewContainer" class="hidden w-full h-[640px] rounded-2xl overflow-hidden soft-shadow border border-gray-200 relative">
                    <div id="map" class="w-full h-full z-10 map-loading"></div>
                    
                    <!-- Search this area button -->
                    <button id="searchAreaBtn" onclick="searchThisArea()" class="search-this-area bg-white text-gray-800 soft-shadow px-4 py-2 rounded-full font-bold text-sm hover:bg-gray-50 flex items-center gap-2">
                        <i class="fas fa-sync-alt text-orange-500"></i> Search this area
                    </button>

                    <!-- Use My Location Button -->
                    <button onclick="useMyLocation()" class="absolute bottom-6 right-6 z-20 bg-white w-12 h-12 rounded-full shadow-lg flex items-center justify-center text-gray-700 hover:text-blue-500 transition-all active:scale-95" title="Use my current location">
                        <i class="fas fa-location-arrow"></i>
                    </button>
                    
                    <!-- Fallback UI Container -->
                    <div id="mapError" class="hidden absolute inset-0 bg-gray-50 flex flex-col items-center justify-center p-6 text-center z-30">
                        <i class="fas fa-exclamation-triangle text-red-400 text-5xl mb-4"></i>
                        <h3 class="font-poppins text-xl font-bold text-gray-900 mb-2">Map unavailable</h3>
                        <p class="text-gray-600 mb-6">We couldn't load the interactive map. You can still browse the properties in the list view.</p>
                        <button onclick="toggleView('list')" class="bg-primary-600 text-black px-6 py-2 rounded-xl font-bold hover:bg-primary-700 transition-colors">Switch to list view</button>
                    </div>
                </div>

                <!-- Modal Container -->
                <div>

                    <!-- Premium Cinematic Modal -->
                    <div id="previewModal" class="fixed inset-0 z-[100] hidden bg-black/80 backdrop-blur-md flex items-center justify-center p-0 md:p-10 transition-all duration-500 overflow-y-auto" onclick="if(event.target === this) closePreview()">
                        <div class="bg-white md:rounded-3xl shadow-2xl w-full max-w-6xl min-h-screen md:min-h-0 flex flex-col relative transform scale-95 transition-all duration-500 opacity-0" id="previewModalContent">
                            
                            <!-- Header with Glass Effect -->
                            <div class="sticky top-0 z-20 bg-white/80 backdrop-blur-xl border-b border-gray-100 px-6 py-4 flex items-center justify-between">
                                <div class="flex items-center gap-4">
                                    <button onclick="closePreview()" class="w-10 h-10 rounded-full hover:bg-gray-100 flex items-center justify-center transition-colors">
                                        <i class="fas fa-chevron-left text-gray-900"></i>
                                    </button>
                                    <h3 class="font-poppins font-bold text-xl text-gray-900" id="previewTitle"></h3>
                                </div>
                                <div class="flex items-center gap-3">
                                    <button id="modalHeartBtn" onclick="toggleSaveUnit(selectedUnitData.unit_id)" class="w-10 h-10 rounded-full hover:bg-gray-100 flex items-center justify-center transition-colors">
                                        <i id="modalHeartIcon" class="far fa-heart text-gray-900"></i>
                                    </button>
                                    <button onclick="shareProperty(selectedUnitData.unit_id)" class="w-10 h-10 rounded-full hover:bg-gray-100 flex items-center justify-center transition-colors">
                                        <i class="fas fa-share-alt text-gray-900"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="flex-grow md:max-h-[85vh] overflow-y-auto custom-scrollbar">
                                <div class="p-6 md:p-8">
                                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-8">
                                        
                                        <!-- Main Content Column -->
                                        <div class="lg:col-span-8">
                                            <!-- Gallery Hero (Cinematic Grid) -->
                                            <div class="mb-8 rounded-2xl overflow-hidden grid grid-cols-4 grid-rows-2 gap-2 h-[450px] bg-gray-100" id="previewGallery">
                                                <!-- Populated via JS -->
                                            </div>

                                            <div class="flex flex-wrap items-center justify-between gap-4 mb-8 pb-8 border-b border-gray-100">
                                                <div>
                                                    <h2 class="text-2xl font-bold text-gray-900 mb-1" id="previewSubTitle"></h2>
                                                    <p class="text-gray-500 flex items-center gap-2">
                                                        <i class="fas fa-map-marker-alt text-orange-500"></i>
                                                        <span id="previewFullAddress"></span>
                                                    </p>
                                                </div>
                                                <div class="flex gap-4">
                                                    <div class="text-center px-4 py-2 bg-gray-50 rounded-2xl border border-gray-100">
                                                        <div class="text-lg font-bold text-gray-900" id="previewSqm">-</div>
                                                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">SQM</p>
                                                    </div>
                                                    <div class="text-center px-4 py-2 bg-gray-50 rounded-2xl border border-gray-100">
                                                        <div class="text-lg font-bold text-gray-900" id="previewBeds">-</div>
                                                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">BEDS</p>
                                                    </div>
                                                    <div class="text-center px-4 py-2 bg-gray-50 rounded-2xl border border-gray-100">
                                                        <div class="text-lg font-bold text-gray-900" id="previewBaths">-</div>
                                                        <p class="text-[10px] font-bold text-gray-400 uppercase tracking-widest">BATHS</p>
                                                    </div>
                                                </div>
                                            </div>

                                            <!-- About section -->
                                            <div class="mb-10">
                                                <h4 class="text-xl font-bold text-gray-900 mb-4">About this property</h4>
                                                <div class="text-gray-600 leading-relaxed space-y-4" id="previewDesc"></div>
                                            </div>

                                            <!-- Amenities -->
                                            <div class="mb-10">
                                                <h4 class="text-xl font-bold text-gray-900 mb-6">What this place offers</h4>
                                                <div id="previewAmenities" class="grid grid-cols-2 gap-4"></div>
                                            </div>

                                            <!-- Map Location -->
                                            <div class="mb-10">
                                                <h4 class="text-xl font-bold text-gray-900 mb-4">Location</h4>
                                                <div id="previewMiniMap" class="w-full h-64 bg-gray-100 rounded-3xl overflow-hidden shadow-inner border border-gray-100"></div>
                                            </div>
                                        </div>

                                        <!-- Sticky Sidebar Column -->
                                        <div class="lg:col-span-4">
                                            <div class="sticky top-4 space-y-6">
                                                <!-- Booking Card -->
                                                <div class="bg-white rounded-3xl border border-gray-100 shadow-xl p-6 ring-1 ring-black/5">
                                                    <div class="flex items-end justify-between mb-6">
                                                        <div>
                                                            <span class="text-3xl font-bold text-gray-900" id="previewPrice">-</span>
                                                            <span class="text-gray-500 font-medium">/ night</span>
                                                        </div>
                                                        <div class="text-right">
                                                            <div class="text-sm font-bold text-gray-400 uppercase tracking-tighter mb-1">Monthly</div>
                                                            <span class="text-gray-900 font-bold" id="previewMonthly">-</span>
                                                        </div>
                                                    </div>

                                                    <div class="space-y-4 mb-6">
                                                        <div class="grid grid-cols-2 border border-gray-200 rounded-2xl overflow-hidden">
                                                            <div class="p-3 border-r border-gray-200 bg-gray-50/50">
                                                                <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1">Check-in</label>
                                                                <input type="text" readonly class="w-full bg-transparent border-none p-0 text-sm font-semibold focus:ring-0" value="<?php echo $checkIn ?: 'Select date'; ?>">
                                                            </div>
                                                            <div class="p-3 bg-gray-50/50">
                                                                <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1">Check-out</label>
                                                                <input type="text" readonly class="w-full bg-transparent border-none p-0 text-sm font-semibold focus:ring-0" value="<?php echo $checkOut ?: 'Select date'; ?>">
                                                            </div>
                                                        </div>
                                                        <div class="p-3 border border-gray-200 rounded-2xl bg-gray-50/50">
                                                            <label class="block text-[10px] font-bold text-gray-400 uppercase mb-1">Guests</label>
                                                            <div class="text-sm font-semibold text-gray-900"><?php echo $guests ?: '1'; ?> guest</div>
                                                        </div>
                                                    </div>

                                                    <button onclick="bookUnit()" class="w-full py-4 bg-gradient-to-r from-orange-500 to-red-500 text-white font-bold rounded-2xl hover:shadow-2xl hover:from-orange-600 hover:to-red-600 transition-all duration-300 flex items-center justify-center gap-2 transform hover:-translate-y-1 mb-4 shadow-orange-200">
                                                        <i class="fas fa-calendar-check text-lg"></i> 
                                                        <span>Reserve this property</span>
                                                    </button>
                                                    
                                                    <p class="text-center text-gray-400 text-xs">You won't be charged yet</p>
                                                    
                                                    <div class="mt-6 pt-6 border-t border-gray-100 flex items-center gap-4">
                                                        <div class="w-12 h-12 rounded-full bg-gray-100 flex items-center justify-center flex-shrink-0" id="previewHostAvatar"></div>
                                                        <div class="flex-grow">
                                                            <h5 class="text-sm font-bold text-gray-900" id="previewHostName">Host Profile</h5>
                                                            <button onclick="contactHost()" class="text-xs font-bold text-orange-500 hover:text-orange-600 underline">Contact host</button>
                                                        </div>
                                                    </div>
                                                </div>

                                                <!-- Cancellation Policy Card -->
                                                <div class="p-6 bg-blue-50/30 rounded-3xl border border-blue-100/50">
                                                    <div class="flex gap-4">
                                                        <i class="fas fa-shield-alt text-blue-500 mt-1"></i>
                                                        <div>
                                                            <h5 class="text-sm font-bold text-gray-900 mb-1">BookIT Guarantee</h5>
                                                            <p class="text-xs text-gray-600 leading-relaxed">Protected against host cancellations, listing inaccuracies, and other issues.</p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
                </div>
            </div>
        <?php else: ?>
            <!-- No Branch Selected -->
            <div class="bg-white rounded-2xl soft-shadow p-12 text-center">
                <i class="fas fa-search text-gray-300 text-5xl mb-4"></i>
                <h3 class="font-poppins text-2xl font-bold text-gray-900 mb-2">Select a location to get started</h3>
                <p class="text-gray-600">Choose a branch from the dropdown above to view available properties</p>
            </div>
        <?php endif; ?>

    </div>

    <!-- Elite Map Configuration (Hardened with cache-busting) -->
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="https://unpkg.com/leaflet.markercluster@1.4.1/dist/leaflet.markercluster.js"></script>
    <script src="../assets/js/map.js?v=<?php echo time(); ?>"></script>

    <script>
        const unitsData = <?php echo json_encode($unitsForMap, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;
        let mapInitialized = false;
        let selectedUnitData = null;

        /**
         * [CORE] Hardened Map Initialization
         * Includes race-condition protection and graceful degradation fallbacks.
         */
        function initMap() {
            if (mapInitialized) return;
            
            const mapContainer = document.getElementById('map');
            const mapError = document.getElementById('mapError');

            if (typeof BookIT === 'undefined' || !BookIT.Map) {
                console.error("BookIT.Map Engine missing. Porting to fallback mode.");
                if (mapError) mapError.classList.remove('hidden');
                return;
            }

            BookIT.Map.loadScript(null, () => {
                const branchLat = <?php echo isset($branchDetails['latitude']) ? (float)$branchDetails['latitude'] : (defined('DEFAULT_LAT') ? DEFAULT_LAT : '14.5995'); ?>;
                const branchLng = <?php echo isset($branchDetails['longitude']) ? (float)$branchDetails['longitude'] : (defined('DEFAULT_LNG') ? DEFAULT_LNG : '120.9842'); ?>;

                try {
                    window.bookitMap = BookIT.Map.init('map', {
                        center: [branchLat, branchLng],
                        zoom: 13
                    });

                    if (window.bookitMap) {
                        BookIT.Map.addMarkers(unitsData, {
                            type: 'pricing',
                            cluster: true,
                            fitBounds: true,
                            onClick: (unit) => selectUnit(unit.unit_id)
                        });
                        mapInitialized = true;
                        if (mapError) mapError.classList.add('hidden');
                    } else {
                        throw new Error("Map initialization returned null.");
                    }
                } catch (e) {
                    console.error("Critical Mapping Error:", e);
                    if (mapError) mapError.classList.remove('hidden');
                }
            });
        }

        function initMapIfVisible() {
            if (!document.getElementById('mapViewContainer').classList.contains('hidden')) {
                initMap();
            }
        }

        function useMyLocation() {
            if (typeof BookIT !== 'undefined' && BookIT.Map) {
                BookIT.Map.getUserLocation((pos, error) => {
                    if (error) alert(error);
                });
            } else {
                console.warn("BookIT.Map not ready.");
            }
        }

        function searchThisArea() {
            const btn = document.getElementById('searchAreaBtn');
            if (btn) btn.style.display = 'none';
            alert("New search triggered for this area!");
            // In a real implementation: window.location.href = `?branch_id=<?php echo $selectedBranch; ?>&lat=${lat}&lng=${lng}...`;
        }



        function toggleView(viewType) {
            const listBtn = document.getElementById('listViewBtn');
            const mapBtn = document.getElementById('mapViewBtn');
            const listContainer = document.getElementById('listViewContainer');
            const mapContainer = document.getElementById('mapViewContainer');

            if (viewType === 'list') {
                listBtn.classList.replace('text-gray-600', 'text-gray-900');
                listBtn.classList.add('bg-white', 'shadow-sm');
                mapBtn.classList.replace('text-gray-900', 'text-gray-600');
                mapBtn.classList.remove('bg-white', 'shadow-sm');
                mapContainer.classList.add('hidden');
                listContainer.classList.remove('hidden');
            } else {
                mapBtn.classList.replace('text-gray-600', 'text-gray-900');
                mapBtn.classList.add('bg-white', 'shadow-sm');
                listBtn.classList.replace('text-gray-900', 'text-gray-600');
                listBtn.classList.remove('bg-white', 'shadow-sm');
                listContainer.classList.add('hidden');
                mapContainer.classList.remove('hidden');

                if (!mapInitialized) {
                    initMap();
                } else if (window.bookitMap) {
                    // Critical: Resize map when container becomes visible
                    setTimeout(() => window.bookitMap.invalidateSize(), 100);
                }
            }
        }

        let previewMap = null;

        function selectUnit(unitId) {
            const unit = unitsData.find(u => u.unit_id == unitId);
            if (!unit) return;
            selectedUnitData = unit;

            document.querySelectorAll('.property-card').forEach(el => {
                el.classList.remove('ring-4', 'ring-orange-500');
                if (parseInt(el.dataset.unitId) === unitId) el.classList.add('ring-4', 'ring-orange-500');
            });

            const modal = document.getElementById('previewModal');
            document.getElementById('previewTitle').textContent = unit.title;
            document.getElementById('previewSubTitle').textContent = unit.title + " (" + (unit.type || 'Unit') + ")";
            
            const fullAddr = (unit.address ? (unit.address + (unit.city ? ', ' + unit.city : '')) : 'Address not available');
            document.getElementById('previewFullAddress').textContent = fullAddr;
            
            // Update Heart Button State
            const heartIcon = document.getElementById('modalHeartIcon');
            if (heartIcon) {
                if (unit.is_saved) {
                    heartIcon.className = 'fas fa-heart text-red-500';
                } else {
                    heartIcon.className = 'far fa-heart text-gray-900';
                }
            }
            
            // Premium Amenities Grid
            const amenitiesContainer = document.getElementById('previewAmenities');
            amenitiesContainer.innerHTML = '';
            if (unit.amenities && unit.amenities.length > 0) {
                unit.amenities.forEach(amenity => {
                    const div = document.createElement('div');
                    div.className = 'flex items-center gap-3 p-3 bg-gray-50 rounded-xl border border-gray-100 hover:bg-white hover:shadow-sm transition-all';
                    div.innerHTML = `
                        <div class="w-8 h-8 rounded-lg bg-orange-100 flex items-center justify-center text-orange-600">
                            <i class="fas fa-check text-xs"></i>
                        </div>
                        <span class="text-sm font-medium text-gray-700">${amenity}</span>
                    `;
                    amenitiesContainer.appendChild(div);
                });
            } else {
                amenitiesContainer.innerHTML = '<div class="col-span-2 text-gray-400 italic py-4">No specific amenities listed</div>';
            }
            
            // Cinematic Gallery Grid
            const gallery = document.getElementById('previewGallery');
            gallery.innerHTML = '';
            if (unit.images && unit.images.length > 0) {
                // Layout: First image is big, others are small
                unit.images.slice(0, 5).forEach((img, idx) => {
                    const div = document.createElement('div');
                    div.className = idx === 0 ? 'col-span-2 row-span-2 relative group cursor-pointer overflow-hidden' : 'relative group cursor-pointer overflow-hidden';
                    div.innerHTML = `
                        <img src="../${img}" class="w-full h-full object-cover transition-transform duration-700 group-hover:scale-110" onerror="this.src='../assets/images/logo/bookit.png'; this.onerror=null;">
                        <div class="absolute inset-0 bg-black/0 group-hover:bg-black/10 transition-colors"></div>
                    `;
                    gallery.appendChild(div);
                });
                
                // Add "Show more" button if needed
                if (unit.images.length > 5) {
                    const lastImg = gallery.lastElementChild;
                    const moreDiv = document.createElement('div');
                    moreDiv.className = 'absolute inset-0 bg-black/40 backdrop-blur-sm flex items-center justify-center text-white font-bold pointer-events-none';
                    moreDiv.innerHTML = `+${unit.images.length - 5} photos`;
                    lastImg.appendChild(moreDiv);
                }
            } else {
                gallery.innerHTML = `<div class="col-span-4 row-span-2"><img src="../assets/images/logo/bookit.png" class="w-full h-full object-cover"></div>`;
            }
            
            // Description with Line Breaks
            document.getElementById('previewDesc').innerHTML = (unit.description || 'No description provided.').split('\n').map(p => `<p>${p}</p>`).join('');
            
            document.getElementById('previewSqm').textContent = unit.sqm || '-';
            document.getElementById('previewBeds').textContent = unit.beds || '-';
            document.getElementById('previewBaths').textContent = unit.baths ? Math.round(unit.baths) : '-';
            
            document.getElementById('previewPrice').textContent = unit.price ? '₱' + unit.price.toLocaleString() : '-';
            document.getElementById('previewMonthly').textContent = unit.monthlyPrice ? '₱' + unit.monthlyPrice.toLocaleString() : '-';
            
            // Host Placeholder
            document.getElementById('previewHostAvatar').innerHTML = `<span class="text-lg font-bold text-gray-400">${unit.branch_name ? unit.branch_name.charAt(0) : 'B'}</span>`;
            document.getElementById('previewHostName').textContent = unit.branch_name || 'BookIT Property';

            // Show Modal with Animation
            modal.classList.remove('hidden');
            setTimeout(() => {
                modal.classList.remove('opacity-0');
                document.getElementById('previewModalContent').classList.remove('scale-95', 'opacity-0');
                document.getElementById('previewModalContent').classList.add('scale-100', 'opacity-100');
            }, 10);

            // Init Mini Map
            setTimeout(() => {
                if (previewMap) previewMap.remove();
                previewMap = L.map('previewMiniMap', {
                    zoomControl: false,
                    attributionControl: false
                }).setView([unit.lat, unit.lng], 16);
                
                L.tileLayer('https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png').addTo(previewMap);
                
                const customIcon = L.divIcon({
                    className: 'bookit-leaflet-marker',
                    html: `<div class="status-marker bg-orange-500 shadow-orange-500/50"><i class="fas fa-home"></i></div>`,
                    iconSize: [32, 32],
                    iconAnchor: [16, 16]
                });
                
                L.marker([unit.lat, unit.lng], { icon: customIcon }).addTo(previewMap);
            }, 600);
        }

        function closePreview() {
            const modal = document.getElementById('previewModal');
            modal.classList.add('opacity-0');
            document.getElementById('previewModalContent').classList.remove('scale-100', 'opacity-100');
            document.getElementById('previewModalContent').classList.add('scale-95', 'opacity-0');
            setTimeout(() => {
                modal.classList.add('hidden');
                if (previewMap) {
                    previewMap.remove();
                    previewMap = null;
                }
            }, 500);
            selectedUnitData = null;
            document.querySelectorAll('.property-card').forEach(el => el.classList.remove('ring-4', 'ring-orange-500'));
        }

        function bookUnit() {
            if (!selectedUnitData) return;
            const isLoggedIn = <?php echo isLoggedIn() ? 'true' : 'false'; ?>;
            if (!isLoggedIn) {
                window.location.href = 'login.php?redirect=' + encodeURIComponent(window.location.href);
                return;
            }
            if ('<?php echo $_SESSION['role'] ?? ''; ?>' !== 'renter') {
                alert('Only renter accounts can make reservations.');
                return;
            }
            window.location.href = '../renter/unit_detail.php?unit_id=' + selectedUnitData.unit_id + '&branch_id=<?php echo $selectedBranch ?? ''; ?>';
        }

        function contactHost() {
            if (!selectedUnitData) return;
            const isLoggedIn = <?php echo isLoggedIn() ? 'true' : 'false'; ?>;
            if (!isLoggedIn) {
                window.location.href = 'login.php?redirect=' + encodeURIComponent(window.location.href);
                return;
            }
            if ('<?php echo $_SESSION['role'] ?? ''; ?>' !== 'renter') {
                alert('Only renter accounts can message hosts.');
                return;
            }
            if (!selectedUnitData.host_id) {
                alert('Host information not available for this unit.');
                return;
            }
            window.location.href = '../renter/messages.php?host_id=' + selectedUnitData.host_id;
        }

        function applyQuickFilter(key, value) {
            const form = document.getElementById('filterForm');
            const input = form.querySelector(`[name="${key}"]`);
            if (input) {
                input.value = value;
                form.submit();
            }
        }

        // ==========================================
        // Save (Heart) & Share Functionality
        // ==========================================

        async function toggleSaveUnit(unitId) {
            const isLoggedIn = <?php echo isLoggedIn() ? 'true' : 'false'; ?>;
            if (!isLoggedIn) {
                alert('Please login first to save properties.');
                return;
            }

            try {
                const response = await fetch('../ajax/toggle_save_unit.php', {
                    method: 'POST',
                    headers: { 
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({ unit_id: unitId })
                });

                const data = await response.json();
                
                if (data.success) {
                    // Update local data
                    const unit = unitsData.find(u => u.unit_id == unitId);
                    if (unit) {
                        unit.is_saved = data.is_saved;
                        unit.heart_count = data.heart_count;
                    }

                    // Animate and update UI if modal is open for this unit
                    if (selectedUnitData && selectedUnitData.unit_id == unitId) {
                        const heartIcon = document.getElementById('modalHeartIcon');
                        if (heartIcon) {
                            // Reset animation
                            heartIcon.classList.remove('animate-heart-pop');
                            void heartIcon.offsetWidth; // trigger reflow
                            
                            if (data.is_saved) {
                                heartIcon.className = 'fas fa-heart text-red-500 animate-heart-pop';
                                showToast('<i class="fas fa-heart text-red-500"></i> Property saved!');
                            } else {
                                heartIcon.className = 'far fa-heart text-gray-900';
                                showToast('Property removed from saved.');
                            }
                        }
                    } else {
                        if (data.is_saved) {
                            showToast('<i class="fas fa-heart text-red-500"></i> Property saved!');
                        } else {
                            showToast('Property removed from saved.');
                        }
                    }
                    
                    // Note: In a full SPA we would update the list view card as well, 
                    // but since list cards are rendered via PHP, they will update on next refresh.
                    
                } else {
                    alert(data.error || 'An error occurred.');
                }
            } catch (error) {
                console.error('Error toggling save:', error);
                alert('Connection error. Please try again.');
            }
        }

        function shareProperty(unitId) {
            const url = window.location.origin + window.location.pathname.replace('browse_units.php', 'property.php') + '?id=' + unitId;
            const title = selectedUnitData ? selectedUnitData.title : 'Check out this property on BookIT!';
            const text = 'I found this amazing property on BookIT. Check it out!';

            // Log share asynchronously
            fetch('../ajax/log_share.php', {
                method: 'POST',
                headers: { 
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({ unit_id: unitId, platform: navigator.share ? 'native' : 'clipboard' })
            }).catch(e => console.log('Share logging failed:', e));

            if (navigator.share) {
                navigator.share({
                    title: title,
                    text: text,
                    url: url
                }).then(() => {
                    console.log('Thanks for sharing!');
                }).catch(console.error);
            } else {
                // Fallback: Copy to clipboard
                navigator.clipboard.writeText(url).then(() => {
                    showToast('<i class="fas fa-link text-blue-400"></i> Link copied to clipboard!');
                }).catch(err => {
                    console.error('Failed to copy text: ', err);
                    alert('Copy this link to share: ' + url);
                });
            }
        }

        function showToast(message) {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = 'toast';
            toast.innerHTML = message;
            
            container.appendChild(toast);
            
            // Trigger animation
            setTimeout(() => toast.classList.add('show'), 10);
            
            // Remove after 3 seconds
            setTimeout(() => {
                toast.classList.remove('show');
                setTimeout(() => {
                    if (toast.parentNode) {
                        toast.parentNode.removeChild(toast);
                    }
                }, 300);
            }, 3000);
        }
    </script>
</body>
</html>