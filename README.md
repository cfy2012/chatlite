# ChatLite

一个 **纯 PHP + JSON 文件存储** 的轻量聊天室：不用 MySQL，不用 Redis，传上去就能跑。界面为 **Discord 风格**（服务器栏 + 频道栏 + 聊天区 + 成员栏），自带朋友圈、GitHub Pages 开源游戏库、社区站点广场和 PWA 离线支持。

> 当前版本：`2.0.0` · 作者：[@cfy2012](https://github.com/cfy2012) · 协议：MIT

## 功能

- **实时聊天**：多房间、私聊、图片/语音、@提醒、正在输入、已读回执、群公告、收藏。
- **Discord 式布局**：最左服务器栏（聊天 / 朋友圈 / 游戏 / 社区 / 通讯录 / 我 / GitHub），中间频道栏（房间即 `#` 文字频道），右侧在线成员列表，底部用户面板；消息改为无气泡行式排版。
- **社交入口**：朋友圈、游戏中心、社区广场、通讯录、我 都挂载在服务器栏，一键切换；移动端保留底部「消息 / 通讯录 / 发现 / 我」TabBar。
- **朋友圈**：封面、信息流、九宫格图片、点赞、评论、发布（图片自动压缩上传），支持链接卡片。
- **游戏中心**：不再内置旧小游戏，改为收藏 GitHub Pages / 开源网页游戏，站内 iframe 直接玩，可新窗口打开、全屏、刷新。
- **社区广场**：用户把自己的 GitHub Pages / 个人项目域名贴进来，自动抓标题、简介、favicon，识别 `*.github.io` 仓库，并自动发一条带链接的朋友圈。
- **六套主题**：`default（Discord）/ dark（午夜）/ warm（暖阳）/ nature（松林）/ ocean（深海）/ sunset（暮紫）`，全套深色 Discord 配色，颜色全部走 CSS 变量，朋友圈、游戏、社区、登录页同步换肤。
- **移动端适配**：`100dvh`、底部 TabBar、iOS 安全区、抽屉与视图层切换、游戏全屏。
- **哈希密码**：浏览器 `SHA-256(每用户随机盐 + ":" + 密码)`，服务端 `bcrypt` 再存；明文密码不落盘、不上传。旧账号首次登录自动透明升级。
- **PWA**：可安装、离线壳、快捷方式（大厅 / 建房 / 朋友圈 / 游戏）。

## 技术栈

| 层 | 选型 |
| --- | --- |
| 后端 | PHP 8.1+（推荐 8.3），无框架 |
| 存储 | `data/*.json`，文件锁写入 |
| 前端 | 原生 HTML / CSS / JavaScript，无构建步骤 |
| 图片 | GD 压缩（上传头像/聊天图/朋友圈图） |
| 部署 | Apache / Nginx / PHP 内置服务器均可 |

## 快速开始

### 1. 环境要求

- PHP **8.1+**，启用扩展：`mbstring`、`openssl`、`gd`、`fileinfo`（可选 `curl`）
- Web 服务器（Apache / Nginx / Caddy）或直接用 PHP 内置服务器
- 不需要数据库

### 2. 启动

```bash
git clone https://github.com/cfy2012/chatlite.git
cd chatlite

# 本地开发（PHP 8.3）
php -S 127.0.0.1:8080 -t .
```

浏览器打开 <http://127.0.0.1:8080/login.php>。

> Windows 便携版 PHP 需要把 `php.ini-development` 复制为 `php.ini`，并取消 `extension=mbstring`、`extension=openssl`、`extension=gd`、`extension=fileinfo` 的注释。

### 3. 目录权限

确保以下目录 **可写**：

```text
data/
uploads/
uploads/avatars/
uploads/images/
uploads/voice/
```

首次访问会自动创建 `data/*.json`、默认房间和默认管理员。

### 4. 默认管理员

| 登录方式 | 值 |
| --- | --- |
| 用户编码 | `ADMIN001` |
| 密码 | `超级管理员` |

首次登录会提示修改密码，并自动把旧格式哈希升级为「加盐摘要 + bcrypt」。**上线前务必改掉默认密码。**

## 密码方案

```text
浏览器                              服务端
  │  POST prelogin (email/code)       │
  │ ───────────────────────────────▶  │  返回 algo + 每用户随机 salt
  │                                   │
  │  digest = SHA-256(salt + ":" + pwd)
  │  POST login (digest, prehash=true)│
  │ ───────────────────────────────▶  │  bcrypt(digest) 与 JSON 中的 hash 比对
  │                                   │
  │  ◀─────────────────────────────── │  成功后写 session
```

- 新注册用户：前端生成 32 位十六进制盐，密码至少 6 位；服务端只收到摘要。
- 旧账号：`pwd_algo` 为空或 `bcrypt` 时，首次登录发送一次明文，校验成功后立即升级为 `bcrypt-sha256`。
- 登录失败限流：同一账号 + IP，10 分钟内最多 5 次，记录在 `data/login_attempts.json`，每次失败会提示剩余可尝试次数；被锁定时提示剩余分钟数。
  - 解除锁定：删除服务器上的 `data/login_attempts.json`，或命令行执行 `php tools/unlock_login.php ADMIN001`（`--all` 清空全部，`--list` 查看记录）。
- Session 中只保存 `public_user()` 过滤后的字段，不含 `password_hash` / `pwd_salt` / `pwd_algo`。

## 游戏库

游戏清单在 `data/games.json`，结构如下：

```json
{
  "id": "g_2048",
  "name": "2048",
  "icon": "🔢",
  "cat": "益智",
  "desc": "滑动合并数字，冲击 2048 方块。",
  "url": "https://gabrielecirulli.github.io/2048/",
  "repo": "https://github.com/gabrielecirulli/2048"
}
```

- 普通用户只能玩；管理员在「游戏中心 → ＋ 添加」里增删。
- 只接受公网 `http(s)` 地址；添加时会做 DNS/私网校验。
- 游戏必须允许被 iframe 嵌入（目标站点不能设置 `X-Frame-Options: DENY/SAMEORIGIN`），否则请用「↗ 新窗口打开」。

## 社区广场

用户在「发现 → 社区广场 → 发布站点」里贴一个地址即可：

- 自动补全 `https://`
- 拒绝 `localhost`、`.local`、私有 IP、无法解析的域名（防 SSRF）
- 抓取 `<title>` / `og:description` / favicon，失败不影响收录
- `*.github.io` 自动识别为 GitHub 仓库链接
- 每人最多 10 个站点，同一 URL 去重
- 发布成功自动写一条带 `link` 卡片的朋友圈（社区动态对所有人可见）
- 支持点赞、本人或管理员删除

> 依赖 `allow_url_fopen=On`；抓取超时 4 秒，只读前 256KB。若主机禁用外网请求，站点仍可收录，只是标题/简介为空。

## 配置

`config.php` 顶部的常量都可以用环境变量覆盖：

| 环境变量 | 默认值 | 说明 |
| --- | --- | --- |
| `CHATLITE_SITE_NAME` | `ChatLite` | 站点名 |
| `CHATLITE_GITHUB_USER` | `cfy2012` | GitHub 用户名（Octocat 入口、社区仓库识别） |
| `CHATLITE_GITHUB_REPO` | `chatlite` | 仓库名（README / Star 链接） |

其他可调参数：`MAX_UPLOAD_SIZE`（头像 2MB）、`MAX_MSG_PER_ROOM`（每房间 500 条）、`MAX_DATA_SIZE`（数据总上限 100MB）。

## 部署

### Apache

项目自带 `.htaccess`：

- `data/.htaccess`：拒绝所有直接访问
- `uploads/.htaccess`：禁止执行 PHP/CGI
- 根 `.htaccess`：Service Worker / manifest MIME、gzip、`X-Content-Type-Options`

确保 `AllowOverride All`，并启用 `mod_headers`、`mod_deflate`、`mod_mime`。

### Nginx

```nginx
server {
    listen 80;
    server_name chat.example.com;
    root /var/www/chatlite;
    index index.php;

    location /data/ { deny all; }
    location /uploads/ {
        location ~ \.php$ { deny all; }
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }
}
```

### 生产建议

- 全站 HTTPS（Session Cookie 建议加 `Secure` / `SameSite=Lax`）
- 定期备份 `data/` 与 `uploads/`
- 不要把 `data/users.json` 提交到公开仓库（`.gitignore` 已排除）
- 图片上传目录不要给执行权限
- 默认管理员密码上线前必须修改

## 目录结构

```text
chatlite/
├── api/                 # JSON 接口（auth / chat / moments / friends / games / sites / upload ...）
├── assets/
│   ├── css/
│   │   ├── app.css      # 社交层、TabBar、游戏、社区、移动端
│   │   ├── style.css    # 聊天主界面
│   │   └── themes/      # 六套主题变量
│   ├── js/
│   │   ├── pwd.js       # WebCrypto SHA-256 + 盐
│   │   ├── auth.js      # 登录 / 注册 / 改密
│   │   ├── chat.js      # 聊天主逻辑
│   │   └── social.js    # 朋友圈 / 发现 / 通讯录 / 我 / 游戏 / 社区
│   └── icons/
├── data/                # JSON 数据（运行时生成，默认不入库）
│   └── games.json       # 游戏库种子
├── uploads/             # 头像、聊天图、语音
├── config.php           # 常量、JSON 读写、密码、URL 校验、初始化
├── index.php            # 主界面
├── login.php            # 登录 / 注册
├── admin.php            # 管理后台
├── manifest.json        # PWA
├── sw.js                # Service Worker
└── .htaccess
```

## 推送到 GitHub

仓库已经 `git init` 并完成首次提交，直接：

```bash
git remote add origin https://github.com/cfy2012/chatlite.git
git branch -M main
git push -u origin main
```

如果远程仓库已有内容：

```bash
git pull --rebase origin main
git push -u origin main
```

## License

[MIT](LICENSE) © 2026 cfy2012
