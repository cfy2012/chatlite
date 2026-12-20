<?php
/**
 * 朋友圈 API - 发布/列表/点赞/评论
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'post':     post_moment(); break;    // 发布动态
    case 'list':     list_moments(); break;   // 列表（分页）
    case 'like':     like_moment(); break;    // 点赞/取消
    case 'comment':  comment_moment(); break; // 评论
    case 'delete':   delete_moment(); break;  // 删除自己的
    default:         echo json_encode(['error' => '未知操作']); break;
}

// 发布动态
function post_moment() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $content = trim($input['content'] ?? '');
    $images = $input['images'] ?? []; // 数组，已上传图片 URL
    if (!is_array($images)) $images = [];
    if ($content === '' && count($images) === 0) {
        echo json_encode(['error' => '内容或图片至少填一个']);
        return;
    }
    if (mb_strlen($content) > 500) { echo json_encode(['error' => '内容过长（500 字）']); return; }
    if (count($images) > 9) { echo json_encode(['error' => '最多 9 张图片']); return; }

    $moments = read_json('moments.json');
    $user = $_SESSION['user'];
    $moments[] = [
        'id' => 'mo_' . uniqid(),
        'user_id' => $user['id'],
        'name' => $user['name'],
        'avatar' => $user['avatar'] ?? '',
        'role' => $user['role'] ?? 4,
        'content' => $content,
        'images' => $images,
        'time' => date('Y-m-d H:i:s'),
        'timestamp' => time(),
        'likes' => [],
        'comments' => []
    ];
    // 新动态放最前
    usort($moments, function ($a, $b) { return ($b['timestamp'] ?? 0) - ($a['timestamp'] ?? 0); });
    if (count($moments) > 500) $moments = array_slice($moments, 0, 500);
    write_json('moments.json', $moments);
    echo json_encode(['success' => true]);
}

// 动态列表（分页，仅返回自己和好友的动态）
function list_moments() {
    $page = max(1, intval($_GET['page'] ?? 1));
    $per_page = 10;
    $user = $_SESSION['user'];
    // 好友 ID 集合
    $pairs = read_json('friends.json');
    $friend_ids = [];
    foreach ($pairs as $p) {
        if ($p[0] === $user['id']) $friend_ids[] = $p[1];
        else if ($p[1] === $user['id']) $friend_ids[] = $p[0];
    }
    $moments = read_json('moments.json');
    $visible = [];
    foreach ($moments as $mo) {
        // 公开动态流：所有登录用户都能看到并评论点赞（好友与非好友均可互动）
        $visible[] = $mo;
    }
    usort($visible, function ($a, $b) { return ($b['timestamp'] ?? 0) - ($a['timestamp'] ?? 0); });
    $total = count($visible);
    $offset = ($page - 1) * $per_page;
    $result = array_slice($visible, $offset, $per_page);
    echo json_encode([
        'moments' => $result,
        'total' => $total,
        'page' => $page,
        'has_more' => ($offset + $per_page) < $total
    ]);
}

// 点赞/取消点赞
function like_moment() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = $input['id'] ?? '';
    if ($id === '') { echo json_encode(['error' => '缺少 id']); return; }
    $moments = read_json('moments.json');
    $uid = $_SESSION['user']['id'];
    $found = false;
    $liked = false;
    $likes = [];
    foreach ($moments as &$mo) {
        if ($mo['id'] === $id) {
            if (!isset($mo['likes'])) $mo['likes'] = [];
            $idx = array_search($uid, $mo['likes']);
            if ($idx === false) { $mo['likes'][] = $uid; $liked = true; }
            else { array_splice($mo['likes'], $idx, 1); $liked = false; }
            $likes = array_values($mo['likes']);
            $found = true;
            break;
        }
    }
    unset($mo);
    if (!$found) { echo json_encode(['error' => '动态不存在']); return; }
    write_json('moments.json', $moments);
    echo json_encode(['success' => true, 'liked' => $liked, 'likes' => $likes]);
}

// 评论
function comment_moment() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = $input['id'] ?? '';
    $content = trim($input['content'] ?? '');
    if ($id === '') { echo json_encode(['error' => '缺少 id']); return; }
    if ($content === '' || mb_strlen($content) > 100) { echo json_encode(['error' => '评论 1-100 字']); return; }
    $moments = read_json('moments.json');
    $user = $_SESSION['user'];
    $found = false;
    $owner = '';
    foreach ($moments as &$mo) {
        if ($mo['id'] === $id) {
            if (!isset($mo['comments'])) $mo['comments'] = [];
            $mo['comments'][] = [
                'user_id' => $user['id'],
                'name' => $user['name'],
                'content' => $content,
                'time' => date('Y-m-d H:i:s')
            ];
            $owner = $mo['user_id'] ?? '';
            $found = true;
            break;
        }
    }
    unset($mo);
    if (!$found) { echo json_encode(['error' => '动态不存在']); return; }
    write_json('moments.json', $moments);
    if ($owner !== '' && $owner !== $user['id']) {
        $brief = mb_strlen($content) > 40 ? mb_substr($content, 0, 40) . '…' : $content;
        notify_push($owner, '💬 朋友圈新评论', $user['name'] . ' 评论了你的动态：' . $brief, 'moment', ['label' => '查看动态', 'view' => 'moments']);
    }
    echo json_encode(['success' => true]);
}

// 删除自己的动态
function delete_moment() {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = $input['id'] ?? '';
    if ($id === '') { echo json_encode(['error' => '缺少 id']); return; }
    $moments = read_json('moments.json');
    $uid = $_SESSION['user']['id'];
    $new = [];
    $removed = false;
    foreach ($moments as $mo) {
        if ($mo['id'] === $id && $mo['user_id'] === $uid) { $removed = true; continue; }
        $new[] = $mo;
    }
    if (!$removed) { echo json_encode(['error' => '只能删除自己的动态']); return; }
    write_json('moments.json', $new);
    echo json_encode(['success' => true]);
}
