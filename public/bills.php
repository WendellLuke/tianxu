<?php
/**
 * 天旭能源监测平台 - 账单结算（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = '';
$noticeType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if (!can('bill.review')) {
        forbid('结算复核仅限系统管理员与运维主管操作。');
    }

    $billId = (int)post_param('bill_id');
    $newStatus = post_param('settle_status');
    $allowed = ['待结算', '结算中', '已开票', '已结算'];

    if ($billId <= 0 || !in_array($newStatus, $allowed, true)) {
        $notice = '请选择需要复核的账单与结算状态。';
        $noticeType = 'danger';
    } else {
        $stmt = $pdo->prepare('SELECT bill_no, settle_status FROM bills WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $billId]);
        $bill = $stmt->fetch();

        if (!$bill) {
            $notice = '该账单不存在。';
            $noticeType = 'danger';
        } else {
            $stmt = $pdo->prepare('UPDATE bills SET settle_status = :st, reviewed_by = :by, reviewed_at = :at WHERE id = :id');
            $stmt->execute([
                ':st' => $newStatus,
                ':by' => current_user()['display_name'],
                ':at' => date('Y-m-d H:i:s'),
                ':id' => $billId,
            ]);
            $notice = '账单 ' . $bill['bill_no'] . ' 已复核，结算状态由「' . $bill['settle_status'] . '」更新为「' . $newStatus . '」。';
        }
    }
}

$siteCode = query_param('site_code');
$status = query_param('status');
$periodFrom = query_param('period_from');
$periodTo = query_param('period_to');
$keyword = query_param('keyword');
$export = query_param('export');

$where = [];
$params = [];

if ($siteCode !== '') {
    $where[] = 'site_code = :site';
    $params[':site'] = $siteCode;
}
if ($status !== '') {
    $where[] = 'settle_status = :st';
    $params[':st'] = $status;
}
if ($periodFrom !== '') {
    $where[] = 'period >= :pf';
    $params[':pf'] = $periodFrom;
}
if ($periodTo !== '') {
    $where[] = 'period <= :pt';
    $params[':pt'] = $periodTo;
}
if ($keyword !== '') {
    $where[] = 'bill_no LIKE :kw';
    $params[':kw'] = '%' . $keyword . '%';
}

$sql = 'SELECT * FROM bills';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY period DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$siteMap = site_names($pdo);

// 结算明细导出（CSV，Excel 可直接打开）
if ($export === 'csv') {
    if (!can('data.export')) {
        forbid('结算数据导出仅限系统管理员与运维主管操作。');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="txnrg-bills-' . date('Ymd-His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['账单号', '站点编号', '站点名称', '结算周期', '结算金额(元)', '结算状态', '结算截止日', '出账时间', '复核人', '复核时间']);
    foreach ($rows as $row) {
        fputcsv($out, [
            $row['bill_no'],
            $row['site_code'],
            $siteMap[$row['site_code']] ?? '',
            $row['period'],
            number_format((float)$row['amount'], 2, '.', ''),
            $row['settle_status'],
            $row['due_date'],
            $row['created_at'],
            (string)($row['reviewed_by'] ?? ''),
            (string)($row['reviewed_at'] ?? ''),
        ]);
    }
    fclose($out);
    exit;
}

$sumAmount = 0.0;
$settledAmount = 0.0;
foreach ($rows as $row) {
    $sumAmount += (float)$row['amount'];
    if ($row['settle_status'] === '已结算') {
        $settledAmount += (float)$row['amount'];
    }
}

$statusOptions = ['待结算', '结算中', '已开票', '已结算'];
$canReview = can('bill.review');
$canExport = can('data.export');
$token = csrf_token();

render_header('账单结算', 'bills');
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?= e($noticeType) ?>"><?= e($notice) ?></div>
<?php endif; ?>

<div class="grid grid-3" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 账单笔数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">笔</span></p>
    </div>
    <div class="stat is-accent">
        <p class="stat-label">账单金额合计</p>
        <p class="stat-value"><?= e(num($sumAmount, 2)) ?><span class="unit">元</span></p>
    </div>
    <div class="stat is-up">
        <p class="stat-label">已结算金额</p>
        <p class="stat-value"><?= e(num($settledAmount, 2)) ?><span class="unit">元</span></p>
        <div class="stat-foot">占筛选金额 <?= e(num($sumAmount > 0 ? $settledAmount / $sumAmount * 100 : 0, 1)) ?>%</div>
    </div>
</div>

<form class="toolbar" method="get" action="/bills.php">
    <div class="field">
        <label for="keyword">账单号</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 ZD-2026-08">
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
        <label for="status">结算状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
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
    <button type="submit" class="btn btn-amber">筛选</button>
    <a class="btn btn-ghost" href="/bills.php">重置</a>
    <?php if ($canExport): ?>
    <a class="btn btn-ghost" href="/bills.php?<?= e(http_build_query([
        'site_code' => $siteCode,
        'status' => $status,
        'period_from' => $periodFrom,
        'period_to' => $periodTo,
        'keyword' => $keyword,
        'export' => 'csv',
    ])) ?>">导出结算明细 CSV</a>
    <?php endif; ?>
</form>

<div class="table-wrap" style="margin-bottom:20px;">
    <table class="data">
        <thead>
            <tr>
                <th>账单号</th>
                <th>站点名称</th>
                <th>结算周期</th>
                <th style="text-align:right;">结算金额（元）</th>
                <th>结算状态</th>
                <th>结算截止日</th>
                <th>出账时间</th>
                <th>复核</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="8">
                    <div class="empty">
                        <strong>没有符合条件的账单</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['bill_no']) ?></td>
                <td><?= e($siteMap[$row['site_code']] ?? $row['site_code']) ?><span class="sub"><?= e($row['site_code']) ?></span></td>
                <td><?= e($row['period']) ?></td>
                <td class="num"><?= e(num($row['amount'], 2)) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['settle_status'])) ?>"><?= e($row['settle_status']) ?></span></td>
                <td><?= e($row['due_date']) ?></td>
                <td><?= e($row['created_at']) ?></td>
                <td class="sub"><?= e(($row['reviewed_by'] ?? '') !== '' ? $row['reviewed_by'] . ' / ' . $row['reviewed_at'] : '待复核') ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<?php if ($canReview): ?>
<div class="card">
    <div class="card-head">
        <h2>结算复核登记</h2>
        <span class="muted">复核结果同步到账单与到期提醒</span>
    </div>
    <div class="card-body">
        <form method="post" action="/bills.php">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <div class="form-grid">
                <div class="field">
                    <label for="bill_id">结算账单</label>
                    <select id="bill_id" name="bill_id" required>
                        <option value="">请选择账单</option>
                        <?php foreach ($rows as $row): ?>
                        <option value="<?= (int)$row['id'] ?>"><?= e($row['bill_no']) ?> · <?= e($siteMap[$row['site_code']] ?? $row['site_code']) ?> · <?= e($row['period']) ?> · <?= e($row['settle_status']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="settle_status">复核后状态</label>
                    <select id="settle_status" name="settle_status" required>
                        <?php foreach ($statusOptions as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-amber">保存复核</button>
                <span class="muted" style="align-self:center;">复核人自动记录为当前登录账号</span>
            </div>
        </form>
    </div>
</div>
<?php else: ?>
<div class="note">当前角色为「<?= e(current_user()['role']) ?>」，结算复核与数据导出由系统管理员、运维主管办理。</div>
<?php endif; ?>

<div class="pager">
    <span>共 <?= count($rows) ?> 条记录，最多显示 200 条</span>
    <div class="pages"><span class="is-current">1</span></div>
</div>
<?php
render_footer();
