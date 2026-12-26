<?php
declare(strict_types=1);

/**
 * 好友系统与好友开黑联机邀请控制器
 */
final class FriendController
{
    private const ONLINE_WINDOW_MS = 45000;
    private const INVITE_TTL_MS = 180000;

    private static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    private static function requireAuthUser(): array
    {
        $user = current_user();
        if ($user === null) {
            json_response(['ok' => false, 'error' => '请先登录后使用好友联机功能'], 401);
        }
        return $user;
    }

    private static function requireCsrf(array $body = []): void
    {
        if (csrf_valid()) {
            return;
        }
        $expected = $_SESSION['_csrf'] ?? '';
        $tok = is_string($body['_token'] ?? null) ? $body['_token'] : '';
        if (is_string($expected) && $expected !== '' && $tok !== '' && hash_equals($expected, $tok)) {
            return;
        }
        json_response(['ok' => false, 'error' => '会话已过期，请刷新'], 419);
    }

    public static function touchActive(int $userId): void
    {
        try {
            db()->prepare('UPDATE users SET last_active_ms = ? WHERE id = ?')->execute([self::nowMs(), $userId]);
        } catch (Throwable) {
        }
    }

    /**
     * GET /api/friends — 返回好友列表（含在线状态、段位、可加入的等待中开黑房）、好友申请及实时开黑邀请
     */
    public static function overview(): never
    {
        $user = current_user();
        if ($user === null) {
            json_response([
                'ok' => true,
                'authenticated' => false,
                'friends' => [],
                'incoming_requests' => [],
                'outgoing_requests' => [],
                'pending_invites' => [],
            ]);
        }

        $uid = (int) $user['id'];
        $nowMs = self::nowMs();
        self::touchActive($uid);

        $pdo = db();
        $season = RankedController::activeSeason();
        $sid = (int) $season['id'];

        // 1. 已同意的好友列表
        $fSt = $pdo->prepare(
            "SELECT f.id AS fid,
                    CASE WHEN f.requester_id = ? THEN f.addressee_id ELSE f.requester_id END AS friend_id,
                    u.zenlc_id, u.display_name, u.avatar_json, u.last_active_ms,
                    COALESCE(rp.points, 1000) AS points
             FROM friendships f
             JOIN users u ON u.id = (CASE WHEN f.requester_id = ? THEN f.addressee_id ELSE f.requester_id END)
             LEFT JOIN ranked_profiles rp ON rp.season_id = ? AND rp.user_id = u.id
             WHERE (f.requester_id = ? OR f.addressee_id = ?) AND f.status = 'accepted' AND u.is_banned = 0
             ORDER BY u.last_active_ms DESC, u.display_name ASC"
        );
        $fSt->execute([$uid, $uid, $sid, $uid, $uid]);

        // 查询正在等待中的私密好友房（方便直接点“加入好友房间”）
        $roomMap = [];
        $rRows = $pdo->prepare(
            "SELECT p.user_id, m.match_code, m.track_id
             FROM ranked_match_players p
             JOIN ranked_matches m ON m.id = p.match_id
             WHERE m.status = 'waiting' AND m.is_private = 1 AND p.user_id IS NOT NULL AND p.last_seen_ms >= ?"
        );
        $rRows->execute([$nowMs - 25000]);
        $tracks = RankedTracks::listTracks();
        foreach ($rRows->fetchAll() as $rr) {
            $roomMap[(int) $rr['user_id']] = [
                'match_code' => (string) $rr['match_code'],
                'track_name' => (string) ($tracks[$rr['track_id']]['name'] ?? '躲猫猫'),
            ];
        }

        $friends = [];
        foreach ($fSt->fetchAll() as $r) {
            $fid = (int) $r['friend_id'];
            $av = effective_user_avatar(normalize_avatar($r['avatar_json'] ?? '{}'), $fid);
            $pts = (int) $r['points'];
            $online = ($nowMs - (int) $r['last_active_ms']) <= self::ONLINE_WINDOW_MS || isset($roomMap[$fid]);
            $friends[] = [
                'user_id' => $fid,
                'zenlc_id' => (string) $r['zenlc_id'],
                'display_name' => (string) $r['display_name'],
                'torso_color' => (string) $av['torsoColor'],
                'points' => $pts,
                'tier' => RankedController::tierForPoints($pts),
                'online' => $online,
                'waiting_room' => $roomMap[$fid] ?? null,
            ];
        }

        // 2. 收到的好友申请
        $inSt = $pdo->prepare(
            "SELECT f.id AS request_id, u.id AS user_id, u.zenlc_id, u.display_name, u.avatar_json
             FROM friendships f
             JOIN users u ON u.id = f.requester_id
             WHERE f.addressee_id = ? AND f.status = 'pending' AND u.is_banned = 0
             ORDER BY f.id DESC LIMIT 30"
        );
        $inSt->execute([$uid]);
        $incoming = [];
        foreach ($inSt->fetchAll() as $r) {
            $av = normalize_avatar($r['avatar_json'] ?? '{}');
            $incoming[] = [
                'request_id' => (int) $r['request_id'],
                'user_id' => (int) $r['user_id'],
                'zenlc_id' => (string) $r['zenlc_id'],
                'display_name' => (string) $r['display_name'],
                'torso_color' => (string) $av['torsoColor'],
            ];
        }

        // 3. 发出的待确认好友申请
        $outSt = $pdo->prepare(
            "SELECT f.id AS request_id, u.id AS user_id, u.display_name
             FROM friendships f
             JOIN users u ON u.id = f.addressee_id
             WHERE f.requester_id = ? AND f.status = 'pending'
             ORDER BY f.id DESC LIMIT 20"
        );
        $outSt->execute([$uid]);
        $outgoing = array_map(static fn (array $r): array => [
            'request_id' => (int) $r['request_id'],
            'user_id' => (int) $r['user_id'],
            'display_name' => (string) $r['display_name'],
        ], $outSt->fetchAll());

        // 4. 有效的好友开黑房间邀请（自动过滤已开赛/已过期的邀请）
        $invSt = $pdo->prepare(
            "SELECT i.id AS invite_id, i.match_code, i.track_name, i.created_at_ms,
                    u.id AS from_user_id, u.display_name AS from_name
             FROM friend_invites i
             JOIN users u ON u.id = i.from_user_id
             JOIN ranked_matches m ON m.match_code = i.match_code AND m.status = 'waiting'
             WHERE i.to_user_id = ? AND i.status = 'pending' AND i.expires_at_ms >= ?
             ORDER BY i.id DESC LIMIT 8"
        );
        $invSt->execute([$uid, $nowMs]);
        $invites = array_map(static fn (array $r): array => [
            'invite_id' => (int) $r['invite_id'],
            'from_user_id' => (int) $r['from_user_id'],
            'from_name' => (string) $r['from_name'],
            'match_code' => (string) $r['match_code'],
            'track_name' => (string) $r['track_name'],
            'created_at_ms' => (int) $r['created_at_ms'],
        ], $invSt->fetchAll());

        json_response([
            'ok' => true,
            'authenticated' => true,
            'friends' => $friends,
            'incoming_requests' => $incoming,
            'outgoing_requests' => $outgoing,
            'pending_invites' => $invites,
        ]);
    }

