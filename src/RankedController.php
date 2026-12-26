<?php
declare(strict_types=1);

final class RankedController
{
    private const MAX_PLAYERS = 5;
    private const MIN_PLAYERS = 2;
    private const STALE_MS = 18000;
    private const AUTO_FILL_DELAY_MS = 5000;
    private const COUNTDOWN_MS = 3000;
    private const RACE_MAX_MS = 95000;
    private const POST_FIRST_FINISH_MS = 20000;

    private static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    public static function tierForPoints(int $pts): array
    {
        if ($pts >= 2600) {
            return ['key' => 'apex', 'label' => '巅峰', 'color' => '#a83254', 'next' => null];
        }
        if ($pts >= 2200) {
            return ['key' => 'master', 'label' => '大师', 'color' => '#b84a27', 'next' => 2600];
        }
        if ($pts >= 1850) {
            return ['key' => 'diamond', 'label' => '钻石', 'color' => '#1873d3', 'next' => 2200];
        }
        if ($pts >= 1550) {
            return ['key' => 'platinum', 'label' => '铂金', 'color' => '#0f7661', 'next' => 1850];
        }
        if ($pts >= 1300) {
            return ['key' => 'gold', 'label' => '黄金', 'color' => '#8f5c00', 'next' => 1550];
        }
        if ($pts >= 1100) {
            return ['key' => 'silver', 'label' => '白银', 'color' => '#3f5065', 'next' => 1300];
        }
        return ['key' => 'bronze', 'label' => '青铜', 'color' => '#7a5230', 'next' => 1100];
    }

