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

    public static function listPublicGames(array $filters = []): array
    {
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
            'newest' => 'g.published_at DESC, g.id DESC',
            'likes' => 'g.like_count DESC, g.play_count DESC, g.id DESC',
            'featured' => 'g.is_featured DESC, g.play_count DESC, g.id DESC',
            default => '(g.play_count * 2 + g.like_count * 5 + g.is_featured * 40) DESC, g.published_at DESC',
        };

        $limit = max(1, min(60, (int) ($filters['limit'] ?? 36)));
        $offset = max(0, (int) ($filters['offset'] ?? 0));

        $sql = 'SELECT g.id, g.slug, g.title, g.summary, g.engine_mode, g.category, g.camera_mode, g.tags,
                       g.cover_color, g.cover_asset_id, g.is_featured, g.is_official,
                       g.play_count, g.like_count, g.published_at, g.updated_at,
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
        foreach ($rows as &$r) {
            $r['cover_url'] = game_cover_url($r);
            $r['online_count'] = $onlineMap[(int) $r['id']] ?? 0;
        }
        return $rows;
    }

    public static function listByAuthor(int $authorId): array
    {
        $stmt = db()->prepare(
            'SELECT g.id, g.slug, g.title, g.summary, g.engine_mode, g.category, g.camera_mode,
                    g.cover_color, g.cover_asset_id, g.status, g.review_note, g.is_featured,
                    g.play_count, g.like_count, g.version, g.created_at, g.updated_at, g.published_at
             FROM games g
             WHERE g.author_id = ?
             ORDER BY g.updated_at DESC, g.id DESC'
        );
        $stmt->execute([$authorId]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['cover_url'] = game_cover_url($r);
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
            'online_count' => (int) ($g['online_count'] ?? 0),
            'author_name' => (string) ($g['author_name'] ?? ''),
            'published_at' => (string) ($g['published_at'] ?? ''),
            'play_url' => site_url() . '/play/' . rawurlencode((string) $g['slug']),
        ];
    }
}
