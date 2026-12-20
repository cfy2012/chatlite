<?php
/**
 * 通知中心 API
 * actions:
 *   list              列出当前用户的持久通知 + 动态待处理好友申请
 *   read              标记单条已读 {id}
 *   read_all          全部标为已读
 *   send_room_invite  向好友发送房间邀请 {room, to: [uid,...] | 'all', msg}
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';
switch ($action) {
    case 'list':             notices_list(); break;
    case 'read':             notices_read(); break;
    case 'read_all':         notices_read_all(); break;
    case 'delete':           notices_delete(); break;
    case 'clear':            notices_clear(); break;
    case 'send_room_invite': send_room_invite(); break;
    default:                 echo json_encode(['error' => '未知操作']); break;
}

function notices_visible($list, $me) {
    $out = [];
    $now = time();
    foreach ($list as $n) {
        $to = $n['to'] ?? '';
        if ($to !== '' && $to !== $me) continue;
        if (in_array($me, $n['deleted_by'] ?? [], true)) continue; // 本人删除过的不再出现
        if ($now - (int)($n['ts'] ?? 0) > 14 * 86400) continue; // 只保留 14 天
        $n['read'] = in_array($me, $n['read_by'] ?? [], true);
        $out[] = $n;
    }
    return $out;
}

function notices_list() {
    $me = $_SESSION['user']['id'];
    $list = read_json('notifications.json');
    if (!is_array($list)) $list = [];
    $items = notices_visible($list, $me);

    // 动态条目：仍待处理的好友申请（兼容旧数据，不需要写入 notifications.json）
    $reqs = read_json('friend_req.json');
    foreach ($reqs as $r) {
        if (($r['to'] ?? '') === $me && ($r['status'] ?? '') === 'pending') {
            $msg = trim($r['msg'] ?? '');
            $items[] = [
                'id' => 'fr_' . $r['id'],
                'to' => $me,
                'title' => '👥 新的好友申请',
                'content' => ($r['from_name'] ?? '有人') . ' 想加你为好友' . ($msg !== '' ? '：' . $msg : ''),
                'type' => 'friend',
                'action' => ['label' => '去处理', 'view' => 'contacts'],
                'ts' => isset($r['time']) ? (int)strtotime($r['time']) : time(),
                'time' => $r['time'] ?? '',
                'read' => false
            ];
        }
    }
    usort($items, function ($a, $b) { return ($b['ts'] ?? 0) - ($a['ts'] ?? 0); });
    $items = array_slice($items, 0, 80);
    $unread = 0;
    foreach ($items as $it) if (empty($it['read'])) $unread++;
    echo json_encode(['notices' => $items, 'unread' => $unread, 'server_time' => time()]);
}

function notices_read() {
    $me = $_SESSION['user']['id'];
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = trim($input['id'] ?? '');
    if ($id === '') { echo json_encode(['error' => '缺少 id']); return; }
    $list = read_json('notifications.json');
    if (!is_array($list)) $list = [];
    $changed = false;
    foreach ($list as &$n) {
        if (($n['id'] ?? '') === $id) {
            $rb = $n['read_by'] ?? [];
            if (!in_array($me, $rb, true)) { $rb[] = $me; $n['read_by'] = $rb; $changed = true; }
            break;
        }
    }
    unset($n);
    if ($changed) write_json('notifications.json', $list);
    echo json_encode(['success' => true]);
}

function notices_read_all() {
    $me = $_SESSION['user']['id'];
    $list = read_json('notifications.json');
    if (!is_array($list)) $list = [];
    $now = time();
    foreach ($list as &$n) {
        $to = $n['to'] ?? '';
        if (($to === '' || $to === $me) && $now - (int)($n['ts'] ?? 0) <= 14 * 86400) {
            $rb = $n['read_by'] ?? [];
            if (!in_array($me, $rb, true)) $rb[] = $me;
            $n['read_by'] = $rb;
        }
    }
    unset($n);
    write_json('notifications.json', $list);
    echo json_encode(['success' => true]);
}

function notices_delete() {
    $me = $_SESSION['user']['id'];
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) $input = $_POST;
    $id = trim((string)($input['id'] ?? ''));
    if ($id === '') { echo json_encode(['error' => '缺少 id']); return; }
    // 好友申请通知：删除 = 忽略这条申请（不再提醒）
    if (strpos($id, 'fr_') === 0) {
        $rid = substr($id, 3);
        $reqs = read_json('friend_req.json');
        if (!is_array($reqs)) $reqs = [];
        $changed = false;
        foreach ($reqs as &$r) {
            if (($r['id'] ?? '') === $rid && ($r['to'] ?? '') === $me && ($r['status'] ?? '') === 'pending') {
                $r['status'] = 'dismissed';
                $changed = true;
            }
        }
        unset($r);
        if ($changed) write_json('friend_req.json', $reqs);
        echo json_encode(['success' => true]);
        return;
    }
    $list = read_json('notifications.json');
    if (!is_array($list)) $list = [];
    $changed = false;
    foreach ($list as $i => $n) {
        if (($n['id'] ?? '') !== $id) continue;
        $to = $n['to'] ?? '';
        if ($to !== '' && $to !== $me) break;
        $db = $n['deleted_by'] ?? [];
        if (!is_array($db)) $db = [];
        if (!in_array($me, $db, true)) { $db[] = $me; $list[$i]['deleted_by'] = $db; $changed = true; }
        // 定向发给自己的通知直接移除；公告类保留 deleted_by 只为对本人隐藏
        if ($to === $me) { unset($list[$i]); $changed = true; }
        break;
    }
    if ($changed) write_json('notifications.json', array_values($list));
    echo json_encode(['success' => true]);
}

function notices_clear() {
    $me = $_SESSION['user']['id'];
    $list = read_json('notifications.json');
    if (!is_array($list)) $list = [];
    $now = time();
    $kept = [];
    foreach ($list as $n) {
        $to = $n['to'] ?? '';
        $visible = ($to === '' || $to === $me) && $now - (int)($n['ts'] ?? 0) <= 14 * 86400;
        if ($to === $me && $visible) continue; // 发给自己的直接删掉
        if ($visible) {
            $db = $n['deleted_by'] ?? [];
            if (!is_array($db)) $db = [];
            if (!in_array($me, $db, true)) $db[] = $me;
            $n['deleted_by'] = $db;
        }
        $kept[] = $n;
    }
    write_json('notifications.json', $kept);
    // 待处理好友申请一并忽略
    $reqs = read_json('friend_req.json');
    if (is_array($reqs) && $reqs) {
        foreach ($reqs as &$r) {
            if (($r['to'] ?? '') === $me && ($r['status'] ?? '') === 'pending') $r['status'] = 'dismissed';
        }
        unset($r);
        write_json('friend_req.json', $reqs);
    }
    echo json_encode(['success' => true]);
}

function send_room_invite() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $roomId = trim($input['room'] ?? '');
    if ($roomId === '') { echo json_encode(['error' => '缺少房间']); return; }
    $rooms = read_json('rooms.json');
    $room = null;
    foreach ($rooms as $r) if (($r['id'] ?? '') === $roomId) { $room = $r; break; }
    if (!$room) { echo json_encode(['error' => '房间不存在']); return; }

    $me = $_SESSION['user'];
    $to = $input['to'] ?? 'all';
    $targets = [];
    if ($to === 'all') {
        foreach (read_json('friends.json') as $p) {
            if (($p[0] ?? '') === $me['id']) $targets[] = $p[1];
            elseif (($p[1] ?? '') === $me['id']) $targets[] = $p[0];
        }
    } elseif (is_array($to)) {
        $targets = array_values(array_filter(array_map('strval', $to)));
    }
    $targets = array_values(array_unique(array_diff($targets, [$me['id']])));
    if (!$targets) { echo json_encode(['error' => '还没有好友可以邀请，先复制邀请链接分享吧']); return; }

    $locked = !empty($room['password']);
    $msg = trim($input['msg'] ?? '');
    if (mb_strlen($msg) > 80) { $msg = mb_substr($msg, 0, 80); }
    $count = 0;
    foreach ($targets as $uid) {
        notify_push($uid, '📨 房间邀请', $me['name'] . ' 邀请你加入「' . $room['name'] . '」' . ($msg !== '' ? '：' . $msg : ''), 'invite',
            ['label' => $locked ? '输入密码加入' : '加入房间', 'view' => 'joinroom', 'room' => $roomId],
            ['room_id' => $roomId, 'room_name' => $room['name'], 'locked' => $locked, 'from_id' => $me['id'], 'from_name' => $me['name']]
        );
        $count++;
    }
    echo json_encode(['success' => true, 'sent' => $count, 'message' => '已向 ' . $count . ' 位好友发送邀请']);
}