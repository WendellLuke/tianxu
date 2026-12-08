<?php
/**
 * 天旭能源监测平台 - 电表抄读（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = '';
$noticeType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if (!can('meter.entry')) {
        forbid('抄表补录仅限系统管理员与数据专员操作。');
    }

    $meterNo = post_param('meter_no');
    $siteCode = post_param('site_code');
    $reading = (float)post_param('reading');
    $periodType = post_param('period_type');
    $collectedAt = post_param('collected_at');
    $meterStatus = post_param('status');
    $reader = post_param('reader');

    $periodOptionsList = ['峰段', '平段', '谷段'];
    $statusList = ['已抄读', '待抄读', '异常'];

    if (!preg_match('/^DB-\d{4}-\d{4}$/', $meterNo)) {
        $notice = '表号须形如 DB-2026-0401。';
        $noticeType = 'danger';
    } elseif ($siteCode === '' || !in_array($periodType, $periodOptionsList, true)) {
        $notice = '请选择所属场站与抄读时段。';
        $noticeType = 'danger';
    } elseif (!in_array($meterStatus, $statusList, true) || $reader === '') {
        $notice = '请选择抄读状态并填写抄表人。';
        $noticeType = 'danger';
    } elseif ($collectedAt === '' || strtotime($collectedAt) === false) {
        $notice = '请填写采集时间。';
        $noticeType = 'danger';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM meters WHERE meter_no = :m LIMIT 1');
        $stmt->execute([':m' => $meterNo]);
        if ($stmt->fetch()) {
            $notice = '该表号已有抄读记录，请核对后在原记录上复核。';
            $noticeType = 'danger';
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO meters (meter_no, site_code, reading, period_type, collected_at, status, reader)
                 VALUES (:m, :c, :r, :p, :t, :s, :u)'
            );
            $stmt->execute([
                ':m' => $meterNo,
                ':c' => $siteCode,
                ':r' => $reading,
                ':p' => $periodType,
                ':t' => date('Y-m-d H:i:s', strtotime($collectedAt)),
                ':s' => $meterStatus,
                ':u' => $reader,
            ]);
            $notice = '表号 ' . $meterNo . ' 的抄读记录已补录。';
        }
    }
}

$siteCode = query_param('site_code');
$periodType = query_param('period_type');
$status = query_param('status');
$dateFrom = query_param('date_from');
$dateTo = query_param('date_to');

$where = [];
$params = [];

if ($siteCode !== '') {
    $where[] = 'site_code = :site';
    $params[':site'] = $siteCode;
}
if ($periodType !== '') {
    $where[] = 'period_type = :pt';
    $params[':pt'] = $periodType;
}
if ($status !== '') {
    $where[] = 'status = :st';
    $params[':st'] = $status;
}
if ($dateFrom !== '') {
    $where[] = 'collected_at >= :df';
    $params[':df'] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'collected_at <= :dt';
    $params[':dt'] = $dateTo . ' 23:59:59';
}

$sql = 'SELECT * FROM meters';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY collected_at DESC, id DESC LIMIT 300';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$siteMap = site_names($pdo);
$periodOptions = ['峰段', '平段', '谷段'];
$statusOptions = ['已抄读', '待抄读', '异常'];

$sumReading = 0.0;
$okCount = 0;
foreach ($rows as $row) {
    $sumReading += (float)$row['reading'];
    if ($row['status'] === '已抄读') {
        $okCount++;
    }
}

$token = csrf_token();

render_header('电表抄读', 'meters');
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?= e($noticeType) ?>"><?= e($notice) ?></div>
<?php endif; ?>
<div class="grid grid-3" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 抄表记录</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">条</span></p>
        <div class="stat-foot">已抄读 <?= $okCount ?> 条</div>
    </div>
    <div class="stat is-accent">
        <p class="stat-label">抄见读数合计</p>
        <p class="stat-value"><?= e(num($sumReading, 2)) ?><span class="unit">kWh</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">抄表完成率</p>
        <p class="stat-value"><?= e(num(count($rows) > 0 ? $okCount / count($rows) * 100 : 0, 1)) ?><span class="unit">%</span></p>
        <div class="stat-foot">按筛选结果计算</div>
    </div>
</div>

<form class="toolbar" method="get" action="/meters.php">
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
        <label for="period_type">抄读时段</label>
        <select id="period_type" name="period_type">
            <option value="">全部时段</option>
            <?php foreach ($periodOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $periodType === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">抄读状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="date_from">起始采集日</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
    </div>
    <div class="field">
        <label for="date_to">截止采集日</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
    </div>
    <button type="submit" class="btn btn-amber">筛选</button>
    <a class="btn btn-ghost" href="/meters.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>表号</th>
                <th>所属站点</th>
                <th style="text-align:right;">抄见读数（kWh）</th>
                <th>抄读时段</th>
                <th>采集时间</th>
                <th>抄读状态</th>
                <th>抄表人</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="7">
                    <div class="empty">
                        <strong>没有符合条件的抄表记录</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['meter_no']) ?></td>
                <td><?= e($siteMap[$row['site_code']] ?? $row['site_code']) ?><span class="sub"><?= e($row['site_code']) ?></span></td>
                <td class="num"><?= e(num($row['reading'], 2)) ?></td>
                <td><?= e($row['period_type']) ?></td>
                <td><?= e($row['collected_at']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['status'])) ?>"><?= e($row['status']) ?></span></td>
                <td><?= e($row['reader']) ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="pager" style="margin-bottom:18px;">
    <span>共 <?= count($rows) ?> 条记录，最多显示 300 条</span>
    <div class="pages"><span class="is-current">1</span></div>
</div>

<?php if (can('meter.entry')): ?>
<div class="card">
    <div class="card-head">
        <h2>抄表记录补录</h2>
        <span class="muted">现场表计补抄后录入，抄见读数单位 kWh</span>
    </div>
    <div class="card-body">
        <form method="post" action="/meters.php">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <div class="form-grid">
                <div class="field">
                    <label for="new_meter_no">表号</label>
                    <input type="text" id="new_meter_no" name="meter_no" placeholder="DB-2026-0401" pattern="DB-\d{4}-\d{4}" required>
                </div>
                <div class="field">
                    <label for="new_meter_site">所属场站</label>
                    <select id="new_meter_site" name="site_code" required>
                        <?php foreach ($siteMap as $code => $name): ?>
                        <option value="<?= e($code) ?>"><?= e($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="new_reading">抄见读数（kWh）</label>
                    <input type="number" id="new_reading" name="reading" step="0.01" min="0" required>
                </div>
                <div class="field">
                    <label for="new_period_type">抄读时段</label>
                    <select id="new_period_type" name="period_type" required>
                        <?php foreach ($periodOptions as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="new_collected_at">采集时间</label>
                    <input type="datetime-local" id="new_collected_at" name="collected_at" value="<?= e(date('Y-m-d\TH:i')) ?>" required>
                </div>
                <div class="field">
                    <label for="new_meter_status">抄读状态</label>
                    <select id="new_meter_status" name="status" required>
                        <?php foreach ($statusOptions as $item): ?>
                        <option value="<?= e($item) ?>"<?= $item === '已抄读' ? ' selected' : '' ?>><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="new_reader">抄表人</label>
                    <input type="text" id="new_reader" name="reader" value="<?= e(current_user()['display_name']) ?>" required>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-amber">保存补录</button>
                <span class="muted" style="align-self:center;">补录记录参与当月抄表完成率统计</span>
            </div>
        </form>
    </div>
</div>
<?php else: ?>
<div class="note">当前角色为「<?= e(current_user()['role']) ?>」，抄表补录由系统管理员、数据专员办理。</div>
<?php endif; ?>
<?php
render_footer();