    /**
     * GET /api/friends/search?q=... — 搜索平台玩家添加好友
     */
    public static function search(): never
    {
        $user = self::requireAuthUser();
        $uid = (int) $user['id'];
        $q = trim((string) ($_GET['q'] ?? ''));
        $pdo = db();
        $season = RankedController::activeSeason();
        $sid = (int) $season['id'];

        if ($q === '') {
            $st = $pdo->prepare(
                "SELECT u.id, u.zenlc_id, u.display_name, u.avatar_json, u.last_active_ms,
                        COALESCE(rp.points, 1000) AS points
                 FROM users u
                 LEFT JOIN ranked_profiles rp ON rp.season_id = ? AND rp.user_id = u.id
                 WHERE u.id != ? AND u.is_banned = 0 AND u.zenlc_id NOT LIKE 'usr_official_%'
                 ORDER BY u.last_active_ms DESC, u.id DESC LIMIT 15"
            );
            $st->execute([$sid, $uid]);
        } else {
            $like = '%' . $q . '%';
            $st = $pdo->prepare(
                "SELECT u.id, u.zenlc_id, u.display_name, u.avatar_json, u.last_active_ms,
                        COALESCE(rp.points, 1000) AS points
                 FROM users u
                 LEFT JOIN ranked_profiles rp ON rp.season_id = ? AND rp.user_id = u.id
                 WHERE u.id != ? AND u.is_banned = 0 AND u.zenlc_id NOT LIKE 'usr_official_%'
                   AND (u.display_name LIKE ? OR u.zenlc_id LIKE ?)
                 ORDER BY u.last_active_ms DESC LIMIT 20"
            );
            $st->execute([$sid, $uid, $like, $like]);
        }

        // 读取与当前用户的关系映射
        $relMap = [];
        $relSt = $pdo->prepare('SELECT requester_id, addressee_id, status FROM friendships WHERE requester_id = ? OR addressee_id = ?');
        $relSt->execute([$uid, $uid]);
        foreach ($relSt->fetchAll() as $rel) {
            $other = ((int) $rel['requester_id'] === $uid) ? (int) $rel['addressee_id'] : (int) $rel['requester_id'];
            if ($rel['status'] === 'accepted') {
                $relMap[$other] = 'friend';
            } elseif ((int) $rel['requester_id'] === $uid) {
                $relMap[$other] = 'pending_out';
            } else {
                $relMap[$other] = 'pending_in';
            }
        }

        $nowMs = self::nowMs();
        $items = [];
        foreach ($st->fetchAll() as $r) {
            $oid = (int) $r['id'];
            $av = normalize_avatar($r['avatar_json'] ?? '{}');
            $pts = (int) $r['points'];
            $items[] = [
                'user_id' => $oid,
                'zenlc_id' => (string) $r['zenlc_id'],
                'display_name' => (string) $r['display_name'],
                'torso_color' => (string) $av['torsoColor'],
                'points' => $pts,
                'tier' => RankedController::tierForPoints($pts),
                'online' => ($nowMs - (int) $r['last_active_ms']) <= self::ONLINE_WINDOW_MS,
                'relation' => $relMap[$oid] ?? 'none',
            ];
        }

        json_response(['ok' => true, 'items' => $items]);
    }

