<!-- Voice Call Modal Overlay -->
<style>
    #voiceCallModal {
        position: fixed;
        top: 0; left: 0; right: 0; bottom: 0;
        background: rgba(0, 0, 0, 0.85);
        backdrop-filter: blur(10px);
        z-index: 10000;
        display: none;
        align-items: center;
        justify-content: center;
        font-family: 'Inter', sans-serif;
    }
    .call-card {
        background: #fff;
        border-radius: 24px;
        width: 320px;
        padding: 40px 20px;
        text-align: center;
        box-shadow: 0 20px 40px rgba(0,0,0,0.2);
    }
    .call-avatar {
        width: 100px;
        height: 100px;
        border-radius: 50%;
        background: linear-gradient(135deg, #0095f6 0%, #3b82f6 100%);
        color: #fff;
        font-size: 2.5rem;
        font-weight: bold;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 20px auto;
        box-shadow: 0 10px 20px rgba(0, 149, 246, 0.3);
        animation: pulse 2s infinite;
    }
    .call-avatar.active-call { animation: none; }
    
    @keyframes pulse {
        0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(0, 149, 246, 0.7); }
        70% { transform: scale(1); box-shadow: 0 0 0 15px rgba(0, 149, 246, 0); }
        100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(0, 149, 246, 0); }
    }
    
    .call-name { font-size: 1.5rem; font-weight: 700; color: #262626; margin-bottom: 5px; }
    .call-status { font-size: 0.95rem; color: #737373; margin-bottom: 30px; font-weight: 500; }
    .call-timer { font-size: 1.2rem; color: #0095f6; font-weight: 600; margin-bottom: 30px; display: none; }
    
    .call-actions {
        display: flex;
        justify-content: center;
        gap: 20px;
    }
    .btn-call {
        width: 60px; height: 60px; border-radius: 50%; border: none;
        display: flex; align-items: center; justify-content: center;
        font-size: 1.5rem; color: #fff; cursor: pointer; transition: transform 0.2s;
    }
    .btn-call:hover { transform: scale(1.1); }
    .btn-accept { background: #22c55e; box-shadow: 0 10px 20px rgba(34, 197, 94, 0.3); }
    .btn-decline, .btn-end { background: #ef4444; box-shadow: 0 10px 20px rgba(239, 68, 68, 0.3); }
</style>

<div id="voiceCallModal">
    <div class="call-card">
        <div class="call-avatar" id="callAvatar">C</div>
        <div class="call-name" id="callName">Caller Name</div>
        <div class="call-status" id="callStatusText">Ringing...</div>
        <div class="call-timer" id="callTimer">00:00</div>
        
        <div class="call-actions">
            <!-- Outgoing / Active -->
            <button class="btn-call btn-end" id="btnEndCall" style="display:none;" onclick="endVoiceCall()"><i class="fas fa-phone-slash"></i></button>
            
            <!-- Incoming -->
            <button class="btn-call btn-accept" id="btnAcceptCall" style="display:none;" onclick="acceptVoiceCall()"><i class="fas fa-phone"></i></button>
            <button class="btn-call btn-decline" id="btnDeclineCall" style="display:none;" onclick="declineVoiceCall()"><i class="fas fa-phone-slash"></i></button>
        </div>
    </div>
</div>

<script>
    let activeCallId = null;
    let callRole = ''; // 'caller' or 'receiver'
    let callPollInterval = null;
    let callTimerInterval = null;
    let secondsElapsed = 0;
    
    // Ensure SITE_URL is defined from global scope or hardcoded relative path
    const API_URL = '../ajax/call_api.php';
    
    function formatTime(sec) {
        let min = Math.floor(sec / 60);
        let s = sec % 60;
        return (min < 10 ? '0' : '') + min + ':' + (s < 10 ? '0' : '') + s;
    }
    
    function startTimer() {
        if(callTimerInterval) clearInterval(callTimerInterval);
        secondsElapsed = 0;
        document.getElementById('callTimer').innerText = '00:00';
        document.getElementById('callTimer').style.display = 'block';
        document.getElementById('callStatusText').style.display = 'none';
        document.getElementById('callAvatar').classList.add('active-call');
        
        callTimerInterval = setInterval(() => {
            secondsElapsed++;
            document.getElementById('callTimer').innerText = formatTime(secondsElapsed);
        }, 1000);
    }
    
    function stopTimer() {
        if(callTimerInterval) clearInterval(callTimerInterval);
        document.getElementById('callTimer').style.display = 'none';
        document.getElementById('callStatusText').style.display = 'block';
        document.getElementById('callAvatar').classList.remove('active-call');
    }
    
    function showCallModal(name, statusText, isIncoming) {
        document.getElementById('callName').innerText = name;
        document.getElementById('callAvatar').innerText = name.charAt(0).toUpperCase();
        document.getElementById('callStatusText').innerText = statusText;
        document.getElementById('voiceCallModal').style.display = 'flex';
        
        if (isIncoming) {
            document.getElementById('btnAcceptCall').style.display = 'flex';
            document.getElementById('btnDeclineCall').style.display = 'flex';
            document.getElementById('btnEndCall').style.display = 'none';
        } else {
            document.getElementById('btnAcceptCall').style.display = 'none';
            document.getElementById('btnDeclineCall').style.display = 'none';
            document.getElementById('btnEndCall').style.display = 'flex';
        }
    }
    
    function hideCallModal() {
        document.getElementById('voiceCallModal').style.display = 'none';
        stopTimer();
        if(callPollInterval) clearInterval(callPollInterval);
        activeCallId = null;
    }

    // Initiate Call (triggered from clicking phone icon)
    window.initiateCall = function(receiverId, receiverName) {
        $.post(API_URL, { action: 'initiate', receiver_id: receiverId }, function(res) {
            if (res.success) {
                activeCallId = res.call_id;
                callRole = 'caller';
                showCallModal(receiverName, 'Calling...', false);
                startCallPolling();
            } else {
                alert(res.message || "Failed to initiate call.");
            }
        }, 'json').fail(function(xhr) {
            console.error("AJAX Error:", xhr.responseText);
            alert("Could not connect to call server.");
        });
    }
    
    window.acceptVoiceCall = function() {
        if (!activeCallId) return;
        $.post(API_URL, { action: 'accept', call_id: activeCallId }, function(res) {
            if (res.success) {
                document.getElementById('btnAcceptCall').style.display = 'none';
                document.getElementById('btnDeclineCall').style.display = 'none';
                document.getElementById('btnEndCall').style.display = 'flex';
                startTimer();
            }
        }, 'json');
    }
    
    window.declineVoiceCall = function() {
        if (!activeCallId) return;
        $.post(API_URL, { action: 'decline', call_id: activeCallId }, function() {
            hideCallModal();
        }, 'json');
    }
    
    window.endVoiceCall = function() {
        if (!activeCallId) return;
        $.post(API_URL, { action: 'end', call_id: activeCallId }, function() {
            document.getElementById('callStatusText').innerText = 'Call Ended';
            document.getElementById('callStatusText').style.display = 'block';
            stopTimer();
            setTimeout(hideCallModal, 1500);
        }, 'json');
    }
    
    function startCallPolling() {
        if(callPollInterval) clearInterval(callPollInterval);
        callPollInterval = setInterval(() => {
            if(!activeCallId) return;
            $.getJSON(API_URL, { action: 'status', call_id: activeCallId }, function(res) {
                if (res.success) {
                    const st = res.status;
                    if (st === 'answered' && callRole === 'caller' && !callTimerInterval) {
                        startTimer();
                    } else if (st === 'declined' || st === 'missed' || st === 'ended' || st === 'cancelled') {
                        document.getElementById('callStatusText').innerText = st === 'ended' ? 'Call Ended' : (st === 'missed' ? 'No Answer' : 'Call Declined');
                        document.getElementById('callStatusText').style.display = 'block';
                        stopTimer();
                        setTimeout(hideCallModal, 2000);
                    }
                }
            });
        }, 1000);
    }
    
    // Background polling for incoming calls
    setInterval(() => {
        if (activeCallId) return; // Don't check if already in a call
        $.getJSON(API_URL, { action: 'check_incoming' }, function(res) {
            if (res.success && res.has_call) {
                activeCallId = res.call.call_id;
                callRole = 'receiver';
                showCallModal(res.call.caller_name, 'Incoming Voice Call', true);
                startCallPolling();
            }
        });
    }, 1500);
</script>
