<?php
/**
 * 天旭能源监测平台 - 退出登录
 */

require_once __DIR__ . '/../app/bootstrap.php';

logout_session();
header('Location: /index.php?notice=logout');
exit;
