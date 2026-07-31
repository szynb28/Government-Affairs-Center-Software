<?php
$user = current_user();
$username = $user ? $user['username'] : '';
$userId = $user ? (int)$user['id'] : 0;
$avatarChar = '';
if ($username !== '') {
    if (function_exists('mb_substr')) {
        $avatarChar = mb_substr($username, 0, 1, 'UTF-8');
    } else {
        $avatarChar = substr($username, 0, 1);
    }
}
$inviteRoomCode = isset($_GET['invite_room_code']) ? trim((string)$_GET['invite_room_code']) : '';
$inviteId = isset($_GET['inv_id']) ? (int)$_GET['inv_id'] : 0;
$allUsers = [];
try {
    $stmtUsers = $pdo->prepare('SELECT `id`,`username`,`is_admin` FROM `' . $DB_PREFIX . 'users` ORDER BY `username` ASC');
    $stmtUsers->execute();
    $allUsers = $stmtUsers->fetchAll();
} catch (Exception $e) {
}
?>
<div class="section-title">合作房间</div>
<div id="coop-start-panel" class="profile-form">
    <div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start;">
        <div style="flex:1;min-width:220px;">
            <div style="font-size:14px;color:#111827;margin-bottom:10px;">请选择合作方式</div>
            <div style="display:flex;flex-wrap:wrap;gap:10px;">
                <button type="button" id="coop-create-btn" class="btn" style="background:linear-gradient(135deg,#22c55e,#16a34a);">
                    <i class="fa fa-video-camera" aria-hidden="true" style="margin-right:6px;"></i>新建合作房间
                </button>
                <div style="display:flex;align-items:center;gap:8px;">
                    <input type="text" id="coop-join-code" class="input-inline" placeholder="输入房间号加入" style="width:150px;">
                    <button type="button" id="coop-join-btn" class="btn" style="background:#0ea5e9;">
                        <i class="fa fa-sign-in" aria-hidden="true" style="margin-right:6px;"></i>加入
                    </button>
                </div>
            </div>
            <div id="coop-start-msg" class="log-meta" style="margin-top:10px;color:#6b7280;"></div>
        </div>
        <div style="flex:1;min-width:220px;font-size:12px;color:#6b7280;line-height:1.6;">
            <div>新建房间后，您可以邀请同事通过房间号加入，进行在线视频和文字沟通协作。</div>
            <div style="margin-top:4px;">系统同一时间仅允许一个合作房间运行，其余用户会自动进入排队等待。</div>
        </div>
    </div>
</div>
<div id="coop-queue-panel" class="profile-form" style="display:none;min-height:220px;align-items:center;justify-content:center;">
    <div style="display:flex;align-items:center;justify-content:center;gap:22px;flex-wrap:wrap;width:100%;">
        <div class="coop-queue-left" style="flex:0 0 auto;display:flex;align-items:center;justify-content:center;">
            <div class="coop-queue-spinner"></div>
        </div>
        <div class="coop-queue-right" style="flex:1;min-width:220px;">
            <div class="home-card-title">排队等待开启合作房间</div>
            <div class="log-meta" id="coop-queue-text" style="margin-top:4px;"></div>
            <div class="log-meta" id="coop-queue-using" style="margin-top:4px;"></div>
            <div style="margin-top:10px;display:flex;gap:8px;">
                <button type="button" id="coop-queue-cancel-btn" class="btn" style="background:#e5e7eb;color:#111827;">
                    取消排队
                </button>
            </div>
        </div>
    </div>
