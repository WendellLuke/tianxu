<?php
/**
 * 天旭能源监测平台 - 电表信息检索接口
 *
 * 采集终端按表号查询抄见读数，供现场工单核对。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$code = isset($_GET['code']) ? (string)$_GET['code'] : '';

$sql = "SELECT meter_no, reading FROM meters WHERE meter_no = '" . $code . "'";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'meter_no' => $row['meter_no'],
            'reading' => $row['reading'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'txnrg.sqli.meter_search',
    'code' => $code,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
