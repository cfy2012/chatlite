<?php
/**
 * 轻量聊天室 - 配置文件
 * 目标体积 < 20MB，JSON 文件存储
 */
session_start();
header('Content-Type: text/html; charset=utf-8');
// 禁止缓存 HTML/API 响应：避免浏览器/代理缓存旧页面导致 JS 与后端不一致
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

// ===== 站点信息（可用环境变量覆盖，无需改代码） =====
define('APP_VERSION', '2.0.0');
define('SITE_NAME', getenv('CHATLITE_SITE_NAME') ?: 'ChatLite');
define('GITHUB_USER', getenv('CHATLITE_GITHUB_USER') ?: 'cfy2012');
define('GITHUB_REPO', getenv('CHATLITE_GITHUB_REPO') ?: 'chatlite');
define('GITHUB_URL', 'https://github.com/' . GITHUB_USER);
define('REPO_URL', 'https://github.com/' . GITHUB_USER . '/' . GITHUB_REPO);

define('DATA_DIR', __DIR__ . '/data');
define('UPLOAD_DIR', __DIR__ . '/uploads/avatars');
define('CHAT_IMG_DIR', __DIR__ . '/uploads/images');
define('VOICE_DIR', __DIR__ . '/uploads/voice');
define('CHAT_VOICE_DIR', __DIR__ . '/uploads/voice');
define('MAX_DATA_SIZE', 100 * 1024 * 1024); // 100MB 上限
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024); // 2MB 头像上限
define('MAX_MSG_PER_ROOM', 500); // 每房间最多消息数

// 用户角色
define('ROLE_SUPER', 0);   // 超级管理员
define('ROLE_ADMIN', 1);   // 管理员
define('ROLE_MOD', 2);     // 版主
define('ROLE_VIP', 3);     // VIP
define('ROLE_USER', 4);    // 普通用户
define('ROLE_GUEST', 5);   // 访客

// 确保数据目录存在
if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0755, true);
if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
if (!is_dir(CHAT_IMG_DIR)) mkdir(CHAT_IMG_DIR, 0755, true);
if (!is_dir(VOICE_DIR)) mkdir(VOICE_DIR, 0755, true);
if (!is_dir(CHAT_VOICE_DIR)) mkdir(CHAT_VOICE_DIR, 0755, true);

// ===== 一次性迁移：现有用户补 password_hash = 用户名 =====
function migrate_user_passwords() {
    $path = DATA_DIR . '/users.json';
    if (!file_exists($path)) return;
    $users = json_decode(file_get_contents($path), true) ?: [];
    $changed = false;
    foreach ($users as &$u) {
        if (!isset($u['password_hash']) || $u['password_hash'] === '' || $u['password_hash'] === null) {
            $default_pwd = $u['name'] ?? ($u['code'] ?? 'chatlite');
            $u['password_hash'] = user_pwd_hash($default_pwd);
            $u['pwd_default'] = true; // 标记为默认密码
            $changed = true;
        }
    }
    if ($changed) {
        $json = json_encode($users, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        file_put_contents($path, $json, LOCK_EX);
    }
}
migrate_user_passwords();

// 读取 JSON 数据
function read_json($file) {
    $path = DATA_DIR . '/' . $file;
    if (!file_exists($path)) return [];
    $data = file_get_contents($path);
    return json_decode($data, true) ?: [];
}

// 写入 JSON 数据
function write_json($file, $data) {
    $path = DATA_DIR . '/' . $file;
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    return file_put_contents($path, $json, LOCK_EX);
}

// 检查数据总大小
function check_data_size() {
    $size = 0;
    $files = glob(DATA_DIR . '/*.json');
    foreach ($files as $f) $size += filesize($f);
    $upload_files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(UPLOAD_DIR, RecursiveDirectoryIterator::SKIP_DOTS)
    );
    foreach ($upload_files as $f) $size += $f->getSize();
    return $size < MAX_DATA_SIZE;
}

// 简单加密（用于用户编码）
function user_code_hash($code) {
    return substr(hash('sha256', $code . 'chat_salt_2024'), 0, 32);
}

// ===== 密码体系 =====
// 新方案：浏览器 SHA-256( 每用户随机盐 + ":" + 密码 ) → 服务端 bcrypt 存储。
// 明文密码不落盘、不上传；旧版 bcrypt(明文) 账号登录成功后自动透明升级。
function pwd_salt_gen() {
    return bin2hex(random_bytes(16));
}

function pwd_digest($pwd, $salt) {
    return hash('sha256', $salt . ':' . $pwd);
}

