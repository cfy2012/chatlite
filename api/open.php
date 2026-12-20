<?php
/**
 * ChatLite Open API v1
 * 供其它项目通过 Bearer Token 接入：查询房间/消息、发消息、创建频道等。
 * 认证：Authorization: Bearer cl_xxx  或  X-API-Key: cl_xxx
 * 文档与令牌管理在应用内「我 → 开放 API」。
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowOrigins = array_filter(array_map('trim', explode(',', getenv('CHATLITE_API_ORIGINS') ?: '*')));
if ($origin !== '' && (in_array('*', $allowOrigins, true) || in_array($origin, $allowOrigins, true))) {
    header('Access-Control-Allow-Origin: ' . (in_array('*', $allowOrigins, true) ? '*' : $origin));
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, X-API-Key');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Max-Age: 600');
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

$action = (string)($_GET['action'] ?? '');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function api_out($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
function api_err($msg, $code = 400) { api_out(['ok' => false, 'error' => $msg], $code); }

// 公开健康检查
if ($action === 'ping') {
    api_out(['ok' => true, 'name' => 'ChatLite Open API', 'api_version' => '1.0', 'time' => time()]);
}

// 请求体大小限制（防大包 DoS）
$clen = intval($_SERVER['CONTENT_LENGTH'] ?? 0);
if ($clen > 65536) api_err('请求体过大（上限 64KB）', 413);

// ===== 认证 =====
$token = '';
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if ($auth === '' && function_exists('apache_request_headers')) {
    foreach (apache_request_headers() as $k => $v) if (strtolower($k) === 'authorization') $auth = $v;
}
if (preg_match('/^Bearer\s+(\S+)$/i', trim($auth), $m)) $token = $m[1];
if ($token === '') $token = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
if ($token === '' || !preg_match('/^cl_[a-f0-9]{48}$/', $token)) api_err('缺少或格式错误的 API 令牌', 401);

$tokens = read_json('api_tokens.json');
$tok = null;
$th = hash('sha256', $token);
foreach ($tokens as $t) {
    if (!empty($t['revoked'])) continue;
    if (hash_equals((string)($t['token_hash'] ?? ''), $th)) { $tok = $t; break; }
}
if (!$tok) api_err('令牌无效或已撤销', 401);

// 令牌对应用户必须仍然有效
$tokenUser = null;
foreach (read_json('users.json') as $u) {
    if (($u['id'] ?? '') === ($tok['user_id'] ?? '') && (int)($u['status'] ?? 1) === 1) { $tokenUser = $u; break; }
}
if (!$tokenUser) api_err('令牌所属账号不可用', 401);
$uid = $tokenUser['id'];
$urole = (int)($tokenUser['role'] ?? ROLE_USER);
$scopes = $tok['scopes'] ?? [];

// ===== 速率限制：每令牌 60 秒最多 120 次 =====
$rl = read_json('api_ratelimit.json');
if (!is_array($rl)) $rl = [];
$now = time();
foreach ($rl as $k => $v) if (($v['start'] ?? 0) < $now - 120) unset($rl[$k]);
$entry = $rl[$tok['id']] ?? ['start' => $now, 'count' => 0];
if ($entry['start'] < $now - 60) $entry = ['start' => $now, 'count' => 0];
$entry['count']++;
$rl[$tok['id']] = $entry;
write_json('api_ratelimit.json', $rl);
if ($entry['count'] > 120) {
    header('Retry-After: ' . max(1, 60 - ($now - $entry['start'])));
    api_err('请求过于频繁，请稍后再试', 429);
}

// 更新 last_used_at（避免每请求写盘：60 秒内只更新一次）
if (empty($tok['last_used_at']) || strtotime($tok['last_used_at']) < $now - 60) {
    foreach ($tokens as &$t) if (($t['id'] ?? '') === $tok['id']) { $t['last_used_at'] = date('Y-m-d H:i:s'); break; }
    unset($t);
    write_json('api_tokens.json', $tokens);
}

function api_require_scope($scopes, $need) {
    if (!in_array($need, $scopes, true)) api_err('令牌缺少 ' . $need . ' 权限', 403);
}
function api_audit($tok, $uid, $action, $ok, $code) {
    $log = read_json('api_audit.json');
    if (!is_array($log)) $log = [];
    array_unshift($log, [
        'ts' => time(),
        'token' => $tok['prefix'] ?? '',
        'token_id' => $tok['id'] ?? '',
        'user_id' => $uid,
        'action' => $action,
        'ok' => (bool)$ok,
        'code' => $code,
        'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
    ]);
    if (count($log) > 500) $log = array_slice($log, 0, 500);
    write_json('api_audit.json', $log);
}
function api_room_guard($room, $uid, $urole) {
    if (!chatlite_can_access_room($room, $uid, $urole)) api_err('无权访问该房间', 403);
}
function api_input() {
    $raw = file_get_contents('php://input');
    if ($raw === '' ) return [];
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}
function api_msg_out($m) {
    return [
        'id' => $m['id'] ?? '',
        'room' => $m['room'] ?? '',
        'user_id' => $m['user_id'] ?? '',
        'name' => $m['name'] ?? '',
        'type' => $m['type'] ?? 'text',
        'content' => $m['content'] ?? '',
        'time' => $m['time'] ?? '',
        'timestamp' => (int)($m['timestamp'] ?? 0),
        'recalled' => !empty($m['recalled']),
    ];
}

$code = 200;
try {
    switch ($action) {
        case 'me': {
            api_out(['ok' => true, 'user' => chatlite_public_user($tokenUser), 'token' => ['id' => $tok['id'], 'name' => $tok['name'] ?? '', 'scopes' => $scopes]]);
        }
        case 'rooms': {
            api_require_scope($scopes, 'read');
            $out = [];
            foreach (read_json('rooms.json') as $r) {
                $rid = $r['id'] ?? '';
                if ($rid === '' || !chatlite_can_access_room($rid, $uid, $urole)) continue;
                $out[] = [
                    'id' => $rid, 'name' => $r['name'] ?? '', 'desc' => $r['desc'] ?? '',
                    'locked' => !empty($r['password']), 'owner_id' => $r['owner_id'] ?? '',
                    'server_id' => $r['server_id'] ?? '', 'created_at' => $r['created_at'] ?? '',
                ];
            }
            api_out(['ok' => true, 'rooms' => $out]);
        }
        case 'servers': {
            api_require_scope($scopes, 'read');
            $out = [];
            foreach (chatlite_servers() as $s) {
                if (($s['owner_id'] ?? '') !== $uid && !in_array($uid, $s['members'] ?? [], true) && $urole > ROLE_ADMIN) continue;
                $chs = [];
                foreach (read_json('rooms.json') as $r) {
                    if (($r['server_id'] ?? '') === $s['id']) $chs[] = ['id' => $r['id'] ?? '', 'name' => $r['name'] ?? ''];
                }
                $out[] = ['id' => $s['id'], 'name' => $s['name'], 'desc' => $s['desc'] ?? '', 'owner_id' => $s['owner_id'] ?? '', 'channels' => $chs];
            }
            api_out(['ok' => true, 'servers' => $out]);
        }
        case 'messages': {
            api_require_scope($scopes, 'read');
            $room = trim((string)($_GET['room'] ?? ''));
            if ($room === '') api_err('缺少 room 参数');
            api_room_guard($room, $uid, $urole);
            $limit = max(1, min(100, intval($_GET['limit'] ?? 30)));
            $since = intval($_GET['since'] ?? 0);
            $msgs = [];
            foreach (read_json('messages.json') as $m) {
                if (($m['room'] ?? '') !== $room) continue;
                if ($since > 0 && (int)($m['timestamp'] ?? 0) <= $since) continue;
                $msgs[] = api_msg_out($m);
            }
            if ($since <= 0) $msgs = array_slice($msgs, -$limit);
            else $msgs = array_slice($msgs, 0, $limit);
            api_out(['ok' => true, 'room' => $room, 'messages' => $msgs, 'server_time' => time()]);
        }
        case 'send': {
            if ($method !== 'POST') api_err('请使用 POST', 405);
            api_require_scope($scopes, 'write');
            $in = api_input();
            $room = trim((string)($in['room'] ?? ''));
            $content = trim((string)($in['content'] ?? ''));
            if ($room === '') api_err('缺少 room 参数');
            api_room_guard($room, $uid, $urole);
            if ($content === '') api_err('消息内容不能为空');
            if (mb_strlen($content) > 2000) api_err('消息过长（最多 2000 字）');
            // 禁言检查（管理员及以上豁免）
            if ($urole > ROLE_ADMIN) {
                $mutes = read_json('mutes.json');
                $exp = $mutes[$room][$uid] ?? 0;
                if ($exp > time()) api_err('你已被禁言，无法发言', 403);
            }
            $messages = read_json('messages.json');
            $msg = [
                'id' => 'm_' . uniqid(),
                'user_id' => $uid,
                'name' => $tokenUser['name'] ?? '',
                'avatar' => $tokenUser['avatar'] ?? '',
                'role' => $urole,
                'room' => $room,
                'type' => 'text',
                'content' => $content,
                'time' => date('Y-m-d H:i:s'),
                'timestamp' => time(),
                'via' => 'api',
            ];
            $messages[] = $msg;
            if ($room !== 'lobby') {
                $roomMsgs = array_values(array_filter($messages, fn($m) => ($m['room'] ?? '') === $room));
                if (count($roomMsgs) > 100) {
                    $keepIds = [];
                    foreach (array_slice($roomMsgs, -100) as $k) $keepIds[$k['id']] = true;
                    $messages = array_values(array_filter($messages, fn($m) => ($m['room'] ?? '') !== $room || isset($keepIds[$m['id']])));
                }
            } elseif (count($messages) > 2000) {
                $messages = array_slice($messages, -2000);
            }
            write_json('messages.json', $messages);
            api_audit($tok, $uid, 'send', true, 200);
            api_out(['ok' => true, 'message' => api_msg_out($msg)]);
        }
        case 'create_channel': {
            if ($method !== 'POST') api_err('请使用 POST', 405);
            api_require_scope($scopes, 'write');
            $in = api_input();
            $name = trim((string)($in['name'] ?? ''));
            $desc = trim((string)($in['desc'] ?? ''));
            $sid = trim((string)($in['server_id'] ?? ''));
            if ($name === '' || mb_strlen($name) > 20) api_err('频道名需为 1~20 个字符');
            $servers = chatlite_servers();
            $srv = null;
            if ($sid !== '') {
                $srv = chatlite_server_find($sid);
                if (!$srv) api_err('服务器不存在', 404);
                if (!chatlite_user_can_manage_server($srv, $uid, $urole)) api_err('无权在该服务器创建频道', 403);
            } else {
                $srv = [
                    'id' => 'srv_' . bin2hex(random_bytes(5)),
                    'name' => $name, 'desc' => $desc,
                    'owner_id' => $uid, 'owner_name' => $tokenUser['name'] ?? '',
                    'members' => [$uid], 'invite_code' => bin2hex(random_bytes(4)),
                    'created_at' => date('Y-m-d H:i:s'),
                ];
                $servers[] = $srv;
                write_json('servers.json', $servers);
            }
            $rooms = read_json('rooms.json');
            $cnt = 0;
            foreach ($rooms as $r) if (($r['server_id'] ?? '') === $srv['id']) $cnt++;
            if ($cnt >= 20) api_err('每个服务器最多 20 个频道');
            $rid = 'room_' . bin2hex(random_bytes(5));
            $room = [
                'id' => $rid, 'name' => $name, 'desc' => $desc, 'password' => '',
                'owner_id' => $uid, 'owner_name' => $tokenUser['name'] ?? '',
                'server_id' => $srv['id'], 'created_at' => date('Y-m-d H:i:s'),
            ];
            $rooms[] = $room;
            write_json('rooms.json', $rooms);
            api_audit($tok, $uid, 'create_channel', true, 200);
            api_out(['ok' => true, 'room' => ['id' => $rid, 'name' => $name, 'server_id' => $srv['id']]]);
        }
        default:
            api_err('未知操作，可用：ping / me / rooms / servers / messages / send / create_channel', 404);
    }
} catch (Throwable $e) {
    api_audit($tok, $uid, $action, false, 500);
    api_err('服务器内部错误', 500);
}