<?php
declare(strict_types=1);

final class WebController
{
    public static function home(): never
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        $category = trim((string) ($_GET['category'] ?? 'all'));
        $mode = trim((string) ($_GET['mode'] ?? 'all'));
        $sort = trim((string) ($_GET['sort'] ?? 'hot'));
        if (!in_array($sort, ['hot', 'newest', 'likes', 'featured'], true)) {
            $sort = 'hot';
        }
        if (!in_array($mode, ['all', '3d', '2d'], true)) {
            $mode = 'all';
        }

        $games = GameService::listPublicGames([
            'q' => $q,
            'category' => $category,
            'mode' => $mode === 'all' ? '' : $mode,
            'sort' => $sort,
            'limit' => 48,
        ]);

        $hotGames = ($q === '' && $category === 'all' && $mode === 'all' && $sort === 'hot')
            ? []
            : [];

        $newestGames = GameService::listPublicGames(['sort' => 'newest', 'limit' => 6]);
        $stats = [
            'games' => (int) db()->query("SELECT COUNT(*) FROM games WHERE status = 'published'")->fetchColumn(),
            'creators' => (int) db()->query('SELECT COUNT(DISTINCT author_id) FROM games')->fetchColumn(),
            'plays' => (int) db()->query("SELECT COALESCE(SUM(play_count), 0) FROM games WHERE status = 'published'")->fetchColumn(),
        ];

