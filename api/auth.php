<?php
/**
 * 认证 API - 登录 / 注册 / 登出 / 资料 / 改密
 *
 * 密码流程（v2）：
 *   1. 前端 POST prelogin → 拿到该账号的 pwd_algo 与 salt（新账号）
 *   2. 前端计算 SHA-256(salt + ":" + 密码)，只把摘要发过来
 *   3. 服务端用 bcrypt 再哈希摘要后存 JSON
 * 旧账号（bcrypt 明文）首次登录会发送一次原文，成功后自动升级为上述方案。
 */
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');

$action = $_GET['action'] ?? $_POST['action'] ?? '';

switch ($action) {
    case 'prelogin':       handle_prelogin(); break;
    case 'login':          handle_login(); break;
    case 'register':       handle_register(); break;
    case 'logout':         handle_logout(); break;
    case 'check':          handle_check(); break;
    case 'avatars':        handle_avatars(); break;
    case 'update_profile': handle_update_profile(); break;
    case 'change_password':handle_change_password(); break;
    case 'set_avatar':     handle_set_avatar(); break;
    case 'slider_verify':  handle_slider(); break;
    default:               echo json_encode(['error' => '未知操作']); break;
}

function auth_input() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $_POST;
}

function find_login_user($type, $code, $email) {
    if ($type === 'code') {
        $code = strtoupper(trim($code));
        return $code === '' ? null : get_user('code', $code);
    }
    $email = strtolower(trim($email));
    return $email === '' ? null : get_user('email', $email);
}

// ===== 登录失败限流（同一账号 + IP，10 分钟内 5 次） =====
function attempt_key($identifier) {
    return strtolower(trim($identifier)) . '|' . ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
}

function rate_check($key) { return rate_remaining($key) <= 0; }
function rate_remaining($key) {
    $all = read_json('login_attempts.json');
    $row = $all[$key] ?? null;
    if (!$row || ($row['fail'] ?? 0) < 5) return 0;
    $left = 600 - (time() - (int)($row['last'] ?? 0));
    return $left > 0 ? $left : 0;
}
function rate_fail($key) {
    $all = read_json('login_attempts.json');
    $now = time();
    foreach ($all as $k => $v) {
        if ($now - ($v['last'] ?? 0) > 3600) unset($all[$k]);
    }
    $row = $all[$key] ?? ['fail' => 0, 'first' => $now];
    if ($now - ($row['first'] ?? $now) > 600) { $row['fail'] = 0; $row['first'] = $now; }
    $row['fail'] = ($row['fail'] ?? 0) + 1;
    $row['last'] = $now;
    $all[$key] = $row;
    if (count($all) > 500) $all = array_slice($all, -500, null, true);
    write_json('login_attempts.json', $all);
    return $row['fail'];
}

function rate_clear($key) {
    $all = read_json('login_attempts.json');
    if (isset($all[$key])) {
        unset($all[$key]);
        write_json('login_attempts.json', $all);
    }
}

// 登录第一步：告诉前端该账号用哪种哈希、盐是什么
function handle_prelogin() {
    $input = auth_input();
    $type = ($input['type'] ?? 'email') === 'code' ? 'code' : 'email';
    $user = find_login_user($type, $input['code'] ?? '', $input['email'] ?? '');
    if (!$user) {
        echo json_encode(['exists' => false]);
        return;
    }
    if (empty($user['status'])) {
        echo json_encode(['error' => '账号已被禁用']);
        return;
    }
    $algo = $user['pwd_algo'] ?? 'bcrypt';
    echo json_encode([
        'exists' => true,
        'algo'   => $algo,
        'salt'   => $user['pwd_salt'] ?? '',
        'hint'   => $algo === 'bcrypt-sha256' ? 'sha256-salt' : 'legacy-upgrade',
    ]);
}

