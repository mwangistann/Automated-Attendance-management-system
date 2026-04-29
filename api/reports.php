<?php
// ============================================================
//  AAMS — Reports API
//  File: api/reports.php
//
//  GET ?action=daily      &date=YYYY-MM-DD
//  GET ?action=weekly     &week_start=YYYY-MM-DD
//  GET ?action=monthly    &month=YYYY-MM &dept_id=
//  GET ?action=department &month=YYYY-MM
//  GET ?action=export     &month=YYYY-MM &dept_id=  → CSV download
// ============================================================

require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';
match ($action) {
    'daily'      => daily(),
    'weekly'     => weekly(),
    'monthly'    => monthly(),
    'department' => department(),
    'export'     => exportCsv(),
    default      => respond(false,'Unknown action.',[],404),
};

// ─── DAILY ───────────────────────────────────────────────────
function daily(): void {
    requireRole('Administrator','Manager');
    $pdo  = getDB();
    $date = $_GET['date'] ?? date('Y-m-d');

    $summary = $pdo->prepare("
        SELECT COUNT(*)                                            AS total,
               SUM(a.status='Present')                            AS present,
               SUM(a.status='Late')                               AS late,
               SUM(a.status='Absent')                             AS absent,
               SUM(a.status='Leave')                              AS on_leave,
               SUM(a.verification_status='Unverified')            AS pending,
               ROUND(100*SUM(a.status IN('Present','Late'))/NULLIF(COUNT(*),0),1) AS rate
        FROM   attendance a WHERE a.work_date=?");
    $summary->execute([$date]);

    $records = $pdo->prepare("
        SELECT u.employee_id,
               CONCAT(u.first_name,' ',u.last_name) AS full_name,
               d.dept_name, a.check_in, a.check_out,
               a.status, a.verification_status,
               TIMESTAMPDIFF(MINUTE,a.check_in,a.check_out) AS work_mins
        FROM   attendance a
        JOIN   users u       ON a.user_id=u.user_id
        JOIN   departments d ON u.dept_id=d.dept_id
        WHERE  a.work_date=?
        ORDER  BY d.dept_name, u.last_name");
    $records->execute([$date]);

    respond(true,'OK',['date'=>$date,'summary'=>$summary->fetch(),'records'=>$records->fetchAll()]);
}

// ─── WEEKLY ──────────────────────────────────────────────────
function weekly(): void {
    requireRole('Administrator','Manager');
    $pdo   = getDB();
    $start = $_GET['week_start'] ?? date('Y-m-d', strtotime('monday this week'));
    $end   = date('Y-m-d', strtotime($start.' +6 days'));

    $trend = $pdo->prepare("
        SELECT work_date, COUNT(*) AS total,
               SUM(status='Present') AS present, SUM(status='Late') AS late,
               SUM(status='Absent')  AS absent,
               ROUND(100*SUM(status IN('Present','Late'))/NULLIF(COUNT(*),0),1) AS rate
        FROM   attendance WHERE work_date BETWEEN ? AND ?
        GROUP  BY work_date ORDER BY work_date ASC");
    $trend->execute([$start,$end]);

    $dept = $pdo->prepare("
        SELECT d.dept_name,
               SUM(a.status='Present') AS present,
               SUM(a.status='Late')    AS late,
               SUM(a.status='Absent')  AS absent,
               COUNT(*)                AS total
        FROM   attendance a
        JOIN   users u       ON a.user_id=u.user_id
        JOIN   departments d ON u.dept_id=d.dept_id
        WHERE  a.work_date BETWEEN ? AND ?
        GROUP  BY d.dept_id,d.dept_name ORDER BY d.dept_name");
    $dept->execute([$start,$end]);

    respond(true,'OK',['week_start'=>$start,'week_end'=>$end,'daily_trend'=>$trend->fetchAll(),'by_dept'=>$dept->fetchAll()]);
}

// ─── MONTHLY ─────────────────────────────────────────────────
function monthly(): void {
    requireRole('Administrator','Manager');
    $pdo    = getDB();
    $month  = $_GET['month']  ?? date('Y-m');
    $deptId = (int)($_GET['dept_id'] ?? 0);
    [$y,$m] = explode('-',$month);
    $start  = "$y-$m-01"; $end = date('Y-m-t',strtotime($start));

    $w=[['a.work_date BETWEEN ? AND ?']]; $p=[$start,$end];
    if ($deptId) { $w[]=['u.dept_id=?']; $p[]=$deptId; }
    $wStr = implode(' AND ', array_merge(...$w));

    $users = $pdo->prepare("
        SELECT u.employee_id,
               CONCAT(u.first_name,' ',u.last_name) AS full_name,
               d.dept_name, COUNT(*) AS total_days,
               SUM(a.status='Present') AS present,
               SUM(a.status='Late')    AS late,
               SUM(a.status='Absent')  AS absent,
               SUM(a.status='Leave')   AS on_leave,
               ROUND(100*SUM(a.status IN('Present','Late'))/NULLIF(COUNT(*),0),1) AS rate
        FROM   attendance a
        JOIN   users u       ON a.user_id=u.user_id
        JOIN   departments d ON u.dept_id=d.dept_id
        WHERE  $wStr GROUP BY u.user_id ORDER BY d.dept_name,u.last_name");
    $users->execute($p);

    $summary = $pdo->prepare("
        SELECT SUM(status='Present') AS present, SUM(status='Late') AS late,
               SUM(status='Absent')  AS absent, COUNT(*) AS total,
               ROUND(100*SUM(status IN('Present','Late'))/NULLIF(COUNT(*),0),1) AS rate
        FROM   attendance a JOIN users u ON a.user_id=u.user_id WHERE $wStr");
    $summary->execute($p);

    respond(true,'OK',['month'=>$month,'summary'=>$summary->fetch(),'users'=>$users->fetchAll()]);
}

// ─── DEPARTMENT BREAKDOWN ────────────────────────────────────
function department(): void {
    requireRole('Administrator','Manager');
    $pdo   = getDB();
    $month = $_GET['month'] ?? date('Y-m');
    [$y,$m]= explode('-',$month);
    $start = "$y-$m-01"; $end = date('Y-m-t',strtotime($start));

    $stmt = $pdo->prepare("
        SELECT d.dept_name,
               COUNT(DISTINCT u.user_id)             AS total_staff,
               SUM(a.status='Present')               AS present,
               SUM(a.status='Late')                  AS late,
               SUM(a.status='Absent')                AS absent,
               ROUND(100*SUM(a.status IN('Present','Late'))/NULLIF(COUNT(*),0),1) AS rate
        FROM   attendance a
        JOIN   users u       ON a.user_id=u.user_id
        JOIN   departments d ON u.dept_id=d.dept_id
        WHERE  a.work_date BETWEEN ? AND ?
        GROUP  BY d.dept_id,d.dept_name ORDER BY rate DESC");
    $stmt->execute([$start,$end]);
    respond(true,'OK',['departments'=>$stmt->fetchAll()]);
}

// ─── CSV EXPORT ──────────────────────────────────────────────
function exportCsv(): void {
    requireRole('Administrator','Manager');
    $pdo   = getDB();
    $month = $_GET['month'] ?? date('Y-m');
    [$y,$m]= explode('-',$month);
    $start = "$y-$m-01"; $end = date('Y-m-t',strtotime($start));

    $stmt = $pdo->prepare("
        SELECT u.employee_id, u.first_name, u.last_name, u.email,
               d.dept_name, r.role_name,
               a.work_date, a.check_in, a.check_out,
               a.status, a.verification_status
        FROM   attendance a
        JOIN   users u       ON a.user_id=u.user_id
        JOIN   departments d ON u.dept_id=d.dept_id
        JOIN   roles r       ON u.role_id=r.role_id
        WHERE  a.work_date BETWEEN ? AND ?
        ORDER  BY u.last_name, a.work_date");
    $stmt->execute([$start,$end]);

    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"aams_attendance_$month.csv\"");
    $out = fopen('php://output','w');
    fputcsv($out,['Employee ID','First Name','Last Name','Email','Department','Role','Date','Check In','Check Out','Status','Verified']);
    foreach ($stmt->fetchAll() as $row) fputcsv($out, array_values($row));
    fclose($out);
    exit;
}
