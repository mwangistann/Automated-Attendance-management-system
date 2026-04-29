<?php
// ============================================================
//  AAMS — Users API
//  File: api/users.php
//
//  GET  ?action=list        &role=&dept_id=&status=&search=&page=
//  GET  ?action=get         &user_id=
//  POST ?action=create      { employee_id,first_name,last_name,email,phone,
//                             role_id,dept_id,job_title,start_date,
//                             password,status }
//  POST ?action=update      { user_id, ...any fields to change }
//  POST ?action=delete      { user_id }
//  POST ?action=approve     { user_id }
//  GET  ?action=departments
//  GET  ?action=stats
// ============================================================

require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';
match ($action) {
    'list'        => listUsers(),
    'get'         => getUser(),
    'create'      => createUser(),
    'update'      => updateUser(),
    'delete'      => deleteUser(),
    'approve'     => approveUser(),
    'departments' => departments(),
    'stats'       => stats(),
    default       => respond(false, 'Unknown action.', [], 404),
};

// ─── LIST ────────────────────────────────────────────────────
function listUsers(): void {
    requireRole('Administrator', 'Manager');
    $pdo    = getDB();
    $role   = $_GET['role']   ?? '';
    $dept   = (int)($_GET['dept_id'] ?? 0);
    $status = $_GET['status'] ?? '';
    $search = trim($_GET['search'] ?? '');
    $page   = max(1,(int)($_GET['page'] ?? 1));
    $limit  = 20; $offset = ($page-1)*$limit;

    $w = ['1=1']; $p = [];
    if ($role)   { $w[] = 'r.role_name=?'; $p[] = $role; }
    if ($dept)   { $w[] = 'u.dept_id=?';   $p[] = $dept; }
    if ($status) { $w[] = 'u.status=?';    $p[] = $status; }
    if ($search) {
        $w[] = '(u.first_name LIKE ? OR u.last_name LIKE ? OR u.email LIKE ? OR u.employee_id LIKE ?)';
        $lk  = "%$search%"; array_push($p, $lk,$lk,$lk,$lk);
    }
    $wStr = implode(' AND ', $w);

    $stmt = $pdo->prepare("
        SELECT u.user_id, u.employee_id,
               u.first_name, u.last_name,
               CONCAT(u.first_name,' ',u.last_name) AS full_name,
               u.email, u.phone, u.job_title,
               u.start_date, u.status, u.last_login,
               r.role_name, d.dept_name
        FROM   users u
        JOIN   roles r       ON u.role_id = r.role_id
        JOIN   departments d ON u.dept_id  = d.dept_id
        WHERE  $wStr
        ORDER  BY u.first_name ASC
        LIMIT  $limit OFFSET $offset");
    $stmt->execute($p);

    $cnt = $pdo->prepare("SELECT COUNT(*) FROM users u JOIN roles r ON u.role_id=r.role_id WHERE $wStr");
    $cnt->execute($p);
    $total = (int)$cnt->fetchColumn();

    respond(true,'OK',['users'=>$stmt->fetchAll(),'total'=>$total,'page'=>$page,'total_pages'=>(int)ceil($total/$limit)]);
}

// ─── GET SINGLE ──────────────────────────────────────────────
function getUser(): void {
    requireRole('Administrator','Manager');
    $uid  = (int)($_GET['user_id'] ?? 0);
    $stmt = getDB()->prepare('SELECT u.*,r.role_name,d.dept_name FROM users u JOIN roles r ON u.role_id=r.role_id JOIN departments d ON u.dept_id=d.dept_id WHERE u.user_id=? LIMIT 1');
    $stmt->execute([$uid]);
    $u = $stmt->fetch();
    if (!$u) respond(false,'User not found.',[],404);
    unset($u['password_hash'],$u['remember_token']);
    respond(true,'OK',['user'=>$u]);
}

// ─── CREATE (admin only) ─────────────────────────────────────
function createUser(): void {
    $admin = requireRole('Administrator');
    $pdo   = getDB(); $b = body();

    foreach (['first_name','last_name','email','employee_id','role_id','dept_id','password'] as $f)
        if (empty($b[$f])) respond(false,"Field '$f' is required.",[],422);

    $email = strtolower(trim($b['email']));
    $dup   = $pdo->prepare('SELECT user_id FROM users WHERE email=? OR employee_id=? LIMIT 1');
    $dup->execute([$email, $b['employee_id']]);
    if ($dup->fetch()) respond(false,'Email or Employee ID already exists.',[],409);

    $hash = password_hash($b['password'], PASSWORD_BCRYPT, ['cost'=>12]);
    $pdo->prepare('
        INSERT INTO users (employee_id,first_name,last_name,email,phone,
                           password_hash,role_id,dept_id,job_title,start_date,status)
        VALUES (?,?,?,?,?,?,?,?,?,?,?)
    ')->execute([
        clean($b['employee_id']), clean($b['first_name']), clean($b['last_name']),
        $email, clean($b['phone'] ?? ''), $hash,
        (int)$b['role_id'], (int)$b['dept_id'],
        clean($b['job_title'] ?? ''), $b['start_date'] ?? null,
        $b['status'] ?? 'Active',
    ]);

    $id = (int)$pdo->lastInsertId();
    audit($admin['user_id'],'ADD_USER','users',$id,"Created: $email");
    respond(true,'User created successfully.',['user_id'=>$id],201);
}