</div>
<div id="coop-room-panel" class="profile-form" style="display:none;padding:0;">
    <div style="display:flex;flex-direction:column;height:540px;max-height:68vh;">
        <div style="padding:10px 14px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;">
            <div style="font-size:14px;color:#111827;font-weight:500;">
                合作房间
                <span id="coop-room-code-text" style="margin-left:8px;font-size:13px;color:#4b5563;"></span>
                <span id="coop-room-count-text" style="margin-left:8px;font-size:12px;color:#6b7280;"></span>
                <span id="coop-room-time-text" style="margin-left:8px;font-size:12px;color:#6b7280;"></span>
            </div>
            <div style="font-size:12px;color:#6b7280;">
                当前用户：<?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>
            </div>
        </div>
        <div id="coop-main-area" style="flex:1;display:flex;min-height:0;">
            <div id="coop-left-panel" style="width:260px;border-right:1px solid #e5e7eb;display:flex;flex-direction:column;">
                <div style="padding:8px 10px;border-bottom:1px solid #f3f4f6;font-size:13px;color:#111827;font-weight:500;">
                    聊天
                </div>
                <div id="coop-chat-list" style="flex:1;padding:8px 10px;overflow:auto;font-size:12px;color:#111827;background:#f9fafb;"></div>
                <div style="padding:8px;border-top:1px solid #e5e7eb;">
                    <textarea id="coop-chat-input" style="width:100%;min-height:60px;max-height:120px;font-size:12px;"></textarea>
                    <div style="margin-top:6px;display:flex;justify-content:flex-end;">
                        <button type="button" id="coop-chat-send-btn" class="btn" style="padding:4px 12px;font-size:12px;">
                            发送
                        </button>
                    </div>
                </div>
            </div>
            <div style="flex:1;display:flex;flex-direction:column;min-width:0;">
                <div style="flex:1;display:flex;align-items:center;justify-content:center;background:#f3f4f6;position:relative;">
                    <div style="display:flex;align-items:flex-end;justify-content:center;gap:10px;flex-wrap:wrap;max-width:100%;">
                        <div id="coop-video-box" style="width:320px;max-width:90%;background:#ffffff;border-radius:16px;border:1px solid #e5e7eb;box-shadow:0 18px 40px rgba(15,23,42,.12);overflow:hidden;position:relative;">
                            <div style="height:200px;background:radial-gradient(circle at top,#bfdbfe,#e0f2fe);display:flex;align-items:center;justify-content:center;position:relative;">
                                <div id="coop-avatar-circle" style="width:72px;height:72px;border-radius:999px;background:#2563eb;display:flex;align-items:center;justify-content:center;color:#f9fafb;font-size:30px;font-weight:600;">
                                    <?php echo htmlspecialchars($avatarChar, ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                                <video id="coop-local-video" autoplay playsinline muted style="position:absolute;left:0;top:0;width:100%;height:100%;object-fit:cover;display:none;"></video>
                            </div>
                            <div style="padding:8px 10px;font-size:12px;color:#111827;display:flex;justify-content:space-between;align-items:center;">
                                <div id="coop-video-username">
                                    <?php echo htmlspecialchars($username, ENT_QUOTES, 'UTF-8'); ?>
                                </div>
                                <div id="coop-video-status" style="color:#6b7280;">摄像头已关闭</div>
                            </div>
                        </div>
                        <div id="coop-remote-container"></div>
                    </div>
                </div>
                <div id="coop-bottom-controls" style="height:54px;border-top:1px solid #e5e7eb;display:flex;align-items:center;justify-content:flex-end;padding:0 14px;gap:10px;background:#ffffff;">
                    <button type="button" id="coop-camera-btn" class="btn" style="padding:6px 10px;font-size:12px;background:#111827;">
                        <i class="fa fa-video-camera" aria-hidden="true" style="margin-right:4px;"></i>摄像头
                    </button>
                    <button type="button" id="coop-camera-settings-btn" class="btn desktop-only" style="padding:6px 10px;font-size:12px;background:#e5e7eb;color:#111827;">
                        <i class="fa fa-cog" aria-hidden="true" style="margin-right:4px;"></i>摄像头设置
                    </button>
                    <button type="button" id="coop-mic-btn" class="btn" style="padding:6px 10px;font-size:12px;background:#111827;">
                        <i class="fa fa-microphone" aria-hidden="true" style="margin-right:4px;"></i>麦克风
                    </button>
                    <button type="button" id="coop-mic-settings-btn" class="btn desktop-only" style="padding:6px 10px;font-size:12px;background:#e5e7eb;color:#111827;">
                        <i class="fa fa-sliders" aria-hidden="true" style="margin-right:4px;"></i>麦克风设置
                    </button>
                    <button type="button" id="coop-speaker-settings-btn" class="btn desktop-only" style="padding:6px 10px;font-size:12px;background:#e5e7eb;color:#111827;">
                        <i class="fa fa-volume-up" aria-hidden="true" style="margin-right:4px;"></i>扬声器设置
                    </button>
                    <button type="button" id="coop-open-chat-mobile" class="btn mobile-only" style="padding:6px 10px;font-size:12px;background:#4b5563;display:none;">
                        <i class="fa fa-comments" aria-hidden="true" style="margin-right:4px;"></i>聊天
                    </button>
                    <button type="button" id="coop-open-members-mobile" class="btn mobile-only" style="padding:6px 10px;font-size:12px;background:#4b5563;display:none;">
                        <i class="fa fa-users" aria-hidden="true" style="margin-right:4px;"></i>成员
                    </button>
                    <button type="button" id="coop-invite-btn" class="btn" style="padding:6px 10px;font-size:12px;background:#2563eb;">
                        <i class="fa fa-user-plus" aria-hidden="true" style="margin-right:4px;"></i>邀请好友
                    </button>
                    <button type="button" id="coop-end-btn" class="btn" style="padding:6px 14px;font-size:12px;background:#dc2626;">
                        <i class="fa fa-phone" aria-hidden="true" style="transform:rotate(135deg);margin-right:4px;"></i>结束
                    </button>
                </div>
            </div>
            <div id="coop-right-panel" style="width:180px;border-left:1px solid #e5e7eb;display:flex;flex-direction:column;">
                <div style="padding:8px 10px;border-bottom:1px solid #f3f4f6;font-size:13px;color:#111827;font-weight:500;">
                    在线成员
                </div>
                <div id="coop-user-list" style="flex:1;padding:8px 10px;overflow:auto;font-size:12px;color:#111827;background:#f9fafb;"></div>
                <div id="coop-latency-text" style="padding:8px 10px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280;">网络延迟: -- ms</div>
            </div>
        </div>
    </div>
</div>
<div id="coop-invite-mask" style="display:none;position:fixed;z-index:90;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);align-items:center;justify-content:center;">
    <div class="profile-form" style="width:360px;max-width:94%;max-height:80vh;overflow:auto;">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:8px;">
            <div style="font-size:14px;color:#111827;">邀请好友加入房间</div>
            <button type="button" id="coop-invite-close" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;box-shadow:none;">关闭</button>
        </div>
        <div style="font-size:12px;color:#6b7280;margin-bottom:6px;">点击姓名添加或取消选择</div>
        <div id="coop-invite-list">
            <?php
            if ($allUsers) {
                foreach ($allUsers as $u) {
                    if ((int)$u['is_admin'] === 1) {
                        continue;
                    }
                    if ($u['username'] === $username) {
                        continue;
                    }
                    ?>
                    <button type="button" class="coop-invite-item" data-user-id="<?php echo (int)$u['id']; ?>" data-username="<?php echo htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8'); ?>" style="display:block;width:100%;text-align:left;border:none;background:#f3f4f6;margin-bottom:4px;padding:6px 8px;border-radius:8px;font-size:13px;cursor:pointer;">
                        <?php echo htmlspecialchars($u['username'], ENT_QUOTES, 'UTF-8'); ?>
                    </button>
                    <?php
                }
            } else {
                ?>
                <div style="font-size:12px;color:#9ca3af;">当前暂无可选用户</div>
                <?php
            }
            ?>
        </div>
        <div style="margin-top:8px;font-size:12px;color:#6b7280;">
            已选择：<span id="coop-invite-selected-text"></span>
        </div>
        <div style="margin-top:10px;text-align:right;">
            <button type="button" id="coop-invite-confirm" class="btn" style="padding:4px 12px;font-size:12px;">发送邀请</button>
        </div>
    </div>
</div>
<div id="coop-chat-mobile" style="display:none;position:fixed;z-index:96;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);align-items:flex-end;justify-content:center;">
    <div class="profile-form" style="width:100%;max-width:680px;border-radius:16px 16px 0 0;">
        <div style="padding:8px 10px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;">
            <div style="font-size:13px;color:#111827;">聊天</div>
            <button type="button" id="coop-chat-mobile-close" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;box-shadow:none;">关闭</button>
        </div>
        <div id="coop-chat-mobile-list" style="height:40vh;overflow:auto;padding:8px 10px;background:#f9fafb;"></div>
        <div style="padding:8px;border-top:1px solid #e5e7eb;">
            <textarea id="coop-chat-mobile-input" style="width:100%;min-height:60px;max-height:120px;font-size:12px;"></textarea>
            <div style="margin-top:6px;display:flex;justify-content:flex-end;">
                <button type="button" id="coop-chat-mobile-send" class="btn" style="padding:6px 12px;font-size:12px;">发送</button>
            </div>
        </div>
    </div>
</div>
<div id="coop-members-mobile" style="display:none;position:fixed;z-index:96;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);align-items:flex-end;justify-content:center;">
    <div class="profile-form" style="width:100%;max-width:680px;border-radius:16px 16px 0 0;">
        <div style="padding:8px 10px;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between;">
            <div style="font-size:13px;color:#111827;">在线成员</div>
            <button type="button" id="coop-members-mobile-close" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;box-shadow:none;">关闭</button>
        </div>
        <div id="coop-members-mobile-body" style="max-height:50vh;overflow:auto;padding:8px 10px;background:#f9fafb;"></div>
    </div>
</div>
<div id="coop-modal-mask" style="display:none;position:fixed;z-index:95;left:0;top:0;right:0;bottom:0;background:rgba(15,23,42,.35);align-items:center;justify-content:center;">
    <div class="profile-form" style="width:auto;max-width:92%;min-width:280px;">
        <div id="coop-modal-text" style="font-size:13px;color:#111827;"></div>
        <div id="coop-modal-actions" style="margin-top:10px;display:flex;gap:8px;justify-content:flex-end;">
            <button type="button" id="coop-modal-cancel" class="btn" style="padding:4px 10px;font-size:12px;background:#e5e7eb;color:#111827;display:none;">取消</button>
            <button type="button" id="coop-modal-ok" class="btn" style="padding:4px 12px;font-size:12px;">确定</button>
        </div>
    </div>
</div>
<style>
    #coop-chat-list .item{margin-bottom:6px;padding-bottom:6px;border-bottom:1px solid #e5e7eb}
    #coop-chat-list .meta{font-size:11px;color:#6b7280;margin-bottom:2px}
    #coop-chat-list .content{white-space:pre-wrap;word-break:break-all}
    #coop-user-list .user-row{display:flex;align-items:center;margin-bottom:6px}
    #coop-user-list .avatar{width:26px;height:26px;border-radius:999px;background:#2563eb;color:#f9fafb;display:flex;align-items:center;justify-content:center;font-size:13px;margin-right:6px}
    #coop-user-list .name{font-size:12px;color:#111827}
    #coop-user-list .role{font-size:11px;color:#6b7280;margin-left:4px}
    #coop-remote-container{display:flex;flex-wrap:wrap;gap:10px;justify-content:flex-start;align-items:flex-end}
    .coop-remote-video{width:320px;max-width:90%;border-radius:16px;overflow:hidden;background:#ffffff;border:1px solid #e5e7eb;box-shadow:0 18px 40px rgba(15,23,42,.12);display:flex;flex-direction:column;align-items:stretch;justify-content:flex-start;box-sizing:border-box}
    .coop-remote-video video{width:100%;height:200px;object-fit:cover}
    .coop-remote-avatar{width:100%;height:200px;display:flex;align-items:center;justify-content:center;background:radial-gradient(circle at top,#bfdbfe,#e0f2fe)}
    .coop-remote-avatar-circle{width:72px;height:72px;border-radius:999px;background:#2563eb;color:#f9fafb;display:flex;align-items:center;justify-content:center;font-size:30px;font-weight:600}
    .coop-remote-name{margin-top:2px;font-size:11px;color:#e5e7eb;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;width:100%;text-align:center}
    #coop-queue-panel .coop-queue-spinner{width:72px;height:72px;border-radius:999px;border:4px solid #bfdbfe;border-top-color:#2563eb;animation:coopQueueSpin 1s linear infinite}
    @keyframes coopQueueSpin{
        0%{transform:rotate(0deg)}
        100%{transform:rotate(360deg)}
    }
    .mobile-only{display:none}
    @media (max-width:640px){
        #coop-main-area{flex-direction:column}
        #coop-main-area>div{width:100%!important;border:none!important}
        #coop-video-box{width:100%}
        .coop-remote-video{width:100%}
        .profile-form{padding:8px}
        #coop-left-panel,#coop-right-panel{display:none}
        #coop-bottom-controls{position:sticky;bottom:0;padding-bottom:calc(env(safe-area-inset-bottom,0px));}
        .mobile-only{display:inline-flex!important}
        .desktop-only{display:none!important}
        #coop-local-video{height:42vh!important}
        .coop-remote-video video{height:42vh}
        .btn{padding:10px 12px;font-size:13px}
    }
</style>
<script>
(function(){
    var state = {
        roomId: null,
        roomCode: '',
        lastMessageId: 0,
        queueId: 0,
        pingTimer: null,
        msgTimer: null,
        queueTimer: null,
        keepTimer: null,
        roomStartAt: null,
        roomTimeTimer: null,
        localStream: null,
        cameraOn: false,
        micOn: false,
        userId: <?php echo (int)$userId; ?>,
        peers: {},
        peerConnections: {},
        remoteStreams: {},
        webrtcError: false
    };
    var startPanel = document.getElementById('coop-start-panel');
    var roomPanel = document.getElementById('coop-room-panel');
    var queuePanel = document.getElementById('coop-queue-panel');
    var startMsg = document.getElementById('coop-start-msg');
    var roomCodeText = document.getElementById('coop-room-code-text');
    var roomCountText = document.getElementById('coop-room-count-text');
    var roomTimeText = document.getElementById('coop-room-time-text');
    var chatList = document.getElementById('coop-chat-list');
    var chatInput = document.getElementById('coop-chat-input');
    var chatSendBtn = document.getElementById('coop-chat-send-btn');
    var userListEl = document.getElementById('coop-user-list');
    var latencyText = document.getElementById('coop-latency-text');
    var videoEl = document.getElementById('coop-local-video');
    var videoStatus = document.getElementById('coop-video-status');
    var avatarCircle = document.getElementById('coop-avatar-circle');
    var queueText = document.getElementById('coop-queue-text');
    var queueUsing = document.getElementById('coop-queue-using');
    var remoteContainer = document.getElementById('coop-remote-container');
    var inviteMask = document.getElementById('coop-invite-mask');
    var inviteList = document.getElementById('coop-invite-list');
    var inviteSelectedText = document.getElementById('coop-invite-selected-text');
    var inviteSelected = {};
    var initialInviteCode = <?php echo json_encode($inviteRoomCode); ?>;
    var initialInviteId = <?php echo (int)$inviteId; ?>;
    var chatMobileMask = document.getElementById('coop-chat-mobile');
    var chatMobileList = document.getElementById('coop-chat-mobile-list');
    var chatMobileInput = document.getElementById('coop-chat-mobile-input');
    var chatMobileSend = document.getElementById('coop-chat-mobile-send');
    var chatMobileClose = document.getElementById('coop-chat-mobile-close');
    var membersMobileMask = document.getElementById('coop-members-mobile');
    var membersMobileBody = document.getElementById('coop-members-mobile-body');
    var membersMobileClose = document.getElementById('coop-members-mobile-close');
    state.userGesture = false;
    var trackTimestamps = {};
    var iceFailures = {};
    state.relayOnlyPeers = {};
    var modalMask = document.getElementById('coop-modal-mask');
    var modalText = document.getElementById('coop-modal-text');
    var modalOk = document.getElementById('coop-modal-ok');
    var modalCancel = document.getElementById('coop-modal-cancel');
    function getIceConfig(relayOnly){
        var cfg = {
            iceServers: [
                {urls: 'stun:stun.l.google.com:19302'},
                {urls: ['turn:openrelay.metered.ca:80','turn:openrelay.metered.ca:443?transport=tcp','turn:openrelay.metered.ca:443'], username: 'openrelayproject', credential: 'openrelayproject'}
            ]
        };
        if (relayOnly) {
            cfg.iceTransportPolicy = 'relay';
        }
        return cfg;
    }
    function setUserGesture(){
        state.userGesture = true;
        if (remoteContainer) {
            var vids = remoteContainer.querySelectorAll('video');
            vids.forEach(function(v){
                v.muted = false;
                try {
                    if (typeof v.play === 'function') {
                        v.play().catch(function(){});
                    }
                } catch (e) {
                }
            });
        }
    }
    function openAlert(text){
        if (!modalMask) return;
        modalText.textContent = text || '';
        modalCancel.style.display = 'none';
        modalOk.textContent = '确定';
        modalOk.onclick = function(){ closeModal(); };
        modalMask.style.display = 'flex';
    }
    function openConfirm(text, onOk, onCancel){
        if (!modalMask) return;
        modalText.textContent = text || '';
        modalCancel.style.display = 'inline-block';
        modalOk.textContent = '确定';
        modalOk.onclick = function(){ closeModal(); if (typeof onOk === 'function') onOk(); };
        modalCancel.onclick = function(){ closeModal(); if (typeof onCancel === 'function') onCancel(); };
        modalMask.style.display = 'flex';
    }
    function closeModal(){
        if (!modalMask) return;
        modalMask.style.display = 'none';
    }
    function setStartMsg(text, isError){
        startMsg.textContent = text || '';
        if (text === '') return;
        if (isError) {
            startMsg.style.color = '#b91c1c';
        } else {
            startMsg.style.color = '#16a34a';
        }
    }
    function toJson(resp){
        return resp.json();
    }
    function handleError(e){
        setStartMsg('操作失败，请稍后重试', true);
        console.error(e);
    }
    function updateQueueText(ahead, creatorName){
        if (!queueText) {
            return;
        }
        var n = typeof ahead === 'number' ? ahead : 0;
        if (creatorName) {
            queueText.textContent = '当前已有房间在使用（创建者：' + creatorName + '），您前面还有 ' + n + ' 人，请耐心等候。';
            if (queueUsing) {
                queueUsing.textContent = '当前正在使用的房间创建者：' + creatorName;
            }
        } else {
            queueText.textContent = '当前已有房间在使用，您前面还有 ' + n + ' 人，请耐心等候。';
            if (queueUsing) {
                queueUsing.textContent = '';
            }
        }
    }
    function enterRoom(roomId, roomCode){
        state.roomId = roomId;
        state.roomCode = roomCode;
        state.lastMessageId = 0;
        state.roomStartAt = null;
        if (state.queueTimer) {
            clearInterval(state.queueTimer);
            state.queueTimer = null;
        }
        startPanel.style.display = 'none';
        queuePanel.style.display = 'none';
        roomPanel.style.display = 'block';
        roomCodeText.textContent = '房间号: ' + roomCode;
        roomCountText.textContent = '';
        if (roomTimeText) {
            roomTimeText.textContent = '';
        }
        if (latencyText) {
            latencyText.textContent = '网络延迟: -- ms';
        }
        chatList.innerHTML = '';
        chatInput.value = '';
        updateUserList([]);
        startPing();
        startMessages();
        startKeepalive();
        try {
            if (window.sessionStorage) {
                sessionStorage.setItem('coopRoomId', String(roomId));
                sessionStorage.setItem('coopRoomCode', roomCode || '');
            }
        } catch (e) {
        }
    }
    function leaveRoom(){
        stopPing();
        stopMessages();
        stopKeepalive();
        stopRoomTimer();
        stopMedia();
        closeAllPeerConnections();
        roomPanel.style.display = 'none';
        queuePanel.style.display = 'none';
        startPanel.style.display = 'block';
        state.roomId = null;
        state.roomCode = '';
        state.lastMessageId = 0;
        roomCodeText.textContent = '';
        roomCountText.textContent = '';
        if (roomTimeText) {
            roomTimeText.textContent = '';
        }
        if (latencyText) {
            latencyText.textContent = '网络延迟: -- ms';
        }
        chatList.innerHTML = '';
        userListEl.innerHTML = '';
        videoStatus.textContent = '摄像头已关闭';
        videoEl.style.display = 'none';
        avatarCircle.style.display = 'flex';
        state.cameraOn = false;
        state.micOn = false;
        try {
            if (window.sessionStorage) {
                sessionStorage.removeItem('coopRoomId');
                sessionStorage.removeItem('coopRoomCode');
            }
        } catch (e) {
        }
    }
    function updateUserList(list){
        userListEl.innerHTML = '';
        if (!list || !list.length) {
            var empty = document.createElement('div');
            empty.className = 'log-meta';
            empty.textContent = '暂无成员在线';
            userListEl.appendChild(empty);
            if (membersMobileBody) {
                membersMobileBody.innerHTML = userListEl.innerHTML;
            }
            syncPeers([]);
            if (remoteContainer) {
                remoteContainer.innerHTML = '';
            }
            return;
        }
        var users = [];
        for (var i = 0; i < list.length; i++) {
            var item = list[i];
            var row = document.createElement('div');
            row.className = 'user-row';
            var avatar = document.createElement('div');
            avatar.className = 'avatar';
            var nameText = item.username || '';
            var firstChar = nameText.charAt(0);
            avatar.textContent = firstChar;
            var name = document.createElement('div');
            name.className = 'name';
            name.textContent = nameText;
            var role = document.createElement('div');
            role.className = 'role';
            role.textContent = item.is_creator ? '创建者' : '成员';
            row.appendChild(avatar);
            row.appendChild(name);
            row.appendChild(role);
            userListEl.appendChild(row);
            users.push(item);
        }
        if (membersMobileBody) {
            membersMobileBody.innerHTML = userListEl.innerHTML;
        }
        if (remoteContainer) {
            var activeMap = {};
            for (var j = 0; j < users.length; j++) {
                var u = users[j];
                var uid = u.user_id || u.userId || u.id;
                if (!uid || uid === state.userId) {
                    continue;
                }
                var key = String(uid);
                activeMap[key] = u;
                var box = remoteContainer.querySelector('[data-user-id="' + key + '"]');
                if (!box) {
                    box = document.createElement('div');
                    box.className = 'coop-remote-video';
                    box.setAttribute('data-user-id', key);
                    var avatarBox = document.createElement('div');
                    avatarBox.className = 'coop-remote-avatar';
                    var avatarInner = document.createElement('div');
                    avatarInner.className = 'coop-remote-avatar-circle';
                    var uname = u.username || '';
                    var first = uname.charAt(0);
                    avatarInner.textContent = first;
                    avatarBox.appendChild(avatarInner);
                    var label = document.createElement('div');
                    label.className = 'coop-remote-name';
                    label.textContent = uname;
                    box.appendChild(avatarBox);
                    box.appendChild(label);
                    remoteContainer.appendChild(box);
                } else {
                    var avatarInnerExist = box.querySelector('.coop-remote-avatar-circle');
                    var labelExist = box.querySelector('.coop-remote-name');
                    var unameNow = u.username || '';
                    var firstNow = unameNow.charAt(0);
                    if (avatarInnerExist) {
                        avatarInnerExist.textContent = firstNow;
                    }
                    if (labelExist) {
                        labelExist.textContent = unameNow;
                    }
                }
            }
            var children = remoteContainer.querySelectorAll('[data-user-id]');
            children.forEach(function(node){
                var key = node.getAttribute('data-user-id') || '';
                if (!activeMap[key]) {
                    if (node.parentNode) {
                        node.parentNode.removeChild(node);
                    }
                }
            });
        }
        syncPeers(list);
    }
    function appendMessages(msgs){
        if (!msgs || !msgs.length) {
            return;
        }
        for (var i = 0; i < msgs.length; i++) {
            var m = msgs[i];
            if (m.id > state.lastMessageId) {
                state.lastMessageId = m.id;
            }
            if (m.content && typeof m.content === 'string' && m.content.indexOf('[[signal]]') === 0) {
                handleSignalMessage(m);
                continue;
            }
            var item = document.createElement('div');
            item.className = 'item';
            var meta = document.createElement('div');
            meta.className = 'meta';
            var timeText = m.created_at || '';
            meta.textContent = (m.username || '') + ' · ' + timeText;
            var content = document.createElement('div');
            content.className = 'content';
            content.textContent = m.content || '';
            item.appendChild(meta);
            item.appendChild(content);
            chatList.appendChild(item);
            if (chatMobileList) {
                var clone = item.cloneNode(true);
                chatMobileList.appendChild(clone);
            }
        }
        chatList.scrollTop = chatList.scrollHeight;
        if (chatMobileList) {
            chatMobileList.scrollTop = chatMobileList.scrollHeight;
        }
    }
    function sendSignal(targetId, payload){
        if (!state.roomId) {
            return;
        }
        if (!payload) {
            return;
        }
        payload.from = state.userId || 0;
        if (targetId) {
            payload.to = targetId;
        }
        var content = '[[signal]]' + JSON.stringify(payload);
        var body = 'room_id=' + encodeURIComponent(state.roomId) + '&content=' + encodeURIComponent(content);
        fetch('index.php?api=cooperate&action=send_message', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: body
        }).then(toJson).then(function(res){
        }).catch(function(){
        });
    }
    function ensurePeerConnection(remoteUserId){
        if (!window.RTCPeerConnection) {
            if (!state.webrtcError) {
                state.webrtcError = true;
                alert('当前浏览器不支持实时音视频通话');
            }
            return null;
        }
        var key = String(remoteUserId);
        var pc = state.peerConnections[key];
        if (pc) {
            return pc;
        }
        var relayOnly = !!state.relayOnlyPeers[key];
        var config = getIceConfig(relayOnly);
        pc = new RTCPeerConnection(config);
        state.peerConnections[key] = pc;
        try {
            pc.addTransceiver('video', {direction:'sendrecv'});
            pc.addTransceiver('audio', {direction:'sendrecv'});
        } catch (e) {
        }
        if (state.localStream) {
            var tracks = state.localStream.getTracks();
            for (var i = 0; i < tracks.length; i++) {
                pc.addTrack(tracks[i], state.localStream);
            }
        }
        pc.onnegotiationneeded = function(){
            pc.createOffer().then(function(offer){
                return pc.setLocalDescription(offer);
            }).then(function(){
                if (!pc.localDescription) {
                    return;
                }
                sendSignal(remoteUserId, {type:'offer', sdp:pc.localDescription});
            }).catch(function(){});
        };
        pc.ontrack = function(event){
            var stream = event.streams && event.streams[0] ? event.streams[0] : null;
            if (!stream) {
                var ms = state.remoteStreams[key];
                if (!ms) {
                    try {
                        ms = new MediaStream();
                    } catch (e) {
                        ms = null;
                    }
                    if (ms) {
                        state.remoteStreams[key] = ms;
                    }
                }
                if (ms && event.track) {
                    try {
                        ms.addTrack(event.track);
                        stream = ms;
                    } catch (e) {
                    }
                }
            }
            if (!stream) {
                return;
            }
            trackTimestamps[key] = Date.now();
            attachRemoteStream(remoteUserId, stream);
        };
        pc.onicecandidate = function(event){
            if (event.candidate) {
                sendSignal(remoteUserId, {type:'ice', candidate:event.candidate});
            }
        };
        pc.oniceconnectionstatechange = function(){
            var s = pc.iceConnectionState;
            if (s === 'failed' || s === 'disconnected') {
                handleIceFailure(remoteUserId);
            }
        };
        pc.onconnectionstatechange = function(){
            if (pc.connectionState === 'disconnected' || pc.connectionState === 'failed' || pc.connectionState === 'closed') {
                detachRemoteStream(remoteUserId);
            }
        };
        return pc;
    }
    function recreatePeerConnection(remoteUserId, relayOnly){
        var key = String(remoteUserId);
        var old = state.peerConnections[key];
        if (old) {
            try { old.close(); } catch (e) {}
            delete state.peerConnections[key];
        }
        if (relayOnly) {
            state.relayOnlyPeers[key] = true;
        }
        var pc = ensurePeerConnection(remoteUserId);
        if (!pc) return;
        pc.createOffer({iceRestart:true}).then(function(offer){
            return pc.setLocalDescription(offer);
        }).then(function(){
            if (!pc.localDescription) return;
            sendSignal(remoteUserId, {type:'offer', sdp:pc.localDescription});
        }).catch(function(){});
    }
    function closePeerConnection(remoteUserId){
        var key = String(remoteUserId);
        var pc = state.peerConnections[key];
        if (pc) {
            try {
                pc.close();
            } catch (e) {
            }
            delete state.peerConnections[key];
        }
        detachRemoteStream(remoteUserId);
    }
    function closeAllPeerConnections(){
        for (var key in state.peerConnections) {
            if (Object.prototype.hasOwnProperty.call(state.peerConnections, key)) {
                closePeerConnection(key);
            }
        }
    }
    function attachRemoteStream(remoteUserId, stream){
        if (!remoteContainer) {
            return;
        }
        var key = String(remoteUserId);
        var box = remoteContainer.querySelector('[data-user-id="' + key + '"]');
        if (!box) {
            box = document.createElement('div');
            box.className = 'coop-remote-video';
            box.setAttribute('data-user-id', key);
            var avatarBox = document.createElement('div');
            avatarBox.className = 'coop-remote-avatar';
            var avatarInner = document.createElement('div');
            avatarInner.className = 'coop-remote-avatar-circle';
            avatarInner.textContent = '?';
            avatarBox.appendChild(avatarInner);
            var label = document.createElement('div');
            label.className = 'coop-remote-name';
            label.textContent = '';
            box.appendChild(avatarBox);
            box.appendChild(label);
            remoteContainer.appendChild(box);
        }
        var videoEl = box.querySelector('video');
        if (!videoEl) {
            videoEl = document.createElement('video');
            videoEl.autoplay = true;
            videoEl.playsInline = true;
            videoEl.muted = !state.userGesture;
            if (box.firstChild) {
                box.insertBefore(videoEl, box.firstChild);
            } else {
                box.appendChild(videoEl);
            }
        }
        videoEl.srcObject = stream;
        if (!state.userGesture) {
            videoEl.muted = true;
        } else {
            videoEl.muted = false;
        }
        try {
            if (typeof videoEl.play === 'function') {
                videoEl.play().catch(function(){});
            }
        } catch (e) {
        }
    }
    function detachRemoteStream(remoteUserId){
        if (!remoteContainer) {
            return;
        }
        var key = String(remoteUserId);
        var ms = state.remoteStreams[key];
        if (ms) {
            try {
                var tracks = ms.getTracks();
                for (var i = 0; i < tracks.length; i++) {
                    tracks[i].stop();
                }
            } catch (e) {
            }
            delete state.remoteStreams[key];
        }
        var box = remoteContainer.querySelector('[data-user-id="' + key + '"]');
        if (box && box.parentNode) {
            box.parentNode.removeChild(box);
        }
    }
    function attachLocalStreamToPeers(){
        if (!state.localStream) {
            return;
        }
        for (var key in state.peerConnections) {
            if (Object.prototype.hasOwnProperty.call(state.peerConnections, key)) {
                var pc = state.peerConnections[key];
                if (!pc) {
                    continue;
                }
                try {
                    var senders = pc.getSenders ? pc.getSenders() : [];
                    for (var s = 0; s < senders.length; s++) {
                        if (!senders[s]) continue;
                        if (senders[s].track && (!state.localStream.getTracks().some(function(t){return t === senders[s].track;}))) {
                            senders[s].replaceTrack(null).catch(function(){});
                        }
                    }
                } catch (e) {
                }
                var tracks = state.localStream.getTracks();
                for (var i = 0; i < tracks.length; i++) {
                    pc.addTrack(tracks[i], state.localStream);
                }
                var rid = parseInt(key, 10);
                if (rid > 0) {
                    createOfferTo(rid);
                }
            }
        }
    }
    function createOfferTo(remoteUserId){
        var pc = ensurePeerConnection(remoteUserId);
        if (!pc) {
            return;
        }
        pc.createOffer({iceRestart:false}).then(function(offer){
            return pc.setLocalDescription(offer);
        }).then(function(){
            if (!pc.localDescription) {
                return;
            }
            sendSignal(remoteUserId, {type:'offer', sdp:pc.localDescription});
        }).catch(function(){
        });
    }
    function restartIceAndRenegotiate(remoteUserId){
        var pc = ensurePeerConnection(remoteUserId);
        if (!pc) {
            return;
        }
        var hasRestart = typeof pc.restartIce === 'function';
        if (hasRestart) {
            try {
                pc.restartIce();
            } catch (e) {
            }
        }
        pc.createOffer({iceRestart:true}).then(function(offer){
            return pc.setLocalDescription(offer);
        }).then(function(){
            if (!pc.localDescription) {
                return;
            }
            sendSignal(remoteUserId, {type:'offer', sdp:pc.localDescription});
        }).catch(function(){
        });
    }
    function handleIceFailure(remoteUserId){
        var key = String(remoteUserId);
        iceFailures[key] = (iceFailures[key] || 0) + 1;
        if (iceFailures[key] >= 2) {
            recreatePeerConnection(remoteUserId, true);
            iceFailures[key] = 0;
        } else {
            restartIceAndRenegotiate(remoteUserId);
        }
    }
    function handleSignalMessage(message){
        var content = message.content || '';
        if (content.indexOf('[[signal]]') !== 0) {
            return;
        }
        var raw = content.substring('[[signal]]'.length);
        var payload;
        try {
            payload = JSON.parse(raw);
        } catch (e) {
            return;
        }
        if (!payload) {
            return;
        }
        var fromId = payload.from || 0;
        var toId = payload.to || 0;
        if (!fromId || fromId === state.userId) {
            return;
        }
        if (toId && toId !== state.userId) {
            return;
        }
        if (payload.type === 'offer') {
            var pcOffer = ensurePeerConnection(fromId);
            if (!pcOffer) {
                return;
            }
            if (payload.sdp) {
                pcOffer.setRemoteDescription(new RTCSessionDescription(payload.sdp)).then(function(){
                    if (state.localStream) {
                        attachLocalStreamToPeers();
                    }
                    return pcOffer.createAnswer();
                }).then(function(answer){
                    return pcOffer.setLocalDescription(answer);
                }).then(function(){
                    if (!pcOffer.localDescription) {
                        return;
                    }
                    sendSignal(fromId, {type:'answer', sdp:pcOffer.localDescription});
                }).catch(function(){
                });
            }
        } else if (payload.type === 'answer') {
            var pcAnswer = ensurePeerConnection(fromId);
            if (!pcAnswer) {
                return;
            }
            if (payload.sdp) {
                pcAnswer.setRemoteDescription(new RTCSessionDescription(payload.sdp)).catch(function(){
                });
            }
        } else if (payload.type === 'ice') {
            var pcIce = ensurePeerConnection(fromId);
            if (!pcIce) {
                return;
            }
            if (payload.candidate) {
                pcIce.addIceCandidate(new RTCIceCandidate(payload.candidate)).catch(function(){
                });
            }
        }
    }
    function syncPeers(users){
        if (!users || !users.length) {
            var keys = Object.keys(state.peerConnections);
            for (var i = 0; i < keys.length; i++) {
                closePeerConnection(keys[i]);
            }
            return;
        }
        var active = {};
        for (var j = 0; j < users.length; j++) {
            var u = users[j];
            var uid = u.user_id || u.userId || u.id;
            if (!uid || uid === state.userId) {
                continue;
            }
            active[uid] = true;
            if (!state.peers[uid]) {
                state.peers[uid] = {};
            }
            if (state.userId && state.userId < uid) {
                var key = String(uid);
                if (!state.peerConnections[key]) {
                    createOfferTo(uid);
                }
            }
        }
        for (var k in state.peerConnections) {
            if (Object.prototype.hasOwnProperty.call(state.peerConnections, k)) {
                var id = parseInt(k, 10);
                if (!active[id]) {
                    closePeerConnection(k);
                }
            }
        }
    }
    function startPing(){
        stopPing();
        if (!state.roomId) return;
        function tick(){
            if (!state.roomId) return;
            var t0 = (window.performance && typeof window.performance.now === 'function') ? performance.now() : Date.now();
            fetch('index.php?api=cooperate&action=ping', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: 'room_id=' + encodeURIComponent(state.roomId)
            }).then(toJson).then(function(res){
                if (!res || !res.success) {
                    return;
                }
                if (res.closed) {
                    alert('房间已关闭');
                    leaveRoom();
                    return;
                }
                if (res.created_at) {
                    var t = Date.parse((res.created_at + '').replace(/-/g, '/'));
                    if (!isNaN(t)) {
                        state.roomStartAt = new Date(t);
                        startRoomTimer();
                    }
                }
                if (typeof res.count === 'number') {
                    roomCountText.textContent = '实时人数: ' + res.count;
                }
                if (res.users) {
                    updateUserList(res.users);
                }
                var now = Date.now();
                for (var key in state.peerConnections) {
                    if (Object.prototype.hasOwnProperty.call(state.peerConnections, key)) {
                        var last = trackTimestamps[key] || 0;
                        if (now - last > 15000) {
                            restartIceAndRenegotiate(parseInt(key, 10));
                        }
                    }
                }
            }).catch(function(){}).then(function(){
                var t1 = (window.performance && typeof window.performance.now === 'function') ? performance.now() : Date.now();
                var rtt = Math.max(0, Math.round(t1 - t0));
                if (latencyText) {
                    latencyText.textContent = '网络延迟: ' + rtt + ' ms';
                }
            });
        }
        tick();
        state.pingTimer = setInterval(tick, 5000);
    }
    function stopPing(){
        if (state.pingTimer) {
            clearInterval(state.pingTimer);
            state.pingTimer = null;
        }
    }
    function startMessages(){
        stopMessages();
        if (!state.roomId) return;
        function tick(){
            if (!state.roomId) return;
            var url = 'index.php?api=cooperate&action=messages&room_id=' + encodeURIComponent(state.roomId) + '&since_id=' + encodeURIComponent(state.lastMessageId || 0);
            fetch(url).then(toJson).then(function(res){
                if (!res || !res.success) return;
                appendMessages(res.data || []);
            }).catch(function(){});
        }
        tick();
        state.msgTimer = setInterval(tick, 1000);
    }
    function stopMessages(){
        if (state.msgTimer) {
            clearInterval(state.msgTimer);
            state.msgTimer = null;
        }
    }
    function startKeepalive(){
        stopKeepalive();
        if (!state.roomId) return;
        state.keepTimer = setInterval(function(){
            if (!state.roomId) return;
            var confirmed = confirm('合作房间已使用约30分钟，是否继续使用');
            if (confirmed) {
                fetch('index.php?api=cooperate&action=keepalive', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                    body: 'room_id=' + encodeURIComponent(state.roomId)
                }).then(toJson).then(function(res){
                }).catch(function(){});
            } else {
                fetch('index.php?api=cooperate&action=end_room', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                    body: 'room_id=' + encodeURIComponent(state.roomId)
                }).then(toJson).then(function(){
                    leaveRoom();
                }).catch(function(){
                    leaveRoom();
                });
            }
        }, 30 * 60 * 1000);
    }
    function stopKeepalive(){
        if (state.keepTimer) {
            clearInterval(state.keepTimer);
            state.keepTimer = null;
        }
    }
    function startRoomTimer(){
        stopRoomTimer();
        if (!state.roomStartAt || !roomTimeText) {
            return;
        }
        function tick(){
            if (!state.roomStartAt || !roomTimeText) {
                return;
            }
            var diff = Date.now() - state.roomStartAt.getTime();
            if (diff < 0) {
                diff = 0;
            }
            var totalSeconds = Math.floor(diff / 1000);
            var hours = Math.floor(totalSeconds / 3600);
            var minutes = Math.floor((totalSeconds % 3600) / 60);
            var seconds = totalSeconds % 60;
            var text = '';
            if (hours > 0) {
                text = '已开房间 ' + hours + '小时' + (minutes > 0 ? minutes + '分钟' : '');
            } else {
                text = '已开房间 ' + minutes + '分' + (seconds < 10 ? '0' + seconds : seconds) + '秒';
            }
            roomTimeText.textContent = text;
        }
        tick();
        state.roomTimeTimer = setInterval(tick, 1000);
    }
    function stopRoomTimer(){
        if (state.roomTimeTimer) {
            clearInterval(state.roomTimeTimer);
            state.roomTimeTimer = null;
        }
        if (roomTimeText) {
            roomTimeText.textContent = '';
        }
    }
    function stopMedia(){
        if (state.localStream) {
            var tracks = state.localStream.getTracks();
            for (var i = 0; i < tracks.length; i++) {
                tracks[i].stop();
            }
        }
        state.localStream = null;
        videoEl.srcObject = null;
        videoEl.style.display = 'none';
        avatarCircle.style.display = 'flex';
        state.cameraOn = false;
        state.micOn = false;
        videoStatus.textContent = '摄像头已关闭';
    }
    function toggleCamera(){
        if (state.cameraOn) {
            if (state.localStream) {
                var videoTracksOff = state.localStream.getVideoTracks();
                for (var i = 0; i < videoTracksOff.length; i++) {
                    videoTracksOff[i].enabled = false;
                }
            }
            videoEl.style.display = 'none';
            avatarCircle.style.display = 'flex';
            state.cameraOn = false;
            videoStatus.textContent = '摄像头已关闭';
            return;
        }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            alert('当前浏览器不支持摄像头调用');
            return;
        }
        if (state.localStream) {
            var videoTracksOn = state.localStream.getVideoTracks();
            if (!videoTracksOn.length) {
                navigator.mediaDevices.getUserMedia({video:true,audio:state.micOn}).then(function(stream){
                    state.localStream = stream;
                    videoEl.srcObject = stream;
                    videoEl.style.display = 'block';
                    avatarCircle.style.display = 'none';
                    state.cameraOn = true;
                    videoStatus.textContent = '摄像头已开启';
                    attachLocalStreamToPeers();
                }).catch(function(err){
                    var msg = '开启摄像头失败，请检查浏览器是否已允许访问摄像头/麦克风';
                    if (err && err.name === 'NotAllowedError') {
                        msg = '浏览器已禁止访问摄像头，请在地址栏点击允许后重试';
                    }
                    openAlert(msg);
                });
            } else {
                for (var i = 0; i < videoTracksOn.length; i++) {
                    videoTracksOn[i].enabled = true;
                }
                videoEl.style.display = 'block';
                avatarCircle.style.display = 'none';
                state.cameraOn = true;
                videoStatus.textContent = '摄像头已开启';
                attachLocalStreamToPeers();
            }
        } else {
            navigator.mediaDevices.getUserMedia({video:true,audio:true}).then(function(stream){
                state.localStream = stream;
                videoEl.srcObject = stream;
                videoEl.style.display = 'block';
                avatarCircle.style.display = 'none';
                state.cameraOn = true;
                state.micOn = true;
                videoStatus.textContent = '摄像头已开启';
                attachLocalStreamToPeers();
            }).catch(function(err){
                var msg = '开启摄像头失败，请检查浏览器是否已允许访问摄像头/麦克风';
                if (err && err.name === 'NotAllowedError') {
                    msg = '浏览器已禁止访问摄像头，请在地址栏点击允许后重试';
                }
                openAlert(msg);
            });
        }
    }
    function toggleMic(){
        if (state.micOn) {
            if (state.localStream) {
                var audioTracksOff = state.localStream.getAudioTracks();
                for (var i = 0; i < audioTracksOff.length; i++) {
                    audioTracksOff[i].enabled = false;
                }
            }
            state.micOn = false;
            return;
        }
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            openAlert('当前浏览器不支持麦克风调用');
            return;
        }
        if (state.localStream) {
            var audioTracksOn = state.localStream.getAudioTracks();
            if (!audioTracksOn.length) {
                navigator.mediaDevices.getUserMedia({audio:true,video:false}).then(function(stream){
                    var tracks = stream.getAudioTracks();
                    for (var i = 0; i < tracks.length; i++) {
                        state.localStream.addTrack(tracks[i]);
                    }
                    state.micOn = true;
                    attachLocalStreamToPeers();
                }).catch(function(err){
                    var msg = '开启麦克风失败，请检查浏览器是否已允许访问麦克风';
                    if (err && err.name === 'NotAllowedError') {
                        msg = '浏览器已禁止访问麦克风，请在地址栏点击允许后重试';
                    }
                    openAlert(msg);
                });
            } else {
                for (var i = 0; i < audioTracksOn.length; i++) {
                    audioTracksOn[i].enabled = true;
                }
                state.micOn = true;
                attachLocalStreamToPeers();
            }
        } else {
            navigator.mediaDevices.getUserMedia({audio:true,video:false}).then(function(stream){
                state.localStream = stream;
                state.micOn = true;
                attachLocalStreamToPeers();
            }).catch(function(err){
                var msg = '开启麦克风失败，请检查浏览器是否已允许访问麦克风';
                if (err && err.name === 'NotAllowedError') {
                    msg = '浏览器已禁止访问麦克风，请在地址栏点击允许后重试';
                }
                openAlert(msg);
            });
        }
    }
    var createBtn = document.getElementById('coop-create-btn');
    var joinBtn = document.getElementById('coop-join-btn');
    var joinCodeInput = document.getElementById('coop-join-code');
    var cameraBtn = document.getElementById('coop-camera-btn');
    var cameraSettingsBtn = document.getElementById('coop-camera-settings-btn');
    var micBtn = document.getElementById('coop-mic-btn');
    var micSettingsBtn = document.getElementById('coop-mic-settings-btn');
    var speakerSettingsBtn = document.getElementById('coop-speaker-settings-btn');
    var endBtn = document.getElementById('coop-end-btn');
    var queueCancelBtn = document.getElementById('coop-queue-cancel-btn');
    var inviteBtn = document.getElementById('coop-invite-btn');
    var inviteCloseBtn = document.getElementById('coop-invite-close');
    var inviteConfirmBtn = document.getElementById('coop-invite-confirm');
    var openChatMobileBtn = document.getElementById('coop-open-chat-mobile');
    var openMembersMobileBtn = document.getElementById('coop-open-members-mobile');
    if (createBtn) {
        createBtn.addEventListener('click', function(){
            setUserGesture();
            setStartMsg('', false);
            fetch('index.php?api=cooperate&action=create_room_request', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: ''
            }).then(toJson).then(function(res){
                if (!res || !res.success) {
                    setStartMsg('创建房间失败', true);
                    return;
                }
                if (res.queued) {
                    state.queueId = res.queue_id || 0;
                    startPanel.style.display = 'none';
                    roomPanel.style.display = 'none';
                    queuePanel.style.display = 'block';
                    var ahead = typeof res.ahead === 'number' ? res.ahead : 0;
                    var creatorName = res.current_creator || '';
                    updateQueueText(ahead, creatorName);
                    if (state.queueTimer) {
                        clearInterval(state.queueTimer);
                    }
                    var queueEs = null;
                    function closeQueueEs(){
                        if (queueEs) {
                            try { queueEs.close(); } catch (e) {}
                            queueEs = null;
                        }
                    }
                    function startQueuePolling(){
                        if (state.queueTimer) {
                            clearInterval(state.queueTimer);
                        }
                        function tick(){
                            if (!state.queueId) return;
                            var url = 'index.php?api=cooperate&action=queue_status&queue_id=' + encodeURIComponent(state.queueId);
                            fetch(url).then(toJson).then(function(r){
                                if (!r || !r.success) return;
                                if (r.finished) {
                                    state.queueId = 0;
                                    queuePanel.style.display = 'none';
                                    startPanel.style.display = 'block';
                                    return;
                                }
                                var aheadNow = typeof r.ahead === 'number' ? r.ahead : 0;
                                var creatorNameNow = r.current_creator || '';
                                updateQueueText(aheadNow, creatorNameNow);
                                if (r.can_create) {
                                    fetch('index.php?api=cooperate&action=start_room_from_queue', {
                                        method: 'POST',
                                        headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                                        body: 'queue_id=' + encodeURIComponent(state.queueId)
                                    }).then(toJson).then(function(rr){
                                        if (!rr || !rr.success) return;
                                        state.queueId = 0;
                                        queuePanel.style.display = 'none';
                                        enterRoom(rr.room_id, rr.room_code);
                                    }).catch(function(){});
                                }
                            }).catch(function(){});
                        }
                        tick();
                        state.queueTimer = setInterval(tick, 1000);
                    }
                    try {
                        if (window.EventSource) {
                            queueEs = new EventSource('index.php?api=cooperate&action=queue_stream&queue_id=' + encodeURIComponent(state.queueId));
                            queueEs.onmessage = function(evt){
                                var dataText = evt && evt.data ? evt.data : '';
                                var r;
                                try { r = JSON.parse(dataText); } catch (e) { r = null; }
                                if (!r || !r.success) return;
                                if (r.finished) {
                                    state.queueId = 0;
                                    closeQueueEs();
                                    queuePanel.style.display = 'none';
                                    startPanel.style.display = 'block';
                                    return;
                                }
                                var aheadNow = typeof r.ahead === 'number' ? r.ahead : 0;
                                var creatorNameNow = r.current_creator || '';
                                updateQueueText(aheadNow, creatorNameNow);
                                if (r.can_create) {
                                    fetch('index.php?api=cooperate&action=start_room_from_queue', {
                                        method: 'POST',
                                        headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                                        body: 'queue_id=' + encodeURIComponent(state.queueId)
                                    }).then(toJson).then(function(rr){
                                        if (!rr || !rr.success) return;
                                        state.queueId = 0;
                                        closeQueueEs();
                                        queuePanel.style.display = 'none';
                                        enterRoom(rr.room_id, rr.room_code);
                                    }).catch(function(){});
                                }
                            };
                            queueEs.onerror = function(){
                                closeQueueEs();
                                startQueuePolling();
                            };
                        } else {
                            startQueuePolling();
                        }
                    } catch (e) {
                        startQueuePolling();
                    }
                } else {
                    enterRoom(res.room_id, res.room_code);
                }
            }).catch(handleError);
        });
    }
    if (queueCancelBtn) {
        queueCancelBtn.addEventListener('click', function(){
            if (!state.queueId) {
                queuePanel.style.display = 'none';
                startPanel.style.display = 'block';
                return;
            }
            fetch('index.php?api=cooperate&action=cancel_queue', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: 'queue_id=' + encodeURIComponent(state.queueId)
            }).then(toJson).then(function(){
                state.queueId = 0;
                if (state.queueTimer) {
                    clearInterval(state.queueTimer);
                    state.queueTimer = null;
                }
                try {
                    if (window.EventSource) {
                        // best-effort close any existing EventSource
                        var es = new EventSource('about:blank');
                        es.close();
                    }
                } catch (e) {}
                queuePanel.style.display = 'none';
                startPanel.style.display = 'block';
            }).catch(function(){
                state.queueId = 0;
                queuePanel.style.display = 'none';
                startPanel.style.display = 'block';
            });
        });
    }
    function openInviteMask(){
        if (!inviteMask) {
            return;
        }
        inviteSelected = {};
        var items = inviteList ? inviteList.querySelectorAll('.coop-invite-item') : null;
        if (items) {
            items.forEach(function(btn){
                btn.style.background = '#f3f4f6';
                btn.style.color = '#111827';
            });
        }
        if (inviteSelectedText) {
            inviteSelectedText.textContent = '';
        }
        inviteMask.style.display = 'flex';
    }
    function closeInviteMask(){
        if (!inviteMask) {
            return;
        }
        inviteMask.style.display = 'none';
    }
    function updateInviteSelectedText(){
        if (!inviteSelectedText) {
            return;
        }
        var names = [];
        for (var k in inviteSelected) {
            if (Object.prototype.hasOwnProperty.call(inviteSelected, k)) {
                names.push(inviteSelected[k]);
            }
        }
        inviteSelectedText.textContent = names.join('、');
    }
    if (inviteList) {
        inviteList.addEventListener('click', function(e){
            var target = e.target;
            if (!target) {
                return;
            }
            if (!target.classList.contains('coop-invite-item')) {
                return;
            }
            var uid = target.getAttribute('data-user-id') || '';
            var uname = target.getAttribute('data-username') || '';
            if (!uid) {
                return;
            }
            if (inviteSelected[uid]) {
                delete inviteSelected[uid];
                target.style.background = '#f3f4f6';
                target.style.color = '#111827';
            } else {
                inviteSelected[uid] = uname;
                target.style.background = '#2563eb';
                target.style.color = '#f9fafb';
            }
            updateInviteSelectedText();
        });
    }
    if (inviteBtn) {
        inviteBtn.addEventListener('click', function(){
            if (!state.roomId) {
                openAlert('请先进入房间后再邀请好友');
                return;
            }
            openInviteMask();
        });
    }
    if (inviteCloseBtn) {
        inviteCloseBtn.addEventListener('click', function(){
            closeInviteMask();
        });
    }
    if (inviteMask) {
        inviteMask.addEventListener('click', function(e){
            if (e.target === inviteMask) {
                closeInviteMask();
            }
        });
    }
    if (inviteConfirmBtn) {
        inviteConfirmBtn.addEventListener('click', function(){
            setUserGesture();
            if (!state.roomId) {
                openAlert('房间不存在或已关闭');
                return;
            }
            var keys = [];
            for (var k in inviteSelected) {
                if (Object.prototype.hasOwnProperty.call(inviteSelected, k)) {
                    keys.push(k);
                }
            }
            if (!keys.length) {
                openAlert('请先选择要邀请的好友');
                return;
            }
            var body = 'room_id=' + encodeURIComponent(state.roomId) + '&invitee_ids=' + encodeURIComponent(keys.join(','));
            fetch('index.php?api=cooperate&action=invite_friends', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: body
            }).then(toJson).then(function(res){
                if (!res || !res.success) {
                    openAlert(res && res.error ? res.error : '发送邀请失败');
                    return;
                }
                openAlert('邀请已发送');
                closeInviteMask();
            }).catch(function(){
                openAlert('发送邀请失败');
            });
        });
    }
    if (joinBtn) {
        joinBtn.addEventListener('click', function(){
            setUserGesture();
            var code = joinCodeInput.value.replace(/\s+/g,'');
            if (!code) {
                setStartMsg('请输入房间号', true);
                return;
            }
            setStartMsg('', false);
            fetch('index.php?api=cooperate&action=join_room', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: 'room_code=' + encodeURIComponent(code)
            }).then(toJson).then(function(res){
                if (!res || !res.success) {
                    setStartMsg(res && res.error ? res.error : '加入房间失败', true);
                    return;
                }
                enterRoom(res.room_id, res.room_code);
            }).catch(handleError);
        });
        joinCodeInput.addEventListener('keydown', function(e){
            if (e.key === 'Enter') {
                e.preventDefault();
                joinBtn.click();
            }
        });
    }
    if (chatSendBtn) {
        chatSendBtn.addEventListener('click', function(){
            if (!state.roomId) return;
            var text = chatInput.value;
            if (!text || !text.trim()) {
                return;
            }
            var body = 'room_id=' + encodeURIComponent(state.roomId) + '&content=' + encodeURIComponent(text.trim());
            fetch('index.php?api=cooperate&action=send_message', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: body
            }).then(toJson).then(function(res){
                if (!res || !res.success) {
                    return;
                }
                chatInput.value = '';
            }).catch(function(){});
        });
        chatInput.addEventListener('keydown', function(e){
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                chatSendBtn.click();
            }
        });
    }
    if (chatMobileSend) {
        chatMobileSend.addEventListener('click', function(){
            if (!state.roomId) return;
            var text = chatMobileInput.value;
            if (!text || !text.trim()) {
                return;
            }
            var body = 'room_id=' + encodeURIComponent(state.roomId) + '&content=' + encodeURIComponent(text.trim());
            fetch('index.php?api=cooperate&action=send_message', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                body: body
            }).then(toJson).then(function(res){
                if (!res || !res.success) {
                    return;
                }
                chatMobileInput.value = '';
            }).catch(function(){});
        });
        chatMobileInput.addEventListener('keydown', function(e){
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                chatMobileSend.click();
            }
        });
    }
    if (openChatMobileBtn && chatMobileMask) {
        openChatMobileBtn.addEventListener('click', function(){
            chatMobileMask.style.display = 'flex';
        });
    }
    if (chatMobileClose && chatMobileMask) {
        chatMobileClose.addEventListener('click', function(){
            chatMobileMask.style.display = 'none';
        });
        chatMobileMask.addEventListener('click', function(e){
            if (e.target === chatMobileMask) {
                chatMobileMask.style.display = 'none';
            }
        });
    }
    if (openMembersMobileBtn && membersMobileMask) {
        openMembersMobileBtn.addEventListener('click', function(){
            if (membersMobileBody && userListEl) {
                membersMobileBody.innerHTML = userListEl.innerHTML;
            }
            membersMobileMask.style.display = 'flex';
        });
    }
    if (membersMobileClose && membersMobileMask) {
        membersMobileClose.addEventListener('click', function(){
            membersMobileMask.style.display = 'none';
        });
        membersMobileMask.addEventListener('click', function(e){
            if (e.target === membersMobileMask) {
                membersMobileMask.style.display = 'none';
            }
        });
    }
    if (cameraBtn) {
        cameraBtn.addEventListener('click', function(){
            setUserGesture();
            toggleCamera();
        });
    }
    if (cameraSettingsBtn) {
        cameraSettingsBtn.addEventListener('click', function(){
            openAlert('当前版本使用系统默认摄像头和画质');
        });
    }
    if (micBtn) {
        micBtn.addEventListener('click', function(){
            setUserGesture();
            toggleMic();
        });
    }
    window.addEventListener('pointerdown', function(){
        setUserGesture();
    }, {once:true});
    window.addEventListener('keydown', function(){
        setUserGesture();
    }, {once:true});
    if (micSettingsBtn) {
        micSettingsBtn.addEventListener('click', function(){
            openAlert('当前版本使用系统默认麦克风和音量');
        });
    }
    if (speakerSettingsBtn) {
        speakerSettingsBtn.addEventListener('click', function(){
            openAlert('当前版本使用系统默认扬声器输出');
        });
    }
    if (endBtn) {
        endBtn.addEventListener('click', function(){
            if (!state.roomId) {
                leaveRoom();
                return;
            }
            openConfirm('确定要结束本次合作房间吗', function(){
                fetch('index.php?api=cooperate&action=end_room', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                    body: 'room_id=' + encodeURIComponent(state.roomId)
                }).then(toJson).then(function(){
                    leaveRoom();
                }).catch(function(){
                    leaveRoom();
                });
            }, function(){});
        });
    }
    var storedRoomId = 0;
    var storedRoomCode = '';
    try {
        if (window.sessionStorage) {
            var vId = sessionStorage.getItem('coopRoomId') || '';
            var vCode = sessionStorage.getItem('coopRoomCode') || '';
            storedRoomId = parseInt(vId, 10) || 0;
            storedRoomCode = vCode || '';
        }
    } catch (e) {
        storedRoomId = 0;
        storedRoomCode = '';
    }
    if (!initialInviteCode && storedRoomId > 0) {
        fetch('index.php?api=cooperate&action=ping', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: 'room_id=' + encodeURIComponent(storedRoomId)
        }).then(toJson).then(function(res){
            if (!res || !res.success || res.closed) {
                try {
                    if (window.sessionStorage) {
                        sessionStorage.removeItem('coopRoomId');
                        sessionStorage.removeItem('coopRoomCode');
                    }
                } catch (e) {
                }
                return;
            }
            if (!storedRoomCode && res.room_code) {
                storedRoomCode = res.room_code;
                try {
                    if (window.sessionStorage) {
                        sessionStorage.setItem('coopRoomCode', storedRoomCode);
                    }
                } catch (e) {
                }
            }
            enterRoom(storedRoomId, storedRoomCode || '');
        }).catch(function(){
        });
    }
    if (initialInviteCode) {
        setStartMsg('', false);
        fetch('index.php?api=cooperate&action=join_room', {
            method: 'POST',
            headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
            body: 'room_code=' + encodeURIComponent(initialInviteCode)
        }).then(toJson).then(function(res){
            if (!res || !res.success) {
                openAlert(res && res.error ? res.error : '加入房间失败');
                return;
            }
            enterRoom(res.room_id, res.room_code);
            if (initialInviteId) {
                var body = 'invitation_id=' + encodeURIComponent(initialInviteId) + '&decision=accept';
                fetch('index.php?api=cooperate&action=respond_invitation', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8'},
                    body: body
                }).then(function(){ }).catch(function(){ });
            }
        }).catch(handleError);
    }
    window.addEventListener('beforeunload', function(){
        stopPing();
        stopMessages();
        stopKeepalive();
        closeAllPeerConnections();
        if (state.localStream) {
            var tracks = state.localStream.getTracks();
            for (var i = 0; i < tracks.length; i++) {
                tracks[i].stop();
            }
        }
    });
})();
</script>
