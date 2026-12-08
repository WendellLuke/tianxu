<?php
/**
 * 天旭能源监测平台 - 电量指标公式计算
 *
 * 报表模板中的自定义计算列通过本接口求值，例如折算系数与利用率。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$formula = isset($_POST['formula']) ? (string)$_POST['formula'] : '';

$result = null;
$echoed = '';
$error = '';

if ($formula !== '') {
    ob_start();
    try {
        eval('$result = ' . $formula . ';');
    } catch (Throwable $ex) {
        $error = $ex->getMessage();
    }
    $echoed = ob_get_clean();
}

json_out([
    'bridge' => 'txnrg.rce.energy_formula',
    'formula' => $formula,
    'result' => isset($result) ? $result : null,
    'output' => $echoed,
    'error' => $error,
]);
