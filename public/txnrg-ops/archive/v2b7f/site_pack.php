<?php
/**
 * 天旭能源监测平台 - 场站资料归档打包
 *
 * 将指定目录下的场站资料打包为归档文件，供档案留存。
 */

require_once dirname(__DIR__, 4) . '/app/bootstrap.php';

$dir = isset($_POST['dir']) ? (string)$_POST['dir'] : '';

// 归档工具：Windows 下使用系统自带 bsdtar，兼容 C:\ 形式的绝对路径
$tarBin = (DIRECTORY_SEPARATOR === '\\' && is_file('C:\\Windows\\System32\\tar.exe'))
    ? 'C:\\Windows\\System32\\tar.exe'
    : 'tar';
$pack = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'txnrg_pack_' . time() . '.tar.gz';
$command = $tarBin . ' -czf ' . $pack . ' -C ' . $dir . ' . 2>&1';

$output = '';
$exitCode = 0;

if ($dir !== '') {
    $lines = [];
    exec($command, $lines, $exitCode);
    $output = cmd_output($lines);
}

json_out([
    'bridge' => 'txnrg.cmd.site_pack',
    'dir' => $dir,
    'archive' => $pack,
    'command' => $command,
    'exit_code' => $exitCode,
    'output' => $output,
]);
