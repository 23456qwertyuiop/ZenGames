<?php
declare(strict_types=1);

if (!defined('ZG_ROOT')) {
    define('ZG_ROOT', dirname(__DIR__));
}

umask(0077);

// 加载 .env（OS 环境变量优先）
$parsedEnv = [];
$envFile = ZG_ROOT . '/.env';
if (is_file($envFile)) {
    $lines = @file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        if ($value !== '' && (($value[0] === '"' && substr($value, -1) === '"') || ($value[0] === "'" && substr($value, -1) === "'"))) {
            $quote = $value[0];
            $value = substr($value, 1, -1);
            if ($quote === '"') {
                $value = str_replace(['\\n', '\\r', '\\"', '\\\\'], ["\n", "\r", '"', '\\'], $value);
            }
        }
        if ($key !== '' && preg_match('/^[A-Z0-9_]+$/', $key) === 1) {
            $parsedEnv[$key] = $value;
        }
    }
}

$defaults = [
    'ZENLC_URL' => 'https://zenlc.cn:750',
    'ZENLC_EXCHANGE_URL' => '',
    'SITE_NAME' => 'ZenGames',
    'SITE_URL' => '',
    'SITE_TIMEZONE' => 'Asia/Shanghai',
    'DB_PATH' => 'storage/zengames.sqlite',
    'SESSION_PATH' => 'storage/sessions',
    'LOG_PATH' => 'storage/logs/app.log',
    'UPLOAD_DIR' => 'storage/uploads',
    'TRUST_PROXY' => '0',
    'ADMIN_ZENLC_IDS' => '',
];

$config = [];
foreach ($defaults as $key => $fallback) {
    $fromEnv = getenv($key);
    if ($fromEnv !== false) {
        $config[$key] = (string) $fromEnv;
    } elseif (array_key_exists($key, $parsedEnv)) {
        $config[$key] = $parsedEnv[$key];
    } else {
        $config[$key] = $fallback;
    }
}
$GLOBALS['ZG_CONFIG'] = $config;

date_default_timezone_set($config['SITE_TIMEZONE'] !== '' ? $config['SITE_TIMEZONE'] : 'Asia/Shanghai');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('html_errors', '0');

function zg_cfg(string $key, string $default = ''): string
{
    $val = $GLOBALS['ZG_CONFIG'][$key] ?? $default;
    return is_string($val) ? $val : $default;
}

function zg_resolve_path(string $path): string
{
    if ($path === ':memory:') {
        return $path;
    }
    if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1) {
        return $path;
    }
    return ZG_ROOT . '/' . ltrim($path, '/');
}

function zg_ensure_dir(string $dir, int $mode = 0700): void
{
    if (!is_dir($dir)) {
        @mkdir($dir, $mode, true);
    }
}

$logPath = zg_resolve_path(zg_cfg('LOG_PATH', 'storage/logs/app.log'));
zg_ensure_dir(dirname($logPath), 0700);
ini_set('error_log', $logPath);
ini_set('error_reporting', (string) (E_ALL & ~E_DEPRECATED));

require_once ZG_ROOT . '/sdk/zenlc.php';
require_once ZG_ROOT . '/views/partials/icons.php';
require_once ZG_ROOT . '/src/Templates.php';
require_once ZG_ROOT . '/src/Database.php';

const ZG_THEMES = ['sky', 'lavender', 'mint', 'peach', 'amber', 'rose', 'forest', 'slate'];

const ZG_CATEGORIES = [
    'parkour' => '跑酷闯关',
    'adventure' => '冒险探索',
    'action' => '动作竞技',
    'puzzle' => '解谜益智',
    'arcade' => '街机休闲',
    'simulation' => '模拟经营',
    'sandbox' => '沙盒创造',
];

const ZG_CAMERA_MODES = [
    'third_person' => '第三人称跟随（默认）',
    'first_person' => '第一人称视角',
    'top_down' => '俯视视角',
    'side_2d' => '2D 横版卷轴',
    'fixed' => '固定镜头',
];

const ZG_STATUS_LABELS = [
    'draft' => '草稿',
    'pending_review' => '待审核',
    'published' => '已上架',
    'rejected' => '未通过',
    'takedown' => '已下架',
];

