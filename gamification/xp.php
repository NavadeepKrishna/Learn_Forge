<?php
/**
 * LearnForge — Gamification Engine (XP, Badges, Levels, Leaderboard)
 *
 * HOW TO USE:
 *   include_once '../gamification/xp.php';
 *
 *   // Award XP when student enrolls:
 *   XP::award($conn, $user_id, XP::ENROLL_XP, 'Enrolled in ' . $course_title);
 *
 *   // Award XP when course completed:
 *   XP::award($conn, $user_id, XP::COMPLETE_XP, 'Completed ' . $course_title);
 *
 *   // Get leaderboard:
 *   $board = XP::leaderboard($conn, 10);
 *
 *   // Get user XP + badges:
 *   $data   = XP::getUser($conn, $user_id);
 *   $badges = XP::getUserBadges($conn, $user_id);
 */

class XP {

    // ── XP award amounts ─────────────────────────────────
    const ENROLL_XP      = 10;
    const PROGRESS_25    = 15;
    const PROGRESS_50    = 15;
    const PROGRESS_75    = 15;
    const COMPLETE_XP    = 100;
    const QUIZ_PASS_XP   = 30;
    const QUIZ_PERFECT   = 50;
    const DAILY_LOGIN_XP = 5;

    // ── Level thresholds ─────────────────────────────────
    const LEVELS = [
        1  => 0,
        2  => 100,
        3  => 250,
        4  => 500,
        5  => 900,
        6  => 1400,
        7  => 2000,
        8  => 2800,
        9  => 3800,
        10 => 5000,
    ];

    const LEVEL_NAMES = [
        1  => 'Beginner',
        2  => 'Explorer',
        3  => 'Learner',
        4  => 'Achiever',
        5  => 'Scholar',
        6  => 'Expert',
        7  => 'Master',
        8  => 'Champion',
        9  => 'Legend',
        10 => 'Elite',
    ];

