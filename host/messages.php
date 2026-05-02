<?php
// host/messages.php
include '../includes/session.php';
include '../includes/functions.php';
include '../includes/encryption.php';
checkRole(['host', 'manager']);

$host_id = $_SESSION['user_id'];

// Fetch Contacts
$renters = get_multiple_results("
    SELECT DISTINCT u.user_id as renter_id, u.full_name as renter_name, u.profile_picture, u.show_online_status
    FROM (
        SELECT sender_id as contact_id FROM messages WHERE receiver_id = ?
        UNION
        SELECT receiver_id as contact_id FROM messages WHERE sender_id = ?
        UNION
        SELECT r.user_id as contact_id FROM reservations r JOIN units un ON r.unit_id = un.unit_id WHERE un.host_id = ?
    ) as contacts
    JOIN users u ON contacts.contact_id = u.user_id
    WHERE u.user_id != ?", [$host_id, $host_id, $host_id, $host_id]);

// Selected Renter
$selected_renter_id = isset($_GET['renter_id']) ? (int)$_GET['renter_id'] : (count($renters) > 0 ? $renters[0]['renter_id'] : 0);
$current_renter = $selected_renter_id ? get_single_result("SELECT * FROM users WHERE user_id = ?", [$selected_renter_id]) : null;

// Determine if partner permits online status display
$partner_show_online = ($current_renter && isset($current_renter['show_online_status'])) ? (int)$current_renter['show_online_status'] : 1;

$page_title = 'Guest Messaging';

ob_start();
?>
<style>
    @import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
    
    .inbox-container { 
        height: calc(100vh - 150px); 
        background: #fff; 
        border-radius: 24px; 
        box-shadow: 0 10px 40px -10px rgba(0,0,0,0.08); 
        border: 1px solid #f1f5f9;
        display: flex; 
        overflow: hidden; 
        font-family: 'Inter', sans-serif;
    }
    .inbox-sidebar { width: 320px; border-right: 1px solid #f1f5f9; display: flex; flex-direction: column; background: #fff; }
    .inbox-item { padding: 12px 16px; margin: 4px 12px; border-radius: 16px; cursor: pointer; transition: all 0.2s ease; display: flex; align-items: center; text-decoration: none; color: inherit; }
    .inbox-item:hover { background: #f8fafc; }
    .inbox-item.active { background: #f1f5f9; font-weight: 600; }
    .avatar-sm { width: 48px; height: 48px; background: #f0f9ff; color: #0095f6; border: 1px solid #e0f2fe; border-radius: 50%; display: grid; place-items: center; font-weight: bold; font-size: 1.1rem; margin-right: 12px; flex-shrink: 0; }
    .avatar-sm.active-dot { position: relative; }
    .avatar-sm.active-dot::after { content: ''; position: absolute; bottom: 0; right: 0; width: 12px; height: 12px; background: #22c55e; border: 2px solid #fff; border-radius: 50%; }
    
    .chat-area { flex-grow: 1; display: flex; flex-direction: column; background: #fff; }
    .chat-header { padding: 16px 24px; border-bottom: 1px solid #f1f5f9; background: #fff; display: flex; align-items: center; justify-content: space-between; }
    .chat-messages { flex-grow: 1; overflow-y: auto; padding: 24px; background: #fff; display: flex; flex-direction: column; gap: 12px; scroll-behavior: smooth; }
    
    /* Scrollbar */
    .chat-messages::-webkit-scrollbar { width: 5px; }
    .chat-messages::-webkit-scrollbar-track { background: transparent; }
    .chat-messages::-webkit-scrollbar-thumb { background: #e2e8f0; border-radius: 10px; }
    .chat-messages::-webkit-scrollbar-thumb:hover { background: #cbd5e1; }

    .chat-input-area { padding: 16px 24px; background: #fff; border-top: 1px solid #f1f5f9; }
    
    .msg-group { display: flex; flex-direction: column; max-width: 70%; }
    .msg-mine { align-self: flex-end; }
    .msg-other { align-self: flex-start; }
    
    .bubble { padding: 12px 18px; border-radius: 22px; font-size: 0.95rem; line-height: 1.4; box-shadow: 0 1px 2px rgba(0,0,0,0.05); }
    .bubble-mine { background: linear-gradient(135deg, #0095f6 0%, #3b82f6 100%); color: white; border-bottom-right-radius: 4px; box-shadow: 0 2px 5px rgba(0, 149, 246, 0.2); }
    .bubble-other { background: #efefef; color: #262626; border-bottom-left-radius: 4px; border: none; }
    
    .search-bar { background: #fff; border-bottom: 1px solid #f1f5f9; padding: 8px 24px; }
    .search-match { background: #fef08a !important; color: #000 !important; border-radius: 2px; }
    
    /* Input Pill Styling */
    .input-wrapper { background: #efefef; border-radius: 24px; display: flex; align-items: flex-end; padding: 4px 8px; transition: all 0.2s ease; }
    .input-wrapper:focus-within { background: #fff; box-shadow: inset 0 0 0 1px #0095f6; }
    textarea.msg-input { border: none; background: transparent; border-radius: 0; padding: 12px 16px; resize: none; overflow-y: auto !important; max-height: 120px; flex-grow: 1; outline: none !important; box-shadow: none !important; color: #262626; }
    
    .btn-icon-send { color: #0095f6; font-weight: 600; background: transparent; border: none; padding: 0 16px; height: 40px; display: flex; align-items: center; margin-bottom: 4px; transition: color 0.2s; }
    .btn-icon-send:hover { color: #3b82f6; }
    .btn-icon-send:disabled { opacity: 0.5; cursor: not-allowed; }
    .btn-icon-attach { color: #8e8e8e; background: transparent; border: none; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; font-size: 1.5rem; margin-bottom: 4px; transition: transform 0.2s, color 0.2s; cursor: pointer; }
    .btn-icon-attach:hover { color: #0095f6; transform: scale(1.05); }
</style>
<?php
$extra_css = ob_get_clean();

include '../templates/host_layout_header.php';
?>

<div class="page-header mb-4">
    <div>
        <h1 class="page-title"><i class="fas fa-comments me-2 text-primary"></i>Guest Concierge</h1>
        <p class="text-muted">Encrypted communication channel with your renters</p>
    </div>
    <div class="page-actions">
        <a href="automation_settings.php" class="btn btn-outline-primary btn-sm rounded-pill px-3"><i class="fas fa-robot me-1"></i> Auto-Replies</a>
    </div>
</div>

<div class="inbox-container">
    <!-- Chats Sidebar -->
    <div class="inbox-sidebar pt-2">
        <div class="px-4 py-3 d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fw-bold" style="color: #262626;">Messages</h5>
            <i class="fas fa-edit text-muted" style="cursor: pointer;"></i>
        </div>
        <div class="flex-grow-1 overflow-auto mt-1">
            <?php foreach($renters as $r): ?>
                <a href="?renter_id=<?php echo $r['renter_id']; ?>" class="inbox-item <?php echo $r['renter_id'] == $selected_renter_id ? 'active' : ''; ?>">
                    <div class="avatar-sm <?php echo ($r['renter_id'] == $selected_renter_id && (isset($r['show_online_status']) && $r['show_online_status'] == 1)) ? 'active-dot' : ''; ?> overflow-hidden" style="padding: 0;">
                        <?php if (!empty($r['profile_picture'])): ?>
                            <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($r['profile_picture']); ?>" class="w-100 h-100 object-fit-cover" style="border-radius: 50%;">
                        <?php else: ?>
                            <?php echo strtoupper(substr($r['renter_name'], 0, 1)); ?>
                        <?php endif; ?>
                    </div>
                    <div class="overflow-hidden">
                        <div class="<?php echo $r['renter_id'] == $selected_renter_id ? 'fw-bold' : 'fw-semibold'; ?> text-truncate" style="color: #262626; font-size: 0.95rem;"><?php echo htmlspecialchars($r['renter_name']); ?></div>
                        <small class="text-muted" style="font-size: 0.8rem;">Guest</small>
                    </div>
                </a>
            <?php endforeach; if(empty($renters)) echo '<div class="p-4 text-center text-muted small">No active chats.</div>'; ?>
        </div>
    </div>

    <!-- Active Chat -->
    <div class="chat-area position-relative overflow-hidden">
        <?php if ($current_renter): ?>
            <div class="chat-header">
                <div class="d-flex align-items-center gap-3">
                    <div class="avatar-sm <?php echo $partner_show_online ? 'active-dot' : ''; ?> mb-0 overflow-hidden" style="width:44px; height:44px; font-size: 1rem; padding: 0;">
                        <?php if (!empty($current_renter['profile_picture'])): ?>
                            <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($current_renter['profile_picture']); ?>" class="w-100 h-100 object-fit-cover" style="border-radius: 50%;">
                        <?php else: ?>
                            <?php echo strtoupper(substr($current_renter['full_name'], 0, 1)); ?>
                        <?php endif; ?>
                    </div>
                    <div>
                        <h6 class="mb-0 fw-bold" style="color: #262626; font-size: 1.05rem;"><?php echo htmlspecialchars($current_renter['full_name']); ?></h6>
                        <?php if($partner_show_online): ?>
                            <small class="text-muted" style="font-size: 0.8rem;">Active now</small>
                        <?php else: ?>
                            <small class="text-muted" style="font-size: 0.8rem;"></small>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="text-muted fs-5 d-flex gap-4 align-items-center position-relative">
                    <i class="fas fa-phone" style="cursor: pointer;" onclick="initiateCall(<?php echo $current_renter['user_id']; ?>, '<?php echo addslashes($current_renter['full_name']); ?>')"></i>
                    <i class="fas fa-info-circle info-toggle-btn" style="cursor: pointer; transition: color 0.2s;" onclick="document.getElementById('infoSidePanelHost').style.transform='translateX(0)'" id="infoToggleBtnHost"></i>
                </div>

            </div>

            <div class="chat-messages" id="chatBox">
                <div class="text-center py-5 text-muted"><div class="spinner-border spinner-border-sm me-2"></div> Decrypting...</div>
            </div>

            <!-- AI Assistant Container -->
            <div id="aiAssistantContainer" class="d-none px-4 pt-3 pb-2 bg-light border-top border-light shadow-sm" style="background: linear-gradient(to right, #f8fafc, #f1f5f9);">
                <!-- Urgent Banner -->
                <div id="urgentBanner" class="alert alert-danger py-2 mb-2 small d-none fw-semibold border-danger border-opacity-25" style="background: #fef2f2; color: #991b1b;">
                    <i class="fas fa-exclamation-triangle me-2"></i><span id="urgentText"></span>
                </div>
                
                <!-- Quick Templates -->
                <div id="quickTemplatesContainer" class="overflow-auto pb-2 mb-1" style="scrollbar-width: none;">
                    <!-- Templates rendered here -->
                </div>
                
                <!-- AI Suggestions -->
                <div id="aiSuggestionsList" class="d-flex flex-column gap-2 mt-1">
                    <!-- Suggestions rendered here -->
                </div>
            </div>

            <div class="chat-input-area">
                <div id="profanityWarning" class="alert alert-danger py-2 small d-none"><i class="fas fa-exclamation-triangle me-2"></i> Inappropriate content detected.</div>
                <form id="sendMessageForm">
                    <input type="hidden" name="receiver_id" value="<?php echo $selected_renter_id; ?>">
                    
                    <div class="input-wrapper">
                        <label class="btn-icon-attach" for="attachmentInput" title="Attach Image or File">
                            <i class="far fa-image"></i>
                        </label>
                        <input type="file" name="attachment" id="attachmentInput" class="d-none">
                        
                        <textarea name="message" id="messageInput" class="msg-input" placeholder="Message..." rows="1"></textarea>
                        
                        <button type="submit" class="btn-icon-send" id="sendBtn">
                            Send
                        </button>
                    </div>
                    <div id="attachmentPreview" class="small mt-2 ms-3 d-none fw-semibold" style="color: #0095f6;"></div>
                </form>
            </div>

            <!-- Slide-over Info Panel Host -->
            <div id="infoSidePanelHost" class="position-absolute top-0 end-0 h-100 bg-white shadow-lg d-flex flex-column overflow-hidden" style="width: 340px; z-index: 1050; transform: translateX(100%); transition: transform 0.3s cubic-bezier(0.4, 0, 0.2, 1); border-left: 1px solid #e2e8f0;">
                <!-- Header -->
                <div class="p-4 border-bottom d-flex justify-content-between align-items-center bg-white shadow-sm flex-shrink-0" style="z-index: 20; position: relative;">
                    <h6 class="mb-0 fw-bold d-flex align-items-center" style="color: #1e293b; font-size: 1.1rem;"><i class="fas fa-info-circle text-primary me-2"></i> Chat Details</h6>
                    <button type="button" class="btn-close shadow-none" aria-label="Close" onclick="document.getElementById('infoSidePanelHost').style.transform='translateX(100%)'"></button>
                </div>
                
                <!-- Body -->
                <div class="p-4 flex-grow-1 overflow-auto bg-light d-flex flex-column gap-4" style="min-height: 0; position: relative; z-index: 10;">
                    <!-- Search -->
                    <div class="bg-white p-4 rounded-4 shadow-sm border border-light flex-shrink-0">
                        <h6 class="fw-bold mb-3 d-flex align-items-center" style="font-size: 0.9rem; color: #475569;"><i class="fas fa-search me-2 text-primary"></i> Search in chat</h6>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-light border-end-0 text-muted rounded-start-3 px-3"><i class="fas fa-search"></i></span>
                            <input type="text" id="chatSearch" class="form-control bg-light border-start-0 ps-0 rounded-end-3 py-2" placeholder="Search messages..." style="box-shadow: none;">
                        </div>
                        <div id="searchNav" class="d-none mt-3 d-flex align-items-center justify-content-between small text-muted bg-primary bg-opacity-10 px-3 py-2 rounded-3 border border-primary border-opacity-25">
                            <span id="searchCount" class="fw-bold text-primary">0 of 0</span>
                            <div class="d-flex gap-2">
                                <button type="button" id="searchPrev" class="btn btn-sm btn-light border bg-white shadow-sm text-primary py-0 px-2 fs-6 rounded-2 hover-bg-primary-light transition-colors"><i class="fas fa-chevron-up"></i></button>
                                <button type="button" id="searchNext" class="btn btn-sm btn-light border bg-white shadow-sm text-primary py-0 px-2 fs-6 rounded-2 hover-bg-primary-light transition-colors"><i class="fas fa-chevron-down"></i></button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Filters -->
                    <div class="bg-white p-4 rounded-4 shadow-sm border border-light flex-shrink-0">
                        <h6 class="fw-bold mb-3 d-flex align-items-center" style="font-size: 0.9rem; color: #475569;"><i class="fas fa-filter me-2 text-primary"></i> Filter messages</h6>
                        <div class="d-flex flex-column gap-2" id="filterGroup">
                            <button class="btn btn-outline-primary active filter-btn text-start w-100 rounded-3 py-2 fw-semibold shadow-sm border-0 bg-primary bg-opacity-10" data-filter="all"><i class="fas fa-comments me-3" style="width: 20px; text-align: center;"></i> Chat Thread</button>
                            <button class="btn btn-outline-secondary filter-btn text-start w-100 rounded-3 py-2 fw-semibold border border-light bg-light text-dark custom-hover-dark" data-filter="all_media"><i class="fas fa-th-large me-3" style="width: 20px; text-align: center; color: #a855f7;"></i> All Media</button>
                            <button class="btn btn-outline-secondary filter-btn text-start w-100 rounded-3 py-2 fw-semibold border border-light bg-light text-dark custom-hover-dark" data-filter="image"><i class="far fa-image me-3 text-primary" style="width: 20px; text-align: center;"></i> Images</button>
                            <button class="btn btn-outline-secondary filter-btn text-start w-100 rounded-3 py-2 fw-semibold border border-light bg-light text-dark custom-hover-dark" data-filter="file"><i class="far fa-file-alt me-3 text-warning" style="width: 20px; text-align: center;"></i> Documents</button>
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
                    <div class="bg-white p-4 rounded-4 shadow-sm border border-light mb-4 flex-shrink-0">
                        <h6 class="fw-bold mb-3 d-flex align-items-center" style="font-size: 0.9rem; color: #475569;"><i class="fas fa-cog me-2 text-primary"></i> Chat Settings</h6>
                        
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <div>
                                <div class="fw-semibold" style="font-size: 0.85rem; color: #1e293b;">Show online status</div>
                                <div class="text-muted" style="font-size: 0.75rem;">Let others see when you're active</div>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input chat-setting-toggle" type="checkbox" role="switch" data-setting="show_online_status" <?php echo $my_online ? 'checked' : ''; ?>>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center">
                            <div>
                                <div class="fw-semibold" style="font-size: 0.85rem; color: #1e293b;">Read receipts</div>
                                <div class="text-muted" style="font-size: 0.75rem;">Show when I read messages</div>
                            </div>
                            <div class="form-check form-switch">
                                <input class="form-check-input chat-setting-toggle" type="checkbox" role="switch" data-setting="read_receipts" <?php echo $my_read ? 'checked' : ''; ?>>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Guest Info -->
                    <div class="bg-white p-4 rounded-4 shadow-sm border border-light text-center position-relative overflow-hidden mt-auto flex-shrink-0">
                        <div style="position: absolute; top: 0; left: 0; width: 100%; height: 60px; background: linear-gradient(135deg, #38bdf8 0%, #0284c7 100%); opacity: 0.15;"></div>
                        <div class="avatar-sm mx-auto mb-3 position-relative overflow-hidden" style="width: 80px; height: 80px; font-size: 2.5rem; background: #fff; color: #0284c7; border: 4px solid #fff; box-shadow: 0 4px 15px -3px rgba(0,0,0,0.1); margin-top: 10px; padding: 0;">
                            <?php if (!empty($current_renter['profile_picture'])): ?>
                                <img src="../uploads/profile_pictures/<?php echo htmlspecialchars($current_renter['profile_picture']); ?>" class="w-100 h-100 object-fit-cover" style="border-radius: 50%;">
                            <?php else: ?>
                                <?php echo strtoupper(substr($current_renter['full_name'], 0, 1)); ?>
                            <?php endif; ?>
                        </div>
                        <h5 class="fw-bold mb-1" style="color: #1e293b;"><?php echo htmlspecialchars($current_renter['full_name']); ?></h5>
                        <p class="text-muted small mb-3 fw-medium">Guest (<?php var_dump($current_renter['profile_picture']); ?>)</p>
                    </div>
                </div>
            </div>
            
            <style>
                .custom-hover-dark:hover { background-color: #e2e8f0 !important; color: #0f172a !important; border-color: #cbd5e1 !important; }
            </style>
            </div>
        <?php else: ?>
            <div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted opacity-50">
                <i class="fas fa-comments fa-4x mb-3"></i>
                <h5>Select a guest to start chatting</h5>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Scripts (Maintaining original functionality) -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
    $(document).ready(function() {
        const renterId = <?php echo $selected_renter_id; ?>;
        const chatBox = $('#chatBox');
        let prohibitedWords = [];
        let allMessages = [];
        let curFilter = 'all';

        if (renterId > 0) {
            loadWords();
            loadMessages();
            loadQuickTemplates();
            setInterval(loadMessages, 5000);
        }

        function loadWords() { $.getJSON('../ajax/messages_api.php', {action:'fetch_prohibited_words'}, res => { if(res.success) prohibitedWords = res.words; }); }
        
        function fetchAIAssistant() {
            $.getJSON('../ajax/ai_chatbot_api.php', {action: 'analyze_chat', renter_id: renterId}, function(res) {
                if(res.success && res.has_suggestion) {
                    $('#aiAssistantContainer').removeClass('d-none');
                    
                    if(res.is_urgent) {
                        $('#urgentBanner').removeClass('d-none');
                        $('#urgentText').text('Priority Alert: ' + res.urgent_reason);
                    } else {
                        $('#urgentBanner').addClass('d-none');
                    }
                    
                    let sugHtml = '';
                    if(res.suggestions && res.suggestions.length > 0) {
                        res.suggestions.forEach(sug => {
                            sugHtml += `
                            <div class="d-flex align-items-center justify-content-between bg-white border border-primary border-opacity-25 rounded-3 p-2 shadow-sm mb-1" style="border-left: 3px solid #0095f6 !important;">
                                <div class="small text-dark text-truncate me-2" style="font-size: 0.85rem;"><i class="fas fa-magic text-primary me-2"></i>${escapeHtml(sug)}</div>
                                <button type="button" class="btn btn-sm btn-primary py-0 px-2 rounded-pill fs-7 flex-shrink-0 use-suggestion-btn" style="font-size: 0.75rem;" data-text="${escapeHtml(sug)}">Insert</button>
                            </div>`;
                        });
                    }
                    $('#aiSuggestionsList').html(sugHtml);
                } else {
                    $('#aiSuggestionsList').html('');
                    $('#urgentBanner').addClass('d-none');
                    if ($('#quickTemplatesContainer').is(':empty')) {
                        $('#aiAssistantContainer').addClass('d-none');
                    }
                }
            });
        }

        function loadQuickTemplates() {
            $.getJSON('../ajax/ai_chatbot_api.php', {action: 'get_quick_templates', renter_id: renterId}, function(res) {
                if(res.success && res.templates && res.templates.length > 0) {
                    $('#aiAssistantContainer').removeClass('d-none');
                    let tplHtml = '<div class="small text-muted fw-bold mb-1 w-100"><i class="fas fa-bolt me-1 text-warning"></i> Quick Replies</div><div class="d-flex gap-2">';
                    res.templates.forEach(t => {
                        tplHtml += `<button type="button" class="btn btn-sm btn-light border rounded-pill px-3 py-1 flex-shrink-0 use-template-btn" style="font-size: 0.8rem; white-space: nowrap;" data-text="${escapeHtml(t.message)}">${escapeHtml(t.title)}</button>`;
                    });
                    tplHtml += '</div>';
                    $('#quickTemplatesContainer').html(tplHtml);
                }
            });
        }

        $(document).on('click', '.use-suggestion-btn, .use-template-btn', function() {
            const text = $(this).data('text');
            const input = $('#messageInput');
            input.val(text);
            input.focus();
            input[0].style.height = 'auto';
            input[0].style.height = (input[0].scrollHeight < 120 ? input[0].scrollHeight : 120) + 'px';
            
            if($(this).hasClass('use-suggestion-btn')) {
                $(this).closest('div').slideUp(200, function() { $(this).remove(); });
            }
        });

        function loadMessages() {
            $.getJSON('../ajax/messages_api.php', {action:'fetch_messages', chat_with:renterId}, res => {
                if(res.success) {
                    let oldLen = allMessages.length;
                    allMessages = res.messages;
                    render();
                    
                    if (allMessages.length > 0) {
                        let lastMsg = allMessages[allMessages.length - 1];
                        if ((allMessages.length !== oldLen || oldLen === 0) && !lastMsg.is_mine) {
                            fetchAIAssistant();
                        }
                    }
                }
            });
        }

        let matchIndex = -1;
        let totalMatches = 0;
        let searchQuery = '';
        let rawDataCache = '';

        function escapeHtml(unsafe) {
            if(!unsafe) return '';
            return unsafe.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;").replace(/\n/g, "<br>");
        }

        function updateSearchNav() {
            let matches = $('.search-match');
            totalMatches = matches.length;
            if (totalMatches > 0) {
                $('#searchNav').removeClass('d-none').addClass('d-flex');
                if (matchIndex < 0) matchIndex = 0;
                if (matchIndex >= totalMatches) matchIndex = totalMatches - 1;

                $('#searchCount').text(`${matchIndex + 1} of ${totalMatches}`);

                $('.search-match').removeClass('ring-2 ring-primary bg-warning fw-bold shadow-sm').addClass('bg-warning bg-opacity-50');
                let current = $(matches[matchIndex]);
                current.removeClass('bg-warning bg-opacity-50').addClass('ring-2 ring-primary bg-warning fw-bold shadow-sm transition-all').css({border: '2px solid #0d6efd', borderRadius: '4px'});

                let scrollContainer = $('#chatBox');
                let scrollTo = current.offset().top - scrollContainer.offset().top + scrollContainer.scrollTop() - scrollContainer.height() / 2;
                scrollContainer.animate({ scrollTop: scrollTo }, 300);
            } else {
                $('#searchNav').removeClass('d-flex').addClass('d-none');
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

        $('#chatSearch').on('input', function () {
            searchQuery = $(this).val().trim();
            matchIndex = -1;
            render(true);
            if (searchQuery) updateSearchNav();
        });

        function render(force = false) {
            let filtered = allMessages;
            if(curFilter === 'image') filtered = allMessages.filter(m => m.file_path && m.file_type === 'image');
            if(curFilter === 'file') filtered = allMessages.filter(m => m.file_path && m.file_type === 'file');
            if(curFilter === 'all_media') filtered = allMessages.filter(m => m.file_path);

            let html = '';

            if (filtered.length === 0) {
                 let msgHTML = `
                    <div class="d-flex flex-column align-items-center justify-content-center h-100 text-muted opacity-50 py-5">
                       <i class="fas fa-search fa-3x mb-3 text-secondary"></i>
                       <p>${searchQuery || curFilter !== 'all' ? 'No items found.' : 'No messages here.'}</p>
                    </div>`;
                 if (chatBox.data('last-html') !== msgHTML || force) {
                     chatBox.html(msgHTML);
                     chatBox.data('last-html', msgHTML);
                     rawDataCache = '';
                 }
                 return;
            }

            if (curFilter === 'image' || curFilter === 'all_media') {
                 html += '<div class="row row-cols-3 row-cols-sm-4 row-cols-md-5 g-2 w-100 m-0 p-2">';
                 filtered.forEach(m => {
                     const proxyUrl = `../public/access_file.php?file=${encodeURIComponent(m.file_path.replace('uploads/', ''))}`;
                     if (m.file_type === 'image') {
                         html += `
                         <div class="col">
                            <div class="ratio ratio-1x1 bg-light rounded-3 overflow-hidden shadow-sm border" style="cursor: pointer" onclick="openFullscreenImage('${proxyUrl}')" title="${m.sent_at}">
                               <img src="${proxyUrl}" class="w-100 h-100" style="object-fit: cover" onmouseover="this.style.opacity='0.9'" onmouseout="this.style.opacity='1'">
                            </div>
                         </div>`;
                     } else {
                         html += `
                         <div class="col">
                            <a href="${proxyUrl}" download="${escapeHtml(m.original_file_name)}" class="ratio ratio-1x1 rounded-3 border shadow-sm text-decoration-none d-flex flex-column align-items-center justify-content-center" style="background:#f0f9ff; border-color:#bae6fd;" onmouseover="this.style.background='#e0f2fe'" onmouseout="this.style.background='#f0f9ff'" title="${m.sent_at}">
                               <div class="d-flex flex-column align-items-center justify-content-center h-100 text-center p-2 w-100">
                                   <i class="fas fa-file-alt fs-2 text-primary mb-2"></i>
                                   <span class="small fw-semibold text-dark text-truncate w-100 px-1" style="font-size: 0.75rem;">${escapeHtml(m.original_file_name)}</span>
                               </div>
                            </a>
                         </div>`;
                     }
                 });
                 html += '</div>';
            }
            else if (curFilter === 'file') {
                 html += '<div class="d-flex flex-column gap-2 w-100 p-2">';
                 filtered.forEach(m => {
                     const proxyUrl = `../public/access_file.php?file=${encodeURIComponent(m.file_path.replace('uploads/', ''))}`;
                     let metadata = escapeHtml(m.original_file_name);
                     html += `
                        <a href="${proxyUrl}" download="${metadata}" class="d-flex align-items-center gap-3 p-3 bg-white border rounded-4 text-decoration-none shadow-sm transition-colors" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#fff'">
                            <div class="text-primary rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width: 48px; height: 48px; background:#f0f9ff;"><i class="fas fa-file-alt fs-5"></i></div>
                            <div class="flex-grow-1 overflow-hidden"><h6 class="mb-0 fw-bold text-dark text-truncate fs-6">${metadata}</h6><small class="text-muted d-block mt-1" style="font-size: 0.7rem;">${m.sent_at}</small></div>
                            <i class="fas fa-download text-muted fs-5"></i>
                        </a>
                     `;
                 });
                 html += '</div>';
            }
            else {
                filtered.forEach(m => {
                    const mine = m.is_mine;
                    let attachmentHtml = '';
                    
                    let textContent = escapeHtml(m.message || '');
                    if (searchQuery && textContent.toLowerCase().includes(searchQuery.toLowerCase())) {
                        const regex = new RegExp(`(${searchQuery})`, "gi");
                        textContent = textContent.replace(regex, "<mark class='search-match bg-warning rounded px-1 fw-semibold' style='color:#000;'>$1</mark>");
                    }

                    if (m.file_path) {
                        const proxyUrl = `../public/access_file.php?file=${encodeURIComponent(m.file_path.replace('uploads/', ''))}`;
                        if (m.file_type === 'image') {
                            attachmentHtml = `<div class="mt-2"><img src="${proxyUrl}" class="rounded shadow-sm" style="max-height:150px; cursor:pointer;" onclick="openFullscreenImage('${proxyUrl}')" title="Click to enlarge"></div>`;
                        } else {
                            attachmentHtml = `<div class="mt-2 text-truncate"><a href="${proxyUrl}" target="_blank" class="${mine ? 'text-white' : 'text-primary'} small text-decoration-none fw-semibold"><i class="fas fa-file-alt me-1"></i> ${escapeHtml(m.original_file_name) || 'Attachment'}</a></div>`;
                        }
                    }
                    
                    html += `
                        <div class="msg-group ${mine ? 'msg-mine' : 'msg-other'}">
                            <div class="bubble ${mine ? 'bubble-mine' : 'bubble-other'} shadow-sm">
                                ${m.is_deleted ? '<i>Deleted</i>' : textContent}
                                ${attachmentHtml}
                            </div>
                            <small class="text-muted mt-1 ${mine ? 'text-end' : ''}" style="font-size:0.7rem;">${m.sent_at}</small>
                        </div>
                    `;
                });
            }

            const atBottom = chatBox.prop("scrollHeight") - chatBox.scrollTop() <= chatBox.outerHeight() + 50;
            
            let newlyGeneratedCache = JSON.stringify(allMessages) + curFilter + searchQuery;

            if (rawDataCache !== newlyGeneratedCache || force) {
                chatBox.html(html);
                rawDataCache = newlyGeneratedCache;
                
                if (searchQuery && curFilter === 'all') {
                    setTimeout(updateSearchNav, 50);
                } else if (atBottom && html) {
                    chatBox.scrollTop(chatBox.prop("scrollHeight"));
                }
            }
        }

        $('.filter-btn').on('click', function() {
            $('.filter-btn').removeClass('active').css({'color': '#64748b', 'background-color': 'transparent'});
            $(this).addClass('active').css({'color': '#0095f6', 'background-color': '#f0f9ff'});
            curFilter = $(this).data('filter');
            render();
        });

        $('#sendMessageForm').on('submit', function(e) {
            e.preventDefault();
            const btn = $('#sendBtn');
            if(btn.prop('disabled')) return;
            btn.prop('disabled', true);
            
            const fd = new FormData(this);
            fd.append('action', 'send_message');
            $.ajax({
                url: '../ajax/messages_api.php', type: 'POST', data: fd, contentType: false, processData: false,
                success: function() { 
                    $('#messageInput').val('').css('height', 'auto'); 
                    $('#attachmentInput').val('');
                    $('#attachmentPreview').addClass('d-none');
                    loadMessages(); 
                },
                complete: function() { btn.prop('disabled', false); }
            });
        });

        $('#messageInput').on('input', function() {
            this.style.height = 'auto';
            this.style.height = (this.scrollHeight < 120 ? this.scrollHeight : 120) + 'px';
        });

        $('#attachmentInput').on('change', function() {
            if(this.files[0]) $('#attachmentPreview').text(`📎 ${this.files[0].name}`).removeClass('d-none');
            else $('#attachmentPreview').addClass('d-none');
        });

        // Close info panel when clicking outside
        $(document).on('click', function(e) {
            if (!$(e.target).closest('#infoToggleBtnHost, #infoSidePanelHost').length) {
                $('#infoSidePanelHost').css('transform', 'translateX(100%)');
            }
        });
        
        window.openFullscreenImage = function(src) {
            $('#fullscreenImg').attr('src', src);
            $('#imageModal').removeClass('d-none');
        };
        
        window.closeFullscreenImage = function() {
            $('#imageModal').addClass('d-none');
        };
        
        // Chat Settings Switch
        $('.chat-setting-toggle').on('change', function() {
            const sn = $(this).data('setting');
            const sv = $(this).is(':checked') ? 1 : 0;
            const payload = {}; payload[sn] = sv;
            $.post('../ajax/update_chat_settings.php', payload);
        });
    });
</script>

<!-- Image Lightbox Modal -->
<div id="imageModal" class="d-none" style="position:fixed; top:0; left:0; width:100vw; height:100vh; background:rgba(0,0,0,0.95); z-index:100000; display:flex; align-items:center; justify-content:center; backdrop-filter:blur(4px);" onclick="closeFullscreenImage()">
    <button type="button" onclick="closeFullscreenImage()" style="position:absolute; top:20px; right:30px; background:transparent; border:none; color:#fff; font-size:3rem; font-weight:300; cursor:pointer; text-shadow:0 2px 4px rgba(0,0,0,0.5);">&times;</button>
    <img id="fullscreenImg" src="" style="max-width:90vw; max-height:90vh; border-radius:8px; box-shadow:0 10px 30px rgba(0,0,0,0.5);" onclick="event.stopPropagation()">
</div>

<?php include '../includes/call_ui.php'; ?>
<?php include '../templates/host_layout_footer.php'; ?>
