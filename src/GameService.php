<?php
declare(strict_types=1);

final class GameService
{
    public static function findById(int $id): ?array
    {
        $stmt = db()->prepare(
            'SELECT g.*, u.display_name AS author_name, u.zenlc_id AS author_zenlc_id
             FROM games g JOIN users u ON u.id = g.author_id
             WHERE g.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public static function findBySlug(string $slug): ?array
    {
        $stmt = db()->prepare(
            'SELECT g.*, u.display_name AS author_name, u.zenlc_id AS author_zenlc_id
             FROM games g JOIN users u ON u.id = g.author_id
             WHERE g.slug = ? LIMIT 1'
        );
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    private static bool $weeklyPolicyChecked = false;

    public static function enforceWeeklyRatingPolicy(bool $force = false): int
    {
        if (self::$weeklyPolicyChecked && !$force) {
            return 0;
        }
        self::$weeklyPolicyChecked = true;

        $pdo = db();
        $weekAgo = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        $now = utc_now();

        $stmt = $pdo->prepare(
            "SELECT g.id, g.slug, g.title, g.published_at, u.zenlc_id AS author_zenlc_id,
                    (SELECT COUNT(*) FROM game_ratings r WHERE r.game_id = g.id AND r.updated_at >= ?) AS wk_cnt,
                    (SELECT AVG(r.stars) FROM game_ratings r WHERE r.game_id = g.id AND r.updated_at >= ?) AS wk_avg,
                    (SELECT COUNT(*) FROM game_ratings r WHERE r.game_id = g.id AND r.updated_at >= g.published_at) AS pub_cnt,
                    (SELECT AVG(r.stars) FROM game_ratings r WHERE r.game_id = g.id AND r.updated_at >= g.published_at) AS pub_avg
             FROM games g
             JOIN users u ON u.id = g.author_id
             WHERE g.status = 'published'
               AND g.published_at IS NOT NULL
               AND g.published_at != ''
               AND g.published_at <= ?"
        );
        $stmt->execute([$weekAgo, $weekAgo, $weekAgo]);
        $candidates = $stmt->fetchAll();

        $takenDown = 0;
        $upd = $pdo->prepare("UPDATE games SET status = 'takedown', review_note = ?, updated_at = ? WHERE id = ?");

        foreach ($candidates as $row) {
            $wkCnt = (int) ($row['wk_cnt'] ?? 0);
            $wkAvg = $wkCnt > 0 ? (float) $row['wk_avg'] : null;
            $pubCnt = (int) ($row['pub_cnt'] ?? 0);
            $pubAvg = $pubCnt > 0 ? (float) $row['pub_avg'] : null;

            $shouldTakedown = false;
            $usedAvg = 0.0;
            $usedCnt = 0;
            if ($wkCnt > 0 && $wkAvg !== null && $wkAvg < 2.0) {
                $shouldTakedown = true;
                $usedAvg = $wkAvg;
                $usedCnt = $wkCnt;
            } elseif ($wkCnt === 0 && $pubCnt > 0 && $pubAvg !== null && $pubAvg < 2.0) {
                $shouldTakedown = true;
                $usedAvg = $pubAvg;
                $usedCnt = $pubCnt;
            }

            if (!$shouldTakedown) {
                continue;
            }

            $gid = (int) $row['id'];
            $note = sprintf('近一周评分 %.1f 星（%d 人评分），低于 2 星已自动下架', $usedAvg, $usedCnt);
            $upd->execute([$note, $now, $gid]);
            zg_audit(null, 'auto_takedown_low_rating', 'game', (string) $gid, $row['title'] . ' · ' . $note);
            send_zenlc_notice(
                (string) $row['author_zenlc_id'],
                '作品已自动下架：' . $row['title'],
                '你的自制游戏《' . $row['title'] . '》' . $note . '。优化后可在开发工坊重新上架。',
                '/studio/' . $gid
            );
            $takenDown++;
        }

        return $takenDown;
    }

    public static function refreshGameRatingStats(int $gameId): array
    {
        $pdo = db();
        $st = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(AVG(stars), 0) AS avg_stars FROM game_ratings WHERE game_id = ?');
        $st->execute([$gameId]);
        $row = $st->fetch() ?: ['cnt' => 0, 'avg_stars' => 0];
        $cnt = (int) $row['cnt'];
        $avg = $cnt > 0 ? round((float) $row['avg_stars'], 2) : 0.0;
        $pdo->prepare('UPDATE games SET rating_avg = ?, rating_count = ? WHERE id = ?')->execute([$avg, $cnt, $gameId]);
        return ['rating_avg' => round($avg, 1), 'rating_count' => $cnt];
    }

    public static function ratingSummary(array $game, ?int $userId = null): array
    {
        $pdo = db();
        $gid = (int) $game['id'];
        $weekAgo = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        $pubAt = (string) ($game['published_at'] ?? '');
        $windowStart = ($pubAt !== '' && $pubAt > $weekAgo) ? $pubAt : $weekAgo;

        $allSt = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(AVG(stars), 0) AS avg_stars FROM game_ratings WHERE game_id = ?');
        $allSt->execute([$gid]);
        $all = $allSt->fetch() ?: ['cnt' => 0, 'avg_stars' => 0];

        $wkSt = $pdo->prepare('SELECT COUNT(*) AS cnt, COALESCE(AVG(stars), 0) AS avg_stars FROM game_ratings WHERE game_id = ? AND updated_at >= ?');
        $wkSt->execute([$gid, $windowStart]);
        $wk = $wkSt->fetch() ?: ['cnt' => 0, 'avg_stars' => 0];

        $userStars = 0;
        if ($userId !== null && $userId > 0) {
            $uSt = $pdo->prepare('SELECT stars FROM game_ratings WHERE game_id = ? AND user_id = ? LIMIT 1');
            $uSt->execute([$gid, $userId]);
            $v = $uSt->fetchColumn();
            if ($v !== false) {
                $userStars = (int) $v;
            }
        }

        return [
            'rating_avg' => (int) $all['cnt'] > 0 ? round((float) $all['avg_stars'], 1) : 0.0,
            'rating_count' => (int) $all['cnt'],
            'weekly_rating_avg' => (int) $wk['cnt'] > 0 ? round((float) $wk['avg_stars'], 1) : 0.0,
            'weekly_rating_count' => (int) $wk['cnt'],
            'user_stars' => $userStars,
        ];
    }

    public static function weeklyRatingMap(array $games): array
    {
        if ($games === []) {
            return [];
        }
        $ids = [];
        $pubMap = [];
        foreach ($games as $g) {
            $id = (int) $g['id'];
            $ids[] = $id;
            $pubMap[$id] = (string) ($g['published_at'] ?? '');
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $weekAgo = gmdate('Y-m-d H:i:s', time() - 7 * 86400);
        $params = array_merge($ids, [$weekAgo]);
        $stmt = db()->prepare(
            "SELECT game_id, stars, updated_at FROM game_ratings WHERE game_id IN ({$placeholders}) AND updated_at >= ?"
        );
        $stmt->execute($params);

        $buckets = [];
        foreach ($stmt->fetchAll() as $r) {
            $gid = (int) $r['game_id'];
            $pubAt = $pubMap[$gid] ?? '';
            if ($pubAt !== '' && (string) $r['updated_at'] < $pubAt) {
                continue;
            }
            if (!isset($buckets[$gid])) {
                $buckets[$gid] = ['sum' => 0, 'cnt' => 0];
            }
            $buckets[$gid]['sum'] += (int) $r['stars'];
            $buckets[$gid]['cnt']++;
        }

        $out = [];
        foreach ($buckets as $gid => $b) {
            $out[$gid] = [
                'avg' => $b['cnt'] > 0 ? round($b['sum'] / $b['cnt'], 1) : 0.0,
                'count' => $b['cnt'],
            ];
        }
        return $out;
    }

    public static function listPublicGames(array $filters = []): array
    {
        self::enforceWeeklyRatingPolicy();
        $where = ["g.status = 'published'"];
        $params = [];

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $where[] = '(g.title LIKE ? OR g.summary LIKE ? OR g.tags LIKE ? OR u.display_name LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }

        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '' && $category !== 'all' && array_key_exists($category, ZG_CATEGORIES)) {
            $where[] = 'g.category = ?';
            $params[] = $category;
        }

        $mode = trim((string) ($filters['mode'] ?? ''));
        if (in_array($mode, ['2d', '3d'], true)) {
            $where[] = 'g.engine_mode = ?';
            $params[] = $mode;
        }

        $sort = trim((string) ($filters['sort'] ?? 'hot'));
        $orderBy = match ($sort) {
            'rating' => 'g.rating_avg DESC, g.rating_count DESC, g.play_count DESC, g.id DESC',
            'newest' => 'g.published_at DESC, g.id DESC',
            'likes' => 'g.like_count DESC, g.play_count DESC, g.id DESC',
            'featured' => 'g.is_featured DESC, g.rating_avg DESC, g.play_count DESC, g.id DESC',
            default => '(g.play_count * 2 + g.like_count * 5 + g.rating_avg * g.rating_count * 4 + g.is_featured * 40) DESC, g.published_at DESC',
        };

        $limit = max(1, min(60, (int) ($filters['limit'] ?? 36)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));

        $sql = 'SELECT g.id, g.slug, g.title, g.summary, g.engine_mode, g.category, g.camera_mode, g.tags,
                       g.cover_color, g.cover_asset_id, g.is_featured, g.is_official,
                       g.play_count, g.like_count, g.rating_avg, g.rating_count, g.published_at, g.updated_at,
                       u.display_name AS author_name
                FROM games g
                JOIN users u ON u.id = g.author_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY ' . $orderBy . '
                LIMIT ' . $limit . ' OFFSET ' . $offset;

        $stmt = db()->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();
        $onlineMap = class_exists('MultiplayerController') ? MultiplayerController::activeOnlineCounts() : [];
        $weeklyMap = self::weeklyRatingMap($rows);
        foreach ($rows as &$r) {
            $gid = (int) $r['id'];
            $r['cover_url'] = game_cover_url($r);
            $r['online_count'] = $onlineMap[$gid] ?? 0;
            $r['rating_avg'] = round((float) ($r['rating_avg'] ?? 0), 1);
            $r['rating_count'] = (int) ($r['rating_count'] ?? 0);
            $r['weekly_rating_avg'] = $weeklyMap[$gid]['avg'] ?? 0.0;
            $r['weekly_rating_count'] = $weeklyMap[$gid]['count'] ?? 0;
        }
        return $rows;
    }

    public static function listByAuthor(int $authorId): array
    {
        self::enforceWeeklyRatingPolicy();
        $stmt = db()->prepare(
            'SELECT g.id, g.slug, g.title, g.summary, g.engine_mode, g.category, g.camera_mode,
                    g.cover_color, g.cover_asset_id, g.status, g.review_note, g.is_featured,
                    g.play_count, g.like_count, g.rating_avg, g.rating_count, g.version, g.created_at, g.updated_at, g.published_at
             FROM games g
             WHERE g.author_id = ?
             ORDER BY g.updated_at DESC, g.id DESC'
        );
        $stmt->execute([$authorId]);
        $rows = $stmt->fetchAll();
        $weeklyMap = self::weeklyRatingMap($rows);
        foreach ($rows as &$r) {
            $gid = (int) $r['id'];
            $r['cover_url'] = game_cover_url($r);
            $r['rating_avg'] = round((float) ($r['rating_avg'] ?? 0), 1);
            $r['rating_count'] = (int) ($r['rating_count'] ?? 0);
            $r['weekly_rating_avg'] = $weeklyMap[$gid]['avg'] ?? 0.0;
            $r['weekly_rating_count'] = $weeklyMap[$gid]['count'] ?? 0;
        }
        return $rows;
    }

    public static function listAssets(int $gameId): array
    {
        $stmt = db()->prepare('SELECT id, game_id, filename, asset_type, mime_type, size_bytes, created_at FROM game_assets WHERE game_id = ? ORDER BY id DESC');
        $stmt->execute([$gameId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['url'] = '/media/games/' . $gameId . '/' . (int) $r['id'] . '/' . rawurlencode((string) $r['filename']);
        }
        return $rows;
    }

    public static function canManageGame(?array $user, array $game): bool
    {
        if ($user === null) {
            return false;
        }
        return is_admin($user) || (int) $game['author_id'] === (int) $user['id'];
    }

    public static function dbUsageBytes(int $gameId): int
    {
        $pdo = db();
        $st1 = $pdo->prepare('SELECT COALESCE(SUM(LENGTH(store_key) + LENGTH(value_json)), 0) FROM dev_kv_store WHERE game_id = ?');
        $st1->execute([$gameId]);
        $b1 = (int) $st1->fetchColumn();

        $st2 = $pdo->prepare('SELECT COALESCE(SUM(LENGTH(collection_name) + LENGTH(doc_id) + LENGTH(data_json)), 0) FROM dev_collections WHERE game_id = ?');
        $st2->execute([$gameId]);
        $b2 = (int) $st2->fetchColumn();

        $st3 = $pdo->prepare('SELECT COALESCE(SUM(LENGTH(player_name) + LENGTH(meta_json) + 32), 0) FROM dev_leaderboards WHERE game_id = ?');
        $st3->execute([$gameId]);
        $b3 = (int) $st3->fetchColumn();

        return $b1 + $b2 + $b3;
    }

    public static function saveBase64Cover(int $gameId, string $dataUrl): ?int
    {
        if (!preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            return null;
        }
        $ext = $m[1] === 'jpeg' ? 'jpg' : $m[1];
        $mime = 'image/' . $m[1];
        $bin = base64_decode($m[2], true);
        if (!is_string($bin) || strlen($bin) < 64 || strlen($bin) > 2097152) {
            return null;
        }

        $uploadRoot = zg_resolve_path(zg_cfg('UPLOAD_DIR', 'storage/uploads'));
        $dir = $uploadRoot . '/games/' . $gameId;
        zg_ensure_dir($dir, 0700);
        $diskName = 'cover_' . bin2hex(random_bytes(6)) . '.' . $ext;
        $rel = 'games/' . $gameId . '/' . $diskName;
        file_put_contents($uploadRoot . '/' . $rel, $bin);
        @chmod($uploadRoot . '/' . $rel, 0600);

        $pdo = db();
        $stmt = $pdo->prepare(
            'INSERT INTO game_assets (game_id, filename, asset_type, mime_type, storage_rel, size_bytes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$gameId, 'cover.' . $ext, 'cover', $mime, $rel, strlen($bin), utc_now()]);
        $assetId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE games SET cover_asset_id = ? WHERE id = ?')->execute([$assetId, $gameId]);
        return $assetId;
    }

    public static function publicCardPayload(array $g): array
    {
        return [
            'id' => (int) $g['id'],
            'slug' => (string) $g['slug'],
            'title' => (string) $g['title'],
            'summary' => (string) $g['summary'],
            'engine_mode' => (string) $g['engine_mode'],
            'category' => (string) $g['category'],
            'category_label' => ZG_CATEGORIES[$g['category']] ?? (string) $g['category'],
            'camera_mode' => (string) $g['camera_mode'],
            'tags' => array_values(array_filter(array_map('trim', explode(',', (string) ($g['tags'] ?? ''))))),
            'cover_color' => (string) $g['cover_color'],
            'cover_url' => game_cover_url($g),
            'is_featured' => (bool) ((int) ($g['is_featured'] ?? 0)),
            'is_official' => (bool) ((int) ($g['is_official'] ?? 0)),
            'play_count' => (int) ($g['play_count'] ?? 0),
            'like_count' => (int) ($g['like_count'] ?? 0),
            'rating_avg' => round((float) ($g['rating_avg'] ?? 0), 1),
            'rating_count' => (int) ($g['rating_count'] ?? 0),
            'weekly_rating_avg' => round((float) ($g['weekly_rating_avg'] ?? 0), 1),
            'weekly_rating_count' => (int) ($g['weekly_rating_count'] ?? 0),
            'online_count' => (int) ($g['online_count'] ?? 0),
            'author_name' => (string) ($g['author_name'] ?? ''),
            'published_at' => (string) ($g['published_at'] ?? ''),
            'play_url' => site_url() . '/play/' . rawurlencode((string) $g['slug']),
        ];
    }
}
