<?php
/**
 * ChatLite 小程序平台 API
 * 动作：list / get / create / delete
 * 微应用以 iframe 沙箱方式运行，通过 postMessage + assets/js/miniapp-sdk.js 与 ChatLite 通信。
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$uid = $_SESSION['user']['id'];
$role = $_SESSION['user']['role'] ?? ROLE_USER;
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = $_POST;

function app_err($msg, $code = 400) { http_response_code($code); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; }
function app_list_all() { $a = read_json('apps.json'); return is_array($a) ? $a : []; }

switch ($action) {
    case 'list': {
        $apps = array_reverse(app_list_all());
        $out = [];
        foreach ($apps as $a) {
            $out[] = [
                'id' => $a['id'], 'name' => $a['name'], 'icon' => $a['icon'] ?? '🧩',
                'desc' => $a['desc'] ?? '', 'url' => $a['url'], 'category' => $a['category'] ?? '工具',
                'author_id' => $a['author_id'] ?? '', 'author_name' => $a['author_name'] ?? '',
                'created_at' => $a['created_at'] ?? '',
                'is_owner' => ($a['author_id'] ?? '') === $uid,
                'can_delete' => ($a['author_id'] ?? '') === $uid || $role <= ROLE_ADMIN,
            ];
        }
        echo json_encode(['apps' => $out, 'max_per_user' => 5], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'get': {
        $id = trim((string)($_GET['id'] ?? $input['id'] ?? ''));
        foreach (app_list_all() as $a) if (($a['id'] ?? '') === $id) {
            echo json_encode(['app' => $a], JSON_UNESCAPED_UNICODE); exit;
        }
        app_err('小程序不存在', 404);
        break;
    }
    case 'create': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') app_err('请使用 POST', 405);
        $name = trim((string)($input['name'] ?? ''));
        $desc = trim((string)($input['desc'] ?? ''));
        $url = trim((string)($input['url'] ?? ''));
        $icon = trim((string)($input['icon'] ?? '🧩'));
        $cat = trim((string)($input['category'] ?? '工具'));
        if ($name === '' || mb_strlen($name) > 24) app_err('小程序名称需为 1~24 个字符');
        if (mb_strlen($desc) > 100) app_err('简介不能超过 100 字');
        if (!preg_match('#^https?://[^\s]+$#i', $url)) app_err('只支持 https/http 开头的地址');
        if (mb_strlen($url) > 300) app_err('地址过长');
        if (mb_strlen($icon) > 4) $icon = '🧩';
        if (mb_strlen($cat) > 10) $cat = '工具';
        $all = app_list_all();
        $mine = 0;
        foreach ($all as $a) if (($a['author_id'] ?? '') === $uid) $mine++;
        if ($mine >= 5 && $role > ROLE_ADMIN) app_err('每人最多发布 5 个小程序，先删除旧的上架新作品');
        if (count($all) >= 100) app_err('平台小程序数量已达上限（100 个）');
        $app = [
            'id' => 'app_' . bin2hex(random_bytes(5)),
            'name' => $name, 'icon' => $icon, 'desc' => $desc, 'url' => $url, 'category' => $cat,
            'author_id' => $uid, 'author_name' => $_SESSION['user']['name'] ?? '',
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $all[] = $app;
        write_json('apps.json', $all);
        echo json_encode(['success' => true, 'app' => $app], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'delete': {
        $id = trim((string)($input['id'] ?? ''));
        $all = app_list_all();
        $target = null;
        foreach ($all as $a) if (($a['id'] ?? '') === $id) { $target = $a; break; }
        if (!$target) app_err('小程序不存在', 404);
        if (($target['author_id'] ?? '') !== $uid && $role > ROLE_ADMIN) app_err('只能删除自己发布的小程序', 403);
        write_json('apps.json', array_values(array_filter($all, fn($a) => ($a['id'] ?? '') !== $id)));
        echo json_encode(['success' => true]);
        break;
    }
    default:
        app_err('未知操作');
}