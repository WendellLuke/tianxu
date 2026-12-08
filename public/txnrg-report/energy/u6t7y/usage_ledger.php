<?php
/**
 * 天旭能源监测平台 - 场站用能台账接口
 *
 * 报表中心按场站编号提取发电与上网电量台账。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$siteId = isset($_GET['site_id']) ? (string)$_GET['site_id'] : '';

$sql = "SELECT site_code, generation FROM energy_reports WHERE site_code = '" . $siteId . "'";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'site_code' => $row['site_code'],
            'generation' => $row['generation'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'txnrg.sqli.usage_ledger',
    'site_id' => $siteId,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