    /**
     * Award XP to a user and auto-check badges.
     */
    public static function award($conn, $user_id, $xp_amount, $reason = '') {
        // Upsert XP row
        $stmt = $conn->prepare("
            INSERT INTO user_xp (user_id, xp)
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE xp = xp + VALUES(xp), updated_at = NOW()
        ");
        $stmt->bind_param("ii", $user_id, $xp_amount);
        $stmt->execute();

        // Log the XP event
        $log = $conn->prepare("INSERT INTO xp_log (user_id, xp_earned, reason) VALUES (?,?,?)");
        $log->bind_param("iis", $user_id, $xp_amount, $reason);
        $log->execute();

        // Recalculate level
        self::updateLevel($conn, $user_id);

        // Auto-award any unlocked badges
        self::checkBadges($conn, $user_id);
    }

    /**
     * Get a user's XP and level data.
     */
    public static function getUser($conn, $user_id) {
        $stmt = $conn->prepare("SELECT xp, level FROM user_xp WHERE user_id = ?");
        $stmt->bind_param("i", $user_id); $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc() ?? ['xp' => 0, 'level' => 1];

        $xp          = $row['xp'];
        $level       = $row['level'];
        $next        = self::LEVELS[$level + 1] ?? 5000;
        $curr_start  = self::LEVELS[$level] ?? 0;
        $pct         = $level >= 10 ? 100 : round(($xp - $curr_start) / ($next - $curr_start) * 100);

        return [
            'xp'         => $xp,
            'level'      => $level,
            'level_name' => self::LEVEL_NAMES[$level] ?? 'Elite',
            'next_xp'    => $next,
            'xp_pct'     => max(0, min(100, $pct)),
            'xp_to_next' => max(0, $next - $xp),
        ];
    }

    /**
     * Recalculate and save level.
     */
    private static function updateLevel($conn, $user_id) {
        $r = $conn->prepare("SELECT xp FROM user_xp WHERE user_id = ?");
        $r->bind_param("i", $user_id); $r->execute();
        $xp = $r->get_result()->fetch_assoc()['xp'] ?? 0;

        $level = 1;
        foreach (self::LEVELS as $lvl => $req) {
            if ($xp >= $req) $level = $lvl;
        }

        $u = $conn->prepare("UPDATE user_xp SET level = ? WHERE user_id = ?");
        $u->bind_param("ii", $level, $user_id); $u->execute();
    }

    /**
     * Check and award any new badges the user qualifies for.
     */
    public static function checkBadges($conn, $user_id) {
        // Check if badges table exists first
        $t = $conn->query("SHOW TABLES LIKE 'badges'");
        if (!$t || $t->num_rows === 0) return;

        $xpData    = self::getUser($conn, $user_id);
        $xp        = $xpData['xp'];

        // Count completed courses
        $cr = $conn->prepare("SELECT COUNT(*) AS c FROM course_progress WHERE user_id = ? AND completed = 1");
        $cr->bind_param("i", $user_id); $cr->execute();
        $completed = $cr->get_result()->fetch_assoc()['c'] ?? 0;

        // Count enrollments
        $er = $conn->prepare("SELECT COUNT(*) AS c FROM enrollments WHERE user_id = ?");
        $er->bind_param("i", $user_id); $er->execute();
        $enrolled = $er->get_result()->fetch_assoc()['c'] ?? 0;

        // Perfect quiz count
        $qr = $conn->prepare("SELECT COUNT(*) AS c FROM quiz_attempts WHERE user_id = ? AND percentage = 100");
        $qr->bind_param("i", $user_id); $qr->execute();
        $perfect = $qr->get_result()->fetch_assoc()['c'] ?? 0;

        $badges = $conn->query("SELECT * FROM badges")->fetch_all(MYSQLI_ASSOC);
        foreach ($badges as $b) {
            // Skip if already has it
            $has = $conn->prepare("SELECT id FROM user_badges WHERE user_id = ? AND badge_id = ?");
            $has->bind_param("ii", $user_id, $b['id']); $has->execute();
            if ($has->get_result()->num_rows > 0) continue;

            $earn = false;
            switch ($b['condition_type']) {
                case 'courses_enrolled':  $earn = $enrolled >= 1;   break;
                case 'courses_completed':
                    if (str_contains($b['name'], 'Quick'))     $earn = $completed >= 1;
                    if (str_contains($b['name'], 'Knowledge')) $earn = $completed >= 3;
                    if (str_contains($b['name'], 'Champion'))  $earn = $completed >= 5;
                    break;
                case 'xp_reached':    $earn = $xp >= $b['xp_required']; break;
                case 'quiz_perfect':  $earn = $perfect >= 1;            break;
            }

            if ($earn) {
                $ins = $conn->prepare("INSERT IGNORE INTO user_badges (user_id, badge_id) VALUES (?,?)");
                $ins->bind_param("ii", $user_id, $b['id']); $ins->execute();
            }
        }
    }

    /**
     * Get leaderboard — top N students by XP.
     */
    public static function leaderboard($conn, $limit = 10) {
        $stmt = $conn->prepare("
            SELECT u.id, u.name,
                   COALESCE(ux.xp, 0)   AS xp,
                   COALESCE(ux.level, 1) AS level,
                   (SELECT COUNT(*) FROM course_progress cp WHERE cp.user_id = u.id AND cp.completed = 1) AS courses_done,
                   (SELECT COUNT(*) FROM user_badges ub WHERE ub.user_id = u.id) AS badges_count
            FROM users u
            LEFT JOIN user_xp ux ON ux.user_id = u.id
            WHERE u.role = 'student' AND (u.status IS NULL OR u.status = 'active')
            ORDER BY xp DESC, courses_done DESC
            LIMIT ?
        ");
        $stmt->bind_param("i", $limit); $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Get all badges a user has earned.
     */
    public static function getUserBadges($conn, $user_id) {
        $stmt = $conn->prepare("
            SELECT b.*, ub.earned_at
            FROM user_badges ub
            JOIN badges b ON b.id = ub.badge_id
            WHERE ub.user_id = ?
            ORDER BY ub.earned_at DESC
        ");
        $stmt->bind_param("i", $user_id); $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /**
     * Get XP log history for a user.
     */
    public static function getLog($conn, $user_id, $limit = 10) {
        $stmt = $conn->prepare("
            SELECT xp_earned, reason, created_at
            FROM xp_log WHERE user_id = ?
            ORDER BY created_at DESC LIMIT ?
        ");
        $stmt->bind_param("ii", $user_id, $limit); $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }
}