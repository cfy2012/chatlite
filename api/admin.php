<?php
/**
 * 管理 API - 用户管理/系统管理
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_role(ROLE_ADMIN);

$action = $_GET['action'] ?? $_POST['action'] ?? '';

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
    $reason = trim((string)($input['reason'] ?? '管理员发放'));
    if ($uid === '') { echo json_encode(['error' => '请选择用户']); return; }
    if ($amount < 1 || $amount > 100000) { echo json_encode(['error' => '发放金额需在 1~100000 金币之间']); return; }
    if (mb_strlen($reason) > 40) $reason = mb_substr($reason, 0, 40);
    $found = false;
    foreach (read_json('users.json') as $u) if (($u['id'] ?? '') === $uid) { $found = true; break; }
    if (!$found) { echo json_encode(['error' => '用户不存在']); return; }
    $w = chatlite_econ_add($uid, $amount, '管理员发放：' . ($reason ?: '活动奖励'));
    echo json_encode(['success' => true, 'coins' => intval($w['coins'])], JSON_UNESCAPED_UNICODE);
}

function list_users() {
    $users = read_json('users.json');
    $result = [];
    foreach ($users as $u) {
        unset($u['code_hash']);
        $result[] = $u;
    }
    echo json_encode(['users' => $result]);
}

function update_role() {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = $input['user_id'] ?? '';
    $new_role = intval($input['role'] ?? ROLE_USER);

    if ($_SESSION['user']['role'] !== ROLE_SUPER) {
        echo json_encode(['error' => '仅超级管理员可修改角色']);
        return;
    }

    $users = read_json('users.json');
    foreach ($users as &$u) {
        if ($u['id'] === $user_id) {
            $u['role'] = $new_role;
            break;
        }
    }
    write_json('users.json', $users);
    echo json_encode(['success' => true]);
}

function toggle_user() {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = $input['user_id'] ?? '';

    $users = read_json('users.json');
    foreach ($users as &$u) {
        if ($u['id'] === $user_id) {
            $u['status'] = $u['status'] ? 0 : 1;
            break;
        }
    }
    write_json('users.json', $users);
    echo json_encode(['success' => true]);
}

function delete_user() {
    $input = json_decode(file_get_contents('php://input'), true);
    $user_id = $input['user_id'] ?? '';

    if ($_SESSION['user']['role'] !== ROLE_SUPER) {
        echo json_encode(['error' => '仅超级管理员可删除用户']);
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

    // 权限：房间公告 = 群主 / 管理员 / 超管；大厅公告 = 仅管理员
    $rooms = read_json('rooms.json');
    $is_owner = false;
    foreach ($rooms as $r) {
        if (($r['id'] ?? '') === $room && ($r['owner_id'] ?? '') === ($_SESSION['user']['id'] ?? '')) { $is_owner = true; break; }
    }
    $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $is_admin = ($role <= ROLE_ADMIN);
    if (!$is_owner && !$is_admin) {
        echo json_encode(['error' => '仅群主/管理员可修改公告']);
        return;
    }
    if ($room === 'lobby' && !$is_admin) {
        echo json_encode(['error' => '仅管理员可修改大厅公告']);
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
    if ($role === ROLE_SUPER && $_SESSION['user']['role'] !== ROLE_SUPER) {
        echo json_encode(['error' => '仅超级管理员可创建超级管理员']);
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
    if ($_SESSION['user']['role'] !== ROLE_SUPER) {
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