// 旧版：直接 bcrypt 明文（仅用于首次安装的默认管理员 / 迁移旧数据）
function user_pwd_hash($pwd) {
    return password_hash($pwd, PASSWORD_BCRYPT);
}

// 新方案：存储 bcrypt(加盐摘要)
function user_pwd_set_digest($digest, $salt) {
    return [
        'password_hash' => password_hash($digest, PASSWORD_BCRYPT),
        'pwd_salt'      => $salt,
        'pwd_algo'      => 'bcrypt-sha256',
        'pwd_default'   => false,
        'pwd_updated_at'=> date('Y-m-d H:i:s'),
    ];
}

/**
 * 校验密码。
 * @param string $pwd     前端传来的值：新方案是摘要，旧方案是明文
 * @param array  $user    用户记录
 * @param bool   $prehash 前端是否已做 SHA-256
 */
function user_pwd_verify($pwd, $user, $prehash = false) {
    $hash = $user['password_hash'] ?? '';
    if ($hash === '' || $hash === null) return false;
    $algo = $user['pwd_algo'] ?? 'bcrypt';
    if ($algo === 'bcrypt-sha256') {
        return $prehash ? password_verify(strtolower(trim($pwd)), $hash) : false;
    }
    // 旧账号：password_hash 是 bcrypt(明文)
    return $prehash ? false : password_verify($pwd, $hash);
}

function user_is_legacy_pwd($user) {
    return empty($user['pwd_algo']) || $user['pwd_algo'] === 'bcrypt';
}

function user_pwd_upgrade_legacy($user, $rawPwd) {
    $salt = pwd_salt_gen();
    return user_pwd_set_digest(pwd_digest($rawPwd, $salt), $salt);
}

// 获取用户信息
function get_user($key, $value) {
    $users = read_json('users.json');
    foreach ($users as $u) {
        if (isset($u[$key]) && $u[$key] === $value) return $u;
    }
    return null;
}

// 检查登录状态
function require_login() {
    if (empty($_SESSION['user'])) {
        http_response_code(401);
        die(json_encode(['error' => '请先登录']));
    }
}

// 检查权限
function require_role($max_role) {
    require_login();
    if ($_SESSION['user']['role'] > $max_role) {
        http_response_code(403);
        die(json_encode(['error' => '权限不足']));
    }
}

// 管理员及以上
function require_admin() {
    require_role(ROLE_ADMIN);
}

// 输出去掉敏感字段的用户对象
function public_user($u) {
    unset($u['password_hash'], $u['pwd_salt'], $u['code_hash'], $u['pwd_algo']);
    return $u;
}

// ===== URL 安全校验（社区站点挂载用，防 SSRF） =====
function normalize_http_url($url) {
    $url = trim((string)$url);
    if ($url === '') return '';
    if (!preg_match('#^https?://#i', $url)) $url = 'https://' . $url;
    $parts = parse_url($url);
    if (!$parts || empty($parts['host'])) return '';
    $scheme = strtolower($parts['scheme'] ?? '');
    if ($scheme !== 'http' && $scheme !== 'https') return '';
    $host = strtolower($parts['host']);
    if ($host === 'localhost' || substr($host, -6) === '.local') return '';
    // 字面量 IP 直接判断
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (!filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return '';
    } else {
        $ip = @gethostbyname($host);
        if ($ip === $host) return ''; // 解析失败
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return '';
    }
    $path = $parts['path'] ?? '/';
    $query = isset($parts['query']) ? ('?' . $parts['query']) : '';
    $port = isset($parts['port']) ? (':' . $parts['port']) : '';
    return $scheme . '://' . $host . $port . ($path === '' ? '/' : $path) . $query;
}

