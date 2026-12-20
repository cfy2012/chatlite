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
    if ($role <= ROLE_ADMIN) return true;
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
