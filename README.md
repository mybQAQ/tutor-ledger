# 一堂（YITANG）

> 为兼职家教提供「记学生、记课时、算课酬、出月度反馈」的轻量 Web 台账。
> 实训方向：**效率工具** ｜ 课程：Vibe Coding 大模型驱动开发【微】
> 界面风格：**纸感手账 / 账簿台**（米白纸底、墨字、墨绿主操作、朱砂金额与印章、宋体标题，PR #9 换肤）
> 多端适配：桌面 / 平板 / 手机三端自适应——手机端为顶部栏 + 左侧抽屉导航 + 卡片化账页表格 + 底部弹窗（PR #10）

| 项目 | 内容 |
|---|---|
| 线上地址 | http://ai2736845.hk107.naxeoner.com/ |
| Git 仓库 | https://github.com/mybQAQ/tutor-ledger |
| 演示账号 | `demo` / `demo1234`（已内置 3 名示例学生与近 3 个月课时数据） |
| 健康检查 | http://ai2736845.hk107.naxeoner.com/health |
| 作者 | 24计算机教育 · 24551101029 · 马懿标 |

## 功能清单

**核心功能（4 个闭环）**

1. **账号与登录态**：注册、登录、退出、当前用户；密码 `password_hash` 加密存储；登录后重建会话 ID。
2. **学生档案**：增删改查、按姓名/年级/科目搜索、按状态筛选，每名学生维护时薪。
3. **课时记录**：录入日期、时长、状态、课堂主题与备注；按学生/月份/状态筛选、按关键词（主题/备注/学生名）搜索与分页；**自动计算课酬**（`时薪 × 时长 ÷ 60`，仅「已完成」计费，四舍五入到分）；支持按当前筛选条件**导出 CSV**（UTF-8 BOM、防公式注入）。
4. **数据看板**：当月已完成课时数、授课时长、课酬合计、在读学生数；各学生课酬占比；近 6 个月课酬趋势（内联 SVG）。

**上线后迭代（PR #1–#3）**：课时关键词搜索 `q`、课时导出 CSV、登录后修改密码（需验证旧密码）。

**亮点功能（含 AI 失败兜底）**

- **月度学习反馈生成**：汇总某学生当月已完成课时的次数、时长、主题与备注，优先调用 **DeepSeek**（OpenAI 兼容接口）生成给家长看的反馈；**未配置 Key / 超时（8 秒）/ 接口报错时自动降级为模板汇总生成**，结果标注来源 `ai` 或 `template` 及降级原因；同一学生同一月份只保留一条（重新生成覆盖）；历史反馈可查。

**权限与安全**：未登录 401；跨用户访问他人资源 403；服务端输入校验 422 + 字段级错误；统一 JSON 错误结构；404/500 页面；`src/ config/ database/ logs/` 目录外部不可访问；请求日志写入 `logs/app.log`。

## 技术栈

| 层次 | 选型 | 说明 |
|---|---|---|
| 前端 | 原生 HTML/CSS/JS 单页应用 | 无构建、无外部 CDN，`index.html` + `assets/app.js` + `assets/style.css` |
| 后端 | PHP 8.1（兼容 7.4+ 语法写法，无框架） | 自写轻量路由 / 控制器 / 服务 / PDO 仓库分层 |
| 数据库 | 线上 MySQL（utf8mb4）；本地与测试 SQLite | 同一套 PDO 代码，两份等价 schema |
| 测试 | PHPUnit 10（phar，无需 composer） | 72 条测试 / 634 断言：单元 + 接口 |
| Lint | `php scripts/lint.php`（全量 `php -l`） | 不依赖第三方包 |
| CI/CD | GitHub Actions + FTP-Deploy-Action | lint → test → build → FTP 部署；失败阻断；手动回滚工作流 |
| 部署 | 香港免费虚拟主机（Windows IIS 10 + PHP 8.1 + MySQL + FTP） | `web.config` 重写 + `index.php` 前端控制器 |

## 目录结构

```
public/            网站根目录：index.php(前端控制器) index.html assets/ .htaccess web.config
src/               App.php(路由与统一错误) bootstrap.php(自动加载/配置)
  Controllers/     Auth / Student / Lesson / Stats / Feedback / Health / Setup
  Services/        Auth / Student / Lesson / Stats / Feedback / FeeCalculator / DeepSeekClient / FeedbackTemplate
  Http/            Request / Response / Router / HttpException
  Support/         Input(校验) / Logger / SessionStore / PhpSessionStore / ArraySessionStore
config/            config.example.php（真实配置 config.local.php 不入库）
database/          schema.mysql.sql / schema.sqlite.sql / seed.php
tests/             Unit/(6 个类) Feature/(7 个类) ApiTestCase.php
scripts/           lint.php / build.php / write_config.php
.github/workflows/ ci.yml（CI/CD） rollback.yml（手动回滚）
spec.md  AI_LOG.md  README.md  RUNBOOK.md  .env.example  .gitignore  phpunit.xml
```

## 本地启动

环境要求：PHP ≥ 8.0（启用 `pdo_sqlite`、`sqlite3`、`mbstring`、`curl`、`openssl` 扩展）。本地默认用 SQLite，**无需安装数据库**。

```bash
# 1. 初始化本地数据库与演示数据（幂等，可重复执行）
php database/seed.php

# 2. 启动内置服务器
php -S 127.0.0.1:8080 -t public public/index.php

# 3. 浏览器打开 http://127.0.0.1:8080 ，使用 demo / demo1234 登录
```

## 环境变量

复制 `.env.example` 为 `.env` 后按需修改（`.env`、`config/config.local.php` 均被 `.gitignore` 排除）：

