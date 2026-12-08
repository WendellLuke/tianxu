<?php
/**
 * 天旭能源监测平台 - 用能报表详情
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$id = (int)query_param('id');

$stmt = $pdo->prepare('SELECT * FROM energy_reports WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $id]);
$report = $stmt->fetch();

if (!$report) {
    http_response_code(404);
    render_header('用能报表', 'reports');
    echo '<div class="empty"><strong>报表不存在</strong>该报表可能已被撤回或编号有误</div>';
    render_footer();
    exit;
}

$siteCode = (string)$report['site_code'];

$stmt = $pdo->prepare('SELECT * FROM sites WHERE site_code = :c LIMIT 1');
$stmt->execute([':c' => $siteCode]);
$site = $stmt->fetch() ?: [];

$stmt = $pdo->prepare('SELECT * FROM bills WHERE site_code = :c AND period = :p LIMIT 1');
$stmt->execute([':c' => $siteCode, ':p' => $report['period']]);
$bill = $stmt->fetch() ?: [];

$stmt = $pdo->prepare('SELECT * FROM meters WHERE site_code = :c ORDER BY collected_at DESC LIMIT 4');
$stmt->execute([':c' => $siteCode]);
$meters = $stmt->fetchAll();

$gen = (float)$report['generation'];
$feed = (float)$report['feed_in'];
$self = (float)$report['self_use'];
$loss = max(0.0, $gen - $feed - $self);
$selfRate = $gen > 0 ? $self / $gen * 100 : 0.0;
$feedRate = $gen > 0 ? $feed / $gen * 100 : 0.0;

render_header('用能报表 · ' . $report['report_no'], 'reports');
?>
<div class="tabs">
    <a href="/reports.php">报表列表</a>
    <a class="is-active" href="/report_detail.php?id=<?= (int)$report['id'] ?>">报表详情</a>
</div>

<div class="detail-grid" style="margin-bottom:20px;">
    <div class="row">
        <div class="k">报表编号</div>
        <div class="v mono"><?= e($report['report_no']) ?></div>
    </div>
    <div class="row">
        <div class="k">统计周期</div>
        <div class="v"><?= e($report['period']) ?></div>
    </div>
    <div class="row">
        <div class="k">所属站点</div>
        <div class="v"><?= e($site['site_name'] ?? $siteCode) ?><span class="sub"><?= e($siteCode) ?></span></div>
    </div>
    <div class="row">
        <div class="k">所在区域</div>
        <div class="v"><?= e($site['region'] ?? '—') ?></div>
    </div>
    <div class="row">
        <div class="k">发电量</div>
        <div class="v"><?= e(num($gen, 2)) ?> MWh</div>
    </div>
    <div class="row">
        <div class="k">上网电量</div>
        <div class="v"><?= e(num($feed, 2)) ?> MWh</div>
    </div>
    <div class="row">
        <div class="k">自用电量</div>
        <div class="v"><?= e(num($self, 2)) ?> MWh</div>
    </div>
    <div class="row">
        <div class="k">出表时间</div>
        <div class="v"><?= e($report['created_at']) ?></div>
    </div>
</div>

<div class="grid grid-4" style="margin-bottom:20px;">
    <div class="stat">
        <p class="stat-label">上网比例</p>
        <p class="stat-value"><?= e(num($feedRate, 1)) ?><span class="unit">%</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">自用比例</p>
        <p class="stat-value"><?= e(num($selfRate, 1)) ?><span class="unit">%</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">线损与其他</p>
        <p class="stat-value"><?= e(num($loss, 2)) ?><span class="unit">MWh</span></p>
    </div>
    <div class="stat is-accent">
        <p class="stat-label">单位容量发电</p>
        <p class="stat-value"><?= e(num(((float)($site['capacity_mw'] ?? 0)) > 0 ? $gen / (float)$site['capacity_mw'] : 0, 2)) ?><span class="unit">MWh/MW</span></p>
    </div>
</div>

<div class="grid grid-2">
    <div class="card">
        <div class="card-head">
            <h2>电量构成</h2>
            <span class="muted">单位：MWh</span>
        </div>
        <div class="card-body">
            <table class="mini-table">
                <tbody>
                    <tr>
                        <td style="width:34%;">发电量</td>
                        <td class="num"><?= e(num($gen, 2)) ?></td>
                        <td style="width:44%;"><div class="progress"><i style="width:100%"></i></div></td>
                    </tr>
                    <tr>
                        <td>上网电量</td>
                        <td class="num"><?= e(num($feed, 2)) ?></td>
                        <td><div class="progress"><i style="width:<?= e(number_format($feedRate, 1, '.', '')) ?>%"></i></div></td>
                    </tr>
                    <tr>
                        <td>自用电量</td>
                        <td class="num"><?= e(num($self, 2)) ?></td>
                        <td><div class="progress"><i style="width:<?= e(number_format($selfRate, 1, '.', '')) ?>%"></i></div></td>
                    </tr>
                </tbody>
            </table>

            <?php if ($bill): ?>
            <div class="note" style="margin-top:16px;">
                该周期对应结算账单 <strong><?= e($bill['bill_no']) ?></strong>，
                金额 <?= e(num($bill['amount'], 2)) ?> 元，
                状态 <?= e($bill['settle_status']) ?>，结算截止 <?= e($bill['due_date']) ?>。
            </div>
            <?php else: ?>
            <div class="note" style="margin-top:16px;">该统计周期暂未生成结算账单。</div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>关联抄表记录</h2>
            <span class="muted">按采集时间倒序</span>
        </div>
        <div class="card-body tight">
            <table class="data">
                <thead>
                    <tr>
                        <th>表号</th>
                        <th>时段</th>
                        <th class="num">读数（kWh）</th>
                        <th>状态</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$meters): ?>
                    <tr><td colspan="4"><div class="empty">该站点暂无抄表记录</div></td></tr>
                    <?php endif; ?>
                    <?php foreach ($meters as $row): ?>
                    <tr>
                        <td class="mono"><?= e($row['meter_no']) ?></td>
                        <td><?= e($row['period_type']) ?></td>
                        <td class="num"><?= e(num($row['reading'], 2)) ?></td>
                        <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php
render_footer();
