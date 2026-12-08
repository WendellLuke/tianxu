<?php
/**
 * 天旭能源监测平台 - 应用引导文件
 *
 * 负责会话初始化、路径常量、数据库与鉴权模块加载，以及全局辅助函数。
 */

declare(strict_types=1);

// 会话安全：禁止脚本读取会话 Cookie
ini_set('session.cookie_httponly', '1');
ini_set('session.use_strict_mode', '0');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

define('APP_ROOT', dirname(__DIR__));
define('DOC_ROOT', APP_ROOT . '/public');
define('DB_PATH', APP_ROOT . '/data/txnrg.db');
define('APP_NAME', '天旭能源监测平台');
define('APP_COMPANY', '河北天旭新能源科技有限公司');
define('APP_BRAND', 'txnrg');

require_once APP_ROOT . '/app/db.php';
require_once APP_ROOT . '/app/auth.php';

// 全局数据库连接（首次访问自动建表并写入初始数据）
$pdo = db();

/**
 * 输出 JSON 响应并结束请求。
 *
 * @param array<string, mixed> $payload
 */
function json_out(array $payload, int $status = 200): void
{
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

/**
 * HTML 输出转义。
 *
 * @param mixed $value
 */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * 数值格式化：千分位 + 指定小数位。
 *
 * @param mixed $value
 */
function num($value, int $decimals = 2): string
{
    return number_format((float)$value, $decimals, '.', ',');
}

/**
 * 日期显示：2026-09-18 => 2026年09月18日
 */
function cn_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return (string)$date;
    }
    return date('Y年m月d日', $ts);
}

/**
 * 读取 GET 参数并转为去空白字符串。
 */
function query_param(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }
    return trim((string)$value);
}

/**
 * 读取 POST 参数并转为去空白字符串。
 */
function post_param(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    if (is_array($value)) {
        return $default;
    }
    return trim((string)$value);
}

/**
 * 命令输出编码转换：Windows 控制台为 GBK，先转 UTF-8 再返回。
 *
 * @param array<int, string> $lines
 */
function cmd_output(array $lines): string
{
    $clean = [];
    foreach ($lines as $line) {
        $line = (string)$line;
        if ($line !== '' && DIRECTORY_SEPARATOR === '\\') {
            $line = mb_convert_encoding($line, 'UTF-8', 'GBK');
        }
        $clean[] = $line;
    }
    return implode("\n", $clean);
}