// ─── UPDATE ──────────────────────────────────────────────────
function updateUser(): void {
    $admin = requireRole('Administrator'); $b = body();
    $uid   = (int)($b['user_id'] ?? 0);
    if (!$uid) respond(false,'user_id required.',[],422);

    $f=[]; $p=[];
    foreach (['first_name','last_name','phone','role_id','dept_id','job_title','start_date','status'] as $k) {
        if (isset($b[$k])) { $f[] = "$k=?"; $p[] = is_string($b[$k]) ? clean($b[$k]) : $b[$k]; }
    }
    if (!empty($b['password']) && strlen($b['password'])>=8) {
        $f[] = 'password_hash=?';
        $p[] = password_hash($b['password'],PASSWORD_BCRYPT,['cost'=>12]);
    }
    if (!$f) respond(false,'No fields to update.',[],422);
    $p[] = $uid;
    getDB()->prepare('UPDATE users SET '.implode(',',$f).', updated_at=NOW() WHERE user_id=?')->execute($p);
    audit($admin['user_id'],'UPDATE_USER','users',$uid,'Updated');
    respond(true,'User updated.');
}

// ─── SOFT DELETE (set Inactive) ───────────────────────────────
function deleteUser(): void {
    $admin = requireRole('Administrator'); $b = body();
    $uid   = (int)($b['user_id'] ?? 0);
    if (!$uid) respond(false,'user_id required.',[],422);
    getDB()->prepare("UPDATE users SET status='Inactive',updated_at=NOW() WHERE user_id=?")->execute([$uid]);
    audit($admin['user_id'],'DELETE_USER','users',$uid,'Deactivated');
    respond(true,'User deactivated.');
}

// ─── APPROVE PENDING ─────────────────────────────────────────
function approveUser(): void {
    $admin = requireRole('Administrator'); $b = body();
    $uid   = (int)($b['user_id'] ?? 0);
    if (!$uid) respond(false,'user_id required.',[],422);
    $pdo = getDB();
    $pdo->prepare("UPDATE users SET status='Active',updated_at=NOW() WHERE user_id=?")->execute([$uid]);
    $pdo->prepare("INSERT INTO notifications (user_id,type,title,message) VALUES (?,'account_approved','Account Approved','Your AAMS account has been approved. You can now log in.')")->execute([$uid]);
    audit($admin['user_id'],'APPROVE_USER','users',$uid,'Approved');
    respond(true,'Account approved. User can now log in.');
}

// ─── DEPARTMENTS ─────────────────────────────────────────────
function departments(): void {
    requireAuth();
    respond(true,'OK',['departments'=>getDB()->query('SELECT dept_id,dept_name,dept_code FROM departments ORDER BY dept_name')->fetchAll()]);
}

// ─── STATS SUMMARY ───────────────────────────────────────────
function stats(): void {
    requireRole('Administrator','Manager');
    $pdo = getDB();
    $row = $pdo->query("
        SELECT COUNT(*) AS total,
               SUM(status='Active')   AS active,
               SUM(status='Inactive') AS inactive,
               SUM(status='Pending')  AS pending,
               SUM(r.role_name='Manager')       AS managers,
               SUM(r.role_name='Administrator') AS admins,
               SUM(r.role_name='Employee')      AS employees
        FROM users u JOIN roles r ON u.role_id=r.role_id
    ")->fetch();
    respond(true,'OK',['stats'=>$row]);
}
