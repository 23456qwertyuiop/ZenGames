<?php
declare(strict_types=1);

final class ZenGamesDatabase
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $dbPath = zg_resolve_path(zg_cfg('DB_PATH', 'storage/zengames.sqlite'));
        if ($dbPath !== ':memory:') {
            zg_ensure_dir(dirname($dbPath), 0700);
        }

        $isNew = ($dbPath === ':memory:' || !is_file($dbPath) || filesize($dbPath) === 0);
        $pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');

        $hasGames = (bool) $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='games'")->fetchColumn();
        $hasMpRooms = (bool) $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='mp_rooms'")->fetchColumn();
        $hasRanked = (bool) $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='ranked_seasons'")->fetchColumn();
        if ($isNew || !$hasGames || !$hasMpRooms || !$hasRanked) {
            $schema = file_get_contents(ZG_ROOT . '/src/schema.sql');
            if ($schema === false) {
                throw new RuntimeException('Cannot read src/schema.sql');
            }
            $pdo->exec($schema);
        }

        self::migrateRankedPropHuntColumns($pdo);

        self::$pdo = $pdo;
        self::seedOfficialShowcase($pdo);
        self::seedActiveSeason($pdo);

        if ($dbPath !== ':memory:' && is_file($dbPath)) {
            @chmod($dbPath, 0600);
        }

        return $pdo;
    }

    public static function resetForTest(): void
    {
        self::$pdo = null;
    }

    private static function migrateRankedPropHuntColumns(PDO $pdo): void
    {
        $cols = [];
        foreach ($pdo->query('PRAGMA table_info(ranked_match_players)')->fetchAll() as $c) {
            $cols[(string) $c['name']] = true;
        }
        $adds = [
            'role' => "TEXT NOT NULL DEFAULT 'hider'",
            'prop_type' => "TEXT NOT NULL DEFAULT 'prop_crate'",
            'caught_at_ms' => 'INTEGER NOT NULL DEFAULT 0',
            'catches' => 'INTEGER NOT NULL DEFAULT 0',
        ];
        foreach ($adds as $name => $def) {
            if (!isset($cols[$name])) {
                $pdo->exec("ALTER TABLE ranked_match_players ADD COLUMN {$name} {$def}");
            }
        }

        // 无损迁移好友联机与私密房字段
        $uCols = [];
        foreach ($pdo->query('PRAGMA table_info(users)')->fetchAll() as $c) {
            $uCols[(string) $c['name']] = true;
        }
        if (!isset($uCols['last_active_ms'])) {
            $pdo->exec('ALTER TABLE users ADD COLUMN last_active_ms INTEGER NOT NULL DEFAULT 0');
        }

        $mCols = [];
        foreach ($pdo->query('PRAGMA table_info(ranked_matches)')->fetchAll() as $c) {
            $mCols[(string) $c['name']] = true;
        }
        if (!isset($mCols['is_private'])) {
            $pdo->exec('ALTER TABLE ranked_matches ADD COLUMN is_private INTEGER NOT NULL DEFAULT 0');
        }
        if (!isset($mCols['host_key'])) {
            $pdo->exec("ALTER TABLE ranked_matches ADD COLUMN host_key TEXT NOT NULL DEFAULT ''");
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS friendships (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                requester_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                addressee_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                status TEXT NOT NULL DEFAULT 'pending',
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                UNIQUE (requester_id, addressee_id)
            );
            CREATE INDEX IF NOT EXISTS idx_friendships_req ON friendships(requester_id, status);
            CREATE INDEX IF NOT EXISTS idx_friendships_addr ON friendships(addressee_id, status);
            CREATE TABLE IF NOT EXISTS friend_invites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                from_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                to_user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                match_code TEXT NOT NULL,
                track_name TEXT NOT NULL DEFAULT '',
                status TEXT NOT NULL DEFAULT 'pending',
                created_at_ms INTEGER NOT NULL,
                expires_at_ms INTEGER NOT NULL
            );
            CREATE INDEX IF NOT EXISTS idx_friend_invites_to ON friend_invites(to_user_id, status, expires_at_ms);
        ");
    }

    private static function seedActiveSeason(PDO $pdo): void
    {
        $cnt = (int) $pdo->query('SELECT COUNT(*) FROM ranked_seasons')->fetchColumn();
        if ($cnt === 0) {
            $now = utc_now();
            $ends = gmdate('Y-m-d H:i:s', time() + 86400 * 30);
            $pdo->prepare(
                'INSERT INTO ranked_seasons (code, name, starts_at, ends_at, is_active, created_at) VALUES (?, ?, ?, ?, 1, ?)'
            )->execute(['S1', 'S1', $now, $ends, $now]);
            return;
        }
        // 将历史中文赛季名统一规范为纯代号（如 S1）
        $pdo->exec('UPDATE ranked_seasons SET name = code WHERE name != code');
    }

    private static function seedOfficialShowcase(PDO $pdo): void
    {
        $now = utc_now();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE zenlc_id = ? LIMIT 1');
        $stmt->execute(['usr_official_zengames']);
        $officialId = $stmt->fetchColumn();
        if ($officialId === false) {
            $insUser = $pdo->prepare(
                'INSERT INTO users (zenlc_id, display_name, theme_key, role, avatar_json, bio, created_at, updated_at, last_login_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $insUser->execute([
                'usr_official_zengames',
                'ZenGames 官方工坊',
                'sky',
                'admin',
                json_encode(default_avatar(), JSON_UNESCAPED_SLASHES),
                '官方示范作品与开发模板出品方',
                $now,
                $now,
                $now,
            ]);
            $officialId = (int) $pdo->lastInsertId();
        } else {
            $officialId = (int) $officialId;
        }

        $insGame = $pdo->prepare(
            'INSERT OR IGNORE INTO games
             (slug, author_id, title, summary, description, engine_mode, category, camera_mode, tags, cover_color,
              scene_json, published_scene_json, status, is_featured, is_official, api_key, db_quota_kb,
              play_count, like_count, version, created_at, updated_at, published_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 4096, ?, ?, 2, ?, ?, ?)'
        );
        $updOfficial = $pdo->prepare(
            'UPDATE games SET summary = ?, description = ?, scene_json = ?, published_scene_json = ?, version = 2, updated_at = ?
             WHERE slug = ? AND is_official = 1 AND version < 2'
        );

        foreach (ZenGamesTemplates::officialShowcaseGames() as $g) {
            $sceneJson = json_encode($g['scene'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $chk = $pdo->prepare('SELECT id, version FROM games WHERE slug = ? LIMIT 1');
            $chk->execute([$g['slug']]);
            $existing = $chk->fetch();
            if (is_array($existing)) {
                if ((int) $existing['version'] < 2) {
                    $updOfficial->execute([$g['summary'], $g['description'], $sceneJson, $sceneJson, $now, $g['slug']]);
                }
                continue;
            }

            $insGame->execute([
                $g['slug'],
                $officialId,
                $g['title'],
                $g['summary'],
                $g['description'],
                $g['engine_mode'],
                $g['category'],
                $g['camera_mode'],
                $g['tags'],
                $g['cover_color'],
                $sceneJson,
                $sceneJson,
                'published',
                $g['is_featured'],
                generate_api_key(),
                $g['seed_plays'],
                $g['seed_likes'],
                $now,
                $now,
                $now,
            ]);

            $gameId = (int) $pdo->lastInsertId();
            if ($gameId > 0 && !empty($g['seed_db'])) {
                self::seedGameDb($pdo, $gameId, $g['seed_db'], $now);
            }
        }
    }

    private static function seedGameDb(PDO $pdo, int $gameId, array $seedDb, string $now): void
    {
        if (!empty($seedDb['kv'])) {
            $st = $pdo->prepare(
                'INSERT OR IGNORE INTO dev_kv_store (game_id, scope, store_key, value_json, updated_at) VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($seedDb['kv'] as $row) {
                $st->execute([
                    $gameId,
                    (string) ($row['scope'] ?? 'global'),
                    (string) $row['key'],
                    json_encode($row['value'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $now,
                ]);
            }
        }
        if (!empty($seedDb['leaderboard'])) {
            $st = $pdo->prepare(
                'INSERT OR IGNORE INTO dev_leaderboards (game_id, board_name, player_key, player_name, score, meta_json, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($seedDb['leaderboard'] as $row) {
                $st->execute([
                    $gameId,
                    (string) ($row['board'] ?? 'main'),
                    (string) $row['player_key'],
                    (string) $row['player_name'],
                    (float) $row['score'],
                    json_encode($row['meta'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    $now,
                ]);
            }
        }
    }
}
