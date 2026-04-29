<?php
// ============================================================
//  AAMS — Authentication API  (v2 — full account flow)
//  File: api/auth.php
// ============================================================

require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';
match ($action) {
    'login'           => login(),
    'logout'          => logout(),
    'register'        => register(),
    'me'              => me(),
    'change_password' => changePassword(),
    default           => respond(false, 'Unknown action.', [], 404),
};

// ─── LOGIN ─────────────────────────────────────────────────
function login(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(false, 'POST required.', [], 405);

    $b        = body();
    $email    = strtolower(trim($b['email']    ?? ''));
    $password = trim($b['password'] ?? '');

    if (!$email || !$password) respond(false, 'Email and password are required.', [], 422);

    $pdo  = getDB();
    $stmt = $pdo->prepare('
        SELECT u.user_id, u.first_name, u.last_name, u.email,
               u.password_hash, u.status, u.employee_id,
               u.dept_id, d.dept_name,
               u.role_id, r.role_name, u.job_title
        FROM   users u
        JOIN   roles r       ON u.role_id = r.role_id
        JOIN   departments d ON u.dept_id = d.dept_id
        WHERE  LOWER(u.email) = ? LIMIT 1
    ');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user)
        respond(false, 'No account found with this email. Please register first.', [], 401);

    if ($user['status'] === 'Inactive')
        respond(false, 'Your account has been deactivated. Contact the administrator.', [], 403);

    if (!password_verify($password, $user['password_hash'])) {
        audit((int)$user['user_id'], 'LOGIN_FAILED', 'users', (int)$user['user_id'], 'Wrong password');
        respond(false, 'Incorrect password. Please try again.', [], 401);
    }

    // Update last login
    $pdo->prepare('UPDATE users SET last_login = NOW() WHERE user_id = ?')
        ->execute([$user['user_id']]);

    $authUser = [
        'user_id'     => (int)$user['user_id'],
        'employee_id' => $user['employee_id'],
        'first_name'  => $user['first_name'],
        'last_name'   => $user['last_name'],
        'full_name'   => $user['first_name'] . ' ' . $user['last_name'],
        'email'       => $user['email'],
        'role_id'     => (int)$user['role_id'],
        'role_name'   => $user['role_name'],
        'dept_id'     => (int)$user['dept_id'],
        'dept_name'   => $user['dept_name'],
        'job_title'   => $user['job_title'] ?? '',
        'status'      => $user['status'],
        'initials'    => strtoupper(substr($user['first_name'],0,1) . substr($user['last_name'],0,1)),
    ];

    startSess();
    $_SESSION['uid']  = $authUser['user_id'];
    $_SESSION['user'] = $authUser;

    audit($authUser['user_id'], 'LOGIN', 'users', $authUser['user_id'], 'Login: ' . $user['role_name']);
    respond(true, 'Login successful.', ['user' => $authUser]);
}

// ─── LOGOUT ────────────────────────────────────────────────
function logout(): void {
    startSess();
    $uid = $_SESSION['uid'] ?? 0;
    if ($uid) audit((int)$uid, 'LOGOUT');
    session_destroy();
    respond(true, 'Logged out successfully.');
}

// ─── REGISTER ──────────────────────────────────────────────
// Saves user as Active immediately — they can log in right away
// with the email and password they registered with.
function register(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(false, 'POST required.', [], 405);

    $b = body();

    $firstName = clean($b['first_name']  ?? '');
    $lastName  = clean($b['last_name']   ?? '');
    $email     = strtolower(trim($b['email'] ?? ''));
    $phone     = clean($b['phone']       ?? '');
    $empId     = clean($b['employee_id'] ?? '');
    $deptId    = (int)($b['dept_id']     ?? 0);
    $jobTitle  = clean($b['job_title']   ?? '');
    $startDate = !empty($b['start_date']) ? $b['start_date'] : date('Y-m-d');
    $password  = $b['password']          ?? '';
    $roleId    = (int)($b['role_id']     ?? 0);

    // Validate
    $errs = [];
    if (!$firstName) $errs[] = 'First name is required.';
    if (!$lastName)  $errs[] = 'Last name is required.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errs[] = 'A valid email address is required.';
    if (strlen($password) < 8) $errs[] = 'Password must be at least 8 characters.';
    if (!$empId)     $errs[] = 'Employee ID is required.';
    if (!$deptId)    $errs[] = 'Please select a department.';
    if ($errs) respond(false, implode(' ', $errs), [], 422);

    $pdo = getDB();

    // Check email not already taken
    $ec = $pdo->prepare('SELECT user_id FROM users WHERE LOWER(email) = ? LIMIT 1');
    $ec->execute([$email]);
    if ($ec->fetch()) respond(false, 'An account with this email already exists. Please log in instead.', [], 409);

    // Check employee ID not already taken
    $ic = $pdo->prepare('SELECT user_id FROM users WHERE employee_id = ? LIMIT 1');
    $ic->execute([$empId]);
    if ($ic->fetch()) respond(false, 'This Employee ID is already registered.', [], 409);

    // Default to Employee role if not specified
    if (!$roleId) {
        $rr = $pdo->query("SELECT role_id FROM roles WHERE role_name='Employee' LIMIT 1")->fetch();
        $roleId = $rr ? (int)$rr['role_id'] : 3;
    }

    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

    // Save as Active so user can log in immediately
    $pdo->prepare('
        INSERT INTO users
            (employee_id, first_name, last_name, email, phone,
             password_hash, role_id, dept_id, job_title, start_date, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'Active\')
    ')->execute([$empId, $firstName, $lastName, $email, $phone, $hash, $roleId, $deptId, $jobTitle, $startDate]);

    $newId = (int)$pdo->lastInsertId();
    audit(0, 'REGISTER', 'users', $newId, "Registered: $email");

    // Notify admins
    $pdo->prepare("
        INSERT INTO notifications (user_id, type, title, message)
        SELECT u.user_id, 'account_approved',
               CONCAT('New Registration: ', ?),
               CONCAT(?, ' has created an account and can now log in.')
        FROM   users u
        WHERE  u.role_id = (SELECT role_id FROM roles WHERE role_name='Administrator' LIMIT 1)
        LIMIT  5
    ")->execute(["$firstName $lastName", "$firstName $lastName"]);

    respond(true,
        'Account created successfully! You can now log in with your email address and the password you just set.',
        ['user_id' => $newId, 'email' => $email],
        201
    );
}

// ─── ME ────────────────────────────────────────────────────
function me(): void {
    respond(true, 'OK', ['user' => requireAuth()]);
}

// ─── CHANGE PASSWORD ────────────────────────────────────────
function changePassword(): void {
    $user    = requireAuth();
    $b       = body();
    $current = $b['current_password'] ?? '';
    $new     = $b['new_password']     ?? '';

    if (!$current || !$new) respond(false, 'Both current and new password required.', [], 422);
    if (strlen($new) < 8)   respond(false, 'New password must be at least 8 characters.', [], 422);

    $pdo  = getDB();
    $stmt = $pdo->prepare('SELECT password_hash FROM users WHERE user_id = ? LIMIT 1');
    $stmt->execute([$user['user_id']]);
    $row  = $stmt->fetch();

    if (!$row || !password_verify($current, $row['password_hash']))
        respond(false, 'Current password is incorrect.', [], 401);

    $hash = password_hash($new, PASSWORD_BCRYPT, ['cost' => 12]);
    $pdo->prepare('UPDATE users SET password_hash = ?, updated_at = NOW() WHERE user_id = ?')
        ->execute([$hash, $user['user_id']]);

    audit($user['user_id'], 'CHANGE_PASSWORD', 'users', $user['user_id'], 'Password changed');
    respond(true, 'Password changed successfully.');
}
