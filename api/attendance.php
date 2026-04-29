<?php
// ============================================================
//  AAMS — Attendance API
//  File: api/attendance.php
//
//  POST ?action=checkin
//  POST ?action=checkout
//  GET  ?action=today
//  GET  ?action=records    &date=&dept_id=&status=&search=&page=
//  GET  ?action=my_history &month=YYYY-MM
//  GET  ?action=summary
//  POST ?action=verify     { attendance_id, verdict, flag_reason }
// ============================================================

require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';
match ($action) {
    'checkin'    => checkin(),
    'checkout'   => checkout(),
    'today'      => today(),
    'records'    => records(),
    'my_history' => myHistory(),
    'summary'    => summary(),
    'verify'     => verify(),
    default      => respond(false, 'Unknown action.', [], 404),
};

// ─── CHECK IN ────────────────────────────────────────────────
function checkin(): void {
    $user = requireAuth();
    $pdo  = getDB();
    $uid  = $user['user_id'];
    $ip   = $_SERVER['REMOTE_ADDR'] ?? '';

    // Already checked in today?
    $row = $pdo->prepare('SELECT attendance_id,check_in,status FROM attendance WHERE user_id=? AND work_date=CURDATE() LIMIT 1');
    $row->execute([$uid]);
    $rec = $row->fetch();

    if ($rec && $rec['check_in']) {
        respond(false,
            'Already checked in today at ' . date('H:i', strtotime($rec['check_in'])) . '.',
            ['check_in' => $rec['check_in'], 'status' => $rec['status']]
        );
    }

    // Determine Present or Late
    $s1 = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key='work_start_time'")->fetchColumn();
    $s2 = $pdo->query("SELECT setting_value FROM system_settings WHERE setting_key='grace_period_mins'")->fetchColumn();
    $threshold = strtotime(date('Y-m-d') . ' ' . ($s1 ?? '08:00:00')) + ((int)($s2 ?? 10) * 60);
    $status    = time() > $threshold ? 'Late' : 'Present';

    $pdo->prepare('
        INSERT INTO attendance (user_id,work_date,check_in,status,ip_address)
        VALUES (?,CURDATE(),NOW(),?,?)
        ON DUPLICATE KEY UPDATE check_in=NOW(), status=VALUES(status), ip_address=VALUES(ip_address)
    ')->execute([$uid, $status, $ip]);

    // Notify managers if late
    if ($status === 'Late') {
        $pdo->prepare("
            INSERT INTO notifications (type,title,message)
            VALUES ('late_arrival',?,?)
        ")->execute([
            "Late Arrival: {$user['full_name']}",
            "{$user['full_name']} ({$user['employee_id']}) checked in late at " . date('H:i') . "."
        ]);
    }

    audit($uid, 'CHECK_IN', 'attendance', 0, "Status: $status");
    respond(true, "Checked in. Status: $status", [
        'status'   => $status,
        'check_in' => date('Y-m-d H:i:s'),
        'time'     => date('H:i'),
    ]);
}

// ─── CHECK OUT ───────────────────────────────────────────────
function checkout(): void {
    $user = requireAuth();
    $pdo  = getDB();
    $uid  = $user['user_id'];

    $row = $pdo->prepare('SELECT attendance_id,check_in,check_out FROM attendance WHERE user_id=? AND work_date=CURDATE() LIMIT 1');
    $row->execute([$uid]);
    $rec = $row->fetch();

    if (!$rec || !$rec['check_in'])
        respond(false, 'You have not checked in today.', [], 422);
    if ($rec['check_out'])
        respond(false, 'Already checked out at ' . date('H:i', strtotime($rec['check_out'])) . '.', [
            'check_out' => $rec['check_out']
        ]);

    $pdo->prepare('UPDATE attendance SET check_out=NOW() WHERE attendance_id=?')
        ->execute([$rec['attendance_id']]);

    audit($uid, 'CHECK_OUT', 'attendance', (int)$rec['attendance_id']);
    respond(true, 'Checked out successfully.', [
        'check_out' => date('Y-m-d H:i:s'),
        'time'      => date('H:i'),
    ]);
}

// ─── TODAY'S OWN STATUS ──────────────────────────────────────
function today(): void {
    $user = requireAuth();
    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT * FROM attendance WHERE user_id=? AND work_date=CURDATE() LIMIT 1');
    $stmt->execute([$user['user_id']]);
    respond(true, 'OK', ['attendance' => $stmt->fetch() ?: null]);
}

