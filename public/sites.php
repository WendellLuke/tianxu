<?php
/**
 * 天旭能源监测平台 - 站点管理（列表 + 筛选）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = '';
$noticeType = 'ok';
$statusOptions = ['运行中', '限功率', '检修中', '待并网'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if (!can('site.edit')) {
        forbid('场站档案配置仅限系统管理员与运维主管操作。');
    }

    $action = post_param('action');
    $siteId = (int)post_param('id');

    if ($action === 'create') {
        $siteCode = post_param('site_code');
        $siteName = post_param('site_name');
        $region = post_param('region');
        $capacity = (float)post_param('capacity_mw');
        $gridDate = post_param('grid_date');
        $runStatus = post_param('run_status');
        $manager = post_param('manager');

        if (!preg_match('/^TX-SITE-\d{3}$/', $siteCode)) {
            $notice = '场站编号须为 TX-SITE- 加三位数字。';
            $noticeType = 'danger';
        } elseif ($siteName === '' || $region === '' || $manager === '') {
            $notice = '场站名称、所在区域与场站负责人不能为空。';
            $noticeType = 'danger';
        } elseif ($capacity <= 0) {
            $notice = '装机容量须大于 0 MW。';
            $noticeType = 'danger';
        } elseif (!in_array($runStatus, $statusOptions, true)) {
            $notice = '请选择场站运行状态。';
            $noticeType = 'danger';
        } else {
            $stmt = $pdo->prepare('SELECT id FROM sites WHERE site_code = :c LIMIT 1');
            $stmt->execute([':c' => $siteCode]);
            if ($stmt->fetch()) {
                $notice = '该场站编号已存在，请核对后重新录入。';
                $noticeType = 'danger';
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO sites (site_code, site_name, region, capacity_mw, grid_date, run_status, manager, created_at)
                     VALUES (:c, :n, :r, :cap, :g, :s, :m, :t)'
                );
                $stmt->execute([
                    ':c' => $siteCode,
                    ':n' => $siteName,
                    ':r' => $region,
                    ':cap' => $capacity,
                    ':g' => $gridDate !== '' ? $gridDate : date('Y-m-d'),
                    ':s' => $runStatus,
                    ':m' => $manager,
                    ':t' => date('Y-m-d H:i:s'),
                ]);
                $notice = '已新增场站 ' . $siteCode . ' · ' . $siteName . '。';
            }
        }
    } elseif ($action === 'update') {
        $runStatus = post_param('run_status');
        $manager = post_param('manager');
        $capacity = (float)post_param('capacity_mw');

        if ($siteId <= 0 || !in_array($runStatus, $statusOptions, true) || $manager === '') {
            $notice = '请选择场站、运行状态并填写负责人。';
            $noticeType = 'danger';
        } elseif ($capacity <= 0) {
            $notice = '装机容量须大于 0 MW。';
            $noticeType = 'danger';
        } else {
            $stmt = $pdo->prepare('SELECT site_code, site_name FROM sites WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $siteId]);
            $target = $stmt->fetch();
            if (!$target) {
                $notice = '该场站不存在。';
                $noticeType = 'danger';
            } else {
                $stmt = $pdo->prepare('UPDATE sites SET run_status = :s, manager = :m, capacity_mw = :cap WHERE id = :id');
                $stmt->execute([':s' => $runStatus, ':m' => $manager, ':cap' => $capacity, ':id' => $siteId]);
                $notice = '场站 ' . $target['site_code'] . ' 的档案已更新，当前状态：' . $runStatus . '。';
            }
        }
    }
}

$keyword = query_param('keyword');
$region = query_param('region');
$status = query_param('status');

$where = [];
$params = [];

if ($keyword !== '') {
    $where[] = '(site_code LIKE :kw OR site_name LIKE :kw)';
    $params[':kw'] = '%' . $keyword . '%';
}
if ($region !== '') {
    $where[] = 'region LIKE :region';
    $params[':region'] = '%' . $region . '%';
}
if ($status !== '') {
    $where[] = 'run_status = :status';
    $params[':status'] = $status;
}

$sql = 'SELECT * FROM sites';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY site_code ASC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$sumCapacity = 0.0;
foreach ($rows as $row) {
    $sumCapacity += (float)$row['capacity_mw'];
}

$stmt = $pdo->prepare('SELECT DISTINCT region FROM sites ORDER BY region');
$stmt->execute();
$regionOptions = $stmt->fetchAll(PDO::FETCH_COLUMN);

$canEdit = can('site.edit');
$token = csrf_token();

render_header('站点管理', 'sites');
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?= e($noticeType) ?>"><?= e($notice) ?></div>
<?php endif; ?>
<div class="grid grid-3" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 场站数量</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">座</span></p>
    </div>
    <div class="stat is-accent">
        <p class="stat-label">装机容量合计</p>
        <p class="stat-value"><?= e(num($sumCapacity, 2)) ?><span class="unit">MW</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">平均单站容量</p>
        <p class="stat-value"><?= e(num(count($rows) > 0 ? $sumCapacity / count($rows) : 0, 2)) ?><span class="unit">MW</span></p>
    </div>
</div>

<form class="toolbar" method="get" action="/sites.php">
    <div class="field">
        <label for="keyword">站点编号 / 名称</label>
        <input type="text" id="keyword" name="keyword" value="<?= e($keyword) ?>" placeholder="如 TX-SITE-001 或 张北">
    </div>
    <div class="field">
        <label for="region">所在区域</label>
        <select id="region" name="region">
            <option value="">全部区域</option>
            <?php foreach ($regionOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $region === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">运行状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="spacer"></div>
    <button type="submit" class="btn btn-amber">筛选</button>
    <a class="btn btn-ghost" href="/sites.php">重置</a>
</form>

<div class="table-wrap">
    <table class="data">
        <thead>
            <tr>
                <th>站点编号</th>
                <th>站点名称</th>
                <th>所在区域</th>
                <th style="text-align:right;">装机容量（MW）</th>
                <th>并网日期</th>
                <th>运行状态</th>
                <th>场站负责人</th>
                <th style="text-align:center;">操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="8">
                    <div class="empty">
                        <strong>没有符合条件的场站</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><?= e($row['site_code']) ?></td>
                <td><a href="/site_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['site_name']) ?></a></td>
                <td><?= e($row['region']) ?></td>
                <td class="num"><?= e(num($row['capacity_mw'], 2)) ?></td>
                <td><?= e($row['grid_date']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['run_status'])) ?>"><?= e($row['run_status']) ?></span></td>
                <td><?= e($row['manager']) ?></td>
                <td style="text-align:center;"><a href="/site_detail.php?id=<?= (int)$row['id'] ?>">查看</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="pager" style="margin-bottom:18px;">
    <span>共 <?= count($rows) ?> 条记录，最多显示 200 条</span>
    <div class="pages"><span class="is-current">1</span></div>
</div>

<?php if ($canEdit): ?>
<div class="card">
    <div class="card-head">
        <h2>场站档案维护</h2>
        <span class="muted">新增场站或调整运行状态、装机容量与负责人</span>
    </div>
    <div class="card-body">
        <div class="grid grid-2">
            <form method="post" action="/sites.php">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="create">

                <div class="field">
                    <label for="new_site_code">场站编号</label>
                    <input type="text" id="new_site_code" name="site_code" placeholder="TX-SITE-011" pattern="TX-SITE-\d{3}" required>
                </div>
                <div class="field">
                    <label for="new_site_name">场站名称</label>
                    <input type="text" id="new_site_name" name="site_name" placeholder="如 崇礼二期风电项目" required>
                </div>
                <div class="field">
                    <label for="new_region">所在区域</label>
                    <input type="text" id="new_region" name="region" placeholder="张家口市崇礼区" required>
                </div>
                <div class="field">
                    <label for="new_capacity">装机容量（MW）</label>
                    <input type="number" id="new_capacity" name="capacity_mw" step="0.01" min="0.01" required>
                </div>
                <div class="field">
                    <label for="new_grid_date">并网日期</label>
                    <input type="date" id="new_grid_date" name="grid_date">
                </div>
                <div class="field">
                    <label for="new_run_status">运行状态</label>
                    <select id="new_run_status" name="run_status" required>
                        <?php foreach ($statusOptions as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="new_manager">场站负责人</label>
                    <input type="text" id="new_manager" name="manager" placeholder="如 赵海峰" required>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-amber">新增场站</button>
                </div>
            </form>

            <form method="post" action="/sites.php">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="update">

                <div class="field">
                    <label for="edit_site_id">待维护场站</label>
                    <select id="edit_site_id" name="id" required>
                        <?php foreach ($rows as $row): ?>
                        <option value="<?= (int)$row['id'] ?>"><?= e($row['site_code']) ?> · <?= e($row['site_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="edit_run_status">运行状态</label>
                    <select id="edit_run_status" name="run_status" required>
                        <?php foreach ($statusOptions as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="edit_capacity">装机容量（MW）</label>
                    <input type="number" id="edit_capacity" name="capacity_mw" step="0.01" min="0.01" required>
                </div>
                <div class="field">
                    <label for="edit_manager">场站负责人</label>
                    <input type="text" id="edit_manager" name="manager" required>
                </div>

                <div class="note" style="margin-bottom:16px;">
                    调整运行状态后，运行总览的场站状态分布与容量合计会同步更新。
                </div>

                <div class="form-actions" style="margin-top:0;padding-top:0;border-top:none;">
                    <button type="submit" class="btn btn-amber">保存档案</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php else: ?>
<div class="note">当前角色为「<?= e(current_user()['role']) ?>」，场站档案配置由系统管理员、运维主管办理。</div>
<?php endif; ?>
<?php
render_footer();