// 轻量抓取网页标题/描述（失败不影响主流程）
function fetch_page_meta($url) {
    $out = ['title' => '', 'desc' => '', 'icon' => ''];
    $parts = parse_url($url);
    if (!$parts || empty($parts['host'])) return $out;
    $out['icon'] = ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . '/favicon.ico';
    $ctx = stream_context_create([
        'http' => [
            'timeout' => 4,
            'follow_location' => 1,
            'max_redirects' => 3,
            'user_agent' => 'Mozilla/5.0 (compatible; ChatLiteBot/2.0; +' . REPO_URL . ')',
            'header' => "Accept: text/html,application/xhtml+xml\r\nAccept-Language: zh-CN,zh;q=0.9,en;q=0.6\r\n",
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $html = @file_get_contents($url, false, $ctx, 0, 262144);
    if (!$html) return $out;
    if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $m)) {
        $out['title'] = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if (preg_match('#<meta[^>]+(?:property|name)=["\'](?:og:title|twitter:title)["\'][^>]+content=["\'](.*?)["\']#is', $html, $m)) {
        $out['title'] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if (preg_match('#<meta[^>]+(?:property|name)=["\'](?:og:description|description)["\'][^>]+content=["\'](.*?)["\']#is', $html, $m)) {
        $out['desc'] = trim(html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
    if (preg_match('#<link[^>]+rel=["\'][^"\']*icon[^"\']*["\'][^>]+href=["\']([^"\']+)["\']#is', $html, $m)) {
        $href = trim($m[1]);
        if (preg_match('#^https?://#i', $href)) $out['icon'] = $href;
        elseif (substr($href, 0, 2) === '//') $out['icon'] = ($parts['scheme'] ?? 'https') . ':' . $href;
        elseif (substr($href, 0, 1) === '/') $out['icon'] = ($parts['scheme'] ?? 'https') . '://' . $parts['host'] . $href;
    }
    $out['title'] = mb_substr($out['title'], 0, 80);
    $out['desc'] = mb_substr($out['desc'], 0, 160);
    return $out;
}

// 初始化默认数据（纯净版：首次访问自动重建默认管理员，密码 = 昵称「超级管理员」）
function init_data() {
    // 仅当用户表为空（不存在文件，或文件为空数组）时重建默认管理员
    $users_path = DATA_DIR . '/users.json';
    $has_admin = false;
    if (file_exists($users_path)) {
        $existing = json_decode(file_get_contents($users_path), true) ?: [];
        foreach ($existing as $u) {
            if (($u['code'] ?? '') === 'ADMIN001') { $has_admin = true; break; }
        }
    }
    if (!$has_admin) {
        $default_pwd = '超级管理员'; // 默认密码 = 用户名（昵称）
        $default_admin = [
            'id' => 'admin_001',
            'code' => 'ADMIN001',
            'code_hash' => user_code_hash('ADMIN001'),
            'name' => '超级管理员',
            'password_hash' => user_pwd_hash($default_pwd),
            'pwd_algo' => 'bcrypt',           // 首次登录后自动升级为 bcrypt-sha256
            'pwd_default' => true,            // 标记为默认密码（用户可在登录后改）
            'email' => '',
            'avatar' => '',
            'role' => ROLE_SUPER,
            'created_at' => date('Y-m-d H:i:s'),
            'status' => 1
        ];
        write_json('users.json', [$default_admin]);
    }
    if (!file_exists(DATA_DIR . '/messages.json')) {
        write_json('messages.json', []);
    }
    if (!file_exists(DATA_DIR . '/rooms.json')) {
        write_json('rooms.json', [
            ['id' => 'lobby', 'name' => '大厅', 'created_at' => date('Y-m-d H:i:s')]
        ]);
    }
    if (!file_exists(DATA_DIR . '/login_log.json')) {
        write_json('login_log.json', []);
    }
    if (!file_exists(DATA_DIR . '/notices.json')) {
        write_json('notices.json', []); // 群公告：[{room_id, content, updated_at, updated_by}]
    }
    if (!file_exists(DATA_DIR . '/moments.json')) {
        write_json('moments.json', []); // 朋友圈动态
    }
    if (!file_exists(DATA_DIR . '/friends.json')) {
        write_json('friends.json', []); // 好友关系（无向 pair 数组）
    }
    if (!file_exists(DATA_DIR . '/friend_req.json')) {
        write_json('friend_req.json', []); // 好友申请
    }
    if (!file_exists(DATA_DIR . '/games.json')) {
        write_json('games.json', []); // 联机对战房间
    }
    if (!file_exists(DATA_DIR . '/online.json')) {
        write_json('online.json', []); // 在线状态心跳 [{user_id: {name, avatar, ts}}]
    }
    if (!file_exists(DATA_DIR . '/reads.json')) {
        write_json('reads.json', []); // 已读回执 {room: {user_id: last_read_ts}}
    }
    if (!file_exists(DATA_DIR . '/typing.json')) {
        write_json('typing.json', []); // 正在输入 {room: {user_id: expiry_ts}}
    }
    if (!file_exists(DATA_DIR . '/mutes.json')) {
        write_json('mutes.json', []); // 禁言/封禁 {room: {user_id: expiry_ts}}
    }
    if (!file_exists(DATA_DIR . '/survival_chat.json')) {
        write_json('survival_chat.json', []); // 生存游戏联机内聊天
    }
    if (!file_exists(DATA_DIR . '/favorites.json')) {
        write_json('favorites.json', []); // 我的收藏 [{user_id, msg_id, room, type, content, meta, created_at}]
    }
    if (!file_exists(DATA_DIR . '/sites.json')) {
        write_json('sites.json', []); // 社区站点（用户贴 GitHub Pages 域名自动收录）
    }
    if (!file_exists(DATA_DIR . '/login_attempts.json')) {
        write_json('login_attempts.json', []); // 登录失败限流
    }
    if (!file_exists(DATA_DIR . '/notifications.json')) {
        write_json('notifications.json', []); // 通知中心
    }
    if (!file_exists(DATA_DIR . '/calls.json')) {
        write_json('calls.json', []); // WebRTC 通话信令
    }
}

// ===== 统一通知中心（好友申请 / 群邀请 / 评论 / 系统提示） =====
function notify_push($to, $title, $content, $type = 'system', $action = null, $extra = []) {
    $list = read_json('notifications.json');
    if (!is_array($list)) $list = [];
    $item = array_merge([
        'id' => 'nt_' . uniqid() . '_' . mt_rand(100, 999),
        'to' => $to,
        'title' => $title,
        'content' => $content,
        'type' => $type,
        'action' => $action,
        'ts' => time(),
        'time' => date('Y-m-d H:i:s'),
        'read_by' => []
    ], is_array($extra) ? $extra : []);
    array_unshift($list, $item);
    if (count($list) > 400) $list = array_slice($list, 0, 400);
    write_json('notifications.json', $list);
    return $item['id'];
}

init_data();
// ===== build p: Discord 式服务器（频道分组）+ 访问控制 =====
function chatlite_ensure_extra_data() {
    foreach (['servers.json', 'api_tokens.json', 'api_audit.json', 'api_ratelimit.json'] as $f) {
        if (!file_exists(DATA_DIR . '/' . $f)) {
            write_json($f, []);
        }
    }
}
chatlite_ensure_extra_data();

function chatlite_servers() {
    $s = read_json('servers.json');
    return is_array($s) ? $s : [];
}
function chatlite_server_find($sid) {
    if ($sid === '' || $sid === null) return null;
    foreach (chatlite_servers() as $s) {
        if (($s['id'] ?? '') === $sid) return $s;
    }
    return null;
}
function chatlite_user_can_manage_server($srv, $uid = null, $role = null) {
    if (!$srv) return false;
    if ($uid === null) $uid = $_SESSION['user']['id'] ?? '';
    if ($role === null) $role = $_SESSION['user']['role'] ?? ROLE_USER;
    if ($role === ROLE_SUPER) return true;
    return ($srv['owner_id'] ?? '') === $uid;
}
/**
 * 房间访问控制：
 * - lobby / dm_ 私聊 / 老房间（无 server_id 或 main）= 公开（保持兼容）
 * - 新服务器下的频道：仅服务器成员 / 群主 / 管理员及以上可访问
 */
function chatlite_can_access_room($room, $uid = null, $role = null) {
    if ($room === '' || $room === null) return false;
    if ($room === 'lobby' || strpos($room, 'dm_') === 0) return true;
    if ($uid === null) $uid = $_SESSION['user']['id'] ?? '';
    if ($role === null) $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $target = null;
    foreach (read_json('rooms.json') as $r) {
        if (($r['id'] ?? '') === $room) { $target = $r; break; }
    }
    if (!$target) return false;
    if ($role <= ROLE_ADMIN) return true;
    $sid = $target['server_id'] ?? '';
    if ($sid === '' || $sid === 'main') return true;
    $srv = chatlite_server_find($sid);
    if (!$srv) return true; // 服务器数据丢失时不做死锁
    if (($srv['owner_id'] ?? '') === $uid) return true;
    return in_array($uid, $srv['members'] ?? [], true);
}
function chatlite_public_user($u) {
    if (!is_array($u)) return null;
    unset($u['password_hash'], $u['pwd_salt'], $u['pwd_algo'], $u['code_hash'], $u['pwd_default']);
    return $u;
}

// ============================================================
// build t: 金币经济 / 社区层级 / 角色配额 / 节日事件
// ============================================================
function chatlite_events_all() {
    if (!file_exists(DATA_DIR . '/events.json')) {
        $defaults = [
            [
                'id' => 'evt_freegame', 'type' => 'free_games', 'title' => '周末游戏限免',
                'desc' => '活动期间所有小游戏免费畅玩', 'start' => '2026-12-20 00:00', 'end' => '2026-12-21 23:59', 'enabled' => true,
                'config' => []
            ]
        ];
        write_json('events.json', $defaults);
        return $defaults;
    }
    $list = read_json('events.json');
    if (!is_array($list)) $list = [];
    // 旧版内置圣诞树迁移为文件节日（festivals/christmas.html），这里过滤掉旧内置记录，避免重复/删文件后仍出现
    return array_values(array_filter($list, function ($ev) {
        $t = $ev['type'] ?? '';
        return $t !== 'christmas' && !empty($ev['id']) && ($ev['id'] ?? '') !== 'evt_xmas2026';
    }));
}
function chatlite_event_active($ev) {
    if (empty($ev['enabled'])) return false;
    $now = date('Y-m-d H:i');
    $start = trim((string)($ev['start'] ?? ''));
    $end = trim((string)($ev['end'] ?? ''));
    if ($start === '') $start = '0000-00-00 00:00';
    if ($end === '') $end = '9999-12-31 23:59';
    return $now >= $start && $now <= $end;
}
function chatlite_active_event($type) {
    foreach (chatlite_events_all() as $ev) {
        if (($ev['type'] ?? '') === $type && chatlite_event_active($ev)) return $ev;
    }
    return null;
}
function chatlite_econ_default_wallet() {
    return [
        'coins' => 100, 'created_at' => date('Y-m-d H:i:s'), 'last_checkin' => '', 'streak' => 0, 'best_streak' => 0,
        'tasks' => [], 'extra_slots' => 0, 'vip_until' => 0, 'items' => [], 'spent' => 0, 'earned' => 100
    ];
}
function chatlite_econ_raw() {
    $d = read_json('economy.json');
    if (!is_array($d)) $d = [];
    if (!isset($d['wallets']) || !is_array($d['wallets'])) $d['wallets'] = [];
    if (!isset($d['ledger']) || !is_array($d['ledger'])) $d['ledger'] = [];
    return $d;
}
function chatlite_econ_wallet($uid) {
    $d = chatlite_econ_raw();
    if (!isset($d['wallets'][$uid])) {
        $w = chatlite_econ_default_wallet();
        $d['wallets'][$uid] = $w;
        $d['ledger'][] = ['uid' => $uid, 'amount' => 100, 'reason' => '注册奖励', 'time' => date('Y-m-d H:i:s')];
        $d['ledger'] = array_slice($d['ledger'], -500);
        write_json('economy.json', $d);
        return $w;
    }
    return $d['wallets'][$uid] + chatlite_econ_default_wallet();
}
function chatlite_econ_add($uid, $delta, $reason) {
    $d = chatlite_econ_raw();
    $w = $d['wallets'][$uid] ?? chatlite_econ_default_wallet();
    $w = $w + chatlite_econ_default_wallet();
    $w['coins'] = max(0, intval($w['coins']) + intval($delta));
    if ($delta > 0) $w['earned'] = intval($w['earned'] ?? 0) + intval($delta);
    else $w['spent'] = intval($w['spent'] ?? 0) + abs(intval($delta));
    $d['wallets'][$uid] = $w;
    $d['ledger'][] = ['uid' => $uid, 'amount' => intval($delta), 'reason' => (string)$reason, 'time' => date('Y-m-d H:i:s')];
    $d['ledger'] = array_slice($d['ledger'], -500);
    write_json('economy.json', $d);
    return $w;
}
function chatlite_econ_spend($uid, $amount, $reason) {
    $amount = intval($amount);
    $w = chatlite_econ_wallet($uid);
    if ($amount <= 0) return [true, $w];
    if (intval($w['coins']) < $amount) return [false, $w];
    return [true, chatlite_econ_add($uid, -$amount, $reason)];
}
function chatlite_effective_role($uid = null, $role = null) {
    if ($role === null) $role = $_SESSION['user']['role'] ?? ROLE_USER;
    if ($role > ROLE_VIP) {
        $w = chatlite_econ_wallet($uid ?? ($_SESSION['user']['id'] ?? ''));
        if (!empty($w['vip_until']) && intval($w['vip_until']) >= time()) return ROLE_VIP;
    }
    return $role;
}
function chatlite_server_cap($uid = null, $role = null) {
    // ChatLite 注重自由：不再用硬配额限制创建数量，只用金币成本约束（200 金币 / 个）
    return 999999;
}
// ============================================================
// build v: 文件节日特效（一个节日 = festivals/ 目录里的一个 HTML 文件）
// ============================================================
if (!defined('CHATLITE_FESTIVALS_DIR')) define('CHATLITE_FESTIVALS_DIR', __DIR__ . '/festivals');
function chatlite_festival_parse($path, $with_html = true) {
    if (!is_file($path)) return null;
    $size = @filesize($path);
    if ($size === false || $size > 900000) return null; // 单文件上限约 900KB
    $raw = @file_get_contents($path);
    if ($raw === false) return null;
    $meta = null;
    if (preg_match('/<!--\s*chatlite-festival\s*(.*?)\s*-->/s', $raw, $m)) {
        $meta = json_decode(trim($m[1]), true);
    }
    if (!is_array($meta)) return null;
    $file = basename($path);
    $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', (string)($meta['id'] ?? pathinfo($path, PATHINFO_FILENAME)));
    if ($id === '') $id = preg_replace('/[^a-zA-Z0-9_\-]/', '', pathinfo($path, PATHINFO_FILENAME));
    $mode = (string)($meta['mode'] ?? 'home');
    if (!in_array($mode, ['home', 'global'], true)) $mode = 'home';
    $out = [
        'id' => $id,
        'type' => 'file',
        'title' => mb_substr((string)($meta['name'] ?? $meta['title'] ?? $id), 0, 40),
        'desc' => mb_substr((string)($meta['desc'] ?? ''), 0, 120),
        'start' => (string)($meta['start'] ?? ''),
        'end' => (string)($meta['end'] ?? ''),
        'enabled' => !isset($meta['enabled']) || $meta['enabled'] !== false,
        'mode' => $mode,
        'wishes' => !empty($meta['wishes']),
        'ornaments' => (isset($meta['ornaments']) && is_array($meta['ornaments'])) ? array_values(array_slice($meta['ornaments'], 0, 12)) : [],
        'file' => $file,
    ];
    if ($with_html) $out['html'] = $raw;
    return $out;
}
function chatlite_festivals_all($with_html = true) {
    $dir = CHATLITE_FESTIVALS_DIR;
    if (!is_dir($dir)) return [];
    $out = [];
    foreach ((array)@scandir($dir) as $f) {
        if (!preg_match('/\.html?$/i', (string)$f)) continue;
        if ($f === '.' || $f === '..') continue;
        $ev = chatlite_festival_parse($dir . '/' . $f, $with_html);
        if ($ev) $out[] = $ev;
    }
    usort($out, fn($a, $b) => strcmp($a['start'] ?: '0000', $b['start'] ?: '0000'));
    return $out;
}
function chatlite_festivals_active($with_html = true) {
    $out = [];
    foreach (chatlite_festivals_all($with_html) as $ev) {
        if (chatlite_event_active($ev)) $out[] = $ev;
    }
    return $out;
}
function chatlite_server_cost($role = null, $uid = null) {
    if ($role === null) $role = $_SESSION['user']['role'] ?? ROLE_USER;
    if ($uid === null) $uid = $_SESSION['user']['id'] ?? '';
    $role = chatlite_effective_role($uid, $role);
    if ($role <= ROLE_ADMIN) return 0;
    if ($role === ROLE_MOD) return 120;
    if ($role === ROLE_VIP) return 150;
    return 200;
}
// 群聊（房间）与服务器分开定价：普通用户收费，版主 / VIP 享折扣，管理员免费
function chatlite_room_cost($role = null, $uid = null) {
    if ($role === null) $role = $_SESSION['user']['role'] ?? ROLE_USER;
    if ($uid === null) $uid = $_SESSION['user']['id'] ?? '';
    $role = chatlite_effective_role($uid, $role);
    if ($role <= ROLE_ADMIN) return 0;
    if ($role === ROLE_MOD) return 30;
    if ($role === ROLE_VIP) return 40;
    return 60;
}
function chatlite_role_label($role) {
    $names = [0 => '超级管理员', 1 => '管理员', 2 => '版主', 3 => 'VIP', 4 => '普通用户', 5 => '访客'];
    return $names[$role] ?? '普通用户';
}
function chatlite_communities() {
    $c = read_json('communities.json');
    return is_array($c) ? $c : [];
}
function chatlite_community_find($id) {
    foreach (chatlite_communities() as $c) if (($c['id'] ?? '') === $id) return $c;
    return null;
}
function chatlite_user_can_manage_community($c, $uid = null, $role = null) {
    if (!$c) return false;
    if ($uid === null) $uid = $_SESSION['user']['id'] ?? '';
    if ($role === null) $role = $_SESSION['user']['role'] ?? ROLE_USER;
    $role = chatlite_effective_role($uid, $role);
    return ($c['owner_id'] ?? '') === $uid || $role <= ROLE_MOD;
}

// ============================================================
// build x：主服务器（不可删）/ 大厅限流与自动清理 / 角色成长 / 多父级
// ============================================================
if (!defined('CHATLITE_MAIN_ID')) define('CHATLITE_MAIN_ID', 'main');

function chatlite_main_settings() {
    $defaults = [
        'name' => 'ChatLite 主服务器',
        'lobby_daily_limit' => 30,   // 每人每天在大厅最多发言条数，0 = 不限
        'lobby_max_messages' => 1000, // 大厅最多保留消息条数，0 = 不按条数裁剪
        'lobby_max_mb' => 2,          // 大厅消息体积上限（MB），0 = 不按体积裁剪
    ];
    $raw = read_json('main_server.json');
    if (!is_array($raw)) $raw = [];
    $out = array_merge($defaults, $raw);
    $out['lobby_daily_limit'] = max(0, min(1000, intval($out['lobby_daily_limit'])));
    $out['lobby_max_messages'] = max(0, min(50000, intval($out['lobby_max_messages'])));
    $out['lobby_max_mb'] = max(0, min(200, floatval($out['lobby_max_mb'])));
    $out['name'] = trim((string)$out['name']) !== '' ? mb_substr(trim((string)$out['name']), 0, 30) : $defaults['name'];
    return $out;
}
function chatlite_main_settings_save($input) {
    $s = chatlite_main_settings();
    if (isset($input['name'])) {
        $nm = trim((string)$input['name']);
        if ($nm !== '') $s['name'] = mb_substr($nm, 0, 30);
    }
    foreach (['lobby_daily_limit' => [0, 1000], 'lobby_max_messages' => [0, 50000]] as $k => $rg) {
        if (isset($input[$k])) $s[$k] = max($rg[0], min($rg[1], intval($input[$k])));
    }
    if (isset($input['lobby_max_mb'])) $s['lobby_max_mb'] = max(0, min(200, round(floatval($input['lobby_max_mb']), 2)));
    write_json('main_server.json', $s);
    return $s;
}
function chatlite_lobby_stats() {
    $messages = read_json('messages.json');
    $today = date('Y-m-d');
    $count = 0; $todayCount = 0; $bytes = 0; $byUser = [];
    foreach ($messages as $m) {
        if (($m['room'] ?? '') !== 'lobby') continue;
        $count++;
        $bytes += strlen(json_encode($m, JSON_UNESCAPED_UNICODE));
        if (strpos((string)($m['time'] ?? ''), $today) === 0) {
            $todayCount++;
            $uid = $m['user_id'] ?? '';
            if ($uid !== '' && $uid !== 'system') $byUser[$uid] = ($byUser[$uid] ?? 0) + 1;
        }
    }
    arsort($byUser);
    return ['count' => $count, 'today_count' => $todayCount, 'bytes' => $bytes, 'today_by_user' => $byUser];
}
function chatlite_lobby_prune(&$messages) {
    $s = chatlite_main_settings();
    $max = intval($s['lobby_max_messages']);
    $maxBytes = intval(round(floatval($s['lobby_max_mb']) * 1024 * 1024));
    $lobby = [];
    foreach ($messages as $i => $m) if (($m['room'] ?? '') === 'lobby') $lobby[$i] = $m;
    $removed = [];
    if ($max > 0 && count($lobby) > $max) {
        $drop = count($lobby) - $max;
        foreach ($lobby as $i => $m) {
            if ($drop <= 0) break;
            $removed[$i] = true; $drop--;
        }
    }
    if ($maxBytes > 0) {
        $remaining = [];
        foreach ($messages as $i => $m) if (!isset($removed[$i]) && ($m['room'] ?? '') === 'lobby') $remaining[$i] = $m;
        $bytes = 0;
        foreach ($remaining as $m) $bytes += strlen(json_encode($m, JSON_UNESCAPED_UNICODE));
        foreach ($remaining as $i => $m) {
            if ($bytes <= $maxBytes) break;
            $bytes -= strlen(json_encode($m, JSON_UNESCAPED_UNICODE));
            $removed[$i] = true;
        }
    }
    if ($removed) {
        $messages = array_values(array_filter($messages, fn($m, $i) => !isset($removed[$i]), ARRAY_FILTER_USE_BOTH));
    }
    return count($removed);
}
function chatlite_lobby_daily_used($uid) {
    $today = date('Y-m-d');
    $n = 0;
    foreach (read_json('messages.json') as $m) {
        if (($m['room'] ?? '') === 'lobby' && ($m['user_id'] ?? '') === $uid && strpos((string)($m['time'] ?? ''), $today) === 0) $n++;
    }
    return $n;
}

// 每日任务累计次数（用于自动升级成长线）
function chatlite_econ_tasks_done($wallet) {
    $n = 0;
    foreach (($wallet['tasks'] ?? []) as $day => $items) {
        if (is_array($items)) $n += count(array_filter($items));
    }
    return $n;
}
function chatlite_promo_info($uid, $wallet = null, $user = null) {
    if (!$wallet) $wallet = chatlite_econ_wallet($uid);
    if (!$user) {
        foreach (read_json('users.json') as $u) if (($u['id'] ?? '') === $uid) { $user = $u; break; }
    }
    $created = strtotime((string)($wallet['created_at'] ?? ($user['created_at'] ?? '')));
    if (!$created) $created = time();
    $days = (int)floor((time() - $created) / 86400);
    $tasks = chatlite_econ_tasks_done($wallet);
    $best = max(intval($wallet['best_streak'] ?? 0), intval($wallet['streak'] ?? 0));
    $needDays = 7; $needTasks = 10; $needStreak = 3;
    $role = $user['role'] ?? ($_SESSION['user']['role'] ?? ROLE_USER);
    $eligible = ($role === ROLE_USER && $days >= $needDays && $tasks >= $needTasks && $best >= $needStreak);
    return [
        'eligible' => $eligible,
        'role' => intval($role),
        'days' => $days, 'need_days' => $needDays,
        'tasks' => $tasks, 'need_tasks' => $needTasks,
        'best_streak' => $best, 'need_streak' => $needStreak,
        'done' => ($days >= $needDays && $tasks >= $needTasks && $best >= $needStreak),
    ];
}
// 满足成长线自动升级为 VIP（版主及以上不变；管理员也可在后台授予）
function chatlite_promo_try($uid) {
    $info = chatlite_promo_info($uid);
    if (empty($info['eligible'])) return $info + ['promoted' => false];
    $users = read_json('users.json');
    $changed = false;
    foreach ($users as &$u) {
        if (($u['id'] ?? '') === $uid && intval($u['role'] ?? ROLE_USER) === ROLE_USER) {
            $u['role'] = ROLE_VIP;
            $u['promoted_at'] = date('Y-m-d H:i:s');
            $changed = true;
            if (($_SESSION['user']['id'] ?? '') === $uid) $_SESSION['user']['role'] = ROLE_VIP;
            break;
        }
    }
    unset($u);
    if ($changed) {
        write_json('users.json', $users);
        if (function_exists('notify_push')) notify_push($uid, '🎉 升级为 VIP', '你已完成成长线（注册满 7 天 / 累计完成 10 个每日任务 / 连续签到 3 天），自动获得 VIP 身份。', 'system');
    }
    return $info + ['promoted' => $changed];
}

// 房间父级标签：主服务器 / 社区 / 服务器（多父级）
function chatlite_room_parent_labels($r, $communities = null, $servers = null) {
    if ($communities === null) $communities = chatlite_communities();
    if ($servers === null) $servers = chatlite_servers();
    $cmap = []; foreach ($communities as $c) $cmap[$c['id'] ?? ''] = $c['name'] ?? '';
    $smap = []; foreach ($servers as $s) $smap[$s['id'] ?? ''] = $s['name'] ?? '';
    $labels = [];
    $ids = [];
    if (!empty($r['parent_ids']) && is_array($r['parent_ids'])) $ids = $r['parent_ids'];
    if (!empty($r['server_id'])) {
        $sid = $r['server_id'];
        if (isset($smap[$sid])) $labels[] = $smap[$sid];
        foreach ($servers as $s) {
            if (($s['id'] ?? '') === $sid && !empty($s['community_id']) && isset($cmap[$s['community_id']])) {
                array_unshift($labels, '🏛️ ' . $cmap[$s['community_id']]);
            }
        }
        if (!$labels) $labels[] = '服务器频道';
        return array_values(array_unique($labels));
    }
    foreach ($ids as $pid) {
        if ($pid === 'main') $labels[] = '主服务器';
        elseif (isset($cmap[$pid])) $labels[] = '🏛️ ' . $cmap[$pid];
        elseif (isset($smap[$pid])) $labels[] = '🖥️ ' . $smap[$pid];
    }
    if (!$labels) $labels[] = '主服务器';
    return array_values(array_unique($labels));
}