    /**
     * POST /api/friends/request — 发送好友申请（若对方已申请自己则自动互加为好友）
     */
    public static function sendRequest(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $user = self::requireAuthUser();
        $uid = (int) $user['id'];
        $targetId = (int) ($body['target_user_id'] ?? 0);
        if ($targetId <= 0 || $targetId === $uid) {
            json_response(['ok' => false, 'error' => '无效的目标玩家'], 400);
        }

        $pdo = db();
        $tSt = $pdo->prepare("SELECT id, zenlc_id, display_name FROM users WHERE id = ? AND is_banned = 0 AND zenlc_id NOT LIKE 'usr_official_%' LIMIT 1");
        $tSt->execute([$targetId]);
        $target = $tSt->fetch();
        if (!is_array($target)) {
            json_response(['ok' => false, 'error' => '玩家不存在'], 404);
        }

        $chk = $pdo->prepare(
            'SELECT * FROM friendships WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?) LIMIT 1'
        );
        $chk->execute([$uid, $targetId, $targetId, $uid]);
        $ex = $chk->fetch();
        $now = utc_now();

        if (is_array($ex)) {
            if ($ex['status'] === 'accepted') {
                json_response(['ok' => true, 'status' => 'accepted', 'message' => '你们已经是好友了']);
            }
            if ((int) $ex['requester_id'] === $targetId) {
                $pdo->prepare("UPDATE friendships SET status = 'accepted', updated_at = ? WHERE id = ?")->execute([$now, (int) $ex['id']]);
                json_response(['ok' => true, 'status' => 'accepted', 'message' => '已与 ' . $target['display_name'] . ' 成为好友']);
            }
            json_response(['ok' => true, 'status' => 'pending', 'message' => '已发送过好友申请，等待对方通过']);
        }

        $pdo->prepare(
            "INSERT INTO friendships (requester_id, addressee_id, status, created_at, updated_at) VALUES (?, ?, 'pending', ?, ?)"
        )->execute([$uid, $targetId, $now, $now]);

        send_zenlc_notice(
            (string) $target['zenlc_id'],
            'ZenGames 好友申请',
            $user['display_name'] . ' 请求添加你为好友，一起组队玩躲猫猫！',
            '/'
        );

        json_response(['ok' => true, 'status' => 'pending', 'message' => '已向 ' . $target['display_name'] . ' 发送好友申请']);
    }

