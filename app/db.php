<?php
/**
 * 天旭能源监测平台 - 数据库连接与初始化
 *
 * 首次访问时自动创建 SQLite 数据库、业务表及初始数据。
 */

declare(strict_types=1);

/**
 * 获取全局 PDO 连接（单例）。
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $needInit = true;

    if (is_file(DB_PATH) && filesize(DB_PATH) > 0) {
        $probe = new PDO('sqlite:' . DB_PATH);
        $probe->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        try {
            $exists = $probe->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name = 'users'")->fetchColumn();
            $needInit = ($exists === false);
        } catch (Throwable $ex) {
            $needInit = true;
        }
        $probe = null;
    }

    $pdo = new PDO('sqlite:' . DB_PATH);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON');

    if ($needInit) {
        db_create_schema($pdo);
        db_seed_data($pdo);
    } else {
        db_ensure_columns($pdo);
    }

    return $pdo;
}

/**
 * 兼容早期库文件：补齐后续版本新增的字段。
 */
function db_ensure_columns(PDO $pdo): void
{
    $columns = [
        'bills' => [
            'reviewed_by' => "TEXT NOT NULL DEFAULT ''",
            'reviewed_at' => "TEXT NOT NULL DEFAULT ''",
        ],
        'devices' => [
            'next_inspect_date' => "TEXT NOT NULL DEFAULT ''",
        ],
    ];

    foreach ($columns as $table => $defs) {
        try {
            $existing = $pdo->query('PRAGMA table_info(' . $table . ')')->fetchAll();
        } catch (Throwable $ex) {
            continue;
        }
        $names = array_column($existing, 'name');
        if (!$names) {
            continue;
        }
        foreach ($defs as $column => $definition) {
            if (!in_array($column, $names, true)) {
                $pdo->exec('ALTER TABLE ' . $table . ' ADD COLUMN ' . $column . ' ' . $definition);
            }
        }
    }
}

/**
 * 建表。
 */