// ─── ALL RECORDS (manager / admin) ───────────────────────────
function records(): void {
    requireRole('Administrator', 'Manager');
    $pdo    = getDB();
    $date   = $_GET['date']   ?? date('Y-m-d');
    $deptId = (int)($_GET['dept_id'] ?? 0);
    $status = $_GET['status'] ?? '';
    $search = trim($_GET['search'] ?? '');
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = 20;
    $offset = ($page - 1) * $limit;

    $where  = ['a.work_date = ?'];
    $params = [$date];
    if ($deptId) { $where[] = 'u.dept_id = ?';  $params[] = $deptId; }
    if ($status) { $where[] = 'a.status = ?';   $params[] = $status; }
    if ($search) {
        $where[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.employee_id LIKE ?)';
        $like = "%$search%";
        array_push($params, $like, $like, $like);
    }

    $w   = implode(' AND ', $where);
    $sql = "SELECT a.attendance_id, u.employee_id,
                   CONCAT(u.first_name,' ',u.last_name) AS full_name,
                   d.dept_name, a.work_date, a.check_in, a.check_out,
                   a.status, a.verification_status, a.flag_reason,
                   TIMESTAMPDIFF(MINUTE,a.check_in,a.check_out) AS work_minutes
            FROM   attendance a
            JOIN   users u       ON a.user_id = u.user_id
            JOIN   departments d ON u.dept_id  = d.dept_id
            WHERE  $w
            ORDER  BY a.check_in DESC
            LIMIT  $limit OFFSET $offset";

    $stmt = $pdo->prepare($sql); $stmt->execute($params);

    $cnt = $pdo->prepare("SELECT COUNT(*) FROM attendance a JOIN users u ON a.user_id=u.user_id WHERE $w");
    $cnt->execute($params);

    respond(true, 'OK', [
        'records'     => $stmt->fetchAll(),
        'total'       => (int)$cnt->fetchColumn(),
        'page'        => $page,
        'total_pages' => (int)ceil($cnt->fetchColumn() / $limit),
    ]);
}

// ─── MY HISTORY (employee own records) ───────────────────────
function myHistory(): void {
    $user  = requireAuth();
    $pdo   = getDB();
    $month = $_GET['month'] ?? date('Y-m');
    [$y,$m] = explode('-', $month);
    $start = "$y-$m-01";
    $end   = date('Y-m-t', strtotime($start));

    $stmt = $pdo->prepare('
        SELECT work_date,check_in,check_out,status,verification_status
        FROM   attendance
        WHERE  user_id=? AND work_date BETWEEN ? AND ?
        ORDER  BY work_date DESC
    ');
    $stmt->execute([$user['user_id'], $start, $end]);
    $rows = $stmt->fetchAll();

    $s = ['present'=>0,'late'=>0,'absent'=>0,'leave'=>0];
    foreach ($rows as $r) { $k=strtolower($r['status']); if(isset($s[$k])) $s[$k]++; }
    $total = array_sum($s);
    $s['rate'] = $total ? round(100*($s['present']+$s['late'])/$total,1) : 0;

    respond(true, 'OK', ['records'=>$rows, 'summary'=>$s]);
}

// ─── DASHBOARD SUMMARY ───────────────────────────────────────
function summary(): void {
    requireRole('Administrator', 'Manager');
    $pdo = getDB();

    $today = $pdo->query("
        SELECT SUM(status='Present') AS present,
               SUM(status='Late')    AS late,
               SUM(status='Absent')  AS absent,
               SUM(verification_status='Unverified') AS pending,
               COUNT(*) AS total
        FROM   attendance WHERE work_date=CURDATE()
    ")->fetch();

    $weekly = $pdo->query("
        SELECT work_date,
               COUNT(*) AS total,
               SUM(status IN('Present','Late')) AS attended,
               ROUND(100*SUM(status IN('Present','Late'))/NULLIF(COUNT(*),0),1) AS rate
        FROM   attendance
        WHERE  work_date >= DATE_SUB(CURDATE(),INTERVAL 7 DAY)
        GROUP  BY work_date ORDER BY work_date ASC
    ")->fetchAll();

    respond(true, 'OK', ['today'=>$today, 'weekly'=>$weekly]);
}

// ─── VERIFY ATTENDANCE ───────────────────────────────────────
function verify(): void {
    $user    = requireRole('Administrator', 'Manager');
    $b       = body();
    $attId   = (int)($b['attendance_id'] ?? 0);
    $verdict = $b['verdict']     ?? '';
    $reason  = clean($b['flag_reason'] ?? '');

    if (!$attId || !in_array($verdict, ['Approved','Flagged'], true))
        respond(false, 'attendance_id and verdict (Approved|Flagged) required.', [], 422);

    getDB()->prepare('
        UPDATE attendance
        SET    verification_status=?, verified_by=?, verified_at=NOW(), flag_reason=?
        WHERE  attendance_id=?
    ')->execute([$verdict, $user['user_id'], $reason ?: null, $attId]);

    audit($user['user_id'], 'VERIFY_ATTENDANCE', 'attendance', $attId, $verdict);
    respond(true, "Attendance marked as $verdict.");
}
