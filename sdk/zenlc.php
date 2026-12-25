<?php
/**
 * ZenlC 登录 SDK — 无 Composer 依赖，PHP 8.1+，需要 cURL 扩展。
 *
 * 最小用法：
 *   require __DIR__ . '/sdk/zenlc.php';
 *
 *   $client = new ZenlC\Client('http://zenlc.cn:750', '示例站点', 'https://demo.example.com');
 *   [$url, $state, $verifier] = $client->authorizeUrl('https://demo.example.com/auth/callback');
 *   // 在服务端会话中保存 $state 与 $verifier，然后 header('Location: ' . $url);
 *
 *   // 用户从 ZenlC 返回本站、粘贴串码后（服务端）：
 *   $data = $client->exchange($code, $verifier, $state, 'https://demo.example.com/auth/callback');
 *
 * state 与 code_verifier 属于服务端会话数据，绝不能出现在浏览器可见的 URL、HTML 或 Cookie 中。
 * 串码只能在服务端提交兑换，一次有效，5 分钟过期；SDK 不会自动重试 exchange。
 *
 * @see docs/INTEGRATION.md
 */

declare(strict_types=1);

namespace ZenlC;

/**
 * ZenlC API 调用失败时抛出的异常。
 *
 * - HTTP 错误（如 400 invalid_code、403 site_blocked、429 rate_limited）：
 *   $httpStatus 为实际状态码，$errorCode / $errorMessage 来自 `error` 对象。
 * - 网络错误（连接失败、超时等）：$httpStatus 为 0，$errorCode 为 `network_error`，
 *   $curlErrno 为 cURL 错误号。
 * - 非 JSON / 结构不符合预期的响应：$errorCode 为 `invalid_response`。
 * - 成功响应回显的 state 与请求不一致：$errorCode 为 `state_mismatch`（SDK 主动拒绝）。
 */
class ApiException extends \RuntimeException
{
    /** HTTP 状态码；0 表示请求没有拿到 HTTP 响应（网络层错误）。 */
    public readonly int $httpStatus;

    /** 稳定的错误码；网络错误为 network_error，无法解析响应为 invalid_response。 */
    public readonly ?string $errorCode;

    /** 面向调用方的错误说明（来自服务端 error.message 或 SDK 生成的说明）。 */
    public readonly string $errorMessage;

    /** 原始响应体（可能为 null）；排查问题时使用，不要直接展示给终端用户。 */
    public readonly ?string $responseBody;

    /** @var array<string, mixed> 服务端 error 对象（或成功响应 data）的原始内容。 */
    public readonly array $details;

    /** 429 时建议等待的秒数（优先取 Retry-After 响应头，其次取 JSON 中的 retry_after）。 */
    public readonly ?int $retryAfter;

    /** cURL 错误号（仅网络层错误时有值）。 */
    public readonly ?int $curlErrno;

    /**
     * @param array<string, mixed> $details
     */
    public function __construct(
        string $message,
        int $httpStatus = 0,
        ?string $errorCode = null,
        ?string $errorMessage = null,
        ?string $responseBody = null,
        array $details = [],
        ?int $retryAfter = null,
        ?int $curlErrno = null,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
        $this->httpStatus = $httpStatus;
        $this->errorCode = $errorCode;
        $this->errorMessage = $errorMessage ?? $message;
        $this->responseBody = $responseBody;
        $this->details = $details;
        $this->retryAfter = $retryAfter;
        $this->curlErrno = $curlErrno;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }

    public function getErrorMessage(): string
    {
        return $this->errorMessage;
    }

    public function getResponseBody(): ?string
    {
        return $this->responseBody;
    }

    /** @return array<string, mixed> */
    public function getDetails(): array
    {
        return $this->details;
    }

    public function getRetryAfter(): ?int
    {
        return $this->retryAfter;
    }

    public function getCurlErrno(): ?int
    {
        return $this->curlErrno;
    }

    public function isNetworkError(): bool
    {
        return $this->httpStatus === 0 && $this->curlErrno !== null;
    }

    public function isRateLimited(): bool
    {
        return $this->httpStatus === 429 || $this->errorCode === 'rate_limited';
    }
}

/**
 * ZenlC 登录客户端。
 *
 * 实例本身不保存 state / code_verifier 的持久化副本；这两项由调用方服务端会话保存。
 * authorizeUrl() 只记住最近一次使用的 redirect_uri，便于同一请求内直接调用 exchange()。
 * 跨请求调用时，请把 redirect_uri 显式作为 exchange() 的第 4 个参数传入，或在构造时提供默认值。
 */