function db_create_schema(PDO $pdo): void
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT NOT NULL UNIQUE,
            password TEXT NOT NULL,
            display_name TEXT NOT NULL,
            role TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS sites (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            site_code TEXT NOT NULL UNIQUE,
            site_name TEXT NOT NULL,
            region TEXT NOT NULL,
            capacity_mw REAL NOT NULL DEFAULT 0,
            grid_date TEXT NOT NULL,
            run_status TEXT NOT NULL,
            manager TEXT NOT NULL,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS meters (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            meter_no TEXT NOT NULL UNIQUE,
            site_code TEXT NOT NULL,
            reading REAL NOT NULL DEFAULT 0,
            period_type TEXT NOT NULL,
            collected_at TEXT NOT NULL,
            status TEXT NOT NULL,
            reader TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS energy_reports (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            report_no TEXT NOT NULL UNIQUE,
            site_code TEXT NOT NULL,
            period TEXT NOT NULL,
            generation REAL NOT NULL DEFAULT 0,
            feed_in REAL NOT NULL DEFAULT 0,
            self_use REAL NOT NULL DEFAULT 0,
            created_at TEXT NOT NULL
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS bills (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            bill_no TEXT NOT NULL UNIQUE,
            site_code TEXT NOT NULL,
            period TEXT NOT NULL,
            amount REAL NOT NULL DEFAULT 0,
            settle_status TEXT NOT NULL,
            due_date TEXT NOT NULL,
            created_at TEXT NOT NULL,
            reviewed_by TEXT NOT NULL DEFAULT '',
            reviewed_at TEXT NOT NULL DEFAULT ''
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS alarms (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            alarm_no TEXT NOT NULL UNIQUE,
            site_code TEXT NOT NULL,
            device_name TEXT NOT NULL,
            alarm_level TEXT NOT NULL,
            occurred_at TEXT NOT NULL,
            handle_status TEXT NOT NULL,
            detail TEXT NOT NULL DEFAULT ''
        )"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS devices (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            device_no TEXT NOT NULL UNIQUE,
            device_name TEXT NOT NULL,
            model TEXT NOT NULL,
            location TEXT NOT NULL,
            commission_date TEXT NOT NULL,
            inspect_cycle TEXT NOT NULL,
            next_inspect_date TEXT NOT NULL DEFAULT '',
            site_code TEXT NOT NULL
        )"
    );
}

/**
 * 写入初始业务数据。
 */
function db_seed_data(PDO $pdo): void
{
    $pdo->beginTransaction();

    try {
        // 运维账号
        $users = [
            ['admin@tianxu-energy.cn', 'Txnrg@2026', '陈立群', '系统管理员', '2025-11-03 09:10:00'],
            ['zhao.haifeng@tianxu-energy.cn', 'Txnrg@2026', '赵海峰', '运维主管', '2025-11-19 14:26:00'],
            ['liu.yiran@tianxu-energy.cn', 'Txnrg@2026', '刘依然', '数据专员', '2025-12-08 10:42:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO users (username, password, display_name, role, created_at) VALUES (?, ?, ?, ?, ?)'
        );
        foreach ($users as $row) {
            $stmt->execute([
                $row[0],
                password_hash($row[1], PASSWORD_DEFAULT),
                $row[2],
                $row[3],
                $row[4],
            ]);
        }

        // 站点
        $sites = [
            ['TX-SITE-001', '张北风电场', '张家口市张北县', 120.00, '2025-11-18', '运行中', '赵海峰', '2025-11-18 09:00:00'],
            ['TX-SITE-002', '沽源光伏电站', '张家口市沽源县', 80.00, '2025-12-06', '运行中', '赵海峰', '2025-12-06 09:00:00'],
            ['TX-SITE-003', '尚义光伏电站', '张家口市尚义县', 65.50, '2026-01-15', '运行中', '刘依然', '2026-01-15 09:00:00'],
            ['TX-SITE-004', '康保风电场', '张家口市康保县', 150.00, '2026-02-24', '运行中', '赵海峰', '2026-02-24 09:00:00'],
            ['TX-SITE-005', '崇礼分布式光伏', '张家口市崇礼区', 12.60, '2026-03-12', '运行中', '刘依然', '2026-03-12 09:00:00'],
            ['TX-SITE-006', '怀来农光互补电站', '张家口市怀来县', 45.00, '2026-04-20', '限功率', '赵海峰', '2026-04-20 09:00:00'],
            ['TX-SITE-007', '阳原光伏电站', '张家口市阳原县', 58.00, '2026-05-28', '检修中', '刘依然', '2026-05-28 09:00:00'],
            ['TX-SITE-008', '蔚县风电场', '张家口市蔚县', 96.00, '2026-06-17', '运行中', '赵海峰', '2026-06-17 09:00:00'],
            ['TX-SITE-009', '赤城调峰配套电站', '张家口市赤城县', 30.00, '2026-07-09', '待并网', '刘依然', '2026-07-09 09:00:00'],
            ['TX-SITE-010', '万全储能电站', '张家口市万全区', 20.00, '2026-08-21', '运行中', '赵海峰', '2026-08-21 09:00:00'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO sites (site_code, site_name, region, capacity_mw, grid_date, run_status, manager, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($sites as $row) {
            $stmt->execute($row);
        }

        // 电表抄读
        $meters = [
            ['DB-2025-0318', 'TX-SITE-001', 8423650.40, '峰段', '2025-11-20 08:15:00', '已抄读', '刘依然'],
            ['DB-2025-0319', 'TX-SITE-001', 6214870.75, '谷段', '2025-11-20 08:18:00', '已抄读', '刘依然'],
            ['DB-2025-0326', 'TX-SITE-002', 3982150.20, '平段', '2025-12-08 09:02:00', '已抄读', '刘依然'],
            ['DB-2026-0107', 'TX-SITE-003', 2148760.55, '峰段', '2026-01-17 08:40:00', '已抄读', '刘依然'],
            ['DB-2026-0115', 'TX-SITE-004', 9673420.80, '平段', '2026-02-26 09:05:00', '已抄读', '刘依然'],
            ['DB-2026-0122', 'TX-SITE-005', 486320.30, '谷段', '2026-03-14 10:12:00', '已抄读', '刘依然'],
            ['DB-2026-0203', 'TX-SITE-006', 1652870.60, '峰段', '2026-04-22 08:33:00', '已抄读', '刘依然'],
            ['DB-2026-0211', 'TX-SITE-007', 2043680.15, '平段', '2026-05-30 09:20:00', '异常', '刘依然'],
            ['DB-2026-0219', 'TX-SITE-008', 5738420.90, '谷段', '2026-06-19 08:55:00', '已抄读', '刘依然'],
            ['DB-2026-0305', 'TX-SITE-009', 0.00, '平段', '2026-07-11 10:00:00', '待抄读', '刘依然'],
            ['DB-2026-0312', 'TX-SITE-010', 128460.45, '峰段', '2026-08-23 08:47:00', '已抄读', '刘依然'],
            ['DB-2026-0318', 'TX-SITE-001', 9086210.25, '平段', '2026-09-05 09:08:00', '已抄读', '刘依然'],
            ['DB-2026-0321', 'TX-SITE-001', 10214380.60, '平段', '2026-10-08 09:12:00', '已抄读', '刘依然'],
            ['DB-2026-0322', 'TX-SITE-004', 11842650.35, '峰段', '2026-10-08 09:26:00', '已抄读', '刘依然'],
            ['DB-2026-0325', 'TX-SITE-002', 5128470.15, '平段', '2026-11-06 08:58:00', '已抄读', '刘依然'],
            ['DB-2026-0326', 'TX-SITE-010', 268940.70, '谷段', '2026-11-06 09:14:00', '已抄读', '刘依然'],
            ['DB-2026-0327', 'TX-SITE-001', 11086240.90, '平段', '2026-12-04 09:05:00', '已抄读', '刘依然'],
            ['DB-2026-0328', 'TX-SITE-008', 6892350.25, '峰段', '2026-12-04 09:31:00', '已抄读', '刘依然'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO meters (meter_no, site_code, reading, period_type, collected_at, status, reader)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($meters as $row) {
            $stmt->execute($row);
        }

        // 用能报表与结算账单：按并网月份逐月生成，发电量按月度等效满发小时折算
        [$reports, $bills] = db_build_settlement_rows();

        $stmt = $pdo->prepare(
            'INSERT INTO energy_reports (report_no, site_code, period, generation, feed_in, self_use, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($reports as $row) {
            $stmt->execute($row);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO bills (bill_no, site_code, period, amount, settle_status, due_date, created_at, reviewed_by, reviewed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($bills as $row) {
            $stmt->execute($row);
        }

        // 告警
        $alarms = [
            ['GJ-2025-1108', 'TX-SITE-001', '1# 箱式变压器', '重要', '2025-11-26 03:12:00', '已闭环', '箱变油温 86℃ 超过告警阈值，已降载运行并安排滤油。'],
            ['GJ-2025-1215', 'TX-SITE-002', '3# 组串式逆变器', '一般', '2025-12-14 13:45:00', '已闭环', '直流侧绝缘阻抗偏低，雨后复测恢复正常。'],
            ['GJ-2026-0106', 'TX-SITE-003', '汇流箱 HJ-07', '一般', '2026-01-22 10:08:00', '已闭环', '支路电流偏差 18%，更换熔断器后恢复。'],
            ['GJ-2026-0211', 'TX-SITE-004', '2# 风机齿轮箱', '紧急', '2026-02-18 02:36:00', '已闭环', '齿轮箱轴承温度突升至 95℃，已停机检修并更换轴承。'],
            ['GJ-2026-0308', 'TX-SITE-005', '并网点关口表', '重要', '2026-03-21 16:20:00', '已闭环', '关口表通信中断 42 分钟，更换采集终端后恢复上送。'],
            ['GJ-2026-0417', 'TX-SITE-006', '4# 逆变器', '一般', '2026-04-27 11:54:00', '已闭环', '散热风扇转速异常，已清洁风道。'],
            ['GJ-2026-0508', 'TX-SITE-007', '10kV 出线柜', '紧急', '2026-05-19 07:28:00', '处理中', '出线柜局放值超标，已申请停电检修，检修期间按 45% 出力运行。'],
            ['GJ-2026-0612', 'TX-SITE-008', '5# 风机偏航系统', '重要', '2026-06-24 21:10:00', '已闭环', '偏航计数器故障，复位后运行正常。'],
            ['GJ-2026-0706', 'TX-SITE-001', 'SVG 无功补偿装置', '一般', '2026-07-16 14:32:00', '已闭环', '功率因数低于 0.95，调整控制参数后恢复。'],
            ['GJ-2026-0803', 'TX-SITE-009', '升压站主变', '重要', '2026-08-12 09:15:00', '处理中', '主变油色谱乙炔含量微增，待复测确认后再排并网试验。'],
            ['GJ-2026-0901', 'TX-SITE-010', '储能 PCS-02', '紧急', '2026-09-08 18:42:00', '已闭环', 'PCS 直流侧过压保护动作，厂家更换功率模块后恢复充放。'],
            ['GJ-2026-0906', 'TX-SITE-004', '1# 风机变桨系统', '一般', '2026-09-15 05:26:00', '已闭环', '变桨电池组内阻偏高，已整组更换。'],
            ['GJ-2026-1003', 'TX-SITE-006', '5# 逆变器', '一般', '2026-10-14 16:35:00', '已闭环', '组串电流不均衡，排查为 3 号支路 MC4 接头接触不良，已更换。'],
            ['GJ-2026-1105', 'TX-SITE-001', '2# 箱式变压器', '重要', '2026-11-21 04:12:00', '处理中', '箱变低压侧套管温度 78℃，已限负荷运行，等待停电更换套管。'],
            ['GJ-2026-1201', 'TX-SITE-010', '储能电池舱 BMS', '一般', '2026-12-03 09:48:00', '未处理', '2# 电池舱单体电压离散度 68mV 超过阈值，已通知厂家远程诊断。'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO alarms (alarm_no, site_code, device_name, alarm_level, occurred_at, handle_status, detail)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($alarms as $row) {
            $stmt->execute($row);
        }

        // 设备台账
        $devices = [
            ['SB-TX-0101', '1# 箱式变压器', 'S11-M-1600/35', '张北风电场 1# 风机平台', '2025-11-18', '季度', '2026-12-18', 'TX-SITE-001'],
            ['SB-TX-0102', '3# 组串式逆变器', 'SG250HX', '沽源光伏电站 3# 方阵', '2025-12-06', '月度', '2026-12-20', 'TX-SITE-002'],
            ['SB-TX-0103', '汇流箱 HJ-07', 'PVS-16M', '尚义光伏电站 7# 方阵', '2026-01-15', '月度', '2026-12-25', 'TX-SITE-003'],
            ['SB-TX-0104', '2# 风机齿轮箱', 'GPV-3200', '康保风电场 2# 机位', '2026-02-24', '季度', '2027-01-05', 'TX-SITE-004'],
            ['SB-TX-0105', '并网点关口表', 'DTSD341-MC3', '崇礼分布式光伏并网柜', '2026-03-12', '半年', '2027-03-12', 'TX-SITE-005'],
            ['SB-TX-0106', '4# 逆变器', 'SG110CX', '怀来农光互补电站 4# 方阵', '2026-04-20', '月度', '2026-12-22', 'TX-SITE-006'],
            ['SB-TX-0107', '10kV 出线柜', 'KYN28A-12', '阳原光伏电站升压站', '2026-05-28', '季度', '2027-01-10', 'TX-SITE-007'],
            ['SB-TX-0108', '5# 风机偏航系统', 'FD77-1500', '蔚县风电场 5# 机位', '2026-06-17', '季度', '2027-01-15', 'TX-SITE-008'],
            ['SB-TX-0109', '升压站主变', 'SZ11-50000/110', '赤城调峰配套电站升压站', '2026-07-09', '半年', '2027-01-09', 'TX-SITE-009'],
            ['SB-TX-0110', '储能 PCS-02', 'PCS-1725K', '万全储能电站 2# 电池舱', '2026-08-21', '月度', '2026-12-28', 'TX-SITE-010'],
            ['SB-TX-0111', 'SVG 无功补偿装置', 'SVG-10/6', '张北风电场升压站', '2025-11-18', '半年', '2027-05-18', 'TX-SITE-001'],
            ['SB-TX-0112', '1# 风机变桨系统', 'SSB-3.2MW', '康保风电场 1# 机位', '2026-02-24', '季度', '2027-02-24', 'TX-SITE-004'],
        ];
        $stmt = $pdo->prepare(
            'INSERT INTO devices (device_no, device_name, model, location, commission_date, inspect_cycle, next_inspect_date, site_code)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($devices as $row) {
            $stmt->execute($row);
        }

        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
}

/**
 * 按场站并网月份逐月生成用能报表与结算账单。
 *
 * 发电量按张家口地区分月等效满发小时折算（风电冬季高、夏季低，光伏夏秋高，
 * 储能按日充放次数折算），结算金额按各场站购售电合同电价并计入补贴清算与
 * 考核扣减，因此金额与上网电量并非固定比例。
 *
 * @return array{0: array<int, array<int, mixed>>, 1: array<int, array<int, mixed>>}
 */
function db_build_settlement_rows(): array
{
    // 统计周期：2025-11 至 2026-11（当期报表在次月初出表）
    $periods = [];
    $cursor = strtotime('2025-11-01');
    $last = strtotime('2026-11-01');
    while ($cursor <= $last) {
        $periods[] = date('Y-m', $cursor);
        $cursor = strtotime('+1 month', $cursor);
    }

    // 月度等效满发小时（h）
    $hours = [
        'wind' => [
            '2025-11' => 196, '2025-12' => 208, '2026-01' => 189, '2026-02' => 172,
            '2026-03' => 238, '2026-04' => 247, '2026-05' => 201, '2026-06' => 158,
            '2026-07' => 132, '2026-08' => 128, '2026-09' => 166, '2026-10' => 193,
            '2026-11' => 204,
        ],
        'pv' => [
            '2025-11' => 100, '2025-12' => 82, '2026-01' => 92, '2026-02' => 108,
            '2026-03' => 138, '2026-04' => 158, '2026-05' => 176, '2026-06' => 163,
            '2026-07' => 149, '2026-08' => 142, '2026-09' => 130, '2026-10' => 116,
            '2026-11' => 100,
        ],
        'storage' => [
            '2025-11' => 62, '2025-12' => 74, '2026-01' => 78, '2026-02' => 59,
            '2026-03' => 63, '2026-04' => 58, '2026-05' => 61, '2026-06' => 70,
            '2026-07' => 82, '2026-08' => 85, '2026-09' => 67, '2026-10' => 59,
            '2026-11' => 66,
        ],
    ];

    // 场站口径：类型 / 起始统计周期 / 合同电价(元/kWh) / 自用电比例
    // 起始周期取并网次月（并网当月不足整月，按公司口径不出整月报表）
    // price_adj 为分月电价调整（补贴清算、考核扣减、现货偏差），derate 为分月出力系数
    $defs = [
        ['code' => 'TX-SITE-001', 'type' => 'wind', 'capacity' => 120.00, 'start' => '2025-12',
            'price' => 0.4350, 'self' => 0.017, 'price_adj' => ['2026-06' => 0.0300], 'derate' => []],
        ['code' => 'TX-SITE-002', 'type' => 'pv', 'capacity' => 80.00, 'start' => '2026-01',
            'price' => 0.3920, 'self' => 0.024, 'price_adj' => ['2026-07' => -0.0400], 'derate' => []],
        ['code' => 'TX-SITE-003', 'type' => 'pv', 'capacity' => 65.50, 'start' => '2026-02',
            'price' => 0.4510, 'self' => 0.024, 'price_adj' => ['2026-09' => 0.0250], 'derate' => []],
        ['code' => 'TX-SITE-004', 'type' => 'wind', 'capacity' => 150.00, 'start' => '2026-03',
            'price' => 0.3860, 'self' => 0.017, 'price_adj' => ['2026-05' => -0.0300], 'derate' => []],
        ['code' => 'TX-SITE-005', 'type' => 'pv', 'capacity' => 12.60, 'start' => '2026-04',
            'price' => 0.5180, 'self' => 0.031, 'price_adj' => [], 'derate' => []],
        ['code' => 'TX-SITE-006', 'type' => 'pv', 'capacity' => 45.00, 'start' => '2026-05',
            'price' => 0.4050, 'self' => 0.024, 'price_adj' => ['2026-08' => -0.0550],
            'derate' => ['2026-05' => 0.86, '2026-06' => 0.84, '2026-07' => 0.82, '2026-08' => 0.76,
                '2026-09' => 0.83, '2026-10' => 0.85, '2026-11' => 0.86]],
        ['code' => 'TX-SITE-007', 'type' => 'pv', 'capacity' => 58.00, 'start' => '2026-06',
            'price' => 0.4430, 'self' => 0.024, 'price_adj' => [],
            'derate' => ['2026-06' => 0.72, '2026-07' => 0.68, '2026-08' => 0.62, '2026-09' => 0.45,
                '2026-10' => 0.78, '2026-11' => 0.88]],
        ['code' => 'TX-SITE-008', 'type' => 'wind', 'capacity' => 96.00, 'start' => '2026-07',
            'price' => 0.3980, 'self' => 0.017, 'price_adj' => ['2026-11' => 0.0180], 'derate' => []],
        ['code' => 'TX-SITE-010', 'type' => 'storage', 'capacity' => 20.00, 'start' => '2026-09',
            'price' => 0.6250, 'self' => 0.086, 'price_adj' => ['2026-10' => -0.0600], 'derate' => []],
    ];

    $reports = [];
    $bills = [];

    foreach ($periods as $pi => $period) {
        $reportSeq = 1;
        $billSeq = 1;
        $monthEnd = strtotime(date('Y-m-t', strtotime($period . '-01')));

        foreach ($defs as $si => $def) {
            if ($period < $def['start']) {
                continue;
            }

            $util = (float)($hours[$def['type']][$period] ?? 0);
            $factor = 1.0;
            if (isset($def['derate'][$period])) {
                $factor *= (float)$def['derate'][$period];
            }
            // 表计与折算偏差：±2%，避免各期数值完全由装机容量线性推出
            $jitter = 1 + ((($si * 7 + $pi * 5) % 9) - 4) * 0.005;

            $generation = round($def['capacity'] * $util * $factor * $jitter, 2);
            $selfUse = round($generation * (float)$def['self'], 2);
            $loss = round($generation * 0.0035, 2);
            $feedIn = round($generation - $selfUse - $loss, 2);

            $price = (float)$def['price'] + (float)($def['price_adj'][$period] ?? 0);
            // 结算金额：上网电量电费按功率预测准确率考核扣减，再计入辅助服务分摊/容量补偿
            $energyFee = $feedIn * 1000 * $price;
            $assessRate = 0.004 + ((($si * 37 + $pi * 17) % 23) / 1000);
            if ($def['type'] === 'storage') {
                // 独立储能另计容量租赁与调频补偿
                $adjust = 18000 + ($si * 457 + $pi * 199) % 6000;
            } else {
                // 辅助服务分摊与偏差返还，按月浮动
                $adjust = (($si * 613 + $pi * 229) % 4800) - 2400;
            }
            $amount = round($energyFee * (1 - $assessRate) + $adjust, 2);

            // 报表：整月统计周期在次月 3~5 日出表
            $reportTs = $monthEnd
                + (3 + (($si + $pi) % 3)) * 86400
                + (9 + (($si + $pi) % 3)) * 3600
                + (5 + (($si * 13 + $pi * 7) % 50)) * 60;
            $reportNo = 'NYB-' . substr($period, 0, 4) . '-' . substr($period, 5, 2) . str_pad((string)$reportSeq, 2, '0', STR_PAD_LEFT);
            $reportSeq++;

            $reports[] = [
                $reportNo,
                $def['code'],
                $period,
                $generation,
                $feedIn,
                $selfUse,
                date('Y-m-d H:i:00', $reportTs),
            ];

            // 账单：报表出表后 1~2 个工作日开账，结算截止次月 15 日
            $billTs = $reportTs + (1 + (($si + $pi) % 2)) * 86400 + (1 + ($si % 3)) * 3600;
            if ($period <= '2026-09') {
                $status = '已结算';
            } elseif ($period === '2026-10') {
                $status = ($billSeq % 2 === 0) ? '已开票' : '结算中';
            } else {
                $status = '待结算';
            }
            $reviewedBy = $status === '已结算' ? '赵海峰' : '';
            $reviewedAt = $status === '已结算' ? date('Y-m-d H:i:00', $billTs + 2 * 86400) : '';

            $billNo = 'ZD-' . substr($period, 0, 4) . '-' . substr($period, 5, 2) . str_pad((string)$billSeq, 2, '0', STR_PAD_LEFT);
            $billSeq++;

            $bills[] = [
                $billNo,
                $def['code'],
                $period,
                $amount,
                $status,
                date('Y-m-15', strtotime('+1 month', strtotime($period . '-01'))),
                date('Y-m-d H:i:00', $billTs),
                $reviewedBy,
                $reviewedAt,
            ];
        }
    }

    return [$reports, $bills];
}
