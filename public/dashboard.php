<?php
/**
 * 天旭能源监测平台 - 运行总览
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$user = current_user();

// 站点规模
$stmt = $pdo->prepare('SELECT COUNT(*) FROM sites');
$stmt->execute();
$siteTotal = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COALESCE(SUM(capacity_mw), 0) FROM sites');
$stmt->execute();
$capTotal = (float)$stmt->fetchColumn();

$stmt = $pdo->prepare('SELECT COUNT(*) FROM sites WHERE run_status = :s');
$stmt->execute([':s' => '运行中']);
$runningSites = (int)$stmt->fetchColumn();

// 当期用能汇总（取报表最新周期）
$stmt = $pdo->prepare('SELECT MAX(period) FROM energy_reports');
$stmt->execute();
$latestPeriod = (string)($stmt->fetchColumn() ?: date('Y-m'));
$stmt = $pdo->prepare(
    'SELECT COALESCE(SUM(generation), 0) AS gen, COALESCE(SUM(feed_in), 0) AS feed, COALESCE(SUM(self_use), 0) AS self
     FROM energy_reports WHERE period = :p'
);
$stmt->execute([':p' => $latestPeriod]);
$periodStat = $stmt->fetch() ?: ['gen' => 0, 'feed' => 0, 'self' => 0];

// 未闭环告警
$stmt = $pdo->prepare("SELECT COUNT(*) FROM alarms WHERE handle_status <> :s");
$stmt->execute([':s' => '已闭环']);
$openAlarms = (int)$stmt->fetchColumn();

// 待结算金额
$stmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) FROM bills WHERE settle_status IN (:a, :b)");
$stmt->execute([':a' => '待结算', ':b' => '结算中']);
$pendingAmount = (float)$stmt->fetchColumn();

// 近六个月上网电量走势
$latestTs = strtotime($latestPeriod . '-01');
if ($latestTs === false) {
    $latestTs = time();
}
$trend = [];
$trendMax = 1.0;
for ($i = 5; $i >= 0; $i--) {
    $key = date('Y-m', strtotime('-' . $i . ' month', $latestTs));
    $stmt = $pdo->prepare('SELECT COALESCE(SUM(generation), 0) AS g, COALESCE(SUM(feed_in), 0) AS f FROM energy_reports WHERE period = :p');
    $stmt->execute([':p' => $key]);
    $row = $stmt->fetch();
    $item = [
        'label' => date('n', strtotime($key . '-01')) . '月',
        'generation' => (float)($row['g'] ?? 0),
        'feed_in' => (float)($row['f'] ?? 0),
    ];
    $trendMax = max($trendMax, $item['generation']);
    $trend[] = $item;
}

// 站点运行状态分布
$stmt = $pdo->prepare('SELECT run_status, COUNT(*) AS c FROM sites GROUP BY run_status ORDER BY c DESC');
$stmt->execute();
$statusRows = $stmt->fetchAll();

// 最新告警
$stmt = $pdo->prepare('SELECT * FROM alarms ORDER BY occurred_at DESC LIMIT 6');
$stmt->execute();
$recentAlarms = $stmt->fetchAll();

// 待处理账单
$stmt = $pdo->prepare("SELECT * FROM bills WHERE settle_status <> :s ORDER BY due_date ASC LIMIT 6");
$stmt->execute([':s' => '已结算']);
$recentBills = $stmt->fetchAll();

$siteMap = site_names($pdo);

$hour = (int)date('G');
$greeting = $hour < 6 ? '夜间值守' : ($hour < 12 ? '上午好' : ($hour < 18 ? '下午好' : '晚上好'));

render_header('运行总览', 'dashboard');
?>
<div class="grid grid-4" style="margin-bottom:20px;">
    <div class="stat">
        <p class="stat-label">接入场站</p>
        <p class="stat-value"><?= $siteTotal ?><span class="unit">座</span></p>
        <div class="stat-foot">其中运行中 <?= $runningSites ?> 座</div>
    </div>
    <div class="stat is-accent">
        <p class="stat-label">装机容量合计</p>
        <p class="stat-value"><?= e(num($capTotal, 2)) ?><span class="unit">MW</span></p>
        <div class="stat-foot">风电、光伏与储能合计</div>
    </div>
    <div class="stat">
        <p class="stat-label"><?= e($latestPeriod) ?> 发电量</p>
        <p class="stat-value"><?= e(num($periodStat['gen'], 2)) ?><span class="unit">MWh</span></p>
        <div class="stat-foot">上网 <?= e(num($periodStat['feed'], 2)) ?> MWh</div>
    </div>
    <div class="stat is-down">
        <p class="stat-label">未闭环告警</p>
        <p class="stat-value"><?= $openAlarms ?><span class="unit">条</span></p>
        <div class="stat-foot">含处理中与未处理</div>
    </div>
</div>

<div class="two-col">
    <div>
        <div class="card" style="margin-bottom:18px;">
            <div class="card-head">
                <h2>近六个月发电与上网电量</h2>
                <div class="legend"><span><em></em>发电量</span><span><em class="alt"></em>上网电量</span></div>
            </div>
            <div class="card-body">
                <div class="bar-chart">
                    <?php foreach ($trend as $item): ?>
                    <div class="bar">
                        <i style="height:<?= e(number_format(max(2, $item['generation'] / $trendMax * 100), 1, '.', '')) ?>%" title="发电量 <?= e(num($item['generation'], 2)) ?> MWh"></i>
                        <i class="alt" style="height:<?= e(number_format(max(1, $item['feed_in'] / $trendMax * 100), 1, '.', '')) ?>%" title="上网电量 <?= e(num($item['feed_in'], 2)) ?> MWh"></i>
                        <span><?= e($item['label']) ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
                <table class="mini-table" style="margin-top:14px;">
                    <thead>
                        <tr>
                            <th>月份</th>
                            <th class="num">发电量（MWh）</th>
                            <th class="num">上网电量（MWh）</th>
                            <th class="num">自用电量（MWh）</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($trend as $item): ?>
                        <tr>
                            <td><?= e($item['label']) ?></td>
                            <td class="num"><?= e(num($item['generation'], 2)) ?></td>
                            <td class="num"><?= e(num($item['feed_in'], 2)) ?></td>
                            <td class="num"><?= e(num($item['generation'] - $item['feed_in'], 2)) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2>场站运行状态</h2>
                <span class="muted">共 <?= $siteTotal ?> 座场站</span>
            </div>
            <div class="card-body tight">
                <table class="data">
                    <thead>
                        <tr>
                            <th>状态</th>
                            <th class="num">场站数</th>
                            <th style="width:46%;">占比</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($statusRows as $row): ?>
                        <tr>
                            <td><span class="badge <?= e(status_class((string)$row['run_status'])) ?>"><?= e($row['run_status']) ?></span></td>
                            <td class="num"><?= (int)$row['c'] ?></td>
                            <td>
                                <div class="progress"><i style="width:<?= e(number_format((int)$row['c'] / max(1, $siteTotal) * 100, 1, '.', '')) ?>%"></i></div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div>
        <div class="card" style="margin-bottom:18px;">
            <div class="card-head">
                <h2><?= e($greeting) ?>，<?= e($user['display_name']) ?></h2>
                <span class="muted"><?= e($user['role']) ?></span>
            </div>
            <div class="card-body">
                <div class="note">
                    当前 <?= e($latestPeriod) ?> 结算周期内待结算与结算中金额合计
                    <strong><?= e(num($pendingAmount, 2)) ?></strong> 元，
                    另有 <strong><?= $openAlarms ?></strong> 条告警尚未闭环，请按运检规程跟进。
                </div>
            </div>
        </div>

        <div class="card" style="margin-bottom:18px;">
            <div class="card-head">
                <h2>最新告警</h2>
                <a class="muted" href="/alarms.php">查看全部 →</a>
            </div>
            <div class="card-body tight">
                <ul class="list-plain">
                    <?php foreach ($recentAlarms as $alarm): ?>
                    <li>
                        <span class="dot" style="background:<?= $alarm['alarm_level'] === '紧急' ? '#a83a2c' : ($alarm['alarm_level'] === '重要' ? '#a8701a' : '#37596f') ?>;"></span>
                        <div class="li-main">
                            <strong><?= e($siteMap[$alarm['site_code']] ?? $alarm['site_code']) ?> · <?= e($alarm['device_name']) ?></strong>
                            <span><?= e($alarm['occurred_at']) ?> · <?= e($alarm['alarm_level']) ?> · <?= e($alarm['handle_status']) ?></span>
                        </div>
                        <div class="li-side"><a href="/alarm_detail.php?id=<?= (int)$alarm['id'] ?>">详情</a></div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <h2>待办结算</h2>
                <a class="muted" href="/bills.php">账单列表 →</a>
            </div>
            <div class="card-body tight">
                <ul class="list-plain">
                    <?php foreach ($recentBills as $bill): ?>
                    <li>
                        <span class="dot"></span>
                        <div class="li-main">
                            <strong><?= e($siteMap[$bill['site_code']] ?? $bill['site_code']) ?> · <?= e($bill['period']) ?></strong>
                            <span><?= e($bill['bill_no']) ?> · 到期 <?= e($bill['due_date']) ?></span>
                        </div>
                        <div class="li-side">
                            <span class="badge <?= e(status_class((string)$bill['settle_status'])) ?>"><?= e($bill['settle_status']) ?></span>
                            <div style="margin-top:3px;"><?= e(num($bill['amount'], 2)) ?> 元</div>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php
render_footer();
