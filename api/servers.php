<?php
/**
 * ChatLite 服务器（Discord 式频道分组）API
 * 动作：list / get / create / update / delete / add_channel / delete_channel /
 *       add_member / remove_member / regen_invite / join / leave
 * 纯 PHP + JSON 文件存储，无数据库。
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$me = $_SESSION['user']['id'];
$role = $_SESSION['user']['role'] ?? ROLE_USER;
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) $input = $_POST;

function srv_out($s, $myId, $role) {
    $rooms = read_json('rooms.json');
    $users = read_json('users.json');
    $umap = [];
    foreach ($users as $u) $umap[$u['id'] ?? ''] = $u;
    $channels = [];
    foreach ($rooms as $r) {
        if (($r['server_id'] ?? '') !== $s['id']) continue;
        $channels[] = [
            'id' => $r['id'] ?? '',
            'name' => $r['name'] ?? '',
            'desc' => $r['desc'] ?? '',
            'locked' => !empty($r['password']),
        ];
    }
    $members = [];
    $ids = array_values(array_unique(array_merge([$s['owner_id'] ?? ''], $s['members'] ?? [])));
    foreach ($ids as $uid) {
        if ($uid === '') continue;
        $u = $umap[$uid] ?? null;
        $members[] = [
            'id' => $uid,
            'name' => $u['name'] ?? $uid,
            'code' => $u['code'] ?? '',
            'avatar' => $u['avatar'] ?? '',
            'role' => ($uid === ($s['owner_id'] ?? '')) ? 'owner' : 'member',
        ];
    }
    return [
        'id' => $s['id'],
        'name' => $s['name'],
        'desc' => $s['desc'] ?? '',
        'owner_id' => $s['owner_id'] ?? '',
        'owner_name' => $s['owner_name'] ?? '',
        'invite_code' => chatlite_user_can_manage_server($s, $myId, $role) ? ($s['invite_code'] ?? '') : '',
        'server_id' => $s['id'],
        'community_id' => $s['community_id'] ?? '',
        'community_name' => $s['community_name'] ?? '',
        'is_owner' => ($s['owner_id'] ?? '') === $myId,
        'can_manage' => chatlite_user_can_manage_server($s, $myId, $role),
        'is_member' => in_array($myId, $s['members'] ?? [], true) || ($s['owner_id'] ?? '') === $myId,
        'channels' => $channels,
        'members' => $members,
        'created_at' => $s['created_at'] ?? '',
    ];
}
function srv_err($msg, $code = 400) { http_response_code($code); echo json_encode(['error' => $msg]); exit; }
function srv_cleanup_room($roomId) {
    $msgs = read_json('messages.json');
    $msgs = array_values(array_filter($msgs, fn($m) => ($m['room'] ?? '') !== $roomId));
    write_json('messages.json', $msgs);
    $notices = read_json('notices.json');
    $notices = array_values(array_filter($notices, fn($n) => ($n['room_id'] ?? '') !== $roomId));
    write_json('notices.json', $notices);
    foreach (['reads.json', 'mutes.json', 'typing.json'] as $f) {
        $d = read_json($f);
        if (isset($d[$roomId])) { unset($d[$roomId]); write_json($f, $d); }
    }
}

switch ($action) {
    case 'list': {
        $out = [];
        foreach (chatlite_servers() as $s) {
            $isMem = in_array($me, $s['members'] ?? [], true) || ($s['owner_id'] ?? '') === $me;
            if (!$isMem && $role > ROLE_ADMIN) continue;
            $out[] = srv_out($s, $me, $role);
        }
        echo json_encode(['servers' => $out]);
        break;
    }
    case 'get': {
        $sid = trim((string)($input['id'] ?? $_GET['id'] ?? ''));
        $s = chatlite_server_find($sid);
        if (!$s) srv_err('服务器不存在', 404);
        $isMem = in_array($me, $s['members'] ?? [], true) || ($s['owner_id'] ?? '') === $me;
        if (!$isMem && $role > ROLE_ADMIN) srv_err('无权查看该服务器', 403);
        echo json_encode(['server' => srv_out($s, $me, $role)]);
        break;
    }
    case 'create': {
        $name = trim((string)($input['name'] ?? ''));
        $desc = trim((string)($input['desc'] ?? ''));
        $chan = trim((string)($input['channel'] ?? ''));
        if ($name === '' || mb_strlen($name) > 30) srv_err('服务器名称需为 1~30 个字符');
        if (mb_strlen($desc) > 120) srv_err('简介不能超过 120 字');
        if ($chan === '') $chan = '大厅';
        if (mb_strlen($chan) > 20) srv_err('频道名不能超过 20 字');
        $servers = chatlite_servers();
        if (count($servers) >= 200) srv_err('服务器数量已达上限');
        // 角色配额：普通用户 2 个 / VIP 5 个 / 版主 20 个 / 管理员不限（可用金币买额外槽位）
        $owned = 0;
        foreach ($servers as $s) if (($s['owner_id'] ?? '') === $me) $owned++;
        $cap = chatlite_server_cap($me, $role);
        if ($owned >= $cap) {
            http_response_code(403);
            echo json_encode(['error' => '你的服务器名额已满（' . $owned . '/' . $cap . '）：升级 VIP、在商店购买额外槽位或删除不用的服务器', 'code' => 'quota', 'owned' => $owned, 'cap' => $cap], JSON_UNESCAPED_UNICODE);
            exit;
        }
        // 金币费用（普通 / VIP / 版主 200 金币，管理员免费）
        $cost = chatlite_server_cost($role);
        if ($cost > 0) {
            [$ok, $w] = chatlite_econ_spend($me, $cost, '创建服务器「' . $name . '」');
            if (!$ok) {
                echo json_encode(['error' => '金币不足：创建服务器需要 ' . $cost . ' 金币，你当前有 ' . intval($w['coins']) . ' 金币，去签到或做任务赚金币吧', 'code' => 'coins', 'need' => $cost, 'coins' => intval($w['coins'])], JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
        $cid = trim((string)($input['community_id'] ?? ''));
        $cname = '';
        if ($cid !== '') {
            $c = chatlite_community_find($cid);
            if (!$c || !chatlite_user_can_manage_community($c, $me, $role)) srv_err('无权将服务器加入该社区', 403);
            $cname = $c['name'] ?? '';
        }
        $srv = [
            'id' => 'srv_' . bin2hex(random_bytes(5)),
            'name' => $name,
            'desc' => $desc,
            'owner_id' => $me,
            'owner_name' => $_SESSION['user']['name'] ?? '',
            'community_id' => $cid,
            'community_name' => $cname,
            'members' => [$me],
            'invite_code' => bin2hex(random_bytes(4)),
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $sid = $srv['id'];
        $rid = 'room_' . bin2hex(random_bytes(5));
        $rooms = read_json('rooms.json');
        $rooms[] = [
            'id' => $rid, 'name' => $chan, 'desc' => $desc, 'password' => '',
            'owner_id' => $me, 'owner_name' => $_SESSION['user']['name'] ?? '',
            'server_id' => $sid, 'created_at' => date('Y-m-d H:i:s'),
        ];
        write_json('rooms.json', $rooms);
        $servers[] = $srv;
        write_json('servers.json', $servers);
        echo json_encode(['success' => true, 'server' => srv_out($srv, $me, $role), 'room_id' => $rid, 'cost' => $cost], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'update': {
        $s = chatlite_server_find(trim((string)($input['id'] ?? '')));
        if (!$s) srv_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($s, $me, $role)) srv_err('仅服主或管理员可修改服务器', 403);
        $name = trim((string)($input['name'] ?? $s['name']));
        $desc = trim((string)($input['desc'] ?? ($s['desc'] ?? '')));
        if ($name === '' || mb_strlen($name) > 30) srv_err('服务器名称需为 1~30 个字符');
        if (mb_strlen($desc) > 120) srv_err('简介不能超过 120 字');
        $servers = chatlite_servers();
        foreach ($servers as &$x) {
            if ($x['id'] === $s['id']) { $x['name'] = $name; $x['desc'] = $desc; break; }
        }
        unset($x);
        write_json('servers.json', $servers);
        echo json_encode(['success' => true]);
        break;
    }
    case 'regen_invite': {
        $s = chatlite_server_find(trim((string)($input['id'] ?? '')));
        if (!$s) srv_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($s, $me, $role)) srv_err('仅服主或管理员可操作', 403);
        $code = bin2hex(random_bytes(4));
        $servers = chatlite_servers();
        foreach ($servers as &$x) {
            if ($x['id'] === $s['id']) { $x['invite_code'] = $code; break; }
        }
        unset($x);
        write_json('servers.json', $servers);
        echo json_encode(['success' => true, 'invite_code' => $code]);
        break;
    }
    case 'delete': {
        $s = chatlite_server_find(trim((string)($input['id'] ?? '')));
        if (!$s) srv_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($s, $me, $role)) srv_err('仅服主或管理员可解散服务器', 403);
        $rooms = read_json('rooms.json');
        $keep = [];
        foreach ($rooms as $r) {
            if (($r['server_id'] ?? '') === $s['id']) { srv_cleanup_room($r['id'] ?? ''); continue; }
            $keep[] = $r;
        }
        write_json('rooms.json', $keep);
        $servers = array_values(array_filter(chatlite_servers(), fn($x) => ($x['id'] ?? '') !== $s['id']));
        write_json('servers.json', $servers);
        echo json_encode(['success' => true]);
        break;
    }
    case 'add_channel': {
        $s = chatlite_server_find(trim((string)($input['id'] ?? '')));
        if (!$s) srv_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($s, $me, $role)) srv_err('仅服主或管理员可新建频道', 403);
        $name = trim((string)($input['name'] ?? ''));
        $desc = trim((string)($input['desc'] ?? ''));
        if ($name === '' || mb_strlen($name) > 20) srv_err('频道名 1~20 字符');
        $rooms = read_json('rooms.json');
        $cnt = 0;
        foreach ($rooms as $r) if (($r['server_id'] ?? '') === $s['id']) $cnt++;
        if ($cnt >= 20) srv_err('每个服务器最多 20 个频道');
        $rid = 'room_' . bin2hex(random_bytes(5));
        $room = [
            'id' => $rid, 'name' => $name, 'desc' => $desc, 'password' => '',
            'owner_id' => $s['owner_id'] ?? $me, 'owner_name' => $s['owner_name'] ?? '',
            'server_id' => $s['id'], 'created_at' => date('Y-m-d H:i:s'),
        ];
        $rooms[] = $room;
        write_json('rooms.json', $rooms);
        echo json_encode(['success' => true, 'room' => ['id' => $rid, 'name' => $name, 'desc' => $desc, 'locked' => false]]);
        break;
    }
    case 'delete_channel': {
        $s = chatlite_server_find(trim((string)($input['id'] ?? '')));
        if (!$s) srv_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($s, $me, $role)) srv_err('仅服主或管理员可删除频道', 403);
        $roomId = trim((string)($input['room'] ?? ''));
        $rooms = read_json('rooms.json');
        $target = null; $cnt = 0;
        foreach ($rooms as $r) {
            if (($r['server_id'] ?? '') === $s['id']) $cnt++;
            if (($r['id'] ?? '') === $roomId && ($r['server_id'] ?? '') === $s['id']) $target = $r;
        }
        if (!$target) srv_err('频道不存在', 404);
        if ($cnt <= 1) srv_err('至少保留一个频道');
        $keep = array_values(array_filter($rooms, fn($r) => ($r['id'] ?? '') !== $roomId));
        write_json('rooms.json', $keep);
        srv_cleanup_room($roomId);
        echo json_encode(['success' => true]);
        break;
    }
    case 'add_member': {
        $s = chatlite_server_find(trim((string)($input['id'] ?? '')));
        if (!$s) srv_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($s, $me, $role)) srv_err('仅服主或管理员可添加成员', 403);
        $key = trim((string)($input['code'] ?? $input['user'] ?? ''));
        if ($key === '') srv_err('请输入用户编码或用户 ID');
        $target = null;
        foreach (read_json('users.json') as $u) {
            if (($u['code'] ?? '') === $key || ($u['id'] ?? '') === $key) { $target = $u; break; }
        }
        if (!$target) srv_err('用户不存在', 404);
        $tid = $target['id'];
        $server = null;
        foreach (chatlite_servers() as $x) if ($x['id'] === $s['id']) { $server = $x; break; }
        $mem = $server['members'] ?? [];
        if (($server['owner_id'] ?? '') === $tid || in_array($tid, $mem, true)) srv_err('该用户已经在服务器中');
        if (count($mem) >= 500) srv_err('成员数量已达上限');
        $all = chatlite_servers();
        foreach ($all as &$x) {
            if ($x['id'] === $s['id']) { $x['members'][] = $tid; break; }
        }
        unset($x);
        write_json('servers.json', $all);
        echo json_encode(['success' => true]);
        break;
    }
    case 'remove_member': {
        $s = chatlite_server_find(trim((string)($input['id'] ?? '')));
        if (!$s) srv_err('服务器不存在', 404);
        if (!chatlite_user_can_manage_server($s, $me, $role)) srv_err('仅服主或管理员可移除成员', 403);
        $tid = trim((string)($input['user'] ?? ''));
        if ($tid === '' || $tid === ($s['owner_id'] ?? '')) srv_err('不能移除服主');
        foreach (chatlite_servers() as &$x) {
            if ($x['id'] === $s['id']) {
                $x['members'] = array_values(array_filter($x['members'] ?? [], fn($u) => $u !== $tid));
                break;
            }
        }
        unset($x);
        write_json('servers.json', chatlite_servers());
        echo json_encode(['success' => true]);
        break;
    }
    case 'directory': {
        // 服务器广场：所有登录用户可浏览全站服务器（不暴露邀请码与私密消息）
        $rooms = read_json('rooms.json');
        $out = [];
        foreach (chatlite_servers() as $s) {
            $isMem = in_array($me, $s['members'] ?? [], true) || ($s['owner_id'] ?? '') === $me;
            $channels = [];
            foreach ($rooms as $r) if (($r['server_id'] ?? '') === $s['id']) $channels[] = ['id' => $r['id'] ?? '', 'name' => $r['name'] ?? ''];
            $com = !empty($s['community_id']) ? chatlite_community_find($s['community_id']) : null;
            $out[] = [
                'id' => $s['id'], 'name' => $s['name'], 'desc' => $s['desc'] ?? '',
                'owner_id' => $s['owner_id'] ?? '', 'owner_name' => $s['owner_name'] ?? '匿名',
                'owner_avatar' => '', 'members_count' => count(array_unique(array_merge([$s['owner_id'] ?? ''], $s['members'] ?? []))),
                'channels_count' => count($channels), 'channels' => $channels,
                'community_id' => $s['community_id'] ?? '', 'community_name' => $com['name'] ?? '',
                'created_at' => $s['created_at'] ?? '',
                'is_member' => $isMem, 'is_owner' => ($s['owner_id'] ?? '') === $me,
                'can_manage' => chatlite_user_can_manage_server($s, $me, $role),
            ];
        }
        usort($out, fn($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));
        echo json_encode(['servers' => $out], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'join_open': {
        $sid = trim((string)($input['id'] ?? ''));
        $found = chatlite_server_find($sid);
        if (!$found) srv_err('服务器不存在', 404);
        $mem = $found['members'] ?? [];
        if (($found['owner_id'] ?? '') !== $me && !in_array($me, $mem, true)) {
            if (count($mem) >= 500) srv_err('成员数量已达上限');
            $all = chatlite_servers();
            foreach ($all as &$x) {
                if ($x['id'] === $sid) { $x['members'][] = $me; break; }
            }
            unset($x);
            write_json('servers.json', $all);
            $found['members'][] = $me;
        }
        $rooms = read_json('rooms.json');
        $first = '';
        foreach ($rooms as $r) if (($r['server_id'] ?? '') === $sid) { $first = $r['id'] ?? ''; break; }
        echo json_encode(['success' => true, 'server' => srv_out($found, $me, $role), 'room_id' => $first], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'join': {
        $code = trim((string)($input['code'] ?? ''));
        if ($code === '') srv_err('请输入邀请码');
        $found = null;
        foreach (chatlite_servers() as $s) {
            if (($s['invite_code'] ?? '') !== '' && hash_equals((string)$s['invite_code'], $code)) { $found = $s; break; }
        }
        if (!$found) srv_err('邀请码无效', 404);
        $mem = $found['members'] ?? [];
        if (($found['owner_id'] ?? '') !== $me && !in_array($me, $mem, true)) {
            if (count($mem) >= 500) srv_err('成员数量已达上限');
            $mem[] = $me;
            foreach (chatlite_servers() as &$x) {
                if ($x['id'] === $found['id']) { $x['members'] = $mem; break; }
            }
            unset($x);
            write_json('servers.json', chatlite_servers());
        }
        $rooms = read_json('rooms.json');
        $first = '';
        foreach ($rooms as $r) if (($r['server_id'] ?? '') === $found['id']) { $first = $r['id']; break; }
        echo json_encode(['success' => true, 'server' => srv_out($found, $me, $role), 'room_id' => $first]);
        break;
    }
    case 'leave': {
        $sid = trim((string)($input['id'] ?? ''));
        $srv = chatlite_server_find($sid);
        if (!$srv) srv_err('服务器不存在', 404);
        if (($srv['owner_id'] ?? '') === $me) srv_err('服主需要先转让或解散服务器');
        foreach (chatlite_servers() as &$x) {
            if ($x['id'] === $sid) {
                $x['members'] = array_values(array_filter($x['members'] ?? [], fn($u) => $u !== $me));
                break;
            }
        }
        unset($x);
        write_json('servers.json', chatlite_servers());
        echo json_encode(['success' => true]);
        break;
    }
    default:
        srv_err('未知操作', 400);
}