<?php
/**
 * 天旭能源监测平台 - 告警详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id');

$stmt = $pdo->prepare('SELECT * FROM alarms WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$alarm = $stmt->fetch();

if (!$alarm) {
    http_response_code(404);
    render_header('告警详情', 'alarms');
    echo '<div class="empty"><strong>告警记录不存在</strong>该记录可能已被归档或编号有误</div>';
    render_footer();
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM sites WHERE site_code = :c LIMIT 1');
$stmt->execute([':c' => $alarm['site_code']]);
$site = $stmt->fetch() ?: [];

$stmt = $pdo->prepare('SELECT * FROM devices WHERE site_code = :c AND device_name = :d LIMIT 1');
$stmt->execute([':c' => $alarm['site_code'], ':d' => $alarm['device_name']]);
$device = $stmt->fetch() ?: [];

$stmt = $pdo->prepare('SELECT * FROM alarms WHERE site_code = :c AND id <> :id ORDER BY occurred_at DESC LIMIT 5');
$stmt->execute([':c' => $alarm['site_code'], ':id' => (int)$alarm['id']]);
$related = $stmt->fetchAll();

render_header('告警详情 · ' . $alarm['alarm_no'], 'alarms');
?>
<div class="tabs">
    <a href="/alarms.php">告警列表</a>
    <a class="is-active" href="/alarm_detail.php?id=<?= (int)$alarm['id'] ?>">告警详情</a>
</div>

<div class="card" style="margin-bottom:20px;">
    <div class="card-head">
        <h2>告警单 <?= e($alarm['alarm_no']) ?></h2>
        <span>
            <span class="badge <?= e(status_class((string)$alarm['alarm_level'])) ?>"><?= e($alarm['alarm_level']) ?></span>
            <span class="badge <?= e(status_class((string)$alarm['handle_status'])) ?>"><?= e($alarm['handle_status']) ?></span>
        </span>
    </div>
    <div class="card-body">
        <div class="detail-grid" style="border-top:none;">
            <div class="row">
                <div class="k">告警号</div>
                <div class="v mono"><?= e($alarm['alarm_no']) ?></div>
            </div>
            <div class="row">
                <div class="k">发生时间</div>
                <div class="v"><?= e($alarm['occurred_at']) ?></div>
            </div>
            <div class="row">
                <div class="k">所属站点</div>
                <div class="v"><?= e($site['site_name'] ?? $alarm['site_code']) ?><span class="sub"><?= e($alarm['site_code']) ?></span></div>
            </div>
            <div class="row">
                <div class="k">所在区域</div>
                <div class="v"><?= e($site['region'] ?? '—') ?></div>
            </div>
            <div class="row">
                <div class="k">告警设备</div>
                <div class="v"><?= e($alarm['device_name']) ?></div>
            </div>
            <div class="row">
                <div class="k">设备型号</div>
                <div class="v"><?= e($device['model'] ?? '—') ?></div>
            </div>
            <div class="row">
                <div class="k">告警级别</div>
                <div class="v"><?= e($alarm['alarm_level']) ?></div>
            </div>
            <div class="row">
                <div class="k">处理状态</div>
                <div class="v"><?= e($alarm['handle_status']) ?></div>
            </div>
            <div class="row span-2">
                <div class="k">处理说明</div>
                <div class="v"><?= e($alarm['detail']) ?></div>
            </div>
        </div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head">
            <h2>关联设备</h2>
            <span class="muted">按设备名称匹配台账</span>
        </div>
        <div class="card-body">
            <?php if ($device): ?>
            <div class="detail-grid" style="border-top:none;grid-template-columns:1fr;">
                <div class="row">
                    <div class="k">设备编号</div>
                    <div class="v mono"><?= e($device['device_no']) ?></div>
                </div>
                <div class="row">
                    <div class="k">型号</div>
                    <div class="v"><?= e($device['model']) ?></div>
                </div>
                <div class="row">
                    <div class="k">安装位置</div>
                    <div class="v"><?= e($device['location']) ?></div>
                </div>
                <div class="row">
                    <div class="k">投运日期</div>
                    <div class="v"><?= e(cn_date($device['commission_date'])) ?></div>
                </div>
                <div class="row">
                    <div class="k">巡检周期</div>
                    <div class="v"><?= e($device['inspect_cycle']) ?></div>
                </div>
            </div>
            <?php else: ?>
            <div class="empty">台账中未匹配到该设备名称，请确认设备信息。</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>同站其他告警</h2>
            <span class="muted">最近 5 条</span>
        </div>
        <div class="card-body tight">
            <table class="data">
                <thead>
                    <tr>
                        <th>告警号</th>
                        <th>设备</th>
                        <th>级别</th>
                        <th>状态</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$related): ?>
                    <tr><td colspan="4"><div class="empty">该站点暂无其他告警</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($related as $row): ?>
                    <tr>
                        <td class="mono"><a href="/alarm_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['alarm_no']) ?></a></td>
                        <td><?= e($row['device_name']) ?></td>
                        <td><span class="badge <?= e(status_class((string)$row['alarm_level'])) ?>"><?= e($row['alarm_level']) ?></span></td>
                        <td><span class="badge <?= e(status_class((string)$row['handle_status'])) ?>"><?= e($row['handle_status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
render_footer();
