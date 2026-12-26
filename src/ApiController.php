<?php
declare(strict_types=1);

final class ApiController
{
    public static function health(): never
    {
        $pdo = db();
        $games = (int) $pdo->query("SELECT COUNT(*) FROM games WHERE status = 'published'")->fetchColumn();
        json_response([
            'ok' => true,
            'site' => site_name(),
            'published_games' => $games,
            'time' => gmdate('c'),
        ]);
    }

    // ---------- 公开 JSON API（供 Flutter 客户端与前端检索） ----------
    public static function listGames(): never
    {
        $games = GameService::listPublicGames([
            'q' => $_GET['q'] ?? '',
            'category' => $_GET['category'] ?? '',
            'mode' => $_GET['mode'] ?? '',
            'sort' => $_GET['sort'] ?? 'hot',
            'limit' => $_GET['limit'] ?? 36,
            'offset' => $_GET['offset'] ?? 0,
        ]);
        $items = array_map([GameService::class, 'publicCardPayload'], $games);
        json_response([
            'ok' => true,
            'site_name' => site_name(),
            'site_url' => site_url(),
            'categories' => ZG_CATEGORIES,
            'items' => $items,
        ]);
    }

    public static function getGameDetail(string $slug): never
    {
        GameService::enforceWeeklyRatingPolicy();
        $game = GameService::findBySlug($slug);
        $user = current_user();
        if ($game === null) {
            json_response(['ok' => false, 'error' => '游戏不存在'], 404);
        }
        if ($game['status'] !== 'published' && !GameService::canManageGame($user, $game)) {
            json_response(['ok' => false, 'error' => '该游戏尚未上架'], 403);
        }

        $pdo = db();
        $lbStmt = $pdo->prepare(
            'SELECT player_name, score, updated_at FROM dev_leaderboards WHERE game_id = ? AND board_name = ? ORDER BY score DESC, updated_at ASC LIMIT 20'
        );
        $lbStmt->execute([(int) $game['id'], 'main']);

        $cmStmt = $pdo->prepare(
            'SELECT c.id, c.body, c.created_at, u.display_name AS author_name
             FROM game_comments c JOIN users u ON u.id = c.user_id
             WHERE c.game_id = ? ORDER BY c.id DESC LIMIT 50'
        );
        $cmStmt->execute([(int) $game['id']]);

        $liked = false;
        if ($user !== null) {
            $lk = $pdo->prepare('SELECT 1 FROM game_likes WHERE game_id = ? AND user_id = ?');
            $lk->execute([(int) $game['id'], (int) $user['id']]);
            $liked = (bool) $lk->fetchColumn();
        }

        $rating = GameService::ratingSummary($game, $user !== null ? (int) $user['id'] : null);
        $payload = GameService::publicCardPayload(array_merge($game, $rating));
        $payload['description'] = (string) $game['description'];
        $payload['status'] = (string) $game['status'];
        $payload['liked'] = $liked;
        $payload['user_stars'] = $rating['user_stars'];
        $payload['leaderboard'] = $lbStmt->fetchAll();
        $payload['comments'] = $cmStmt->fetchAll();
        json_response(['ok' => true, 'game' => $payload]);
    }

    public static function me(): never
    {
        $user = current_user();
        if ($user === null) {
            json_response(['ok' => true, 'authenticated' => false, 'user' => null, 'theme' => active_theme(null)]);
        }
        json_response([
            'ok' => true,
            'authenticated' => true,
            'theme' => active_theme($user),
            'user' => [
                'id' => (int) $user['id'],
                'zenlc_id' => (string) $user['zenlc_id'],
                'display_name' => (string) $user['display_name'],
                'role' => is_admin($user) ? 'admin' : 'user',
                'theme_key' => (string) $user['theme_key'],
                'avatar' => $user['avatar'],
            ],
        ]);
    }

    // ---------- 主题、角色外观、互动 ----------
    public static function setTheme(): never
    {
        self::requireCsrf();
        $body = json_body();
        $theme = (string) ($body['theme'] ?? $_POST['theme'] ?? 'sky');
        if (!in_array($theme, ZG_THEMES, true)) {
            json_response(['ok' => false, 'error' => '无效的主题'], 400);
        }
        $_SESSION['guest_theme'] = $theme;
        $user = current_user();
        if ($user !== null) {
            db()->prepare('UPDATE users SET theme_key = ?, updated_at = ? WHERE id = ?')
                ->execute([$theme, utc_now(), (int) $user['id']]);
        }
        json_response(['ok' => true, 'theme' => $theme]);
    }

