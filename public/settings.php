<?php
/**
 * 天旭能源监测平台 - 系统设置 / 运维账号
 */

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/layout.php';

require_login();

$roles = [
    ['系统管理员', '负责运维账号与权限维护、场站档案配置、结算复核、抄表补录与告警处置，以及全部监测数据的查看与导出。', ['账号管理', '档案配置', '结算复核', '抄表补录', '告警处置', '数据导出']],
    ['运维主管', '负责场站运行状态跟踪、场站档案维护、告警处置登记与结算数据复核，可导出结算明细。', ['站点管理', '告警处置', '结算复核', '数据导出']],
    ['数据专员', '负责电表抄读数据补录与校核，以及用能报表、采集异常的日常跟踪。', ['抄表补录', '数据校核', '报表查询']],
];

$notice = '';
$noticeType = 'ok';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $action = post_param('action', 'profile');
    $user = current_user();

    if ($action === 'create_user') {
        if (!can('account.manage')) {
            forbid('新增运维账号仅限系统管理员操作。');
        }

        $username = post_param('username');
        $displayName = post_param('display_name');
        $role = post_param('role');
        $initPassword = (string)($_POST['init_password'] ?? '');
        $roleNames = array_column($roles, 0);

        if (!filter_var($username, FILTER_VALIDATE_EMAIL)) {
            $notice = '登录账号需使用公司邮箱地址。';
            $noticeType = 'danger';
        } elseif ($displayName === '') {
            $notice = '姓名不能为空。';
            $noticeType = 'danger';
        } elseif (!in_array($role, $roleNames, true)) {
            $notice = '请选择系统内置角色。';
            $noticeType = 'danger';
        } elseif (mb_strlen($initPassword) < 8) {
            $notice = '初始口令长度不得少于 8 位。';
            $noticeType = 'danger';
        } else {
            $stmt = $pdo->prepare('SELECT id FROM users WHERE username = :u LIMIT 1');
            $stmt->execute([':u' => $username]);
            if ($stmt->fetch()) {
                $notice = '该登录账号已存在，请使用其他邮箱。';
                $noticeType = 'danger';
            } else {
                $stmt = $pdo->prepare('INSERT INTO users (username, password, display_name, role, created_at) VALUES (:u, :p, :n, :r, :c)');
                $stmt->execute([
                    ':u' => $username,
                    ':p' => password_hash($initPassword, PASSWORD_DEFAULT),
                    ':n' => $displayName,
                    ':r' => $role,
                    ':c' => date('Y-m-d H:i:s'),
                ]);
                $notice = '已新增账号 ' . $username . '（' . $role . '），请通知本人首次登录后修改口令。';
            }
        }
    } elseif ($action === 'reset_password') {
        if (!can('account.manage')) {
            forbid('重置他人口令仅限系统管理员操作。');
        }

        $targetId = (int)post_param('user_id');
        $newPassword = (string)($_POST['new_password'] ?? '');

        if (mb_strlen($newPassword) < 8) {
            $notice = '新口令长度不得少于 8 位。';
            $noticeType = 'danger';
        } else {
            $stmt = $pdo->prepare('SELECT username FROM users WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $targetId]);
            $target = $stmt->fetch();
            if (!$target) {
                $notice = '该账号不存在。';
                $noticeType = 'danger';
            } else {
                $stmt = $pdo->prepare('UPDATE users SET password = :p WHERE id = :id');
                $stmt->execute([':p' => password_hash($newPassword, PASSWORD_DEFAULT), ':id' => $targetId]);
                $notice = '已重置 ' . $target['username'] . ' 的登录口令。';
            }
        }
    } else {
        $displayName = post_param('display_name');
        $newPassword = (string)($_POST['new_password'] ?? '');

        if ($displayName === '') {
            $notice = '显示名称不能为空。';
            $noticeType = 'danger';
        } elseif ($newPassword !== '' && mb_strlen($newPassword) < 8) {
            $notice = '新口令长度不得少于 8 位。';
            $noticeType = 'danger';
        } else {
            if ($newPassword !== '') {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare('UPDATE users SET display_name = :n, password = :p WHERE id = :id');
                $stmt->execute([':n' => $displayName, ':p' => $hash, ':id' => $user['id']]);
                $notice = '显示名称与登录口令已更新。';
            } else {
                $stmt = $pdo->prepare('UPDATE users SET display_name = :n WHERE id = :id');
                $stmt->execute([':n' => $displayName, ':id' => $user['id']]);
                $notice = '显示名称已更新。';
            }
            $_SESSION['display_name'] = $displayName;
        }
    }
}

$stmt = $pdo->prepare('SELECT id, username, display_name, role, created_at FROM users ORDER BY id ASC');
$stmt->execute();
$users = $stmt->fetchAll();
$user = current_user();

$stats = [
    ['sites', '接入场站'],
    ['meters', '抄表记录'],
    ['energy_reports', '用能报表'],
    ['bills', '结算账单'],
    ['alarms', '告警记录'],
    ['devices', '设备档案'],
];

$tableCounts = [];
foreach ($stats as $item) {
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM ' . $item[0]);
    $stmt->execute();
    $tableCounts[$item[0]] = (int)$stmt->fetchColumn();
}

$canManageAccount = can('account.manage');
$token = csrf_token();

render_header('系统设置', 'settings');
?>
<?php if ($notice !== ''): ?>
<div class="alert alert-<?= e($noticeType) ?>"><?= e($notice) ?></div>
<?php endif; ?>

