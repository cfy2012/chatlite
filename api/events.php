<?php
/**
 * ChatLite 节日事件 API（build v：文件节日特效）
 * 动作：active / wish / list / save / upload_festival / delete_festival
 * 文件节日：把一个 HTML 文件放进 festivals/（或后台「金币/活动」里上传），
 *           文件头写一段 chatlite-festival 元数据即可自动按时间生效；删掉文件即恢复普通。
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$uid = $_SESSION['user']['id'];
$role = $_SESSION['user']['role'] ?? ROLE_USER;
$action = $_GET['action'] ?? $_POST['action'] ?? '';
$raw_body = file_get_contents('php://input');
$input = json_decode($raw_body, true);
if (!is_array($input)) $input = $_POST;

function evt_err($msg, $code = 400) { http_response_code($code); echo json_encode(['error' => $msg], JSON_UNESCAPED_UNICODE); exit; }

function evt_festival_public($f, $with_html = true) {
    $out = [
        'id' => $f['id'], 'type' => 'file', 'title' => $f['title'], 'desc' => $f['desc'],
        'start' => $f['start'], 'end' => $f['end'], 'enabled' => $f['enabled'],
        'mode' => $f['mode'], 'wishes' => $f['wishes'], 'ornaments' => $f['ornaments'],
        'file' => $f['file'], 'active' => chatlite_event_active($f),
    ];
    if ($with_html) $out['html'] = $f['html'];
    return $out;
}

/* ===== 每人一棵圣诞树（背景 / 树样式 / 朋友挂祝福） ===== */
function xmas_bg_ok($v) { return in_array($v, ['aurora', 'snow', 'cabin', 'galaxy'], true) ? $v : 'aurora'; }
function xmas_tree_ok($v) { return in_array($v, ['classic', 'frost', 'gold', 'crystal'], true) ? $v : 'classic'; }
function xmas_orn_ok($v) { return in_array($v, ['gift-red', 'gift-blue', '⭐', '🎁', '🔔', '❄️', '🍬', '🦌', '⛄', '❤️'], true) ? $v : 'gift-red'; }
function xmas_is_active() {
    foreach (chatlite_festivals_active(false) as $f) {
        if (($f['id'] ?? '') === 'christmas') return true;
    }
    return false;
}
function xmas_find_index($trees, $uid) {
    foreach ($trees as $i => $t) {
        if (($t['uid'] ?? '') === $uid) return $i;
    }
    return -1;
}
function xmas_public_tree($t, $self = false) {
    if (!is_array($t)) return null;
    $out = [
        'uid' => (string)($t['uid'] ?? ''),
        'name' => (string)($t['name'] ?? '朋友'),
        'avatar' => (string)($t['avatar'] ?? ''),
        'bg' => xmas_bg_ok((string)($t['bg'] ?? 'aurora')),
        'tree' => xmas_tree_ok((string)($t['tree'] ?? 'classic')),
        'greeting' => (string)($t['greeting'] ?? ''),
        'date' => (string)($t['date'] ?? ''),
        'updated' => (int)($t['updated'] ?? 0),
        'wishes' => array_slice(array_values(is_array($t['wishes'] ?? null) ? $t['wishes'] : []), -60),
    ];
    if ($self) $out['configured_today'] = (($t['date'] ?? '') === date('Y-m-d'));
    return $out;
}

