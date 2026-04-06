/**
 * ╔══════════════════════════════════════════════════════════╗
 *  LearnForge — Real-Time Chat Microservice
 *  Stack : Node.js + Express + Socket.io + MySQL2
 *  Port  : 3001 (configurable via .env)
 * ╚══════════════════════════════════════════════════════════╝
 *
 *  QUICK START:
 *  ─────────────────────────────────────────────────────────
 *  1.  Place this folder at:  C:\xampp\htdocs\skill-academy\chat\
 *  2.  Open CMD in that folder and run:
 *        npm install
 *        node server.js
 *  3.  You should see:  ✅ LearnForge Chat running on :3001
 *
 *  PM2 (keeps server alive permanently):
 *  ─────────────────────────────────────────────────────────
 *  npm install -g pm2
 *  pm2 start server.js --name learnforge-chat
 *  pm2 save
 *  pm2 startup          ← follow the printed command
 *
 *  PM2 useful commands:
 *    pm2 list            → see all running apps
 *    pm2 logs learnforge-chat  → live logs
 *    pm2 restart learnforge-chat
 *    pm2 stop learnforge-chat
 */

'use strict';
require('dotenv').config();

const express    = require('express');
const http       = require('http');
const { Server } = require('socket.io');
const mysql      = require('mysql2/promise');
const cors       = require('cors');

// ─── Config ────────────────────────────────────────────────
const PORT           = parseInt(process.env.CHAT_PORT)   || 3001;
const ALLOWED_ORIGIN = process.env.ALLOWED_ORIGIN        || 'http://localhost';
const HISTORY_LIMIT  = parseInt(process.env.HISTORY_LIMIT) || 80;

// ─── Express + HTTP server ──────────────────────────────────
const app    = express();
const server = http.createServer(app);

app.use(cors({ origin: ALLOWED_ORIGIN }));
app.use(express.json());

// ─── Socket.io ─────────────────────────────────────────────
const io = new Server(server, {
    cors: {
        origin:  ALLOWED_ORIGIN,
        methods: ['GET', 'POST']
    },
    pingTimeout:  20000,
    pingInterval: 10000
});

// ─── MySQL connection pool ──────────────────────────────────
let db;
(async () => {
    try {
        db = await mysql.createPool({
            host:               process.env.DB_HOST || 'localhost',
            port:               parseInt(process.env.DB_PORT) || 3307,
            user:               process.env.DB_USER || 'root',
            password:           process.env.DB_PASS || '',
            database:           process.env.DB_NAME || 'skill_academy',
            waitForConnections: true,
            connectionLimit:    10,
            queueLimit:         0
        });
        // Test connection
        await db.execute('SELECT 1');
        console.log('✅ MySQL connected');
    } catch (err) {
        console.error('❌ MySQL connection failed:', err.message);
        console.error('   Check DB_PORT in .env — XAMPP usually uses 3307');
        process.exit(1);
    }
})();

// ─── Helper: save message to DB ────────────────────────────
async function saveMessage({ course_id, sender_id, sender_name, sender_role, message }) {
    try {
        await db.execute(
            `INSERT INTO chat_messages
             (course_id, sender_id, sender_name, sender_role, message)
             VALUES (?, ?, ?, ?, ?)`,
            [course_id, sender_id, sender_name, sender_role, message]
        );
    } catch (e) {
        console.error('[DB] saveMessage failed:', e.message);
    }
}

// ─── Helper: sanitize message ──────────────────────────────
function sanitize(str, maxLen = 1000) {
    if (typeof str !== 'string') return '';
    return str.replace(/<[^>]*>/g, '').trim().substring(0, maxLen);
}

// ─── Track online users per room ───────────────────────────
const roomUsers = {}; // { 'course_3': { socketId: { name, role } } }

function getRoomCount(room) {
    return Object.keys(roomUsers[room] || {}).length;
}

// ══════════════════════════════════════════════════════════
//  REST ENDPOINTS (called by PHP to fetch history)
// ══════════════════════════════════════════════════════════

