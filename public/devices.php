<?php
/**
 * 天旭能源监测平台 - 设备台账（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$keyword = query_param('keyword');
$siteCode = query_param('site_code');
$cycle = query_param('inspect_cycle');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(device_no LIKE :kw OR device_name LIKE :kw OR model LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($siteCode !== '') {
    $where[] = 'site_code = :site';
    $params[':site'] = $siteCode;
}
if ($cycle !== '') {
    $where[] = 'inspect_cycle = :cy';
    $params[':cy'] = $cycle;
}

$sql = 'SELECT * FROM devices';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY device_no ASC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$siteMap = site_names($pdo);
$stmt = $pdo->prepare('SELECT DISTINCT inspect_cycle FROM devices ORDER BY inspect_cycle');
$stmt->execute();
$cycleOptions = $stmt->fetchAll(PDO::FETCH_COLUMN);

render_header('设备台账', 'devices');
?>
<div class="grid grid-3" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 设备数量</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">台</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">覆盖场站</p>
        <p class="stat-value"><?= count(array_unique(array_column($rows, 'site_code'))) ?><span class="unit">座</span></p>
    </div>
    <div class="stat is-accent">
        <p class="stat-label">巡检周期种类</p>
        <p class="stat-value"><?= count($cycleOptions) ?><span class="unit">类</span></p>
        <div class="stat-foot">月度 / 季度 / 半年</div>
    </div>
</div>

<form class="toolbar" method="get" action="/devices.php">
    <div class="field">
        <label for="keyword">设备编号 / 名称 / 型号</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 SB-TX-01 或 SG250">
    </div>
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
        <label for="inspect_cycle">巡检周期</label>
        <select id="inspect_cycle" name="inspect_cycle">
            <option value="">全部周期</option>
            <?php foreach ($cycleOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $cycle === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="spacer"></div>
    <button type="submit" class="btn btn-amber">筛选</button>
    <a class="btn btn-ghost" href="/devices.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>设备编号</th>
                <th>设备名称</th>
                <th>型号</th>
                <th>安装位置</th>
                <th>投运日期</th>
                <th>巡检周期</th>
                <th>下次巡检</th>
                <th>所属站点</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="8">
                    <div class="empty">
                        <strong>没有符合条件的设备</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['device_no']) ?></td>
                <td><?= e($row['device_name']) ?></td>
                <td class="sub"><?= e($row['model']) ?></td>
                <td><?= e($row['location']) ?></td>
                <td><?= e($row['commission_date']) ?></td>
                <td><span class="badge info"><?= e($row['inspect_cycle']) ?></span></td>
                <td><?= e(($row['next_inspect_date'] ?? '') !== '' ? $row['next_inspect_date'] : '待排期') ?></td>
                <td><a href="/sites.php?keyword=<?= e(urlencode((string)$row['site_code'])) ?>"><?= e($siteMap[$row['site_code']] ?? $row['site_code']) ?></a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="pager">
    <span>共 <?= count($rows) ?> 条记录，最多显示 300 条</span>
    <div class="pages"><span class="is-current">1</span></div>
</div>
<?php
render_footer();
