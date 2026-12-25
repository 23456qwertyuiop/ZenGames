<?php
declare(strict_types=1);

final class MultiplayerController
{
    private const PLAYER_TTL_MS = 16000;
    private const ROOM_IDLE_SEC = 180;

    private static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    private static function resolveGame(string $slug): array
    {
        $game = GameService::findBySlug($slug);
        if ($game === null) {
            json_response(['ok' => false, 'error' => '游戏不存在'], 404);
        }
        $user = current_user();
        if ($game['status'] !== 'published' && !GameService::canManageGame($user, $game)) {
            json_response(['ok' => false, 'error' => '游戏未上架'], 403);
        }
        return $game;
    }

    private static function gameMpConfig(array $game): array
    {
        $scene = json_decode((string) ($game['published_scene_json'] ?: $game['scene_json']), true);
        $mp = is_array($scene['multiplayer'] ?? null) ? $scene['multiplayer'] : [];
        return [
            'enabled' => ($mp['enabled'] ?? true) !== false,
            'maxPlayers' => max(2, min(32, (int) ($mp['maxPlayers'] ?? 16))),
            'enableChat' => ($mp['enableChat'] ?? true) !== false,
        ];
    }

    private static function currentIdentity(): array
    {
        $user = current_user();
        if ($user !== null) {
            return [
                'player_key' => 'u_' . (string) $user['zenlc_id'],
                'display_name' => (string) $user['display_name'],
                'avatar' => $user['avatar'],
            ];
        }
        $gk = guest_player_key();
        $suffix = strtoupper(substr(hash('crc32b', $gk), 0, 4));
        return [
            'player_key' => 'g_' . $gk,
            'display_name' => '游客-' . $suffix,
            'avatar' => default_avatar(),
        ];
    }

    private static function pruneGame(int $gameId): void
    {
        $pdo = db();
        $cutoffMs = self::nowMs() - self::PLAYER_TTL_MS;
        $pdo->prepare(
            'DELETE FROM mp_players WHERE last_seen_ms < ? AND room_id IN (SELECT id FROM mp_rooms WHERE game_id = ?)'
        )->execute([$cutoffMs, $gameId]);

        $idleCutoff = gmdate('Y-m-d H:i:s', time() - self::ROOM_IDLE_SEC);
        $pdo->prepare(
            'DELETE FROM mp_rooms WHERE game_id = ? AND updated_at < ? AND id NOT IN (SELECT DISTINCT room_id FROM mp_players)'
        )->execute([$gameId, $idleCutoff]);
    }

    private static function requireCsrfOrBody(array $body = []): void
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

