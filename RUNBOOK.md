# RUNBOOK.md —— 运维手册（部署 / 回滚 / 故障恢复）

## 1. 线上环境概览

| 项 | 值 |
|---|---|
| 托管 | 香港免费虚拟主机（恒爱网络 zzhidc 试用空间，有效期至 2026-12-23） |
| 服务器 | Windows Server + **IIS 10** + URL Rewrite（不支持 `.htaccess`） |
| PHP | 需在面板切换为 **8.1**（默认 5.2.17） |
| 数据库 | MySQL（30MB 额度），utf8mb4 |
| 部署通道 | FTP：`103.115.56.107`，账号 `ai2736845`，目录 `/wwwroot/` |
| 站点地址 | http://ai2736845.hk107.naxeoner.com/ |
| 站点根目录 | `d:\freehost\ai2736845\wwwroot`（= FTP 的 `/wwwroot/`） |

## 2. 首次上线步骤

1. **主机面板**：把 PHP 版本切换为 8.1；确认 MySQL 数据库已创建并记录 主机/库名/用户名/密码。
2. **GitHub**：新建仓库 `tutor-ledger`（public）并推送 `main` 分支。
3. **Settings → Secrets and variables → Actions**：新增 `FTP_HOST`、`FTP_PORT`、`FTP_USER`、`FTP_PASS`、`FTP_REMOTE_DIR`、`DB_HOST`、`DB_PORT`、`DB_NAME`、`DB_USER`、`DB_PASS`、`SETUP_TOKEN`，可选 `DEEPSEEK_API_KEY`。
4. **Actions → CI/CD 流水线**：push 到 `main` 后等待 `① 质量门禁` 与 `② 自动部署上线` 均变绿。
5. **初始化数据库**：`curl -X POST -H "X-Setup-Token: <SETUP_TOKEN>" http://ai2736845.hk107.naxeoner.com/api/setup` → 返回 `"seeded":true`。
6. **验收**：`GET http://ai2736845.hk107.naxeoner.com/health` 返回 `status:ok, db:ok`；浏览器用 `demo / demo1234` 登录并走一遍核心流程。

## 3. 日常发布流程

- 功能分支开发 → 提 PR 到 `main` → 质量门禁（lint / test / build）全部通过 → 合并。
- 合并触发 `push main` → 自动构建 + FTP 同步（FTP-Deploy-Action 只上传有变化的文件，状态记录在 `.ftp-deploy-sync-state.json`）。
- 发布后检查 `/health` 与首页。

## 4. 健康检查与日志

- 健康检查：`GET /health`（含数据库 `SELECT 1`；数据库不可用时返回 503 `status:degraded`）。
- 日志文件：服务器 `logs/app.log`（被 `logs/web.config` 禁止外部访问），内容为 `[时间] [级别] 消息 {json上下文}`：
  - 每次请求：`request {request_id, method, path, status}`；
  - 未捕获异常：`未捕获异常 {request_id, exception, message, at}`；
  - AI 降级：`AI 生成反馈失败，已降级为模板 {student_id, month, reason}`。
- 响应头 `X-Request-Id` 可与日志对应排查。

## 5. 故障恢复与回滚

| 场景 | 处理步骤 |
|---|---|
| A. 线上新版本有明显问题（首选） | 在本地或 GitHub 上对坏提交执行 `git revert <坏提交SHA>` 并推送到 `main` → Actions 自动重新跑门禁并部署回退后的代码 → 观察 `/health` 与首页恢复正常。优点：全程留痕，可在 Actions 页面截图。 |
| B. 快速回滚到任意历史版本 | GitHub → Actions →「手动回滚部署」→ Run workflow → 填入上一个正常版本的 commit SHA（或 tag）→ 工作流会检出该版本、重新 lint + 测试 + 构建后 FTP 部署。 |
| C. Actions 不可用（兜底） | 本地 `git checkout <正常版本>` → `php scripts/build.php` → 手动生成 `config/config.local.php`（或保留服务器上现有配置不动）→ 用 FTP 客户端把 `dist/deploy/` 覆盖上传到 `/wwwroot/`。 |
| D. 数据库异常 | 访问 `/health` 确认 `db:error` → 主机面板检查 MySQL 状态与连接数 → 核对 Secrets 中的 `DB_*` 是否被改动 → 必要时重新部署以重建 `config.local.php`。数据在 MySQL 中，重新部署不会丢数据。 |
| E. AI 服务异常 | 无需处理：系统自动降级为模板生成并在结果中标注 `template` 与原因；`DEEPSEEK_API_KEY` 配错/失效时同样降级。 |

**回滚后确认**：`GET /health` 返回 200 且 `status=ok`；首页能打开；用演示账号登录后看板与学生列表正常。

**演练记录**：见实训报告第七章 7.3 节（失败被阻断、修复或回滚恢复截图）。

## 6. 数据库备份与恢复

- 主机面板（数据库管理页）提供在线备份/导出；每次发布前可在面板导出一次 SQL。
- 本地兜底导出（若主机开放 3306 外连）：`mysqldump -h <host> -u <user> -p <db> > backup.sql`。
- 恢复：在主机面板的数据库管理页导入备份 SQL。
- 种子数据：`POST /api/setup`（带 `X-Setup-Token`）幂等，仅在 `demo` 用户不存在时写入演示数据，不会覆盖已有数据。

## 7. 常见问题

| 现象 | 原因 | 解决 |
|---|---|---|
| 页面 `Parse error: syntax error, unexpected '['` 或 500 | 站点 PHP 仍是 5.2 | 主机面板切换 PHP 到 8.1 |
| `/api/*`、`/health` 返回 IIS 404 | 根目录缺少 `web.config` 或 URL Rewrite 未生效 | 确认部署产物包含 `web.config`；访问 `/index.php/health` 验证 |
| `/src/bootstrap.php` 可直接访问 | 子目录 `web.config` 未上传 | 重新部署（`build.php` 会打包各目录 `web.config`） |
| 首页 503 `DB_UNAVAILABLE` | `config.local.php` 中数据库配置错误或 MySQL 不可用 | 检查 Secrets → 重新运行部署；核对主机面板数据库账号 |
| 月度反馈总是「模板降级（未配置 DEEPSEEK_API_KEY）」 | 未配置 Key | 配置 Secret 后重新部署；不配置也可正常使用（降级模板） |
| 日志文件未生成 | `logs/` 目录无写权限 | 通过主机面板或 FTP 将 `logs` 目录权限设为可写 |