    public static function saveAvatar(): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $body = json_body();
        $avatar = normalize_avatar($body['avatar'] ?? $body);
        if ($avatar['accessory'] === 'crown' && !user_can_wear_crown((int) $user['id'])) {
            json_response(['ok' => false, 'error' => '皇冠仅当前赛季第 1 名可佩戴'], 403);
        }
        db()->prepare('UPDATE users SET avatar_json = ?, updated_at = ? WHERE id = ?')
            ->execute([json_encode($avatar, JSON_UNESCAPED_SLASHES), utc_now(), (int) $user['id']]);
        json_response(['ok' => true, 'avatar' => $avatar]);
    }

    public static function recordPlay(string $slug): never
    {
        self::requireCsrf();
        $game = GameService::findBySlug($slug);
        if ($game === null) {
            json_response(['ok' => false, 'error' => '游戏不存在'], 404);
        }
        db()->prepare('UPDATE games SET play_count = play_count + 1 WHERE id = ?')->execute([(int) $game['id']]);
        json_response(['ok' => true, 'play_count' => (int) $game['play_count'] + 1]);
    }

    public static function toggleLike(string $slug): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $game = GameService::findBySlug($slug);
        if ($game === null || $game['status'] !== 'published') {
            json_response(['ok' => false, 'error' => '游戏不存在或未上架'], 404);
        }
        $pdo = db();
        $chk = $pdo->prepare('SELECT 1 FROM game_likes WHERE game_id = ? AND user_id = ?');
        $chk->execute([(int) $game['id'], (int) $user['id']]);
        if ($chk->fetchColumn()) {
            $pdo->prepare('DELETE FROM game_likes WHERE game_id = ? AND user_id = ?')->execute([(int) $game['id'], (int) $user['id']]);
            $liked = false;
        } else {
            $pdo->prepare('INSERT INTO game_likes (game_id, user_id, created_at) VALUES (?, ?, ?)')->execute([(int) $game['id'], (int) $user['id'], utc_now()]);
            $liked = true;
        }
        $cnt = (int) $pdo->query('SELECT COUNT(*) FROM game_likes WHERE game_id = ' . (int) $game['id'])->fetchColumn();
        // 官方游戏保留初始示范赞数作为基数不会变负
        $newLikes = max($cnt, (int) $game['like_count'] + ($liked ? 1 : -1));
        if ((int) $game['is_official'] === 0) {
            $newLikes = $cnt;
        }
        $pdo->prepare('UPDATE games SET like_count = ? WHERE id = ?')->execute([$newLikes, (int) $game['id']]);
        json_response(['ok' => true, 'liked' => $liked, 'like_count' => $newLikes]);
    }

    public static function rateGame(string $slug): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $game = GameService::findBySlug($slug);
        if ($game === null || $game['status'] !== 'published') {
            json_response(['ok' => false, 'error' => '游戏不存在或未上架'], 404);
        }
        $body = json_body();
        $stars = (int) ($body['stars'] ?? $_POST['stars'] ?? 0);
        if ($stars < 1 || $stars > 5) {
            json_response(['ok' => false, 'error' => '评分需在 1 到 5 星之间'], 400);
        }

        $gid = (int) $game['id'];
        $uid = (int) $user['id'];
        $now = utc_now();

        db()->prepare(
            'INSERT INTO game_ratings (game_id, user_id, stars, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(game_id, user_id) DO UPDATE SET stars = excluded.stars, updated_at = excluded.updated_at'
        )->execute([$gid, $uid, $stars, $now, $now]);

        GameService::refreshGameRatingStats($gid);
        GameService::enforceWeeklyRatingPolicy(true);

        $fresh = GameService::findById($gid) ?? $game;
        $summary = GameService::ratingSummary($fresh, $uid);
        json_response([
            'ok' => true,
            'user_stars' => $summary['user_stars'],
            'rating_avg' => $summary['rating_avg'],
            'rating_count' => $summary['rating_count'],
            'weekly_rating_avg' => $summary['weekly_rating_avg'],
            'weekly_rating_count' => $summary['weekly_rating_count'],
            'status' => (string) $fresh['status'],
            'auto_takedown' => ($fresh['status'] === 'takedown'),
        ]);
    }

    public static function addComment(string $slug): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $game = GameService::findBySlug($slug);
        if ($game === null || $game['status'] !== 'published') {
            json_response(['ok' => false, 'error' => '游戏不存在'], 404);
        }
        $body = json_body();
        $text = trim((string) ($body['body'] ?? $_POST['body'] ?? ''));
        if ($text === '' || mb_strlen($text) > 500) {
            json_response(['ok' => false, 'error' => '评论长度需在 1~500 字之间'], 400);
        }
        $now = utc_now();
        $stmt = db()->prepare('INSERT INTO game_comments (game_id, user_id, body, created_at) VALUES (?, ?, ?, ?)');
        $stmt->execute([(int) $game['id'], (int) $user['id'], $text, $now]);
        json_response([
            'ok' => true,
            'comment' => [
                'id' => (int) db()->lastInsertId(),
                'author_name' => (string) $user['display_name'],
                'body' => $text,
                'created_at' => fmt_time($now),
            ],
        ]);
    }

    // ---------- 开发者工坊 Studio APIs ----------
    public static function createGame(): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $body = json_body();
        $templateId = (string) ($body['template'] ?? $_POST['template'] ?? '3d_obby');
        $templates = ZenGamesTemplates::listTemplates();
        $tpl = $templates[$templateId] ?? $templates['3d_blank'];

        $title = trim((string) ($body['title'] ?? $_POST['title'] ?? ''));
        if ($title === '') {
            $title = '我的新游戏 ' . date('md-Hi');
        }
        $title = mb_substr($title, 0, 60);

        $engineMode = (string) ($body['engine_mode'] ?? $tpl['engine_mode']);
        if (!in_array($engineMode, ['2d', '3d'], true)) {
            $engineMode = $tpl['engine_mode'];
        }
        $scene = ZenGamesTemplates::buildScene($templateId);
        $scene['mode'] = $engineMode;
        $category = (string) ($body['category'] ?? $tpl['category']);
        if (!array_key_exists($category, ZG_CATEGORIES)) {
            $category = 'adventure';
        }
        $cameraMode = (string) ($scene['camera']['mode'] ?? ($engineMode === '2d' ? 'side_2d' : 'third_person'));

        $slug = generate_slug();
        $now = utc_now();
        $stmt = db()->prepare(
            'INSERT INTO games (slug, author_id, title, summary, description, engine_mode, category, camera_mode, tags, cover_color, scene_json, status, api_key, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $slug,
            (int) $user['id'],
            $title,
            mb_substr((string) ($body['summary'] ?? $tpl['summary']), 0, 200),
            '',
            $engineMode,
            $category,
            $cameraMode,
            $engineMode === '3d' ? '3D,原创' : '2D,原创',
            (string) $tpl['cover_color'],
            json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'draft',
            generate_api_key(),
            $now,
            $now,
        ]);
        $id = (int) db()->lastInsertId();
        zg_audit((int) $user['id'], 'game_create', 'game', (string) $id, $title);
        json_response(['ok' => true, 'id' => $id, 'slug' => $slug, 'studio_url' => '/studio/' . $id]);
    }

    public static function saveGame(int $id): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $game = GameService::findById($id);
        if ($game === null || !GameService::canManageGame($user, $game)) {
            json_response(['ok' => false, 'error' => '游戏不存在或无权限'], 403);
        }

        $body = json_body();
        $title = mb_substr(trim((string) ($body['title'] ?? $game['title'])), 0, 60);
        if ($title === '') {
            json_response(['ok' => false, 'error' => '游戏名称不能为空'], 400);
        }
        $summary = mb_substr(trim((string) ($body['summary'] ?? $game['summary'])), 0, 200);
        $description = mb_substr(trim((string) ($body['description'] ?? $game['description'])), 0, 2000);
        $category = (string) ($body['category'] ?? $game['category']);
        if (!array_key_exists($category, ZG_CATEGORIES)) {
            $category = (string) $game['category'];
        }
        $tags = mb_substr(trim((string) ($body['tags'] ?? $game['tags'])), 0, 120);
        $coverColor = (string) ($body['cover_color'] ?? $game['cover_color']);
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $coverColor) !== 1) {
            $coverColor = (string) $game['cover_color'];
        }

        $scene = $body['scene'] ?? null;
        if (is_array($scene)) {
            $sceneJson = json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if (!is_string($sceneJson) || strlen($sceneJson) > 4194304) {
                json_response(['ok' => false, 'error' => '场景数据过大（上限 4MB）'], 400);
            }
            $engineMode = (($scene['mode'] ?? $game['engine_mode']) === '2d') ? '2d' : '3d';
            $cameraMode = (string) ($scene['camera']['mode'] ?? $game['camera_mode']);
            if (!array_key_exists($cameraMode, ZG_CAMERA_MODES)) {
                $cameraMode = $engineMode === '2d' ? 'side_2d' : 'third_person';
            }
        } else {
            $sceneJson = (string) $game['scene_json'];
            $engineMode = (string) $game['engine_mode'];
            $cameraMode = (string) $game['camera_mode'];
        }

        $now = utc_now();
        $stmt = db()->prepare(
            'UPDATE games SET title = ?, summary = ?, description = ?, engine_mode = ?, category = ?, camera_mode = ?, tags = ?, cover_color = ?, scene_json = ?, version = version + 1, updated_at = ? WHERE id = ?'
        );
        $stmt->execute([$title, $summary, $description, $engineMode, $category, $cameraMode, $tags, $coverColor, $sceneJson, $now, $id]);

        $coverUrl = game_cover_url($game);
        if (!empty($body['cover_data_url']) && is_string($body['cover_data_url'])) {
            $newAssetId = GameService::saveBase64Cover($id, $body['cover_data_url']);
            if ($newAssetId !== null) {
                $coverUrl = '/media/games/' . $id . '/' . $newAssetId . '/cover';
            }
        }

        json_response([
            'ok' => true,
            'saved_at' => fmt_time($now),
            'version' => (int) $game['version'] + 1,
            'cover_url' => $coverUrl,
        ]);
    }

    public static function publishGame(int $id): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $game = GameService::findById($id);
        if ($game === null || !GameService::canManageGame($user, $game)) {
            json_response(['ok' => false, 'error' => '无权操作该游戏'], 403);
        }
        $now = utc_now();
        $alreadyPublished = ($game['status'] === 'published' && !empty($game['published_at']));
        $publishedAt = $alreadyPublished ? (string) $game['published_at'] : $now;

        db()->prepare(
            "UPDATE games
             SET status = 'published',
                 published_scene_json = scene_json,
                 review_note = '',
                 published_at = ?,
                 updated_at = ?
             WHERE id = ?"
        )->execute([$publishedAt, $now, $id]);

        zg_audit((int) $user['id'], 'game_publish', 'game', (string) $id, (string) $game['title']);
        json_response([
            'ok' => true,
            'status' => 'published',
            'status_label' => ZG_STATUS_LABELS['published'],
            'play_url' => '/play/' . (string) $game['slug'],
            'updated_only' => $alreadyPublished,
        ]);
    }

    public static function deleteGame(int $id): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $game = GameService::findById($id);
        if ($game === null || !GameService::canManageGame($user, $game)) {
            json_response(['ok' => false, 'error' => '无权删除该游戏'], 403);
        }
        db()->prepare('DELETE FROM games WHERE id = ?')->execute([$id]);
        zg_audit((int) $user['id'], 'game_delete', 'game', (string) $id, (string) $game['title']);
        json_response(['ok' => true]);
    }

    public static function uploadAsset(int $id): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $game = GameService::findById($id);
        if ($game === null || !GameService::canManageGame($user, $game)) {
            json_response(['ok' => false, 'error' => '无权上传素材'], 403);
        }
        if (empty($_FILES['file']) || !is_array($_FILES['file']) || (int) $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            json_response(['ok' => false, 'error' => '请选择有效的上传文件'], 400);
        }
        $file = $_FILES['file'];
        $size = (int) $file['size'];
        if ($size <= 0 || $size > 20971520) {
            json_response(['ok' => false, 'error' => '单个素材不能超过 20MB'], 400);
        }

        $origName = (string) ($file['name'] ?? 'asset');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowed = [
            'glb' => ['model_glb', 'model/gltf-binary'],
            'png' => ['image', 'image/png'],
            'jpg' => ['image', 'image/jpeg'],
            'jpeg' => ['image', 'image/jpeg'],
            'webp' => ['image', 'image/webp'],
            'wav' => ['audio', 'audio/wav'],
            'mp3' => ['audio', 'audio/mpeg'],
            'ogg' => ['audio', 'audio/ogg'],
        ];
        if (!isset($allowed[$ext])) {
            json_response(['ok' => false, 'error' => '仅支持 .glb 3D 模型、PNG/JPG/WEBP 图片与 WAV/MP3/OGG 音频'], 400);
        }

        [$assetType, $mime] = $allowed[$ext];
        $isCover = (($_POST['purpose'] ?? '') === 'cover' && $assetType === 'image');
        if ($isCover) {
            $assetType = 'cover';
        }

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($origName)) ?: ('asset.' . $ext);
        $uploadRoot = zg_resolve_path(zg_cfg('UPLOAD_DIR', 'storage/uploads'));
        $dir = $uploadRoot . '/games/' . $id;
        zg_ensure_dir($dir, 0700);

        $diskName = bin2hex(random_bytes(8)) . '.' . $ext;
        $storageRel = 'games/' . $id . '/' . $diskName;
        if (!move_uploaded_file((string) $file['tmp_name'], $uploadRoot . '/' . $storageRel)) {
            json_response(['ok' => false, 'error' => '保存素材失败'], 500);
        }
        @chmod($uploadRoot . '/' . $storageRel, 0600);

        $pdo = db();
        $stmt = $pdo->prepare(
            'INSERT INTO game_assets (game_id, filename, asset_type, mime_type, storage_rel, size_bytes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$id, $safeName, $assetType, $mime, $storageRel, $size, utc_now()]);
        $assetId = (int) $pdo->lastInsertId();
        if ($isCover) {
            $pdo->prepare('UPDATE games SET cover_asset_id = ? WHERE id = ?')->execute([$assetId, $id]);
        }

        json_response([
            'ok' => true,
            'asset' => [
                'id' => $assetId,
                'filename' => $safeName,
                'asset_type' => $assetType,
                'size_bytes' => $size,
                'url' => '/media/games/' . $id . '/' . $assetId . '/' . rawurlencode($safeName),
            ],
        ]);
    }

    public static function deleteAsset(int $gameId, int $assetId): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $game = GameService::findById($gameId);
        if ($game === null || !GameService::canManageGame($user, $game)) {
            json_response(['ok' => false, 'error' => '无权删除素材'], 403);
        }
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM game_assets WHERE id = ? AND game_id = ? LIMIT 1');
        $st->execute([$assetId, $gameId]);
        $asset = $st->fetch();
        if (is_array($asset)) {
            $full = zg_resolve_path(zg_cfg('UPLOAD_DIR', 'storage/uploads')) . '/' . ltrim((string) $asset['storage_rel'], '/');
            if (is_file($full)) {
                @unlink($full);
            }
            $pdo->prepare('DELETE FROM game_assets WHERE id = ?')->execute([$assetId]);
            if ((int) ($game['cover_asset_id'] ?? 0) === $assetId) {
                $pdo->prepare('UPDATE games SET cover_asset_id = NULL WHERE id = ?')->execute([$gameId]);
            }
        }
        json_response(['ok' => true]);
    }

    public static function exportZip(int $id): never
    {
        $user = current_user();
        $game = GameService::findById($id);
        if ($game === null || !GameService::canManageGame($user, $game)) {
            render_error(403, '无权导出', '只有该游戏的创作者或管理员可以导出游戏包。');
        }
        try {
            $zipPath = ZipService::exportGameZip($game);
        } catch (Throwable $ex) {
            render_error(500, '导出失败', $ex->getMessage());
        }
        $dlName = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) $game['slug']) . '.zengame.zip';
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $dlName . '"');
        header('Content-Length: ' . (string) filesize($zipPath));
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }

    public static function importZip(): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        if (empty($_FILES['zip']) || !is_array($_FILES['zip']) || (int) $_FILES['zip']['error'] !== UPLOAD_ERR_OK) {
            json_response(['ok' => false, 'error' => '请选择有效的 .zip 游戏包文件'], 400);
        }
        $targetId = isset($_POST['target_game_id']) && ctype_digit((string) $_POST['target_game_id'])
            ? (int) $_POST['target_game_id']
            : null;
        try {
            $game = ZipService::importGameZip((string) $_FILES['zip']['tmp_name'], $user, $targetId);
        } catch (Throwable $ex) {
            json_response(['ok' => false, 'error' => $ex->getMessage()], 400);
        }
        json_response([
            'ok' => true,
            'id' => (int) $game['id'],
            'slug' => (string) $game['slug'],
            'title' => (string) $game['title'],
            'studio_url' => '/studio/' . (int) $game['id'],
        ]);
    }

    public static function rotateApiKey(int $id): never
    {
        self::requireCsrf();
        $user = self::requireUserJson();
        $game = GameService::findById($id);
        if ($game === null || !GameService::canManageGame($user, $game)) {
            json_response(['ok' => false, 'error' => '无权操作'], 403);
        }
        $newKey = generate_api_key();
        db()->prepare('UPDATE games SET api_key = ?, updated_at = ? WHERE id = ?')->execute([$newKey, utc_now(), $id]);
        json_response(['ok' => true, 'api_key' => $newKey]);
    }

    // ---------- 开发者专属云数据库 API (ZenDB: KV / Collections / Leaderboard) ----------
    private static function resolveDbContext(string $slug, bool $write = false): array
    {
        $game = GameService::findBySlug($slug);
        if ($game === null) {
            json_response(['ok' => false, 'error' => '游戏数据库不存在'], 404);
        }
        $user = current_user();
        $headerKey = (string) ($_SERVER['HTTP_X_GAME_KEY'] ?? '');
        $byApiKey = ($headerKey !== '' && hash_equals((string) $game['api_key'], $headerKey));
        $isOwner = $byApiKey || GameService::canManageGame($user, $game);

        if ($game['status'] !== 'published' && !$isOwner) {
            json_response(['ok' => false, 'error' => '该游戏尚未上架'], 403);
        }
        if ($write && !$byApiKey) {
            self::requireCsrf();
        }

        $playerScope = $user !== null ? ('player:' . $user['zenlc_id']) : ('guest:' . guest_player_key());
        $playerName = $user !== null ? (string) $user['display_name'] : '游客玩家';
        return [$game, $user, $isOwner, $playerScope, $playerName];
    }

    public static function dbOverview(string $slug): never
    {
        [$game, , $isOwner] = self::resolveDbContext($slug, false);
        $pdo = db();
        $gid = (int) $game['id'];

        $kvCount = (int) $pdo->query("SELECT COUNT(*) FROM dev_kv_store WHERE game_id = {$gid}")->fetchColumn();
        $colNames = $pdo->query("SELECT collection_name, COUNT(*) AS cnt FROM dev_collections WHERE game_id = {$gid} GROUP BY collection_name ORDER BY collection_name ASC")->fetchAll();
        $boards = $pdo->query("SELECT board_name, COUNT(*) AS cnt FROM dev_leaderboards WHERE game_id = {$gid} GROUP BY board_name ORDER BY board_name ASC")->fetchAll();
        $usedBytes = GameService::dbUsageBytes($gid);

        json_response([
            'ok' => true,
            'game_slug' => (string) $game['slug'],
            'quota_kb' => (int) $game['db_quota_kb'],
            'used_bytes' => $usedBytes,
            'kv_count' => $kvCount,
            'collections' => $colNames,
            'leaderboards' => $boards,
            'api_key' => $isOwner ? (string) $game['api_key'] : null,
            'is_owner' => $isOwner,
        ]);
    }

    public static function dbKvGet(string $slug): never
    {
        [$game, , $isOwner, $playerScope] = self::resolveDbContext($slug, false);
        $scopeReq = (string) ($_GET['scope'] ?? 'player');
        $scope = ($scopeReq === 'global') ? 'global' : (($scopeReq === 'all' && $isOwner) ? 'all' : $playerScope);
        $key = trim((string) ($_GET['key'] ?? ''));

        $pdo = db();
        if ($key !== '' && $scope !== 'all') {
            $st = $pdo->prepare('SELECT store_key, scope, value_json, updated_at FROM dev_kv_store WHERE game_id = ? AND scope = ? AND store_key = ? LIMIT 1');
            $st->execute([(int) $game['id'], $scope, $key]);
            $row = $st->fetch();
            json_response([
                'ok' => true,
                'found' => is_array($row),
                'key' => $key,
                'scope' => $scope,
                'value' => is_array($row) ? json_decode((string) $row['value_json'], true) : null,
                'updated_at' => is_array($row) ? (string) $row['updated_at'] : null,
            ]);
        }

        if ($scope === 'all') {
            $st = $pdo->prepare('SELECT store_key, scope, value_json, updated_at FROM dev_kv_store WHERE game_id = ? ORDER BY updated_at DESC LIMIT 200');
            $st->execute([(int) $game['id']]);
        } else {
            $st = $pdo->prepare('SELECT store_key, scope, value_json, updated_at FROM dev_kv_store WHERE game_id = ? AND scope = ? ORDER BY store_key ASC LIMIT 200');
            $st->execute([(int) $game['id'], $scope]);
        }
        $items = [];
        foreach ($st->fetchAll() as $r) {
            $items[] = [
                'key' => (string) $r['store_key'],
                'scope' => (string) $r['scope'],
                'value' => json_decode((string) $r['value_json'], true),
                'updated_at' => (string) $r['updated_at'],
            ];
        }
        json_response(['ok' => true, 'scope' => $scope, 'items' => $items]);
    }

    public static function dbKvSet(string $slug): never
    {
        [$game, , $isOwner, $playerScope] = self::resolveDbContext($slug, true);
        $body = json_body();
        $scopeReq = (string) ($body['scope'] ?? 'player');
        if ($scopeReq === 'global' && !$isOwner) {
            json_response(['ok' => false, 'error' => '普通玩家仅可写入个人 player 存档，global 需开发者权限'], 403);
        }
        $scope = ($scopeReq === 'global') ? 'global' : ($isOwner && str_starts_with($scopeReq, 'player:') ? $scopeReq : $playerScope);
        $key = trim((string) ($body['key'] ?? ''));
        if ($key === '' || mb_strlen($key) > 80 || preg_match('/^[A-Za-z0-9._:-]+$/', $key) !== 1) {
            json_response(['ok' => false, 'error' => '键名仅限字母、数字及 . _ : -（最长 80）'], 400);
        }
        $valueJson = json_encode($body['value'] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($valueJson) || strlen($valueJson) > 65536) {
            json_response(['ok' => false, 'error' => '单条数据不能超过 64KB'], 400);
        }
        if (GameService::dbUsageBytes((int) $game['id']) + strlen($valueJson) > ((int) $game['db_quota_kb']) * 1024) {
            json_response(['ok' => false, 'error' => '已达到该游戏的开发者数据库配额上限'], 413);
        }
        $now = utc_now();
        db()->prepare(
            'INSERT INTO dev_kv_store (game_id, scope, store_key, value_json, updated_at) VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(game_id, scope, store_key) DO UPDATE SET value_json = excluded.value_json, updated_at = excluded.updated_at'
        )->execute([(int) $game['id'], $scope, $key, $valueJson, $now]);
        json_response(['ok' => true, 'scope' => $scope, 'key' => $key, 'updated_at' => $now]);
    }

    public static function dbKvDelete(string $slug): never
    {
        [$game, , $isOwner, $playerScope] = self::resolveDbContext($slug, true);
        $body = json_body();
        $scopeReq = (string) ($body['scope'] ?? 'player');
        if ($scopeReq === 'global' && !$isOwner) {
            json_response(['ok' => false, 'error' => '无权删除全局键值'], 403);
        }
        $scope = $isOwner && $scopeReq !== 'player' ? $scopeReq : $playerScope;
        $key = trim((string) ($body['key'] ?? ''));
        db()->prepare('DELETE FROM dev_kv_store WHERE game_id = ? AND scope = ? AND store_key = ?')
            ->execute([(int) $game['id'], $scope, $key]);
        json_response(['ok' => true]);
    }

    public static function dbCollectionQuery(string $slug, string $name): never
    {
        [$game, , $isOwner, $playerScope] = self::resolveDbContext($slug, false);
        $col = self::cleanCollectionName($name);
        $scopeFilter = (string) ($_GET['scope'] ?? 'auto');
        $pdo = db();
        if ($isOwner && $scopeFilter === 'all') {
            $st = $pdo->prepare('SELECT doc_id, owner_scope, data_json, created_at, updated_at FROM dev_collections WHERE game_id = ? AND collection_name = ? ORDER BY updated_at DESC LIMIT 200');
            $st->execute([(int) $game['id'], $col]);
        } elseif ($scopeFilter === 'player') {
            $st = $pdo->prepare('SELECT doc_id, owner_scope, data_json, created_at, updated_at FROM dev_collections WHERE game_id = ? AND collection_name = ? AND owner_scope = ? ORDER BY updated_at DESC LIMIT 200');
            $st->execute([(int) $game['id'], $col, $playerScope]);
        } else {
            $st = $pdo->prepare("SELECT doc_id, owner_scope, data_json, created_at, updated_at FROM dev_collections WHERE game_id = ? AND collection_name = ? AND (owner_scope = 'global' OR owner_scope = ?) ORDER BY updated_at DESC LIMIT 200");
            $st->execute([(int) $game['id'], $col, $playerScope]);
        }
        $docs = [];
        foreach ($st->fetchAll() as $r) {
            $docs[] = [
                'doc_id' => (string) $r['doc_id'],
                'owner_scope' => (string) $r['owner_scope'],
                'data' => json_decode((string) $r['data_json'], true),
                'created_at' => (string) $r['created_at'],
                'updated_at' => (string) $r['updated_at'],
            ];
        }
        json_response(['ok' => true, 'collection' => $col, 'items' => $docs]);
    }

    public static function dbCollectionUpsert(string $slug, string $name): never
    {
        [$game, , $isOwner, $playerScope] = self::resolveDbContext($slug, true);
        $col = self::cleanCollectionName($name);
        $body = json_body();
        $scopeReq = (string) ($body['scope'] ?? ($isOwner ? 'global' : 'player'));
        $ownerScope = ($scopeReq === 'global' && $isOwner) ? 'global' : $playerScope;
        $docId = preg_replace('/[^A-Za-z0-9._-]/', '', (string) ($body['doc_id'] ?? ''));
        if ($docId === '') {
            $docId = 'doc_' . bin2hex(random_bytes(6));
        }
        $data = $body['data'] ?? [];
        if (!is_array($data)) {
            json_response(['ok' => false, 'error' => '文档 data 必须是 JSON 对象'], 400);
        }
        $dataJson = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($dataJson) || strlen($dataJson) > 65536) {
            json_response(['ok' => false, 'error' => '单条文档不能超过 64KB'], 400);
        }
        if (GameService::dbUsageBytes((int) $game['id']) + strlen($dataJson) > ((int) $game['db_quota_kb']) * 1024) {
            json_response(['ok' => false, 'error' => '已超出开发者数据库配额'], 413);
        }
        $now = utc_now();
        db()->prepare(
            'INSERT INTO dev_collections (game_id, collection_name, doc_id, owner_scope, data_json, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(game_id, collection_name, doc_id) DO UPDATE SET data_json = excluded.data_json, updated_at = excluded.updated_at
             WHERE dev_collections.owner_scope = excluded.owner_scope OR ?'
        )->execute([(int) $game['id'], $col, $docId, $ownerScope, $dataJson, $now, $now, $isOwner ? 1 : 0]);
        json_response(['ok' => true, 'collection' => $col, 'doc_id' => $docId, 'owner_scope' => $ownerScope, 'updated_at' => $now]);
    }

    public static function dbCollectionDelete(string $slug, string $name): never
    {
        [$game, , $isOwner, $playerScope] = self::resolveDbContext($slug, true);
        $col = self::cleanCollectionName($name);
        $body = json_body();
        $docId = trim((string) ($body['doc_id'] ?? ''));
        if ($docId === '') {
            json_response(['ok' => false, 'error' => '缺少 doc_id'], 400);
        }
        if ($isOwner) {
            db()->prepare('DELETE FROM dev_collections WHERE game_id = ? AND collection_name = ? AND doc_id = ?')
                ->execute([(int) $game['id'], $col, $docId]);
        } else {
            db()->prepare('DELETE FROM dev_collections WHERE game_id = ? AND collection_name = ? AND doc_id = ? AND owner_scope = ?')
                ->execute([(int) $game['id'], $col, $docId, $playerScope]);
        }
        json_response(['ok' => true]);
    }

    public static function dbLeaderboardTop(string $slug, string $board): never
    {
        [$game] = self::resolveDbContext($slug, false);
        $boardName = self::cleanCollectionName($board);
        $limit = max(1, min(50, (int) ($_GET['limit'] ?? 20)));
        $st = db()->prepare(
            'SELECT player_key, player_name, score, meta_json, updated_at FROM dev_leaderboards WHERE game_id = ? AND board_name = ? ORDER BY score DESC, updated_at ASC LIMIT ' . $limit
        );
        $st->execute([(int) $game['id'], $boardName]);
        $rows = [];
        $rank = 1;
        foreach ($st->fetchAll() as $r) {
            $rows[] = [
                'rank' => $rank++,
                'player_name' => (string) $r['player_name'],
                'score' => (float) $r['score'],
                'meta' => json_decode((string) $r['meta_json'], true) ?: [],
                'updated_at' => fmt_time((string) $r['updated_at']),
            ];
        }
        json_response(['ok' => true, 'board' => $boardName, 'items' => $rows]);
    }

    public static function dbLeaderboardSubmit(string $slug, string $board): never
    {
        [$game, , , $playerScope, $playerName] = self::resolveDbContext($slug, true);
        $boardName = self::cleanCollectionName($board);
        $body = json_body();
        $score = (float) ($body['score'] ?? 0);
        if (!is_finite($score) || $score < -1e9 || $score > 1e9) {
            json_response(['ok' => false, 'error' => '无效的分数'], 400);
        }
        $meta = is_array($body['meta'] ?? null) ? $body['meta'] : [];
        $now = utc_now();
        db()->prepare(
            'INSERT INTO dev_leaderboards (game_id, board_name, player_key, player_name, score, meta_json, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(game_id, board_name, player_key) DO UPDATE SET
               player_name = excluded.player_name,
               score = CASE WHEN excluded.score > dev_leaderboards.score THEN excluded.score ELSE dev_leaderboards.score END,
               meta_json = CASE WHEN excluded.score > dev_leaderboards.score THEN excluded.meta_json ELSE dev_leaderboards.meta_json END,
               updated_at = excluded.updated_at'
        )->execute([
            (int) $game['id'],
            $boardName,
            $playerScope,
            $playerName,
            $score,
            json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $now,
        ]);
        json_response(['ok' => true, 'board' => $boardName, 'score' => $score, 'player_name' => $playerName]);
    }

    public static function dbLeaderboardReset(string $slug, string $board): never
    {
        [$game, , $isOwner] = self::resolveDbContext($slug, true);
        if (!$isOwner) {
            json_response(['ok' => false, 'error' => '只有创作者或管理员可清空排行榜'], 403);
        }
        $boardName = self::cleanCollectionName($board);
        db()->prepare('DELETE FROM dev_leaderboards WHERE game_id = ? AND board_name = ?')->execute([(int) $game['id'], $boardName]);
        json_response(['ok' => true]);
    }

    private static function cleanCollectionName(string $raw): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $raw) ?: 'main';
        return substr($clean, 0, 48);
    }

    private static function requireCsrf(): void
    {
        if (!csrf_valid()) {
            json_response(['ok' => false, 'error' => '页面已过期，请刷新重试'], 419);
        }
    }

    private static function requireUserJson(): array
    {
        $user = current_user();
        if ($user === null) {
            json_response(['ok' => false, 'error' => '请先使用 ZenlC 登录'], 401);
        }
        return $user;
    }
}
