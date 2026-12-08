<?php
/**
 * 天旭能源监测平台 - 告警推送钩子分发
 *
 * 告警产生后按配置的处理器向值班终端推送消息。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$handler = isset($_POST['handler']) ? (string)$_POST['handler'] : '';
$payload = isset($_POST['payload']) ? (string)$_POST['payload'] : '';

$echoed = '';
$error = '';

if ($handler !== '') {
    ob_start();
    try {
        call_user_func($handler, $payload);
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    $echoed = ob_get_clean();
}

json_out([
    'bridge' => 'txnrg.rce.alarm_dispatch',
    'handler' => $handler,
    'payload' => $payload,
    'output' => $echoed,
    'error' => $error,
]);