function handle_login() {
    $input = auth_input();
    $type = ($input['type'] ?? 'email') === 'code' ? 'code' : 'email';
    $code = trim($input['code'] ?? '');
    $email = trim($input['email'] ?? '');
    $password = (string)($input['password'] ?? '');
    $prehash = !empty($input['prehash']);

    if ($type === 'code' && $code === '') {
        echo json_encode(['error' => '请输入用户编码']); return;
    }
    if ($type === 'email') {
        if ($email === '') { echo json_encode(['error' => '请输入邮箱地址']); return; }
        if (!preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $email)) {
            echo json_encode(['error' => '邮箱格式不正确']); return;
        }
    }

    $user = find_login_user($type, $code, $email);
    if (!$user) {
        echo json_encode(['error' => $type === 'code' ? '用户编码不存在' : '该邮箱未注册，请先注册']);
        return;
    }
    if (empty($user['status'])) {
        echo json_encode(['error' => '账号已被禁用']); return;
    }
    if (empty($user['password_hash'])) {
        echo json_encode(['error' => '该账号未设置密码，请联系管理员初始化']); return;
    }
    if ($password === '') {
        echo json_encode(['error' => '请输入密码']); return;
    }

    $identifier = $type === 'code' ? $code : $email;
    $key = attempt_key($identifier);
    $locked = rate_remaining($key);
    if ($locked > 0) {
        $mins = max(1, (int)ceil($locked / 60));
        echo json_encode(['error' => '尝试次数过多，请 ' . $mins . ' 分钟后再试', 'retry_after' => $locked]); return;
    }

    $algo = $user['pwd_algo'] ?? 'bcrypt';
    if ($algo === 'bcrypt-sha256' && !$prehash) {
        echo json_encode(['error' => '登录组件版本过旧，请刷新页面（Ctrl+F5）后重试']); return;
    }
    if ($algo !== 'bcrypt-sha256' && $prehash) {
        // 前端拿到的旧 salt 已过期（管理员刚升级过密码），让用户重试一次
        echo json_encode(['error' => '账号密码状态已更新，请重试']); return;
    }
    if (!user_pwd_verify($password, $user, $prehash)) {
        $fails = rate_fail($key);
        $left = max(0, 5 - (int)$fails);
        if ($left <= 0) {
            echo json_encode(['error' => '密码错误次数过多，已锁定 10 分钟，请稍后再试', 'lockout' => 600]);
        } else {
            echo json_encode(['error' => '密码错误，还可尝试 ' . $left . ' 次', 'attempts_left' => $left]);
        }
        return;
    }

    // 旧账号 → 透明升级为加盐摘要
    $wasLegacy = user_is_legacy_pwd($user);
    if ($wasLegacy) {
        $upgraded = user_pwd_upgrade_legacy($user, $password);
        $users = read_json('users.json');
        foreach ($users as &$u) {
            if ($u['id'] === $user['id']) {
                $u = array_merge($u, $upgraded);
                $user = $u;
                break;
            }
        }
        unset($u);
        write_json('users.json', $users);
    }

    rate_clear($key);

    $safe = public_user($user);
    $_SESSION['user'] = $safe;
    $_SESSION['login_time'] = time();

    $log = read_json('login_log.json');
    $log[] = [
        'user_id' => $user['id'],
        'name'    => $user['name'],
        'time'    => date('Y-m-d H:i:s'),
        'ip'      => $_SERVER['REMOTE_ADDR'] ?? 'unknown'
    ];
    if (count($log) > 200) $log = array_slice($log, -200);
    write_json('login_log.json', $log);

    echo json_encode([
        'success'     => true,
        'user'        => $safe,
        'pwd_default' => !empty($user['pwd_default']),
        'upgraded'    => $wasLegacy,
        'redirect'    => 'index.php'
    ]);
}

function handle_register() {
    $input = auth_input();
    $name = trim($input['name'] ?? '');
    $email = strtolower(trim($input['email'] ?? ''));
    $digest = strtolower(trim($input['password'] ?? ''));
    $salt = strtolower(trim($input['salt'] ?? ''));
    $prehash = !empty($input['prehash']);
    $pwdLen = (int)($input['pwd_len'] ?? 0);

    if ($name === '' || mb_strlen($name) > 20) {
        echo json_encode(['error' => '昵称长度 1-20 个字符']); return;
    }
    if (!preg_match('/^[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}$/', $email)) {
        echo json_encode(['error' => '请输入有效的邮箱地址']); return;
    }
    if (get_user('email', $email)) {
        echo json_encode(['error' => '该邮箱已注册']); return;
    }
    if (!$prehash || !preg_match('/^[a-f0-9]{64}$/', $digest)) {
        echo json_encode(['error' => '密码需要加密后提交，请刷新页面重试']); return;
    }
    if (!preg_match('/^[a-f0-9]{32}$/', $salt)) {
        echo json_encode(['error' => '注册参数异常，请刷新页面重试']); return;
    }
    if ($pwdLen < 6) {
        echo json_encode(['error' => '密码至少 6 个字符']); return;
    }

    $users = read_json('users.json');
    $user_id = 'u_' . uniqid();
    $user_code = strtoupper(substr(md5($email . time() . random_int(100, 999)), 0, 8));

    $pwd = user_pwd_set_digest($digest, $salt);
    $new_user = array_merge([
        'id'       => $user_id,
        'code'     => $user_code,
        'code_hash'=> user_code_hash($user_code),
        'name'     => $name,
        'email'    => $email,
        'avatar'   => '',
        'role'     => ROLE_USER,
        'created_at' => date('Y-m-d H:i:s'),
        'status'   => 1,
    ], $pwd);

    $users[] = $new_user;
    write_json('users.json', $users);

    $safe = public_user($new_user);
    $_SESSION['user'] = $safe;
    $_SESSION['login_time'] = time();

    echo json_encode([
        'success' => true,
        'user' => $safe,
        'message' => '注册成功！你的用户编码：' . $user_code . "\n密码已使用加盐哈希保存，请牢记。",
        'redirect' => 'index.php'
    ]);
}