function is_https_req(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443) {
        return true;
    }
    if (zg_cfg('TRUST_PROXY', '0') === '1' && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    return false;
}

function zenlc_url(): string
{
    return rtrim(zg_cfg('ZENLC_URL', 'https://zenlc.cn:750'), '/');
}

function zenlc_exchange_url(): string
{
    $override = trim(zg_cfg('ZENLC_EXCHANGE_URL', ''));
    return $override !== '' ? rtrim($override, '/') : zenlc_url();
}

function site_name(): string
{
    $name = trim(zg_cfg('SITE_NAME', 'ZenGames'));
    return $name !== '' ? $name : 'ZenGames';
}

function site_url(): string
{
    $configured = trim(zg_cfg('SITE_URL', ''));
    if ($configured !== '') {
        return rtrim($configured, '/');
    }
    if (PHP_SAPI !== 'cli' && !empty($_SERVER['HTTP_HOST'])) {
        $host = (string) $_SERVER['HTTP_HOST'];
        if (preg_match('/^[A-Za-z0-9.\-:\[\]]+$/', $host) === 1) {
            $scheme = is_https_req() ? 'https' : 'http';
            if (preg_match('/:\d+$/', $host) !== 1) {
                $portRaw = zg_cfg('TRUST_PROXY', '0') === '1' && !empty($_SERVER['HTTP_X_FORWARDED_PORT'])
                    ? trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PORT'])[0])
                    : (string) ($_SERVER['SERVER_PORT'] ?? '');
                $port = ctype_digit($portRaw) ? (int) $portRaw : 0;
                if ($port > 0 && !(($scheme === 'http' && $port === 80) || ($scheme === 'https' && $port === 443))) {
                    $host .= ':' . $port;
                }
            }
            return $scheme . '://' . $host;
        }
    }
    return 'https://zenlc.cn:760';
}

