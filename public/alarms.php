<?php
/**
 * 天旭能源监测平台 - 告警管理（列表 + 筛选 + 处理登记）
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$notice = '';
$noticeType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    if (!can('alarm.handle')) {
        forbid('告警处置登记仅限系统管理员与运维主管操作。');
    }

    $alarmId = (int)post_param('alarm_id');
    $newStatus = post_param('handle_status');
    $remark = post_param('remark');

    $allowed = ['未处理', '处理中', '已闭环'];

    if ($alarmId <= 0 || !in_array($newStatus, $allowed, true)) {
        $notice = '请选择需要登记的告警与处理状态。';
        $noticeType = 'danger';
    } else {
        $stmt = $pdo->prepare('SELECT id, alarm_no, handle_status FROM alarms WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $alarmId]);
        $alarm = $stmt->fetch();

        if (!$alarm) {
            $notice = '该告警记录不存在。';
            $noticeType = 'danger';
        } elseif ($remark === '') {
            $notice = '请填写处理说明后再提交。';
            $noticeType = 'danger';
        } else {
            $stmt = $pdo->prepare('UPDATE alarms SET handle_status = :st, detail = :dt WHERE id = :id');
            $stmt->execute([':st' => $newStatus, ':dt' => $remark, ':id' => $alarmId]);
            $notice = '告警 ' . $alarm['alarm_no'] . ' 的处理登记已保存，当前状态：' . $newStatus . '。';
        }
    }
}

$siteCode = query_param('site_code');
$level = query_param('level');
$status = query_param('status');
$dateFrom = query_param('date_from');
$dateTo = query_param('date_to');

$where = [];
$params = [];

if ($siteCode !== '') {
    $where[] = 'site_code = :site';
    $params[':site'] = $siteCode;
}
if ($level !== '') {
    $where[] = 'alarm_level = :lv';
    $params[':lv'] = $level;
}
if ($status !== '') {
    $where[] = 'handle_status = :st';
    $params[':st'] = $status;
}
if ($dateFrom !== '') {
    $where[] = 'occurred_at >= :df';
    $params[':df'] = $dateFrom . ' 00:00:00';
}
if ($dateTo !== '') {
    $where[] = 'occurred_at <= :dt';
    $params[':dt'] = $dateTo . ' 23:59:59';
}

$sql = 'SELECT * FROM alarms';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY occurred_at DESC, id DESC LIMIT 200';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$siteMap = site_names($pdo);
$levelOptions = ['紧急', '重要', '一般'];
$statusOptions = ['未处理', '处理中', '已闭环'];

$urgentCount = 0;
$openCount = 0;
foreach ($rows as $row) {
    if ($row['alarm_level'] === '紧急') {
        $urgentCount++;
    }
    if ($row['handle_status'] !== '已闭环') {
        $openCount++;
    }
}

$token = csrf_token();

render_header('告警管理', 'alarms');
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?= e($noticeType) ?>"><?= e($notice) ?></div>
<?php endif; ?>

<div class="grid grid-3" style="margin-bottom:16px;">
    <div class="stat">
        <p class="stat-label">筛选结果 · 告警条数</p>
        <p class="stat-value"><?= count($rows) ?><span class="unit">条</span></p>
    </div>
    <div class="stat is-down">
        <p class="stat-label">紧急告警</p>
        <p class="stat-value"><?= $urgentCount ?><span class="unit">条</span></p>
    </div>
    <div class="stat">
        <p class="stat-label">未闭环</p>
        <p class="stat-value"><?= $openCount ?><span class="unit">条</span></p>
        <div class="stat-foot">含处理中与未处理</div>
    </div>
</div>

<form class="toolbar" method="get" action="/alarms.php">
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
        <label for="level">告警级别</label>
        <select id="level" name="level">
            <option value="">全部级别</option>
            <?php foreach ($levelOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $level === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="status">处理状态</label>
        <select id="status" name="status">
            <option value="">全部状态</option>
            <?php foreach ($statusOptions as $item): ?>
            <option value="<?= e($item) ?>"<?= $status === $item ? ' selected' : '' ?>><?= e($item) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="field">
        <label for="date_from">起始日期</label>
        <input type="date" id="date_from" name="date_from" value="<?= e($dateFrom) ?>">
    </div>
    <div class="field">
        <label for="date_to">截止日期</label>
        <input type="date" id="date_to" name="date_to" value="<?= e($dateTo) ?>">
    </div>
    <button type="submit" class="btn btn-amber">筛选</button>
    <a class="btn btn-ghost" href="/alarms.php">重置</a>
</form>

<div class="table-wrap" style="margin-bottom:20px;">
    <table class="data">
        <thead>
            <tr>
                <th>告警号</th>
                <th>站点</th>
                <th>设备</th>
                <th>级别</th>
                <th>发生时间</th>
                <th>处理状态</th>
                <th style="text-align:center;">操作</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!$rows): ?>
            <tr>
                <td colspan="7">
                    <div class="empty">
                        <strong>没有符合条件的告警</strong>
                        请调整筛选条件后重试
                    </div>
                </td>
            </tr>
            <?php endif; ?>
            <?php foreach ($rows as $row): ?>
            <tr>
                <td class="mono"><a href="/alarm_detail.php?id=<?= (int)$row['id'] ?>"><?= e($row['alarm_no']) ?></a></td>
                <td><?= e($siteMap[$row['site_code']] ?? $row['site_code']) ?></td>
                <td><?= e($row['device_name']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['alarm_level'])) ?>"><?= e($row['alarm_level']) ?></span></td>
                <td><?= e($row['occurred_at']) ?></td>
                <td><span class="badge <?= e(status_class((string)$row['handle_status'])) ?>"><?= e($row['handle_status']) ?></span></td>
                <td style="text-align:center;"><a href="/alarm_detail.php?id=<?= (int)$row['id'] ?>">查看</a></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div class="card">
    <div class="card-head">
        <h2>处理登记</h2>
        <span class="muted">登记后覆盖该告警的处理状态与说明<?= can('alarm.handle') ? '' : '（当前角色仅可查看）' ?></span>
    </div>
    <div class="card-body">
        <?php if (!can('alarm.handle')): ?>
        <div class="note">当前角色为「<?= e(current_user()['role']) ?>」，告警处置登记由系统管理员、运维主管办理。</div>
        <?php else: ?>
        <form method="post" action="/alarms.php">
            <input type="hidden" name="_csrf" value="<?= e($token) ?>">
            <div class="form-grid">
                <div class="field">
                    <label for="alarm_id">告警记录</label>
                    <select id="alarm_id" name="alarm_id" required>
                        <option value="">请选择告警</option>
                        <?php foreach ($rows as $row): ?>
                        <option value="<?= (int)$row['id'] ?>"><?= e($row['alarm_no']) ?> · <?= e($siteMap[$row['site_code']] ?? $row['site_code']) ?> · <?= e($row['device_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="handle_status">处理状态</label>
                    <select id="handle_status" name="handle_status" required>
                        <?php foreach ($statusOptions as $item): ?>
                        <option value="<?= e($item) ?>"><?= e($item) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field full">
                    <label for="remark">处理说明</label>
                    <textarea id="remark" name="remark" rows="3" placeholder="记录现场检查结论、处理动作与后续安排" required></textarea>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-amber">保存登记</button>
                <span class="muted" style="align-self:center;">登记内容将同步到告警详情页</span>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php
render_footer();
