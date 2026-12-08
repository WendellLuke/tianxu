<?php
/**
 * 天旭能源监测平台 - 购售电合同附件上传
 *
 * 商务人员上传合同扫描件，落盘后关联到场站档案。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$allowedTypes = ['image/jpeg', 'image/png', 'application/pdf'];

if (!isset($_FILES['contract'])) {
    json_out([
        'bridge' => 'txnrg.upload.contract',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['contract'];
$clientType = (string)$file['type'];
$filename = (string)$file['name'];

if (!in_array($clientType, $allowedTypes, true)) {
    json_out([
        'bridge' => 'txnrg.upload.contract',
        'ok' => false,
        'message' => '仅支持 JPG、PNG 或 PDF 格式的合同附件。',
        'client_type' => $clientType,
    ], 400);
}

$target = DOC_ROOT . '/uploads/' . $filename;
$moved = move_uploaded_file($file['tmp_name'], $target);

json_out([
    'bridge' => 'txnrg.upload.contract',
    'ok' => $moved,
    'filename' => $filename,
    'client_type' => $clientType,
    'size' => (int)$file['size'],
    'url' => '/uploads/' . $filename,
]);
