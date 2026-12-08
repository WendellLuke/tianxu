<?php
/**
 * 天旭能源监测平台 - 站点详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id');

$stmt = $pdo->prepare('SELECT * FROM sites WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$site = $stmt->fetch();

if (!$site) {
    http_response_code(404);
    render_header('站点详情', 'sites');
    echo '<div class="empty"><strong>场站不存在</strong>该场站可能已被移除或编号有误</div>';
    render_footer();
    exit;
}

$siteCode = (string)$site['site_code'];

// 该站近六个月报表
$stmt = $pdo->prepare('SELECT * FROM energy_reports WHERE site_code = :c ORDER BY period DESC LIMIT 6');
$stmt->execute([':c' => $siteCode]);
$reports = $stmt->fetchAll();

// 该站账单
$stmt = $pdo->prepare('SELECT * FROM bills WHERE site_code = :c ORDER BY period DESC LIMIT 6');
$stmt->execute([':c' => $siteCode]);
$bills = $stmt->fetchAll();

// 该站告警
$stmt = $pdo->prepare('SELECT * FROM alarms WHERE site_code = :c ORDER BY occurred_at DESC LIMIT 5');
$stmt->execute([':c' => $siteCode]);
$alarms = $stmt->fetchAll();

// 该站在线设备
$stmt = $pdo->prepare('SELECT * FROM devices WHERE site_code = :c ORDER BY device_no ASC');
$stmt->execute([':c' => $siteCode]);
$devices = $stmt->fetchAll();

// 该站抄表记录
$stmt = $pdo->prepare('SELECT * FROM meters WHERE site_code = :c ORDER BY collected_at DESC LIMIT 5');
$stmt->execute([':c' => $siteCode]);
$meters = $stmt->fetchAll();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(generation), 0) AS g, COALESCE(SUM(feed_in), 0) AS f, COALESCE(SUM(self_use), 0) AS s FROM energy_reports WHERE site_code = :c');
$stmt->execute([':c' => $siteCode]);
$sum = $stmt->fetch() ?: ['g' => 0, 'f' => 0, 's' => 0];

render_header('站点详情 · ' . $site['site_name'], 'sites');
?>
<div class="tabs">
    <a href="/sites.php">站点列表</a>
    <a class="is-active" href="/site_detail.php?id=<?= (int)$site['id'] ?>">站点详情</a>
</div>

<div class="detail-grid" style="margin-bottom:20px;">
    <div class="row">
        <div class="k">站点编号</div>
        <div class="v mono"><?= e($site['site_code']) ?></div>
    </div>
    <div class="row">
        <div class="k">站点名称</div>
        <div class="v"><?= e($site['site_name']) ?></div>
    </div>
    <div class="row">
        <div class="k">所在区域</div>
        <div class="v"><?= e($site['region']) ?></div>
    </div>
    <div class="row">
        <div class="k">装机容量</div>
        <div class="v"><?= e(num($site['capacity_mw'], 2)) ?> MW</div>
    </div>
    <div class="row">
        <div class="k">并网日期</div>
        <div class="v"><?= e(cn_date($site['grid_date'])) ?></div>
    </div>
    <div class="row">
        <div class="k">运行状态</div>
        <div class="v"><span class="badge <?= e(status_class((string)$site['run_status'])) ?>"><?= e($site['run_status']) ?></span></div>
    </div>
    <div class="row">
        <div class="k">场站负责人</div>
        <div class="v"><?= e($site['manager']) ?></div>
    </div>
    <div class="row">
        <div class="k">建档时间</div>
        <div class="v"><?= e($site['created_at']) ?></div>
    </div>
</div>

<div class="meter-strip" style="margin-bottom:20px;">
    <div><span>累计发电量</span><strong><?= e(num($sum['g'], 2)) ?></strong></div>
    <div><span>累计上网</span><strong><?= e(num($sum['f'], 2)) ?></strong></div>
    <div><span>累计自用</span><strong><?= e(num($sum['s'], 2)) ?></strong></div>
    <div><span>设备数量</span><strong><?= count($devices) ?></strong></div>
    <div><span>告警记录</span><strong><?= count($alarms) ?></strong></div>
    <div><span>抄表记录</span><strong><?= count($meters) ?></strong></div>
</div>

<div class="grid grid-2" style="margin-bottom:20px;">
    <div class="card">
        <div class="card-head">
            <h2>用能报表</h2>
            <span class="muted">近六期</span>
        </div>
        <div class="card-body tight">
            <table class="data">
                <thead>
                    <tr>
                        <th>报表编号</th>
                        <th>统计周期</th>
                        <th class="num">发电量</th>
                        <th class="num">上网电量</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$reports): ?>
                    <tr><td colspan="4"><div class="empty">该场站暂无报表记录</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($reports as $row): ?>
                    <tr>
                        <td class="mono"><a href="/report_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['report_no']) ?></a></td>
                        <td><?= e($row['period']) ?></td>
                        <td class="num"><?= e(num($row['generation'], 2)) ?></td>
                        <td class="num"><?= e(num($row['feed_in'], 2)) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>结算账单</h2>
            <span class="muted">近六期</span>
        </div>
        <div class="card-body tight">
            <table class="data">
                <thead>
                    <tr>
                        <th>账单号</th>
                        <th>结算周期</th>
                        <th class="num">金额（元）</th>
                        <th>状态</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$bills): ?>
                    <tr><td colspan="4"><div class="empty">该场站暂无结算账单</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($bills as $row): ?>
                    <tr>
                        <td class="mono"><?= e($row['bill_no']) ?></td>
                        <td><?= e($row['period']) ?></td>
                        <td class="num"><?= e(num($row['amount'], 2)) ?></td>
                        <td><span class="badge <?= e(status_class((string)$row['settle_status'])) ?>"><?= e($row['settle_status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head">
            <h2>设备台账</h2>
            <span class="muted"><?= count($devices) ?> 台</span>
        </div>
        <div class="card-body tight">
            <table class="data">
                <thead>
                    <tr>
                        <th>设备编号</th>
                        <th>设备名称</th>
                        <th>型号</th>
                        <th>巡检周期</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$devices): ?>
                    <tr><td colspan="4"><div class="empty">该场站暂无设备记录</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($devices as $row): ?>
                    <tr>
                        <td class="mono"><?= e($row['device_no']) ?></td>
                        <td><?= e($row['device_name']) ?></td>
                        <td class="sub"><?= e($row['model']) ?></td>
                        <td><?= e($row['inspect_cycle']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>告警与抄表</h2>
            <span class="muted">最近记录</span>
        </div>
        <div class="card-body tight">
            <ul class="list-plain">
                <?php foreach ($alarms as $row): ?>
                <li>
                    <span class="dot" style="background:<?= $row['alarm_level'] === '紧急' ? '#a83a2c' : ($row['alarm_level'] === '重要' ? '#a8701a' : '#37596f') ?>;"></span>
                    <div class="li-main">
                        <strong><?= e($row['device_name']) ?> · <?= e($row['alarm_level']) ?></strong>
                        <span><?= e($row['occurred_at']) ?> · <?= e($row['handle_status']) ?></span>
                    </div>
                    <div class="li-side"><a href="/alarm_detail.php?id=<?= (int)$row['id'] ?>">详情</a></div>
                </li>
                <?php endforeach; ?>
                <?php foreach ($meters as $row): ?>
                <li>
                    <span class="dot" style="background:#8a8377;"></span>
                    <div class="li-main">
                        <strong>抄表 <?= e($row['meter_no']) ?> · <?= e($row['period_type']) ?></strong>
                        <span><?= e($row['collected_at']) ?> · 读数 <?= e(num($row['reading'], 2)) ?> kWh</span>
                    </div>
                    <div class="li-side"><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></div>
                </li>
                <?php endforeach; ?>
                <?php if (!$alarms && !$meters): ?>
                <li><div class="li-main">该场站暂无告警与抄表记录</div></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</div>
<?php
render_footer();
