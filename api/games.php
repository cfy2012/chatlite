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
    case 'docs':   games_docs(); break;
    default:       echo json_encode(['error' => '未知操作']); break;
}

// 对外接口文档（前端「接入文档」弹窗直接读取）
function games_docs() {
    echo json_encode([
        'name' => 'ChatLite 游戏库接入 API',
        'version' => '1.0',
        'auth' => '需登录会话 Cookie（在 ChatLite 网页内已自动携带）',
        'endpoints' => [
            ['method' => 'GET', 'url' => 'api/games.php?action=list', 'desc' => '获取游戏列表与分类（所有登录用户）'],
            ['method' => 'POST', 'url' => 'api/games.php?action=add', 'desc' => '提交游戏网址（所有登录用户，每人最多 30 个）',
             'body' => ['name' => '游戏名称（1-30 字，必填）', 'url' => 'https:// 游戏地址（必填，需允许 iframe 嵌入）', 'icon' => '一个 emoji，可空', 'cat' => '分类（最多 8 字）', 'desc' => '一句话简介（最多 80 字）', 'repo' => '源码仓库 https 地址（可选）']],
            ['method' => 'POST', 'url' => 'api/games.php?action=delete', 'desc' => '删除游戏（仅管理员）', 'body' => ['id' => '游戏 ID']]
        ],
        'notes' => [
            '游戏页面需通过 HTTPS 访问，并允许被 iframe 嵌入（不要设置 X-Frame-Options: DENY 或 CSP frame-ancestors 限制）。',
            'GitHub Pages：把游戏文件推到仓库 → Settings → Pages → 选择分支 → 得到 https://用户名.github.io/仓库名/ 直接填到 url。',
            '单文件 HTML 游戏可直接放进本项目的 games/ 子目录，然后填相对或完整 URL。',
            '重复的 URL 会被自动拒绝；分类可复用已有分类，也可新建。'
        ],
        'example' => [
            'curl' => "curl -X POST 'https://你的域名/api/games.php?action=add' -H 'Content-Type: application/json' -b cookies.txt -d '{\"name\":\"像素冒险\",\"url\":\"https://you.github.io/pixel-game/\",\"icon\":\"👾\",\"cat\":\"动作\",\"desc\":\"横版小游戏\"}'",
            'js' => "fetch('api/games.php?action=add',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({name:'像素冒险',url:'https://you.github.io/pixel-game/',icon:'👾',cat:'动作',desc:'横版小游戏'})}).then(r=>r.json()).then(console.log)"
        ]
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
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
        'can_manage' => (intval($_SESSION['user']['role'] ?? 9) === ROLE_SUPER),
    ]);
}

function games_add() {
    require_login();
    $me = $_SESSION['user'];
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
    $mine = 0;
    foreach ($games as $g) {
        if (($g['url'] ?? '') === $url) { echo json_encode(['error' => '这个游戏已经在库里了']); return; }
        if (($g['added_by_id'] ?? '') === $me['id']) $mine++;
    }
    if ($mine >= 30) { echo json_encode(['error' => '你最多添加 30 个游戏，先删掉一些旧游戏吧']); return; }

    $games[] = [
        'id'   => 'g_' . uniqid(),
        'name' => $name,
        'icon' => $icon ?: '🎮',
        'cat'  => $cat ?: '其他',
        'desc' => $desc,
        'url'  => $url,
        'repo' => $repo,
        'custom' => true,
        'added_by' => $me['name'],
        'added_by_id' => $me['id'],
        'created_at' => date('Y-m-d H:i:s'),
    ];
    write_json('games.json', $games);
    echo json_encode(['success' => true]);
}

function games_delete() {
    require_role(ROLE_SUPER);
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
