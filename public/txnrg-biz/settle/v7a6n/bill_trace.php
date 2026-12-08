<?php
/**
 * 天旭能源监测平台 - 结算账单追溯接口
 *
 * 结算岗按账单号追溯账单金额与结算状态。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$billNo = isset($_GET['bill_no']) ? (string)$_GET['bill_no'] : '';

$sql = "SELECT bill_no, amount FROM bills WHERE bill_no = '" . $billNo . "'";

$rows = [];
$error = '';

try {
    $result = $pdo->query($sql);
    foreach ($result as $row) {
        $rows[] = [
            'bill_no' => $row['bill_no'],
            'amount' => $row['amount'],
        ];
    }
} catch (PDOException $ex) {
    $error = $ex->getMessage();
}

json_out([
    'bridge' => 'txnrg.sqli.bill_trace',
    'bill_no' => $billNo,
    'count' => count($rows),
    'rows' => $rows,
    'error' => $error,
]);