    private static function generateRoomCode(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $out = '';
        for ($i = 0; $i < 5; $i++) {
            $out .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $out;
    }

    public static function activeOnlineCounts(): array
    {
        $cutoffMs = self::nowMs() - self::PLAYER_TTL_MS;
        $rows = db()->query(
            'SELECT r.game_id, COUNT(p.player_key) AS cnt
             FROM mp_rooms r JOIN mp_players p ON p.room_id = r.id
             WHERE p.last_seen_ms >= ' . $cutoffMs . '
             GROUP BY r.game_id'
        )->fetchAll();
        $map = [];
        foreach ($rows as $r) {
            $map[(int) $r['game_id']] = (int) $r['cnt'];
        }
        return $map;
    }

    public static function listRooms(string $slug): never
    {
        $game = self::resolveGame($slug);
        $mp = self::gameMpConfig($game);
        $gid = (int) $game['id'];
        self::pruneGame($gid);

        $cutoffMs = self::nowMs() - self::PLAYER_TTL_MS;
        $st = db()->prepare(
            'SELECT r.id, r.room_code, r.name, r.max_players, r.is_private,
                    (SELECT COUNT(*) FROM mp_players p WHERE p.room_id = r.id AND p.last_seen_ms >= ?) AS online
             FROM mp_rooms r
             WHERE r.game_id = ? AND r.is_private = 0
             ORDER BY online DESC, r.id ASC LIMIT 20'
        );
        $st->execute([$cutoffMs, $gid]);
        $rooms = [];
        $totalOnline = 0;
        foreach ($st->fetchAll() as $r) {
            $cnt = (int) $r['online'];
            $totalOnline += $cnt;
            $rooms[] = [
                'room_code' => (string) $r['room_code'],
                'name' => (string) $r['name'],
                'online' => $cnt,
                'max_players' => (int) $r['max_players'],
            ];
        }
        json_response([
            'ok' => true,
            'config' => $mp,
            'total_online' => $totalOnline,
            'rooms' => $rooms,
        ]);
    }

    public static function join(string $slug): never
    {
        $body = json_body();
        self::requireCsrfOrBody($body);
        $game = self::resolveGame($slug);
        $mp = self::gameMpConfig($game);
        if (!$mp['enabled']) {
            json_response(['ok' => false, 'error' => '该游戏未开启联机'], 403);
        }

        $gid = (int) $game['id'];
        self::pruneGame($gid);
        $ident = self::currentIdentity();
        $pdo = db();
        $now = utc_now();
        $nowMs = self::nowMs();
        $cutoffMs = $nowMs - self::PLAYER_TTL_MS;

        $requestedCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['room_code'] ?? '')) ?: '');
        $create = !empty($body['create']);
        $isPrivate = !empty($body['is_private']) ? 1 : 0;
        $room = null;

        if ($requestedCode !== '') {
            $st = $pdo->prepare('SELECT * FROM mp_rooms WHERE game_id = ? AND room_code = ? LIMIT 1');
            $st->execute([$gid, $requestedCode]);
            $room = $st->fetch() ?: null;
            if ($room === null) {
                json_response(['ok' => false, 'error' => '房间不存在：' . $requestedCode], 404);
            }
        } elseif (!$create) {
            // 自动匹配有空位的公开房间
            $st = $pdo->prepare(
                'SELECT r.*, (SELECT COUNT(*) FROM mp_players p WHERE p.room_id = r.id AND p.last_seen_ms >= ?) AS online
                 FROM mp_rooms r
                 WHERE r.game_id = ? AND r.is_private = 0
                 ORDER BY online DESC, r.id ASC LIMIT 10'
            );
            $st->execute([$cutoffMs, $gid]);
            foreach ($st->fetchAll() as $cand) {
                if ((int) $cand['online'] < (int) $cand['max_players']) {
                    $room = $cand;
                    break;
                }
            }
        }

        if ($room === null) {
            $code = self::generateRoomCode();
            $pubCount = (int) $pdo->query("SELECT COUNT(*) FROM mp_rooms WHERE game_id = {$gid} AND is_private = 0")->fetchColumn();
            $roomName = $isPrivate === 1 ? ('私密房 ' . $code) : ('公开房 #' . ($pubCount + 1));
            $pdo->prepare(
                'INSERT INTO mp_rooms (game_id, room_code, name, is_private, max_players, host_key, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$gid, $code, $roomName, $isPrivate, $mp['maxPlayers'], $ident['player_key'], $now, $now]);
            $roomId = (int) $pdo->lastInsertId();
            $room = [
                'id' => $roomId,
                'room_code' => $code,
                'name' => $roomName,
                'is_private' => $isPrivate,
                'max_players' => $mp['maxPlayers'],
            ];
        } else {
            $roomId = (int) $room['id'];
            $cntSt = $pdo->prepare('SELECT COUNT(*) FROM mp_players WHERE room_id = ? AND last_seen_ms >= ? AND player_key != ?');
            $cntSt->execute([$roomId, $cutoffMs, $ident['player_key']]);
            if ((int) $cntSt->fetchColumn() >= (int) $room['max_players']) {
                json_response(['ok' => false, 'error' => '该房间已满'], 409);
            }
        }

        // 先从同游戏其他旧房间移除该玩家
        $pdo->prepare(
            'DELETE FROM mp_players WHERE player_key = ? AND room_id IN (SELECT id FROM mp_rooms WHERE game_id = ?) AND room_id != ?'
        )->execute([$ident['player_key'], $gid, $roomId]);

        $pdo->prepare(
            'INSERT INTO mp_players (room_id, player_key, display_name, avatar_json, x, y, z, yaw, anim, score, last_seen_ms)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(room_id, player_key) DO UPDATE SET
               display_name = excluded.display_name,
               avatar_json = excluded.avatar_json,
               last_seen_ms = excluded.last_seen_ms'
        )->execute([
            $roomId,
            $ident['player_key'],
            $ident['display_name'],
            json_encode($ident['avatar'], JSON_UNESCAPED_SLASHES),
            (float) ($body['x'] ?? 0),
            (float) ($body['y'] ?? 0),
            (float) ($body['z'] ?? 0),
            (float) ($body['yaw'] ?? 0),
            'idle',
            0,
            $nowMs,
        ]);
        $pdo->prepare('UPDATE mp_rooms SET updated_at = ? WHERE id = ?')->execute([$now, $roomId]);

        [$players, $messages, $lastMsgId] = self::fetchRoomSnapshot($roomId, 0, $cutoffMs);
        json_response([
            'ok' => true,
            'self_key' => $ident['player_key'],
            'config' => $mp,
            'room' => [
                'room_code' => (string) $room['room_code'],
                'name' => (string) $room['name'],
                'is_private' => (bool) ((int) $room['is_private']),
                'max_players' => (int) $room['max_players'],
            ],
            'players' => $players,
            'messages' => $messages,
            'last_msg_id' => $lastMsgId,
        ]);
    }

    public static function sync(string $slug): never
    {
        $body = json_body();
        self::requireCsrfOrBody($body);
        $ident = self::currentIdentity();
        // 立刻释放 Session 锁，降低高频联机同步延迟
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $game = self::resolveGame($slug);
        $gid = (int) $game['id'];
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['room_code'] ?? '')) ?: '');
        if ($code === '') {
            json_response(['ok' => false, 'error' => '缺少房间码'], 400);
        }

        $pdo = db();
        $st = $pdo->prepare('SELECT id, max_players FROM mp_rooms WHERE game_id = ? AND room_code = ? LIMIT 1');
        $st->execute([$gid, $code]);
        $room = $st->fetch();
        if (!is_array($room)) {
            json_response(['ok' => false, 'error' => '房间已关闭'], 404);
        }

        $roomId = (int) $room['id'];
        $nowMs = self::nowMs();
        $cutoffMs = $nowMs - self::PLAYER_TTL_MS;

        $anim = (string) ($body['anim'] ?? 'idle');
        if (!in_array($anim, ['idle', 'walk', 'jump', 'roll'], true)) {
            $anim = 'idle';
        }
        $x = is_numeric($body['x'] ?? null) ? (float) $body['x'] : 0.0;
        $y = is_numeric($body['y'] ?? null) ? (float) $body['y'] : 0.0;
        $z = is_numeric($body['z'] ?? null) ? (float) $body['z'] : 0.0;
        $vx = is_numeric($body['vx'] ?? null) ? (float) $body['vx'] : 0.0;
        $vz = is_numeric($body['vz'] ?? null) ? (float) $body['vz'] : 0.0;
        $yaw = is_numeric($body['yaw'] ?? null) ? (float) $body['yaw'] : 0.0;
        $score = is_numeric($body['score'] ?? null) ? (float) $body['score'] : 0.0;

        // 热坐标写入每房独立内存缓存文件（仅每 ~3 秒刷新一次 SQLite 活跃心跳）
        $hotDir = zg_resolve_path('storage/tmp');
        zg_ensure_dir($hotDir, 0700);
        $hotPath = $hotDir . '/mp_room_' . $roomId . '.json';
        $fp = fopen($hotPath, 'c+');
        $players = [];
        $needDbTouch = false;
        if ($fp !== false) {
            flock($fp, LOCK_EX);
            try {
                $raw = stream_get_contents($fp);
                $hot = (is_string($raw) && $raw !== '') ? (json_decode($raw, true) ?: []) : [];
                $prevTouch = (int) ($hot['db_touch'][$ident['player_key']] ?? 0);
                if ($nowMs - $prevTouch > 4000) {
                    $needDbTouch = true;
                    $hot['db_touch'][$ident['player_key']] = $nowMs;
                }
                $hot['players'][$ident['player_key']] = [
                    'player_key' => $ident['player_key'],
                    'display_name' => $ident['display_name'],
                    'avatar' => $ident['avatar'],
                    'x' => round($x, 2),
                    'y' => round($y, 2),
                    'z' => round($z, 2),
                    'vx' => round($vx, 2),
                    'vz' => round($vz, 2),
                    'yaw' => round($yaw, 3),
                    'anim' => $anim,
                    'score' => round($score, 1),
                    'last_seen_ms' => $nowMs,
                ];
                foreach ($hot['players'] as $pk => $pv) {
                    if ($nowMs - (int) ($pv['last_seen_ms'] ?? 0) > self::PLAYER_TTL_MS) {
                        unset($hot['players'][$pk], $hot['db_touch'][$pk]);
                    }
                }
                $players = array_values($hot['players']);
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, (string) json_encode($hot, JSON_UNESCAPED_SLASHES));
            } finally {
                flock($fp, LOCK_UN);
                fclose($fp);
            }
        }

        if ($needDbTouch) {
            $pdo->prepare('UPDATE mp_players SET score = ?, last_seen_ms = ? WHERE room_id = ? AND player_key = ?')
                ->execute([$score, $nowMs, $roomId, $ident['player_key']]);
        }

        $sinceMsgId = max(0, (int) ($body['since_msg_id'] ?? 0));
        $mSt = $pdo->prepare('SELECT id, player_key, sender_name, body, created_at FROM mp_messages WHERE room_id = ? AND id > ? ORDER BY id ASC LIMIT 30');
        $mSt->execute([$roomId, $sinceMsgId]);
        $messages = [];
        $lastMsgId = $sinceMsgId;
        foreach ($mSt->fetchAll() as $m) {
            $id = (int) $m['id'];
            if ($id > $lastMsgId) $lastMsgId = $id;
            $messages[] = [
                'id' => $id,
                'player_key' => (string) $m['player_key'],
                'sender_name' => (string) $m['sender_name'],
                'body' => (string) $m['body'],
                'created_at' => fmt_time((string) $m['created_at']),
            ];
        }

        json_response([
            'ok' => true,
            'self_key' => $ident['player_key'],
            'players' => $players,
            'messages' => $messages,
            'last_msg_id' => $lastMsgId,
        ]);
    }

    public static function chat(string $slug): never
    {
        $body = json_body();
        self::requireCsrfOrBody($body);
        $game = self::resolveGame($slug);
        $mp = self::gameMpConfig($game);
        if (!$mp['enabled'] || !$mp['enableChat']) {
            json_response(['ok' => false, 'error' => '该游戏未开启聊天'], 403);
        }

        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['room_code'] ?? '')) ?: '');
        $text = trim((string) ($body['body'] ?? ''));
        if ($code === '' || $text === '' || mb_strlen($text) > 200) {
            json_response(['ok' => false, 'error' => '消息需为 1~200 字'], 400);
        }

        $pdo = db();
        $st = $pdo->prepare('SELECT id FROM mp_rooms WHERE game_id = ? AND room_code = ? LIMIT 1');
        $st->execute([(int) $game['id'], $code]);
        $roomId = $st->fetchColumn();
        if ($roomId === false) {
            json_response(['ok' => false, 'error' => '房间不存在'], 404);
        }

        $ident = self::currentIdentity();
        $now = utc_now();
        $pdo->prepare(
            'INSERT INTO mp_messages (room_id, player_key, sender_name, body, created_at) VALUES (?, ?, ?, ?, ?)'
        )->execute([(int) $roomId, $ident['player_key'], $ident['display_name'], $text, $now]);
        $msgId = (int) $pdo->lastInsertId();

        // 保留最近 80 条消息
        $pdo->prepare(
            'DELETE FROM mp_messages WHERE room_id = ? AND id NOT IN (SELECT id FROM mp_messages WHERE room_id = ? ORDER BY id DESC LIMIT 80)'
        )->execute([(int) $roomId, (int) $roomId]);

        json_response([
            'ok' => true,
            'message' => [
                'id' => $msgId,
                'player_key' => $ident['player_key'],
                'sender_name' => $ident['display_name'],
                'body' => $text,
                'created_at' => fmt_time($now),
            ],
        ]);
    }

    public static function leave(string $slug): never
    {
        $body = json_body();
        self::requireCsrfOrBody($body);
        $game = self::resolveGame($slug);
        $ident = self::currentIdentity();
        $pdo = db();
        $roomIds = $pdo->prepare('SELECT id FROM mp_rooms WHERE game_id = ?');
        $roomIds->execute([(int) $game['id']]);
        $hotDir = zg_resolve_path('storage/tmp');
        foreach ($roomIds->fetchAll(PDO::FETCH_COLUMN) as $rid) {
            $hp = $hotDir . '/mp_room_' . (int) $rid . '.json';
            if (is_file($hp) && ($fp = @fopen($hp, 'c+')) !== false) {
                flock($fp, LOCK_EX);
                $raw = stream_get_contents($fp);
                $hot = (is_string($raw) && $raw !== '') ? (json_decode($raw, true) ?: []) : [];
                unset($hot['players'][$ident['player_key']], $hot['db_touch'][$ident['player_key']]);
                ftruncate($fp, 0);
                rewind($fp);
                fwrite($fp, (string) json_encode($hot, JSON_UNESCAPED_SLASHES));
                flock($fp, LOCK_UN);
                fclose($fp);
            }
        }
        $pdo->prepare(
            'DELETE FROM mp_players WHERE player_key = ? AND room_id IN (SELECT id FROM mp_rooms WHERE game_id = ?)'
        )->execute([$ident['player_key'], (int) $game['id']]);
        json_response(['ok' => true]);
    }

    private static function fetchRoomSnapshot(int $roomId, int $sinceMsgId, int $cutoffMs): array
    {
        $pdo = db();
        $pSt = $pdo->prepare(
            'SELECT player_key, display_name, avatar_json, x, y, z, yaw, anim, score
             FROM mp_players WHERE room_id = ? AND last_seen_ms >= ? ORDER BY score DESC, display_name ASC'
        );
        $pSt->execute([$roomId, $cutoffMs]);
        $players = [];
        foreach ($pSt->fetchAll() as $p) {
            $players[] = [
                'player_key' => (string) $p['player_key'],
                'display_name' => (string) $p['display_name'],
                'avatar' => json_decode((string) $p['avatar_json'], true) ?: default_avatar(),
                'x' => (float) $p['x'],
                'y' => (float) $p['y'],
                'z' => (float) $p['z'],
                'yaw' => (float) $p['yaw'],
                'anim' => (string) $p['anim'],
                'score' => (float) $p['score'],
            ];
        }

        if ($sinceMsgId > 0) {
            $mSt = $pdo->prepare(
                'SELECT id, player_key, sender_name, body, created_at FROM mp_messages WHERE room_id = ? AND id > ? ORDER BY id ASC LIMIT 40'
            );
            $mSt->execute([$roomId, $sinceMsgId]);
            $rawMsgs = $mSt->fetchAll();
        } else {
            $mSt = $pdo->prepare(
                'SELECT id, player_key, sender_name, body, created_at FROM mp_messages WHERE room_id = ? ORDER BY id DESC LIMIT 25'
            );
            $mSt->execute([$roomId]);
            $rawMsgs = array_reverse($mSt->fetchAll());
        }

        $messages = [];
        $lastId = $sinceMsgId;
        foreach ($rawMsgs as $m) {
            $id = (int) $m['id'];
            if ($id > $lastId) {
                $lastId = $id;
            }
            $messages[] = [
                'id' => $id,
                'player_key' => (string) $m['player_key'],
                'sender_name' => (string) $m['sender_name'],
                'body' => (string) $m['body'],
                'created_at' => fmt_time((string) $m['created_at']),
            ];
        }

        return [$players, $messages, $lastId];
    }
}
