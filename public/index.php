<?php
/**
 * 天旭能源监测平台 - 登录页
 */

require_once __DIR__ . '/../app/bootstrap.php';

if (is_logged_in()) {
    header('Location: /dashboard.php');
    exit;
}

$error = '';
$notice = query_param('notice');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $username = post_param('username');
    $password = (string)($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = '请输入账号与登录口令。';
    } else {
        $user = attempt_login($pdo, $username, $password);

        if ($user === null) {
            $error = '账号或口令不正确，请重新输入。';
        } else {
            login_session($user);
            header('Location: /dashboard.php');
            exit;
        }
    }
}

$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>登录 · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div class="login-page">
    <section class="login-visual">
        <div class="lv-brand">
            <div class="lv-seal">天旭</div>
            <div>
                <strong><?= e(APP_NAME) ?></strong>
                <span><?= e(APP_COMPANY) ?></span>
            </div>
        </div>

        <div class="lv-core">
            <h1 class="lv-title">看得见的风光<br><em>管得住的电量</em></h1>
            <p class="lv-desc">
                面向新能源场站的运行监测平台，将风电、光伏与储能的发电量、上网电量、抄表数据、
                结算账单与设备告警集中在同一套台账中，帮助运维团队掌握每一座电站的实时运行状况。
            </p>
        </div>

        <div class="lv-meta">
            <div>
                <span>监测范围</span>
                <strong>风电 · 光伏 · 储能</strong>
            </div>
            <div>
                <span>数据口径</span>
                <strong>场站关口计量</strong>
            </div>
            <div>
                <span>访问方式</span>
                <strong>内部授权</strong>
            </div>
        </div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <h2>账号登录</h2>
            <p class="sub">请使用监测平台分配的运维账号进入系统</p>

            <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <?php if ($notice === 'logout'): ?>
            <div class="alert alert-ok">您已安全退出登录。</div>
            <?php endif; ?>

            <form method="post" action="/index.php" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">

                <div class="field">
                    <label for="username">登录账号</label>
                    <input type="text" id="username" name="username" placeholder="请输入邮箱账号" required>
                </div>

                <div class="field">
                    <label for="password">登录口令</label>
                    <input type="password" id="password" name="password" placeholder="请输入登录口令" required>
                </div>

                <button type="submit" class="btn btn-amber btn-block">进入监测平台</button>
            </form>

            <div class="login-note">
                默认账号：<code>admin@tianxu-energy.cn</code><br>
                初始口令：<code>Txnrg@2026</code><br>
                正式使用前请在系统设置中修改默认口令。
            </div>
        </div>
    </section>
</div>
</body>
</html>
