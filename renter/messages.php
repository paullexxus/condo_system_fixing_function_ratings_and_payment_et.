<?php
// renter/messages.php
include '../includes/session.php';
include '../includes/functions.php';
include '../includes/auth.php';
include '../includes/encryption.php';

// Only renters can access
if (!isLoggedIn() || $_SESSION['role'] !== 'renter') {
    header("Location: ../public/login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// Get all hosts the renter has reservations with OR has message history
$hosts_sql = "
    SELECT DISTINCT u.user_id as host_id, u.full_name as host_name, u.profile_picture, u.show_online_status
    FROM (
        SELECT sender_id as contact_id FROM messages WHERE receiver_id = ?
        UNION
        SELECT receiver_id as contact_id FROM messages WHERE sender_id = ?
        UNION
        SELECT un.host_id as contact_id FROM reservations r JOIN units un ON r.unit_id = un.unit_id WHERE r.user_id = ?
    ) as contacts
    JOIN users u ON contacts.contact_id = u.user_id
    WHERE u.user_id != ?";
$hosts = get_multiple_results($hosts_sql, [$user_id, $user_id, $user_id, $user_id]);

// Selected host
$selected_host_id = isset($_GET['host_id']) ? (int) $_GET['host_id'] : (count($hosts) > 0 ? $hosts[0]['host_id'] : 0);

// Get current host details
$current_host = null;
if ($selected_host_id) {
    $current_host = get_single_result("SELECT * FROM users WHERE user_id = ?", [$selected_host_id]);
}

// Determine if partner permits online status display
$partner_show_online = ($current_host && isset($current_host['show_online_status'])) ? (int)$current_host['show_online_status'] : 1;
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Secure Messages - BookIT</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');

        body {
            font-family: 'Inter', sans-serif;
        }

        .chat-container {
            height: calc(100vh - 150px);
            box-shadow: 0 10px 40px -10px rgba(0, 0, 0, 0.08);
            border: 1px solid #f1f5f9;
            border-radius: 24px;
        }

        .messages-box {
            height: calc(100% - 85px);
            overflow-y: auto;
            scroll-behavior: smooth;
        }

        .msg-bubble {
            max-width: 70%;
            border-radius: 22px;
            padding: 12px 18px;
            position: relative;
            font-size: 0.95rem;
            line-height: 1.4;
        }

        .msg-mine {
            background: linear-gradient(135deg, #0095f6 0%, #3b82f6 100%);
            color: white;
            border-bottom-right-radius: 4px;
            margin-left: auto;
            box-shadow: 0 2px 5px rgba(0, 149, 246, 0.2);
        }

        .msg-other {
            background: #efefef;
            color: #262626;
            border-bottom-left-radius: 4px;
            border: none;
        }

        /* Custom Scrollbar for chat */
        .messages-box::-webkit-scrollbar {
            width: 5px;
        }

        .messages-box::-webkit-scrollbar-track {
            background: transparent;
        }

        .messages-box::-webkit-scrollbar-thumb {
            background: #e2e8f0;
            border-radius: 10px;
        }

        .messages-box::-webkit-scrollbar-thumb:hover {
            background: #cbd5e1;
        }

        /* Auto resize textarea */
        textarea {
            overflow-y: auto !important;
            max-height: 120px;
        }

        /* Input container styling */
        .input-pill {
            background: #efefef;
            border-radius: 24px;
            transition: all 0.2s ease;
            display: flex;
            align-items: center;
        }

        .input-pill:focus-within {
            background: #fff;
            box-shadow: inset 0 0 0 1px #0095f6;
        }

        /* Hover Effects */
        .hover-scale {
            transition: transform 0.2s ease, background 0.2s ease;
        }

        .hover-scale:hover {
            transform: scale(1.05);
        }

        .contact-item {
            transition: background 0.2s ease, transform 0.1s ease;
            border-radius: 16px;
            margin: 0 8px;
        }
    </style>
</head>

<body class="bg-gray-50 flex flex-col min-h-screen">

    <!-- Premium Navigation -->
    <nav class="sticky top-0 z-50 bg-white border-b border-gray-100 shadow-sm" style="margin-bottom: 20px;">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex justify-between items-center h-20">
                <a href="../public/index.php"
                    class="flex items-center gap-3 text-2xl font-bold text-gray-900 hover:opacity-80 transition-opacity">
                    <img src="../assets/images/logo/bookit.png" alt="BookIT Logo"
                        class="w-14 h-14 rounded-xl object-cover">
                    BookIT
                </a>

                <div class="hidden md:flex items-center gap-10">
                    <a href="../public/index.php" class="text-gray-600 hover:text-gray-900 font-medium">Home</a>
                    <a href="../public/browse_units.php"
                        class="text-gray-600 hover:text-gray-900 font-medium">Browse</a>
                    <a href="my_bookings.php" class="text-gray-600 hover:text-gray-900 font-medium">My Bookings</a>
                </div>

                <div class="flex items-center gap-4">
                    <div class="relative group">
                        <button class="flex items-center gap-2 text-gray-600 hover:text-gray-900">
                            <i class="fas fa-user-circle text-2xl"></i>
                            <span
                                class="hidden sm:inline text-sm font-medium"><?php echo htmlspecialchars(substr($_SESSION['fullname'], 0, 15)); ?></span>
                        </button>
                        <div
                            class="absolute right-0 mt-2 w-56 bg-white rounded-lg shadow-lg opacity-0 invisible group-hover:opacity-100 group-hover:visible transition-all duration-300 z-50">
                            <a href="../modules/notifications.php"
                                class="block px-4 py-3 text-gray-700 hover:bg-gray-50 border-b">
                                <i class="fas fa-bell mr-2 text-blue-500"></i> Notifications
                            </a>
                            <a href="my_bookings.php" class="block px-4 py-3 text-gray-700 hover:bg-gray-50 border-b">
                                <i class="fas fa-calendar-check mr-2 text-orange-500"></i> My Bookings
                            </a>
                            <a href="messages.php"
                                class="block px-4 py-3 text-gray-700 bg-gray-50 font-bold border-b text-blue-600">
                                <i class="fas fa-envelope mr-2"></i> Messages
                            </a>
                            <a href="profile.php" class="block px-4 py-3 text-gray-700 hover:bg-gray-50 border-b">
                                <i class="fas fa-cog mr-2 text-gray-500"></i> Settings
                            </a>
                            <?php if (in_array($_SESSION['role'], ['host', 'manager', 'admin'])): ?>
                                <a href="../host/host_dashboard.php"
                                    class="block px-4 py-3 text-gray-700 hover:bg-gray-50 border-b">
                                    <i class="fas fa-tachometer-alt mr-2 text-purple-500"></i> Host Dashboard
                                </a>
                            <?php endif; ?>
                            <a href="../public/logout.php" class="block px-4 py-3 text-red-600 hover:bg-red-50">
                                <i class="fas fa-sign-out-alt mr-2"></i> Logout
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </nav>

    <div class="flex-grow max-w-7xl w-full mx-auto px-4 py-8">

        <div class="flex items-center justify-between mb-6">
            <h1 class="text-3xl font-bold text-gray-800"><i class="fas fa-lock text-blue-500 mr-2"></i>Secure Messages
            </h1>
            <span
                class="bg-green-100 text-green-800 text-sm font-semibold px-3 py-1 rounded-full border border-green-200">
                <i class="fas fa-shield-alt mr-1"></i> End-to-End Encrypted
            </span>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-gray-200 overflow-hidden flex chat-container">

            <!-- Sidebar: Hosts List -->
            <div class="w-1/3 border-r border-gray-100 bg-white flex flex-col pt-2 rounded-l-2xl">
                <div class="px-6 py-4 flex justify-between items-center">
                    <h3 class="font-bold text-gray-900 text-lg">Messages</h3>
                    <i class="fas fa-edit text-gray-600 hover:text-gray-900 cursor-pointer"></i>
                </div>
                <div class="overflow-y-auto flex-grow px-2">
                    <?php if (empty($hosts)): ?>
                        <div class="p-6 text-center text-gray-500 text-sm">
                            You don't have any bookings yet.
                        </div>
                    <?php else: ?>
                        <?php foreach ($hosts as $host):
                            $isActive = $host['host_id'] == $selected_host_id;
                            ?>
                            <a href="?host_id=<?php echo $host['host_id']; ?>"
                                class="contact-item flex items-center p-3 mb-1 <?php echo $isActive ? 'bg-gray-100/80 font-medium' : 'hover:bg-gray-50'; ?>">
                                <div class="relative w-12 h-12 flex-shrink-0 mr-4">
                                    <div class="w-12 h-12 bg-blue-50 text-blue-600 rounded-full flex items-center justify-center font-semibold text-lg border border-blue-100 overflow-hidden">
                                        <?php if (!empty($host['profile_picture'])): ?>
                                            <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($host['profile_picture']); ?>" class="w-full h-full object-cover">
                                        <?php else: ?>
                                            <?php echo strtoupper(substr($host['host_name'], 0, 1)); ?>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($isActive && (isset($host['show_online_status']) && $host['show_online_status'] == 1)): ?>
                                        <div
                                            class="absolute bottom-0 right-0 w-3 h-3 bg-green-500 border-2 border-white rounded-full">
                                        </div>
                                    <?php endif; ?>
                                </div>
                                <div class="flex-grow min-w-0">
                                    <h4
                                        class="text-gray-900 truncate <?php echo $isActive ? 'font-semibold' : 'font-medium'; ?>">
                                        <?php echo htmlspecialchars($host['host_name']); ?></h4>
                                    <p class="text-xs text-gray-500 truncate">Host</p>
                                </div>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Main Chat Area -->
            <div class="w-2/3 flex flex-col bg-white rounded-r-2xl relative overflow-hidden" id="mainChatArea">
                <?php if ($current_host): ?>
                    <!-- Chat Header -->
                    <div
                        class="px-6 py-4 border-b border-gray-100 flex justify-between items-center bg-white shadow-sm z-10 rounded-tr-2xl">
                        <div class="flex items-center gap-3">
                            <div class="relative w-10 h-10 flex-shrink-0">
                                <div class="w-10 h-10 bg-blue-50 text-blue-600 rounded-full flex items-center justify-center font-bold overflow-hidden">
                                     <?php if (!empty($current_host['profile_picture'])): ?>
                                         <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($current_host['profile_picture']); ?>" class="w-full h-full object-cover">
                                     <?php else: ?>
                                         <?php echo strtoupper(substr($current_host['full_name'], 0, 1)); ?>
                                     <?php endif; ?>
                                </div>
                                <?php if($partner_show_online): ?>
                                    <div
                                        class="absolute bottom-0 right-0 w-2.5 h-2.5 bg-green-500 border-2 border-white rounded-full">
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div>
                                <h3 class="font-bold text-gray-900">
                                    <?php echo htmlspecialchars($current_host['full_name']); ?></h3>
                                <?php if($partner_show_online): ?>
                                    <p class="text-xs text-gray-500 font-medium">Active now</p>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="flex items-center gap-4 text-gray-600 relative">
                            <i class="fas fa-phone hover:text-gray-900 cursor-pointer" onclick="initiateCall(<?php echo $current_host['user_id']; ?>, '<?php echo addslashes($current_host['full_name']); ?>')"></i>
                            <div class="relative">
                                <i class="fas fa-info-circle hover:text-blue-500 cursor-pointer text-lg transition-colors" id="infoToggleBtn" onclick="document.getElementById('infoSidePanel').classList.remove('translate-x-full'); document.getElementById('infoSidePanel').classList.add('translate-x-0')"></i>
                            </div>
                        </div>
                    </div>

                    <!-- Messages View -->
                    <div class="p-6 messages-box flex flex-col gap-3 bg-white" id="chatBox">
                        <!-- Messages injected via JS -->
                        <div class="text-center text-gray-400 py-10" id="loadingMessages">
                            <i class="fas fa-spinner fa-spin text-2xl mb-2"></i><br>Decrypting messages...
                        </div>
                    </div>

                    <!-- Input Area -->
                    <div class="p-4 bg-white flex flex-col border-t border-gray-100 rounded-b-2xl">
                        <div id="profanityWarning" class="text-red-500 text-xs font-bold mb-2 hidden"><i
                                class="fas fa-exclamation-triangle"></i> This message contains inappropriate language and
                            cannot be sent.</div>
                        <form id="sendMessageForm" class="flex items-end gap-2" enctype="multipart/form-data">
                            <input type="hidden" name="receiver_id" value="<?php echo $selected_host_id; ?>">

                            <div class="flex-grow input-pill px-2 py-1 flex items-end">
                                <label for="attachmentInput"
                                    class="h-[40px] w-[40px] flex items-center justify-center text-gray-500 hover:text-blue-500 hover-scale cursor-pointer transition-colors flex-shrink-0 mb-1"
                                    title="Attach Image or Document">
                                    <i class="far fa-image text-2xl"></i>
                                </label>
                                <input type="file" name="attachment" id="attachmentInput" class="hidden"
                                    accept=".jpg,.jpeg,.png,.gif,.docx">

                                <div class="flex-grow relative flex items-center">
                                    <textarea name="message" id="messageInput" rows="1"
                                        class="w-full pl-2 pr-2 py-3 bg-transparent border-none focus:outline-none focus:ring-0 resize-none text-gray-800"
                                        placeholder="Message..."></textarea>
                                </div>

                                <button type="submit" id="sendBtn"
                                    class="h-[40px] px-4 text-blue-500 hover:text-blue-600 font-semibold transition-colors flex items-center justify-center flex-shrink-0 mb-1 disabled:opacity-50">
                                    Send
                                </button>
                            </div>
                        </form>
                        <div id="attachmentPreview" class="text-blue-600 text-xs mt-2 hidden font-medium px-4"></div>
                    </div>

                    <!-- Slide-over Info Panel -->
                    <div id="infoSidePanel" class="absolute top-0 right-0 h-full w-full sm:w-80 bg-white z-50 transform translate-x-full transition-transform duration-300 shadow-2xl flex flex-col border-l border-gray-100 rounded-r-2xl overflow-hidden">
                        <!-- Header -->
                        <div class="flex-shrink-0 px-6 py-5 border-b border-gray-100 flex items-center justify-between bg-white shadow-sm z-20 relative">
                            <h3 class="font-bold text-gray-900 text-lg flex items-center gap-2">
                                <i class="fas fa-info-circle text-blue-500"></i> Chat Details
                            </h3>
                            <button type="button" class="w-8 h-8 flex items-center justify-center rounded-full bg-gray-100 text-gray-500 hover:bg-red-50 hover:text-red-500 focus:outline-none transition-colors" onclick="document.getElementById('infoSidePanel').classList.remove('translate-x-0'); document.getElementById('infoSidePanel').classList.add('translate-x-full')">
                                <i class="fas fa-times text-lg"></i>
                            </button>
                        </div>
                        
                        <!-- Body -->
                        <div class="flex-1 p-6 overflow-y-auto bg-gray-50 flex flex-col gap-6 min-h-0 relative z-10 w-full">
                            <!-- Search Section -->
                            <div class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100 flex-shrink-0">
                                <h4 class="font-bold text-gray-800 text-sm mb-3"><i class="fas fa-search mr-2 text-blue-500"></i>Search in chat</h4>
                                <div class="relative">
                                    <input type="text" id="chatSearch"
                                        class="w-full pl-10 pr-4 py-2.5 text-sm bg-gray-50 border border-gray-200 rounded-xl focus:outline-none focus:border-blue-500 focus:ring-2 focus:ring-blue-100 transition-all font-medium text-gray-700"
                                        placeholder="Search messages...">
                                    <i class="fas fa-search absolute left-4 top-3.5 text-gray-400 text-sm"></i>
                                </div>
                                <div id="searchNav" class="hidden mt-3 flex items-center justify-between text-xs text-gray-500 bg-blue-50 px-4 py-2 rounded-xl border border-blue-100">
                                    <span id="searchCount" class="font-semibold text-blue-700">0 of 0</span>
                                    <div class="flex gap-2">
                                        <button type="button" id="searchPrev"
                                            class="w-7 h-7 flex items-center justify-center bg-white border border-blue-200 shadow-sm hover:bg-blue-50 rounded-lg text-blue-600 transition-colors"><i
                                                class="fas fa-chevron-up"></i></button>
                                        <button type="button" id="searchNext"
                                            class="w-7 h-7 flex items-center justify-center bg-white border border-blue-200 shadow-sm hover:bg-blue-50 rounded-lg text-blue-600 transition-colors"><i
                                                class="fas fa-chevron-down"></i></button>
                                    </div>
                                </div>
                            </div>

                            <!-- Filter Section -->
                            <div class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100 flex-shrink-0">
                                <h4 class="font-bold text-gray-800 text-sm mb-3"><i class="fas fa-filter mr-2 text-blue-500"></i>Filter messages</h4>
                                <div class="flex flex-col gap-2" id="filterGroup">
                                    <button type="button"
                                        class="px-4 py-3 text-sm rounded-xl bg-blue-100 text-blue-700 font-bold transition-colors filter-btn text-left flex items-center shadow-sm"
                                        data-filter="all"><i class="fas fa-comments mr-3 w-5 text-center"></i> Chat Thread</button>
                                    <button type="button"
                                        class="px-4 py-3 text-sm rounded-xl bg-gray-50 text-gray-600 hover:bg-gray-100 hover:text-gray-900 border border-gray-200 font-semibold transition-colors filter-btn text-left flex items-center"
                                        data-filter="all_media"><i class="fas fa-th-large mr-3 w-5 text-center text-purple-500"></i> All Media</button>
                                    <button type="button"
                                        class="px-4 py-3 text-sm rounded-xl bg-gray-50 text-gray-600 hover:bg-gray-100 hover:text-gray-900 border border-gray-200 font-semibold transition-colors filter-btn text-left flex items-center"
                                        data-filter="image"><i class="fas fa-image mr-3 w-5 text-center text-indigo-500"></i> Images</button>
                                    <button type="button"
                                        class="px-4 py-3 text-sm rounded-xl bg-gray-50 text-gray-600 hover:bg-gray-100 hover:text-gray-900 border border-gray-200 font-semibold transition-colors filter-btn text-left flex items-center"
                                        data-filter="file"><i class="fas fa-file-alt mr-3 w-5 text-center text-orange-500"></i> Documents</button>
                                </div>
                            </div>
                            
                            <!-- ⚙ Chat Settings (Self) -->
                            <?php
                                // Fetch current user's settings
                                $my_id = $_SESSION['user_id'];
                                $my_prefs = get_single_result("SELECT show_online_status, show_last_seen, read_receipts FROM users WHERE user_id = ?", [$my_id]);
                                $my_online = isset($my_prefs['show_online_status']) ? (int)$my_prefs['show_online_status'] : 1;
                                $my_read = isset($my_prefs['read_receipts']) ? (int)$my_prefs['read_receipts'] : 1;
                            ?>
                            <div class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100 flex-shrink-0">
                                <h4 class="font-bold text-gray-800 text-sm mb-4"><i class="fas fa-cog mr-2 text-blue-500"></i>Chat Settings</h4>
                                
                                <div class="flex items-center justify-between mb-4">
                                    <div>
                                        <div class="text-sm font-semibold text-gray-800">Show online status</div>
                                        <div class="text-xs text-gray-500">Let others see when you're active</div>
                                    </div>
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="checkbox" class="sr-only peer chat-setting-toggle" data-setting="show_online_status" <?php echo $my_online ? 'checked' : ''; ?>>
                                        <div class="w-9 h-5 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-500"></div>
                                    </label>
                                </div>

                                <div class="flex items-center justify-between">
                                    <div>
                                        <div class="text-sm font-semibold text-gray-800">Read receipts</div>
                                        <div class="text-xs text-gray-500">Show when I read messages</div>
                                    </div>
                                    <label class="relative inline-flex items-center cursor-pointer">
                                        <input type="checkbox" class="sr-only peer chat-setting-toggle" data-setting="read_receipts" <?php echo $my_read ? 'checked' : ''; ?>>
                                        <div class="w-9 h-5 bg-gray-200 peer-focus:outline-none rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:border-gray-300 after:border after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:bg-blue-500"></div>
                                    </label>
                                </div>
                            </div>
                            
                            <!-- Participant Info -->
                            <div class="bg-white p-5 rounded-2xl shadow-sm border border-gray-100 text-center relative overflow-hidden flex-shrink-0">
                                <div class="absolute top-0 left-0 w-full h-12 bg-gradient-to-r from-blue-400 to-blue-600"></div>
                                <div class="w-20 h-20 bg-white text-blue-600 rounded-full flex items-center justify-center font-bold text-3xl mx-auto mb-3 relative z-10 border-4 border-white shadow-md mt-2 overflow-hidden">
                                     <?php if (!empty($current_host['profile_picture'])): ?>
                                         <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($current_host['profile_picture']); ?>" class="w-full h-full object-cover">
                                     <?php else: ?>
                                         <?php echo strtoupper(substr($current_host['full_name'], 0, 1)); ?>
                                     <?php endif; ?>
                                </div>
                                <h4 class="font-bold text-gray-900 text-lg"><?php echo htmlspecialchars($current_host['full_name']); ?></h4>
                                <p class="text-sm text-gray-500 font-medium mb-3">Host</p>

                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="flex flex-col items-center justify-center h-full text-gray-400">
                        <div class="w-24 h-24 bg-gray-100 rounded-full flex items-center justify-center mb-4">
                            <i class="fas fa-comments text-4xl text-gray-300"></i>
                        </div>
                        <h2 class="text-xl font-medium text-gray-600 mb-2">Your Messages</h2>
                        <p class="text-gray-500">Select a host from the list to start chatting.</p>
                    </div>
                <?php endif; ?>
            </div>

        </div>
    </div>

    <!-- Image Lightbox Modal -->
    <div id="imageModal" class="fixed inset-0 z-[99999] hidden flex items-center justify-center bg-black/95 backdrop-blur-sm" onclick="closeFullscreenImage()">
        <button type="button" onclick="closeFullscreenImage()" class="absolute top-6 right-8 text-white hover:text-red-500 text-6xl font-light cursor-pointer z-[100000] drop-shadow-lg">&times;</button>
        <img id="fullscreenImg" src="" class="max-h-[90vh] max-w-[90vw] rounded-lg shadow-2xl object-contain relative z-50" onclick="event.stopPropagation()">
    </div>

    <!-- JavaScript to handle chat -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
    <script>
        function openFullscreenImage(src) {
            $('#fullscreenImg').attr('src', src);
            $('#imageModal').removeClass('hidden');
        }
        function closeFullscreenImage() {
            $('#imageModal').addClass('hidden');
        }

        $(document).ready(function () {
            const chatBox = $('#chatBox');
            const hostId = <?php echo $selected_host_id; ?>;
            let pollingInterval;

            if (hostId > 0) {
                fetchProhibitedWords();
                fetchMessages();
                pollingInterval = setInterval(fetchMessages, 5000); // Poll every 5s
            }

            let prohibitedWords = [];
            function fetchProhibitedWords() {
                $.getJSON('../ajax/messages_api.php', { action: 'fetch_prohibited_words' }, function (res) {
                    if (res.success && res.words) {
                        prohibitedWords = res.words;
                    }
                });
            }

            function fetchMessages() {
                $.ajax({
                    url: '../ajax/messages_api.php',
                    type: 'GET',
                    data: { action: 'fetch_messages', chat_with: hostId },
                    dataType: 'json',
                    success: function (res) {
                        if (res.success) {
                            renderMessages(res.messages);
                        }
                    }
                });
            }

            window.deleteMessage = function (id, type) {
                if (!confirm(`Are you sure you want to delete this message ${type === 'everyone' ? 'for everyone' : 'for yourself'}?`)) return;
                $.post('../ajax/messages_api.php', { action: 'delete_message', message_id: id, delete_type: type }, function (res) {
                    if (res.success) {
                        fetchMessages();
                    } else {
                        alert(res.message || 'Failed to delete message.');
                    }
                }, 'json');
            }

            let allMessages = [];
            let currentFilter = 'all';
            let searchQuery = '';
            let rawDataCache = '';

            function renderMessages(messages, force = false) {
                allMessages = messages;
                let filtered = messages;

                if (currentFilter === 'image') filtered = messages.filter(m => m.file_path && m.file_type === 'image');
                if (currentFilter === 'file') filtered = messages.filter(m => m.file_path && m.file_type === 'file');
                if (currentFilter === 'all_media') filtered = messages.filter(m => m.file_path);

                if (filtered.length === 0) {
                    let msgHTML = `
                        <div class="text-center text-gray-400 py-10 flex flex-col items-center justify-center h-full">
                            <i class="fas fa-search text-4xl mb-3 text-gray-300"></i>
                            <p>${searchQuery || currentFilter !== 'all' ? 'No items found.' : 'No messages yet. Say hello!'}</p>
                        </div>
                    `;
                    if (chatBox.data('last-html') !== msgHTML || force) {
                        chatBox.html(msgHTML);
                        chatBox.data('last-html', msgHTML);
                        rawDataCache = '';
                    }
                    return;
                }

                let html = '';

                if (currentFilter === 'image' || currentFilter === 'all_media') {
                    // GRID TYPE layout
                    html += '<div class="grid grid-cols-3 sm:grid-cols-4 md:grid-cols-5 gap-3 w-full p-2 auto-rows-max">';
                    filtered.forEach(msg => {
                        const proxyUrl = `../public/access_file.php?file=${encodeURIComponent(msg.file_path.replace('uploads/', ''))}`;
                        if (msg.file_type === 'image') {
                            html += `<div class="aspect-square bg-gray-100 rounded-xl overflow-hidden cursor-pointer hover:opacity-90 shadow-sm border border-gray-200" onclick="openFullscreenImage('${proxyUrl}')" title="${msg.sent_at}"><img src="${proxyUrl}" class="w-full h-full object-cover"></div>`;
                        } else {
                            html += `<a href="${proxyUrl}" download="${escapeHtml(msg.original_file_name)}" class="aspect-square bg-blue-50 flex flex-col items-center justify-center rounded-xl border border-blue-100 hover:bg-blue-100 transition-colors shadow-sm p-2 text-center group" title="${msg.sent_at}">
                               <i class="fas fa-file-alt text-3xl text-blue-500 mb-2 group-hover:scale-110 transition-transform"></i>
                               <span class="text-[11px] text-gray-700 font-medium w-full line-clamp-2 px-1 leading-tight">${escapeHtml(msg.original_file_name)}</span>
                            </a>`;
                        }
                    });
                    html += '</div>';
                }
                else if (currentFilter === 'file') {
                    // BASELINE TYPE (LIST) layout
                    html += '<div class="flex flex-col gap-2 w-full p-2">';
                    filtered.forEach(msg => {
                        const proxyUrl = `../public/access_file.php?file=${encodeURIComponent(msg.file_path.replace('uploads/', ''))}`;
                        let metadata = escapeHtml(msg.original_file_name);
                        html += `
                           <a href="${proxyUrl}" download="${metadata}" class="flex items-center gap-3 p-3 bg-white border border-gray-200 rounded-xl hover:bg-blue-50 transition-colors shadow-sm w-full group">
                               <div class="w-10 h-10 bg-blue-100 text-blue-600 rounded-lg flex items-center justify-center flex-shrink-0 group-hover:bg-blue-500 group-hover:text-white transition-colors"><i class="fas fa-file-alt text-lg"></i></div>
                               <div class="flex-grow min-w-0"><p class="text-sm font-semibold text-gray-800 truncate">${metadata}</p><p class="text-[10px] text-gray-400 mt-0.5">${msg.sent_at}</p></div>
                               <i class="fas fa-download text-gray-400 group-hover:text-blue-600 transition-colors mr-2"></i>
                           </a>
                        `;
                    });
                    html += '</div>';
                }
                else {
                    // CHAT TYPE layout
                    filtered.forEach(msg => {
                        const isMine = msg.is_mine;
                        const bubbleClass = isMine ? 'msg-mine' : 'msg-other';

                        let contentHtml = '';

                        if (msg.is_deleted) {
                            contentHtml = `<div class="text-sm italic text-gray-500 flex items-center gap-2"><i class="fas fa-ban"></i> This message was deleted</div>`;
                        } else {
                            let textContent = escapeHtml(msg.message || '');

                            if (searchQuery && textContent.toLowerCase().includes(searchQuery.toLowerCase())) {
                                const regex = new RegExp(`(${searchQuery})`, "gi");
                                textContent = textContent.replace(regex, "<mark class='search-match bg-yellow-200 rounded px-1 text-black'>$1</mark>");
                            }

                            if (textContent) contentHtml += `<p class="text-sm break-words">${textContent}</p>`;

                            if (msg.file_path) {
                                if (msg.file_type === 'image') {
                                    const proxyUrl = `../public/access_file.php?file=${encodeURIComponent(msg.file_path.replace('uploads/', ''))}`;
                                    contentHtml += `<div class="mt-2"><img src="${proxyUrl}" class="rounded shadow-sm max-h-[150px] cursor-pointer hover:opacity-90 transition-opacity" onclick="openFullscreenImage('${proxyUrl}')"></div>`;
                                } else {
                                    const proxyUrl = `../public/access_file.php?file=${encodeURIComponent(msg.file_path.replace('uploads/', ''))}`;
                                    contentHtml += `
                                        <div class="mt-2 border border-gray-200 rounded bg-white text-gray-800 p-2 flex items-center justify-between gap-3 shadow-sm">
                                            <div class="flex items-center gap-2 text-sm max-w-[200px] overflow-hidden">
                                                <i class="fas fa-file-word text-blue-500 text-lg"></i>
                                                <span class="truncate">${escapeHtml(msg.original_file_name)}</span>
                                            </div>
                                            <a href="${proxyUrl}" download="${escapeHtml(msg.original_file_name)}" class="text-blue-600 hover:text-blue-800" title="Download"><i class="fas fa-download"></i></a>
                                        </div>
                                    `;
                                }
                            }
                        }

                        let deleteMenu = '';
                        if (!msg.is_deleted) {
                            let deleteEveryoneAttr = msg.can_delete_everyone ? '' : 'hidden';
                            deleteMenu = `
                                <div class="relative group ml-2 mr-2 mt-1 z-20">
                                    <button class="text-gray-400 hover:text-gray-600 px-2 outline-none focus:outline-none"><i class="fas fa-ellipsis-v"></i></button>
                                    <div class="absolute ${isMine ? 'right-full mr-2' : 'left-full ml-2'} bottom-0 mb-1 hidden group-hover:block bg-white shadow-lg border border-gray-200 rounded py-1 w-36">
                                        <button onclick="deleteMessage(${msg.message_id}, 'me')" class="w-full text-left px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-100">Delete for me</button>
                                        <button onclick="deleteMessage(${msg.message_id}, 'everyone')" class="${deleteEveryoneAttr} w-full text-left px-3 py-1.5 text-xs text-red-600 hover:bg-red-50">Delete for everyone</button>
                                    </div>
                                </div>
                            `;
                        }

                        html += `
                            <div class="flex flex-col w-full mb-1">
                                <div class="flex ${isMine ? 'justify-end' : 'justify-start'} items-end">
                                    ${!isMine && deleteMenu ? deleteMenu : ''}
                                    <div class="msg-bubble ${bubbleClass} shadow-sm">
                                        ${contentHtml}
                                    </div>
                                    ${isMine && deleteMenu ? deleteMenu : ''}
                                </div>
                                <span class="text-[11px] text-gray-400 mt-1 ${isMine ? 'text-right' : 'text-left'}">${msg.sent_at}</span>
                            </div>
                        `;
                    });
                }

                const isAtBottom = chatBox.prop("scrollHeight") - chatBox.scrollTop() <= chatBox.outerHeight() + 50;
                
                let newlyGeneratedCache = JSON.stringify(messages) + currentFilter + searchQuery;

                if (rawDataCache !== newlyGeneratedCache || force) {
                    chatBox.html(html);
                    rawDataCache = newlyGeneratedCache;
                    
                    if (searchQuery && currentFilter === 'all') {
                        setTimeout(updateSearchNav, 50);
                    } else if (isAtBottom) {
                        scrollToBottom();
                    }
                }
            }

            let matchIndex = -1;
            let totalMatches = 0;

            function updateSearchNav() {
                let matches = $('.search-match');
                totalMatches = matches.length;
                if (totalMatches > 0) {
                    $('#searchNav').removeClass('hidden');
                    if (matchIndex < 0) matchIndex = 0;
                    if (matchIndex >= totalMatches) matchIndex = totalMatches - 1;

                    $('#searchCount').text(`${matchIndex + 1} of ${totalMatches}`);

                    $('.search-match').removeClass('ring-2 ring-blue-600 bg-yellow-400 font-bold scale-110 shadow-sm').addClass('bg-yellow-200');
                    let current = $(matches[matchIndex]);
                    current.removeClass('bg-yellow-200').addClass('ring-2 ring-blue-600 bg-yellow-400 font-bold scale-110 shadow-sm transition-all');

                    // scroll to it
                    let scrollTo = current.offset().top - chatBox.offset().top + chatBox.scrollTop() - chatBox.height() / 2;
                    chatBox.animate({ scrollTop: scrollTo }, 300);
                } else {
                    $('#searchNav').addClass('hidden');
                }
            }

            $('#searchNext').on('click', function () {
                if (totalMatches > 0) {
                    matchIndex = (matchIndex + 1) % totalMatches;
                    updateSearchNav();
                }
            });

            $('#searchPrev').on('click', function () {
                if (totalMatches > 0) {
                    matchIndex = (matchIndex - 1 + totalMatches) % totalMatches;
                    updateSearchNav();
                }
            });

            $('.filter-btn').on('click', function () {
                $('.filter-btn').removeClass('bg-blue-100 text-blue-700').addClass('bg-gray-100 text-gray-600');
                $(this).removeClass('bg-gray-100 text-gray-600').addClass('bg-blue-100 text-blue-700');
                currentFilter = $(this).data('filter');
                renderMessages(allMessages);
                setTimeout(scrollToBottom, 50);
            });

            $('#chatSearch').on('input', function () {
                searchQuery = $(this).val().trim();
                matchIndex = -1; // reset
                renderMessages(allMessages);
                if (searchQuery) updateSearchNav();
            });

            // File Attachment UI

            // Profanity Filter Check Dynamic
            $('#messageInput').on('keyup input', function () {
                const msg = $(this).val().toLowerCase();
                let normalizedMsg = msg.replace(/[@$1!034+]/g, match => {
                    const map = { '@': 'a', '$': 's', '1': 'i', '!': 'i', '0': 'o', '3': 'e', '4': 'a', '+': 't' };
                    return map[match];
                });
                let noSpaceMsg = normalizedMsg.replace(/[\s\.\-_]/g, '');

                let isSevere = false;
                let isMild = false;

                for (let pw of prohibitedWords) {
                    let word = pw.word.toLowerCase();
                    let match = false;
                    let regex = new RegExp("\\b" + word + "\\b", "i");

                    if (regex.test(msg)) {
                        match = true;
                    } else if (normalizedMsg.includes(word) || noSpaceMsg.includes(word)) {
                        match = true;
                    }

                    if (match) {
                        if (pw.severity === 'severe') isSevere = true;
                        if (pw.severity === 'mild') isMild = true;
                    }
                }

                if (isSevere) {
                    $('#profanityWarning').html('<i class="fas fa-exclamation-triangle"></i> This message contains highly inappropriate language and cannot be sent.').removeClass('hidden text-yellow-600').addClass('text-red-500');
                    $('#sendBtn').prop('disabled', true).addClass('opacity-50 cursor-not-allowed');
                } else if (isMild) {
                    $('#profanityWarning').html('<i class="fas fa-info-circle"></i> Note: Mild offensive words will be automatically masked with asterisks.').removeClass('hidden text-red-500').addClass('text-yellow-600');
                    $('#sendBtn').prop('disabled', false).removeClass('opacity-50 cursor-not-allowed');
                } else {
                    $('#profanityWarning').addClass('hidden');
                    $('#sendBtn').prop('disabled', false).removeClass('opacity-50 cursor-not-allowed');
                }
            });

            function scrollToBottom() {
                chatBox.scrollTop(chatBox.prop("scrollHeight"));
            }

            $('#sendMessageForm').on('submit', function (e) {
                e.preventDefault();
                if ($('#sendBtn').prop('disabled')) return;

                const btn = $('#sendBtn');
                const formData = new FormData(this);
                formData.append('action', 'send_message');

                const msg = $('#messageInput').val().trim();
                const file = $('#attachmentInput').val();

                if (!msg && !file) return;

                btn.prop('disabled', true).html('<i class="fas fa-spinner fa-spin"></i>');

                $.ajax({
                    url: '../ajax/messages_api.php',
                    type: 'POST',
                    data: formData,
                    contentType: false,
                    processData: false,
                    dataType: 'json',
                    success: function (res) {
                        if (res.success) {
                            $('#messageInput').val('').trigger('input');
                            $('#attachmentInput').val('');
                            $('#attachmentPreview').addClass('hidden').empty();
                            fetchMessages();
                            setTimeout(scrollToBottom, 300);
                        } else {
                            alert('Failed to send: ' + res.message);
                        }
                    },
                    complete: function () {
                        btn.prop('disabled', false).html('Send');
                        $('#messageInput').focus();
                    }
                });
            });

            // Auto-resize textarea
            $('#messageInput').on('input', function () {
                this.style.height = 'auto';
                this.style.height = (this.scrollHeight < 100 ? this.scrollHeight : 100) + 'px';
            });

            function escapeHtml(unsafe) {
                return unsafe
                    .replace(/&/g, "&amp;")
                    .replace(/</g, "&lt;")
                    .replace(/>/g, "&gt;")
                    .replace(/"/g, "&quot;")
                    .replace(/'/g, "&#039;")
                    .replace(/\n/g, "<br>");
            }
            
            // Chat Settings Switch
            $('.chat-setting-toggle').on('change', function() {
                const sn = $(this).data('setting');
                const sv = $(this).is(':checked') ? 1 : 0;
                const payload = {}; payload[sn] = sv;
                $.post('../ajax/update_chat_settings.php', payload);
            });
        });
    </script>
    <!-- Call UI -->
    <?php include '../includes/call_ui.php'; ?>
</body>

</html>