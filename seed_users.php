-- ============================================================
--  SKILL ACADEMY — phpMyAdmin Seed
--  Instructions:
--  1. Open phpMyAdmin → click skill_academy database
--  2. Click SQL tab at top
--  3. Paste ALL this code and click Go
--
--  IMPORTANT: After running this SQL, ALSO run seed_users.php
--  in your browser because PHP needs to generate correct
--  password hashes. The hashes below are placeholders.
--  OR use seed_users.php only — it does everything.
-- ============================================================

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE enrollments;
TRUNCATE TABLE courses;
TRUNCATE TABLE users;
SET FOREIGN_KEY_CHECKS = 1;

-- Add missing columns if not exist
ALTER TABLE users ADD COLUMN IF NOT EXISTS last_seen  TIMESTAMP NULL DEFAULT NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS is_online  TINYINT(1) DEFAULT 0;
ALTER TABLE users ADD COLUMN IF NOT EXISTS status     VARCHAR(20) DEFAULT 'active';

-- ── VERIFY TABLES EXIST ──
CREATE TABLE IF NOT EXISTS enrollments (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NOT NULL,
    course_id  INT NOT NULL,
    UNIQUE KEY unique_enrollment (user_id, course_id)
);

CREATE TABLE IF NOT EXISTS admins (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    username   VARCHAR(100) NOT NULL UNIQUE,
    email      VARCHAR(150) NOT NULL UNIQUE,
    password   VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS admin_logs (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    admin_id   INT NOT NULL,
    action     VARCHAR(255) NOT NULL,
    target     VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- ══════════════════════════════════════════════════
-- NOTE: After running this, open your browser and go to:
-- http://localhost/skill-academy/seed_users.php
-- This will insert users WITH correct password hashes.
-- ══════════════════════════════════════════════════

-- Quick reference of what seed_users.php will create:
-- ┌─────────────────────────────────────────────────────────────────┐
-- │ INSTRUCTORS (Password: Instructor@123)                          │
-- │  1. Arjun Sharma      arjun.sharma@skillacademy.com             │
-- │  2. Priya Nair        priya.nair@skillacademy.com               │
-- │  3. Rahul Verma       rahul.verma@skillacademy.com              │
-- │  4. Sneha Iyer        sneha.iyer@skillacademy.com               │
-- │  5. Karthik Rajan     karthik.rajan@skillacademy.com            │
-- ├─────────────────────────────────────────────────────────────────┤
-- │ STUDENTS (Password: Student@123)                                │
-- │  6. Aditya Kumar      aditya.kumar@gmail.com                    │
-- │  7. Meena Rajesh      meena.rajesh@gmail.com                    │
-- │  8. Vikram Singh      vikram.singh@gmail.com                    │
-- │  9. Divya Menon       divya.menon@gmail.com                     │
-- │ 10. Rohan Gupta       rohan.gupta@gmail.com                     │
-- │ 11. Anjali Patel      anjali.patel@gmail.com                    │
-- │ 12. Suresh Babu       suresh.babu@gmail.com                     │
-- │ 13. Lakshmi Devi      lakshmi.devi@gmail.com                    │
-- │ 14. Nikhil Reddy      nikhil.reddy@gmail.com                    │
-- │ 15. Pooja Krishnan    pooja.krishnan@gmail.com                  │
-- │ 16. Sanjay Mehta      sanjay.mehta@gmail.com                    │
-- │ 17. Deepa Nambiar     deepa.nambiar@gmail.com                   │
-- │ 18. Ravi Shankar      ravi.shankar@gmail.com                    │
-- │ 19. Kavitha Pillai    kavitha.pillai@gmail.com                  │
-- │ 20. Arun Balaji       arun.balaji@gmail.com                     │
-- ├─────────────────────────────────────────────────────────────────┤
-- │ ADMIN (Password: Admin@12345)                                   │
-- │     admin@skillacademy.com                                      │
-- └─────────────────────────────────────────────────────────────────┘-+