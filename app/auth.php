<?php
/**
 * 天旭能源监测平台 - 登录鉴权与请求校验
 */

declare(strict_types=1);

/**
 * 是否已登录。
 */
function is_logged_in(): bool
{
    return isset($_SESSION['uid']);
}

/**
 * 业务页登录校验：未登录跳转登录页。
 */
function require_login(): void
{
    if (!is_logged_in()) {
        header('Location: /index.php');
        exit;
    }
}

/**
 * 当前登录用户信息。
 */
function current_user(): array
{
    if (!is_logged_in()) {
        return [];
    }

    return [
        'id' => (int)($_SESSION['uid'] ?? 0),
        'username' => (string)($_SESSION['username'] ?? ''),
        'display_name' => (string)($_SESSION['display_name'] ?? ''),
        'role' => (string)($_SESSION['role'] ?? ''),
    ];
}

/**
 * 角色与可执行操作的对应关系。
 *
 * @return array<string, array<int, string>>
 */
function role_permissions(): array
{
    return [
        '系统管理员' => ['account.manage', 'site.edit', 'bill.review', 'data.export', 'meter.entry', 'alarm.handle'],
        '运维主管' => ['site.edit', 'bill.review', 'data.export', 'alarm.handle'],
        '数据专员' => ['meter.entry'],
    ];
}

/**
 * 当前账号是否具备某项操作权限。
 */
function can(string $permission): bool
{
    $user = current_user();
    $map = role_permissions();

    return in_array($permission, $map[$user['role']] ?? [], true);
}

/**
 * 无权限时的统一 403 输出。
 */
function forbid(string $message = '当前角色无权执行该操作。'): void
{
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="zh-CN"><head><meta charset="utf-8">'
        . '<title>无访问权限 · ' . e(APP_NAME) . '</title>'
        . '<link rel="stylesheet" href="/assets/style.css"></head><body>'
        . '<div class="page-body" style="padding:48px;max-width:720px;margin:0 auto;">'
        . '<div class="empty"><strong>无访问权限</strong>'
        . e($message) . '<p style="margin-top:14px;"><a href="/dashboard.php">返回运行总览</a></p>'
        . '</div></div></body></html>';
    exit;
}

/**
 * 生成/读取会话 CSRF 令牌。
 */
function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(16));
    }

    return (string)$_SESSION['_csrf'];
}

/**
 * 校验 POST CSRF 令牌，失败返回 400。
 */
function check_csrf(): void
{
    $token = $_POST['_csrf'] ?? '';
    if (!is_string($token) || $token === '' || !hash_equals(csrf_token(), $token)) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo '请求校验失败，请刷新页面后重试。';
        exit;
    }
}

/**
 * 登录校验：预处理查询 + password_verify。
 *
 * @return array|null 成功返回用户行，失败返回 null
 */
function attempt_login(PDO $pdo, string $username, string $password): ?array
{
    $stmt = $pdo->prepare('SELECT id, username, password, display_name, role FROM users WHERE username = :u LIMIT 1');
    $stmt->execute([':u' => $username]);
    $user = $stmt->fetch();

    if (!$user) {
        return null;
    }

    if (!password_verify($password, (string)$user['password'])) {
        return null;
    }

    return $user;
}

/**
 * 写入会话。
 */
function login_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = (int)$user['id'];
    $_SESSION['username'] = (string)$user['username'];
    $_SESSION['display_name'] = (string)$user['display_name'];
    $_SESSION['role'] = (string)$user['role'];
    $_SESSION['login_at'] = date('Y-m-d H:i:s');
}

/**
 * 退出登录。
 */
function logout_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            (bool)$params['secure'],
            (bool)$params['httponly']
        );
    }
    session_destroy();
}
