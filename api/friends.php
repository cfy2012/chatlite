<?php
/**
 * 好友 API - 申请/同意/拒绝/解除/搜索
 * data/friends.json    好友关系（无向 pair 数组）
 * data/friend_req.json 好友申请记录
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'apply':      apply_friend(); break;   // 主动申请加好友
    case 'list_apply': list_apply(); break;     // 我收到的申请
    case 'list_sent':  list_sent(); break;      // 我发出的申请
    case 'accept':     accept_req(); break;     // 同意申请
    case 'reject':     reject_req(); break;     // 拒绝申请
    case 'remove':     remove_friend(); break;  // 解除好友
    case 'list':       list_friends(); break;   // 我的好友
    case 'search':     search_users(); break;   // 搜索用户
    default:           echo json_encode(['error' => '未知操作']); break;
}

function me() { return $_SESSION['user']; }

function is_friend($a, $b) {
    $pairs = read_json('friends.json');
    foreach ($pairs as $p) {
        if (($p[0] === $a && $p[1] === $b) || ($p[0] === $b && $p[1] === $a)) return true;
    }
    return false;
}
function add_pair($a, $b) {
    $pairs = read_json('friends.json');
    $pairs[] = [$a, $b];
    write_json('friends.json', $pairs);
}

// 主动申请加好友
function apply_friend() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $to_id = trim($input['to'] ?? '');
    $msg = trim($input['msg'] ?? '');
    $user = me();
    if ($to_id === '' || $to_id === $user['id']) { echo json_encode(['error' => '无效的目标用户']); return; }
    if (mb_strlen($msg) > 100) { echo json_encode(['error' => '留言过长（100 字）']); return; }
    $users = read_json('users.json');
    $target = null;
    foreach ($users as $u) if ($u['id'] === $to_id) { $target = $u; break; }
    if (!$target) { echo json_encode(['error' => '用户不存在']); return; }
    if (is_friend($user['id'], $to_id)) { echo json_encode(['error' => '你们已经是好友了']); return; }

    $reqs = read_json('friend_req.json');
    // 不能重复申请（对方 pending 或我 pending）
    foreach ($reqs as $r) {
        if ($r['status'] === 'pending' &&
            (($r['from'] === $user['id'] && $r['to'] === $to_id) || ($r['from'] === $to_id && $r['to'] === $user['id']))) {
            echo json_encode(['error' => '已有一笔待处理的申请']);
            return;
        }
    }
    $reqs[] = [
        'id' => 'fr_' . uniqid(),
        'from' => $user['id'],
        'from_name' => $user['name'],
        'to' => $to_id,
        'msg' => $msg,
        'time' => date('Y-m-d H:i:s'),
        'status' => 'pending',
        'reply_time' => ''
    ];
    write_json('friend_req.json', $reqs);
    notify_push($to_id, '👥 新的好友申请', $user['name'] . ' 想加你为好友' . ($msg !== '' ? '：' . $msg : ''), 'friend', ['label' => '去处理', 'view' => 'contacts']);
    echo json_encode(['success' => true, 'message' => '好友申请已发送']);
}

// 我收到的 pending 申请
function list_apply() {
    $user = me();
    $reqs = read_json('friend_req.json');
    $out = [];
    foreach ($reqs as $r) {
        if ($r['to'] === $user['id'] && $r['status'] === 'pending') {
            $out[] = [
                'id' => $r['id'],
                'from' => $r['from'],
                'from_name' => $r['from_name'],
                'msg' => $r['msg'],
                'time' => $r['time']
            ];
        }
    }
    $out = array_reverse($out);
    echo json_encode(['applies' => $out]);
}

// 我发出的申请
function list_sent() {
    $user = me();
    $reqs = read_json('friend_req.json');
    $out = [];
    foreach ($reqs as $r) {
        if ($r['from'] === $user['id']) {
            $out[] = [
                'id' => $r['id'],
                'to' => $r['to'],
                'msg' => $r['msg'],
                'time' => $r['time'],
                'status' => $r['status']
            ];
        }
    }
    $out = array_reverse($out);
    echo json_encode(['sent' => $out]);
}

// 同意申请
function accept_req() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = trim($input['id'] ?? '');
    $user = me();
    $reqs = read_json('friend_req.json');
    $found = false;
    foreach ($reqs as &$r) {
        if ($r['id'] === $id && $r['to'] === $user['id'] && $r['status'] === 'pending') {
            $r['status'] = 'accepted';
            $r['reply_time'] = date('Y-m-d H:i:s');
            $found = true;
            break;
        }
    }
    unset($r);
    if (!$found) { echo json_encode(['error' => '申请不存在或已处理']); return; }
    // 建立好友关系
    foreach ($reqs as $r) if ($r['id'] === $id) { $from = $r['from']; break; }
    if (!is_friend($user['id'], $from)) add_pair($user['id'], $from);
    write_json('friend_req.json', $reqs);
    if ($from) {
        notify_push($from, '✅ 好友申请已通过', $user['name'] . ' 同意了你的好友申请，现在可以私聊了', 'friend', ['label' => '去私聊', 'view' => 'contacts']);
    }
    echo json_encode(['success' => true, 'message' => '已同意，你们现在成为好友']);
}

// 拒绝申请
function reject_req() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = trim($input['id'] ?? '');
    $user = me();
    $reqs = read_json('friend_req.json');
    $found = false;
    foreach ($reqs as &$r) {
        if ($r['id'] === $id && $r['to'] === $user['id'] && $r['status'] === 'pending') {
            $r['status'] = 'rejected';
            $r['reply_time'] = date('Y-m-d H:i:s');
            $found = true;
            break;
        }
    }
    unset($r);
    if (!$found) { echo json_encode(['error' => '申请不存在或已处理']); return; }
    write_json('friend_req.json', $reqs);
    echo json_encode(['success' => true, 'message' => '已拒绝']);
}

// 解除好友
function remove_friend() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $uid = trim($input['uid'] ?? '');
    $user = me();
    $pairs = read_json('friends.json');
    $new = [];
    foreach ($pairs as $p) {
        if (($p[0] === $user['id'] && $p[1] === $uid) || ($p[0] === $uid && $p[1] === $user['id'])) continue;
        $new[] = $p;
    }
    write_json('friends.json', $new);
    echo json_encode(['success' => true]);
}

// 我的好友列表（带用户信息）
function list_friends() {
    $user = me();
    $pairs = read_json('friends.json');
    $users = read_json('users.json');
    $ids = [];
    foreach ($pairs as $p) {
        if ($p[0] === $user['id']) $ids[] = $p[1];
        else if ($p[1] === $user['id']) $ids[] = $p[0];
    }
    $out = [];
    foreach ($users as $u) {
        if (in_array($u['id'], $ids)) {
            $out[] = [
                'id' => $u['id'],
                'name' => $u['name'],
                'code' => $u['code'] ?? '',
                'avatar' => $u['avatar'] ?? '',
                'role' => $u['role'] ?? 4
            ];
        }
    }
    echo json_encode(['friends' => $out]);
}

// 搜索用户（按昵称或用户编码，排除自己和已加好友）
function search_users() {
    $q = trim($_GET['q'] ?? '');
    $user = me();
    $users = read_json('users.json');
    $out = [];
    $qq = mb_strtolower($q);
    foreach ($users as $u) {
        if ($u['id'] === $user['id']) continue;
        if (is_friend($user['id'], $u['id'])) continue;
        // 空查询：列出全部可加用户；有查询：按昵称/好友号过滤
        if ($qq !== '') {
            $name = mb_strtolower($u['name'] ?? '');
            $code = mb_strtolower($u['code'] ?? '');
            if (strpos($name, $qq) === false && strpos($code, $qq) === false) continue;
        }
            $out[] = [
                'id' => $u['id'],
                'name' => $u['name'],
                'code' => $u['code'] ?? '',
                'avatar' => $u['avatar'] ?? '',
                'role' => $u['role'] ?? 4
            ];
    }
    $out = array_slice($out, 0, 20);
    echo json_encode(['users' => $out]);
}
