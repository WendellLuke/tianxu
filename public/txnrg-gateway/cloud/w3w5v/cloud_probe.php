<?php
/**
 * 天旭能源监测平台 - 云端接口连通性探测
 *
 * 数据上报前检查云端接收端是否可达，返回状态码与响应体。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$endpoint = isset($_GET['endpoint']) ? (string)$_GET['endpoint'] : '';

$ch = curl_init();
curl_setopt_array($ch, [
    CURLOPT_URL => $endpoint,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => 0,
    CURLOPT_TIMEOUT => 10,
    CURLOPT_CONNECTTIMEOUT => 5,
]);

$body = curl_exec($ch);
$statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
$contentType = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$error = curl_error($ch);
curl_close($ch);

if (!is_string($body)) {
    $body = '';
}

json_out([
    'bridge' => 'txnrg.ssrf.cloud_probe',
    'endpoint' => $endpoint,
    'status_code' => $statusCode,
    'content_type' => $contentType,
    'body' => mb_substr($body, 0, 4000),
    'error' => $error,
]);