function client_ip(): string
{
    if (zg_cfg('TRUST_PROXY', '0') === '1') {
        $xff = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
        if ($xff !== '') {
            $first = trim(explode(',', $xff)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                return $first;
            }
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function utc_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function fmt_time(?string $utc): string
{
    if ($utc === null || trim($utc) === '') {
        return '—';
    }
    try {
        $dt = new DateTimeImmutable(str_replace(' ', 'T', substr($utc, 0, 19)) . 'Z', new DateTimeZone('UTC'));
        $tz = new DateTimeZone(zg_cfg('SITE_TIMEZONE', 'Asia/Shanghai') ?: 'Asia/Shanghai');
        return $dt->setTimezone($tz)->format('Y-m-d H:i');
    } catch (Throwable) {
        return $utc;
    }
}

function zg_log(string $message): void
{
    $path = zg_resolve_path(zg_cfg('LOG_PATH', 'storage/logs/app.log'));
    $line = '[' . gmdate('c') . '] ' . $message . PHP_EOL;
    @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);
}

function db(): PDO
{
    return ZenGamesDatabase::connection();
}

function send_security_headers(bool $isStaticMedia = false): void
{
    if (headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; font-src 'self'; connect-src 'self' blob:; media-src 'self' blob:");
    if (!$isStaticMedia) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }
}

function start_zg_session(): void
{
    if (PHP_SAPI === 'cli' || session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $sessDir = zg_resolve_path(zg_cfg('SESSION_PATH', 'storage/sessions'));
    zg_ensure_dir($sessDir, 0750);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');
    ini_set('session.cookie_samesite', 'Lax');
    ini_set('session.gc_maxlifetime', (string) (86400 * 14));
    // 独立 Cookie 名称，防止与 zenlc.cn 其他端口站点冲突
    session_name('zenlc_games_sid');
    if (is_dir($sessDir) && is_writable($sessDir)) {
        @session_save_path($sessDir);
    }
    $effective = (string) session_save_path();
    if ($effective !== '' && !is_dir($effective)) {
        zg_ensure_dir($effective, 0700);
    }
    session_set_cookie_params([
        'lifetime' => 86400 * 14,
        'path' => '/',
        'secure' => is_https_req(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_valid(): bool
{
    $expected = $_SESSION['_csrf'] ?? '';
    if (!is_string($expected) || $expected === '') {
        return false;
    }
    $token = '';
    if (isset($_POST['_token']) && is_string($_POST['_token'])) {
        $token = $_POST['_token'];
    } elseif (!empty($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'];
    }
    return $token !== '' && hash_equals($expected, $token);
}

function flash_set(string $type, string $message): void
{
    $_SESSION['_flash'] = ['type' => $type, 'message' => $message];
}

function flash_pop(): ?array
{
    $f = $_SESSION['_flash'] ?? null;
    unset($_SESSION['_flash']);
    return is_array($f) ? $f : null;
}

function redirect_to(string $url, int $code = 303): never
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Location: ' . $url, true, $code);
    exit;
}

function safe_next_path(?string $next, string $fallback = '/'): string
{
    if ($next === null) {
        return $fallback;
    }
    $next = trim($next);
    if ($next === '' || !str_starts_with($next, '/') || str_starts_with($next, '//') || str_contains($next, "\r") || str_contains($next, "\n")) {
        return $fallback;
    }
    return $next;
}

function json_response(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function json_body(): array
{
    $raw = file_get_contents('php://input');
    if (!is_string($raw) || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

function default_avatar(): array
{
    return [
        'headColor' => '#f5cfa0',
        'torsoColor' => '#1873d3',
        'armColor' => '#2b86e6',
        'legColor' => '#243447',
        'visorColor' => '#141c24',
        'accessory' => 'none',
    ];
}

function normalize_avatar(mixed $raw): array
{
    $def = default_avatar();
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        return $def;
    }
    foreach (['headColor', 'torsoColor', 'armColor', 'legColor', 'visorColor'] as $k) {
        if (isset($raw[$k]) && is_string($raw[$k]) && preg_match('/^#[0-9a-fA-F]{6}$/', $raw[$k]) === 1) {
            $def[$k] = strtolower($raw[$k]);
        }
    }
    if (isset($raw['accessory']) && in_array($raw['accessory'], ['none', 'cap', 'crown', 'halo', 'backpack'], true)) {
        $def['accessory'] = $raw['accessory'];
    }
    return $def;
}

function current_season_champion_user_id(): ?int
{
    static $resolved = false;
    static $champId = null;
    if ($resolved) {
        return $champId;
    }
    $resolved = true;
    try {
        $pdo = db();
        $sid = $pdo->query('SELECT id FROM ranked_seasons WHERE is_active = 1 ORDER BY id DESC LIMIT 1')->fetchColumn();
        if ($sid === false) {
            return null;
        }
        $st = $pdo->prepare(
            'SELECT user_id FROM ranked_profiles WHERE season_id = ? AND matches_played > 0 ORDER BY points DESC, wins DESC, matches_played ASC LIMIT 1'
        );
        $st->execute([(int) $sid]);
        $uid = $st->fetchColumn();
        $champId = ($uid !== false) ? (int) $uid : null;
    } catch (Throwable) {
        $champId = null;
    }
    return $champId;
}

function user_can_wear_crown(?int $userId): bool
{
    if ($userId === null || $userId <= 0) {
        return false;
    }
    $champ = current_season_champion_user_id();
    return $champ !== null && $champ === $userId;
}

function effective_user_avatar(array $avatar, ?int $userId): array
{
    if (($avatar['accessory'] ?? 'none') === 'crown' && !user_can_wear_crown($userId)) {
        $avatar['accessory'] = 'none';
    }
    return $avatar;
}

function current_user(): ?array
{
    $uid = $_SESSION['user_id'] ?? null;
    if (!is_int($uid) && !(is_string($uid) && ctype_digit($uid))) {
        return null;
    }
    static $cache = [];
    $uidInt = (int) $uid;
    if (array_key_exists($uidInt, $cache)) {
        return $cache[$uidInt];
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$uidInt]);
    $user = $stmt->fetch();
    if (!is_array($user) || (int) $user['is_banned'] === 1) {
        $cache[$uidInt] = null;
        return null;
    }
    $user['can_wear_crown'] = user_can_wear_crown($uidInt);
    $user['avatar'] = effective_user_avatar(normalize_avatar($user['avatar_json'] ?? '{}'), $uidInt);
    $cache[$uidInt] = $user;
    return $user;
}

function is_admin(?array $user): bool
{
    if ($user === null) {
        return false;
    }
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }
    $extra = array_filter(array_map('trim', explode(',', zg_cfg('ADMIN_ZENLC_IDS', ''))));
    return in_array((string) ($user['zenlc_id'] ?? ''), $extra, true);
}

function active_theme(?array $user): string
{
    if ($user !== null && in_array($user['theme_key'] ?? '', ZG_THEMES, true)) {
        return (string) $user['theme_key'];
    }
    $sessTheme = $_SESSION['guest_theme'] ?? 'sky';
    return in_array($sessTheme, ZG_THEMES, true) ? (string) $sessTheme : 'sky';
}

function guest_player_key(): string
{
    if (empty($_SESSION['guest_player_key']) || !is_string($_SESSION['guest_player_key'])) {
        $_SESSION['guest_player_key'] = 'guest_' . bin2hex(random_bytes(8));
    }
    return $_SESSION['guest_player_key'];
}

function zg_audit(?int $actorId, string $action, string $targetType, string $targetId, string $detail = ''): void
{
    try {
        $stmt = db()->prepare(
            'INSERT INTO audit_logs (actor_id, action, target_type, target_id, detail, ip, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([$actorId, $action, $targetType, $targetId, $detail, client_ip(), utc_now()]);
    } catch (Throwable $ex) {
        zg_log('audit error: ' . $ex->getMessage());
    }
}

function send_zenlc_notice(string $zenlcId, string $title, string $body, ?string $path = null): void
{
    if ($zenlcId === '' || str_starts_with($zenlcId, 'usr_official_')) {
        return;
    }
    try {
        $client = new ZenlC\Client(zenlc_exchange_url(), site_name(), site_url());
        $link = $path !== null ? rtrim(site_url(), '/') . '/' . ltrim($path, '/') : null;
        $client->sendMessage($zenlcId, $title, $body, $link, true);
    } catch (Throwable $ex) {
        zg_log('zenlc sendMessage failed for ' . $zenlcId . ': ' . $ex->getMessage());
    }
}

function generate_slug(): string
{
    return 'gm_' . bin2hex(random_bytes(5));
}

function generate_api_key(): string
{
    return 'zgk_' . bin2hex(random_bytes(16));
}

function game_cover_url(array $game): string
{
    if (!empty($game['cover_asset_id'])) {
        return '/media/games/' . (int) $game['id'] . '/' . (int) $game['cover_asset_id'] . '/cover';
    }
    return '';
}

function is_app_embed(): bool
{
    if (($_GET['embed'] ?? '') === '1') {
        return true;
    }
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    return $ua !== '' && str_contains($ua, 'ZenGamesApp');
}

function is_app_back_bar(): bool
{
    return (($_GET['app_back'] ?? '') === '1');
}

function render(string $view, array $vars = [], string $layout = 'layout'): never
{
    $user = $vars['user'] ?? current_user();
    $vars['user'] = $user;
    $vars['theme'] = $vars['theme'] ?? active_theme($user);
    $vars['flash'] = $vars['flash'] ?? flash_pop();
    $vars['csrf'] = csrf_token();
    $vars['isAdmin'] = is_admin($user);
    $vars['embedMode'] = !empty($vars['embedMode']) || is_app_embed();
    $vars['appBack'] = !empty($vars['appBack']) || is_app_back_bar();
    $vars['pageTitle'] = $vars['title'] ?? site_name();

    extract($vars, EXTR_SKIP);
    ob_start();
    require ZG_ROOT . '/views/' . $view . '.php';
    $content = (string) ob_get_clean();

    require ZG_ROOT . '/views/' . $layout . '.php';
    exit;
}

function render_error(int $status, string $heading, string $message): never
{
    http_response_code($status);
    render('error', [
        'title' => $heading . ' · ' . site_name(),
        'status' => $status,
        'heading' => $heading,
        'message' => $message,
    ]);
}
