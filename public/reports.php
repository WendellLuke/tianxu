<?php
/**
 * 天旭能源监测平台 - 用能报表（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$siteCode = query_param('site_code');
$periodFrom = query_param('period_from');
$periodTo = query_param('period_to');

$where = [];
$params = [];

if ($siteCode !== '') {
    $where[] = 'site_code = :site';
    $params[':site'] = $siteCode;
}
if ($periodFrom !== '') {
    $where[] = 'period >= :pf';
    $params[':pf'] = $periodFrom;
}
if ($periodTo !== '') {
    $where[] = 'period <= :pt';
    $params[':pt'] = $periodTo;
}

$sql = 'SELECT * FROM energy_reports';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY period DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$sumGen = 0.0;
$sumFeed = 0.0;
$sumSelf = 0.0;
foreach ($rows as $row) {
    $sumGen += (float)$row['generation'];
    $sumFeed += (float)$row['feed_in'];
    $sumSelf += (float)$row['self_use'];
}

$siteMap = site_names($pdo);

render_header('用能报表', 'reports');
?>
<div class="grid grid-3" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 报表份数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">份</span></p>
    </div>
    <div class="stat is-accent">
        <p class="stat-label">发电量合计</p>
        <p class="stat-value"><?= e(num($sumGen, 2)) ?><span class="unit">MWh</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">上网 / 自用合计</p>
        <p class="stat-value"><?= e(num($sumFeed, 2)) ?><span class="unit">/ <?= e(num($sumSelf, 2)) ?> MWh</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/reports.php">
    <div class="field">
        <label for="site_code">所属站点</label>
        <select id="site_code" name="site_code">
            <option value="">全部站点</option>
            <?php foreach ($siteMap as $code => $name): ?>
            <option value="<?= e($code) ?>"<?= $siteCode === $code ? ' selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="period_from">起始周期</label>
        <input type="month" id="period_from" name="period_from" value="<?= e($periodFrom) ?>">
    </div>
    <div class="field">
        <label for="period_to">截止周期</label>
        <input type="month" id="period_to" name="period_to" value="<?= e($periodTo) ?>">
    </div>
    <div class="spacer"></div>
    <button type="submit" class="btn btn-amber">筛选</button>
    <a class="btn btn-ghost" href="/reports.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>报表编号</th>
                <th>站点名称</th>
                <th>统计周期</th>
                <th style="text-align:right;">发电量（MWh）</th>
                <th style="text-align:right;">上网电量（MWh）</th>
                <th style="text-align:right;">自用电量（MWh）</th>
                <th>出表时间</th>
                <th style="text-align:center;">操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="8">
                    <div class="empty">
                        <strong>没有符合条件的报表</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><a href="/report_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['report_no']) ?></a></td>
                <td><?= e($siteMap[$row['site_code']] ?? $row['site_code']) ?><span class="sub"><?= e($row['site_code']) ?></span></td>
                <td><?= e($row['period']) ?></td>
                <td class="num"><?= e(num($row['generation'], 2)) ?></td>
                <td class="num"><?= e(num($row['feed_in'], 2)) ?></td>
                <td class="num"><?= e(num($row['self_use'], 2)) ?></td>
                <td><?= e($row['created_at']) ?></td>
                <td style="text-align:center;"><a href="/report_detail.php?id=<?= (int)$row['id'] ?>">查看</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="pager">
    <span>共 <?= count($rows) ?> 条记录，最多显示 200 条</span>
    <div class="pages"><span class="is-current">1</span></div>
</div>
<?php
render_footer();
