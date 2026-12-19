<?php
/**
 * 游戏库 API
 * data/games.json 里是 GitHub Pages / 开源网页游戏清单。
 * 普通用户可读；管理员可增删。
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

switch ($action) {
    case 'list':   games_list(); break;
    case 'add':    games_add(); break;
    case 'delete': games_delete(); break;
    default:       echo json_encode(['error' => '未知操作']); break;
}

function games_load() {
    $games = read_json('games.json');
    if (!is_array($games)) $games = [];
    return $games;
}

function games_list() {
    $games = games_load();
    $cats = [];
    foreach ($games as $g) {
        $c = $g['cat'] ?? '其他';
        if (!isset($cats[$c])) $cats[$c] = 0;
        $cats[$c]++;
    }
    echo json_encode([
        'games' => array_values($games),
        'categories' => $cats,
        'can_manage' => (($_SESSION['user']['role'] ?? 9) <= ROLE_ADMIN),
    ]);
}

function games_add() {
    require_admin();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $name = trim($input['name'] ?? '');
    $url = normalize_http_url($input['url'] ?? '');
    $icon = trim($input['icon'] ?? '🎮');
    $cat = trim($input['cat'] ?? '其他');
    $desc = trim($input['desc'] ?? '');
    $repo = normalize_http_url($input['repo'] ?? '');

    if ($name === '' || mb_strlen($name) > 30) { echo json_encode(['error' => '名称 1-30 字']); return; }
    if ($url === '') { echo json_encode(['error' => '请填写可访问的 http(s) 游戏地址']); return; }
    if (mb_strlen($desc) > 80) { echo json_encode(['error' => '简介最多 80 字']); return; }
    if (mb_strlen($icon) > 4) { $icon = '🎮'; }
    if (mb_strlen($cat) > 8) { $cat = '其他'; }

    $games = games_load();
    foreach ($games as $g) {
        if (($g['url'] ?? '') === $url) { echo json_encode(['error' => '这个游戏已经在库里了']); return; }
    }

    $games[] = [
        'id'   => 'g_' . uniqid(),
        'name' => $name,
        'icon' => $icon ?: '🎮',
        'cat'  => $cat ?: '其他',
        'desc' => $desc,
        'url'  => $url,
        'repo' => $repo,
        'custom' => true,
        'added_by' => $_SESSION['user']['name'],
        'created_at' => date('Y-m-d H:i:s'),
    ];
    write_json('games.json', $games);
    echo json_encode(['success' => true]);
}

function games_delete() {
    require_admin();
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $id = trim($input['id'] ?? '');
    if ($id === '') { echo json_encode(['error' => '缺少 id']); return; }
    $games = games_load();
    $new = [];
    $found = false;
    foreach ($games as $g) {
        if (($g['id'] ?? '') === $id) { $found = true; continue; }
        $new[] = $g;
    }
    if (!$found) { echo json_encode(['error' => '游戏不存在']); return; }
    write_json('games.json', $new);
    echo json_encode(['success' => true]);
}
