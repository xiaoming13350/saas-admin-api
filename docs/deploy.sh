#!/usr/bin/env bash
# ==============================================================================
# Laravel 项目新服务器部署脚本（宝塔 + Nginx + PHP-FPM）
#
# 用法（在服务器项目目录下执行）：
#   bash docs/deploy.sh              # 预检 + 完整部署
#   bash docs/deploy.sh --check      # 仅预检，不改动任何东西
#
# 前置条件（宝塔面板一次性配置，见 docs/DEPLOY-CHECK.md 第一节）：
#   - PHP 8.2 的 disable_functions 已移除 putenv,proc_open,exec,shell_exec 等
#   - 已安装必需扩展：gd pdo_mysql mbstring openssl fileinfo curl zip dom ...
#   - 站点运行目录已设为 /public
# ==============================================================================

set -e

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
cd "$APP_DIR"

CHECK_ONLY=0
[ "$1" = "--check" ] && CHECK_ONLY=1

echo "========== Laravel 部署预检 =========="
echo "项目目录: $APP_DIR"

# 1. PHP 版本
PHP_VER=$(php -r 'echo PHP_VERSION;')
echo "PHP 版本: $PHP_VER"

# 2. 检查 disable_functions
DISABLED=$(php -r 'echo ini_get("disable_functions");')
BLOCKED=""
for fn in putenv proc_open exec shell_exec system popen symlink; do
    echo ",$DISABLED," | grep -q ",$fn," && BLOCKED="$BLOCKED $fn"
done
if [ -n "$BLOCKED" ]; then
    echo "✗ 危险：disable_functions 仍禁用:$BLOCKED"
    echo "  请到宝塔 → PHP 8.2 → 配置修改 → disable_functions 中删除后重试"
    exit 1
else
    echo "✓ 必需函数未被禁用"
fi

# 3. 检查扩展
REQUIRED_EXTS="gd pdo_mysql mbstring openssl fileinfo curl zip dom iconv bcmath"
MISSING=""
for ext in $REQUIRED_EXTS; do
    php -m | grep -qi "^$ext$" || MISSING="$MISSING $ext"
done
if [ -n "$MISSING" ]; then
    echo "✗ 缺少 PHP 扩展:$MISSING"
    echo "  请到宝塔 → PHP 8.2 → 安装扩展"
    exit 1
else
    echo "✓ 必需扩展齐全"
fi

# 4. 检查 Composer
if ! command -v composer >/dev/null 2>&1; then
    echo "✗ 未找到 composer"
    exit 1
fi
echo "✓ Composer: $(composer --version 2>/dev/null | head -1)"

# 5. 检查目录结构
[ -f artisan ] && [ -d public ] || { echo "✗ 不是 Laravel 项目根目录"; exit 1; }
[ -f .env ] && echo "✓ .env 已存在" || echo "ℹ .env 不存在，稍后将从 .env.example 复制"

if [ "$CHECK_ONLY" -eq 1 ]; then
    echo "========== 预检完成（未修改任何文件）=========="
    exit 0
fi

echo ""
echo "========== 开始部署 =========="

# 6. 安装依赖
if [ ! -d vendor ] || [ ! -f vendor/autoload.php ]; then
    echo "[1/7] 安装 Composer 依赖..."
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader
else
    echo "[1/7] vendor 已存在，检查依赖..."
    COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --quiet
fi

# 7. 准备 .env
if [ ! -f .env ]; then
    echo "[2/7] 从模板复制 .env..."
    cp .env.example .env
    echo "  ⚠ 请编辑 .env 填写数据库账号密码、APP_URL、APP_ENV=production、TELESCOPE_ENABLED=false"
    echo "  编辑完成后重新执行: bash docs/deploy.sh"
    exit 0
else
    echo "[2/7] .env 已存在，跳过复制"
fi

# 8. 生产安全配置提醒
APP_ENV=$(grep -E "^APP_ENV=" .env | cut -d= -f2 | tr -d '\r')
TELESCOPE=$(grep -E "^TELESCOPE_ENABLED=" .env | cut -d= -f2 | tr -d '\r')
if [ "$APP_ENV" = "local" ] || [ "$TELESCOPE" = "true" ]; then
    echo "  ⚠ 警告：APP_ENV=$APP_ENV / TELESCOPE_ENABLED=$TELESCOPE"
    echo "    生产环境建议设为 APP_ENV=production 且 TELESCOPE_ENABLED=false"
fi

# 9. 关键：先清缓存，再生成密钥（否则 route:cache 签名不匹配）
echo "[3/7] 清空所有缓存..."
php artisan optimize:clear

# 10. 生成 APP_KEY
APP_KEY=$(grep -E "^APP_KEY=" .env | cut -d= -f2 | tr -d '\r')
if [ -z "$APP_KEY" ]; then
    echo "[4/7] 生成 APP_KEY..."
    php artisan key:generate --force
else
    echo "[4/7] APP_KEY 已存在，跳过"
fi

# 11. 生成 JWT_SECRET
JWT_SECRET=$(grep -E "^JWT_SECRET=" .env | cut -d= -f2 | tr -d '\r')
if [ -z "$JWT_SECRET" ] || echo "$JWT_SECRET" | grep -q "please-generate"; then
    echo "[5/7] 生成 JWT_SECRET..."
    php artisan jwt:secret --force
else
    echo "[5/7] JWT_SECRET 已存在，跳过"
fi

# 12. 重建缓存
echo "[6/7] 重建配置与路由缓存..."
php artisan config:clear
php artisan config:cache
php artisan route:clear
php artisan route:cache

# 13. 目录权限
echo "[7/7] 检查目录..."
mkdir -p storage/framework/{cache/data,sessions,views} bootstrap/cache public/uploads
chmod -R 775 storage bootstrap/cache 2>/dev/null || true

echo ""
echo "========== 部署完成 =========="
echo "请接着完成："
echo "  1. 导入数据库 SQL（含 daily 表）"
echo "  2. 宝塔站点运行目录设为 /public"
echo "  3. 外部用 curl 或 Postman 验证接口（不要只测浏览器）"
echo ""
echo "快速自检："
echo "  php artisan route:list | head -20"
echo "  curl -I https://你的域名/health"
