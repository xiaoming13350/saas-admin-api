# Laravel 项目新服务器部署规范（宝塔面板）

> 适用场景：宝塔 + Nginx + PHP-FPM 部署 Laravel 9（sass-admin-api / saas-admin-api）。
> 目标：把 2026-12-29 踩过的坑全部前置到「预检」和「脚本」，杜绝重复排查。

## 一、宝塔端一次性预检（每台新服务器做一次）

### 1. PHP 8.2 解除函数禁用【最关键】

宝塔 → 软件商店 → PHP 8.2 → 设置 → 配置修改 → `disable_functions`

**必须从禁用列表里删除**这些函数（Composer 和 Laravel 运行必需）：

```
putenv,proc_open,exec,shell_exec,system,passthru,popen,symlink,readlink
```

保存后点「重启 PHP」。

> 现象对照：不删 `putenv` 会导致 `composer` 直接报 `Call to undefined function Composer\XdebugHandler\putenv()`，vendor 永远装不全，后续报 `QrCodeServiceProvider.php: Failed to open stream`。

### 2. PHP 扩展核对

宝塔 → PHP 8.2 → 设置 → 安装扩展，确认以下已装：

```
gd  pdo_mysql  mbstring  openssl  fileinfo  curl  zip
dom  libxml  xml  ctype  iconv  json  tokenizer  bcmath
```

一键核对：

```
php -m
```

### 3. 站点设置

宝塔 → 网站 → 添加站点 → 设置：

| 项 | 值 |
|----|-----|
| 网站目录 | `/www/wwwroot/项目名` |
| **运行目录** | **`/public`**（Laravel 必须，否则暴露源码且路由失效） |
| PHP 版本 | 8.2 |
| SSL | 按需开启，确认证书有效 |

### 4. 防火墙与安全组

- 宝塔 → 安全 → 系统防火墙：确认 `80`、`443`、`22` 放行
- 阿里云 ECS 控制台 → 安全组：确认入方向放行 `TCP 80`、`TCP 443`

---

## 二、代码部署（一键脚本）

在服务器项目目录下执行：

```
cd /www/wwwroot/项目名
```

```
bash docs/deploy.sh
```

脚本会按顺序完成：预检 → `composer install` → `.env` 配置 → 生成 `APP_KEY`/`JWT_SECRET` → 清缓存 → 重建缓存。

如果你更想手动执行，严格按下面顺序（**顺序不能乱，尤其第 4、5 步**）：

```
git clone <仓库地址> /www/wwwroot/项目名
```

```
cd /www/wwwroot/项目名
```

```
composer install --no-dev --optimize-autoloader
```

```
cp .env.example .env && vi .env
```

```
php artisan optimize:clear
```

```
php artisan key:generate
```

```
php artisan jwt:secret
```

```
php artisan config:cache
```

```
php artisan route:cache
```

⚠️ **`key:generate` 之前必须先 `optimize:clear`**，否则旧的 `route:cache` 里闭包签名与新旧密钥不匹配，会报 `Your serialized closure might have been modified or it's unsafe to be unserialized`。

---

## 三、.env 生产配置必改项

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://你的域名
TELESCOPE_ENABLED=false
DB_DATABASE=数据库名
DB_USERNAME=数据库账号
DB_PASSWORD=数据库密码
JWT_SECRET=          # 由 php artisan jwt:secret 生成，留空即可
```

> 教训：`APP_ENV=local` + `TELESCOPE_ENABLED=true` 曾把 50GB 根分区撑到 81%，必须一开始就关掉。

---

## 四、部署验收（必须从外部测 API，不能只看浏览器）

**① 服务器本地自检**

```
php artisan route:list | head -20
```

```
curl -X POST https://你的域名/api/v1/login -H "Content-Type: application/x-www-form-urlencoded" -d "mobile=13817234578&password=666666&captcha=1"
```

期望：返回 JSON（如「验证码不正确」），说明接口链路通。

**② 从另一台机器 / 外部客户端测（关键）**

用 Postman / Apifox / 在线工具调同一个接口。浏览器能打开页面**不代表 API 能通**——TLS 指纹、HTTP/3、安全组等问题只影响 API 客户端，必须在验收阶段就暴露出来。

**③ 检查 Laravel 日志**

```
tail -50 storage/logs/laravel.log
```

**④ 定时任务**（如需考勤/客流同步）

宝塔 → 计划任务 → 添加每分钟执行：

```
cd /www/wwwroot/项目名 && php artisan schedule:run >> /dev/null 2>&1
```

---

## 五、常见报错速查表

| 报错 | 原因 | 解决 |
|------|------|------|
| `Call to undefined function Composer\XdebugHandler\putenv()` | 宝塔禁用了 `putenv` | 第一节放开函数 |
| `QrCodeServiceProvider.php: Failed to open stream` | vendor 没装全 | 放开函数后重跑 `composer install` |
| `No application encryption key has been specified` | `.env` 的 `APP_KEY` 为空 | `php artisan key:generate` |
| `Your serialized closure might have been modified...` | 生成 key 后未清旧 `route:cache` | `php artisan optimize:clear` 再重建缓存 |
| `Table 'xxx' doesn't exist` | 未导入数据库 | 导入 SQL（如 `daily` 表需从源库导出） |
| `404` 或暴露源码 | 站点运行目录不是 `/public` | 宝塔站点设置运行目录 `/public` |
| 根分区爆满 | Telescope 未关 + `APP_ENV=local` | `TELESCOPE_ENABLED=false` + `OPTIMIZE TABLE telescope_*` |
| 浏览器能开、API 工具 `ECONNRESET` | 非浏览器 TLS 握手被拦（HTTP/3 或 WAF） | 检查宝塔 WAF / 云 WAF Bot 防护，必要时关 HTTP/3 |

---

## 六、版本与同步

本项目采用语义化版本 `vMAJOR.MINOR.PATCH`：

- 向下兼容的 Bug 修复 → PATCH（`v1.0.1`）
- 新增功能且向下兼容 → MINOR（`v1.1.0`）
- 不兼容的 API 变更 / 架构重构 → MAJOR（`v2.0.0`）

打附注标签，备注写清变更内容（CI 会把 tag 备注作为 changelog 登记中台）：

```
git tag -a v1.1.0 -m "新增XXX功能；修复XXX问题"
```