        render('home', [
            'title' => site_name() . ' · 创作与游玩',
            'games' => $games,
            'newestGames' => $newestGames,
            'q' => $q,
            'category' => $category,
            'mode' => $mode,
            'sort' => $sort,
            'stats' => $stats,
            'nav' => 'home',
        ]);
    }

    public static function play(string $slug): never
    {
        $game = GameService::findBySlug($slug);
        $user = current_user();
        if ($game === null) {
            render_error(404, '游戏不存在', '未找到对应的游戏作品。');
        }
        $canManage = GameService::canManageGame($user, $game);
        $isPreview = (($_GET['preview'] ?? '') === '1' && $canManage);
        if ($game['status'] !== 'published' && !$canManage) {
            render_error(403, '游戏未上架', '该作品当前正在审核或处于草稿状态，暂不可公开游玩。');
        }

        $pdo = db();
        $lbStmt = $pdo->prepare(
            'SELECT player_name, score, updated_at FROM dev_leaderboards WHERE game_id = ? AND board_name = ? ORDER BY score DESC, updated_at ASC LIMIT 15'
        );
        $lbStmt->execute([(int) $game['id'], 'main']);
        $leaderboard = $lbStmt->fetchAll();

        $cmStmt = $pdo->prepare(
            'SELECT c.id, c.body, c.created_at, u.display_name AS author_name
             FROM game_comments c JOIN users u ON u.id = c.user_id
             WHERE c.game_id = ? ORDER BY c.id DESC LIMIT 40'
        );
        $cmStmt->execute([(int) $game['id']]);
        $comments = $cmStmt->fetchAll();

        $liked = false;
        if ($user !== null) {
            $lk = $pdo->prepare('SELECT 1 FROM game_likes WHERE game_id = ? AND user_id = ?');
            $lk->execute([(int) $game['id'], (int) $user['id']]);
            $liked = (bool) $lk->fetchColumn();
        }

        // 上架游戏默认加载已审核快照，创作者预览或未上架预览加载最新草稿
        $sceneStr = (!$isPreview && !empty($game['published_scene_json']))
            ? (string) $game['published_scene_json']
            : (string) $game['scene_json'];
        $sceneData = json_decode($sceneStr, true);
        if (!is_array($sceneData)) {
            $sceneData = ZenGamesTemplates::buildScene('3d_blank');
        }

        $mpCfg = is_array($sceneData['multiplayer'] ?? null) ? $sceneData['multiplayer'] : [];
        $mpEnabled = ($mpCfg['enabled'] ?? true) !== false;
        $mpChat = ($mpCfg['enableChat'] ?? true) !== false;
        $initialRoom = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($_GET['room'] ?? '')) ?: '');

        $runtimeConfig = [
            'mode' => 'play',
            'slug' => (string) $game['slug'],
            'gameId' => (int) $game['id'],
            'title' => (string) $game['title'],
            'engineMode' => (string) $game['engine_mode'],
            'cameraMode' => (string) $game['camera_mode'],
            'scene' => $sceneData,
            'playerAvatar' => $user !== null ? $user['avatar'] : default_avatar(),
            'playerName' => $user !== null ? (string) $user['display_name'] : '游客玩家',
            'multiplayer' => [
                'enabled' => $mpEnabled,
                'enableChat' => $mpChat,
                'maxPlayers' => max(2, min(32, (int) ($mpCfg['maxPlayers'] ?? 16))),
                'initialRoom' => $initialRoom,
            ],
            'csrf' => csrf_token(),
        ];

        render('play', [
            'title' => $game['title'] . ' · ' . site_name(),
            'game' => $game,
            'leaderboard' => $leaderboard,
            'comments' => $comments,
            'liked' => $liked,
            'canManage' => $canManage,
            'isPreview' => $isPreview,
            'mpEnabled' => $mpEnabled,
            'mpChat' => $mpChat,
            'runtimeConfig' => $runtimeConfig,
            'embedMode' => (($_GET['embed'] ?? '') === '1'),
            'nav' => 'home',
            'extraScripts' => [
                ['src' => '/assets/engine.js?v=3', 'type' => 'module'],
                ['src' => '/assets/play.js?v=3', 'type' => 'module'],
            ],
        ]);
    }

    public static function studioHub(): never
    {
        $user = current_user();
        $myGames = $user !== null ? GameService::listByAuthor((int) $user['id']) : [];
        $templates = ZenGamesTemplates::listTemplates();

        render('studio_hub', [
            'title' => '开发者工坊 · ' . site_name(),
            'myGames' => $myGames,
            'templates' => $templates,
            'nav' => 'studio',
        ]);
    }

    public static function studioEditor(int $id): never
    {
        $user = current_user();
        if ($user === null) {
            redirect_to('/auth/start?next=' . rawurlencode('/studio/' . $id), 302);
        }
        $game = GameService::findById($id);
        if ($game === null || !GameService::canManageGame($user, $game)) {
            render_error(403, '无权编辑', '你没有权限编辑此游戏项目。');
        }

        $sceneData = json_decode((string) $game['scene_json'], true);
        if (!is_array($sceneData)) {
            $sceneData = ZenGamesTemplates::buildScene($game['engine_mode'] === '2d' ? '2d_blank' : '3d_blank');
        }
        $assets = GameService::listAssets($id);

        $studioBootstrap = [
            'gameId' => (int) $game['id'],
            'slug' => (string) $game['slug'],
            'title' => (string) $game['title'],
            'summary' => (string) $game['summary'],
            'description' => (string) $game['description'],
            'engineMode' => (string) $game['engine_mode'],
            'category' => (string) $game['category'],
            'cameraMode' => (string) $game['camera_mode'],
            'tags' => (string) $game['tags'],
            'coverColor' => (string) $game['cover_color'],
            'coverUrl' => game_cover_url($game),
            'status' => (string) $game['status'],
            'statusLabel' => ZG_STATUS_LABELS[$game['status']] ?? (string) $game['status'],
            'reviewNote' => (string) $game['review_note'],
            'apiKey' => (string) $game['api_key'],
            'quotaKb' => (int) $game['db_quota_kb'],
            'scene' => $sceneData,
            'assets' => $assets,
            'playerAvatar' => $user['avatar'],
            'playerName' => (string) $user['display_name'],
            'csrf' => csrf_token(),
            'siteUrl' => site_url(),
        ];

        render('studio_editor', [
            'title' => '编辑 · ' . $game['title'] . ' · ' . site_name(),
            'game' => $game,
            'studioBootstrap' => $studioBootstrap,
            'nav' => 'studio',
            'fullBleed' => true,
            'extraScripts' => [
                ['src' => '/assets/engine.js?v=3', 'type' => 'module'],
                ['src' => '/assets/studio.js?v=3', 'type' => 'module'],
            ],
        ]);
    }

    public static function account(): never
    {
        $user = current_user();
        if ($user === null) {
            redirect_to('/auth/start?next=' . rawurlencode('/account'), 302);
        }
        $myGames = GameService::listByAuthor((int) $user['id']);
        render('account', [
            'title' => '个人与角色外观 · ' . site_name(),
            'myGames' => $myGames,
            'nav' => 'account',
        ]);
    }

    public static function accountAvatarPost(): never
    {
        if (!csrf_valid()) {
            render_error(419, '页面已过期', '表单校验失败，请返回重试。');
        }
        $user = current_user();
        if ($user === null) {
            redirect_to('/auth/start?next=%2Faccount', 302);
        }
        $avatar = normalize_avatar([
            'headColor' => $_POST['headColor'] ?? null,
            'torsoColor' => $_POST['torsoColor'] ?? null,
            'armColor' => $_POST['armColor'] ?? null,
            'legColor' => $_POST['legColor'] ?? null,
            'visorColor' => $_POST['visorColor'] ?? null,
            'accessory' => $_POST['accessory'] ?? null,
        ]);
        $bio = mb_substr(trim((string) ($_POST['bio'] ?? '')), 0, 200);
        db()->prepare('UPDATE users SET avatar_json = ?, bio = ?, updated_at = ? WHERE id = ?')
            ->execute([json_encode($avatar, JSON_UNESCAPED_SLASHES), $bio, utc_now(), (int) $user['id']]);
        flash_set('success', '统一角色外观与资料已保存');
        redirect_to('/account', 303);
    }

    public static function createGameForm(): never
    {
        if (!csrf_valid()) {
            render_error(419, '页面已过期', '表单校验失败，请返回重试。');
        }
        $user = current_user();
        if ($user === null) {
            redirect_to('/auth/start?next=%2Fstudio', 302);
        }
        $templateId = (string) ($_POST['template'] ?? '3d_obby');
        $templates = ZenGamesTemplates::listTemplates();
        $tpl = $templates[$templateId] ?? $templates['3d_blank'];
        $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 60);
        if ($title === '') {
            $title = $tpl['name'] . ' ' . date('md-Hi');
        }
        $scene = ZenGamesTemplates::buildScene($templateId);
        $now = utc_now();
        $slug = generate_slug();
        $stmt = db()->prepare(
            'INSERT INTO games (slug, author_id, title, summary, description, engine_mode, category, camera_mode, tags, cover_color, scene_json, status, api_key, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $slug,
            (int) $user['id'],
            $title,
            (string) $tpl['summary'],
            '',
            (string) $tpl['engine_mode'],
            (string) $tpl['category'],
            (string) $tpl['camera_mode'],
            $tpl['engine_mode'] === '3d' ? '3D,原创' : '2D,原创',
            (string) $tpl['cover_color'],
            json_encode($scene, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'draft',
            generate_api_key(),
            $now,
            $now,
        ]);
        $id = (int) db()->lastInsertId();
        zg_audit((int) $user['id'], 'game_create', 'game', (string) $id, $title);
        redirect_to('/studio/' . $id, 303);
    }

    public static function importZipForm(): never
    {
        if (!csrf_valid()) {
            render_error(419, '页面已过期', '表单校验失败，请返回重试。');
        }
        $user = current_user();
        if ($user === null) {
            redirect_to('/auth/start?next=%2Fstudio', 302);
        }
        if (empty($_FILES['zip']) || !is_array($_FILES['zip']) || (int) $_FILES['zip']['error'] !== UPLOAD_ERR_OK) {
            flash_set('error', '请选择有效的 .zip 游戏包文件');
            redirect_to('/studio', 303);
        }
        try {
            $game = ZipService::importGameZip((string) $_FILES['zip']['tmp_name'], $user, null);
            flash_set('success', '已成功导入游戏包：' . $game['title']);
            redirect_to('/studio/' . (int) $game['id'], 303);
        } catch (Throwable $ex) {
            flash_set('error', '导入失败：' . $ex->getMessage());
            redirect_to('/studio', 303);
        }
    }

    // ---------- 媒体文件安全托管（storage/uploads 在 public 之外） ----------
    public static function serveMedia(int $gameId, int $assetId): never
    {
        $st = db()->prepare('SELECT * FROM game_assets WHERE id = ? AND game_id = ? LIMIT 1');
        $st->execute([$assetId, $gameId]);
        $asset = $st->fetch();
        if (!is_array($asset)) {
            http_response_code(404);
            exit;
        }
        $full = zg_resolve_path(zg_cfg('UPLOAD_DIR', 'storage/uploads')) . '/' . ltrim((string) $asset['storage_rel'], '/');
        if (!is_file($full)) {
            http_response_code(404);
            exit;
        }
        send_security_headers(true);
        header('Content-Type: ' . (string) $asset['mime_type']);
        header('Content-Length: ' . (string) filesize($full));
        header('Cache-Control: public, max-age=86400');
        readfile($full);
        exit;
    }

    // ---------- ZenlC 统一登录授权链路 ----------
    private static function prunePendings(): array
    {
        $pendings = $_SESSION['zenlc_pendings'] ?? [];
        if (!is_array($pendings)) {
            $pendings = [];
        }
        $now = time();
        foreach ($pendings as $st => $entry) {
            if (!is_string($st) || !is_array($entry) || empty($entry['verifier']) || ($now - (int) ($entry['created_at'] ?? 0)) > 900) {
                unset($pendings[$st]);
            }
        }
        if (count($pendings) > 5) {
            $pendings = array_slice($pendings, -5, null, true);
        }
        $_SESSION['zenlc_pendings'] = $pendings;
        return $pendings;
    }

    public static function authStart(): never
    {
        $next = safe_next_path($_GET['next'] ?? $_POST['next'] ?? '/', '/');
        $redirectUri = site_url() . '/auth/callback';
        $client = new ZenlC\Client(zenlc_url(), site_name(), site_url());
        [$authorizeUrl, $state, $verifier] = $client->authorizeUrl($redirectUri);

        $pendings = self::prunePendings();
        $pendings[$state] = [
            'state' => $state,
            'verifier' => $verifier,
            'redirect_uri' => $redirectUri,
            'next' => $next,
            'created_at' => time(),
            'state_verified' => false,
            'attempts' => 0,
        ];
        if (count($pendings) > 5) {
            $pendings = array_slice($pendings, -5, null, true);
        }
        $_SESSION['zenlc_pendings'] = $pendings;
        redirect_to($authorizeUrl, 302);
    }

    public static function authCallback(): never
    {
        $pendings = self::prunePendings();
        $actualState = isset($_GET['state']) && is_string($_GET['state']) ? $_GET['state'] : '';
        $matchedState = null;
        if ($actualState !== '') {
            foreach (array_keys($pendings) as $storedState) {
                if (ZenlC\Client::verifyState($storedState, $actualState)) {
                    $matchedState = $storedState;
                    break;
                }
            }
        }

        $error = isset($_GET['error']) && is_string($_GET['error']) ? $_GET['error'] : '';
        if ($error === 'access_denied') {
            if ($matchedState !== null) {
                unset($_SESSION['zenlc_pendings'][$matchedState]);
                if (($_SESSION['zenlc_active_state'] ?? null) === $matchedState) {
                    unset($_SESSION['zenlc_active_state']);
                }
            }
            render_error(400, '已取消登录', '你在 ZenlC 取消了本次授权，可随时重新登录。');
        }

        if ($pendings === [] || $matchedState === null) {
            render_error(400, '登录状态已失效', '回调状态校验未通过或已超时，请重新发起 ZenlC 登录。');
        }

        $_SESSION['zenlc_pendings'][$matchedState]['state_verified'] = true;
        $_SESSION['zenlc_active_state'] = $matchedState;
        redirect_to('/auth/code', 303);
    }

    public static function authCode(): never
    {
        $pendings = self::prunePendings();
        $activeState = isset($_SESSION['zenlc_active_state']) && is_string($_SESSION['zenlc_active_state'])
            ? $_SESSION['zenlc_active_state']
            : '';
        $pending = $activeState !== '' ? ($pendings[$activeState] ?? null) : null;
        if (!is_array($pending) || empty($pending['state_verified'])) {
            render_error(400, '请先发起登录', '尚未完成 ZenlC 授权回调，请重新点击登录。');
        }
        render('auth_code', [
            'title' => '输入 ZenlC 授权码 · ' . site_name(),
            'attemptsLeft' => max(0, 10 - (int) ($pending['attempts'] ?? 0)),
        ]);
    }

    public static function authExchange(): never
    {
        if (!csrf_valid()) {
            render_error(419, '页面已过期', '表单校验失败，请刷新后重试。');
        }
        $pendings = self::prunePendings();
        $activeState = isset($_SESSION['zenlc_active_state']) && is_string($_SESSION['zenlc_active_state'])
            ? $_SESSION['zenlc_active_state']
            : '';
        $pending = $activeState !== '' ? ($pendings[$activeState] ?? null) : null;
        if (!is_array($pending) || empty($pending['state_verified'])) {
            render_error(400, '登录状态已失效', '请重新发起 ZenlC 登录。');
        }
        $attempts = (int) ($pending['attempts'] ?? 0);
        if ($attempts >= 10) {
            unset($_SESSION['zenlc_pendings'][$activeState], $_SESSION['zenlc_active_state']);
            render_error(429, '尝试次数过多', '请重新发起 ZenlC 登录。');
        }

        $code = trim((string) ($_POST['code'] ?? ''));
        if ($code === '') {
            flash_set('error', '请输入 8 位 ZenlC 授权码');
            redirect_to('/auth/code', 303);
        }

        $_SESSION['zenlc_pendings'][$activeState]['attempts'] = $attempts + 1;
        $client = new ZenlC\Client(zenlc_exchange_url(), site_name(), site_url());
        try {
            $data = $client->exchange(
                $code,
                (string) $pending['verifier'],
                (string) $pending['state'],
                (string) $pending['redirect_uri']
            );
        } catch (ZenlC\ApiException $ex) {
            zg_log('zenlc exchange failed: ' . $ex->getMessage());
            flash_set('error', $ex->getErrorMessage() ?: '授权码验证失败，请核对后重试');
            redirect_to('/auth/code', 303);
        }

        $u = is_array($data['user'] ?? null) ? $data['user'] : [];
        $zenlcId = trim((string) ($u['id'] ?? ''));
        if ($zenlcId === '') {
            render_error(502, '登录数据异常', 'ZenlC 返回的用户标识缺失，请重试。');
        }
        $displayName = mb_substr(trim((string) ($u['display_name'] ?? 'ZenGames 玩家')), 0, 50) ?: 'ZenGames 玩家';
        $themeKey = in_array($u['theme_key'] ?? '', ZG_THEMES, true) ? (string) $u['theme_key'] : 'sky';
        $role = (($u['role'] ?? 'user') === 'admin') ? 'admin' : 'user';
        $extraAdmins = array_filter(array_map('trim', explode(',', zg_cfg('ADMIN_ZENLC_IDS', ''))));
        if (in_array($zenlcId, $extraAdmins, true)) {
            $role = 'admin';
        }

        $pdo = db();
        $now = utc_now();
        $existingStmt = $pdo->prepare('SELECT id, role, is_banned FROM users WHERE zenlc_id = ? LIMIT 1');
        $existingStmt->execute([$zenlcId]);
        $existing = $existingStmt->fetch();

        if (is_array($existing)) {
            if ((int) $existing['is_banned'] === 1) {
                render_error(403, '账号受限', '该账号已被平台管理员限制访问。');
            }
            // 若本地或 ZenlC 任一方为 admin，保留管理员身份
            $finalRole = ($role === 'admin' || $existing['role'] === 'admin') ? 'admin' : 'user';
            $pdo->prepare('UPDATE users SET display_name = ?, theme_key = ?, role = ?, updated_at = ?, last_login_at = ? WHERE id = ?')
                ->execute([$displayName, $themeKey, $finalRole, $now, $now, (int) $existing['id']]);
            $userId = (int) $existing['id'];
        } else {
            $pdo->prepare(
                'INSERT INTO users (zenlc_id, display_name, theme_key, role, avatar_json, created_at, updated_at, last_login_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$zenlcId, $displayName, $themeKey, $role, json_encode(default_avatar(), JSON_UNESCAPED_SLASHES), $now, $now, $now]);
            $userId = (int) $pdo->lastInsertId();
        }

        $next = safe_next_path((string) ($pending['next'] ?? '/'), '/');
        unset($_SESSION['zenlc_pendings'][$activeState], $_SESSION['zenlc_active_state']);
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        zg_audit($userId, 'user_login', 'user', (string) $userId, $zenlcId);

        flash_set('success', '已登录为 ' . $displayName);
        redirect_to($next, 303);
    }

    public static function logout(): never
    {
        if (!csrf_valid()) {
            render_error(419, '页面已过期', '表单校验失败，请重试。');
        }
        unset($_SESSION['user_id']);
        session_regenerate_id(true);
        flash_set('success', '已退出登录');
        redirect_to('/', 303);
    }
}
