<?php
declare(strict_types=1);

final class RankedController
{
    private const MAX_PLAYERS = 5;
    private const MIN_PLAYERS = 2;
    private const STALE_MS = 18000;
    private const AUTO_FILL_DELAY_MS = 5000;
    private const HIDE_PHASE_MS = 15000;
    private const SEEK_PHASE_MS = 90000;
    private const SEEKER_MAX_HP = 5;
    private const CATCH_RADIUS = 3.15;
    private const DECOY_RADIUS = 3.35;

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
             WHERE m.status IN ('waiting', 'hiding', 'seeking') AND p.is_bot = 0 AND p.last_seen_ms >= ?"
        );
        $st->execute([$cutoff]);
        return (int) $st->fetchColumn();
    }

    // ---------- 网页主入口 / 与 /ranked ----------
    public static function page(): never
    {
        $season = self::activeSeason();
        $user = current_user();
        if ($user !== null) {
            FriendController::touchActive((int) $user['id']);
        }
        $profile = $user !== null ? self::userProfile((int) $season['id'], (int) $user['id']) : null;
        $leaderboard = self::seasonLeaderboard((int) $season['id'], 50);
        $onlineRacers = self::activeRacersCount();

        $daysLeft = max(0, (int) ceil((strtotime((string) $season['ends_at'] . ' UTC') - time()) / 86400));
        $inviteCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['invite'] ?? '')) ?: '');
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
            'selfUserId' => $user !== null ? (int) $user['id'] : null,
            'authenticated' => $user !== null,
            'inviteCode' => $inviteCode,
            'siteUrl' => site_url(),
            'profile' => $profile,
            'csrf' => csrf_token(),
        ];

        render('ranked', [
            'title' => '躲猫猫 · ' . site_name(),
            'season' => $season,
            'daysLeft' => $daysLeft,
            'profile' => $profile,
            'leaderboard' => $leaderboard,
            'onlineRacers' => $onlineRacers,
            'tracks' => RankedTracks::listTracks(),
            'rankedBootstrap' => $bootstrap,
            'nav' => 'ranked',
            'extraScripts' => [
                ['src' => '/assets/engine.js?v=11', 'type' => 'module'],
                ['src' => '/assets/ranked.js?v=11', 'type' => 'module'],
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

        // 先离开旧的等待房间
        $pdo->prepare(
            "DELETE FROM ranked_match_players WHERE player_key = ? AND match_id IN (SELECT id FROM ranked_matches WHERE status = 'waiting')"
        )->execute([$ident['player_key']]);

        $tracks = RankedTracks::listTracks();
        $partyCreate = !empty($body['party_create']);
        $inviteCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['invite_code'] ?? '')) ?: '');
        $reqTrackId = (string) ($body['track_id'] ?? '');
        $match = null;

        if ($inviteCode !== '') {
            $st = $pdo->prepare("SELECT * FROM ranked_matches WHERE match_code = ? AND status = 'waiting' LIMIT 1");
            $st->execute([$inviteCode]);
            $cand = $st->fetch();
            if (!is_array($cand)) {
                json_response(['ok' => false, 'error' => '好友房间已开赛或不存在'], 404);
            }
            $cnt = self::countMatchPlayers((int) $cand['id'], $nowMs);
            if ($cnt >= (int) $cand['max_players']) {
                json_response(['ok' => false, 'error' => '该好友房间已满（5/5）'], 409);
            }
            $match = $cand;
        } elseif (!$partyCreate) {
            // 公开匹配：只进入公开队列（绝不混入好友私密房）
            $cands = $pdo->query("SELECT * FROM ranked_matches WHERE status = 'waiting' AND is_private = 0 ORDER BY id ASC LIMIT 10")->fetchAll();
            foreach ($cands as $cand) {
                if (!isset($tracks[(string) $cand['track_id']])) {
                    continue;
                }
                $cnt = self::countMatchPlayers((int) $cand['id'], $nowMs);
                if ($cnt < (int) $cand['max_players']) {
                    $match = $cand;
                    break;
                }
            }
        }

        if ($match === null) {
            $code = self::genCode();
            $trackId = isset($tracks[$reqTrackId]) ? $reqTrackId : RankedTracks::pickRandomTrackId();
            $isPrivate = $partyCreate ? 1 : 0;
            $hostKey = $partyCreate ? $ident['player_key'] : '';
            $autoFillAt = $partyCreate ? 0 : ($nowMs + self::AUTO_FILL_DELAY_MS);
            $pdo->prepare(
                'INSERT INTO ranked_matches (match_code, season_id, track_id, status, is_private, host_key, max_players, min_players, countdown_at_ms, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$code, (int) $season['id'], $trackId, 'waiting', $isPrivate, $hostKey, self::MAX_PLAYERS, self::MIN_PLAYERS, $autoFillAt, $now, $now]);
            $matchId = (int) $pdo->lastInsertId();
            $match = $pdo->query("SELECT * FROM ranked_matches WHERE id = {$matchId}")->fetch();
        }

        $matchId = (int) $match['id'];
        $existingSlots = $pdo->query("SELECT slot_idx FROM ranked_match_players WHERE match_id = {$matchId}")->fetchAll(PDO::FETCH_COLUMN);
        $slot = 0;
        while (in_array($slot, array_map('intval', $existingSlots), true)) {
            $slot++;
        }

        $preferRaw = (string) ($body['prefer_role'] ?? '');
        $preferRole = $preferRaw === 'seeker' ? 'seeker' : ($preferRaw === 'hider' ? 'hider_strict' : '');

        $pdo->prepare(
            'INSERT INTO ranked_match_players (match_id, player_key, user_id, display_name, avatar_json, is_bot, slot_idx, role, prop_type, last_seen_ms)
             VALUES (?, ?, ?, ?, ?, 0, ?, ?, ?, ?)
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
            $preferRole !== '' ? $preferRole : 'hider',
            '',
            $nowMs,
        ]);

        // 公开局：满 5 名真人立即开局，否则维持 5 秒自动补 AI；好友私密房由房主手动点开始
        $isPriv = ((int) ($match['is_private'] ?? 0) === 1);
        $totalNow = self::countMatchPlayers($matchId, $nowMs);
        if (!$isPriv) {
            if ($totalNow >= self::MAX_PLAYERS) {
                self::assignRolesAndBeginHiding($matchId, $nowMs);
            } elseif ((int) $match['countdown_at_ms'] === 0) {
                $pdo->prepare('UPDATE ranked_matches SET countdown_at_ms = ?, updated_at = ? WHERE id = ?')
                    ->execute([$nowMs + self::AUTO_FILL_DELAY_MS, $now, $matchId]);
            }
        }

        $match = $pdo->query("SELECT * FROM ranked_matches WHERE id = {$matchId}")->fetch();
        $state = self::buildAndSaveHotState($match, $ident, null, $nowMs);

        $trackMeta = $tracks[$match['track_id']] ?? $tracks['candy_town'];
        json_response([
            'ok' => true,
            'self_key' => $ident['player_key'],
            'slot_idx' => $slot,
            'track' => $trackMeta,
            'scene' => RankedTracks::buildScene((string) $trackMeta['id']),
            'state' => $state,
        ]);
    }

    public static function startNow(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $ident = self::identity();
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['match_code'] ?? '')) ?: '');
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM ranked_matches WHERE match_code = ? LIMIT 1');
        $st->execute([$code]);
        $match = $st->fetch();
        if (!is_array($match) || $match['status'] !== 'waiting') {
            json_response(['ok' => false, 'error' => '当前对局已开始'], 400);
        }
        $nowMs = self::nowMs();
        $matchId = (int) $match['id'];
        $fillBots = !isset($body['fill_bots']) || !empty($body['fill_bots']);
        if ($fillBots) {
            self::fillBotsIntoMatch($matchId, $nowMs, self::MAX_PLAYERS);
        } else {
            $cnt = self::countMatchPlayers($matchId, $nowMs);
            if ($cnt < self::MIN_PLAYERS) {
                json_response(['ok' => false, 'error' => '纯好友开赛至少需要 2 名玩家，或选择补 AI 开赛'], 400);
            }
        }
        self::assignRolesAndBeginHiding($matchId, $nowMs);
        json_response(['ok' => true]);
    }

    public static function switchPartyMap(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $ident = self::identity();
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['match_code'] ?? '')) ?: '');
        $trackId = (string) ($body['track_id'] ?? '');
        $tracks = RankedTracks::listTracks();
        if (!isset($tracks[$trackId])) {
            json_response(['ok' => false, 'error' => '地图不存在'], 400);
        }
        $pdo = db();
        $st = $pdo->prepare("SELECT * FROM ranked_matches WHERE match_code = ? AND status = 'waiting' AND is_private = 1 LIMIT 1");
        $st->execute([$code]);
        $match = $st->fetch();
        if (!is_array($match)) {
            json_response(['ok' => false, 'error' => '好友房间不存在或已开赛'], 404);
        }
        if ((string) ($match['host_key'] ?? '') !== '' && (string) $match['host_key'] !== $ident['player_key']) {
            json_response(['ok' => false, 'error' => '仅房主可切换地图'], 403);
        }
        $pdo->prepare('UPDATE ranked_matches SET track_id = ?, updated_at = ? WHERE id = ?')
            ->execute([$trackId, utc_now(), (int) $match['id']]);
        $match['track_id'] = $trackId;
        $state = self::buildAndSaveHotState($match, $ident, null, self::nowMs());
        json_response([
            'ok' => true,
            'track' => $tracks[$trackId],
            'scene' => RankedTracks::buildScene($trackId),
            'state' => $state,
        ]);
    }

    public static function fillBots(): never
    {
        self::startNow();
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
            "INSERT OR IGNORE INTO ranked_match_players (match_id, player_key, user_id, display_name, avatar_json, is_bot, slot_idx, role, prop_type, last_seen_ms)
             VALUES (?, ?, NULL, ?, ?, 1, ?, 'hider', '', ?)"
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

    /**
     * 分配 1 名猎人 (seeker) + 4 名躲藏者 (hider) 并开启 15 秒躲藏期
     */
    private static function assignRolesAndBeginHiding(int $matchId, int $nowMs): void
    {
        $pdo = db();
        $rows = $pdo->query("SELECT player_key, is_bot, role FROM ranked_match_players WHERE match_id = {$matchId} ORDER BY slot_idx ASC")->fetchAll();
        if ($rows === []) {
            return;
        }

        // 若真人显式请求了猎人偏好（例如单人测试想体验猎人），优先满足；否则在全员中随机选 1 名猎人
        $wantSeekers = [];
        $humans = [];
        $bots = [];
        $allKeys = [];
        foreach ($rows as $r) {
            $pk = (string) $r['player_key'];
            $allKeys[] = $pk;
            if ((int) $r['is_bot'] === 0) {
                $humans[] = $pk;
                if (($r['role'] ?? '') === 'seeker') {
                    $wantSeekers[] = $pk;
                }
            } else {
                $bots[] = $pk;
            }
        }

        if ($wantSeekers !== []) {
            $seekerKey = $wantSeekers[random_int(0, count($wantSeekers) - 1)];
        } elseif (count($humans) === 1 && $bots !== []) {
            // 单真人 + 4 AI 时：若显式要求 prefer_hider 则必分配躲藏者；否则 30% 猎人 / 70% 躲藏者
            $humanRolePref = '';
            foreach ($rows as $r) {
                if ((int) $r['is_bot'] === 0) {
                    $humanRolePref = (string) ($r['role'] ?? '');
                    break;
                }
            }
            if ($humanRolePref === 'hider_strict') {
                $seekerKey = $bots[random_int(0, count($bots) - 1)];
            } else {
                $seekerKey = (random_int(1, 100) <= 30)
                    ? $humans[0]
                    : $bots[random_int(0, count($bots) - 1)];
            }
        } else {
            $seekerKey = $allKeys[random_int(0, count($allKeys) - 1)];
        }

        $pdo->prepare("UPDATE ranked_match_players SET role = 'hider', caught_at_ms = 0, catches = 0 WHERE match_id = ?")
            ->execute([$matchId]);
        $pdo->prepare("UPDATE ranked_match_players SET role = 'seeker' WHERE match_id = ? AND player_key = ?")
            ->execute([$matchId, $seekerKey]);

        $seekStartMs = $nowMs + self::HIDE_PHASE_MS;
        $raceEndMs = $seekStartMs + self::SEEK_PHASE_MS;
        $pdo->prepare("UPDATE ranked_matches SET status = 'hiding', countdown_at_ms = ?, race_start_ms = ?, race_end_ms = ?, updated_at = ? WHERE id = ?")
            ->execute([$seekStartMs, $nowMs, $raceEndMs, utc_now(), $matchId]);
    }

    public static function sync(): never
    {
        $body = json_body();
        self::requireCsrf($body);
        $ident = self::identity();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['match_code'] ?? '')) ?: '');
        if ($code === '') {
            json_response(['ok' => false, 'error' => '缺少 match_code'], 400);
        }

        $nowMs = self::nowMs();
        // 优先走零 SQLite 查询的纯内存缓存热文件通道
        $fastState = self::tryFastPropHuntSync($code, $ident, $body, $nowMs);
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
            $st = db()->prepare('SELECT id, status FROM ranked_matches WHERE match_code = ? LIMIT 1');
            $st->execute([$code]);
            $m = $st->fetch();
            if (is_array($m) && $m['status'] === 'waiting') {
                db()->prepare('DELETE FROM ranked_match_players WHERE match_id = ? AND player_key = ?')
                    ->execute([(int) $m['id'], $ident['player_key']]);
            }
        }
        json_response(['ok' => true]);
    }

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
        $pdo = db();
        if ($code === '') {
            $cur = $pdo->query('SELECT code FROM ranked_seasons ORDER BY id DESC LIMIT 1')->fetchColumn();
            $curNum = (is_string($cur) && preg_match('/^S(\d+)$/i', $cur, $m)) ? (int) $m[1] : 0;
            $code = 'S' . ($curNum + 1);
        }
        $now = utc_now();
        $ends = gmdate('Y-m-d H:i:s', time() + 86400 * 30);
        $pdo->beginTransaction();
        try {
            $pdo->exec('UPDATE ranked_seasons SET is_active = 0');
            $pdo->prepare('INSERT INTO ranked_seasons (code, name, starts_at, ends_at, is_active, created_at) VALUES (?, ?, ?, ?, 1, ?)')
                ->execute([$code, $code, $now, $ends, $now]);
            $pdo->commit();
        } catch (Throwable) {
            $pdo->rollBack();
            flash_set('error', '创建赛季失败：代号可能重复');
            redirect_to('/admin?tab=ranked', 303);
        }
        zg_audit((int) $user['id'], 'admin_new_season', 'season', $code, $code);
        flash_set('success', '已开启新赛季：' . $code);
        redirect_to('/admin?tab=ranked', 303);
    }

    // =========================================================================
    // 核心热路径：每局独立文件锁（零 SQLite 锁竞争，75ms 高频同步 < 1ms）
    // =========================================================================
    private static function hotFilePathByCode(string $code): string
    {
        $dir = zg_resolve_path('storage/tmp');
        zg_ensure_dir($dir, 0700);
        return $dir . '/ranked_code_' . preg_replace('/[^A-Z0-9]/', '', $code) . '.json';
    }

    private static function tryFastPropHuntSync(string $code, array $ident, array $input, int $nowMs): ?array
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
            $status = (string) ($hot['status'] ?? '');
            if (!is_array($hot) || !in_array($status, ['hiding', 'seeking'], true) || empty($hot['roster'])) {
                return null;
            }

            $hideStart = (int) ($hot['race_start_ms'] ?? 0);
            $seekStart = (int) ($hot['seek_start_ms'] ?? 0);
            $raceEnd = (int) ($hot['race_end_ms'] ?? 0);
            if ($status === 'hiding' && $seekStart > 0 && $nowMs >= $seekStart) {
                return null; // 切换至追捕阶段，回落 SQLite 持久化状态
            }
            if ($raceEnd > 0 && $nowMs >= $raceEnd) {
                return null; // 到点结算，回落 SQLite
            }

            $selfKey = $ident['player_key'];
            $selfRoster = null;
            foreach ($hot['roster'] as $r) {
                if (($r['player_key'] ?? '') === $selfKey) {
                    $selfRoster = $r;
                    break;
                }
            }
            if ($selfRoster === null) {
                return null;
            }

            $selfRole = (string) ($selfRoster['role'] ?? 'hider');
            $attackSeq = max(0, (int) ($input['attack_seq'] ?? 0));
            $prevAtk = (int) ($hot['poses'][$selfKey]['attack_seq'] ?? 0);
            if ($selfRole === 'seeker' && $status === 'seeking' && $attackSeq > $prevAtk) {
                return null; // 真人猎人发起拍击判定，回落主状态机精确结算命中或扣血
            }

            $prevPose = $hot['poses'][$selfKey] ?? [];
            $caughtMs = (int) ($hot['caught'][$selfKey] ?? 0);
            if ($selfRole === 'seeker' && $status === 'hiding') {
                $sp = RankedTracks::spawnPosition('seeker', 0);
                $px = $sp['x']; $py = $sp['y']; $pz = $sp['z'];
                $vx = 0.0; $vz = 0.0; $yaw = 0.0; $anim = 'idle';
                $propType = ''; $disguised = false; $locked = true;
            } elseif ($caughtMs > 0) {
                $px = (float) ($prevPose['x'] ?? 0.0);
                $py = (float) ($prevPose['y'] ?? 0.5);
                $pz = (float) ($prevPose['z'] ?? 0.0);
                $vx = 0.0; $vz = 0.0; $yaw = (float) ($prevPose['yaw'] ?? 0.0);
                $anim = 'idle'; $propType = ''; $disguised = false; $locked = false;
            } else {
                $px = is_numeric($input['x'] ?? null) ? max(-24.6, min(24.6, (float) $input['x'])) : (float) ($prevPose['x'] ?? 0.0);
                $py = is_numeric($input['y'] ?? null) ? max(0.4, min(12.0, (float) $input['y'])) : (float) ($prevPose['y'] ?? 0.5);
                $pz = is_numeric($input['z'] ?? null) ? max(-24.6, min(24.6, (float) $input['z'])) : (float) ($prevPose['z'] ?? 0.0);
                $vx = is_numeric($input['vx'] ?? null) ? (float) $input['vx'] : 0.0;
                $vz = is_numeric($input['vz'] ?? null) ? (float) $input['vz'] : 0.0;
                $yaw = is_numeric($input['yaw'] ?? null) ? (float) $input['yaw'] : 0.0;
                $anim = in_array($input['anim'] ?? '', ['idle', 'walk', 'jump', 'roll'], true) ? (string) $input['anim'] : 'idle';
                $rawProp = (string) ($input['prop_type'] ?? '');
                $propType = ($selfRole === 'hider' && in_array($rawProp, RankedTracks::PROP_TYPES, true)) ? $rawProp : '';
                $disguised = ($propType !== '' && !empty($input['disguised']));
                $locked = ($selfRole === 'hider' && !empty($input['locked']));
            }

            $hot['poses'][$selfKey] = [
                'x' => round($px, 2),
                'y' => round($py, 2),
                'z' => round($pz, 2),
                'vx' => round($vx, 2),
                'vz' => round($vz, 2),
                'yaw' => round($yaw, 3),
                'anim' => $anim,
                'prop_type' => $propType,
                'disguised' => $disguised,
                'locked' => $locked,
                'attack_seq' => $prevAtk,
                'swing_seq' => (int) ($prevPose['swing_seq'] ?? 0),
                'last_seen_ms' => $nowMs,
            ];

            $matchElapsedSec = $hideStart > 0 ? max(0.0, ($nowMs - $hideStart) / 1000.0) : 0.0;
            $trackId = (string) ($hot['track_id'] ?? 'candy_town');
            $avgPoints = (int) ($hot['avg_points'] ?? 1000);
            $matchSeed = (int) ($hot['match_id'] ?? crc32($code));

            // 先定位猎人当前坐标（若猎人是真人在热缓存取，若是 AI 先做一次预览供躲藏 AI 感知距离）
            $seekerPose = null;
            $botSeekerRow = null;
            foreach ($hot['roster'] as $r) {
                if (($r['role'] ?? '') === 'seeker') {
                    if (empty($r['is_bot'])) {
                        $seekerPose = $hot['poses'][$r['player_key']] ?? RankedTracks::spawnPosition('seeker', 0);
                    } else {
                        $botSeekerRow = $r;
                    }
                    break;
                }
            }

            // 先模拟所有存活躲藏者坐标
            $hiderPoses = [];
            $aliveHidersForBot = [];
            foreach ($hot['roster'] as $r) {
                if (($r['role'] ?? '') !== 'hider') {
                    continue;
                }
                $pk = (string) $r['player_key'];
                $slot = (int) $r['slot_idx'];
                $cMs = (int) ($hot['caught'][$pk] ?? 0);
                if (!empty($r['is_bot'])) {
                    if ($cMs > 0) {
                        $pose = $hot['poses'][$pk] ?? RankedTracks::spawnPosition('hider', $slot);
                        $pose['vx'] = 0.0; $pose['vz'] = 0.0; $pose['anim'] = 'idle';
                        $pose['disguised'] = false; $pose['prop_type'] = ''; $pose['locked'] = false;
                    } else {
                        $pose = RankedTracks::simulateHiderBot($trackId, $pk, $slot, $matchElapsedSec, $avgPoints, $matchSeed, $seekerPose);
                        $hot['poses'][$pk] = $pose;
                    }
                } else {
                    $sp = RankedTracks::spawnPosition('hider', $slot);
                    $pose = $hot['poses'][$pk] ?? [
                        'x' => $sp['x'], 'y' => $sp['y'], 'z' => $sp['z'],
                        'vx' => 0.0, 'vz' => 0.0, 'yaw' => 0.0, 'anim' => 'idle',
                        'prop_type' => '', 'disguised' => false, 'locked' => false,
                    ];
                }
                $hiderPoses[$pk] = $pose;
                if ($cMs === 0) {
                    $aliveHidersForBot[] = array_merge($pose, ['player_key' => $pk]);
                }
            }

            // 若猎人为 AI，模拟猎人巡逻与识破；一旦触发抓获或失误扣血，回落 SQLite 持久化
            if ($botSeekerRow !== null) {
                $spk = (string) $botSeekerRow['player_key'];
                $simS = RankedTracks::simulateSeekerBot($trackId, $spk, $matchElapsedSec, $avgPoints, $matchSeed, $aliveHidersForBot);
                $lastBotCatchMs = (int) ($hot['last_bot_catch_ms'] ?? 0);
                if ($status === 'seeking' && $simS['caught_key'] !== null && ($nowMs - $lastBotCatchMs) >= 2200) {
                    return null; // AI 猎人抓获目标，回落写入 SQLite
                }
                $prevSPose = $hot['poses'][$spk] ?? [];
                $swingSeq = (int) ($prevSPose['swing_seq'] ?? 0);
                if (!empty($simS['whiff_penalty']) && ($nowMs - (int) ($hot['last_bot_whiff_ms'] ?? 0)) > 4000) {
                    $hot['last_bot_whiff_ms'] = $nowMs;
                    $swingSeq++;
                    $curHp = (int) ($hot['seeker_hp'] ?? self::SEEKER_MAX_HP);
                    if ($curHp > 1) {
                        $hot['seeker_hp'] = $curHp - 1;
                    }
                    $hot['last_event'] = ['text' => '猎人拍错了假道具，短暂眩晕！', 'at_ms' => $nowMs];
                }
                $seekerPose = [
                    'x' => $simS['x'], 'y' => $simS['y'], 'z' => $simS['z'],
                    'vx' => $simS['vx'], 'vz' => $simS['vz'], 'yaw' => $simS['yaw'],
                    'anim' => $simS['anim'], 'prop_type' => '', 'disguised' => false, 'locked' => false,
                    'swing_seq' => $swingSeq,
                ];
                $hot['poses'][$spk] = $seekerPose;
            }

            $playersOut = [];
            $aliveHidersCount = 0;
            foreach ($hot['roster'] as $r) {
                $pk = (string) $r['player_key'];
                $role = (string) $r['role'];
                $cMs = (int) ($hot['caught'][$pk] ?? 0);
                if ($role === 'hider' && $cMs === 0) {
                    $aliveHidersCount++;
                }
                $pose = ($role === 'seeker') ? ($seekerPose ?? RankedTracks::spawnPosition('seeker', 0)) : ($hiderPoses[$pk] ?? RankedTracks::spawnPosition('hider', (int) $r['slot_idx']));
                $playersOut[] = [
                    'player_key' => $pk,
                    'display_name' => (string) $r['display_name'],
                    'avatar' => $r['avatar'],
                    'is_bot' => !empty($r['is_bot']),
                    'slot_idx' => (int) $r['slot_idx'],
                    'role' => $role,
                    'x' => (float) ($pose['x'] ?? 0.0),
                    'y' => (float) ($pose['y'] ?? 0.5),
                    'z' => (float) ($pose['z'] ?? 0.0),
                    'vx' => (float) ($pose['vx'] ?? 0.0),
                    'vz' => (float) ($pose['vz'] ?? 0.0),
                    'yaw' => (float) ($pose['yaw'] ?? 0.0),
                    'anim' => (string) ($pose['anim'] ?? 'idle'),
                    'prop_type' => (string) ($pose['prop_type'] ?? ''),
                    'disguised' => !empty($pose['disguised']),
                    'locked' => !empty($pose['locked']),
                    'caught' => $cMs > 0,
                    'caught_at_ms' => $cMs,
                    'catches' => (int) ($hot['catches'][$pk] ?? 0),
                    'swing_seq' => (int) ($pose['swing_seq'] ?? 0),
                    'finish_rank' => 0,
                    'points_delta' => 0,
                    'points_after' => 1000,
                ];
            }

            if ($status === 'seeking' && ($aliveHidersCount === 0 || (int) ($hot['seeker_hp'] ?? self::SEEKER_MAX_HP) <= 0)) {
                return null; // 胜负已分，回落 SQLite 结算
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($hot, JSON_UNESCAPED_SLASHES));

            $phaseLeftMs = $status === 'hiding'
                ? max(0, $seekStart - $nowMs)
                : max(0, $raceEnd - $nowMs);

            return [
                'match_code' => $code,
                'is_private' => !empty($hot['is_private']),
                'host_key' => (string) ($hot['host_key'] ?? ''),
                'track_id' => $trackId,
                'track_name' => (string) ($hot['track_name'] ?? '糖果小镇'),
                'status' => $status,
                'max_players' => (int) ($hot['max_players'] ?? 5),
                'min_players' => (int) ($hot['min_players'] ?? 2),
                'auto_start_left_ms' => null,
                'phase_left_ms' => $phaseLeftMs,
                'match_elapsed_ms' => max(0, $nowMs - $hideStart),
                'alive_hiders' => $aliveHidersCount,
                'total_hiders' => max(1, count($playersOut) - 1),
                'seeker_hp' => (int) ($hot['seeker_hp'] ?? self::SEEKER_MAX_HP),
                'seeker_max_hp' => self::SEEKER_MAX_HP,
                'seeker_stun_left_ms' => max(0, (int) ($hot['seeker_stun_until_ms'] ?? 0) - $nowMs),
                'last_event' => $hot['last_event'] ?? null,
                'winner_team' => '',
                'win_reason' => '',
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
        $tracks = RankedTracks::listTracks();
        $track = $tracks[$match['track_id']] ?? $tracks['candy_town'];
        $trackId = (string) $track['id'];
        $path = self::hotFilePathByCode((string) $match['match_code']);

        $fp = fopen($path, 'c+');
        if ($fp === false) {
            throw new RuntimeException('Cannot open hot match state file');
        }
        flock($fp, LOCK_EX);
        try {
            $raw = stream_get_contents($fp);
            $hot = (is_string($raw) && $raw !== '') ? (json_decode($raw, true) ?: []) : [];
            if (!is_array($hot['poses'] ?? null)) $hot['poses'] = [];
            if (!is_array($hot['caught'] ?? null)) $hot['caught'] = [];
            if (!is_array($hot['catches'] ?? null)) $hot['catches'] = [];
            if (!isset($hot['seeker_hp'])) $hot['seeker_hp'] = self::SEEKER_MAX_HP;

            $pdo = db();
            $status = (string) $match['status'];
            $countdownAt = (int) $match['countdown_at_ms'];
            $hideStart = (int) $match['race_start_ms'];
            $raceEnd = (int) $match['race_end_ms'];

            // 1. 等待阶段：公开局满 5 人或满 5 秒自动补 AI 开局；好友私密房由房主手动点开赛
            $isPrivMatch = ((int) ($match['is_private'] ?? 0) === 1);
            if ($status === 'waiting') {
                $pdo->prepare('UPDATE ranked_match_players SET last_seen_ms = ? WHERE match_id = ? AND player_key = ?')
                    ->execute([$nowMs, $matchId, $ident['player_key']]);
                $pdo->prepare('DELETE FROM ranked_match_players WHERE match_id = ? AND is_bot = 0 AND last_seen_ms < ?')
                    ->execute([$matchId, $nowMs - self::STALE_MS]);
                $cnt = (int) $pdo->query("SELECT COUNT(*) FROM ranked_match_players WHERE match_id = {$matchId}")->fetchColumn();
                if (!$isPrivMatch && ($cnt >= self::MAX_PLAYERS || ($cnt >= 1 && $countdownAt > 0 && $nowMs >= $countdownAt))) {
                    if ($cnt < self::MAX_PLAYERS) {
                        self::fillBotsIntoMatch($matchId, $nowMs, self::MAX_PLAYERS);
                    }
                    self::assignRolesAndBeginHiding($matchId, $nowMs);
                    $match = $pdo->query("SELECT * FROM ranked_matches WHERE id = {$matchId}")->fetch();
                    $status = (string) $match['status'];
                    $countdownAt = (int) $match['countdown_at_ms'];
                    $hideStart = (int) $match['race_start_ms'];
                    $raceEnd = (int) $match['race_end_ms'];
                    $hot['seeker_hp'] = self::SEEKER_MAX_HP;
                    $hot['seeker_stun_until_ms'] = 0;
                    $hot['last_event'] = ['text' => '躲藏开始！15秒后猎人出动', 'at_ms' => $nowMs];
                }
            }

            $seekStart = ($hideStart > 0) ? ($hideStart + self::HIDE_PHASE_MS) : $countdownAt;

            // 2. 15 秒躲藏期结束 -> 正式进入 90 秒猎人追捕期
            if ($status === 'hiding' && $seekStart > 0 && $nowMs >= $seekStart) {
                $status = 'seeking';
                if ($raceEnd <= $seekStart) {
                    $raceEnd = $seekStart + self::SEEK_PHASE_MS;
                }
                $pdo->prepare("UPDATE ranked_matches SET status = 'seeking', race_end_ms = ?, updated_at = ? WHERE id = ?")
                    ->execute([$raceEnd, utc_now(), $matchId]);
                $hot['last_event'] = ['text' => '猎人已出动，小心伪装！', 'at_ms' => $nowMs];
            }

            // 3. 拉取本局选手列表
            $rows = $pdo->query(
                "SELECT player_key, user_id, display_name, avatar_json, is_bot, slot_idx, role, prop_type, caught_at_ms, catches, finish_rank, points_delta, points_after
                 FROM ranked_match_players WHERE match_id = {$matchId} ORDER BY slot_idx ASC"
            )->fetchAll();

            $seasonId = (int) $match['season_id'];
            $avgPoints = (int) ($hot['avg_points'] ?? 0);
            if ($avgPoints <= 0 && $rows !== []) {
                $ptsSum = 0; $ptsCnt = 0;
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

            // 同步 DB 中已有的被抓与抓获数到热缓存
            $selfRole = 'hider';
            foreach ($rows as $r) {
                $pk = (string) $r['player_key'];
                if ((int) $r['caught_at_ms'] > 0) {
                    $hot['caught'][$pk] = (int) $r['caught_at_ms'];
                }
                if ((int) $r['catches'] > 0) {
                    $hot['catches'][$pk] = max((int) ($hot['catches'][$pk] ?? 0), (int) $r['catches']);
                }
                if ($pk === $ident['player_key']) {
                    $selfRole = (string) $r['role'];
                }
            }

            // 4. 更新当前真人上报的姿态
            $selfKey = $ident['player_key'];
            $prevPose = $hot['poses'][$selfKey] ?? [];
            $newHumanAttack = false;
            if ($input !== null && in_array($status, ['hiding', 'seeking'], true)) {
                $selfCaught = (int) ($hot['caught'][$selfKey] ?? 0);
                if ($selfRole === 'seeker' && $status === 'hiding') {
                    $sp = RankedTracks::spawnPosition('seeker', 0);
                    $px = $sp['x']; $py = $sp['y']; $pz = $sp['z'];
                    $vx = 0.0; $vz = 0.0; $yaw = 0.0; $anim = 'idle';
                    $propType = ''; $disguised = false; $locked = true;
                } elseif ($selfCaught > 0) {
                    $px = (float) ($prevPose['x'] ?? 0.0);
                    $py = (float) ($prevPose['y'] ?? 0.5);
                    $pz = (float) ($prevPose['z'] ?? 0.0);
                    $vx = 0.0; $vz = 0.0; $yaw = (float) ($prevPose['yaw'] ?? 0.0);
                    $anim = 'idle'; $propType = ''; $disguised = false; $locked = false;
                } else {
                    $px = is_numeric($input['x'] ?? null) ? max(-24.6, min(24.6, (float) $input['x'])) : (float) ($prevPose['x'] ?? 0.0);
                    $py = is_numeric($input['y'] ?? null) ? max(0.4, min(12.0, (float) $input['y'])) : (float) ($prevPose['y'] ?? 0.5);
                    $pz = is_numeric($input['z'] ?? null) ? max(-24.6, min(24.6, (float) $input['z'])) : (float) ($prevPose['z'] ?? 0.0);
                    $vx = is_numeric($input['vx'] ?? null) ? (float) $input['vx'] : 0.0;
                    $vz = is_numeric($input['vz'] ?? null) ? (float) $input['vz'] : 0.0;
                    $yaw = is_numeric($input['yaw'] ?? null) ? (float) $input['yaw'] : 0.0;
                    $anim = in_array($input['anim'] ?? '', ['idle', 'walk', 'jump', 'roll'], true) ? (string) $input['anim'] : 'idle';
                    $rawProp = (string) ($input['prop_type'] ?? '');
                    $propType = ($selfRole === 'hider' && in_array($rawProp, RankedTracks::PROP_TYPES, true)) ? $rawProp : '';
                    $disguised = ($propType !== '' && !empty($input['disguised']));
                    $locked = ($selfRole === 'hider' && !empty($input['locked']));
                }

                $prevAtk = (int) ($prevPose['attack_seq'] ?? 0);
                $inAtk = max($prevAtk, (int) ($input['attack_seq'] ?? 0));
                $swingSeq = (int) ($prevPose['swing_seq'] ?? 0);
                if ($selfRole === 'seeker' && $status === 'seeking' && $inAtk > $prevAtk) {
                    $newHumanAttack = true;
                    $swingSeq++;
                }

                $hot['poses'][$selfKey] = [
                    'x' => round($px, 2),
                    'y' => round($py, 2),
                    'z' => round($pz, 2),
                    'vx' => round($vx, 2),
                    'vz' => round($vz, 2),
                    'yaw' => round($yaw, 3),
                    'anim' => $anim,
                    'prop_type' => $propType,
                    'disguised' => $disguised,
                    'locked' => $locked,
                    'attack_seq' => $inAtk,
                    'swing_seq' => $swingSeq,
                    'last_seen_ms' => $nowMs,
                ];
            }

            // 5. 模拟 AI 躲藏者与 AI 猎人实时位置
            $matchElapsedSec = ($hideStart > 0 && in_array($status, ['hiding', 'seeking', 'finished'], true))
                ? max(0.0, ($nowMs - $hideStart) / 1000.0)
                : 0.0;

            $seekerKey = '';
            $seekerIsBot = false;
            $seekerPose = RankedTracks::spawnPosition('seeker', 0);
            foreach ($rows as $r) {
                if (($r['role'] ?? '') === 'seeker') {
                    $seekerKey = (string) $r['player_key'];
                    $seekerIsBot = ((int) $r['is_bot'] === 1);
                    if (!$seekerIsBot && isset($hot['poses'][$seekerKey])) {
                        $seekerPose = $hot['poses'][$seekerKey];
                    }
                    break;
                }
            }

            $hiderPoses = [];
            $aliveHidersList = [];
            $humanCount = 0;
            foreach ($rows as $r) {
                $pk = (string) $r['player_key'];
                $isBot = ((int) $r['is_bot'] === 1);
                if (!$isBot) $humanCount++;
                if (($r['role'] ?? '') !== 'hider') continue;

                $slot = (int) $r['slot_idx'];
                $cMs = (int) ($hot['caught'][$pk] ?? 0);
                if ($isBot) {
                    if ($status === 'waiting') {
                        $sp = RankedTracks::spawnPosition('hider', $slot);
                        $pose = ['x' => $sp['x'], 'y' => $sp['y'], 'z' => $sp['z'], 'vx' => 0.0, 'vz' => 0.0, 'yaw' => 0.0, 'anim' => 'idle', 'prop_type' => '', 'disguised' => false, 'locked' => false];
                    } elseif ($cMs > 0) {
                        $pose = $hot['poses'][$pk] ?? RankedTracks::spawnPosition('hider', $slot);
                        $pose['vx'] = 0.0; $pose['vz'] = 0.0; $pose['anim'] = 'idle'; $pose['disguised'] = false; $pose['prop_type'] = ''; $pose['locked'] = false;
                    } else {
                        $pose = RankedTracks::simulateHiderBot($trackId, $pk, $slot, $matchElapsedSec, $avgPoints, $matchId, $seekerPose);
                        $hot['poses'][$pk] = $pose;
                    }
                } else {
                    $sp = RankedTracks::spawnPosition('hider', $slot);
                    $pose = $hot['poses'][$pk] ?? ['x' => $sp['x'], 'y' => $sp['y'], 'z' => $sp['z'], 'vx' => 0.0, 'vz' => 0.0, 'yaw' => 0.0, 'anim' => 'idle', 'prop_type' => '', 'disguised' => false, 'locked' => false];
                }
                $hiderPoses[$pk] = $pose;
                if ($cMs === 0) {
                    $aliveHidersList[$pk] = array_merge($pose, [
                        'player_key' => $pk,
                        'display_name' => (string) $r['display_name'],
                    ]);
                }
            }

            // 6. 处理猎人抓捕判定（真人拍击 或 AI 猎人巡逻抓捕）
            if ($status === 'seeking' && $seekerKey !== '') {
                if (!$seekerIsBot && $newHumanAttack) {
                    $sx = (float) ($seekerPose['x'] ?? 0.0);
                    $sy = (float) ($seekerPose['y'] ?? 0.5);
                    $sz = (float) ($seekerPose['z'] ?? 20.5);

                    $bestTarget = null;
                    $bestDist = self::CATCH_RADIUS;
                    foreach ($aliveHidersList as $hpk => $hp) {
                        $dy = abs((float) $hp['y'] - $sy);
                        $d = hypot((float) $hp['x'] - $sx, (float) $hp['z'] - $sz);
                        if ($dy <= 2.35 && $d <= $bestDist) {
                            $bestDist = $d;
                            $bestTarget = $hp;
                        }
                    }

                    if ($bestTarget !== null) {
                        $ck = (string) $bestTarget['player_key'];
                        $hot['caught'][$ck] = $nowMs;
                        $hot['catches'][$seekerKey] = (int) ($hot['catches'][$seekerKey] ?? 0) + 1;
                        unset($aliveHidersList[$ck]);
                        $pdo->prepare('UPDATE ranked_match_players SET caught_at_ms = ? WHERE match_id = ? AND player_key = ? AND caught_at_ms = 0')
                            ->execute([$nowMs, $matchId, $ck]);
                        $pdo->prepare('UPDATE ranked_match_players SET catches = ? WHERE match_id = ? AND player_key = ?')
                            ->execute([(int) $hot['catches'][$seekerKey], $matchId, $seekerKey]);
                        $hot['last_event'] = ['text' => '抓获了 ' . $bestTarget['display_name'] . '！', 'at_ms' => $nowMs];
                    } else {
                        // 检查是否打到了地图上的静态假道具：若是则扣 1 点生命并减速 1.6 秒防乱打
                        $nearStaticProp = false;
                        foreach (RankedTracks::staticPropPositions($trackId) as $spObj) {
                            if (abs($spObj['y'] - $sy) <= 2.2 && hypot($spObj['x'] - $sx, $spObj['z'] - $sz) <= self::DECOY_RADIUS) {
                                $nearStaticProp = true;
                                break;
                            }
                        }
                        if ($nearStaticProp) {
                            $hot['seeker_hp'] = max(0, (int) ($hot['seeker_hp'] ?? self::SEEKER_MAX_HP) - 1);
                            $hot['seeker_stun_until_ms'] = $nowMs + 1600;
                            $hot['last_event'] = ['text' => '打错假道具！猎人生命 -1 并短暂减速', 'at_ms' => $nowMs];
                        }
                    }
                } elseif ($seekerIsBot) {
                    $simS = RankedTracks::simulateSeekerBot($trackId, $seekerKey, $matchElapsedSec, $avgPoints, $matchId, array_values($aliveHidersList));
                    $prevSPose = $hot['poses'][$seekerKey] ?? [];
                    $swingSeq = (int) ($prevSPose['swing_seq'] ?? 0);
                    $lastBotCatchMs = (int) ($hot['last_bot_catch_ms'] ?? 0);
                    if ($simS['caught_key'] !== null && isset($aliveHidersList[$simS['caught_key']]) && ($nowMs - $lastBotCatchMs) >= 2200) {
                        $ck = (string) $simS['caught_key'];
                        $caughtName = (string) $aliveHidersList[$ck]['display_name'];
                        $hot['caught'][$ck] = $nowMs;
                        $hot['last_bot_catch_ms'] = $nowMs;
                        $hot['catches'][$seekerKey] = (int) ($hot['catches'][$seekerKey] ?? 0) + 1;
                        $swingSeq++;
                        unset($aliveHidersList[$ck]);
                        $pdo->prepare('UPDATE ranked_match_players SET caught_at_ms = ? WHERE match_id = ? AND player_key = ? AND caught_at_ms = 0')
                            ->execute([$nowMs, $matchId, $ck]);
                        $pdo->prepare('UPDATE ranked_match_players SET catches = ? WHERE match_id = ? AND player_key = ?')
                            ->execute([(int) $hot['catches'][$seekerKey], $matchId, $seekerKey]);
                        $hot['last_event'] = ['text' => '猎人识破并抓获了 ' . $caughtName . '！', 'at_ms' => $nowMs];
                    }
                    $seekerPose = [
                        'x' => $simS['x'], 'y' => $simS['y'], 'z' => $simS['z'],
                        'vx' => $simS['vx'], 'vz' => $simS['vz'], 'yaw' => $simS['yaw'],
                        'anim' => $simS['anim'], 'prop_type' => '', 'disguised' => false, 'locked' => false,
                        'swing_seq' => $swingSeq,
                    ];
                    $hot['poses'][$seekerKey] = $seekerPose;
                }
            }

            // 7. 组装全部选手输出数据（严格校验皇冠仅赛季第 1 名可佩戴）
            $playersOut = [];
            $rosterCache = [];
            $aliveHidersCount = 0;
            $totalHiders = 0;

            foreach ($rows as $r) {
                $pk = (string) $r['player_key'];
                $slot = (int) $r['slot_idx'];
                $isBot = ((int) $r['is_bot'] === 1);
                $role = (string) ($r['role'] ?: 'hider');
                $av = json_decode((string) $r['avatar_json'], true) ?: default_avatar();
                if ($isBot) {
                    if (($av['accessory'] ?? 'none') === 'crown') $av['accessory'] = 'none';
                } else {
                    $av = effective_user_avatar($av, $r['user_id'] !== null ? (int) $r['user_id'] : null);
                }

                $cMs = (int) ($hot['caught'][$pk] ?? 0);
                if ($role === 'hider') {
                    $totalHiders++;
                    if ($cMs === 0) $aliveHidersCount++;
                }

                $pose = ($role === 'seeker')
                    ? ($hot['poses'][$pk] ?? $seekerPose)
                    : ($hiderPoses[$pk] ?? RankedTracks::spawnPosition('hider', $slot));

                $rosterCache[] = [
                    'player_key' => $pk,
                    'display_name' => (string) $r['display_name'],
                    'avatar' => $av,
                    'is_bot' => $isBot,
                    'slot_idx' => $slot,
                    'role' => $role,
                ];

                $playersOut[] = [
                    'player_key' => $pk,
                    'user_id' => $r['user_id'] !== null ? (int) $r['user_id'] : null,
                    'display_name' => (string) $r['display_name'],
                    'avatar' => $av,
                    'is_bot' => $isBot,
                    'slot_idx' => $slot,
                    'role' => $role,
                    'x' => (float) ($pose['x'] ?? 0.0),
                    'y' => (float) ($pose['y'] ?? 0.5),
                    'z' => (float) ($pose['z'] ?? 0.0),
                    'vx' => (float) ($pose['vx'] ?? 0.0),
                    'vz' => (float) ($pose['vz'] ?? 0.0),
                    'yaw' => (float) ($pose['yaw'] ?? 0.0),
                    'anim' => (string) ($pose['anim'] ?? 'idle'),
                    'prop_type' => $cMs > 0 ? '' : (string) ($pose['prop_type'] ?? ''),
                    'disguised' => $cMs > 0 ? false : !empty($pose['disguised']),
                    'locked' => $cMs > 0 ? false : !empty($pose['locked']),
                    'caught' => $cMs > 0,
                    'caught_at_ms' => $cMs,
                    'catches' => (int) ($hot['catches'][$pk] ?? 0),
                    'swing_seq' => (int) ($pose['swing_seq'] ?? 0),
                    'finish_rank' => (int) $r['finish_rank'],
                    'points_delta' => (int) $r['points_delta'],
                    'points_after' => (int) $r['points_after'],
                ];
            }

            // 8. 胜负条件与赛季积分结算
            $winnerTeam = (string) ($hot['winner_team'] ?? '');
            $winReason = (string) ($hot['win_reason'] ?? '');
            if ($status === 'seeking') {
                $seekerHp = (int) ($hot['seeker_hp'] ?? self::SEEKER_MAX_HP);
                if ($totalHiders > 0 && $aliveHidersCount === 0) {
                    $status = 'finished';
                    $winnerTeam = 'seeker';
                    $winReason = '猎人全员抓获，猎人获胜！';
                } elseif ($seekerHp <= 0) {
                    $status = 'finished';
                    $winnerTeam = 'hiders';
                    $winReason = '猎人失误耗尽生命，躲藏者获胜！';
                } elseif ($raceEnd > 0 && $nowMs >= $raceEnd) {
                    $status = 'finished';
                    $winnerTeam = 'hiders';
                    $winReason = '追捕时间到，躲藏者存活获胜！';
                }
                if ($status === 'finished') {
                    $hot['winner_team'] = $winnerTeam;
                    $hot['win_reason'] = $winReason;
                    $playersOut = self::settlePropHuntMatch($match, $playersOut, $winnerTeam, $humanCount, $nowMs);
                }
            } elseif ($status === 'finished') {
                usort($playersOut, static fn (array $a, array $b): int => ((int) $a['finish_rank'] ?: 99) <=> ((int) $b['finish_rank'] ?: 99));
            }

            // 9. 持久化热缓存元数据
            $hot['match_id'] = $matchId;
            $hot['is_private'] = $isPrivMatch;
            $hot['host_key'] = (string) ($match['host_key'] ?? '');
            $hot['avg_points'] = $avgPoints;
            $hot['status'] = $status;
            $hot['track_id'] = $trackId;
            $hot['track_name'] = (string) $track['name'];
            $hot['race_start_ms'] = $hideStart;
            $hot['seek_start_ms'] = $seekStart;
            $hot['race_end_ms'] = $raceEnd;
            $hot['max_players'] = (int) $match['max_players'];
            $hot['min_players'] = (int) $match['min_players'];
            $hot['roster'] = $rosterCache;

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode($hot, JSON_UNESCAPED_SLASHES));

            $autoStartLeftMs = ($status === 'waiting' && !$isPrivMatch && $countdownAt > 0) ? max(0, $countdownAt - $nowMs) : null;
            $phaseLeftMs = match ($status) {
                'hiding' => max(0, $seekStart - $nowMs),
                'seeking' => max(0, $raceEnd - $nowMs),
                default => 0,
            };

            return [
                'match_code' => (string) $match['match_code'],
                'is_private' => $isPrivMatch,
                'host_key' => (string) ($match['host_key'] ?? ''),
                'track_id' => $trackId,
                'track_name' => (string) $track['name'],
                'status' => $status,
                'max_players' => (int) $match['max_players'],
                'min_players' => (int) $match['min_players'],
                'auto_start_left_ms' => $autoStartLeftMs,
                'phase_left_ms' => $phaseLeftMs,
                'match_elapsed_ms' => ($hideStart > 0 && $status !== 'waiting') ? max(0, $nowMs - $hideStart) : 0,
                'alive_hiders' => $aliveHidersCount,
                'total_hiders' => max(1, $totalHiders),
                'seeker_hp' => (int) ($hot['seeker_hp'] ?? self::SEEKER_MAX_HP),
                'seeker_max_hp' => self::SEEKER_MAX_HP,
                'seeker_stun_left_ms' => max(0, (int) ($hot['seeker_stun_until_ms'] ?? 0) - $nowMs),
                'last_event' => $hot['last_event'] ?? null,
                'winner_team' => $winnerTeam,
                'win_reason' => $winReason,
                'server_ms' => $nowMs,
                'players' => $playersOut,
                'scene_if_changed' => ($input !== null && !empty($input['client_track_id']) && (string) $input['client_track_id'] !== $trackId)
                    ? RankedTracks::buildScene($trackId)
                    : null,
            ];
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    private static function settlePropHuntMatch(array $match, array $players, string $winnerTeam, int $humanCount, int $nowMs): array
    {
        $pdo = db();
        $matchId = (int) $match['id'];
        $seasonId = (int) $match['season_id'];
        $now = utc_now();

        // 按阵营胜负与生存时长/抓捕数排序
        usort($players, static function (array $a, array $b) use ($winnerTeam): int {
            $aWin = ($winnerTeam === 'seeker' && $a['role'] === 'seeker')
                || ($winnerTeam === 'hiders' && $a['role'] === 'hider' && !$a['caught']);
            $bWin = ($winnerTeam === 'seeker' && $b['role'] === 'seeker')
                || ($winnerTeam === 'hiders' && $b['role'] === 'hider' && !$b['caught']);
            if ($aWin !== $bWin) {
                return $aWin ? -1 : 1;
            }
            if ($a['role'] !== $b['role']) {
                return $a['role'] === 'seeker' ? -1 : 1;
            }
            if (!$a['caught'] && !$b['caught']) {
                return $a['slot_idx'] <=> $b['slot_idx'];
            }
            if ($a['caught'] !== $b['caught']) {
                return $a['caught'] ? 1 : -1;
            }
            return ((int) $b['caught_at_ms']) <=> ((int) $a['caught_at_ms']); // 坚持越久排名越前
        });

        // 为被抓的躲藏者记录被抓先后顺序（越晚被抓分越高）
        $caughtOrder = [];
        $hiderList = array_values(array_filter($players, static fn (array $p): bool => $p['role'] === 'hider' && $p['caught']));
        usort($hiderList, static fn (array $a, array $b): int => ((int) $a['caught_at_ms']) <=> ((int) $b['caught_at_ms']));
        foreach ($hiderList as $i => $hp) {
            $caughtOrder[(string) $hp['player_key']] = $i + 1; // 1=第一个被抓
        }

        $pdo->beginTransaction();
        try {
            $chk = $pdo->prepare("UPDATE ranked_matches SET status = 'finished', race_end_ms = ?, updated_at = ? WHERE id = ? AND status != 'finished'");
            $chk->execute([$nowMs, $now, $matchId]);
            if ($chk->rowCount() === 0) {
                $pdo->rollBack();
                return $players;
            }

            $scale = ($humanCount >= 2) ? 1.0 : 0.65;

            foreach ($players as $idx => &$p) {
                $rank = $idx + 1;
                $p['finish_rank'] = $rank;
                $isWinner = false;

                if ($p['role'] === 'seeker') {
                    $c = (int) $p['catches'];
                    if ($winnerTeam === 'seeker') {
                        $rawDelta = 42;
                        $isWinner = true;
                    } else {
                        $rawDelta = match (true) {
                            $c >= 3 => 20,
                            $c === 2 => 6,
                            $c === 1 => -8,
                            default => -18,
                        };
                    }
                } else {
                    if (!$p['caught']) {
                        $rawDelta = 34;
                        $isWinner = true;
                    } else {
                        $ord = $caughtOrder[(string) $p['player_key']] ?? 1;
                        $rawDelta = match ($ord) {
                            4 => 10,
                            3 => 4,
                            2 => -6,
                            default => -14,
                        };
                    }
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

                    if ($delta < 0 && $curPts < 1100) {
                        $delta = (int) ceil($delta / 2);
                    }
                    $newStreak = $isWinner ? ($curStreak + 1) : 0;
                    if ($isWinner && $newStreak >= 2) {
                        $delta += 4;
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
                        $curWins + ($isWinner ? 1 : 0),
                        $curPodiums + ($rank <= 3 ? 1 : 0),
                        $newStreak,
                        $now,
                    ]);
                }

                $p['points_delta'] = $delta;
                $p['points_after'] = $pointsAfter;
                $p['tier'] = self::tierForPoints($pointsAfter);

                $pdo->prepare(
                    'UPDATE ranked_match_players SET finish_rank = ?, points_delta = ?, points_after = ? WHERE match_id = ? AND player_key = ?'
                )->execute([$rank, $delta, $pointsAfter, $matchId, (string) $p['player_key']]);
            }
            unset($p);

            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            zg_log('prop hunt settle error: ' . $ex->getMessage());
        }

        return $players;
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
        $s = 'PH';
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