final class Client
{
    public const VERSION = '1.0.0';

    private const AUTHORIZE_PATH = '/authorize';
    private const EXCHANGE_PATH = '/api/v1/auth/exchange';
    private const DEFAULT_TIMEOUT = 10;
    private const MAX_CONNECT_TIMEOUT = 5;
    private const MAX_STATE_LENGTH = 512;

    private string $baseUrl;
    private string $siteName;
    private string $siteUrl;
    private string $siteDomain;
    private ?string $redirectUri;
    private int $timeoutSeconds;

    /** authorizeUrl() 最近一次使用的 redirect_uri（仅存于当前对象内存中）。 */
    private ?string $lastRedirectUri = null;

    /**
     * @param string      $baseUrl        ZenlC 站点根地址（仅 origin，不支持子路径），仅允许 http(s)，例如 http://zenlc.cn:750
     * @param string      $siteName       展示在授权页上的站点名称，例如「示例站点」
     * @param string      $siteUrl        本站规范地址（http/https，不含 query/fragment），域名将由此推导
     * @param string|null $redirectUri    可选默认回调地址；也可在 authorizeUrl()/exchange() 中逐次传入
     * @param int         $timeoutSeconds 单次 API 请求的总超时（秒），默认 10
     *
     * @throws \InvalidArgumentException 参数不合法时
     */
    public function __construct(
        string $baseUrl,
        string $siteName,
        string $siteUrl,
        ?string $redirectUri = null,
        int $timeoutSeconds = self::DEFAULT_TIMEOUT
    ) {
        $this->baseUrl = self::normalizeBaseUrl($baseUrl);

        $name = trim($siteName);
        if ($name === '') {
            throw new \InvalidArgumentException('siteName 不能为空。');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $name) === 1) {
            throw new \InvalidArgumentException('siteName 不能包含控制字符。');
        }
        if (strlen($name) > 300) {
            throw new \InvalidArgumentException('siteName 过长（最多 300 字节）。');
        }
        $this->siteName = $name;

        [$this->siteUrl, $this->siteDomain] = self::normalizeSiteUrl($siteUrl);

        $this->redirectUri = ($redirectUri !== null && trim($redirectUri) !== '')
            ? self::normalizeRedirectUri($redirectUri)
            : null;