    public static function activeSeason(): array
    {
        $pdo = db();
        $row = $pdo->query('SELECT * FROM ranked_seasons WHERE is_active = 1 ORDER BY id DESC LIMIT 1')->fetch();
        if (is_array($row)) {
            $endsTs = strtotime((string) $row['ends_at'] . ' UTC');
            if ($endsTs !== false && time() < $endsTs) {
                return $row;
            }
            // 当前赛季满 30 天已到期，自动开启下一赛季（S1 -> S2 -> S3 ...）
            $curNum = 1;
            if (preg_match('/^S(\d+)$/i', (string) $row['code'], $m)) {
                $curNum = (int) $m[1];
            }
            $nextCode = 'S' . ($curNum + 1);
            $now = utc_now();
            $ends = gmdate('Y-m-d H:i:s', time() + 86400 * 30);
            try {
                $pdo->beginTransaction();
                $pdo->exec('UPDATE ranked_seasons SET is_active = 0');
                $pdo->prepare('INSERT OR IGNORE INTO ranked_seasons (code, name, starts_at, ends_at, is_active, created_at) VALUES (?, ?, ?, ?, 1, ?)')
                    ->execute([$nextCode, $nextCode, $now, $ends, $now]);
                $pdo->prepare('UPDATE ranked_seasons SET is_active = 1 WHERE code = ?')->execute([$nextCode]);
                $pdo->commit();
            } catch (Throwable) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            }
            $fresh = $pdo->query('SELECT * FROM ranked_seasons WHERE is_active = 1 ORDER BY id DESC LIMIT 1')->fetch();
            if (is_array($fresh)) {
                return $fresh;
            }
        }
        $now = utc_now();
        $ends = gmdate('Y-m-d H:i:s', time() + 86400 * 30);
        $pdo->prepare('INSERT OR IGNORE INTO ranked_seasons (code, name, starts_at, ends_at, is_active, created_at) VALUES (?, ?, ?, ?, 1, ?)')
            ->execute(['S1', 'S1', $now, $ends, $now]);
        return $pdo->query('SELECT * FROM ranked_seasons WHERE is_active = 1 ORDER BY id DESC LIMIT 1')->fetch();
    }

    public static function userProfile(int $seasonId, int $userId): array
    {
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM ranked_profiles WHERE season_id = ? AND user_id = ? LIMIT 1');
        $st->execute([$seasonId, $userId]);
        $row = $st->fetch();
        if (!is_array($row)) {
            $row = [
                'season_id' => $seasonId,
                'user_id' => $userId,
                'points' => 1000,
                'peak_points' => 1000,
                'matches_played' => 0,
                'wins' => 0,
                'podiums' => 0,
                'streak' => 0,
            ];
        }
        $rankSt = $pdo->prepare(
            'SELECT COUNT(*) + 1 FROM ranked_profiles WHERE season_id = ? AND (points > ? OR (points = ? AND wins > ?))'
        );
        $rankSt->execute([$seasonId, (int) $row['points'], (int) $row['points'], (int) $row['wins']]);
        $row['rank'] = ((int) $row['matches_played'] > 0) ? (int) $rankSt->fetchColumn() : null;
        $row['tier'] = self::tierForPoints((int) $row['points']);
        return $row;
    }

    public static function seasonLeaderboard(int $seasonId, int $limit = 50): array
    {
        $st = db()->prepare(
            'SELECT rp.points, rp.peak_points, rp.matches_played, rp.wins, rp.podiums, rp.streak,
                    u.id AS user_id, u.display_name, u.avatar_json
             FROM ranked_profiles rp
             JOIN users u ON u.id = rp.user_id
             WHERE rp.season_id = ? AND rp.matches_played > 0
             ORDER BY rp.points DESC, rp.wins DESC, rp.matches_played ASC
             LIMIT ' . max(1, min(100, $limit))
        );
        $st->execute([$seasonId]);
        $out = [];
        $rank = 1;
        foreach ($st->fetchAll() as $r) {
            $pts = (int) $r['points'];
            $av = normalize_avatar($r['avatar_json'] ?? '{}');
            $out[] = [
                'rank' => $rank++,
                'user_id' => (int) $r['user_id'],
                'display_name' => (string) $r['display_name'],
                'torso_color' => (string) $av['torsoColor'],
                'points' => $pts,
                'peak_points' => (int) $r['peak_points'],
                'matches_played' => (int) $r['matches_played'],
                'wins' => (int) $r['wins'],
                'podiums' => (int) $r['podiums'],
                'streak' => (int) $r['streak'],
                'tier' => self::tierForPoints($pts),
            ];
        }
        return $out;
    }

    public static function activeRacersCount(): int
    {
        $cutoff = self::nowMs() - self::STALE_MS;
        $st = db()->prepare(
            "SELECT COUNT(*) FROM ranked_match_players p
             JOIN ranked_matches m ON m.id = p.match_id
             WHERE m.status IN ('waiting', 'countdown', 'racing') AND p.is_bot = 0 AND p.last_seen_ms >= ?"
        );
        $st->execute([$cutoff]);
        return (int) $st->fetchColumn();
    }

    // ---------- 网页主入口 /ranked ----------
    public static function page(): never
    {
        $season = self::activeSeason();
        $user = current_user();
        $profile = $user !== null ? self::userProfile((int) $season['id'], (int) $user['id']) : null;
        $leaderboard = self::seasonLeaderboard((int) $season['id'], 50);
        $onlineRacers = self::activeRacersCount();

        $daysLeft = max(0, (int) ceil((strtotime((string) $season['ends_at'] . ' UTC') - time()) / 86400));
        $bootstrap = [
            'season' => [
                'id' => (int) $season['id'],
                'code' => (string) $season['code'],
                'name' => (string) $season['name'],
                'ends_at' => fmt_time((string) $season['ends_at']),
                'days_left' => $daysLeft,
            ],
            'tracks' => RankedTracks::listTracks(),
            'playerAvatar' => $user !== null ? $user['avatar'] : default_avatar(),
            'playerName' => $user !== null ? (string) $user['display_name'] : '游客',
            'authenticated' => $user !== null,
            'profile' => $profile,
            'csrf' => csrf_token(),
        ];

        render('ranked', [
            'title' => '巅峰赛 · ' . site_name(),
            'season' => $season,
            'daysLeft' => $daysLeft,
            'profile' => $profile,
            'leaderboard' => $leaderboard,
            'onlineRacers' => $onlineRacers,
            'tracks' => RankedTracks::listTracks(),
            'rankedBootstrap' => $bootstrap,
            'nav' => 'ranked',
            'extraScripts' => [
                ['src' => '/assets/engine.js?v=7', 'type' => 'module'],
                ['src' => '/assets/ranked.js?v=7', 'type' => 'module'],
            ],
        ]);
    }

    // ---------- JSON API ----------
    public static function overview(): never
    {
        $season = self::activeSeason();
        $user = current_user();
        $daysLeft = max(0, (int) ceil((strtotime((string) $season['ends_at'] . ' UTC') - time()) / 86400));
        json_response([
            'ok' => true,
            'season' => [
                'id' => (int) $season['id'],
                'code' => (string) $season['code'],
                'name' => (string) $season['name'],
                'ends_at' => fmt_time((string) $season['ends_at']),
                'days_left' => $daysLeft,
            ],
            'online_racers' => self::activeRacersCount(),
            'profile' => $user !== null ? self::userProfile((int) $season['id'], (int) $user['id']) : null,
            'leaderboard' => self::seasonLeaderboard((int) $season['id'], 50),
        ]);
    }

    public static function queue(): never
    {
        $body = json_body();
        self::requireCsrf($body);

        $pdo = db();
        $season = self::activeSeason();
        $ident = self::identity();
        $nowMs = self::nowMs();
        $now = utc_now();

        self::cleanupStaleMatches($nowMs);

        // 先离开旧的未结束对局
        $pdo->prepare(
            "DELETE FROM ranked_match_players WHERE player_key = ? AND match_id IN (SELECT id FROM ranked_matches WHERE status = 'waiting')"
        )->execute([$ident['player_key']]);

        $match = null;
        $requestedCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['match_code'] ?? '')) ?: '');

        if ($requestedCode !== '') {
            $st = $pdo->prepare("SELECT * FROM ranked_matches WHERE match_code = ? AND status = 'waiting' LIMIT 1");
            $st->execute([$requestedCode]);
            $cand = $st->fetch();
            if (is_array($cand)) {
                $cnt = self::countMatchPlayers((int) $cand['id'], $nowMs);
                if ($cnt < (int) $cand['max_players']) {
                    $match = $cand;
                }
            }
        }

        if ($match === null) {
            $cands = $pdo->query("SELECT * FROM ranked_matches WHERE status = 'waiting' ORDER BY id ASC LIMIT 10")->fetchAll();
            foreach ($cands as $cand) {
                $cnt = self::countMatchPlayers((int) $cand['id'], $nowMs);
                if ($cnt < (int) $cand['max_players']) {
                    $match = $cand;
                    break;
                }
            }
        }

        if ($match === null) {
            $code = self::genCode();
            $trackId = RankedTracks::pickRandomTrackId();
            $autoFillAt = $nowMs + self::AUTO_FILL_DELAY_MS;
            $pdo->prepare(
                'INSERT INTO ranked_matches (match_code, season_id, track_id, status, max_players, min_players, countdown_at_ms, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$code, (int) $season['id'], $trackId, 'waiting', self::MAX_PLAYERS, self::MIN_PLAYERS, $autoFillAt, $now, $now]);
            $matchId = (int) $pdo->lastInsertId();
            $match = $pdo->query("SELECT * FROM ranked_matches WHERE id = {$matchId}")->fetch();
        }

        $matchId = (int) $match['id'];
        $existingSlots = $pdo->query("SELECT slot_idx FROM ranked_match_players WHERE match_id = {$matchId}")->fetchAll(PDO::FETCH_COLUMN);
        $slot = 0;
        while (in_array($slot, array_map('intval', $existingSlots), true)) {
            $slot++;
        }

        $pdo->prepare(
            'INSERT INTO ranked_match_players (match_id, player_key, user_id, display_name, avatar_json, is_bot, slot_idx, last_seen_ms)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?)
             ON CONFLICT(match_id, player_key) DO UPDATE SET
               display_name = excluded.display_name,
               avatar_json = excluded.avatar_json,
               last_seen_ms = excluded.last_seen_ms'
        )->execute([
            $matchId,
            $ident['player_key'],
            $ident['user_id'],
            $ident['display_name'],
            json_encode($ident['avatar'], JSON_UNESCAPED_SLASHES),
            $slot,
            $nowMs,
        ]);

        // 满 5 名真人立即发令；否则保持 5 秒自动补 AI 倒计时
        $totalNow = self::countMatchPlayers($matchId, $nowMs);
        if ($totalNow >= self::MAX_PLAYERS) {
            $startMs = $nowMs + self::COUNTDOWN_MS;
            $pdo->prepare("UPDATE ranked_matches SET status = 'countdown', countdown_at_ms = ?, race_start_ms = ?, updated_at = ? WHERE id = ?")
                ->execute([$nowMs, $startMs, $now, $matchId]);
        } elseif ((int) $match['countdown_at_ms'] === 0) {
            $pdo->prepare('UPDATE ranked_matches SET countdown_at_ms = ?, updated_at = ? WHERE id = ?')
                ->execute([$nowMs + self::AUTO_FILL_DELAY_MS, $now, $matchId]);
        }

        $match = $pdo->query("SELECT * FROM ranked_matches WHERE id = {$matchId}")->fetch();
        $state = self::buildAndSaveHotState($match, $ident, null, $nowMs);

        json_response([
            'ok' => true,
            'self_key' => $ident['player_key'],
            'slot_idx' => $slot,
            'track' => RankedTracks::listTracks()[$match['track_id']] ?? RankedTracks::listTracks()['sky_dash'],
            'scene' => RankedTracks::buildScene((string) $match['track_id']),
            'state' => $state,
        ]);
    }

    public static function startNow(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['match_code'] ?? '')) ?: '');
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM ranked_matches WHERE match_code = ? LIMIT 1');
        $st->execute([$code]);
        $match = $st->fetch();
        if (!is_array($match) || $match['status'] !== 'waiting') {
            json_response(['ok' => false, 'error' => '当前对局无法手动开赛'], 400);
        }
        $nowMs = self::nowMs();
        $cnt = self::countMatchPlayers((int) $match['id'], $nowMs);
        if ($cnt < self::MIN_PLAYERS) {
            json_response(['ok' => false, 'error' => '至少需要 2 名选手才能开赛'], 400);
        }
        $startMs = $nowMs + self::COUNTDOWN_MS;
        $pdo->prepare("UPDATE ranked_matches SET status = 'countdown', countdown_at_ms = ?, race_start_ms = ?, updated_at = ? WHERE id = ?")
            ->execute([$nowMs, $startMs, utc_now(), (int) $match['id']]);
        json_response(['ok' => true, 'race_start_ms' => $startMs]);
    }

    private static function fillBotsIntoMatch(int $matchId, int $nowMs, int $targetPlayers = self::MAX_PLAYERS): int
    {
        $pdo = db();
        $curPlayers = $pdo->query("SELECT slot_idx FROM ranked_match_players WHERE match_id = {$matchId}")->fetchAll(PDO::FETCH_COLUMN);
        $usedSlots = array_map('intval', $curPlayers);
        $target = max(self::MIN_PLAYERS, min(self::MAX_PLAYERS, $targetPlayers));

        // 皇冠仅当前赛季第 1 名可佩戴，AI 严禁佩戴皇冠
        $botPresets = [
            ['name' => '星光', 'torso' => '#f5b301', 'head' => '#fff0c2', 'arm' => '#f7c948', 'leg' => '#8f5c00', 'acc' => 'halo'],
            ['name' => '疾风', 'torso' => '#0f7661', 'head' => '#f5cfa0', 'arm' => '#1fa36b', 'leg' => '#0a261f', 'acc' => 'cap'],
            ['name' => '晨曦', 'torso' => '#a83254', 'head' => '#ffe0e8', 'arm' => '#d94d74', 'leg' => '#3e0018', 'acc' => 'none'],
            ['name' => '逐浪', 'torso' => '#6750a4', 'head' => '#f0e6ff', 'arm' => '#846bc9', 'leg' => '#21005d', 'acc' => 'backpack'],
            ['name' => '青云', 'torso' => '#2b86e6', 'head' => '#f5cfa0', 'arm' => '#5aa2f0', 'leg' => '#243447', 'acc' => 'cap'],
        ];
        shuffle($botPresets);

        $ins = $pdo->prepare(
            'INSERT OR IGNORE INTO ranked_match_players (match_id, player_key, user_id, display_name, avatar_json, is_bot, slot_idx, last_seen_ms)
             VALUES (?, ?, NULL, ?, ?, 1, ?, ?)'
        );
        $bIdx = 0;
        while (count($usedSlots) < $target && $bIdx < count($botPresets)) {
            $slot = 0;
            while (in_array($slot, $usedSlots, true)) {
                $slot++;
            }
            $bp = $botPresets[$bIdx++];
            $av = [
                'headColor' => $bp['head'],
                'torsoColor' => $bp['torso'],
                'armColor' => $bp['arm'],
                'legColor' => $bp['leg'],
                'visorColor' => '#141c24',
                'accessory' => $bp['acc'],
            ];
            $ins->execute([
                $matchId,
                'bot_' . $matchId . '_' . $slot,
                $bp['name'],
                json_encode($av, JSON_UNESCAPED_SLASHES),
                $slot,
                $nowMs,
            ]);
            $usedSlots[] = $slot;
        }
        return count($usedSlots);
    }

    public static function fillBots(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['match_code'] ?? '')) ?: '');
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM ranked_matches WHERE match_code = ? LIMIT 1');
        $st->execute([$code]);
        $match = $st->fetch();
        if (!is_array($match) || $match['status'] !== 'waiting') {
            json_response(['ok' => false, 'error' => '对局不在等待状态'], 400);
        }

        $matchId = (int) $match['id'];
        $nowMs = self::nowMs();
        $total = self::fillBotsIntoMatch($matchId, $nowMs, self::MAX_PLAYERS);

        $startMs = $nowMs + self::COUNTDOWN_MS;
        $pdo->prepare("UPDATE ranked_matches SET status = 'countdown', countdown_at_ms = ?, race_start_ms = ?, updated_at = ? WHERE id = ?")
            ->execute([$nowMs, $startMs, utc_now(), $matchId]);

        json_response(['ok' => true, 'players_total' => $total, 'race_start_ms' => $startMs]);
    }

    public static function sync(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $ident = self::identity();
        // 立刻释放 PHP Session 文件锁，避免高频同步阻塞同一用户的并发请求
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['match_code'] ?? '')) ?: '');
        if ($code === '') {
            json_response(['ok' => false, 'error' => '缺少 match_code'], 400);
        }

        $nowMs = self::nowMs();
        // 优先走零 SQLite 查询的纯内存缓存热文件通道（仅 racing 阶段直出）
        $fastState = self::tryFastRacingSync($code, $ident, $body, $nowMs);
        if ($fastState !== null) {
            json_response(['ok' => true, 'self_key' => $ident['player_key'], 'state' => $fastState]);
        }

        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM ranked_matches WHERE match_code = ? LIMIT 1');
        $st->execute([$code]);
        $match = $st->fetch();
        if (!is_array($match)) {
            json_response(['ok' => false, 'error' => '对局不存在'], 404);
        }

        $state = self::buildAndSaveHotState($match, $ident, $body, $nowMs);
        json_response(['ok' => true, 'self_key' => $ident['player_key'], 'state' => $state]);
    }

    public static function leave(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['match_code'] ?? '')) ?: '');
        $ident = self::identity();
        if ($code !== '') {
            $st = db()->prepare("SELECT id, status FROM ranked_matches WHERE match_code = ? LIMIT 1");
            $st->execute([$code]);
            $m = $st->fetch();
            if (is_array($m) && $m['status'] === 'waiting') {
                db()->prepare('DELETE FROM ranked_match_players WHERE match_id = ? AND player_key = ?')
                    ->execute([(int) $m['id'], $ident['player_key']]);
            }
        }
        json_response(['ok' => true]);
    }

    // ---------- 管理员赛季切换 ----------
    public static function adminCreateSeason(): never
    {
        if (!csrf_valid()) {
            render_error(419, '页面已过期', '表单校验失败');
        }
        $user = current_user();
        if (!is_admin($user)) {
            render_error(403, '需要管理员权限', '无权操作赛季');
        }
        $code = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim((string) ($_POST['code'] ?? ''))) ?: '');
        $days = 30;
        $pdo = db();
        if ($code === '') {
            $cur = $pdo->query('SELECT code FROM ranked_seasons ORDER BY id DESC LIMIT 1')->fetchColumn();
            $curNum = (is_string($cur) && preg_match('/^S(\d+)$/i', $cur, $m)) ? (int) $m[1] : 0;
            $code = 'S' . ($curNum + 1);
        }
        $now = utc_now();
        $ends = gmdate('Y-m-d H:i:s', time() + 86400 * $days);
        $pdo->beginTransaction();
        try {
            $pdo->exec('UPDATE ranked_seasons SET is_active = 0');
            $pdo->prepare('INSERT INTO ranked_seasons (code, name, starts_at, ends_at, is_active, created_at) VALUES (?, ?, ?, ?, 1, ?)')
                ->execute([$code, $code, $now, $ends, $now]);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            flash_set('error', '创建赛季失败：代号可能重复');
            redirect_to('/admin?tab=ranked', 303);
        }
        zg_audit((int) $user['id'], 'admin_new_season', 'season', $code, $code);
        flash_set('success', '已开启新赛季：' . $code);
        redirect_to('/admin?tab=ranked', 303);
    }

    // =========================================================================
    // 核心热路径：每局独立文件锁（零 SQLite 锁竞争，轻松承载 5 人高频同步）
    // =========================================================================
    private static function hotFilePathByCode(string $code): string
    {
        $dir = zg_resolve_path('storage/tmp');
        zg_ensure_dir($dir, 0700);
        return $dir . '/ranked_code_' . preg_replace('/[^A-Z0-9]/', '', $code) . '.json';
    }

    // 极速零 SQLite 同步路径：比赛进行中（未冲线/未超时）完全不碰数据库，单次响应 < 1ms
    private static function tryFastRacingSync(string $code, array $ident, array $input, int $nowMs): ?array
    {
        $path = self::hotFilePathByCode($code);
        if (!is_file($path)) {
            return null;
        }
        $fp = @fopen($path, 'c+');
        if ($fp === false) {
            return null;
        }
        flock($fp, LOCK_EX);
        try {
            $raw = stream_get_contents($fp);
            $hot = (is_string($raw) && $raw !== '') ? (json_decode($raw, true) ?: null) : null;
            if (!is_array($hot) || ($hot['status'] ?? '') !== 'racing' || empty($hot['roster'])) {
                return null;
            }
            $goalZ = (float) ($hot['goal_z'] ?? -112.0);
            $raceStart = (int) ($hot['race_start_ms'] ?? 0);
            $raceEnd = (int) ($hot['race_end_ms'] ?? 0);
            if ($raceEnd > 0 && $nowMs >= $raceEnd) {
                return null; // 到结算时间，回落 SQLite 结算
            }

            $selfKey = $ident['player_key'];
            $px = is_numeric($input['x'] ?? null) ? (float) $input['x'] : 0.0;
            $py = is_numeric($input['y'] ?? null) ? (float) $input['y'] : 0.9;
            $pz = is_numeric($input['z'] ?? null) ? (float) $input['z'] : 0.0;
            $vx = is_numeric($input['vx'] ?? null) ? (float) $input['vx'] : 0.0;
            $vz = is_numeric($input['vz'] ?? null) ? (float) $input['vz'] : 0.0;
            $yaw = is_numeric($input['yaw'] ?? null) ? (float) $input['yaw'] : 0.0;
            $anim = in_array($input['anim'] ?? '', ['idle', 'walk', 'jump', 'roll'], true) ? (string) $input['anim'] : 'idle';
            $prevFin = (int) (($hot['poses'][$selfKey]['finished_at_ms'] ?? 0));
            $crossedNow = (!empty($input['finished']) || $pz <= ($goalZ + 2.2)) && $prevFin === 0;
            if ($crossedNow) {
                return null; // 刚冲过终点，回落 SQLite 持久化冲线时间戳并触发关门倒计时
            }

            $prog = max(0.0, min(1.0, (-$pz) / abs($goalZ)));
            $hot['poses'][$selfKey] = [
                'x' => round($px, 2),
                'y' => round($py, 2),
                'z' => round($pz, 2),
                'vx' => round($vx, 2),
                'vz' => round($vz, 2),
                'yaw' => round($yaw, 3),
                'anim' => $anim,
                'progress' => round($prog, 4),
                'finished_at_ms' => $prevFin,
                'last_seen_ms' => $nowMs,
            ];

            $elapsedSec = $raceStart > 0 ? max(0.0, ($nowMs - $raceStart) / 1000.0) : 0.0;
            $trackId = (string) ($hot['track_id'] ?? 'sky_dash');
            $avgPoints = (int) ($hot['avg_points'] ?? 1000);
            $matchSeed = (int) ($hot['match_id'] ?? crc32($code));
            $playersOut = [];
            foreach ($hot['roster'] as $r) {
                $pk = (string) $r['player_key'];
                $slot = (int) $r['slot_idx'];
                $isBot = !empty($r['is_bot']);
                $startX = ($slot - 2) * 2.4;
                if ($isBot) {
                    $botFin = (int) ($hot['bot_fin'][$pk] ?? 0);
                    $sim = RankedTracks::simulateBotPose($trackId, $pk, $slot, $elapsedSec, $avgPoints, $matchSeed);
                    if ($sim['finished'] && $botFin === 0) {
                        return null; // AI 首次冲线，回落写入 SQLite 并检查是否全员冲线
                    }
                    $pose = [
                        'x' => $sim['x'],
                        'y' => $sim['y'],
                        'z' => $sim['z'],
                        'vx' => $sim['vx'],
                        'vz' => $sim['vz'],
                        'yaw' => $sim['yaw'],
                        'anim' => $sim['anim'],
                        'progress' => $sim['progress'],
                        'finished_at_ms' => $botFin,
                    ];
                } else {
                    $pose = $hot['poses'][$pk] ?? ['x' => $startX, 'y' => 0.8, 'z' => 0.0, 'vx' => 0.0, 'vz' => 0.0, 'yaw' => 0.0, 'anim' => 'idle', 'progress' => 0.0, 'finished_at_ms' => 0];
                }
                $playersOut[] = [
                    'player_key' => $pk,
                    'display_name' => (string) $r['display_name'],
                    'avatar' => $r['avatar'],
                    'is_bot' => $isBot,
                    'slot_idx' => $slot,
                    'x' => (float) $pose['x'],
                    'y' => (float) $pose['y'],
                    'z' => (float) $pose['z'],
                    'vx' => (float) ($pose['vx'] ?? 0.0),
                    'vz' => (float) ($pose['vz'] ?? 0.0),
                    'yaw' => (float) $pose['yaw'],
                    'anim' => (string) $pose['anim'],
                    'progress' => (float) $pose['progress'],
                    'finished_at_ms' => (int) ($pose['finished_at_ms'] ?? 0),
                    'finish_rank' => 0,
                    'points_delta' => 0,
                    'points_after' => 1000,
                ];
            }

            usort($playersOut, static function (array $a, array $b): int {
                $af = $a['finished_at_ms'] > 0;
                $bf = $b['finished_at_ms'] > 0;
                if ($af && $bf) return $a['finished_at_ms'] <=> $b['finished_at_ms'];
                if ($af !== $bf) return $af ? -1 : 1;
                return $b['progress'] <=> $a['progress'];
            });
            foreach ($playersOut as $i => &$po) {
                $po['live_rank'] = $i + 1;
            }
            unset($po);

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($hot, JSON_UNESCAPED_SLASHES));

            return [
                'match_code' => $code,
                'track_id' => $trackId,
                'track_name' => (string) ($hot['track_name'] ?? '巅峰赛'),
                'status' => 'racing',
                'max_players' => (int) ($hot['max_players'] ?? 5),
                'min_players' => (int) ($hot['min_players'] ?? 2),
                'auto_start_left_ms' => null,
                'countdown_left_ms' => 0,
                'race_elapsed_ms' => $raceStart > 0 ? max(0, $nowMs - $raceStart) : 0,
                'race_left_ms' => max(0, $raceEnd - $nowMs),
                'server_ms' => $nowMs,
                'players' => $playersOut,
            ];
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    private static function buildAndSaveHotState(array $match, array $ident, ?array $input, int $nowMs): array
    {
        $matchId = (int) $match['id'];
        $track = RankedTracks::listTracks()[$match['track_id']] ?? RankedTracks::listTracks()['sky_dash'];
        $goalZ = (float) $track['goalZ'];
        $path = self::hotFilePathByCode((string) $match['match_code']);

        $fp = fopen($path, 'c+');
        if ($fp === false) {
            throw new RuntimeException('Cannot open hot match state file');
        }
        flock($fp, LOCK_EX);
        try {
            $raw = stream_get_contents($fp);
            $hot = (is_string($raw) && $raw !== '') ? (json_decode($raw, true) ?: []) : [];
            if (!is_array($hot['poses'] ?? null)) {
                $hot['poses'] = [];
            }

            $pdo = db();
            $status = (string) $match['status'];
            $countdownAt = (int) $match['countdown_at_ms'];
            $raceStart = (int) $match['race_start_ms'];
            $raceEnd = (int) $match['race_end_ms'];

            // 1. 等待阶段：默认等 5 秒，5 秒内匹配到真人就真人，满 5 秒自动补 AI 到 5 人并立刻发令
            if ($status === 'waiting') {
                $pdo->prepare('UPDATE ranked_match_players SET last_seen_ms = ? WHERE match_id = ? AND player_key = ?')
                    ->execute([$nowMs, $matchId, $ident['player_key']]);
                $pdo->prepare('DELETE FROM ranked_match_players WHERE match_id = ? AND is_bot = 0 AND last_seen_ms < ?')
                    ->execute([$matchId, $nowMs - self::STALE_MS]);
                $cnt = (int) $pdo->query("SELECT COUNT(*) FROM ranked_match_players WHERE match_id = {$matchId}")->fetchColumn();
                if ($cnt >= self::MAX_PLAYERS) {
                    $status = 'countdown';
                    $raceStart = $nowMs + self::COUNTDOWN_MS;
                    $pdo->prepare("UPDATE ranked_matches SET status = 'countdown', race_start_ms = ?, updated_at = ? WHERE id = ?")
                        ->execute([$raceStart, utc_now(), $matchId]);
                } elseif ($cnt >= 1 && $countdownAt > 0 && $nowMs >= $countdownAt) {
                    self::fillBotsIntoMatch($matchId, $nowMs, self::MAX_PLAYERS);
                    $status = 'countdown';
                    $raceStart = $nowMs + self::COUNTDOWN_MS;
                    $pdo->prepare("UPDATE ranked_matches SET status = 'countdown', race_start_ms = ?, updated_at = ? WHERE id = ?")
                        ->execute([$raceStart, utc_now(), $matchId]);
                }
            }

            // 2. 倒计时 -> 正式发令开跑
            if ($status === 'countdown' && $raceStart > 0 && $nowMs >= $raceStart) {
                $status = 'racing';
                $raceEnd = $raceStart + self::RACE_MAX_MS;
                $pdo->prepare("UPDATE ranked_matches SET status = 'racing', race_end_ms = ?, updated_at = ? WHERE id = ?")
                    ->execute([$raceEnd, utc_now(), $matchId]);
            }

            // 3. 更新当前真人玩家热坐标（只写内存缓存文件，不锁 SQLite）
            $selfKey = $ident['player_key'];
            $prevPose = $hot['poses'][$selfKey] ?? [];
            if ($input !== null) {
                $px = is_numeric($input['x'] ?? null) ? (float) $input['x'] : (float) ($prevPose['x'] ?? 0);
                $py = is_numeric($input['y'] ?? null) ? (float) $input['y'] : (float) ($prevPose['y'] ?? 0.9);
                $pz = is_numeric($input['z'] ?? null) ? (float) $input['z'] : (float) ($prevPose['z'] ?? 0);
                $yaw = is_numeric($input['yaw'] ?? null) ? (float) $input['yaw'] : (float) ($prevPose['yaw'] ?? 0);
                $anim = in_array($input['anim'] ?? '', ['idle', 'walk', 'jump', 'roll'], true) ? (string) $input['anim'] : 'idle';
                $prog = max(0.0, min(1.0, (-$pz) / abs($goalZ)));
                $finished = !empty($input['finished']) || ($status === 'racing' && $pz <= ($goalZ + 2.2));

                $finMs = (int) ($prevPose['finished_at_ms'] ?? 0);
                if ($status === 'racing' && $finished && $finMs === 0) {
                    $finMs = $nowMs;
                    $prog = 1.0;
                    $pdo->prepare('UPDATE ranked_match_players SET finished_at_ms = ?, progress = 1.0, last_seen_ms = ? WHERE match_id = ? AND player_key = ? AND finished_at_ms = 0')
                        ->execute([$finMs, $nowMs, $matchId, $selfKey]);
                }

                $hot['poses'][$selfKey] = [
                    'x' => round($px, 2),
                    'y' => round($py, 2),
                    'z' => round($pz, 2),
                    'vx' => round(is_numeric($input['vx'] ?? null) ? (float) $input['vx'] : 0.0, 2),
                    'vz' => round(is_numeric($input['vz'] ?? null) ? (float) $input['vz'] : 0.0, 2),
                    'yaw' => round($yaw, 3),
                    'anim' => $anim,
                    'progress' => round($prog, 4),
                    'finished_at_ms' => $finMs,
                    'last_seen_ms' => $nowMs,
                ];
            }

            // 4. 拉取本局全部选手基础信息并模拟 AI 蛋仔实时位置
            $rows = $pdo->query(
                "SELECT player_key, user_id, display_name, avatar_json, is_bot, slot_idx, finished_at_ms, finish_rank, progress, points_delta, points_after
                 FROM ranked_match_players WHERE match_id = {$matchId} ORDER BY slot_idx ASC"
            )->fetchAll();

            // 计算本局真人平均段位分（供 AI 速度按段位自适应）
            $seasonId = (int) $match['season_id'];
            $avgPoints = (int) ($hot['avg_points'] ?? 0);
            if ($avgPoints <= 0) {
                $ptsSum = 0;
                $ptsCnt = 0;
                $ptSt = $pdo->prepare('SELECT points FROM ranked_profiles WHERE season_id = ? AND user_id = ? LIMIT 1');
                foreach ($rows as $rr) {
                    if ((int) $rr['is_bot'] === 0) {
                        $uPts = 1000;
                        if ($rr['user_id'] !== null) {
                            $ptSt->execute([$seasonId, (int) $rr['user_id']]);
                            $val = $ptSt->fetchColumn();
                            if ($val !== false) $uPts = (int) $val;
                        }
                        $ptsSum += $uPts;
                        $ptsCnt++;
                    }
                }
                $avgPoints = $ptsCnt > 0 ? (int) round($ptsSum / $ptsCnt) : 1000;
            }

            $elapsedSec = ($status === 'racing' && $raceStart > 0) ? max(0.0, ($nowMs - $raceStart) / 1000.0) : 0.0;
            $playersOut = [];
            $firstFinishMs = 0;
            $allRacersFinished = (count($rows) > 0);
            $humanCount = 0;

            foreach ($rows as $r) {
                $pk = (string) $r['player_key'];
                $slot = (int) $r['slot_idx'];
                $isBot = (int) $r['is_bot'] === 1;
                $startX = ($slot - 2) * 2.4;
                $av = json_decode((string) $r['avatar_json'], true) ?: default_avatar();
                if ($isBot) {
                    if (($av['accessory'] ?? 'none') === 'crown') $av['accessory'] = 'none';
                } else {
                    $av = effective_user_avatar($av, $r['user_id'] !== null ? (int) $r['user_id'] : null);
                }

                if ($isBot) {
                    $sim = RankedTracks::simulateBotPose((string) $track['id'], $pk, $slot, ($status === 'racing' || $status === 'finished') ? $elapsedSec : 0.0, $avgPoints, $matchId);
                    $botFinMs = (int) $r['finished_at_ms'];
                    if ($status === 'racing' && $sim['finished'] && $botFinMs === 0) {
                        $botFinMs = $nowMs;
                        $pdo->prepare('UPDATE ranked_match_players SET finished_at_ms = ?, progress = 1.0 WHERE match_id = ? AND player_key = ? AND finished_at_ms = 0')
                            ->execute([$botFinMs, $matchId, $pk]);
                    }
                    if ($botFinMs === 0) {
                        $allRacersFinished = false;
                    }
                    $pose = [
                        'x' => $sim['x'],
                        'y' => $sim['y'],
                        'z' => $sim['z'],
                        'vx' => $sim['vx'],
                        'vz' => $sim['vz'],
                        'yaw' => $sim['yaw'],
                        'anim' => $sim['anim'],
                        'progress' => $sim['progress'],
                        'finished_at_ms' => $botFinMs,
                    ];
                } else {
                    $humanCount++;
                    $p = $hot['poses'][$pk] ?? [
                        'x' => $startX,
                        'y' => 0.8,
                        'z' => 0.0,
                        'vx' => 0.0,
                        'vz' => 0.0,
                        'yaw' => 0.0,
                        'anim' => 'idle',
                        'progress' => (float) $r['progress'],
                        'finished_at_ms' => (int) $r['finished_at_ms'],
                        'last_seen_ms' => $nowMs,
                    ];
                    $finMs = max((int) $r['finished_at_ms'], (int) ($p['finished_at_ms'] ?? 0));
                    $p['finished_at_ms'] = $finMs;
                    if ($finMs === 0 && ($nowMs - (int) ($p['last_seen_ms'] ?? $nowMs)) < self::STALE_MS) {
                        $allRacersFinished = false;
                    }
                    $pose = $p;
                }

                if ($pose['finished_at_ms'] > 0 && ($firstFinishMs === 0 || $pose['finished_at_ms'] < $firstFinishMs)) {
                    $firstFinishMs = (int) $pose['finished_at_ms'];
                }

                $playersOut[] = [
                    'player_key' => $pk,
                    'user_id' => $r['user_id'] !== null ? (int) $r['user_id'] : null,
                    'display_name' => (string) $r['display_name'],
                    'avatar' => $av,
                    'is_bot' => $isBot,
                    'slot_idx' => $slot,
                    'x' => (float) $pose['x'],
                    'y' => (float) $pose['y'],
                    'z' => (float) $pose['z'],
                    'vx' => (float) ($pose['vx'] ?? 0.0),
                    'vz' => (float) ($pose['vz'] ?? 0.0),
                    'yaw' => (float) $pose['yaw'],
                    'anim' => (string) $pose['anim'],
                    'progress' => (float) $pose['progress'],
                    'finished_at_ms' => (int) $pose['finished_at_ms'],
                    'finish_rank' => (int) $r['finish_rank'],
                    'points_delta' => (int) $r['points_delta'],
                    'points_after' => (int) $r['points_after'],
                ];
            }

            // 5. 实时排序计算当前名次
            usort($playersOut, static function (array $a, array $b): int {
                $af = $a['finished_at_ms'] > 0;
                $bf = $b['finished_at_ms'] > 0;
                if ($af && $bf) {
                    return $a['finished_at_ms'] <=> $b['finished_at_ms'];
                }
                if ($af !== $bf) {
                    return $af ? -1 : 1;
                }
                return $b['progress'] <=> $a['progress'];
            });
            foreach ($playersOut as $idx => &$po) {
                $po['live_rank'] = $idx + 1;
            }
            unset($po);

            // 6. 关门倒计时 & 自动结算（允许提前冲线的玩家观战其余选手直到全员冲线或关门倒计时结束）
            if ($status === 'racing') {
                if ($firstFinishMs > 0) {
                    $closeAt = $firstFinishMs + self::POST_FIRST_FINISH_MS;
                    if ($raceEnd === 0 || $closeAt < $raceEnd) {
                        $raceEnd = $closeAt;
                        $pdo->prepare('UPDATE ranked_matches SET race_end_ms = ? WHERE id = ?')->execute([$raceEnd, $matchId]);
                    }
                }
                $shouldFinish = $allRacersFinished || ($raceEnd > 0 && $nowMs >= $raceEnd);
                if ($shouldFinish) {
                    $status = 'finished';
                    $playersOut = self::settleMatch($match, $playersOut, $humanCount, $nowMs);
                }
            }

            // 同步热元数据供零 SQLite 极速通道复用
            $hot['match_id'] = $matchId;
            $hot['avg_points'] = $avgPoints;
            $hot['status'] = $status;
            $hot['track_id'] = (string) $match['track_id'];
            $hot['track_name'] = (string) $track['name'];
            $hot['goal_z'] = $goalZ;
            $hot['race_start_ms'] = $raceStart;
            $hot['race_end_ms'] = $raceEnd;
            $hot['max_players'] = (int) $match['max_players'];
            $hot['min_players'] = (int) $match['min_players'];
            $hot['roster'] = array_map(static function (array $r): array {
                $isB = ((int) $r['is_bot'] === 1);
                $av = json_decode((string) $r['avatar_json'], true) ?: default_avatar();
                if ($isB) {
                    if (($av['accessory'] ?? 'none') === 'crown') $av['accessory'] = 'none';
                } else {
                    $av = effective_user_avatar($av, $r['user_id'] !== null ? (int) $r['user_id'] : null);
                }
                return [
                    'player_key' => (string) $r['player_key'],
                    'display_name' => (string) $r['display_name'],
                    'avatar' => $av,
                    'is_bot' => $isB,
                    'slot_idx' => (int) $r['slot_idx'],
                ];
            }, $rows);
            $hot['bot_fin'] = [];
            foreach ($playersOut as $po) {
                if (!empty($po['is_bot']) && (int) $po['finished_at_ms'] > 0) {
                    $hot['bot_fin'][(string) $po['player_key']] = (int) $po['finished_at_ms'];
                }
            }

            // 写回热状态文件
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($hot, JSON_UNESCAPED_SLASHES));

            $autoStartLeftMs = ($status === 'waiting' && $countdownAt > 0) ? max(0, $countdownAt - $nowMs) : null;
            $countdownLeftMs = ($status === 'countdown' && $raceStart > 0) ? max(0, $raceStart - $nowMs) : 0;
            $raceLeftMs = ($status === 'racing' && $raceEnd > 0) ? max(0, $raceEnd - $nowMs) : 0;

            return [
                'match_code' => (string) $match['match_code'],
                'track_id' => (string) $match['track_id'],
                'track_name' => (string) $track['name'],
                'status' => $status,
                'max_players' => (int) $match['max_players'],
                'min_players' => (int) $match['min_players'],
                'auto_start_left_ms' => $autoStartLeftMs,
                'countdown_left_ms' => $countdownLeftMs,
                'race_elapsed_ms' => ($status === 'racing' && $raceStart > 0) ? max(0, $nowMs - $raceStart) : 0,
                'race_left_ms' => $raceLeftMs,
                'server_ms' => $nowMs,
                'players' => $playersOut,
            ];
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    private static function settleMatch(array $match, array $sortedPlayers, int $humanCount, int $nowMs): array
    {
        $pdo = db();
        $matchId = (int) $match['id'];
        $seasonId = (int) $match['season_id'];
        $now = utc_now();

        $pdo->beginTransaction();
        try {
            $chk = $pdo->prepare("UPDATE ranked_matches SET status = 'finished', race_end_ms = ?, updated_at = ? WHERE id = ? AND status != 'finished'");
            $chk->execute([$nowMs, $now, $matchId]);
            if ($chk->rowCount() === 0) {
                $pdo->rollBack();
                return $sortedPlayers;
            }

            $n = count($sortedPlayers);
            $table = match (true) {
                $n >= 5 => [38, 22, 8, -10, -20],
                $n === 4 => [34, 16, -4, -16],
                $n === 3 => [30, 8, -14],
                default => [24, -12],
            };
            // 若全为 AI 补位（仅 1 名真人），按训练赛温和系数（0.5x）计入赛季分
            $scale = ($humanCount >= 2) ? 1.0 : 0.5;

            foreach ($sortedPlayers as $idx => &$p) {
                $rank = $idx + 1;
                $p['finish_rank'] = $rank;
                $rawDelta = $table[$idx] ?? -12;
                if ($p['finished_at_ms'] > 0 && $rawDelta > 0) {
                    $rawDelta += 4; // 完赛奖励
                }
                $delta = (int) round($rawDelta * $scale);
                $pointsAfter = 1000;

                if (!$p['is_bot'] && $p['user_id'] !== null) {
                    $uid = (int) $p['user_id'];
                    $profSt = $pdo->prepare('SELECT * FROM ranked_profiles WHERE season_id = ? AND user_id = ? LIMIT 1');
                    $profSt->execute([$seasonId, $uid]);
                    $prof = $profSt->fetch();
                    $curPts = is_array($prof) ? (int) $prof['points'] : 1000;
                    $curPeak = is_array($prof) ? (int) $prof['peak_points'] : 1000;
                    $curPlayed = is_array($prof) ? (int) $prof['matches_played'] : 0;
                    $curWins = is_array($prof) ? (int) $prof['wins'] : 0;
                    $curPodiums = is_array($prof) ? (int) $prof['podiums'] : 0;
                    $curStreak = is_array($prof) ? (int) $prof['streak'] : 0;

                    // 青铜段位扣分减半保护
                    if ($delta < 0 && $curPts < 1100) {
                        $delta = (int) ceil($delta / 2);
                    }
                    $newStreak = ($rank === 1) ? ($curStreak + 1) : 0;
                    if ($rank === 1 && $newStreak >= 2) {
                        $delta += 4; // 连胜加分
                    }
                    $pointsAfter = max(800, $curPts + $delta);
                    $newPeak = max($curPeak, $pointsAfter);

                    $pdo->prepare(
                        'INSERT INTO ranked_profiles (season_id, user_id, points, peak_points, matches_played, wins, podiums, streak, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                         ON CONFLICT(season_id, user_id) DO UPDATE SET
                           points = excluded.points,
                           peak_points = excluded.peak_points,
                           matches_played = excluded.matches_played,
                           wins = excluded.wins,
                           podiums = excluded.podiums,
                           streak = excluded.streak,
                           updated_at = excluded.updated_at'
                    )->execute([
                        $seasonId,
                        $uid,
                        $pointsAfter,
                        $newPeak,
                        $curPlayed + 1,
                        $curWins + ($rank === 1 ? 1 : 0),
                        $curPodiums + ($rank <= 3 ? 1 : 0),
                        $newStreak,
                        $now,
                    ]);
                }

                $p['points_delta'] = $delta;
                $p['points_after'] = $pointsAfter;
                $p['tier'] = self::tierForPoints($pointsAfter);

                $pdo->prepare(
                    'UPDATE ranked_match_players SET finish_rank = ?, progress = ?, points_delta = ?, points_after = ? WHERE match_id = ? AND player_key = ?'
                )->execute([$rank, (float) $p['progress'], $delta, $pointsAfter, $matchId, (string) $p['player_key']]);
            }
            unset($p);

            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            zg_log('ranked settle error: ' . $ex->getMessage());
        }

        return $sortedPlayers;
    }

    private static function countMatchPlayers(int $matchId, int $nowMs): int
    {
        $st = db()->prepare('SELECT COUNT(*) FROM ranked_match_players WHERE match_id = ? AND (is_bot = 1 OR last_seen_ms >= ?)');
        $st->execute([$matchId, $nowMs - self::STALE_MS]);
        return (int) $st->fetchColumn();
    }

    private static function cleanupStaleMatches(int $nowMs): void
    {
        $pdo = db();
        $cutoff = $nowMs - self::STALE_MS;
        $pdo->prepare(
            "DELETE FROM ranked_match_players WHERE is_bot = 0 AND last_seen_ms < ? AND match_id IN (SELECT id FROM ranked_matches WHERE status = 'waiting')"
        )->execute([$cutoff]);

        $old = gmdate('Y-m-d H:i:s', time() - 300);
        $pdo->prepare(
            "DELETE FROM ranked_matches WHERE status = 'waiting' AND updated_at < ? AND id NOT IN (SELECT DISTINCT match_id FROM ranked_match_players)"
        )->execute([$old]);
    }

    private static function identity(): array
    {
        $user = current_user();
        if ($user !== null) {
            return [
                'player_key' => 'u_' . (string) $user['zenlc_id'],
                'user_id' => (int) $user['id'],
                'display_name' => (string) $user['display_name'],
                'avatar' => $user['avatar'],
            ];
        }
        $gk = guest_player_key();
        $suffix = strtoupper(substr(hash('crc32b', $gk), 0, 4));
        return [
            'player_key' => 'g_' . $gk,
            'user_id' => null,
            'display_name' => '游客-' . $suffix,
            'avatar' => default_avatar(),
        ];
    }

    private static function genCode(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $s = 'PK';
        for ($i = 0; $i < 4; $i++) {
            $s .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $s;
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
}