switch ($action) {
    case 'xmas_get': {
        $trees = read_json('xmas_trees.json');
        if (!is_array($trees)) $trees = [];
        $idx = xmas_find_index($trees, $uid);
        $mine = $idx >= 0 ? xmas_public_tree($trees[$idx], true) : null;
        $others = [];
        foreach ($trees as $t) {
            if (($t['uid'] ?? '') === $uid) continue;
            $p = xmas_public_tree($t, false);
            if ($p) $others[] = $p;
        }
        usort($others, function ($a, $b) { return ($b['updated'] ?? 0) <=> ($a['updated'] ?? 0); });
        echo json_encode([
            'active' => xmas_is_active(),
            'today' => date('Y-m-d'),
            'configured_today' => $idx >= 0 && (($trees[$idx]['date'] ?? '') === date('Y-m-d')),
            'mine' => $mine,
            'others' => array_slice($others, 0, 36),
        ], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'xmas_save': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') evt_err('请使用 POST', 405);
        $bg = xmas_bg_ok(trim((string)($input['bg'] ?? 'aurora')));
        $tree = xmas_tree_ok(trim((string)($input['tree'] ?? 'classic')));
        $greeting = mb_substr(trim((string)($input['greeting'] ?? '')), 0, 40);
        $trees = read_json('xmas_trees.json');
        if (!is_array($trees)) $trees = [];
        $idx = xmas_find_index($trees, $uid);
        $prev = $idx >= 0 ? $trees[$idx] : [];
        $entry = [
            'uid' => $uid,
            'name' => (string)($_SESSION['user']['name'] ?? '我'),
            'avatar' => (string)($_SESSION['user']['avatar'] ?? ''),
            'bg' => $bg,
            'tree' => $tree,
            'greeting' => $greeting,
            'date' => date('Y-m-d'),
            'updated' => time(),
            'wishes' => is_array($prev['wishes'] ?? null) ? $prev['wishes'] : [],
        ];
        if ($idx >= 0) $trees[$idx] = $entry; else $trees[] = $entry;
        if (count($trees) > 500) $trees = array_slice($trees, -500);
        write_json('xmas_trees.json', $trees);
        echo json_encode(['success' => true, 'today' => date('Y-m-d'), 'tree' => xmas_public_tree($entry, true)], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'xmas_wish': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') evt_err('请使用 POST', 405);
        $target = trim((string)($input['target_uid'] ?? ''));
        $text = trim((string)($input['text'] ?? ''));
        $ornament = xmas_orn_ok(trim((string)($input['ornament'] ?? 'gift-red')));
        if ($target === '') evt_err('没找到要挂祝福的圣诞树');
        if ($text === '' || mb_strlen($text) > 60) evt_err('祝福语需为 1~60 个字符');
        $trees = read_json('xmas_trees.json');
        if (!is_array($trees)) $trees = [];
        $idx = xmas_find_index($trees, $target);
        if ($idx < 0) evt_err('对方的圣诞树还没装扮好', 404);
        $wishes = is_array($trees[$idx]['wishes'] ?? null) ? $trees[$idx]['wishes'] : [];
        $today = date('Y-m-d');
        $mineToday = 0;
        foreach ($wishes as $w) {
            if (($w['from_uid'] ?? '') === $uid && strpos((string)($w['time'] ?? ''), $today) === 0) $mineToday++;
        }
        if ($mineToday >= 3) evt_err('今天已经给 TA 挂了 3 条祝福，明天再来吧');
        $wish = [
            'id' => 'xw_' . bin2hex(random_bytes(4)),
            'from_uid' => $uid,
            'from_name' => (string)($_SESSION['user']['name'] ?? '朋友'),
            'from_avatar' => (string)($_SESSION['user']['avatar'] ?? ''),
            'text' => $text,
            'ornament' => $ornament,
            'time' => date('Y-m-d H:i:s'),
        ];
        $wishes[] = $wish;
        $trees[$idx]['wishes'] = array_slice($wishes, -100);
        $trees[$idx]['updated'] = max((int)($trees[$idx]['updated'] ?? 0), time());
        write_json('xmas_trees.json', $trees);
        echo json_encode(['success' => true, 'wish' => $wish], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'active': {
        $active = [];
        foreach (chatlite_events_all() as $ev) {
            if (chatlite_event_active($ev)) $active[] = $ev;
        }
        $festivals = [];
        foreach (chatlite_festivals_active(true) as $f) $festivals[] = evt_festival_public($f, true);
        $wishes = read_json('event_wishes.json');
        if (!is_array($wishes)) $wishes = [];
        echo json_encode([
            'events' => $active,
            'festivals' => $festivals,
            'wishes' => array_slice(array_reverse($wishes), 0, 80),
            'server_time' => time(),
        ], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'wish': {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') evt_err('请使用 POST', 405);
        $eid = trim((string)($input['event_id'] ?? ''));
        $text = trim((string)($input['text'] ?? ''));
        $ornament = trim((string)($input['ornament'] ?? '⭐'));
        $ok = false;
        foreach (chatlite_events_all() as $e) {
            if (($e['id'] ?? '') === $eid && chatlite_event_active($e)) { $ok = true; break; }
        }
        if (!$ok) {
            foreach (chatlite_festivals_active(false) as $f) {
                if ($f['id'] === $eid && !empty($f['wishes'])) { $ok = true; break; }
            }
        }
        if (!$ok) evt_err('活动未开始、已结束或不支持许愿');
        if ($text === '' || mb_strlen($text) > 80) evt_err('祝福语需为 1~80 个字符');
        if (mb_strlen($ornament) > 8) $ornament = '⭐';
        $wishes = read_json('event_wishes.json');
        if (!is_array($wishes)) $wishes = [];
        $mineToday = 0;
        $today = date('Y-m-d');
        foreach ($wishes as $w) {
            if (($w['event_id'] ?? '') === $eid && ($w['uid'] ?? '') === $uid && strpos((string)($w['time'] ?? ''), $today) === 0) $mineToday++;
        }
        if ($mineToday >= 3) evt_err('今天已经挂了 3 条祝福，明天再来吧');
        $wishes[] = [
            'id' => 'wish_' . bin2hex(random_bytes(4)),
            'event_id' => $eid,
            'uid' => $uid,
            'name' => $_SESSION['user']['name'] ?? '匿名',
            'avatar' => $_SESSION['user']['avatar'] ?? '',
            'text' => $text,
            'ornament' => $ornament,
            'time' => date('Y-m-d H:i:s'),
        ];
        if (count($wishes) > 500) $wishes = array_slice($wishes, -500);
        write_json('event_wishes.json', $wishes);
        echo json_encode(['success' => true, 'wish' => end($wishes)], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'list': {
        if ($role !== ROLE_SUPER) evt_err('仅超级管理员可查看全部活动配置', 403);
        $files = [];
        foreach (chatlite_festivals_all(false) as $f) $files[] = evt_festival_public($f, false);
        echo json_encode(['events' => chatlite_events_all(), 'festivals' => $files], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'save': {
        if ($role !== ROLE_SUPER) evt_err('仅超级管理员可修改活动', 403);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') evt_err('请使用 POST', 405);
        $id = trim((string)($input['id'] ?? ''));
        $events = chatlite_events_all();
        $found = false;
        foreach ($events as &$ev) {
            if (($ev['id'] ?? '') !== $id) continue;
            $found = true;
            if (isset($input['title'])) $ev['title'] = mb_substr(trim((string)$input['title']), 0, 40);
            if (isset($input['desc'])) $ev['desc'] = mb_substr(trim((string)$input['desc']), 0, 100);
            if (isset($input['start'])) $ev['start'] = substr(trim((string)$input['start']), 0, 16);
            if (isset($input['end'])) $ev['end'] = substr(trim((string)$input['end']), 0, 16);
            if (isset($input['enabled'])) $ev['enabled'] = !empty($input['enabled']);
            break;
        }
        unset($ev);
        if (!$found) evt_err('活动不存在', 404);
        write_json('events.json', $events);
        echo json_encode(['success' => true, 'events' => $events], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'upload_festival': {
        if ($role !== ROLE_SUPER) evt_err('仅超级管理员可上传节日文件', 403);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') evt_err('请使用 POST', 405);
        if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) evt_err('没有收到文件');
        $tmp = $_FILES['file']['tmp_name'];
        $orig = (string)($_FILES['file']['name'] ?? 'festival.html');
        $base = strtolower(basename($orig));
        $base = preg_replace('/[^a-z0-9_\-\.]/', '', $base);
        if (!preg_match('/^[a-z0-9_\-]+\.html?$/', $base)) evt_err('文件名只能用字母、数字、-、_，并以 .html 结尾');
        if (filesize($tmp) > 900000) evt_err('文件太大（上限约 900KB）');
        $parsed = chatlite_festival_parse($tmp, false);
        if (!$parsed) evt_err('文件缺少合法的 <!-- chatlite-festival {...} --> 元数据');
        $dir = CHATLITE_FESTIVALS_DIR;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true)) evt_err('无法创建 festivals 目录，请检查服务器写入权限', 500);
        $dest = $dir . '/' . $base;
        if (!@move_uploaded_file($tmp, $dest)) {
            // 某些测试环境 move_uploaded_file 受限，退回复制
            if (!@copy($tmp, $dest)) evt_err('保存文件失败，请检查 festivals 目录权限', 500);
        }
        @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
        $saved = chatlite_festival_parse($dest, false);
        echo json_encode(['success' => true, 'festival' => $saved ? evt_festival_public($saved, false) : ['file' => $base]], JSON_UNESCAPED_UNICODE);
        break;
    }
    case 'delete_festival': {
        if ($role !== ROLE_SUPER) evt_err('仅超级管理员可删除节日文件', 403);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') evt_err('请使用 POST', 405);
        $file = basename((string)($input['file'] ?? ''));
        if (!preg_match('/^[a-zA-Z0-9_\-]+\.html?$/', $file)) evt_err('文件名不合法');
        $path = CHATLITE_FESTIVALS_DIR . '/' . $file;
        if (!is_file($path)) evt_err('文件不存在', 404);
        if (!@unlink($path)) evt_err('删除失败，请检查目录权限', 500);
        echo json_encode(['success' => true], JSON_UNESCAPED_UNICODE);
        break;
    }
    default:
        evt_err('未知操作');
}