        if ($timeoutSeconds < 1 || $timeoutSeconds > 120) {
            throw new \InvalidArgumentException('timeoutSeconds 必须在 1–120 之间。');
        }
        $this->timeoutSeconds = $timeoutSeconds;
    }

    /**
     * 生成 state 与 PKCE S256，返回授权地址。
     *
     * 调用方必须把返回的 state 与 code_verifier 保存在服务端会话中（如 $_SESSION），
     * 二者都不应出现在浏览器可见的页面或 URL 中。
     *
     * @param string      $redirectUri 用户完成授权后返回本站的地址（http/https，不能带 #fragment；可带 query）
     * @param string|null $state       可选自定义 state；传 null 或空串（推荐）时由 SDK 生成 128 位随机值；最长 512 字节
     *
     * @return array{0: string, 1: string, 2: string} [授权 URL, state, code_verifier]
     *
     * @throws \InvalidArgumentException 参数不合法时
     * @throws \RuntimeException         随机源不可用时
     */
    public function authorizeUrl(string $redirectUri, ?string $state = null): array
    {
        $redirectUri = self::normalizeRedirectUri($redirectUri);
        $state = ($state === null || $state === '') ? self::generateState() : self::assertStateString($state);
        $verifier = self::generateCodeVerifier();
        $challenge = self::codeChallenge($verifier);

        $query = http_build_query(
            [
                'redirect_uri' => $redirectUri,
                'site_name' => $this->siteName,
                'site_url' => $this->siteUrl,
                'state' => $state,
                'code_challenge' => $challenge,
                'code_challenge_method' => 'S256',
            ],
            '',
            '&',
            PHP_QUERY_RFC3986
        );

        $this->lastRedirectUri = $redirectUri;

        return [$this->baseUrl . self::AUTHORIZE_PATH . '?' . $query, $state, $verifier];
    }

    /**
     * 在服务端用一次性串码兑换用户资料。
     *
     * 成功返回解包后的 data 数组（user / site / state / redeemed_at）。
     * 任何失败均抛出 ApiException；不要对同一个串码自动重试（它是一次性的）。
     *
     * @param string      $code        用户在 ZenlC 创建的一次性串码，如 ABCD-EFGH
     * @param string      $verifier    authorizeUrl() 返回的 code_verifier（43–128 个允许字符）
     * @param string|null $state       发起授权时的 state；提供后服务端会校验其一致性。空串视为未提供，最长 512 字节
     * @param string|null $redirectUri 与 authorizeUrl() 完全一致的 redirect_uri；
     *                                  省略时依次回退到最近一次 authorizeUrl() 的值、构造函数的默认值
     *
     * @return array<string, mixed> data 数组
     *
     * @throws ApiException              API 返回错误、网络失败或响应不可解析时
     * @throws \InvalidArgumentException 本地参数不合法（如缺少 redirect_uri、verifier 长度不对）时
     */
    public function exchange(
        string $code,
        string $verifier,
        ?string $state = null,
        ?string $redirectUri = null
    ): array {
        $code = trim($code);
        if ($code === '') {
            throw new \InvalidArgumentException('code 不能为空。');
        }
        if (strlen($code) > 128) {
            throw new \InvalidArgumentException('code 过长。');
        }

        $verifier = trim($verifier);
        self::assertVerifier($verifier);

        // 与后端一致：空串视为未提供 state（不发送）；非空 state 必须与创建时完全一致。
        if ($state === '') {
            $state = null;
        }
        if ($state !== null) {
            $state = self::assertStateString($state);
        }

        $resolvedRedirect = $redirectUri ?? $this->lastRedirectUri ?? $this->redirectUri;
        if ($resolvedRedirect === null) {
            throw new \InvalidArgumentException(
                '缺少 redirect_uri：请在 authorizeUrl() 中传入，或作为 exchange() 的第 4 个参数显式提供。'
            );
        }
        $resolvedRedirect = self::normalizeRedirectUri($resolvedRedirect);

        $payload = [
            'code' => $code,
            'code_verifier' => $verifier,
            'site' => [
                'name' => $this->siteName,
                'domain' => $this->siteDomain,
                'url' => $this->siteUrl,
                'redirect_uri' => $resolvedRedirect,
            ],
        ];
        if ($state !== null) {
            $payload['state'] = $state;
        }

        $response = $this->postJson(self::EXCHANGE_PATH, $payload);
        $status = $response['status'];
        $raw = $response['body'];
        $decoded = self::decodeJsonObject($raw);
        $retryAfter = self::parseRetryAfter($response['headers']['retry-after'] ?? null);

        if ($decoded === null) {
            throw new ApiException(
                sprintf('ZenlC 返回了无法解析的响应（HTTP %d）。', $status),
                $status,
                'invalid_response',
                '响应体不是有效的 JSON 对象。',
                $raw,
                [],
                $retryAfter
            );
        }

        if ($status >= 200 && $status < 300 && ($decoded['ok'] ?? null) === true) {
            $data = $decoded['data'] ?? null;
            if (!is_array($data)) {
                throw new ApiException(
                    'ZenlC 成功响应缺少 data 对象。',
                    $status,
                    'invalid_response',
                    '响应缺少 data 对象。',
                    $raw,
                    $decoded,
                    $retryAfter
                );
            }

            // 服务端在 state 一致时会原样回显；若回显了不同的非空 state，SDK 主动拒绝。
            if (
                $state !== null
                && isset($data['state'])
                && is_string($data['state'])
                && $data['state'] !== ''
                && !hash_equals($state, $data['state'])
            ) {
                throw new ApiException(
                    'ZenlC 返回的 state 与本次登录不一致，已拒绝该响应。',
                    $status,
                    'state_mismatch',
                    'state 回显不匹配。',
                    $raw,
                    $data,
                    $retryAfter
                );
            }

            return $data;
        }

        $error = $decoded['error'] ?? null;
        $error = is_array($error) ? $error : [];

        $errorCode = isset($error['code']) && is_string($error['code']) && $error['code'] !== ''
            ? $error['code']
            : null;
        $errorMessage = isset($error['message']) && is_string($error['message']) && $error['message'] !== ''
            ? $error['message']
            : null;

        if ($errorCode === null) {
            $errorCode = $status >= 400 ? 'http_error' : 'invalid_response';
        }
        if ($errorMessage === null) {
            $errorMessage = $status >= 400
                ? sprintf('ZenlC 拒绝了请求（HTTP %d）。', $status)
                : 'ZenlC 返回了非预期的响应。';
        }

        if ($retryAfter === null) {
            $retryAfter = self::intOrNull($error['retry_after'] ?? $decoded['retry_after'] ?? null);
        }

        throw new ApiException(
            sprintf('ZenlC API 错误 [%s]（HTTP %d）：%s', $errorCode, $status, $errorMessage),
            $status,
            $errorCode,
            $errorMessage,
            $raw,
            $error,
            $retryAfter
        );
    }

    /**
     * 向已通过 ZenlC 登录过本站的用户发送站内消息（可选邮件提醒）。
     *
     * @param string      $userId      ZenlC 用户公开 ID（如 usr_xxxxxxxx）
     * @param string      $title       消息标题（1–100 字符）
     * @param string      $body        消息正文（1–2000 字符）
     * @param string|null $linkUrl     可选同域详情链接
     * @param bool        $notifyEmail 是否同时发送邮件提醒（默认 true）
     *
     * @return array<string, mixed>
     * @throws ApiException
     */
    public function sendMessage(
        string $userId,
        string $title,
        string $body,
        ?string $linkUrl = null,
        bool $notifyEmail = true
    ): array {
        $payload = [
            'user_id' => trim($userId),
            'site' => [
                'name' => $this->siteName,
                'domain' => $this->siteDomain,
                'url' => $this->siteUrl,
            ],
            'title' => trim($title),
            'body' => trim($body),
            'notify_email' => $notifyEmail,
        ];
        if ($linkUrl !== null && trim($linkUrl) !== '') {
            $payload['link_url'] = trim($linkUrl);
        }

        $response = $this->postJson('/api/v1/messages/send', $payload);
        $status = $response['status'];
        $raw = $response['body'];
        $decoded = self::decodeJsonObject($raw);
        $retryAfter = self::parseRetryAfter($response['headers']['retry-after'] ?? null);

        if ($decoded === null) {
            throw new ApiException(
                sprintf('ZenlC 消息 API 返回了无效 JSON（HTTP %d）。', $status),
                $status,
                'invalid_response',
                '无法解析 ZenlC 返回的 JSON。',
                $raw,
                [],
                $retryAfter
            );
        }

        if ($status >= 200 && $status < 300 && ($decoded['ok'] ?? false) === true) {
            return is_array($decoded['data'] ?? null) ? $decoded['data'] : [];
        }

        $error = is_array($decoded['error'] ?? null) ? $decoded['error'] : [];
        $errorCode = is_string($error['code'] ?? null) && $error['code'] !== '' ? $error['code'] : ($status >= 400 ? 'http_error' : 'invalid_response');
        $errorMessage = is_string($error['message'] ?? null) && $error['message'] !== '' ? $error['message'] : sprintf('ZenlC 拒绝了消息请求（HTTP %d）。', $status);
        if ($retryAfter === null) {
            $retryAfter = self::intOrNull($error['retry_after'] ?? null);
        }

        throw new ApiException(
            sprintf('ZenlC API 错误 [%s]（HTTP %d）：%s', $errorCode, $status, $errorMessage),
            $status,
            $errorCode,
            $errorMessage,
            $raw,
            $error,
            $retryAfter
        );
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getSiteName(): string
    {
        return $this->siteName;
    }

    public function getSiteUrl(): string
    {
        return $this->siteUrl;
    }

    /** 由 siteUrl 推导、随 exchange 提交给 ZenlC 的站点域名（小写、不含端口、已去前导 www.）。 */
    public function getSiteDomain(): string
    {
        return $this->siteDomain;
    }

    /**
     * 生成 128 位随机 state（32 个十六进制字符）。
     */
    public static function generateState(): string
    {
        return bin2hex(random_bytes(16));
    }

    /**
     * 生成 RFC 7636 code_verifier：32 字节随机数的 base64url，无填充，共 43 个字符。
     */
    public static function generateCodeVerifier(): string
    {
        return self::base64UrlEncode(random_bytes(32));
    }

    /**
     * 计算 S256 code_challenge：BASE64URL(SHA-256(ASCII(code_verifier)))，无填充。
     */
    public static function codeChallenge(string $verifier): string
    {
        $verifier = trim($verifier);
        self::assertVerifier($verifier);

        return self::base64UrlEncode(hash('sha256', $verifier, true));
    }

    /**
     * 以常量时间比较回调中的 state 与发起授权时保存在服务端的 state。
     *
     * @param mixed $actual 来自 $_GET['state'] 等外部输入
     */
    public static function verifyState(string $expected, mixed $actual): bool
    {
        return $expected !== ''
            && is_string($actual)
            && $actual !== ''
            && hash_equals($expected, $actual);
    }

    private static function normalizeBaseUrl(string $baseUrl): string
    {
        $baseUrl = trim($baseUrl);
        if ($baseUrl === '') {
            throw new \InvalidArgumentException('baseUrl 不能为空。');
        }
        if (preg_match('/[\x00-\x20\x7F]/', $baseUrl) === 1) {
            throw new \InvalidArgumentException('baseUrl 不能包含空白或控制字符。');
        }
        $parts = parse_url($baseUrl);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            throw new \InvalidArgumentException('baseUrl 必须是完整的 http(s) 地址，例如 http://zenlc.cn:750。');
        }
        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('baseUrl 仅支持 http 或 https 协议。');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('baseUrl 不能包含用户名或密码。');
        }
        if (isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('baseUrl 不能包含 query 或 fragment。');
        }

        $host = rtrim(strtolower((string) $parts['host']), '.');
        if ($host === '') {
            throw new \InvalidArgumentException('baseUrl 的主机名无效。');
        }
        $port = '';
        if (isset($parts['port'])) {
            $portNumber = (int) $parts['port'];
            if (!(($scheme === 'http' && $portNumber === 80) || ($scheme === 'https' && $portNumber === 443))) {
                $port = ':' . $portNumber;
            }
        }
        $path = isset($parts['path']) ? rtrim((string) $parts['path'], '/') : '';
        if ($path !== '') {
            throw new \InvalidArgumentException('baseUrl 只支持站点根地址（origin），不能包含子路径，例如 http://zenlc.cn:750。');
        }

        return $scheme . '://' . $host . $port;
    }

    /**
     * @return array{0: string, 1: string} [规范化后的 site_url, 小写域名（不含端口，已去前导 www.）]
     */
    private static function normalizeSiteUrl(string $siteUrl): array
    {
        $siteUrl = trim($siteUrl);
        if ($siteUrl === '') {
            throw new \InvalidArgumentException('siteUrl 不能为空。');
        }
        if (preg_match('/[\x00-\x20\x7F]/', $siteUrl) === 1) {
            throw new \InvalidArgumentException('siteUrl 不能包含空白或控制字符。');
        }
        $parts = parse_url($siteUrl);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            throw new \InvalidArgumentException('siteUrl 必须是完整的 http(s) 地址，例如 https://demo.example.com。');
        }
        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('siteUrl 仅支持 http 或 https 协议。');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('siteUrl 不能包含用户名或密码。');
        }
        if (isset($parts['query']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('siteUrl 不能包含 query 或 fragment；请传入站点首页的规范地址。');
        }

        // 主机名小写、去尾点；与 ZenlC 后端的域名规范化保持一致。
        $host = rtrim(strtolower((string) $parts['host']), '.');
        if ($host === '') {
            throw new \InvalidArgumentException('siteUrl 的主机名无效。');
        }

        $port = '';
        if (isset($parts['port'])) {
            $portNumber = (int) $parts['port'];
            if (!(($scheme === 'http' && $portNumber === 80) || ($scheme === 'https' && $portNumber === 443))) {
                $port = ':' . $portNumber;
            }
        }
        $path = isset($parts['path']) ? rtrim((string) $parts['path'], '/') : '';

        // 与 ZenlC 后端的域名规范化保持一致：site_url 主机保持原样，推导出的 domain 去掉前导 www.
        $domain = str_starts_with($host, 'www.') ? substr($host, 4) : $host;
        if ($domain === '') {
            throw new \InvalidArgumentException('siteUrl 的主机名无效。');
        }

        return [$scheme . '://' . $host . $port . $path, $domain];
    }

    private static function normalizeRedirectUri(string $redirectUri): string
    {
        $redirectUri = trim($redirectUri);
        if ($redirectUri === '') {
            throw new \InvalidArgumentException('redirect_uri 不能为空。');
        }
        if (preg_match('/[\x00-\x20\x7F]/', $redirectUri) === 1) {
            throw new \InvalidArgumentException('redirect_uri 不能包含空白或控制字符。');
        }
        $parts = parse_url($redirectUri);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            throw new \InvalidArgumentException('redirect_uri 必须是完整的 http(s) 地址，例如 https://demo.example.com/auth/callback。');
        }
        $scheme = strtolower((string) $parts['scheme']);
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new \InvalidArgumentException('redirect_uri 仅支持 http 或 https 协议。');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new \InvalidArgumentException('redirect_uri 不能包含用户名或密码。');
        }
        if (isset($parts['fragment'])) {
            throw new \InvalidArgumentException('redirect_uri 不能包含 #fragment。');
        }

        return $redirectUri;
    }

    private static function assertStateString(string $state): string
    {
        if ($state === '') {
            throw new \InvalidArgumentException('state 不能为空字符串；如需自动生成，请传 null。');
        }
        if (strlen($state) > self::MAX_STATE_LENGTH) {
            throw new \InvalidArgumentException('state 过长（最多 ' . self::MAX_STATE_LENGTH . ' 字节）。');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $state) === 1) {
            throw new \InvalidArgumentException('state 不能包含控制字符。');
        }

        return $state;
    }

    private static function assertVerifier(string $verifier): void
    {
        if (preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier) !== 1) {
            throw new \InvalidArgumentException(
                'code_verifier 必须是 43–128 个 RFC 7636 允许字符（A-Z、a-z、0-9、-、.、_、~）。'
            );
        }
    }

    private static function base64UrlEncode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * 发送 JSON POST 请求。仅在传输层失败时抛出异常；HTTP 状态交给调用方判断。
     *
     * @param array<string, mixed> $payload
     *
     * @return array{status: int, body: string, headers: array<string, string>}
     */
    private function postJson(string $path, array $payload): array
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('ZenlC SDK 需要 PHP cURL 扩展（ext-curl）。');
        }

        try {
            $json = json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            );
        } catch (\JsonException $e) {
            throw new \InvalidArgumentException('无法将请求数据编码为 JSON：' . $e->getMessage(), 0, $e);
        }

        $headers = [];
        $ch = curl_init();
        if ($ch === false) {
            throw new ApiException('无法初始化 cURL 会话。', 0, 'network_error', '无法初始化 cURL。');
        }

        $options = [
            CURLOPT_URL => $this->baseUrl . $path,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => min(self::MAX_CONNECT_TIMEOUT, $this->timeoutSeconds),
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HTTPHEADER => [
                'Accept: application/json',
                'Content-Type: application/json; charset=utf-8',
                'User-Agent: ZenlC-PHP-SDK/' . self::VERSION,
            ],
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$headers): int {
                $length = strlen($line);
                $trimmed = trim($line);
                if ($trimmed !== '' && preg_match('#^HTTP/\S+\s+\d{3}#', $trimmed) === 1) {
                    // 新的状态行（例如 100 Continue 之后）：丢弃之前的响应头。
                    $headers = [];
                } elseif (($pos = strpos($line, ':')) !== false) {
                    $name = strtolower(trim(substr($line, 0, $pos)));
                    if ($name !== '') {
                        $headers[$name] = trim(substr($line, $pos + 1));
                    }
                }

                return $length;
            },
        ];

        if (!curl_setopt_array($ch, $options)) {
            $curlError = curl_error($ch);
            throw new ApiException(
                '无法配置 cURL 请求：' . ($curlError !== '' ? $curlError : '未知错误'),
                0,
                'network_error',
                $curlError !== '' ? $curlError : '无法配置 cURL 请求。',
                null,
                [],
                null,
                curl_errno($ch)
            );
        }

        $body = curl_exec($ch);

        if ($body === false) {
            $curlErrno = curl_errno($ch);
            $curlError = curl_error($ch);

            throw new ApiException(
                sprintf('ZenlC 网络请求失败（cURL %d）：%s', $curlErrno, $curlError !== '' ? $curlError : '未知错误'),
                0,
                'network_error',
                $curlError !== '' ? $curlError : 'cURL 请求失败。',
                null,
                [],
                null,
                $curlErrno
            );
        }

        return [
            'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
            'body' => (string) $body,
            'headers' => $headers,
        ];
    }

    /**
     * @return array<string, mixed>|null 仅接受 JSON 对象（解码为关联数组）
     */
    private static function decodeJsonObject(string $raw): ?array
    {
        if (trim($raw) === '') {
            return null;
        }
        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    private static function parseRetryAfter(?string $value): ?int
    {
        if ($value === null) {
            return null;
        }
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (ctype_digit($value)) {
            return (int) $value;
        }
        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return null;
        }

        return max(0, $timestamp - time());
    }

    private static function intOrNull(mixed $value): ?int
    {
        if (is_int($value) && $value >= 0) {
            return $value;
        }
        if (is_string($value) && $value !== '' && ctype_digit(trim($value))) {
            return (int) trim($value);
        }
        if (is_float($value) && $value >= 0) {
            return (int) $value;
        }

        return null;
    }
}
