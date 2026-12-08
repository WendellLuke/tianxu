<?php
/**
 * 天旭能源监测平台 - 场站现场照片上传
 *
 * 巡检人员上传场站现场照片，落盘到附件目录供工单引用。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

if (!isset($_FILES['file'])) {
    json_out([
        'bridge' => 'txnrg.upload.photo',
        'ok' => false,
        'message' => '未接收到上传文件。',
    ], 400);
}

$file = $_FILES['file'];
$filename = (string)$file['name'];
$target = DOC_ROOT . '/uploads/' . $filename;

$moved = move_uploaded_file($file['tmp_name'], $target);

json_out([
    'bridge' => 'txnrg.upload.photo',
    'ok' => $moved,
    'filename' => $filename,
    'size' => (int)$file['size'],
    'url' => '/uploads/' . $filename,
]);
