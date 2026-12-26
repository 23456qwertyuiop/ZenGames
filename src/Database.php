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
        self::migrateRatingAndCleanup($pdo);

        self::$pdo = $pdo;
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

    private static function migrateRatingAndCleanup(PDO $pdo): void
    {
        $gCols = [];
        foreach ($pdo->query('PRAGMA table_info(games)')->fetchAll() as $c) {
            $gCols[(string) $c['name']] = true;
        }
        if (!isset($gCols['rating_avg'])) {
            $pdo->exec('ALTER TABLE games ADD COLUMN rating_avg REAL NOT NULL DEFAULT 0');
        }
        if (!isset($gCols['rating_count'])) {
            $pdo->exec('ALTER TABLE games ADD COLUMN rating_count INTEGER NOT NULL DEFAULT 0');
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS game_ratings (
                game_id INTEGER NOT NULL REFERENCES games(id) ON DELETE CASCADE,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                stars INTEGER NOT NULL CHECK (stars >= 1 AND stars <= 5),
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                PRIMARY KEY (game_id, user_id)
            );
            CREATE INDEX IF NOT EXISTS idx_game_ratings_game_time ON game_ratings(game_id, updated_at DESC);
        ");

        // 删除旧版内置示范游戏，自制图栏仅保留玩家自制作品
        $pdo->exec('DELETE FROM games WHERE is_official = 1');

        // 取消审核制后，将遗留的待审核自制作品直接上架
        $now = utc_now();
        $pdo->prepare(
            "UPDATE games
             SET status = 'published',
                 published_scene_json = COALESCE(published_scene_json, scene_json),
                 published_at = COALESCE(published_at, ?),
                 review_note = '',
                 updated_at = ?
             WHERE status = 'pending_review'"
        )->execute([$now, $now]);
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
}