// GET /messages/:course_id  → fetch message history
app.get('/messages/:course_id', async (req, res) => {
    const cid = parseInt(req.params.course_id);
    if (!cid || isNaN(cid)) return res.status(400).json({ error: 'Invalid course_id' });

    try {
        const [rows] = await db.execute(
            `SELECT id, sender_id, sender_name, sender_role, message,
                    DATE_FORMAT(created_at, '%Y-%m-%dT%H:%i:%sZ') AS created_at
             FROM chat_messages
             WHERE course_id = ?
             ORDER BY created_at ASC
             LIMIT ?`,
            [cid, HISTORY_LIMIT]
        );
        res.json({ success: true, messages: rows });
    } catch (e) {
        res.status(500).json({ error: e.message });
    }
});

// GET /online/:course_id  → who is online in a course room
app.get('/online/:course_id', (req, res) => {
    const room  = `course_${req.params.course_id}`;
    const users = Object.values(roomUsers[room] || {});
    res.json({ online: users.length, users });
});

// GET /health  → PM2 / uptime monitor ping
app.get('/health', (_, res) => res.json({ status: 'ok', uptime: process.uptime() }));

// ══════════════════════════════════════════════════════════
//  SOCKET.IO EVENTS
// ══════════════════════════════════════════════════════════
io.on('connection', (socket) => {
    console.log(`[Socket] Connected: ${socket.id}`);

    // ── join_course ────────────────────────────────────────
    // Payload: { course_id, user_id, name, role }
    socket.on('join_course', ({ course_id, user_id, name, role }) => {
        if (!course_id || !user_id) return;

        const room = `course_${course_id}`;

        // Leave any previous room
        if (socket._room) {
            socket.leave(socket._room);
            if (roomUsers[socket._room]) {
                delete roomUsers[socket._room][socket.id];
                io.to(socket._room).emit('user_left', {
                    name: socket._userData?.name,
                    online: getRoomCount(socket._room)
                });
            }
        }

        // Join new room
        socket.join(room);
        socket._room     = room;
        socket._userData = { user_id, name, role, course_id };

        if (!roomUsers[room]) roomUsers[room] = {};
        roomUsers[room][socket.id] = { name, role };

        const count = getRoomCount(room);

        // Tell the room someone joined
        socket.to(room).emit('user_joined', { name, role, online: count });

        // Tell the joining socket their own online count
        socket.emit('room_info', { online: count });

        console.log(`[Room] ${name} (${role}) joined ${room} — ${count} online`);
    });

    // ── send_message ───────────────────────────────────────
    // Payload: { course_id, message }
    socket.on('send_message', async ({ course_id, message }) => {
        const { user_id, name, role } = socket._userData || {};
        if (!user_id || !course_id || !message) return;

        const clean = sanitize(message);
        if (!clean) return;

        const room = `course_${course_id}`;
        const now  = new Date().toISOString();

        // Save to MySQL
        await saveMessage({ course_id, sender_id: user_id, sender_name: name, sender_role: role, message: clean });

        // Broadcast to everyone in room INCLUDING sender
        io.to(room).emit('receive_message', {
            sender_id:   user_id,
            sender_name: name,
            sender_role: role,
            message:     clean,
            created_at:  now
        });
    });

    // ── typing indicator ────────────────────────────────────
    socket.on('typing', ({ course_id }) => {
        const { name, role } = socket._userData || {};
        if (!name) return;
        socket.to(`course_${course_id}`).emit('user_typing', { name, role });
    });

    socket.on('stop_typing', ({ course_id }) => {
        socket.to(`course_${course_id}`).emit('user_stop_typing');
    });

    // ── disconnect ─────────────────────────────────────────
    socket.on('disconnect', () => {
        const room = socket._room;
        const name = socket._userData?.name;

        if (room && roomUsers[room]) {
            delete roomUsers[room][socket.id];
            const count = getRoomCount(room);
            if (name) {
                io.to(room).emit('user_left', { name, online: count });
            }
        }
        console.log(`[Socket] Disconnected: ${socket.id}`);
    });
});

// ─── Start ─────────────────────────────────────────────────
server.listen(PORT, () => {
    console.log(`
╔══════════════════════════════════════════╗
║  🔥 LearnForge Chat Server               ║
║  Port    : ${PORT}                          ║
║  DB      : ${process.env.DB_NAME || 'skill_academy'}                   ║
║  Origin  : ${ALLOWED_ORIGIN}          ║
╚══════════════════════════════════════════╝
    `);
});