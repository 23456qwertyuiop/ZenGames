<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';
require_once ZG_ROOT . '/src/GameService.php';
require_once ZG_ROOT . '/src/ZipService.php';
require_once ZG_ROOT . '/src/ApiController.php';
require_once ZG_ROOT . '/src/MultiplayerController.php';
require_once ZG_ROOT . '/src/RankedTracks.php';
require_once ZG_ROOT . '/src/RankedController.php';
require_once ZG_ROOT . '/src/FriendController.php';
require_once ZG_ROOT . '/src/WebController.php';
require_once ZG_ROOT . '/src/AdminController.php';

$rawMethod = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$method = $rawMethod === 'HEAD' ? 'GET' : $rawMethod;
$path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
if ($path !== '/' && str_ends_with($path, '/')) {
    $path = rtrim($path, '/');
}

// 静态上传媒体路由（优先于会话与默认头）
if ($method === 'GET' && preg_match('#^/media/games/(\d+)/(\d+)(?:/[^/]+)?$#', $path, $m)) {
    WebController::serveMedia((int) $m[1], (int) $m[2]);
}

send_security_headers();

if ($method === 'GET' && $path === '/api/health') {
    ApiController::health();
}

start_zg_session();

try {
    // 公开与页面路由（第1栏：3D 巅峰赛主玩法主页 /；第2栏：玩家自制地图 /arcade）
    if ($method === 'GET' && ($path === '/' || $path === '/ranked')) {
        RankedController::page();
    }
    if ($method === 'GET' && $path === '/arcade') {
        WebController::home();
    }
    if ($method === 'GET' && preg_match('#^/play/([A-Za-z0-9_-]+)$#', $path, $m)) {
        WebController::play($m[1]);
    }
    if ($method === 'GET' && $path === '/studio') {
        WebController::studioHub();
    }
    if ($method === 'POST' && $path === '/studio/create') {
        WebController::createGameForm();
    }
    if ($method === 'POST' && $path === '/studio/import-zip') {
        WebController::importZipForm();
    }
    if ($method === 'GET' && preg_match('#^/studio/(\d+)$#', $path, $m)) {
        WebController::studioEditor((int) $m[1]);
    }
    if ($method === 'GET' && $path === '/account') {
        WebController::account();
    }
    if ($method === 'POST' && $path === '/account/avatar') {
        WebController::accountAvatarPost();
    }

    // ZenlC 认证路由
    if (($method === 'GET' || $method === 'POST') && $path === '/auth/start') {
        WebController::authStart();
    }
    if ($method === 'GET' && $path === '/auth/callback') {
        WebController::authCallback();
    }
    if ($method === 'GET' && $path === '/auth/code') {
        WebController::authCode();
    }
    if ($method === 'POST' && $path === '/auth/exchange') {
        WebController::authExchange();
    }
    if ($method === 'POST' && $path === '/logout') {
        WebController::logout();
    }

    // Admin 管理后台
    if ($method === 'GET' && $path === '/admin') {
        AdminController::dashboard();
    }
    if ($method === 'POST' && $path === '/admin/game') {
        AdminController::gameAction();
    }
    if ($method === 'POST' && $path === '/admin/user') {
        AdminController::userAction();
    }
    if ($method === 'POST' && $path === '/admin/season') {
        RankedController::adminCreateSeason();
    }

    // 公开 / Flutter JSON API
    if ($method === 'GET' && $path === '/api/v1/games') {
        ApiController::listGames();
    }
    if ($method === 'GET' && preg_match('#^/api/v1/games/([A-Za-z0-9_-]+)$#', $path, $m)) {
        ApiController::getGameDetail($m[1]);
    }
    if ($method === 'GET' && $path === '/api/v1/me') {
        ApiController::me();
    }

    // 用户互动与偏好 API
    if ($method === 'POST' && $path === '/api/theme') {
        ApiController::setTheme();
    }
    if ($method === 'POST' && $path === '/api/profile/avatar') {
        ApiController::saveAvatar();
    }
    if ($method === 'POST' && preg_match('#^/api/games/([A-Za-z0-9_-]+)/play$#', $path, $m)) {
        ApiController::recordPlay($m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/games/([A-Za-z0-9_-]+)/like$#', $path, $m)) {
        ApiController::toggleLike($m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/games/([A-Za-z0-9_-]+)/rate$#', $path, $m)) {
        ApiController::rateGame($m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/games/([A-Za-z0-9_-]+)/comments$#', $path, $m)) {
        ApiController::addComment($m[1]);
    }

    // Studio IDE API
    if ($method === 'POST' && $path === '/api/studio/games') {
        ApiController::createGame();
    }
    if ($method === 'POST' && $path === '/api/studio/games/import') {
        ApiController::importZip();
    }
    if ($method === 'POST' && preg_match('#^/api/studio/games/(\d+)/save$#', $path, $m)) {
        ApiController::saveGame((int) $m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/studio/games/(\d+)/(?:submit|publish)$#', $path, $m)) {
        ApiController::publishGame((int) $m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/studio/games/(\d+)/delete$#', $path, $m)) {
        ApiController::deleteGame((int) $m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/studio/games/(\d+)/assets$#', $path, $m)) {
        ApiController::uploadAsset((int) $m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/studio/games/(\d+)/assets/(\d+)/delete$#', $path, $m)) {
        ApiController::deleteAsset((int) $m[1], (int) $m[2]);
    }
    if ($method === 'GET' && preg_match('#^/api/studio/games/(\d+)/export$#', $path, $m)) {
        ApiController::exportZip((int) $m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/studio/games/(\d+)/rotate-key$#', $path, $m)) {
        ApiController::rotateApiKey((int) $m[1]);
    }

    // 开发者专属云数据库 API (ZenDB)
    if ($method === 'GET' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/overview$#', $path, $m)) {
        ApiController::dbOverview($m[1]);
    }
    if ($method === 'GET' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/kv$#', $path, $m)) {
        ApiController::dbKvGet($m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/kv$#', $path, $m)) {
        ApiController::dbKvSet($m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/kv/delete$#', $path, $m)) {
        ApiController::dbKvDelete($m[1]);
    }
    if ($method === 'GET' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/collections/([A-Za-z0-9_-]+)$#', $path, $m)) {
        ApiController::dbCollectionQuery($m[1], $m[2]);
    }
    if ($method === 'POST' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/collections/([A-Za-z0-9_-]+)$#', $path, $m)) {
        ApiController::dbCollectionUpsert($m[1], $m[2]);
    }
    if ($method === 'POST' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/collections/([A-Za-z0-9_-]+)/delete$#', $path, $m)) {
        ApiController::dbCollectionDelete($m[1], $m[2]);
    }
    if ($method === 'GET' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/leaderboard/([A-Za-z0-9_-]+)$#', $path, $m)) {
        ApiController::dbLeaderboardTop($m[1], $m[2]);
    }
    if ($method === 'POST' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/leaderboard/([A-Za-z0-9_-]+)$#', $path, $m)) {
        ApiController::dbLeaderboardSubmit($m[1], $m[2]);
    }
    if ($method === 'POST' && preg_match('#^/api/db/([A-Za-z0-9_-]+)/leaderboard/([A-Za-z0-9_-]+)/reset$#', $path, $m)) {
        ApiController::dbLeaderboardReset($m[1], $m[2]);
    }

    // 联机房间、实时同步与聊天 API (ZenNet)
    if ($method === 'GET' && preg_match('#^/api/mp/([A-Za-z0-9_-]+)/rooms$#', $path, $m)) {
        MultiplayerController::listRooms($m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/mp/([A-Za-z0-9_-]+)/join$#', $path, $m)) {
        MultiplayerController::join($m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/mp/([A-Za-z0-9_-]+)/sync$#', $path, $m)) {
        MultiplayerController::sync($m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/mp/([A-Za-z0-9_-]+)/chat$#', $path, $m)) {
        MultiplayerController::chat($m[1]);
    }
    if ($method === 'POST' && preg_match('#^/api/mp/([A-Za-z0-9_-]+)/leave$#', $path, $m)) {
        MultiplayerController::leave($m[1]);
    }

    // 巅峰赛主玩法 API (2-5 人匹配 / 赛季 / 排行榜)
    if ($method === 'GET' && $path === '/api/ranked/overview') {
        RankedController::overview();
    }
    if ($method === 'POST' && $path === '/api/ranked/queue') {
        RankedController::queue();
    }
    if ($method === 'POST' && $path === '/api/ranked/start') {
        RankedController::startNow();
    }
    if ($method === 'POST' && $path === '/api/ranked/fill-bots') {
        RankedController::fillBots();
    }
    if ($method === 'POST' && $path === '/api/ranked/sync') {
        RankedController::sync();
    }
    if ($method === 'POST' && $path === '/api/ranked/leave') {
        RankedController::leave();
    }
    if ($method === 'POST' && $path === '/api/ranked/party-map') {
        RankedController::switchPartyMap();
    }

    // 好友系统与开黑邀请 API
    if ($method === 'GET' && $path === '/api/friends') {
        FriendController::overview();
    }
    if ($method === 'GET' && $path === '/api/friends/search') {
        FriendController::search();
    }
    if ($method === 'POST' && $path === '/api/friends/request') {
        FriendController::sendRequest();
    }
    if ($method === 'POST' && $path === '/api/friends/respond') {
        FriendController::respondRequest();
    }
    if ($method === 'POST' && $path === '/api/friends/remove') {
        FriendController::removeFriend();
    }
    if ($method === 'POST' && $path === '/api/friends/invite') {
        FriendController::inviteToMatch();
    }
    if ($method === 'POST' && $path === '/api/friends/invite/respond') {
        FriendController::respondInvite();
    }

    if (str_starts_with($path, '/api/')) {
        json_response(['ok' => false, 'error' => '接口不存在：' . $path], 404);
    }
    render_error(404, '页面不存在', '未找到请求的地址：' . $path);
} catch (Throwable $ex) {
    zg_log('Unhandled exception on ' . $path . ': ' . $ex->getMessage() . ' @ ' . $ex->getFile() . ':' . $ex->getLine());
    if (str_starts_with($path, '/api/')) {
        json_response(['ok' => false, 'error' => '服务器内部错误'], 500);
    }
    render_error(500, '服务暂时不可用', '请求处理失败，请稍后重试。');
}
