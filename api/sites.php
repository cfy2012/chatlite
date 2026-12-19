<?php
/**
 * 社区站点 API
 * 用户把 GitHub Pages / 个人项目域名贴进来，自动抓标题、识别仓库，
 * 收录到「社区广场」，并自动发一条朋友圈。
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

switch ($action) {
    case 'list':   sites_list(); break;
    case 'add':    sites_add(); break;
    case 'delete': sites_delete(); break;
    case 'star':   sites_star(); break;
    default:       echo json_encode(['error' => '未知操作']); break;
}

function sites_input() {
    $raw = file_get_contents('php://input');
    $d = json_decode($raw, true);
    return is_array($d) ? $d : $_POST;
}

function sites_list() {
    $sites = read_json('sites.json');
    $users = read_json('users.json');
    $umap = [];
    foreach ($users as $u) $umap[$u['id']] = $u;
    $me = $_SESSION['user'];
    $out = [];
    foreach ($sites as $s) {
        $owner = $umap[$s['user_id']] ?? null;
        $stars = $s['stars'] ?? [];
        $out[] = [
            'id'        => $s['id'],
            'url'       => $s['url'],
            'title'     => $s['title'] ?? ($s['host'] ?? $s['url']),
            'desc'      => $s['desc'] ?? '',
            'icon'      => $s['icon'] ?? '',
            'repo'      => $s['repo'] ?? '',
            'host'      => $s['host'] ?? '',
            'owner_id'  => $s['user_id'],
            'owner'     => $owner['name'] ?? ($s['name'] ?? '匿名'),
            'avatar'    => $owner['avatar'] ?? ($s['avatar'] ?? ''),
            'stars'     => count($stars),
            'starred'   => in_array($me['id'], $stars, true),
            'mine'      => $s['user_id'] === $me['id'],
            'created_at'=> $s['created_at'] ?? '',
        ];
    }
    usort($out, function ($a, $b) { return strcmp($b['created_at'], $a['created_at']); });
    echo json_encode([
        'sites' => array_slice($out, 0, 100),
        'can_manage' => (($me['role'] ?? 9) <= ROLE_ADMIN),
    ]);
}

function sites_add() {
    $input = sites_input();
    $rawUrl = trim($input['url'] ?? '');
    $title = trim($input['title'] ?? '');
    $desc = trim($input['desc'] ?? '');
    $url = normalize_http_url($rawUrl);

    if ($url === '') {
        echo json_encode(['error' => '请填写公网可访问的 http(s) 地址（不支持内网/本机地址）']);
        return;
    }
    if ($title !== '' && mb_strlen($title) > 80) { echo json_encode(['error' => '标题最多 80 字']); return; }
    if (mb_strlen($desc) > 160) { echo json_encode(['error' => '简介最多 160 字']); return; }

    $sites = read_json('sites.json');
    $me = $_SESSION['user'];
    $mine = 0;
    foreach ($sites as $s) {
        if ($s['user_id'] === $me['id']) $mine++;
        if (($s['url'] ?? '') === $url) { echo json_encode(['error' => '这个站点已经有人收录过了']); return; }
    }
    if ($mine >= 10) { echo json_encode(['error' => '每人最多收录 10 个站点']); return; }

    $meta = fetch_page_meta($url);
    if ($title === '') $title = $meta['title'] !== '' ? $meta['title'] : '';
    if ($desc === '') $desc = $meta['desc'];
    $parts = parse_url($url);
    $host = $parts['host'] ?? '';
    if ($title === '') $title = $host;

    $repo = '';
    $repoOwner = '';
    if (preg_match('/^([a-z0-9-]+)\.github\.io$/i', $host, $m)) {
        $repoOwner = $m[1];
        $seg = trim($parts['path'] ?? '', '/');
        $repoName = $seg === '' ? ($repoOwner . '.github.io') : explode('/', $seg)[0];
        $repo = 'https://github.com/' . $repoOwner . '/' . $repoName;
    }

    $site = [
        'id'         => 's_' . uniqid(),
        'user_id'    => $me['id'],
        'name'       => $me['name'],
        'avatar'     => $me['avatar'] ?? '',
        'url'        => $url,
        'host'       => $host,
        'title'      => $title,
        'desc'       => $desc,
        'icon'       => $meta['icon'],
        'repo'       => $repo,
        'stars'      => [],
        'created_at' => date('Y-m-d H:i:s'),
        'timestamp'  => time(),
    ];
    $sites[] = $site;
    write_json('sites.json', $sites);

    // 自动发一条朋友圈（带链接卡片）
    $moments = read_json('moments.json');
    $moments[] = [
        'id'        => 'mo_' . uniqid(),
        'user_id'   => $me['id'],
        'name'      => $me['name'],
        'avatar'    => $me['avatar'] ?? '',
        'role'      => $me['role'] ?? ROLE_USER,
        'content'   => '🚀 我上线了一个新站点：' . $title,
        'images'    => [],
        'link'      => [
            'url'   => $url,
            'title' => $title,
            'desc'  => $desc,
            'icon'  => $meta['icon'],
            'repo'  => $repo,
        ],
        'time'      => date('Y-m-d H:i:s'),
        'timestamp' => time(),
        'likes'     => [],
        'comments'  => [],
    ];
    usort($moments, function ($a, $b) { return ($b['timestamp'] ?? 0) - ($a['timestamp'] ?? 0); });
    if (count($moments) > 500) $moments = array_slice($moments, 0, 500);
    write_json('moments.json', $moments);

    echo json_encode(['success' => true, 'site' => $site]);
}

function sites_delete() {
    $input = sites_input();
    $id = trim($input['id'] ?? '');
    if ($id === '') { echo json_encode(['error' => '缺少 id']); return; }
    $me = $_SESSION['user'];
    $sites = read_json('sites.json');
    $new = [];
    $found = false;
    foreach ($sites as $s) {
        if ($s['id'] === $id) {
            if ($s['user_id'] !== $me['id'] && ($me['role'] ?? 9) > ROLE_ADMIN) {
                echo json_encode(['error' => '只能删除自己的站点']); return;
            }
            $found = true;
            continue;
        }
        $new[] = $s;
    }
    if (!$found) { echo json_encode(['error' => '站点不存在']); return; }
    write_json('sites.json', $new);
    echo json_encode(['success' => true]);
}

function sites_star() {
    $input = sites_input();
    $id = trim($input['id'] ?? '');
    $uid = $_SESSION['user']['id'];
    if ($id === '') { echo json_encode(['error' => '缺少 id']); return; }
    $sites = read_json('sites.json');
    $found = false; $starred = false; $count = 0;
    foreach ($sites as &$s) {
        if ($s['id'] === $id) {
            $stars = $s['stars'] ?? [];
            $idx = array_search($uid, $stars, true);
            if ($idx === false) { $stars[] = $uid; $starred = true; }
            else { array_splice($stars, $idx, 1); }
            $s['stars'] = array_values($stars);
            $count = count($s['stars']);
            $found = true;
            break;
        }
    }
    unset($s);
    if (!$found) { echo json_encode(['error' => '站点不存在']); return; }
    write_json('sites.json', $sites);
    echo json_encode(['success' => true, 'starred' => $starred, 'stars' => $count]);
}