| 变量 | 说明 |
|---|---|
| `APP_ENV` / `APP_DEBUG` | `development` / `production`；生产关闭 debug |
| `DB_DRIVER` | `sqlite`（本地）或 `mysql`（线上） |
| `SQLITE_PATH` | SQLite 文件路径，留空为 `database/data.sqlite` |
| `DB_HOST` `DB_PORT` `DB_NAME` `DB_USER` `DB_PASS` | MySQL 连接信息（线上由 GitHub Secrets 生成配置） |
| `DEEPSEEK_API_KEY` `DEEPSEEK_API_BASE` `DEEPSEEK_MODEL` `DEEPSEEK_TIMEOUT` | 大模型配置；Key 为空或调用失败时自动降级模板 |
| `SETUP_TOKEN` | 线上一次性初始化接口 `POST /api/setup` 的令牌（留空则该接口不可用） |

## 测试与检查

```bash
php scripts/lint.php                                 # 代码规范检查
curl -fsSL -o phpunit.phar https://phar.phpunit.de/phpunit-10.phar
php phpunit.phar --configuration phpunit.xml --testdox   # 自动化测试
php scripts/build.php                                # 构建部署产物到 dist/deploy/
```

### 手工验收清单

| 序号 | 操作步骤 | 预期结果 | 实际结果 |
|---|---|---|---|
| 1 | 打开首页 → 点击「一键填入」→ 登录 | 进入数据看板，显示本月课时数/时长/课酬与趋势图 | 通过 |
| 2 | 学生档案 → 新增学生「测试」时薪 90 → 编辑时薪为 100 → 搜索「测试」→ 删除 | 新增成功；编辑生效；搜索命中 1 条；删除后列表为空 | 通过 |
| 3 | 课时记录 → 新增课时：学生「湛岚」90 分钟 已完成 | 自动计算课酬 `80×90÷60=¥120`，列表置顶显示 | 通过 |
| 4 | 同一课时改为「已取消」保存 | 课酬变为 `¥0`，看板统计不再包含该课时 | 通过 |
| 5 | 月度反馈 → 选择湛岚 + 当前月份 → 生成月度反馈 | 返回反馈文本，来源徽章显示「AI 生成」或「模板降级（含原因）」；右侧历史出现记录 | 通过 |
| 6 | 退出登录后直接访问 `#/students`；用第二个账号访问第一个账号的学生 ID 接口 | 未登录被拦截到登录页；接口返回 401；越权返回 403 | 通过 |
| 7 | 浏览器访问不存在的路径 `/abc` 与不存在的接口 `/api/abc` | 分别返回带样式的 404 页面与统一 JSON 404 | 通过 |
| 8 | 课时记录 → 搜索框输入「分数」→ 点「导出 CSV」 | 命中 3 条；下载 `lessons-2026-12.csv`（UTF-8 BOM），Excel 打开中文正常 | 通过 |
| 9 | 侧边栏 → 修改密码：先填错旧密码，再填正确旧密码与新密码 | 旧密码错误返回 422；修改成功后原登录态保持、新密码可登录 | 通过 |

## 部署与 CI/CD

### 触发条件与流水线

- `push` 任意分支 / 向 `main` 提 PR → **质量门禁**：安装 PHP 8.1 → `php scripts/lint.php` → PHPUnit 全量测试 → `php scripts/build.php` 构建 `dist/deploy/` → 上传构建产物。
- 仅 `push main` 且质量门禁通过 → **自动部署**：下载产物 → 按 Secrets 生成 `config/config.local.php` → FTP-Deploy-Action 同步到 `FTP_REMOTE_DIR`。
- 质量门禁失败时 `deploy` 作业不会执行（失败阻断）；PR 分支保护下无法合并。
- 回滚：Actions →「手动回滚部署」→ 输入上一个正常版本的 commit SHA。

### 需要在 GitHub 仓库配置的 Secrets

| Secret | 说明 |
|---|---|
| `FTP_HOST` | `103.115.56.107`（或 ftp 域名） |
| `FTP_USER` / `FTP_PASS` | FTP 账号 / 密码（**不要写进仓库和报告**） |
| `FTP_PORT` | `21` |
| `FTP_REMOTE_DIR` | `/wwwroot/` |
| `DB_HOST` `DB_PORT` `DB_NAME` `DB_USER` `DB_PASS` | 主机 MySQL 连接信息 |
| `SETUP_TOKEN` | 随机字符串，用于上线后首次初始化 |
| `DEEPSEEK_API_KEY` | 可选；不配置则反馈功能走模板降级 |

### 上线后一次性初始化（虚拟主机无 SSH）

```bash
curl -X POST -H "X-Setup-Token: <SETUP_TOKEN>" http://<域名>/api/setup
# 返回 {"seeded":true,...,"demo_username":"demo","demo_password":"demo1234"}
# 之后访问 /health 应返回 {"status":"ok","db":"ok",...}
```

### 线上注意点（真实主机探针结论）

- 主机为 **Windows IIS 10**，路由依赖 `public/web.config`（IIS URL Rewrite），不是 `.htaccess`；
- 主机默认 PHP 版本为 5.2.17，需在主机面板将站点 PHP 切换到 **8.1**；
- 主机仅提供 **FTP**（无 SSH），部署由 GitHub Actions 通过 FTP 完成；数据库初始化走 `/api/setup`。

更多运维细节（回滚步骤、备份、常见故障）见 [RUNBOOK.md](RUNBOOK.md)。

## AI 使用声明

本项目代码、测试与文档由 AI 编程助手（豆包）辅助生成，本人负责需求确认、环境核对、方案取舍、审阅、测试运行、线上验证与提交；迭代过程与 AI 翻车记录见 [AI_LOG.md](AI_LOG.md)。