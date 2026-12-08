<?php
/**
 * 天旭能源监测平台 - 采集终端连通性探测
 *
 * 现场运维按终端地址发起连通性检查，返回 ping 明细。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$host = isset($_GET['host']) ? (string)$_GET['host'] : '';

$command = 'ping -n 2 ' . $host . ' 2>&1';
$output = '';
$exitCode = 0;

if ($host !== '') {
    $lines = [];
    exec($command, $lines, $exitCode);
    $output = cmd_output($lines);
}

json_out([
    'bridge' => 'txnrg.cmd.meter_ping',
    'host' => $host,
    'command' => $command,
    'exit_code' => $exitCode,
    'output' => $output,
]);
