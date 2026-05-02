<?php
// ajax/ai_chatbot_api.php
include '../includes/session.php';
include '../includes/functions.php';
include '../includes/auth.php';
include '../includes/ai_engine.php';
include '../includes/encryption.php';

header('Content-Type: application/json');

if (!isLoggedIn() || !in_array($_SESSION['role'], ['host', 'manager'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$action = $_REQUEST['action'] ?? '';
$host_id = $_SESSION['user_id'];

if ($action === 'analyze_chat') {
    $renter_id = isset($_GET['renter_id']) ? (int)$_GET['renter_id'] : 0;

    if (!$renter_id) {
        echo json_encode(['success' => false, 'message' => 'Missing renter_id']);
        exit;
    }

    // 1. Get the most recent message from the renter to the host
    $sql = "SELECT message, is_encrypted FROM messages 
            WHERE sender_id = ? AND receiver_id = ? AND is_deleted_everyone = 0 
            ORDER BY sent_at DESC LIMIT 1";
    $latest_msg_row = get_single_result($sql, [$renter_id, $host_id]);

    if (!$latest_msg_row || empty($latest_msg_row['message'])) {
        echo json_encode(['success' => true, 'has_suggestion' => false]);
        exit;
    }

    $message_text = $latest_msg_row['is_encrypted'] ? decrypt_message($latest_msg_row['message']) : $latest_msg_row['message'];

    // 2. Get the active or most recent reservation for context
    $sql_res = "SELECT u.unit_id, u.unit_name, u.check_in_time, u.check_out_time, u.parking_info, u.house_rules, u.street_address, u.city 
                FROM reservations r 
                JOIN units u ON r.unit_id = u.unit_id 
                WHERE r.user_id = ? AND u.host_id = ? 
                ORDER BY r.created_at DESC LIMIT 1";
    $unit_data = get_single_result($sql_res, [$renter_id, $host_id]);

    $context = [];
    if ($unit_data) {
        $context = [
            'unit_name' => $unit_data['unit_name'],
            'check_in_time' => $unit_data['check_in_time'],
            'check_out_time' => $unit_data['check_out_time'],
            'parking_info' => $unit_data['parking_info'],
            'house_rules' => $unit_data['house_rules'],
            'address' => trim($unit_data['street_address'] . ', ' . $unit_data['city'], ', ')
        ];
        
        // Fetch amenities for pet/wifi checks
        $sql_amenities = "SELECT a.amenity_name 
                          FROM unit_amenities ua 
                          JOIN amenities a ON ua.amenity_id = a.amenity_id 
                          WHERE ua.unit_id = ?";
        $amenities = get_multiple_results($sql_amenities, [$unit_data['unit_id']]);
        if ($amenities) {
            $context['amenities'] = implode(', ', array_column($amenities, 'amenity_name'));
        } else {
            $context['amenities'] = '';
        }
    }

    // 3. Process with AI Engine
    $aiEngine = new AIEngine(); // Uses LocalNLPEngine by default
    $analysis = $aiEngine->processMessage($message_text, $context);

    // 4. Return results
    echo json_encode([
        'success' => true,
        'has_suggestion' => !empty($analysis['suggestions']) || $analysis['is_urgent'],
        'is_urgent' => $analysis['is_urgent'],
        'urgent_reason' => $analysis['urgent_reason'],
        'suggestions' => $analysis['suggestions'],
        // Include the message analyzed for debugging/tracking
        'analyzed_message' => strlen($message_text) > 50 ? substr($message_text, 0, 50) . '...' : $message_text
    ]);
    exit;
}

if ($action === 'get_quick_templates') {
    $renter_id = isset($_GET['renter_id']) ? (int)$_GET['renter_id'] : 0;
    
    $sql = "SELECT template_id, title, message FROM notification_templates 
            WHERE host_id = ? AND trigger_event = 'manual_send' 
            ORDER BY template_id DESC LIMIT 10";
    $templates = get_multiple_results($sql, [$host_id]);
    
    if ($renter_id && $templates) {
        $guest_name = 'Guest';
        $unit_name = 'our unit';
        $check_in_date = 'your arrival date';
        
        $sql_res = "SELECT r.check_in_date, u.unit_name, users.full_name 
                    FROM reservations r 
                    JOIN units u ON r.unit_id = u.unit_id 
                    JOIN users ON r.user_id = users.user_id
                    WHERE r.user_id = ? AND u.host_id = ? 
                    ORDER BY r.created_at DESC LIMIT 1";
        $res_data = get_single_result($sql_res, [$renter_id, $host_id]);
        
        if ($res_data) {
            $guest_name = explode(' ', trim($res_data['full_name']))[0]; // First name
            $unit_name = $res_data['unit_name'];
            $check_in_date = date('F j, Y', strtotime($res_data['check_in_date']));
        } else {
            // fallback to just guest name
            $user = get_single_result("SELECT full_name FROM users WHERE user_id = ?", [$renter_id]);
            if ($user) $guest_name = explode(' ', trim($user['full_name']))[0];
        }
        
        foreach ($templates as &$t) {
            $t['message'] = str_replace(
                ['{guest_name}', '{unit_name}', '{check_in_date}'],
                [$guest_name, $unit_name, $check_in_date],
                $t['message']
            );
        }
    }
    
    echo json_encode(['success' => true, 'templates' => $templates]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action']);
?>
