<?php
// ============================================================
//  AAMS — Meetings API
//  File: api/meetings.php
//
//  GET  ?action=list    &filter=all|upcoming|today|past
//  POST ?action=create  { title,date,time,duration,location,
//                         attendee_ids[],agenda,priority,recurrence }
//  POST ?action=update  { meeting_id,...fields }
//  POST ?action=delete  { meeting_id }
//  POST ?action=notify  { meeting_id }
//  POST ?action=rsvp    { meeting_id, response: accepted|declined }
// ============================================================

require_once __DIR__ . '/../includes/helpers.php';

// Create meetings tables if they don't exist yet
$pdo = getDB();
$pdo->exec("CREATE TABLE IF NOT EXISTS meetings (
    meeting_id  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title       VARCHAR(200) NOT NULL,
    meet_date   DATE         NOT NULL,
    meet_time   TIME         NOT NULL,
    duration    SMALLINT     NOT NULL DEFAULT 60,
    location    VARCHAR(150),
    agenda      TEXT,
    priority    ENUM('normal','high','urgent') NOT NULL DEFAULT 'normal',
    recurrence  ENUM('none','weekly','biweekly','monthly') NOT NULL DEFAULT 'none',
    created_by  INT UNSIGNED NOT NULL,
    notified    TINYINT(1)   NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_mtg_creator FOREIGN KEY (created_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$pdo->exec("CREATE TABLE IF NOT EXISTS meeting_attendees (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    meeting_id  INT UNSIGNED NOT NULL,
    user_id     INT UNSIGNED NOT NULL,
    rsvp        ENUM('pending','accepted','declined') NOT NULL DEFAULT 'pending',
    UNIQUE KEY uq_mu (meeting_id,user_id),
    CONSTRAINT fk_ma_m FOREIGN KEY (meeting_id) REFERENCES meetings(meeting_id) ON DELETE CASCADE,
    CONSTRAINT fk_ma_u FOREIGN KEY (user_id)    REFERENCES users(user_id)    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

$action = $_GET['action'] ?? '';
match ($action) {
    'list'   => listMeetings(),
    'create' => createMeeting(),
    'update' => updateMeeting(),
    'delete' => deleteMeeting(),
    'notify' => notifyMeeting(),
    'rsvp'   => rsvp(),
    default  => respond(false,'Unknown action.',[],404),
};

function listMeetings(): void {
    requireAuth(); $pdo = getDB();
    $filter = $_GET['filter'] ?? 'all';
    $w = []; $p = [];
    if ($filter==='upcoming') { $w[]='m.meet_date > CURDATE()'; }
    if ($filter==='today')    { $w[]='m.meet_date = CURDATE()'; }
    if ($filter==='past')     { $w[]='m.meet_date < CURDATE()'; }
    $where = $w ? 'WHERE '.implode(' AND ',$w) : '';

    $stmt = $pdo->prepare("
        SELECT m.*, CONCAT(u.first_name,' ',u.last_name) AS created_by_name,
               COUNT(ma.user_id) AS attendee_count,
               GROUP_CONCAT(CONCAT(au.first_name,' ',au.last_name) SEPARATOR ', ') AS attendees_str
        FROM   meetings m
        JOIN   users u              ON m.created_by = u.user_id
        LEFT JOIN meeting_attendees ma ON m.meeting_id = ma.meeting_id
        LEFT JOIN users au          ON ma.user_id    = au.user_id
        $where GROUP BY m.meeting_id ORDER BY m.meet_date ASC, m.meet_time ASC");
    $stmt->execute($p);
    respond(true,'OK',['meetings'=>$stmt->fetchAll()]);
}

function createMeeting(): void {
    $user = requireRole('Administrator','Manager');
    $pdo  = getDB(); $b = body();

    $title    = clean($b['title']    ?? '');
    $date     = $b['date']           ?? '';
    $time     = $b['time']           ?? '';
    $duration = (int)($b['duration'] ?? 60);
    $location = clean($b['location'] ?? '');
    $agenda   = clean($b['agenda']   ?? '');
    $priority = $b['priority']       ?? 'normal';
    $recur    = $b['recurrence']     ?? 'none';
    $ids      = $b['attendee_ids']   ?? [];

    if (!$title||!$date||!$time) respond(false,'title, date and time are required.',[],422);

    $pdo->prepare('INSERT INTO meetings (title,meet_date,meet_time,duration,location,agenda,priority,recurrence,created_by) VALUES (?,?,?,?,?,?,?,?,?)')->execute([$title,$date,$time,$duration,$location,$agenda,$priority,$recur,$user['user_id']]);
    $mid = (int)$pdo->lastInsertId();

    $as = $pdo->prepare('INSERT IGNORE INTO meeting_attendees (meeting_id,user_id) VALUES (?,?)');
    $ns = $pdo->prepare("INSERT INTO notifications (user_id,type,title,message) VALUES (?,'general',?,?)");
    foreach ($ids as $uid) {
        $as->execute([$mid,(int)$uid]);
        $ns->execute([(int)$uid,"Meeting: $title","You are invited to '$title' on $date at $time. Location: $location"]);
    }

    audit($user['user_id'],'CREATE_MEETING','meetings',$mid,$title);
    respond(true,'Meeting scheduled and notifications sent.',['meeting_id'=>$mid],201);
}

function updateMeeting(): void {
    $user = requireRole('Administrator','Manager'); $b = body();
    $mid  = (int)($b['meeting_id'] ?? 0);
    if (!$mid) respond(false,'meeting_id required.',[],422);
    $f=[]; $p=[];
    foreach (['title','meet_date','meet_time','duration','location','agenda','priority','recurrence'] as $k)
        if (isset($b[$k])) { $f[]="$k=?"; $p[]=is_string($b[$k])?clean($b[$k]):$b[$k]; }
    if (!$f) respond(false,'Nothing to update.',[],422);
    $p[]=$mid;
    getDB()->prepare('UPDATE meetings SET '.implode(',',$f).' WHERE meeting_id=?')->execute($p);
    respond(true,'Meeting updated.');
}

function deleteMeeting(): void {
    $user = requireRole('Administrator','Manager'); $b = body();
    $mid  = (int)($b['meeting_id'] ?? 0);
    if (!$mid) respond(false,'meeting_id required.',[],422);
    getDB()->prepare('DELETE FROM meetings WHERE meeting_id=?')->execute([$mid]);
    respond(true,'Meeting deleted.');
}

function notifyMeeting(): void {
    $user = requireRole('Administrator','Manager'); $b = body();
    $mid  = (int)($b['meeting_id'] ?? 0);
    if (!$mid) respond(false,'meeting_id required.',[],422);
    $pdo = getDB();
    $m   = $pdo->prepare('SELECT * FROM meetings WHERE meeting_id=? LIMIT 1');
    $m->execute([$mid]); $mtg = $m->fetch();
    if (!$mtg) respond(false,'Meeting not found.',[],404);

    $atts = $pdo->prepare('SELECT user_id FROM meeting_attendees WHERE meeting_id=?');
    $atts->execute([$mid]); $count=0;
    foreach ($atts->fetchAll() as $a) {
        $pdo->prepare("INSERT INTO notifications (user_id,type,title,message) VALUES (?,'general',?,?)")
            ->execute([$a['user_id'],"Reminder: {$mtg['title']}","Reminder: '{$mtg['title']}' is on {$mtg['meet_date']} at {$mtg['meet_time']}. Location: {$mtg['location']}"]);
        $count++;
    }
    $pdo->prepare('UPDATE meetings SET notified=1 WHERE meeting_id=?')->execute([$mid]);
    respond(true,"Reminder sent to $count attendees.");
}

function rsvp(): void {
    $user = requireAuth(); $b = body();
    $mid  = (int)($b['meeting_id'] ?? 0);
    $resp = $b['response'] ?? '';
    if (!$mid||!in_array($resp,['accepted','declined'])) respond(false,'meeting_id and response required.',[],422);
    getDB()->prepare('UPDATE meeting_attendees SET rsvp=? WHERE meeting_id=? AND user_id=?')->execute([$resp,$mid,$user['user_id']]);
    respond(true,"RSVP recorded: $resp.");
}
