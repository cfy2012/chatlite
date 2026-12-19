<?php
/**
 * 上传 API - 头像 / 聊天图片 / 语音
 * 注意：本接口只输出 JSON。为避免 PHP 警告/弃用提示污染响应体导致前端
 * JSON 解析失败（表现为「上传失败」），这里关闭错误输出。
 */
error_reporting(0);
ini_set('display_errors', '0');
require_once __DIR__ . '/../config.php';
header('Content-Type: application/json; charset=utf-8');
require_login();

$action = $_GET['action'] ?? '';

// 上传图片/语音前，顺手清理一次过期文件（6 小时自动删除）
if ($action === 'image' || $action === 'voice') {
    $expire = 6 * 3600;
    $sweep = function ($dir) use ($expire) {
        if (!is_dir($dir)) return;
        $dh = opendir($dir);
        if (!$dh) return;
        while (($f = readdir($dh)) !== false) {
            if ($f === '.' || $f === '..') continue;
            $p = $dir . '/' . $f;
            if (is_file($p) && filemtime($p) < (time() - $expire)) @unlink($p);
        }
        closedir($dh);
    };
    $sweep(CHAT_IMG_DIR);
    $sweep(CHAT_VOICE_DIR);
}

if ($action === 'avatar') {
    // 处理头像上传（原逻辑）
    if (empty($_FILES['avatar'])) {
        echo json_encode(['error' => '请选择文件']);
        exit;
    }

    $file = $_FILES['avatar'];
    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif', 'image/x-png', 'image/bmp', 'image/x-ms-bmp'];
    $max_size = MAX_UPLOAD_SIZE;

    if ($file['error'] !== UPLOAD_ERR_OK) {
        echo json_encode(['error' => '上传失败，错误码：' . $file['error']]);
        exit;
    }
    if ($file['size'] > $max_size) {
        echo json_encode(['error' => '文件大小不能超过 2MB']);
        exit;
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';

    if (!in_array($mime, $allowed)) {
        // 退而求其次：用原始扩展名兜底（部分手机上报的 MIME 不可靠）
        $origExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $okExt = ['jpg','jpeg','png','gif','webp','heic','heif','bmp'];
        if (!in_array($origExt, $okExt)) {
            echo json_encode(['error' => '仅支持 JPG/PNG/GIF/WebP/HEIC 等图片格式']);
            exit;
        }
        $ext = ($origExt === 'jpeg') ? 'jpg' : $origExt;
    } else {
        $user_id = $_SESSION['user']['id'];
        switch ($mime) {
            case 'image/jpeg': $ext = 'jpg';  break;
            case 'image/png':
            case 'image/x-png': $ext = 'png';  break;
            case 'image/gif':  $ext = 'gif';  break;
            case 'image/webp': $ext = 'webp'; break;
            case 'image/heic':
            case 'image/heif': $ext = 'heic'; break;
            case 'image/bmp':
            case 'image/x-ms-bmp': $ext = 'bmp'; break;
            default:           $ext = 'jpg';  break;
        }
    }
    $user_id = $_SESSION['user']['id'];
    // 真图片校验：防止把非图片文件改名成 .jpg 冒充头像（HEIC 浏览器端少见，交给 finfo）
    if (!in_array($mime, ['image/heic', 'image/heif'])) {
        $imgInfo = @getimagesize($file['tmp_name']);
        if (!$imgInfo) {
            echo json_encode(['error' => '文件不是有效的图片']);
            exit;
        }
    }
    $filename = $user_id . '_' . time() . '.' . $ext;
    $dest = UPLOAD_DIR . '/' . $filename;

    // 删除旧头像（只允许删除上传目录下的文件）
    $old_avatar = $_SESSION['user']['avatar'] ?? '';
    if ($old_avatar && strpos($old_avatar, 'preset_') !== 0 && strpos($old_avatar, '..') === false) {
        $oldPath = UPLOAD_DIR . '/' . basename($old_avatar);
        if (file_exists($oldPath)) @unlink($oldPath);
    }

    if (move_uploaded_file($file['tmp_name'], $dest)) {
        // 更新用户头像
        $users = read_json('users.json');
        foreach ($users as &$u) {
            if ($u['id'] === $user_id) {
                $u['avatar'] = $filename;
                $_SESSION['user']['avatar'] = $filename;
                break;
            }
        }
        write_json('users.json', $users);
        echo json_encode(['success' => true, 'avatar' => $filename]);
    } else {
        echo json_encode(['error' => '文件保存失败']);
    }
} elseif ($action === 'image') {
    // 聊天图片上传
    if (empty($_FILES['image'])) {
        echo json_encode(['error' => '请选择文件']);
        exit;
    }
    $file = $_FILES['image'];
    $allowed = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/heic', 'image/heif', 'image/x-png', 'image/bmp', 'image/x-ms-bmp'];
    $max_size = 5 * 1024 * 1024; // 5MB
    if ($file['error'] !== UPLOAD_ERR_OK) { echo json_encode(['error' => '上传失败']); exit; }
    if ($file['size'] > $max_size) { echo json_encode(['error' => '图片不能超过 5MB']); exit; }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
    if (!in_array($mime, $allowed)) {
        $origExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $okExt = ['jpg','jpeg','png','gif','webp','heic','heif','bmp'];
        if (!in_array($origExt, $okExt)) { echo json_encode(['error' => '仅支持 JPG/PNG/GIF/WebP/HEIC 等图片']); exit; }
        $ext = ($origExt === 'jpeg') ? 'jpg' : $origExt;
    } else {
        switch ($mime) {
            case 'image/jpeg': $ext = 'jpg';  break;
            case 'image/png':
            case 'image/x-png': $ext = 'png';  break;
            case 'image/gif':  $ext = 'gif';  break;
            case 'image/webp': $ext = 'webp'; break;
            case 'image/heic':
            case 'image/heif': $ext = 'heic'; break;
            case 'image/bmp':
            case 'image/x-ms-bmp': $ext = 'bmp'; break;
            default:           $ext = 'jpg';  break;
        }
    }
    $user_id = $_SESSION['user']['id'];
    $filename = $user_id . '_' . time() . '_' . substr(md5(uniqid()), 0, 6) . '.' . $ext;
    $dest = CHAT_IMG_DIR . '/' . $filename;
    if (move_uploaded_file($file['tmp_name'], $dest)) {
        echo json_encode(['success' => true, 'url' => 'uploads/images/' . $filename]);
    } else {
        echo json_encode(['error' => '保存失败']);
    }
} elseif ($action === 'voice') {
    // 语音消息上传（MediaRecorder → webm/ogg/mp3）
    if (empty($_FILES['voice'])) {
        echo json_encode(['error' => '请选择文件']);
        exit;
    }
    $file = $_FILES['voice'];
    $max_size = 10 * 1024 * 1024; // 10MB
    if ($file['error'] !== UPLOAD_ERR_OK) { echo json_encode(['error' => '上传失败']); exit; }
    if ($file['size'] > $max_size) { echo json_encode(['error' => '语音不能超过 10MB']); exit; }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
    $extMap = [
        'audio/webm' => 'webm',
        'audio/ogg'  => 'ogg',
        'audio/mpeg' => 'mp3',
        'audio/mp4'  => 'm4a',
        'audio/x-m4a'=> 'm4a',
        'audio/wav'  => 'wav'
    ];
    $ext = $extMap[$mime] ?? 'webm';
    $user_id = $_SESSION['user']['id'];
    $filename = $user_id . '_' . time() . '_' . substr(md5(uniqid()), 0, 6) . '.' . $ext;
    $dest = CHAT_VOICE_DIR . '/' . $filename;
    if (move_uploaded_file($file['tmp_name'], $dest)) {
        echo json_encode(['success' => true, 'url' => 'uploads/voice/' . $filename, 'duration' => intval($_POST['duration'] ?? 0)]);
    } else {
        echo json_encode(['error' => '保存失败']);
    }
} else {
    echo json_encode(['error' => '未知操作']);
}