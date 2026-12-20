<?php
/**
 * ChatLite 社区 API（版主及以上可创建，社区下可挂多个服务器）
 * 动作：list / create / update / delete / add_server / remove_server
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$uid = $_SESSION['user']['id'];
$role = chatlite_effective_role($uid, $_SESSION['user']['role'] ?? ROLE_USER);
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = $_POST;

function com_err($msg, $code = 400) { http_response_code($code); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; }
function com_out($c, $uid, $role) {
    $count = 0;
    foreach (chatlite_servers() as $s) if (($s['community_id'] ?? '') === $c['id']) $count++;
    return [
        'id' => $c['id'], 'name' => $c['name'], 'desc' => $c['desc'] ?? '',
        'owner_id' => $c['owner_id'] ?? '', 'owner_name' => $c['owner_name'] ?? '',
        'server_count' => $count, 'created_at' => $c['created_at'] ?? '',
        'is_owner' => ($c['owner_id'] ?? '') === $uid,
        'can_manage' => chatlite_user_can_manage_community($c, $uid, $role),
    ];
}

switch ($action) {
    case 'list': {
        $out = [];
        foreach (chatlite_communities() as $c) $out[] = com_out($c, $uid, $role);
        echo json_encode(['communities' => $out, 'can_create' => $role <= ROLE_VIP], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'create': {
        if ($role > ROLE_VIP) com_err('仅 VIP / 版主及以上可以创建社区', 403);
        $name = trim((string)($input['name'] ?? ''));
        $desc = trim((string)($input['desc'] ?? ''));
        if ($name === '' || mb_strlen($name) > 30) com_err('社区名称需为 1~30 个字符');
        if (mb_strlen($desc) > 120) com_err('简介不能超过 120 字');
        $all = chatlite_communities();
        if (count($all) >= 50) com_err('社区数量已达平台上限（50 个）');
        $c = [
            'id' => 'com_' . bin2hex(random_bytes(4)),
            'name' => $name, 'desc' => $desc,
            'owner_id' => $uid, 'owner_name' => $_SESSION['user']['name'] ?? '',
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $all[] = $c;
        write_json('communities.json', $all);
        echo json_encode(['success' => true, 'community' => com_out($c, $uid, $role)], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'update': {
        $id = trim((string)($input['id'] ?? ''));
        $all = chatlite_communities();
        $found = null;
        foreach ($all as &$c) {
            if (($c['id'] ?? '') !== $id) continue;
            if (!chatlite_user_can_manage_community($c, $uid, $role)) com_err('仅社区创建者或版主可修改', 403);
            $name = trim((string)($input['name'] ?? $c['name']));
            $desc = trim((string)($input['desc'] ?? ($c['desc'] ?? '')));
            if ($name === '' || mb_strlen($name) > 30) com_err('社区名称需为 1~30 个字符');
            $c['name'] = $name; $c['desc'] = mb_substr($desc, 0, 120);
            $found = $c;
            break;
        }
        unset($c);
        if (!$found) com_err('社区不存在', 404);
        write_json('communities.json', $all);
        echo json_encode(['success' => true]);
        break;
    }
    case 'delete': {
        $id = trim((string)($input['id'] ?? ''));
        $all = chatlite_communities();
        $target = null;
        foreach ($all as $c) if (($c['id'] ?? '') === $id) { $target = $c; break; }
        if (!$target) com_err('社区不存在', 404);
        if (!chatlite_user_can_manage_community($target, $uid, $role)) com_err('无权解散该社区', 403);
        // 只解散社区，社区下服务器保留并解除归属
        $servers = chatlite_servers();
        foreach ($servers as &$s) if (($s['community_id'] ?? '') === $id) $s['community_id'] = '';
        unset($s);
        write_json('servers.json', $servers);
        write_json('communities.json', array_values(array_filter($all, fn($c) => ($c['id'] ?? '') !== $id)));
        echo json_encode(['success' => true]);
        break;
    }
    case 'add_server': {
        $cid = trim((string)($input['community_id'] ?? ''));
        $sid = trim((string)($input['server_id'] ?? ''));
        $c = chatlite_community_find($cid);
        if (!$c) com_err('社区不存在', 404);
        if (!chatlite_user_can_manage_community($c, $uid, $role)) com_err('无权管理该社区', 403);
        $servers = chatlite_servers();
        $srv = null;
        foreach ($servers as $s) if (($s['id'] ?? '') === $sid) { $srv = $s; break; }
        if (!$srv) com_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($srv, $uid, $role) && ($srv['owner_id'] ?? '') !== $uid) com_err('只能把你有管理权限的服务器加入社区', 403);
        foreach ($servers as &$s) if (($s['id'] ?? '') === $sid) { $s['community_id'] = $cid; break; }
        unset($s);
        write_json('servers.json', $servers);
        echo json_encode(['success' => true]);
        break;
    }
    case 'remove_server': {
        $sid = trim((string)($input['server_id'] ?? ''));
        $servers = chatlite_servers();
        $done = false;
        foreach ($servers as &$s) {
            if (($s['id'] ?? '') === $sid) {
                $c = chatlite_community_find($s['community_id'] ?? '');
                if (($s['owner_id'] ?? '') !== $uid && !chatlite_user_can_manage_server($s, $uid, $role)) com_err('无权操作该服务器', 403);
                if ($c && !chatlite_user_can_manage_community($c, $uid, $role) && ($c['owner_id'] ?? '') !== $uid) com_err('无权操作该社区', 403);
                $s['community_id'] = '';
                $done = true;
                break;
            }
        }
        unset($s);
        if (!$done) com_err('服务器不存在', 404);
        write_json('servers.json', $servers);
        echo json_encode(['success' => true]);
        break;
    }
    default:
        com_err('未知操作');
}