function handle_logout() {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    echo json_encode(['success' => true]);
}

function handle_check() {
    if (!empty($_SESSION['user'])) {
        echo json_encode(['logged_in' => true, 'user' => $_SESSION['user']]);
    } else {
        echo json_encode(['logged_in' => false]);
    }
}

function handle_avatars() {
    require_login();
    $users = read_json('users.json');
    $map = [];
    foreach ($users as $u) $map[$u['id']] = $u['avatar'] ?? '';
    echo json_encode(['avatars' => $map]);
}

function handle_update_profile() {
    require_login();
    $input = auth_input();
    $name = trim($input['name'] ?? '');
    if ($name === '' || mb_strlen($name) > 20) {
        echo json_encode(['error' => '昵称长度 1-20 个字符']); return;
    }
    $bio = trim($input['bio'] ?? '');
    if (mb_strlen($bio) > 60) {
        echo json_encode(['error' => '个性签名最多 60 字']); return;
    }
    $users = read_json('users.json');
    foreach ($users as &$u) {
        if ($u['id'] === $_SESSION['user']['id']) {
            $u['name'] = $name;
            $u['bio'] = $bio;
            $_SESSION['user']['name'] = $name;
            $_SESSION['user']['bio'] = $bio;
            break;
        }
    }
    unset($u);
    write_json('users.json', $users);
    echo json_encode(['success' => true, 'user' => public_user($_SESSION['user'])]);
}

function handle_change_password() {
    require_login();
    $input = auth_input();
    $old = (string)($input['old_password'] ?? '');
    $oldPrehash = !empty($input['old_prehash']);
    $newDigest = strtolower(trim($input['new_password'] ?? ''));
    $newSalt = strtolower(trim($input['new_salt'] ?? ''));
    $pwdLen = (int)($input['pwd_len'] ?? 0);

    if ($newDigest === '' || !preg_match('/^[a-f0-9]{64}$/', $newDigest)) {
        echo json_encode(['error' => '新密码需要加密后提交，请刷新页面重试']); return;
    }
    if (!preg_match('/^[a-f0-9]{32}$/', $newSalt)) {
        echo json_encode(['error' => '修改参数异常，请刷新页面重试']); return;
    }
    if ($pwdLen < 6) { echo json_encode(['error' => '新密码至少 6 个字符']); return; }

    $users = read_json('users.json');
    $idx = null; $me = null;
    foreach ($users as $i => $u) {
        if ($u['id'] === $_SESSION['user']['id']) { $idx = $i; $me = $u; break; }
    }
    if ($me === null) { echo json_encode(['error' => '账号不存在']); return; }

    if (!empty($me['password_hash'])) {
        if ($old === '') { echo json_encode(['error' => '请输入当前密码']); return; }
        $algo = $me['pwd_algo'] ?? 'bcrypt';
        if ($algo === 'bcrypt-sha256' && !$oldPrehash) {
            echo json_encode(['error' => '请刷新页面后重试']); return;
        }
        if (!user_pwd_verify($old, $me, $oldPrehash)) {
            echo json_encode(['error' => '当前密码不正确']); return;
        }
    }

    $users[$idx] = array_merge($me, user_pwd_set_digest($newDigest, $newSalt));
    write_json('users.json', $users);
    $_SESSION['user'] = public_user($users[$idx]);
    echo json_encode(['success' => true, 'message' => '密码已更新（已升级为加盐哈希）']);
}

function handle_set_avatar() {
    require_login();
    $input = auth_input();
    $avatar = trim($input['avatar'] ?? '');
    $allowed = ['', 'preset_bear.png'];
    if (!in_array($avatar, $allowed)) {
        echo json_encode(['error' => '非法的头像']); return;
    }
    $users = read_json('users.json');
    $old = $_SESSION['user']['avatar'] ?? '';
    foreach ($users as &$u) {
        if ($u['id'] === $_SESSION['user']['id']) {
            $u['avatar'] = $avatar;
            break;
        }
    }
    unset($u);
    write_json('users.json', $users);
    // 切回预设/默认头像时，顺手删掉之前上传的自定义头像文件
    if ($old && $old !== $avatar && strpos($old, 'preset_') !== 0 && strpos($old, '..') === false) {
        $oldFile = UPLOAD_DIR . '/' . basename($old);
        if (is_file($oldFile)) @unlink($oldFile);
    }
    $_SESSION['user']['avatar'] = $avatar;
    echo json_encode(['success' => true, 'avatar' => $avatar]);
}

function handle_slider() {
    // 兼容旧前端：数学验证已在前端完成，这里只回执
    echo json_encode(['verified' => true, 'challenge' => rand(30, 70)]);
}
