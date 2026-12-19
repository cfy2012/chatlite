<?php
/**
 * 收藏 API - 添加/列表/删除
 * 存储：data/favorites.json
 * 每条记录：{ id, user_id, msg_id, room, type, content, meta, sender_id, sender_name, created_at }
 *  - content: 消息原内容（文本 / 图片名 / 语音名 / 文件名）
 *  - meta: 额外信息（image url、voice url、file size、duration 等）
 *  - type: text|image|voice|file|emoji
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$uid = $_SESSION['user']['id'];

switch ($action) {
    case 'add':      fav_add(); break;     // 添加收藏
    case 'list':     fav_list(); break;    // 我的收藏列表
    case 'delete':   fav_delete(); break;  // 取消单条
    case 'clear':    fav_clear(); break;   // 清空我的
    case 'has':      fav_has(); break;     // 查某条是否已收藏
    default:         echo json_encode(['error' => '未知操作']); break;
}

function _fav_file() { return DATA_DIR . '/favorites.json'; }
function _fav_load() {
    $p = _fav_file();
    if (!file_exists($p)) return [];
    $d = json_decode(file_get_contents($p), true);
    return is_array($d) ? $d : [];
}
function _fav_save($arr) {
    $json = json_encode($arr, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    return file_put_contents(_fav_file(), $json, LOCK_EX);
}

function fav_add() {
    global $uid;
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $msg_id  = trim((string)($input['msg_id'] ?? ''));
    $room    = trim((string)($input['room'] ?? 'lobby'));
    $type    = trim((string)($input['type'] ?? 'text'));
    $content = (string)($input['content'] ?? '');
    $meta    = is_array($input['meta'] ?? null) ? $input['meta'] : [];
    $sender_id   = trim((string)($input['sender_id'] ?? ''));
    $sender_name = trim((string)($input['sender_name'] ?? ''));
    if ($msg_id === '') { echo json_encode(['error' => '消息ID缺失']); return; }

    $arr = _fav_load();
    // 同一用户对同一消息只保留一条收藏（去重）
    foreach ($arr as $f) {
        if (($f['user_id'] ?? '') === $uid && ($f['msg_id'] ?? '') === $msg_id) {
            echo json_encode(['success' => true, 'duplicate' => true, 'id' => $f['id']]);
            return;
        }
    }
    $fav = [
        'id' => uniqid('fav_', true),
        'user_id' => $uid,
        'msg_id' => $msg_id,
        'room' => $room,
        'type' => $type,
        'content' => $content,
        'meta' => $meta,
        'sender_id' => $sender_id,
        'sender_name' => $sender_name,
        'created_at' => date('Y-m-d H:i:s'),
    ];
    $arr[] = $fav;
    _fav_save($arr);
    echo json_encode(['success' => true, 'id' => $fav['id'], 'created_at' => $fav['created_at']]);
}

function fav_list() {
    global $uid;
    $arr = _fav_load();
    // 我的收藏：倒序
    $mine = array_values(array_filter($arr, fn($f) => ($f['user_id'] ?? '') === $uid));
    usort($mine, fn($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));
    // 分页
    $page = max(1, intval($_GET['page'] ?? 1));
    $size = min(50, max(1, intval($_GET['size'] ?? 20)));
    $total = count($mine);
    $slice = array_slice($mine, ($page - 1) * $size, $size);
    echo json_encode(['success' => true, 'items' => $slice, 'total' => $total, 'page' => $page, 'size' => $size]);
}

function fav_delete() {
    global $uid;
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = trim((string)($input['id'] ?? ''));
    if ($id === '') { echo json_encode(['error' => 'id 缺失']); return; }
    $arr = _fav_load();
    $keep = [];
    $removed = false;
    foreach ($arr as $f) {
        if (($f['id'] ?? '') === $id && ($f['user_id'] ?? '') === $uid) {
            $removed = true;
            continue;
        }
        $keep[] = $f;
    }
    if (!$removed) { echo json_encode(['error' => '记录不存在']); return; }
    _fav_save($keep);
    echo json_encode(['success' => true]);
}

function fav_clear() {
    global $uid;
    $arr = _fav_load();
    $keep = array_values(array_filter($arr, fn($f) => ($f['user_id'] ?? '') !== $uid));
    _fav_save($keep);
    echo json_encode(['success' => true, 'cleared' => count($arr) - count($keep)]);
}

function fav_has() {
    global $uid;
    $msg_id = trim((string)($_GET['msg_id'] ?? ''));
    if ($msg_id === '') { echo json_encode(['error' => 'msg_id 缺失']); return; }
    $arr = _fav_load();
    foreach ($arr as $f) {
        if (($f['user_id'] ?? '') === $uid && ($f['msg_id'] ?? '') === $msg_id) {
            echo json_encode(['success' => true, 'favorited' => true, 'id' => $f['id']]);
            return;
        }
    }
    echo json_encode(['success' => true, 'favorited' => false]);
}
