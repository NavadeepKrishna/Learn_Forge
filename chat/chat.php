<?php
/**
 * LearnForge — Chat Widget (PHP)
 *
 * HOW TO EMBED IN course_detail.php:
 *   Add just before </body>:
 *   <?php if ($enrolled) include '../chat/chat.php'; ?>
 *
 * Requires: $_SESSION['user_id'], $_SESSION['name'], $_SESSION['role']
 *           $course['id'] from the parent page
 */
if (!isset($_SESSION['user_id'])) return;

$chat_uid    = (int)$_SESSION['user_id'];
$chat_name   = htmlspecialchars($_SESSION['name'] ?? 'User', ENT_QUOTES);
$chat_role   = htmlspecialchars($_SESSION['role'] ?? 'student', ENT_QUOTES);
$chat_cid    = (int)($course['id'] ?? 0);
$is_instructor = ($chat_role === 'instructor');
?>

<!-- ═══════════════════════════════════════════════════════
     LEARNFORGE CHAT WIDGET
     ═══════════════════════════════════════════════════════ -->
<div class="lf-chat-wrapper">

  <!-- Chat Toggle Button (fixed bottom-right) -->
  <button class="lf-chat-fab" id="chatFab" onclick="lfChat.toggle()" title="Course Chat">
    <span class="lf-fab-icon">💬</span>
    <span class="lf-fab-badge" id="chatBadge" style="display:none;">0</span>
  </button>

  <!-- Chat Panel -->
  <div class="lf-chat-panel" id="chatPanel">

    <!-- Header -->
    <div class="lf-chat-head">
      <div class="lf-chat-head-left">
        <span class="lf-chat-icon">💬</span>
        <div>
          <div class="lf-chat-title">Course Chat</div>
          <div class="lf-chat-status" id="chatStatus">Connecting...</div>
        </div>
      </div>
      <div class="lf-chat-head-right">
        <span class="lf-online-pill" id="onlinePill">
          <span class="lf-dot"></span>
          <span id="onlineCount">0</span> online
        </span>
        <button class="lf-close-btn" onclick="lfChat.toggle()">✕</button>
      </div>
    </div>

    <!-- Messages -->
    <div class="lf-messages" id="lfMessages">
      <div class="lf-sys-msg" id="loadingMsg">⏳ Loading messages...</div>
    </div>

    <!-- Typing indicator -->
    <div class="lf-typing" id="typingIndicator" style="display:none;">
      <span class="lf-typing-dots"><span></span><span></span><span></span></span>
      <span id="typingName"></span> is typing...
    </div>

    <!-- Input -->
    <div class="lf-input-row">
      <?php if ($is_instructor): ?>
      <span class="lf-inst-badge" title="Instructor">🎓</span>
      <?php endif; ?>
      <input type="text" id="lfInput"
             placeholder="<?= $is_instructor ? 'Message your students...' : 'Ask a question...' ?>"
             maxlength="500"
             autocomplete="off"
             oninput="lfChat.onTyping()"
             onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();lfChat.send();}">
      <button class="lf-send-btn" onclick="lfChat.send()" id="sendBtn">
        ➤
      </button>
    </div>
    <div class="lf-char-count" id="charCount">0 / 500</div>
  </div>
</div>