<div class="section-title">
    <h2>运维账号</h2>
    <span>平台使用人员与角色分工</span>
</div>

<div class="two-col" style="margin-bottom:24px;">
    <div class="card">
        <div class="card-head">
            <h2>账号列表</h2>
            <span class="muted">共 <?= count($users) ?> 个账号</span>
        </div>
        <div class="card-body tight">
            <table class="data">
                <thead>
                    <tr>
                        <th>登录账号</th>
                        <th>姓名</th>
                        <th>角色</th>
                        <th>创建时间</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($users as $item): ?>
                    <tr>
                        <td class="mono"><?= e($item['username']) ?></td>
                        <td><?= e($item['display_name']) ?></td>
                        <td><span class="badge info"><?= e($item['role']) ?></span></td>
                        <td><?= e($item['created_at']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <h2>个人资料维护</h2>
            <span class="muted"><?= e($user['username']) ?></span>
        </div>
        <div class="card-body">
            <form method="post" action="/settings.php">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="profile">

                <div class="field">
                    <label for="display_name">显示名称</label>
                    <input type="text" id="display_name" name="display_name" value="<?= e($user['display_name']) ?>" required>
                </div>

                <div class="field">
                    <label for="new_password">新登录口令（留空表示不修改）</label>
                    <input type="password" id="new_password" name="new_password" placeholder="不少于 8 位">
                </div>

                <button type="submit" class="btn btn-amber btn-block">保存资料</button>
            </form>

            <div class="note" style="margin-top:16px;">
                口令修改后请使用新口令重新登录；其他账号的口令重置由系统管理员在下方办理。
            </div>
        </div>
    </div>
</div>

<?php if ($canManageAccount): ?>
<div class="card" style="margin-bottom:24px;">
    <div class="card-head">
        <h2>账号开通与口令重置</h2>
        <span class="muted">仅系统管理员可操作</span>
    </div>
    <div class="card-body">
        <div class="grid grid-2">
            <form method="post" action="/settings.php">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="create_user">

                <div class="field">
                    <label for="new_username">登录账号（公司邮箱）</label>
                    <input type="email" id="new_username" name="username" placeholder="如 wang.lei@tianxu-energy.cn" required>
                </div>
                <div class="field">
                    <label for="new_display_name">姓名</label>
                    <input type="text" id="new_display_name" name="display_name" placeholder="如 王磊" required>
                </div>
                <div class="field">
                    <label for="new_role">岗位角色</label>
                    <select id="new_role" name="role" required>
                        <?php foreach ($roles as $role): ?>
                        <option value="<?= e($role[0]) ?>"><?= e($role[0]) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="init_password">初始口令（不少于 8 位）</label>
                    <input type="password" id="init_password" name="init_password" required>
                </div>

                <button type="submit" class="btn btn-amber">新增账号</button>
            </form>

            <form method="post" action="/settings.php">
                <input type="hidden" name="_csrf" value="<?= e($token) ?>">
                <input type="hidden" name="action" value="reset_password">

                <div class="field">
                    <label for="reset_user_id">待重置账号</label>
                    <select id="reset_user_id" name="user_id" required>
                        <?php foreach ($users as $item): ?>
                        <option value="<?= (int)$item['id'] ?>"><?= e($item['username']) ?> · <?= e($item['display_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="reset_password">新登录口令（不少于 8 位）</label>
                    <input type="password" id="reset_password" name="new_password" required>
                </div>

                <div class="note" style="margin:14px 0 16px;">
                    重置后原口令立即失效，须由本人口头或内线告知，不得在工单中明文流转。
                </div>

                <button type="submit" class="btn btn-amber">重置口令</button>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<div class="section-title">
    <h2>角色说明</h2>
    <span>系统内置三类运维角色，操作权限按岗位分配</span>
</div>

<div class="role-list" style="margin-bottom:24px;">
    <?php foreach ($roles as $role): ?>
    <div class="role-item">
        <h3><?= e($role[0]) ?></h3>
        <p><?= e($role[1]) ?></p>
        <div>
            <?php foreach ($role[2] as $perm): ?>
            <span class="perm"><?= e($perm) ?></span>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="section-title">
    <h2>数据规模与运行参数</h2>
    <span>当前库表记录与运行环境</span>
</div>

<div class="meter-strip" style="margin-bottom:18px;">
    <?php foreach ($stats as $item): ?>
    <div>
        <span><?= e($item[1]) ?></span>
        <strong><?= (int)($tableCounts[$item[0]] ?? 0) ?></strong>
    </div>
    <?php endforeach; ?>
</div>

<div class="detail-grid">
    <div class="row">
        <div class="k">系统名称</div>
        <div class="v"><?= e(APP_NAME) ?></div>
    </div>
    <div class="row">
        <div class="k">所属单位</div>
        <div class="v"><?= e(APP_COMPANY) ?></div>
    </div>
    <div class="row">
        <div class="k">监测数据库</div>
        <div class="v mono">data/txnrg.db</div>
    </div>
    <div class="row">
        <div class="k">登录时间</div>
        <div class="v"><?= e($_SESSION['login_at'] ?? '—') ?></div>
    </div>
    <div class="row">
        <div class="k">当前角色</div>
        <div class="v"><?= e($user['role']) ?></div>
    </div>
    <div class="row">
        <div class="k">当前时间</div>
        <div class="v"><?= e(date('Y-m-d H:i:s')) ?></div>
    </div>
</div>
<?php
render_footer();
