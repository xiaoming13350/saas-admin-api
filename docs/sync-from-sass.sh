#!/usr/bin/env bash
# ==============================================================================
# 从 sass-admin-api (codeup 开发主仓库) 同步代码到 saas-admin-api (github)
#
# 背景：两个仓库 Git 历史完全独立（无共同祖先），不能 git merge。
#      采用「基线快照 + 增量补丁」方式同步，只同步源码，保留 saas 本地定制。
#
# 用法（在 Git Bash 中执行）：
#   bash docs/sync-from-sass.sh              # 预览：显示将要同步什么
#   bash docs/sync-from-sass.sh --apply      # 实际执行同步
#   bash docs/sync-from-sass.sh --apply --baseline  # 首次运行：记录基线
#
# 工作原理：
#   1. 首次运行时把当前 sass master 的源码快照存为 .sync-baseline（记录起点）
#   2. 之后每次同步：对 sass 从「基线」到「最新」生成补丁，应用到 saas
#   3. 同步完成后自动更新基线
# ==============================================================================

set -e

SRC="D:/phpstudy_pro/WWW/sass-admin-api"
DST="D:/phpstudy_pro/WWW/saas-admin-api"
BRANCH="master"

# saas 本地定制文件/目录，永不从 sass 覆盖
PROTECT=(
  ".env" ".env.example" ".gitattributes" ".gitignore" "README.md"
  ".github" "Dockerfile" "nginx.conf" "supervisord.conf" ".dockerignore"
  ".htaccess" "nginx.htaccess" "docs" "composer.lock" "storage" "public/uploads"
  "public/code" "public/qr" "public/documents"
)

# 只同步这些源码目录（避免带入 sass 的项目定制文件）
SYNC_PATHS=(
  "app" "routes" "config/sass.php.example" "resources/views" "database"
)

BASELINE_FILE="$DST/.sync-baseline"
APPLY=0
SETBASE=0
for arg in "$@"; do
  case "$arg" in
    --apply) APPLY=1 ;;
    --baseline) SETBASE=1 ;;
  esac
done

echo "========== sass → saas 代码同步 =========="
echo "源仓库: $SRC ($BRANCH)"
echo "目标仓库: $DST"

# 1. 更新源仓库
echo ""
echo "[1/5] 拉取 sass 最新代码..."
git -C "$SRC" fetch origin "$BRANCH" --quiet
git -C "$SRC" checkout "$BRANCH" --quiet
git -C "$SRC" pull --ff-only origin "$BRANCH" --quiet
SRC_HEAD=$(git -C "$SRC" rev-parse HEAD)
echo "  当前 sass HEAD: ${SRC_HEAD:0:8}"

# 2. 基线处理
if [ ! -f "$BASELINE_FILE" ] || [ "$SETBASE" -eq 1 ]; then
  echo "$SRC_HEAD" > "$BASELINE_FILE"
  echo "[2/5] 已记录基线: ${SRC_HEAD:0:8}"
  if [ "$APPLY" -eq 0 ] && [ "$SETBASE" -eq 1 ]; then
    echo "  基线已设置。后续有更新后再运行同步。"
    exit 0
  fi
  if [ "$APPLY" -eq 0 ]; then
    echo "  首次运行：已建立基线，本次无内容同步。"
    exit 0
  fi
fi

BASE=$(cat "$BASELINE_FILE")
echo "[2/5] 基线提交: ${BASE:0:8}"

if [ "$BASE" = "$SRC_HEAD" ]; then
  echo ""
  echo "✓ sass 没有新提交，无需同步。"
  exit 0
fi

# 3. 生成增量补丁
echo ""
echo "[3/5] 生成从 ${BASE:0:8} 到 ${SRC_HEAD:0:8} 的增量补丁..."
PATCH_FILE=$(mktemp)
git -C "$SRC" diff "$BASE" "$SRC_HEAD" -- "${SYNC_PATHS[@]}" > "$PATCH_FILE"

if [ ! -s "$PATCH_FILE" ]; then
  echo "  指定目录内无变更。"
  rm -f "$PATCH_FILE"
  echo "$SRC_HEAD" > "$BASELINE_FILE"
  exit 0
fi

echo "  补丁统计:"
git -C "$SRC" apply --stat "$PATCH_FILE" | sed 's/^/    /'
echo "  涉及提交:"
git -C "$SRC" log --oneline "$BASE..$SRC_HEAD" | sed 's/^/    /' | head -20

# 4. 检查保护文件是否被触及
echo ""
echo "[4/5] 检查更新是否触及 saas 本地定制文件..."
CONFLICT=0
for f in "${PROTECT[@]}"; do
  if grep -qE "^\+\+\+ b/${f}(/|$)|^--- a/${f}(/|$)" "$PATCH_FILE"; then
    echo "  ⚠️  补丁涉及保护项: $f （将跳过）"
    CONFLICT=1
  fi
done

if [ "$APPLY" -eq 0 ]; then
  echo ""
  echo "========== 预览模式（未做任何修改）=========="
  echo "以上补丁如确认无误，执行: bash docs/sync-from-sass.sh --apply"
  rm -f "$PATCH_FILE"
  exit 0
fi

# 5. 应用补丁
echo ""
echo "[5/5] 应用补丁到 saas..."
cd "$DST"
if git apply --check "$PATCH_FILE" 2>/dev/null; then
  git apply "$PATCH_FILE"
  echo "  ✓ 补丁应用成功"
else
  echo "  ⚠️  补丁无法直接应用（可能有冲突），尝试逐文件合并..."
  # 逐文件复制策略：只复制补丁中新增/修改的源码文件
  git -C "$SRC" diff "$BASE" "$SRC_HEAD" --name-only --diff-filter=ACM -- "${SYNC_PATHS[@]}" | while IFS= read -r f; do
    skip=0
    for p in "${PROTECT[@]}"; do
      case "$f" in "$p"|"$p"/*) skip=1; break ;; esac
    done
    if [ "$skip" -eq 0 ] && [ -f "$SRC/$f" ]; then
      mkdir -p "$DST/$(dirname "$f")"
      cp "$SRC/$f" "$DST/$f"
      echo "    复制: $f"
    fi
  done
fi

rm -f "$PATCH_FILE"
echo "$SRC_HEAD" > "$BASELINE_FILE"
echo ""
echo "========== 同步完成 =========="
echo "基线已更新为 ${SRC_HEAD:0:8}"
echo ""
echo "请执行以下检查："
echo "  1. git -C $DST status --short"
echo "  2. php artisan route:list | grep 新接口"
echo "  3. 提交: git -C $DST add -A && git commit -m '同步 sass 的 XXX 功能' && git push origin main"
