# sass → saas 代码同步指南

## 背景

- **开发主仓库**：`sass-admin-api`（阿里云 Codeup，分支 `master`）
  `https://codeup.aliyun.com/635a2fd2bb8b6ab5caaa8388/sass-admin-api.git`
- **交付仓库**：`saas-admin-api`（GitHub，分支 `main`）
  `https://github.com/xiaoming13350/saas-admin-api.git`

两个仓库**Git 历史完全独立（无共同祖先）**，无法直接 `git merge` 或 `git pull`。
因此采用「**基线快照 + 增量补丁**」方式同步。

## 核心原则

1. **单向同步**：只在 sass 开发，同步到 saas；绝不在 saas 反向改业务代码
2. **保留 saas 定制**：`.env*`、`.gitignore`、`.gitattributes`、`Dockerfile`、CI 配置、
   `docs/`、定时任务补入的 `app/Console` 等本地化内容**永不覆盖**
3. **基线驱动**：`.sync-baseline` 文件记录上次同步到的 sass 提交哈希，只同步此后的新提交

## 当前状态（2026-12-10）

- 同步基线：`5502ef76`（sass master 的「新增报表功能」）
- 报表功能已手动同步到 saas（8 个文件）
- saas 独有：Docker/CI 配置、Git 整改、API 文档、定时任务内核

## 日常同步流程

在 saas 项目目录下执行：

```bash
cd D:/phpstudy_pro/WWW/saas-admin-api

# 1. 预览：看看 sass 有哪些新提交、会改哪些文件（不实际修改）
bash docs/sync-from-sass.sh

# 2. 确认无误后，实际执行同步
bash docs/sync-from-sass.sh --apply

# 3. 检查改动
git status --short
git diff --stat

# 4. 验证语法与路由
php artisan route:list | grep -i 新功能关键字

# 5. 提交并推送到 GitHub
git add -A
git commit -m "同步 sass 的 XXX 功能"
git push origin main
```

## 脚本做了什么

`docs/sync-from-sass.sh` 自动完成：

1. 拉取 sass master 最新代码
2. 读取 `.sync-baseline` 中的上次同步点
3. 生成 `基线..最新` 的增量补丁（仅限 `app/`、`routes/`、`config/sass.php.example`、`resources/views/`、`database/`）
4. 检测补丁是否触及受保护文件，触及则跳过
5. 应用补丁（失败时降级为逐文件复制），成功后自动更新基线

## 保护清单（不会被覆盖）

```
.env  .env.example  .gitattributes  .gitignore  README.md
.github/  Dockerfile  nginx.conf  supervisord.conf  .dockerignore
.htaccess  nginx.htaccess
docs/  composer.lock  storage/  public/uploads/  public/code/  public/qr/  public/documents/
```

## 如果 saas 端也改了同一个业务文件怎么办

脚本应用补丁时若检测到冲突，会降级为「逐文件复制」，直接用 sass 的版本覆盖。
因此**约定：业务代码只在 sass 改**。如果确实需要在 saas 做定制（比如上面
`TanAoDataController.php` 的接口端口 9998→9999），要么：

- 把定制也 reflect 回 sass（让两边一致），或
- 把该文件加入脚本的 `PROTECT` 数组，永久保护

## 首次在新机器上使用

如果 `.sync-baseline` 丢失或需要在新环境初始化：

```bash
# 先确保 saas 当前代码已是想要的基线状态，然后记录 sass 当前 HEAD
bash docs/sync-from-sass.sh --baseline
```

⚠️ 注意：这会以 sass 当前状态为起点，之后 sass 的新提交才会被同步。
执行前请确认 saas 已经包含了 sass 当前的所有功能（否则会漏掉历史改动）。

## 下个月转 Docker 后的变化

转 Docker 后，交付方式从「服务器 git pull」变成「打 tag → CI 构建镜像 → 拉镜像」。
但**代码同步 sass → saas 的流程不变**：仍然在 saas 合并好 sass 的功能后，
打 `v*` tag 触发 CI。