<!-- ─── STYLES ──────────────────────────────────────────── -->
<style>
/* FAB button */
.lf-chat-fab{
  position:fixed;bottom:28px;right:28px;z-index:900;
  width:58px;height:58px;border-radius:50%;
  background:linear-gradient(135deg,#10b981,#06b6d4);
  border:none;cursor:pointer;
  box-shadow:0 4px 20px rgba(16,185,129,.45);
  font-size:1.5rem;
  transition:transform .2s,box-shadow .2s;
  display:flex;align-items:center;justify-content:center;
}
.lf-chat-fab:hover{transform:scale(1.1);box-shadow:0 6px 28px rgba(16,185,129,.55);}
.lf-fab-badge{
  position:absolute;top:-4px;right:-4px;
  width:20px;height:20px;border-radius:50%;
  background:#ef4444;color:#fff;
  font-size:.65rem;font-weight:800;
  display:flex;align-items:center;justify-content:center;
  border:2px solid #0b0f1a;
}

/* Chat panel */
.lf-chat-panel{
  position:fixed;bottom:98px;right:28px;z-index:901;
  width:360px;max-height:520px;
  background:#0d1421;
  border:1px solid #1f2d45;
  border-radius:16px;
  display:none;flex-direction:column;
  box-shadow:0 20px 60px rgba(0,0,0,.5);
  overflow:hidden;
  animation:chatSlideUp .25s ease;
}
.lf-chat-panel.open{display:flex;}
@keyframes chatSlideUp{
  from{opacity:0;transform:translateY(16px);}
  to{opacity:1;transform:translateY(0);}
}

/* Header */
.lf-chat-head{
  display:flex;align-items:center;justify-content:space-between;
  padding:14px 16px;
  background:rgba(16,185,129,.06);
  border-bottom:1px solid #1f2d45;
  flex-shrink:0;
}
.lf-chat-head-left{display:flex;align-items:center;gap:10px;}
.lf-chat-icon{font-size:1.2rem;}
.lf-chat-title{font-family:'Outfit',sans-serif;font-weight:700;font-size:.92rem;color:#f1f5f9;}
.lf-chat-status{font-size:.68rem;color:#4b6080;}
.lf-chat-head-right{display:flex;align-items:center;gap:8px;}
.lf-online-pill{
  display:flex;align-items:center;gap:5px;
  font-size:.72rem;color:#10b981;font-weight:600;
  background:rgba(16,185,129,.1);
  padding:3px 9px;border-radius:20px;
  border:1px solid rgba(16,185,129,.2);
}
.lf-dot{width:7px;height:7px;border-radius:50%;background:#10b981;flex-shrink:0;animation:pulse 2s infinite;}
@keyframes pulse{0%,100%{opacity:1}50%{opacity:.4}}
.lf-close-btn{background:none;border:none;color:#4b6080;cursor:pointer;font-size:1rem;padding:2px 5px;transition:color .2s;}
.lf-close-btn:hover{color:#f1f5f9;}

/* Messages area */
.lf-messages{
  flex:1;overflow-y:auto;
  padding:14px 14px 8px;
  display:flex;flex-direction:column;gap:10px;
  min-height:0;
}
.lf-messages::-webkit-scrollbar{width:4px;}
.lf-messages::-webkit-scrollbar-thumb{background:#1f2d45;border-radius:2px;}

/* System messages */
.lf-sys-msg{
  text-align:center;font-size:.74rem;
  color:#4b6080;padding:6px 0;font-style:italic;
}

/* Message bubbles */
.lf-msg{display:flex;flex-direction:column;max-width:82%;}
.lf-msg.mine{align-self:flex-end;align-items:flex-end;}
.lf-msg.theirs{align-self:flex-start;align-items:flex-start;}

.lf-msg-meta{
  display:flex;align-items:center;gap:5px;
  margin-bottom:3px;
}
.lf-msg-name{font-size:.68rem;font-weight:700;}
.lf-msg.mine    .lf-msg-name{color:#10b981;}
.lf-msg.theirs  .lf-msg-name{color:#06b6d4;}
.lf-msg.instructor .lf-msg-name{color:#f59e0b;}

.lf-inst-tag{
  font-size:.6rem;font-weight:700;
  background:rgba(245,158,11,.15);
  color:#f59e0b;
  border:1px solid rgba(245,158,11,.25);
  padding:1px 5px;border-radius:4px;
}

.lf-msg-bubble{
  padding:9px 12px;border-radius:12px;
  font-size:.84rem;line-height:1.55;
  word-break:break-word;
  font-family:'Nunito',sans-serif;
}
.lf-msg.mine .lf-msg-bubble{
  background:rgba(16,185,129,.15);
  border:1px solid rgba(16,185,129,.25);
  border-bottom-right-radius:3px;
  color:#e2faf3;
}
.lf-msg.theirs .lf-msg-bubble{
  background:#111d2e;
  border:1px solid #1f2d45;
  border-bottom-left-radius:3px;
  color:#e2e8f0;
}
.lf-msg.instructor .lf-msg-bubble{
  border-color:rgba(245,158,11,.3);
  background:rgba(245,158,11,.07);
}
.lf-msg-time{font-size:.62rem;color:#3d5275;margin-top:3px;}

/* Date separator */
.lf-date-sep{
  text-align:center;
  font-size:.68rem;color:#3d5275;
  display:flex;align-items:center;gap:8px;
  margin:4px 0;
}
.lf-date-sep::before,.lf-date-sep::after{
  content:'';flex:1;height:1px;background:#1f2d45;
}

/* Typing indicator */
.lf-typing{
  padding:6px 14px 4px;
  font-size:.74rem;color:#4b6080;
  display:flex;align-items:center;gap:7px;
  flex-shrink:0;
}
.lf-typing-dots span{
  display:inline-block;width:5px;height:5px;
  border-radius:50%;background:#4b6080;
  animation:blink 1.2s infinite;margin-right:2px;
}
.lf-typing-dots span:nth-child(2){animation-delay:.2s;}
.lf-typing-dots span:nth-child(3){animation-delay:.4s;}
@keyframes blink{0%,80%,100%{opacity:0}40%{opacity:1}}

/* Input row */
.lf-input-row{
  display:flex;align-items:center;gap:8px;
  padding:10px 12px 6px;
  border-top:1px solid #1f2d45;
  flex-shrink:0;
}
.lf-inst-badge{font-size:1rem;flex-shrink:0;}
#lfInput{
  flex:1;padding:9px 12px;
  background:#111d2e;
  border:1.5px solid #1f2d45;
  border-radius:9px;
  color:#f1f5f9;
  font-family:'Outfit',sans-serif;font-size:.88rem;
  outline:none;
  transition:border-color .2s;
  resize:none;
}
#lfInput:focus{border-color:#10b981;}
.lf-send-btn{
  width:36px;height:36px;border-radius:9px;
  background:linear-gradient(135deg,#10b981,#06b6d4);
  border:none;color:#fff;font-size:1rem;
  cursor:pointer;transition:opacity .2s,transform .2s;
  display:flex;align-items:center;justify-content:center;
  flex-shrink:0;
}
.lf-send-btn:hover{opacity:.85;transform:scale(1.05);}
.lf-send-btn:disabled{opacity:.4;transform:none;cursor:not-allowed;}

.lf-char-count{
  text-align:right;font-size:.62rem;
  color:#3d5275;padding:0 14px 8px;
  flex-shrink:0;
}

@media(max-width:420px){
  .lf-chat-panel{width:calc(100vw - 24px);right:12px;bottom:90px;}
}
</style>

<!-- ─── SOCKET.IO CLIENT ─────────────────────────────────── -->
<script src="https://cdn.socket.io/4.7.2/socket.io.min.js"></script>

<!-- ─── CHAT LOGIC ─────────────────────────────────────────── -->
<script>
const lfChat = (() => {
  // ── Config ──────────────────────────────────────────────
  const CFG = {
    SERVER:    'http://localhost:3001',
    COURSE_ID: <?= $chat_cid ?>,
    USER_ID:   <?= $chat_uid ?>,
    NAME:      <?= json_encode($chat_name) ?>,
    ROLE:      <?= json_encode($chat_role) ?>
  };

  // ── DOM refs ─────────────────────────────────────────────
  const panel     = document.getElementById('chatPanel');
  const msgBox    = document.getElementById('lfMessages');
  const input     = document.getElementById('lfInput');
  const badge     = document.getElementById('chatBadge');
  const status    = document.getElementById('chatStatus');
  const onlineEl  = document.getElementById('onlineCount');
  const typingEl  = document.getElementById('typingIndicator');
  const typingName= document.getElementById('typingName');
  const charCount = document.getElementById('charCount');
  const sendBtn   = document.getElementById('sendBtn');

  let socket        = null;
  let isOpen        = false;
  let unread        = 0;
  let typingTimer   = null;
  let isTyping      = false;
  let lastDateLabel = '';

  // ── Helpers ──────────────────────────────────────────────
  function esc(s) {
    return String(s)
      .replace(/&/g,'&amp;').replace(/</g,'&lt;')
      .replace(/>/g,'&gt;').replace(/"/g,'&quot;');
  }

  function fmtTime(iso) {
    const d = new Date(iso);
    return d.toLocaleTimeString('en-IN', { hour:'2-digit', minute:'2-digit' });
  }

  function fmtDate(iso) {
    const d   = new Date(iso);
    const now = new Date();
    if (d.toDateString() === now.toDateString()) return 'Today';
    const yest = new Date(now); yest.setDate(now.getDate()-1);
    if (d.toDateString() === yest.toDateString()) return 'Yesterday';
    return d.toLocaleDateString('en-IN', { day:'2-digit', month:'short', year:'numeric' });
  }

  function scrollBottom(smooth = false) {
    msgBox.scrollTo({ top: msgBox.scrollHeight, behavior: smooth ? 'smooth' : 'instant' });
  }

  function setStatus(text, ok = true) {
    status.textContent  = text;
    status.style.color  = ok ? '#10b981' : '#f87171';
  }

  // ── Render a single message bubble ──────────────────────
  function renderMsg(data, isMe) {
    const isInst = data.sender_role === 'instructor';
    const dateLabel = fmtDate(data.created_at);

    // Insert date separator if new day
    if (dateLabel !== lastDateLabel) {
      lastDateLabel = dateLabel;
      const sep = document.createElement('div');
      sep.className   = 'lf-date-sep';
      sep.textContent = dateLabel;
      msgBox.appendChild(sep);
    }

    const div   = document.createElement('div');
    const cls   = ['lf-msg', isMe ? 'mine' : 'theirs', isInst ? 'instructor' : ''].join(' ').trim();
    div.className = cls;

    div.innerHTML = `
      ${!isMe ? `
      <div class="lf-msg-meta">
        <span class="lf-msg-name">${isInst ? '🎓 ' : ''}${esc(data.sender_name)}</span>
        ${isInst ? '<span class="lf-inst-tag">Instructor</span>' : ''}
      </div>` : ''}
      <div class="lf-msg-bubble">${esc(data.message)}</div>
      <div class="lf-msg-time">${fmtTime(data.created_at)}${isMe ? ' ✓' : ''}</div>
    `;
    msgBox.appendChild(div);
  }

  function sysMsg(text) {
    const d = document.createElement('div');
    d.className   = 'lf-sys-msg';
    d.textContent = text;
    msgBox.appendChild(d);
  }

  // ── Load history from REST ───────────────────────────────
  async function loadHistory() {
    msgBox.innerHTML = '<div class="lf-sys-msg">⏳ Loading messages...</div>';
    try {
      const res  = await fetch(`${CFG.SERVER}/messages/${CFG.COURSE_ID}`);
      const data = await res.json();

      msgBox.innerHTML = '';
      lastDateLabel    = '';

      if (!data.messages || data.messages.length === 0) {
        sysMsg('No messages yet — be the first to say hello! 👋');
      } else {
        data.messages.forEach(m => renderMsg(m, m.sender_id == CFG.USER_ID));
      }
      scrollBottom();
    } catch {
      msgBox.innerHTML = '';
      sysMsg('⚠️ Chat server offline. Start Node.js server to enable chat.');
      setStatus('Offline', false);
    }
  }

  // ── Socket.io connection ─────────────────────────────────
  function connect() {
    socket = io(CFG.SERVER, {
      transports:      ['websocket', 'polling'],
      reconnection:    true,
      reconnectionDelay: 2000,
      reconnectionAttempts: 10
    });

    socket.on('connect', () => {
      setStatus('Connected ●');
      socket.emit('join_course', {
        course_id: CFG.COURSE_ID,
        user_id:   CFG.USER_ID,
        name:      CFG.NAME,
        role:      CFG.ROLE
      });
    });

    socket.on('room_info', ({ online }) => {
      onlineEl.textContent = online;
    });

    socket.on('receive_message', (data) => {
      renderMsg(data, data.sender_id == CFG.USER_ID);
      scrollBottom(true);

      // Unread badge if panel is closed
      if (!isOpen) {
        unread++;
        badge.textContent = unread > 9 ? '9+' : unread;
        badge.style.display = 'flex';
      }
    });

    socket.on('user_joined', ({ name, online }) => {
      sysMsg(`${name} joined the chat`);
      onlineEl.textContent = online;
      scrollBottom(true);
    });

    socket.on('user_left', ({ name, online }) => {
      sysMsg(`${name} left`);
      onlineEl.textContent = online;
    });

    socket.on('user_typing', ({ name }) => {
      typingName.textContent = name;
      typingEl.style.display = 'flex';
      clearTimeout(typingEl._timer);
      typingEl._timer = setTimeout(() => { typingEl.style.display='none'; }, 3000);
    });

    socket.on('user_stop_typing', () => {
      typingEl.style.display = 'none';
    });

    socket.on('disconnect', () => setStatus('Reconnecting...', false));
    socket.on('connect_error', () => setStatus('Offline', false));
  }

  // ── Public: send a message ───────────────────────────────
  function send() {
    const msg = input.value.trim();
    if (!msg || !socket?.connected) {
      if (!socket?.connected) setStatus('Not connected', false);
      return;
    }
    socket.emit('send_message', { course_id: CFG.COURSE_ID, message: msg });
    input.value = '';
    charCount.textContent = '0 / 500';

    // Stop typing
    if (isTyping) {
      socket.emit('stop_typing', { course_id: CFG.COURSE_ID });
      isTyping = false;
    }
  }

  // ── Typing indicator debounce ────────────────────────────
  function onTyping() {
    const len = input.value.length;
    charCount.textContent = `${len} / 500`;
    charCount.style.color = len > 450 ? '#f87171' : '#3d5275';

    if (!socket?.connected) return;
    if (!isTyping) {
      isTyping = true;
      socket.emit('typing', { course_id: CFG.COURSE_ID });
    }
    clearTimeout(typingTimer);
    typingTimer = setTimeout(() => {
      if (isTyping) {
        isTyping = false;
        socket.emit('stop_typing', { course_id: CFG.COURSE_ID });
      }
    }, 2000);
  }

  // ── Toggle panel ─────────────────────────────────────────
  function toggle() {
    isOpen = !isOpen;
    panel.classList.toggle('open', isOpen);

    if (isOpen) {
      // Reset unread
      unread = 0;
      badge.style.display = 'none';
      // Connect on first open
      if (!socket) {
        connect();
        loadHistory();
      }
      setTimeout(() => { input.focus(); scrollBottom(); }, 100);
    }
  }

  // Expose public API
  return { toggle, send, onTyping };
})();
</script>