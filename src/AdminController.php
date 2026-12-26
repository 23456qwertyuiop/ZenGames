<?php
declare(strict_types=1);

final class AdminController
{
    private static function requireAdmin(): array
    {
        $user = current_user();
        if ($user === null) {
            redirect_to('/auth/start?next=%2Fadmin', 302);
        }
        if (!is_admin($user)) {
            render_error(403, '需要管理员权限', '只有 ZenGames 管理员可访问管理后台。');
        }
        return $user;
    }

    public static function dashboard(): never
    {
        $admin = self::requireAdmin();
        GameService::enforceWeeklyRatingPolicy(true);

        $tab = (string) ($_GET['tab'] ?? 'games');
        if (!in_array($tab, ['games', 'users', 'databases', 'ranked', 'logs'], true)) {
            $tab = 'games';
        }

        $pdo = db();
        $stats = [
            'published' => (int) $pdo->query("SELECT COUNT(*) FROM games WHERE status = 'published'")->fetchColumn(),
            'takedown' => (int) $pdo->query("SELECT COUNT(*) FROM games WHERE status = 'takedown'")->fetchColumn(),
            'total_games' => (int) $pdo->query('SELECT COUNT(*) FROM games')->fetchColumn(),
            'ratings' => (int) $pdo->query('SELECT COUNT(*) FROM game_ratings')->fetchColumn(),
            'users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'plays' => (int) $pdo->query('SELECT COALESCE(SUM(play_count), 0) FROM games')->fetchColumn(),
            'kv_rows' => (int) $pdo->query('SELECT COUNT(*) FROM dev_kv_store')->fetchColumn(),
            'col_rows' => (int) $pdo->query('SELECT COUNT(*) FROM dev_collections')->fetchColumn(),
            'lb_rows' => (int) $pdo->query('SELECT COUNT(*) FROM dev_leaderboards')->fetchColumn(),
        ];

        $allGames = [];
        $allUsers = [];
        $dbSummary = [];
        $seasons = [];
        $auditLogs = [];

        if ($tab === 'games') {
            $allGames = $pdo->query(
                'SELECT g.id, g.slug, g.title, g.engine_mode, g.category, g.status, g.is_featured, g.is_official,
                        g.play_count, g.like_count, g.rating_avg, g.rating_count, g.published_at, g.review_note, g.updated_at,
                        u.display_name AS author_name
                 FROM games g JOIN users u ON u.id = g.author_id
                 ORDER BY g.updated_at DESC LIMIT 120'
            )->fetchAll();
            $weeklyMap = GameService::weeklyRatingMap($allGames);
            foreach ($allGames as &$row) {
                $gid = (int) $row['id'];
                $row['rating_avg'] = round((float) ($row['rating_avg'] ?? 0), 1);
                $row['rating_count'] = (int) ($row['rating_count'] ?? 0);
                $row['weekly_rating_avg'] = $weeklyMap[$gid]['avg'] ?? 0.0;
                $row['weekly_rating_count'] = $weeklyMap[$gid]['count'] ?? 0;
            }
            unset($row);
        } elseif ($tab === 'users') {
            $allUsers = $pdo->query(
                'SELECT u.*, (SELECT COUNT(*) FROM games g WHERE g.author_id = u.id) AS game_count
                 FROM users u ORDER BY u.id DESC LIMIT 100'
            )->fetchAll();
        } elseif ($tab === 'databases') {
            $dbSummary = $pdo->query(
                'SELECT g.id, g.slug, g.title, g.db_quota_kb, u.display_name AS author_name,
                        (SELECT COUNT(*) FROM dev_kv_store k WHERE k.game_id = g.id) AS kv_cnt,
                        (SELECT COUNT(*) FROM dev_collections c WHERE c.game_id = g.id) AS col_cnt,
                        (SELECT COUNT(*) FROM dev_leaderboards l WHERE l.game_id = g.id) AS lb_cnt
                 FROM games g JOIN users u ON u.id = g.author_id
                 ORDER BY (kv_cnt + col_cnt + lb_cnt) DESC, g.id DESC LIMIT 80'
            )->fetchAll();
            foreach ($dbSummary as &$row) {
                $row['used_bytes'] = GameService::dbUsageBytes((int) $row['id']);
            }
            unset($row);
        } elseif ($tab === 'ranked') {
            $seasons = $pdo->query(
                'SELECT s.*,
                        (SELECT COUNT(*) FROM ranked_matches m WHERE m.season_id = s.id) AS match_cnt,
                        (SELECT COUNT(*) FROM ranked_profiles p WHERE p.season_id = s.id AND p.matches_played > 0) AS player_cnt
                 FROM ranked_seasons s ORDER BY s.id DESC LIMIT 20'
            )->fetchAll();
        } elseif ($tab === 'logs') {
            $auditLogs = $pdo->query(
                'SELECT a.*, u.display_name AS actor_name
                 FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id
                 ORDER BY a.id DESC LIMIT 100'
            )->fetchAll();
        }

        render('admin', [
            'title' => '管理后台 · ' . site_name(),
            'admin' => $admin,
            'tab' => $tab,
            'stats' => $stats,
            'allGames' => $allGames,
            'allUsers' => $allUsers,
            'dbSummary' => $dbSummary,
            'seasons' => $seasons,
            'auditLogs' => $auditLogs,
            'nav' => 'admin',
        ]);
    }

