<?php
/**
 * 天旭能源监测平台 - 页面框架（页头 / 侧边导航 / 页脚）
 */

declare(strict_types=1);

/**
 * 输出页面头部与侧边导航。
 *
 * @param string $title  页面标题
 * @param string $active 当前导航标识
 */
function render_header(string $title, string $active = ''): void
{
    $user = current_user();
    $nav = [
        'dashboard' => ['/dashboard.php', '运行总览', '总'],
        'sites' => ['/sites.php', '站点管理', '站'],
        'meters' => ['/meters.php', '电表抄读', '表'],
        'reports' => ['/reports.php', '用能报表', '报'],
        'bills' => ['/bills.php', '账单结算', '账'],
        'alarms' => ['/alarms.php', '告警管理', '警'],
        'devices' => ['/devices.php', '设备台账', '备'],
        'settings' => ['/settings.php', '系统设置', '设'],
    ];
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="/assets/style.css">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div class="brand">
            <div class="brand-mark">天旭</div>
            <div class="brand-text">
                <strong><?= e(APP_NAME) ?></strong>
                <span><?= e(APP_COMPANY) ?></span>
            </div>
        </div>
        <nav class="nav">
            <?php foreach ($nav as $key => $item): ?>
            <a class="nav-item<?= $active === $key ? ' is-active' : '' ?>" href="<?= e($item[0]) ?>">
                <span class="nav-glyph"><?= e($item[2]) ?></span>
                <span><?= e($item[1]) ?></span>
            </a>
            <?php endforeach; ?>
        </nav>
        <div class="sidebar-foot">
            <div class="user-card">
                <div class="user-avatar"><?= e(mb_substr((string)($user['display_name'] ?? '员'), 0, 1)) ?></div>
                <div class="user-meta">
                    <strong><?= e($user['display_name'] ?? '') ?></strong>
                    <span><?= e($user['role'] ?? '') ?></span>
                </div>
            </div>
            <a class="logout-link" href="/logout.php">退出登录</a>
        </div>
    </aside>
    <main class="main">
        <header class="page-head">
            <div>
                <p class="page-eyebrow"><?= e(APP_COMPANY) ?></p>
                <h1><?= e($title) ?></h1>
            </div>
            <div class="page-head-side">
                <span class="clock"><?= e(date('Y年m月d日')) ?></span>
            </div>
        </header>
        <div class="page-body">
<?php
}

/**
 * 输出页面尾部。
 */
function render_footer(): void
{
    ?>
        </div>
        <footer class="page-foot">
            <span>© <?= e(date('Y')) ?> <?= e(APP_COMPANY) ?> · <?= e(APP_NAME) ?></span>
            <span>监测数据按公司生产运行管理制度留存</span>
        </footer>
    </main>
</div>
</body>
</html>
<?php
}

/**
 * 状态徽标样式名。
 */
function status_class(string $status): string
{
    $map = [
        '运行中' => 'ok',
        '限功率' => 'warn',
        '检修中' => 'info',
        '待并网' => 'info',
        '已抄读' => 'ok',
        '待抄读' => 'warn',
        '异常' => 'danger',
        '已结算' => 'ok',
        '已开票' => 'info',
        '结算中' => 'warn',
        '待结算' => 'warn',
        '已闭环' => 'ok',
        '处理中' => 'warn',
        '未处理' => 'danger',
        '紧急' => 'danger',
        '重要' => 'warn',
        '一般' => 'info',
    ];

    return $map[$status] ?? 'info';
}

/**
 * 站点编号 => 站点名称 映射。
 *
 * @return array<string, string>
 */
function site_names(PDO $pdo): array
{
    $map = [];
    $stmt = $pdo->prepare('SELECT site_code, site_name FROM sites ORDER BY site_code');
    $stmt->execute();
    foreach ($stmt->fetchAll() as $row) {
        $map[(string)$row['site_code']] = (string)$row['site_name'];
    }
    return $map;
}
