/**
 * LearnForge — PM2 Ecosystem Config
 *
 * USAGE:
 *   pm2 start ecosystem.config.js
 *   pm2 save
 *   pm2 startup   ← follow the printed command to auto-start on reboot
 *
 * Place this file in: C:\xampp\htdocs\skill-academy\chat\
 */

module.exports = {
  apps: [
    {
      name:         'learnforge-chat',
      script:       './server.js',
      cwd:          './',

      // ── Restart behaviour ──
      watch:         false,          // set true in dev to auto-restart on file change
      max_restarts:  10,
      min_uptime:    '5s',
      restart_delay: 2000,

      // ── Logging ──
      out_file:     './logs/chat-out.log',
      error_file:   './logs/chat-err.log',
      log_date_format: 'YYYY-MM-DD HH:mm:ss',
      merge_logs:   true,

      // ── Environment ──
      env: {
        NODE_ENV:      'production',
        CHAT_PORT:     3001,
        DB_HOST:       'localhost',
        DB_PORT:       3307,
        DB_USER:       'root',
        DB_PASS:       '',
        DB_NAME:       'skill_academy',
        ALLOWED_ORIGIN:'http://localhost',
        HISTORY_LIMIT: 80
      }
    }
  ]
};