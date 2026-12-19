<?php
/**
 * 废墟深空生存 —— 联机中继（替代原 ESP32 WebSocket）
 * 同域 JSON 文件存储，HTTP 轮询。身份取自 ChatLite 登录会话，不可伪造。
 * 功能：玩家位置/血量/氧气同步 + 游戏内聊天 + 加入/离开系统消息。
 * 世界为全员共享。
 */
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json; charset=utf-8');

define('WORLD_FILE', 'survival_world.json');
define('CHAT_FILE', 'survival_chat.json');
define('STALE_SEC', 15);    // 玩家无上报视为离线
define('CHAT_MAX', 80);     // 最多保留最近 80 条聊天
define('CHAT_TTL', 600);    // 聊天 10 分钟过期

function _load_world() { return read_json(WORLD_FILE); }
function _save_world($w) { write_json(WORLD_FILE, $w); }
function _load_chat()  { return read_json(CHAT_FILE); }
function _save_chat($c) { write_json(CHAT_FILE, $c); }
function _prune(&$w) {
    $now = time();
    foreach ($w as $uid => $p) {
        if (($p['ts'] ?? 0) && $now - $p['ts'] > STALE_SEC) unset($w[$uid]);
    }
}
function _prune_chat(&$c) {
    $now = time();
    $c = array_values(array_filter($c, function($m) use ($now) {
        return ($now - intval($m['ts'] ?? 0)) < CHAT_TTL;
    }));
    if (count($c) > CHAT_MAX) $c = array_slice($c, -CHAT_MAX);
}

$action = $_GET['action'] ?? '';

switch ($action) {
    case 'join':
    case 'tick':
        require_login();
        $u = $_SESSION['user'];
        $uid = $u['id'];
        $w = _load_world();
        _prune($w);
        $input = json_decode(file_get_contents('php://input'), true) ?: [];

        $entry = $w[$uid] ?? [];
        $entry['n']      = $u['name'] ?? '玩家';
        $entry['avatar'] = $u['avatar'] ?? '';
        if ($action === 'tick') {
            $entry['x']  = isset($input['x'])  ? (int)$input['x']  : ($entry['x'] ?? 0);
            $entry['y']  = isset($input['y'])  ? (int)$input['y']  : ($entry['y'] ?? 0);
            $entry['a']  = isset($input['a'])  ? (float)$input['a'] : ($entry['a'] ?? 0);
            $entry['hp'] = isset($input['hp']) ? (int)$input['hp'] : ($entry['hp'] ?? 100);
            $entry['oxy']= isset($input['oxy'])? (int)$input['oxy']: ($entry['oxy'] ?? 100);
        }
        $entry['ts'] = time();
        $w[$uid] = $entry;
        _prune($w);
        _save_world($w);

        $chat = _load_chat();
        _prune_chat($chat);
        _save_chat($chat);

        $others = [];
        foreach ($w as $id => $p) {
            if ($id === $uid) continue;
            $others[$id] = $p;
        }
        echo json_encode([
            'ok'      => 1,
            'pid'     => $uid,
            'players' => $others,
            'count'   => count($others) + 1,
            'chat'    => $chat
        ], JSON_UNESCAPED_UNICODE);
        break;

    case 'chat_send':
        require_login();
        $u = $_SESSION['user'];
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $msg = trim($input['msg'] ?? '');
        if ($msg === '' || mb_strlen($msg) > 200) {
            echo json_encode(['error' => '消息为空或过长（≤200字）'], JSON_UNESCAPED_UNICODE);
            break;
        }
        $chat = _load_chat();
        $chat[] = [
            'id'     => 'sc_' . uniqid(),
            'uid'    => $u['id'],
            'name'   => $u['name'] ?? '玩家',
            'avatar' => $u['avatar'] ?? '',
            'msg'    => $msg,
            'ts'     => time()
        ];
        _prune_chat($chat);
        _save_chat($chat);
        echo json_encode(['ok' => 1, 'chat' => $chat], JSON_UNESCAPED_UNICODE);
        break;

    case 'chat_fetch':
        require_login();
        $chat = _load_chat();
        _prune_chat($chat);
        _save_chat($chat);
        echo json_encode(['ok' => 1, 'chat' => $chat], JSON_UNESCAPED_UNICODE);
        break;

    case 'leave':
        require_login();
        $uid = $_SESSION['user']['id'];
        $w = _load_world();
        unset($w[$uid]);
        _save_world($w);
        echo json_encode(['ok' => 1], JSON_UNESCAPED_UNICODE);
        break;

    default:
        echo json_encode(['error' => '未知操作'], JSON_UNESCAPED_UNICODE);
}
