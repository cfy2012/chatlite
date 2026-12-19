<?php
/**
 * 解锁被登录限流锁定的账号（仅命令行可用）
 *
 * 用法：
 *   php tools/unlock_login.php ADMIN001    清掉该账号（用户编码或邮箱）的全部失败记录
 *   php tools/unlock_login.php --all       清空全部失败记录
 *   php tools/unlock_login.php --list      查看当前失败记录
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit("仅允许在命令行运行。\n");
}

require_once __DIR__ . '/../config.php';

$file = __DIR__ . '/../data/login_attempts.json';
$all = is_file($file) ? read_json('login_attempts.json') : [];
$arg = trim($argv[1] ?? '');

if ($arg === '' || $arg === '-h' || $arg === '--help') {
    echo "用法:\n";
    echo "  php tools/unlock_login.php <用户编码或邮箱>   解锁指定账号\n";
    echo "  php tools/unlock_login.php --all             清空全部失败记录\n";
    echo "  php tools/unlock_login.php --list            查看失败记录\n";
    exit(0);
}

if ($arg === '--list') {
    if (!$all) { echo "当前没有失败记录。\n"; exit(0); }
    foreach ($all as $k => $v) {
        $left = max(0, 600 - (time() - (int)($v['last'] ?? 0)));
        echo sprintf("%s  fail=%d  剩余锁定=%ds\n", $k, $v['fail'] ?? 0, ($v['fail'] ?? 0) >= 5 ? $left : 0);
    }
    exit(0);
}

if ($arg === '--all') {
    write_json('login_attempts.json', []);
    echo "已清空全部登录失败记录。\n";
    exit(0);
}

$prefix = strtolower($arg) . '|';
$removed = 0;
foreach ($all as $k => $v) {
    if (strpos($k, $prefix) === 0) { unset($all[$k]); $removed++; }
}
write_json('login_attempts.json', $all);
echo $removed > 0 ? "已解锁 {$arg}（清除 {$removed} 条记录）。\n" : "未找到 {$arg} 的失败记录。\n";