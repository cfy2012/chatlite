<?php
/**
 * 管理 API - 用户管理/系统管理
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_role(ROLE_ADMIN);

function admin_is_super() {
    return intval($_SESSION['user']['role'] ?? ROLE_USER) === ROLE_SUPER;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// 权限分层：超级管理员 = 系统管理（删除/导入/房间/活动/存储等）；管理员 = 仅用户与积分管理
$super_only_actions = [
    'update_role', 'delete_user', 'add_room', 'set_room_pwd', 'clear_all', 'export', 'import',
    'storage_tree', 'storage_clear_room', 'storage_delete_room', 'main_server_get', 'main_server_save', 'logs'
];
if (in_array($action, $super_only_actions, true) && !admin_is_super()) {
    http_response_code(403);
    echo json_encode(['error' => '仅超级管理员可执行该操作', 'code' => 'super_only'], JSON_UNESCAPED_UNICODE);
    exit;
}

switch ($action) {
    case 'users':        list_users(); break;
    case 'update_role':  update_role(); break;
    case 'toggle_user':  toggle_user(); break;
    case 'delete_user':  delete_user(); break;
    case 'add_room':     add_room(); break;
    case 'set_room_pwd': set_room_pwd(); break;
    case 'create_user':  create_user(); break;
    case 'set_notice':   set_notice(); break;
    case 'clear_all':    clear_all(); break;
    case 'export':       export_data(); break;
    case 'import':       import_data(); break;
    case 'stats':        stats(); break;
    case 'logs':         logs(); break;
    case 'economy_list': economy_list(); break;
    case 'economy_grant': economy_grant(); break;
    case 'storage_tree': storage_tree(); break;
    case 'storage_clear_room': storage_clear_room(); break;
    case 'storage_delete_room': storage_delete_room(); break;
    case 'main_server_get': main_server_get(); break;
    case 'main_server_save': main_server_save(); break;
    default:             echo json_encode(['error' => '未知操作']); break;
}

function economy_list() {
    $users = read_json('users.json');
    $out = [];
    foreach ($users as $u) {
        $w = chatlite_econ_wallet($u['id'] ?? '');
        $out[] = [
            'id' => $u['id'] ?? '', 'name' => $u['name'] ?? '', 'code' => $u['code'] ?? '',
            'role' => $u['role'] ?? ROLE_USER, 'coins' => intval($w['coins']),
            'streak' => intval($w['streak'] ?? 0), 'extra_slots' => intval($w['extra_slots'] ?? 0),
            'vip_until' => intval($w['vip_until'] ?? 0),
        ];
    }
    usort($out, fn($a, $b) => $b['coins'] <=> $a['coins']);
    echo json_encode(['users' => $out], JSON_UNESCAPED_UNICODE);
}
function economy_grant() {
    $input = json_decode(file_get_contents('php://input'), true);
    $uid = trim((string)($input['user_id'] ?? ''));
    $amount = intval($input['amount'] ?? 0);
    $isDeduct = $amount < 0;
    $absAmount = abs($amount);
    $reason = trim((string)($input['reason'] ?? ($isDeduct ? '管理员扣除' : '管理员发放')));
    if ($uid === '') { echo json_encode(['error' => '请选择用户'], JSON_UNESCAPED_UNICODE); return; }
    if ($absAmount < 1 || $absAmount > 100000) { echo json_encode(['error' => '积分数量需在 1~100000 之间'], JSON_UNESCAPED_UNICODE); return; }
    if (mb_strlen($reason) > 40) $reason = mb_substr($reason, 0, 40);
    $target = null;
    foreach (read_json('users.json') as $u) if (($u['id'] ?? '') === $uid) { $target = $u; break; }
    if (!$target) { echo json_encode(['error' => '用户不存在'], JSON_UNESCAPED_UNICODE); return; }
    if (!admin_is_super() && intval($target['role'] ?? ROLE_USER) <= ROLE_ADMIN) {
        echo json_encode(['error' => '管理员只能调整版主及以下用户的积分'], JSON_UNESCAPED_UNICODE);
        return;
    }
    $cur = chatlite_econ_wallet($uid);
    if ($isDeduct) {
        if (intval($cur['coins']) < $absAmount) {
            echo json_encode(['error' => '该用户当前只有 ' . intval($cur['coins']) . ' 积分，最多扣除 ' . intval($cur['coins']) . ' 积分'], JSON_UNESCAPED_UNICODE);
            return;
        }
        $w = chatlite_econ_add($uid, -$absAmount, '管理员扣除：' . ($reason ?: '违规处罚'));
    } else {
        $w = chatlite_econ_add($uid, $absAmount, '管理员发放：' . ($reason ?: '活动奖励'));
    }
    echo json_encode(['success' => true, 'coins' => intval($w['coins']), 'delta' => $isDeduct ? -$absAmount : $absAmount, 'mode' => $isDeduct ? 'deduct' : 'grant'], JSON_UNESCAPED_UNICODE);
}

function list_users() {
    $users = read_json('users.json');
    $econ = chatlite_econ_raw();
    $result = [];
    foreach ($users as $u) {
        unset($u['code_hash']);
        $uid = $u['id'] ?? '';
        $w = $econ['wallets'][$uid] ?? chatlite_econ_default_wallet();
        $u['coins'] = intval($w['coins'] ?? 100);
        $result[] = $u;
    }
    echo json_encode(['users' => $result]);
}

function update_role() {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = $input['user_id'] ?? '';
    $new_role = intval($input['role'] ?? ROLE_USER);

    if (!admin_is_super()) {
        echo json_encode(['error' => '仅超级管理员可修改角色'], JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($new_role < ROLE_SUPER || $new_role > ROLE_GUEST) {
        echo json_encode(['error' => '角色无效'], JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($user_id === ($_SESSION['user']['id'] ?? '')) {
        echo json_encode(['error' => '不能修改自己的角色'], JSON_UNESCAPED_UNICODE);
        return;
    }

    $users = read_json('users.json');
    foreach ($users as &$u) {
        if ($u['id'] === $user_id) {
            $u['role'] = $new_role;
            break;
        }
    }
    unset($u);
    write_json('users.json', $users);
    echo json_encode(['success' => true]);
}

function toggle_user() {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = $input['user_id'] ?? '';

    if ($user_id === ($_SESSION['user']['id'] ?? '')) {
        echo json_encode(['error' => '不能禁用/启用自己的账号'], JSON_UNESCAPED_UNICODE);
        return;
    }
    $users = read_json('users.json');
    $target = null;
    foreach ($users as $idx => $u) {
        if (($u['id'] ?? '') === $user_id) { $target = $u; $targetIdx = $idx; break; }
    }
    if (!$target) { echo json_encode(['error' => '用户不存在'], JSON_UNESCAPED_UNICODE); return; }
    if (!admin_is_super() && intval($target['role'] ?? ROLE_USER) <= ROLE_ADMIN) {
        echo json_encode(['error' => '管理员只能管理版主及以下用户'], JSON_UNESCAPED_UNICODE);
        return;
    }
    $users[$targetIdx]['status'] = empty($target['status']) ? 1 : 0;
    write_json('users.json', $users);
    echo json_encode(['success' => true, 'status' => $users[$targetIdx]['status']]);
}

function delete_user() {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = $input['user_id'] ?? '';

    if (!admin_is_super()) {
        echo json_encode(['error' => '仅超级管理员可删除用户'], JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($user_id === ($_SESSION['user']['id'] ?? '')) {
        echo json_encode(['error' => '不能删除自己的账号'], JSON_UNESCAPED_UNICODE);
        return;
    }

    $users = read_json('users.json');
    $users = array_values(array_filter($users, function ($u) use ($user_id) { return $u['id'] !== $user_id; }));
    write_json('users.json', $users);
    echo json_encode(['success' => true]);
}

function add_room() {
    $input = json_decode(file_get_contents('php://input'), true);
    $name = trim($input['name'] ?? '');
    $password = trim($input['password'] ?? '');

    if (empty($name) || mb_strlen($name) > 20) {
        echo json_encode(['error' => '房间名 1-20 字符']);
        return;
    }

    $rooms = read_json('rooms.json');
    $rooms[] = [
        'id' => 'room_' . uniqid(),
        'name' => $name,
        'password' => $password,
        'created_at' => date('Y-m-d H:i:s')
    ];
    write_json('rooms.json', $rooms);
    echo json_encode(['success' => true, 'rooms' => $rooms]);
}

// 设置/更新群公告（管理员及以上）
function set_notice() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim($input['room'] ?? '');
    $content = trim($input['content'] ?? '');
    if ($room === '') { echo json_encode(['error' => '缺少 room']); return; }

    // 权限：房间公告 = 群主 / 超管；大厅公告 = 仅超管
    $rooms = read_json('rooms.json');
    $is_owner = false;
    foreach ($rooms as $r) {
        if (($r['id'] ?? '') === $room && ($r['owner_id'] ?? '') === ($_SESSION['user']['id'] ?? '')) { $is_owner = true; break; }
    }
    $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $is_admin = ($role === ROLE_SUPER);
    if (!$is_owner && !$is_admin) {
        echo json_encode(['error' => '仅群主/超级管理员可修改公告'], JSON_UNESCAPED_UNICODE);
        return;
    }
    if ($room === 'lobby' && !$is_admin) {
        echo json_encode(['error' => '仅超级管理员可修改大厅公告'], JSON_UNESCAPED_UNICODE);
        return;
    }

    if (mb_strlen($content) > 500) { echo json_encode(['error' => '公告内容过长（500 字以内）']); return; }
    $notices = read_json('notices.json');
    $found = false;
    foreach ($notices as &$n) {
        if (($n['room_id'] ?? '') === $room) {
            $n['content'] = $content;
            $n['updated_at'] = date('Y-m-d H:i:s');
            $n['updated_by'] = $_SESSION['user']['name'] ?? '';
            $found = true;
            break;
        }
    }
    unset($n);
    if (!$found) {
        $notices[] = [
            'room_id' => $room,
            'content' => $content,
            'updated_at' => date('Y-m-d H:i:s'),
            'updated_by' => $_SESSION['user']['name'] ?? ''
        ];
    }
    write_json('notices.json', $notices);
    echo json_encode(['success' => true, 'notice' => end($notices)]);
}

function stats() {
    $users = read_json('users.json');
    $messages = read_json('messages.json');
    $rooms = read_json('rooms.json');

    $today = date('Y-m-d');
    $today_msg = 0;
    foreach ($messages as $m) {
        if (isset($m['time']) && strpos($m['time'], $today) === 0) $today_msg++;
    }
    $banned = 0;
    foreach ($users as $u) {
        if (empty($u['status'])) $banned++;
    }

    $data_size = 0;
    foreach (glob(DATA_DIR . '/*.json') as $f) $data_size += filesize($f);

    echo json_encode([
        'user_count' => count($users),
        'msg_count' => count($messages),
        'today_msg' => $today_msg,
        'room_count' => count($rooms),
        'banned_count' => $banned,
        'data_size_bytes' => $data_size,
        'data_size_unit' => $data_size < 1024 ? 'B' : ($data_size < 1048576 ? 'KB' : 'MB'),
        'data_limit_mb' => round(MAX_DATA_SIZE / 1024 / 1024, 1)
    ]);
}

function logs() {
    $logs = read_json('login_log.json');
    $logs = array_reverse($logs);
    $limit = (int)($_GET['limit'] ?? 10);
    if (!in_array($limit, [10, 20, 30, 40, 50], true)) $limit = 10;
    $logs = array_slice($logs, 0, $limit);
    echo json_encode(['logs' => $logs, 'limit' => $limit]);
}

// 管理员创建用户
function create_user() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $name = trim($input['name'] ?? '');
    $email = trim(strtolower($input['email'] ?? ''));
    $role = intval($input['role'] ?? ROLE_USER);
    $code = trim($input['code'] ?? '');

    if (empty($name) || mb_strlen($name) > 20) {
        echo json_encode(['error' => '昵称长度 1-20 个字符']);
        return;
    }
    if (!preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $email)) {
        echo json_encode(['error' => '邮箱格式不正确']);
        return;
    }
    if (get_user('email', $email)) {
        echo json_encode(['error' => '该邮箱已存在']);
        return;
    }
    if ($role < ROLE_SUPER || $role > ROLE_GUEST) {
        echo json_encode(['error' => '角色无效']);
        return;
    }
    if ($role === ROLE_SUPER && !admin_is_super()) {
        echo json_encode(['error' => '仅超级管理员可创建超级管理员']);
        return;
    }
    if (!admin_is_super() && $role < ROLE_MOD) {
        echo json_encode(['error' => '管理员只能创建版主及以下角色']);
        return;
    }
    if (empty($code)) {
        $code = strtoupper(substr(md5($email . time()), 0, 8));
    } else {
        $code = strtoupper($code);
        if (get_user('code', $code)) {
            echo json_encode(['error' => '该用户编码已存在']);
            return;
        }
    }

    $user_id = 'u_' . uniqid();
    $new_user = [
        'id' => $user_id,
        'code' => $code,
        'code_hash' => user_code_hash($code),
        'name' => $name,
        'email' => $email,
        'avatar' => '',
        'role' => $role,
        'created_at' => date('Y-m-d H:i:s'),
        'status' => 1
    ];
    $users = read_json('users.json');
    $users[] = $new_user;
    write_json('users.json', $users);

    unset($new_user['code_hash']);
    echo json_encode(['success' => true, 'user' => $new_user, 'message' => '创建成功！用户编码：' . $code]);
}

// 设置/重置房间密码（空字符串表示取消密码锁）
function set_room_pwd() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $room = trim($input['room'] ?? '');
    $password = trim($input['password'] ?? '');

    $rooms = read_json('rooms.json');
    $found = false;
    foreach ($rooms as &$r) {
        if (($r['id'] ?? '') === $room) { $r['password'] = $password; $found = true; break; }
    }
    if (!$found) { echo json_encode(['error' => '房间不存在']); return; }
    write_json('rooms.json', $rooms);
    echo json_encode(['success' => true, 'locked' => !empty($password)]);
}

// 清空所有数据（仅超级管理员，需前端反复确认）
function clear_all() {
    if (!admin_is_super()) {
        echo json_encode(['error' => '仅超级管理员可执行清空操作']);
        return;
    }
    // 重建默认超级管理员（不依赖 init_data 的 file_exists 判断，因为下面已先写过空文件）
    $default_admin = [
        'id' => 'admin_001',
        'code' => 'ADMIN001',
        'code_hash' => user_code_hash('ADMIN001'),
        'name' => '超级管理员',
        'email' => '',
        'avatar' => '',
        'role' => ROLE_SUPER,
        'created_at' => date('Y-m-d H:i:s'),
        'status' => 1
    ];
    write_json('users.json', [$default_admin]);
    write_json('messages.json', []);
    write_json('rooms.json', [['id' => 'lobby', 'name' => '大厅', 'password' => '', 'created_at' => date('Y-m-d H:i:s')]]);
    write_json('login_log.json', []);
    echo json_encode(['success' => true, 'message' => '所有数据已清空并重置，默认管理员编码：ADMIN001']);
}

// 导出全部数据为 JSON 文件
function export_data() {
    $data = [
        'app' => 'ChatLite',
        'version' => 1,
        'exported_at' => date('Y-m-d H:i:s'),
        'users' => read_json('users.json'),
        'rooms' => read_json('rooms.json'),
        'messages' => read_json('messages.json'),
        'login_log' => read_json('login_log.json')
    ];
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="chatlite_backup_' . date('Ymd_His') . '.json"');
    echo $json;
    exit;
}

// 从 JSON 备份文件导入数据
function import_data() {
    if (empty($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['error' => '未收到有效的备份文件']);
        return;
    }
    $content = file_get_contents($_FILES['file']['tmp_name']);
    $data = json_decode($content, true);
    if (!is_array($data)) {
        echo json_encode(['error' => '备份文件解析失败']);
        return;
    }
    foreach (['users', 'rooms', 'messages', 'login_log'] as $k) {
        if (!isset($data[$k]) || !is_array($data[$k])) {
            echo json_encode(['error' => '备份文件缺少 ' . $k . ' 数据']);
            return;
        }
    }
    write_json('users.json', $data['users']);
    write_json('rooms.json', $data['rooms']);
    write_json('messages.json', $data['messages']);
    write_json('login_log.json', $data['login_log']);
    echo json_encode(['success' => true, 'message' => '导入成功，请重新登录以刷新会话']);
}

// ============================================================
// build v: 服务器存储分级管理
// 主服务器（含系统大厅） => 用户社区 / 直接用户服务器 => 服务器频道（群聊） / 主服务器下用户群聊
// ============================================================
function storage_fmt_bytes($b) {
    $b = intval($b);
    if ($b < 1024) return $b . ' B';
    if ($b < 1048576) return round($b / 1024, 1) . ' KB';
    return round($b / 1048576, 2) . ' MB';
}
function storage_room_node($r, $stats) {
    $id = (string)($r['id'] ?? '');
    $st = $stats[$id] ?? ['count' => 0, 'bytes' => 0, 'last_ts' => 0, 'last_time' => ''];
    return [
        'id' => $id,
        'name' => (string)($r['name'] ?? $id),
        'owner_id' => (string)($r['owner_id'] ?? ''),
        'owner_name' => (string)($r['owner_name'] ?? ''),
        'locked' => !empty($r['password']),
        'is_lobby' => $id === 'lobby',
        'server_id' => (string)($r['server_id'] ?? ''),
        'created_at' => (string)($r['created_at'] ?? ''),
        'msg_count' => intval($st['count']),
        'bytes' => intval($st['bytes']),
        'bytes_fmt' => storage_fmt_bytes($st['bytes']),
        'last_time' => (string)$st['last_time'],
        'last_ts' => intval($st['last_ts']),
    ];
}
function storage_tree() {
    $rooms = read_json('rooms.json');
    if (!is_array($rooms)) $rooms = [];
    $messages = read_json('messages.json');
    if (!is_array($messages)) $messages = [];
    $servers = chatlite_servers();
    $coms = read_json('communities.json');
    if (!is_array($coms)) $coms = [];

    // 按房间统计消息数 / 估算占用字节 / 最后消息时间
    $stats = [];
    foreach ($messages as $m) {
        $rid = (string)($m['room'] ?? '');
        if ($rid === '') continue;
        if (!isset($stats[$rid])) $stats[$rid] = ['count' => 0, 'bytes' => 0, 'last_ts' => 0, 'last_time' => ''];
        $stats[$rid]['count']++;
        $stats[$rid]['bytes'] += strlen(json_encode($m, JSON_UNESCAPED_UNICODE));
        $ts = intval($m['timestamp'] ?? 0);
        if ($ts >= $stats[$rid]['last_ts']) {
            $stats[$rid]['last_ts'] = $ts;
            $stats[$rid]['last_time'] = (string)($m['time'] ?? ($ts ? date('Y-m-d H:i:s', $ts) : ''));
        }
    }

    $lobby = null;
    $directRooms = [];
    $channelsByServer = [];
    foreach ($rooms as $r) {
        $rid = (string)($r['id'] ?? '');
        if ($rid === '') continue;
        if ($rid === 'lobby') { $lobby = storage_room_node($r, $stats); continue; }
        $sid = (string)($r['server_id'] ?? '');
        $node = storage_room_node($r, $stats);
        if ($sid !== '') $channelsByServer[$sid][] = $node;
        else $directRooms[] = $node;
    }

    $serverNodes = [];
    foreach ($servers as $s) {
        $sid = (string)($s['id'] ?? '');
        if ($sid === '') continue;
        $chans = $channelsByServer[$sid] ?? [];
        $mc = 0; $mb = 0;
        foreach ($chans as $c) { $mc += $c['msg_count']; $mb += $c['bytes']; }
        $serverNodes[$sid] = [
            'id' => $sid,
            'name' => (string)($s['name'] ?? $sid),
            'desc' => (string)($s['desc'] ?? ''),
            'owner_id' => (string)($s['owner_id'] ?? ''),
            'owner_name' => (string)($s['owner_name'] ?? ''),
            'community_id' => (string)($s['community_id'] ?? ''),
            'community_name' => (string)($s['community_name'] ?? ''),
            'member_count' => count($s['members'] ?? []),
            'created_at' => (string)($s['created_at'] ?? ''),
            'channels' => $chans,
            'channel_count' => count($chans),
            'msg_count' => $mc,
            'bytes' => $mb,
            'bytes_fmt' => storage_fmt_bytes($mb),
        ];
    }

    // 社区 => 服务器 => 频道
    $communities = [];
    $usedServers = [];
    foreach ($coms as $c) {
        $cid = (string)($c['id'] ?? '');
        if ($cid === '') continue;
        $svs = [];
        $mc = 0; $mb = 0;
        foreach ($serverNodes as $sid => $sn) {
            if ($sn['community_id'] === $cid) { $svs[] = $sn; $usedServers[$sid] = true; $mc += $sn['msg_count']; $mb += $sn['bytes']; }
        }
        $communities[] = [
            'id' => $cid, 'name' => (string)($c['name'] ?? ''), 'desc' => (string)($c['desc'] ?? ''),
            'owner_name' => (string)($c['owner_name'] ?? ''), 'servers' => $svs,
            'server_count' => count($svs), 'msg_count' => $mc, 'bytes' => $mb, 'bytes_fmt' => storage_fmt_bytes($mb),
        ];
    }
    // 不属于任何社区（或社区已不存在）的用户服务器，直接挂在主服务器下
    $directServers = [];
    foreach ($serverNodes as $sid => $sn) {
        if (!empty($usedServers[$sid])) continue;
        $sn['community_id'] = '';
        $sn['community_name'] = '';
        $directServers[] = $sn;
    }

    $totRooms = 0; $totMsgs = 0; $totBytes = 0;
    $sumRooms = function ($list) use (&$totRooms, &$totMsgs, &$totBytes) {
        foreach ($list as $r) { $totRooms++; $totMsgs += $r['msg_count']; $totBytes += $r['bytes']; }
    };
    if ($lobby) $sumRooms([$lobby]);
    $sumRooms($directRooms);
    $sumSrv = function ($list) use (&$totRooms, &$totMsgs, &$totBytes, $sumRooms) {
        foreach ($list as $s) $sumRooms($s['channels']);
    };
    $sumSrv($directServers);
    foreach ($communities as $c) $sumSrv($c['servers']);

    $files = [];
    foreach (['messages.json', 'rooms.json', 'servers.json', 'communities.json', 'notifications.json', 'notices.json', 'economy.json'] as $f) {
        $p = DATA_DIR . '/' . $f;
        $files[] = ['name' => $f, 'exists' => is_file($p), 'bytes' => is_file($p) ? filesize($p) : 0, 'bytes_fmt' => storage_fmt_bytes(is_file($p) ? filesize($p) : 0)];
    }

    echo json_encode([
        'root' => [
            'name' => 'ChatLite 主服务器',
            'lobby' => $lobby,
            'direct_communities' => $communities,
            'direct_servers' => $directServers,
            'direct_rooms' => $directRooms,
        ],
        'totals' => [
            'communities' => count($communities),
            'servers' => count($serverNodes),
            'rooms' => $totRooms,
            'messages' => $totMsgs,
            'bytes' => $totBytes,
            'bytes_fmt' => storage_fmt_bytes($totBytes),
            'message_bytes_file' => is_file(DATA_DIR . '/messages.json') ? filesize(DATA_DIR . '/messages.json') : 0,
            'message_bytes_file_fmt' => storage_fmt_bytes(is_file(DATA_DIR . '/messages.json') ? filesize(DATA_DIR . '/messages.json') : 0),
        ],
        'files' => $files,
        'server_time' => time(),
    ], JSON_UNESCAPED_UNICODE);
}
function storage_cleanup_room_files($roomId) {
    $msgs = read_json('messages.json');
    $msgs = array_values(array_filter($msgs, fn($m) => ($m['room'] ?? '') !== $roomId));
    write_json('messages.json', $msgs);
    $notices = read_json('notices.json');
    $notices = array_values(array_filter($notices, fn($n) => ($n['room_id'] ?? '') !== $roomId));
    write_json('notices.json', $notices);
    foreach (['reads.json', 'mutes.json', 'typing.json'] as $f) {
        $d = read_json($f);
        if (is_array($d) && isset($d[$roomId])) { unset($d[$roomId]); write_json($f, $d); }
    }
}
function storage_clear_room() {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) $input = $_POST;
    $rid = trim((string)($input['room'] ?? ''));
    if ($rid === '') { echo json_encode(['error' => '缺少房间 ID']); return; }
    $rooms = read_json('rooms.json');
    $found = false;
    foreach ($rooms as $r) if (($r['id'] ?? '') === $rid) { $found = true; break; }
    if (!$found) { echo json_encode(['error' => '房间不存在']); return; }
    $msgs = read_json('messages.json');
    $before = count($msgs);
    $msgs = array_values(array_filter($msgs, fn($m) => ($m['room'] ?? '') !== $rid));
    write_json('messages.json', $msgs);
    echo json_encode(['success' => true, 'removed' => $before - count($msgs)], JSON_UNESCAPED_UNICODE);
}
function storage_delete_room() {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) $input = $_POST;
    $rid = trim((string)($input['room'] ?? ''));
    if ($rid === '' || $rid === 'lobby') { echo json_encode(['error' => '系统大厅不能删除']); return; }
    $rooms = read_json('rooms.json');
    $target = null;
    foreach ($rooms as $r) if (($r['id'] ?? '') === $rid) { $target = $r; break; }
    if (!$target) { echo json_encode(['error' => '房间不存在']); return; }
    if (!empty($target['server_id'])) { echo json_encode(['error' => '服务器频道请在服务器管理里删除，或直接解散整个服务器']); return; }
    $keep = array_values(array_filter($rooms, fn($r) => ($r['id'] ?? '') !== $rid));
    write_json('rooms.json', $keep);
    storage_cleanup_room_files($rid);
    echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
}

// ===== build x：主服务器设置（不可删除 / 大厅规则） =====
function main_server_get() {
    $s = chatlite_main_settings();
    $st = chatlite_lobby_stats();
    $users = read_json('users.json');
    $umap = [];
    foreach ($users as $u) $umap[$u['id'] ?? ''] = $u['name'] ?? '';
    $top = [];
    foreach (array_slice($st['today_by_user'], 0, 6, true) as $uid => $n) {
        $top[] = ['id' => $uid, 'name' => $umap[$uid] ?? $uid, 'count' => $n];
    }
    $rooms = read_json('rooms.json'); $servers = chatlite_servers(); $coms = chatlite_communities();
    echo json_encode([
        'settings' => $s,
        'stats' => [
            'lobby_messages' => $st['count'], 'lobby_today' => $st['today_count'],
            'lobby_bytes' => $st['bytes'], 'lobby_bytes_fmt' => storage_fmt_bytes($st['bytes']),
            'rooms' => count($rooms), 'servers' => count($servers), 'communities' => count($coms),
        ],
        'top_today' => $top,
        'locked' => ['root' => 'ChatLite 主服务器不可删除', 'lobby' => '系统大厅不可删除'],
    ], JSON_UNESCAPED_UNICODE);
}
function main_server_save() {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) $input = $_POST;
    $s = chatlite_main_settings_save($input);
    echo json_encode(['success' => true, 'settings' => $s], JSON_UNESCAPED_UNICODE);
}