    public static function gameAction(): never
    {
        if (!csrf_valid()) {
            render_error(419, '页面已过期', '表单校验失败，请重试。');
        }
        $admin = self::requireAdmin();
        $gameId = (int) ($_POST['game_id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        $game = GameService::findById($gameId);
        if ($game === null) {
            flash_set('error', '游戏不存在');
            redirect_to('/admin?tab=games', 303);
        }

        $pdo = db();
        $now = utc_now();
        if ($action === 'toggle_feature') {
            $next = (int) $game['is_featured'] === 1 ? 0 : 1;
            $pdo->prepare('UPDATE games SET is_featured = ?, updated_at = ? WHERE id = ?')->execute([$next, $now, $gameId]);
            zg_audit((int) $admin['id'], 'admin_feature', 'game', (string) $gameId, 'featured=' . $next);
            flash_set('success', $next === 1 ? '已设为精选推荐' : '已取消精选');
        } elseif ($action === 'takedown') {
            $pdo->prepare("UPDATE games SET status = 'takedown', review_note = '管理员已下架该作品', updated_at = ? WHERE id = ?")
                ->execute([$now, $gameId]);
            zg_audit((int) $admin['id'], 'admin_takedown', 'game', (string) $gameId, $game['title']);
            flash_set('success', '已下架：' . $game['title']);
        } elseif ($action === 'publish') {
            $pdo->prepare(
                "UPDATE games SET status = 'published', published_scene_json = COALESCE(published_scene_json, scene_json), review_note = '', published_at = ?, updated_at = ? WHERE id = ?"
            )->execute([$now, $now, $gameId]);
            zg_audit((int) $admin['id'], 'admin_republish', 'game', (string) $gameId, $game['title']);
            flash_set('success', '已恢复上架：' . $game['title']);
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM games WHERE id = ?')->execute([$gameId]);
            zg_audit((int) $admin['id'], 'admin_delete_game', 'game', (string) $gameId, $game['title']);
            flash_set('success', '已永久删除作品：' . $game['title']);
        } elseif ($action === 'quota') {
            $quotaKb = max(256, min(65536, (int) ($_POST['db_quota_kb'] ?? 2048)));
            $pdo->prepare('UPDATE games SET db_quota_kb = ?, updated_at = ? WHERE id = ?')->execute([$quotaKb, $now, $gameId]);
            zg_audit((int) $admin['id'], 'admin_quota', 'game', (string) $gameId, 'quota_kb=' . $quotaKb);
            flash_set('success', '已更新数据库配额为 ' . $quotaKb . ' KB');
            redirect_to('/admin?tab=databases', 303);
        }

        redirect_to('/admin?tab=games', 303);
    }

    public static function userAction(): never
    {
        if (!csrf_valid()) {
            render_error(419, '页面已过期', '表单校验失败，请重试。');
        }
        $admin = self::requireAdmin();
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        if ($targetId <= 0 || $targetId === (int) $admin['id']) {
            flash_set('error', '不能修改当前登录管理员自身状态');
            redirect_to('/admin?tab=users', 303);
        }
        $pdo = db();
        $now = utc_now();
        if ($action === 'toggle_admin') {
            $role = (string) $pdo->query("SELECT role FROM users WHERE id = {$targetId}")->fetchColumn();
            $next = $role === 'admin' ? 'user' : 'admin';
            $pdo->prepare('UPDATE users SET role = ?, updated_at = ? WHERE id = ?')->execute([$next, $now, $targetId]);
            zg_audit((int) $admin['id'], 'admin_role', 'user', (string) $targetId, 'role=' . $next);
            flash_set('success', '已更新用户角色为 ' . $next);
        } elseif ($action === 'toggle_ban') {
            $banned = (int) $pdo->query("SELECT is_banned FROM users WHERE id = {$targetId}")->fetchColumn();
            $next = $banned === 1 ? 0 : 1;
            $pdo->prepare('UPDATE users SET is_banned = ?, updated_at = ? WHERE id = ?')->execute([$next, $now, $targetId]);
            zg_audit((int) $admin['id'], 'admin_ban', 'user', (string) $targetId, 'banned=' . $next);
            flash_set('success', $next === 1 ? '已封禁该用户' : '已解除封禁');
        }
        redirect_to('/admin?tab=users', 303);
    }
}
