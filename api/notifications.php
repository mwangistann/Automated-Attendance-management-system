<?php
// ============================================================
//  AAMS — Notifications API
//  File: api/notifications.php
//
//  GET  ?action=list      &unread_only=1
//  POST ?action=read      { notif_id }
//  POST ?action=read_all
//  POST ?action=send      { title, message, type, user_ids[] }
// ============================================================

require_once __DIR__ . '/../includes/helpers.php';

$action = $_GET['action'] ?? '';
match ($action) {
    'list'     => listNotifs(),
    'read'     => markRead(),
    'read_all' => markAllRead(),
    'send'     => sendNotif(),
    default    => respond(false,'Unknown action.',[],404),
};

function listNotifs(): void {
    $user       = requireAuth();
    $pdo        = getDB();
    $unreadOnly = (int)($_GET['unread_only'] ?? 0);

    $w = ['(user_id=? OR user_id IS NULL)']; $p = [$user['user_id']];
    if ($unreadOnly) $w[] = 'is_read=0';

    $stmt = $pdo->prepare('SELECT notif_id,type,title,message,is_read,created_at FROM notifications WHERE '.implode(' AND ',$w).' ORDER BY created_at DESC LIMIT 50');
    $stmt->execute($p);

    $cnt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE (user_id=? OR user_id IS NULL) AND is_read=0');
    $cnt->execute([$user['user_id']]);

    respond(true,'OK',['notifications'=>$stmt->fetchAll(),'unread_count'=>(int)$cnt->fetchColumn()]);
}

function markRead(): void {
    $user = requireAuth(); $b = body();
    $nid  = (int)($b['notif_id'] ?? 0);
    if (!$nid) respond(false,'notif_id required.',[],422);
    getDB()->prepare('UPDATE notifications SET is_read=1 WHERE notif_id=? AND (user_id=? OR user_id IS NULL)')->execute([$nid,$user['user_id']]);
    respond(true,'Marked as read.');
}

function markAllRead(): void {
    $user = requireAuth();
    getDB()->prepare('UPDATE notifications SET is_read=1 WHERE user_id=? OR user_id IS NULL')->execute([$user['user_id']]);
    respond(true,'All notifications marked as read.');
}

function sendNotif(): void {
    $admin   = requireRole('Administrator','Manager');
    $b       = body();
    $title   = clean($b['title']   ?? '');
    $message = clean($b['message'] ?? '');
    $type    = $b['type']     ?? 'general';
    $ids     = $b['user_ids'] ?? [];

    if (!$title || !$message) respond(false,'title and message required.',[],422);

    $pdo = getDB();
    if (empty($ids)) {
        $pdo->prepare('INSERT INTO notifications (user_id,type,title,message) VALUES (NULL,?,?,?)')->execute([$type,$title,$message]);
    } else {
        $s = $pdo->prepare('INSERT INTO notifications (user_id,type,title,message) VALUES (?,?,?,?)');
        foreach ($ids as $uid) $s->execute([(int)$uid,$type,$title,$message]);
    }
    audit($admin['user_id'],'SEND_NOTIFICATION','notifications',0,$title);
    respond(true,'Notification sent.');
}