    /**
     * POST /api/friends/respond — 同意或拒绝收到的好友申请
     */
    public static function respondRequest(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $user = self::requireAuthUser();
        $uid = (int) $user['id'];
        $reqId = (int) ($body['request_id'] ?? 0);
        $action = (string) ($body['action'] ?? '');
        if ($reqId <= 0 || !in_array($action, ['accept', 'decline'], true)) {
            json_response(['ok' => false, 'error' => '参数无效'], 400);
        }

        $pdo = db();
        $st = $pdo->prepare("SELECT * FROM friendships WHERE id = ? AND addressee_id = ? AND status = 'pending' LIMIT 1");
        $st->execute([$reqId, $uid]);
        $row = $st->fetch();
        if (!is_array($row)) {
            json_response(['ok' => false, 'error' => '申请不存在或已处理'], 404);
        }

        if ($action === 'accept') {
            $pdo->prepare("UPDATE friendships SET status = 'accepted', updated_at = ? WHERE id = ?")
                ->execute([utc_now(), $reqId]);
            json_response(['ok' => true, 'message' => '已通过好友申请']);
        }

        $pdo->prepare('DELETE FROM friendships WHERE id = ?')->execute([$reqId]);
        json_response(['ok' => true, 'message' => '已忽略该好友申请']);
    }

    /**
     * POST /api/friends/remove — 删除好友
     */
    public static function removeFriend(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $user = self::requireAuthUser();
        $uid = (int) $user['id'];
        $fid = (int) ($body['friend_user_id'] ?? 0);
        if ($fid <= 0) {
            json_response(['ok' => false, 'error' => '参数无效'], 400);
        }
        db()->prepare(
            'DELETE FROM friendships WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)'
        )->execute([$uid, $fid, $fid, $uid]);
        json_response(['ok' => true, 'message' => '已移除好友']);
    }

    /**
     * POST /api/friends/invite — 邀请好友加入当前躲猫猫开黑私密房
     */
    public static function inviteToMatch(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $user = self::requireAuthUser();
        $uid = (int) $user['id'];
        $toId = (int) ($body['to_user_id'] ?? 0);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['match_code'] ?? '')) ?: '');
        if ($toId <= 0 || $code === '') {
            json_response(['ok' => false, 'error' => '缺少好友或房间信息'], 400);
        }

        $pdo = db();
        // 必须是好友关系
        $frSt = $pdo->prepare(
            "SELECT 1 FROM friendships WHERE status = 'accepted' AND ((requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)) LIMIT 1"
        );
        $frSt->execute([$uid, $toId, $toId, $uid]);
        if ($frSt->fetchColumn() === false) {
            json_response(['ok' => false, 'error' => '对方还不是你的好友'], 403);
        }

        // 验证房间处于等待中
        $mSt = $pdo->prepare("SELECT * FROM ranked_matches WHERE match_code = ? AND status = 'waiting' LIMIT 1");
        $mSt->execute([$code]);
        $match = $mSt->fetch();
        if (!is_array($match)) {
            json_response(['ok' => false, 'error' => '房间已开始或已关闭'], 400);
        }

        $tracks = RankedTracks::listTracks();
        $trackName = (string) ($tracks[$match['track_id']]['name'] ?? '躲猫猫');
        $nowMs = self::nowMs();

        // 清理同一房间重复旧邀请
        $pdo->prepare("DELETE FROM friend_invites WHERE from_user_id = ? AND to_user_id = ? AND match_code = ?")
            ->execute([$uid, $toId, $code]);
        $pdo->prepare(
            "INSERT INTO friend_invites (from_user_id, to_user_id, match_code, track_name, status, created_at_ms, expires_at_ms)
             VALUES (?, ?, ?, ?, 'pending', ?, ?)"
        )->execute([$uid, $toId, $code, $trackName, $nowMs, $nowMs + self::INVITE_TTL_MS]);

        $tZen = $pdo->prepare('SELECT zenlc_id, display_name FROM users WHERE id = ? LIMIT 1');
        $tZen->execute([$toId]);
        $tRow = $tZen->fetch();
        if (is_array($tRow)) {
            send_zenlc_notice(
                (string) $tRow['zenlc_id'],
                '躲猫猫开黑邀请',
                $user['display_name'] . ' 邀请你加入「' . $trackName . '」好友房间一起躲猫猫！',
                '/?invite=' . $code
            );
        }

        json_response(['ok' => true, 'message' => '已向好友发送开黑邀请']);
    }

    /**
     * POST /api/friends/invite/respond — 标记邀请已接受或已忽略
     */
    public static function respondInvite(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $user = self::requireAuthUser();
        $uid = (int) $user['id'];
        $invId = (int) ($body['invite_id'] ?? 0);
        $action = (string) ($body['action'] ?? 'decline');
        $newStatus = $action === 'accept' ? 'accepted' : 'declined';
        if ($invId > 0) {
            db()->prepare('UPDATE friend_invites SET status = ? WHERE id = ? AND to_user_id = ?')
                ->execute([$newStatus, $invId, $uid]);
        }
        json_response(['ok' => true]);
    }
}
