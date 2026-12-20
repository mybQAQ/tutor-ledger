# AI_LOG.md —— Vibe Coding 提示词与迭代记录

- 项目：课时账本（Tutor Ledger）
- AI 编程工具：豆包（Doubao）AI 编程助手 —— 通过对话完成需求梳理、代码生成与测试编写，本人负责确认方向、提供环境信息、审阅、真机/线上验证与提交记录。
- 记录原则：只记真实发生的迭代；「AI 翻车」必须有测试输出或真实环境证据，并记录如何修复。
- 完整对话过程见提交历史与报告第四章。

---

## 第 1 轮：需求梳理与规格（spec.md）

- **日期**：2026-12-20
- **提示词摘要**：粘贴《实训任务书》与《实训报告模板》全文 +「方向选效率工具，题目是家教课时与课酬台账；帮我整理实现步骤、你能做什么、我需要做什么」。
- **AI 输出**：给出 7 个阶段实施步骤、7 处报告截图清单、分工表与 3 个选题候选；生成 `spec.md`（目标用户、4 个核心闭环 + 1 个亮点、数据模型、接口契约、12 个可验证小任务）。
- **我的处理**：**采纳并修改**——选定「课时账本」；根据实际主机（香港免费空间 Freehost：PHP + MySQL + FTP，无 SSH）把 AI 最初建议的 Node/Express + Render 方案改为 **PHP 8.1 + MySQL + 原生前端**，并追加 `/api/setup` 一次性初始化接口（虚拟主机没有 SSH，无法远程执行种子脚本）。
- **证据**：`spec.md`、第 1 次 commit。

## 第 2 轮：后端骨架、接口与测试（首轮测试翻车）

- **日期**：2026-12-20
- **提示词摘要**：「按 spec 写后端：配置加载、统一错误处理、/health、认证、学生、课时、统计、月度反馈降级、种子脚本；同步写单元与接口测试（测试优先），跑通 lint 与 PHPUnit」。
- **AI 输出**：一次性生成 `src/` 全部类、`public/index.php`、双 schema、`database/seed.php`、PHPUnit 配置、`tests/Unit`（5 个类）与 `tests/Feature`（7 个类）。
- **测试结果**：首次运行 `php phpunit.phar` → **Tests: 64, Assertions: 495, Failures: 9**。
- **翻车点 1（被测试捕获）**：9 处失败都是 `Failed asserting that 120 is identical to 120.0`。
  - 原因：PHP 的 `json_encode(120.0)` 默认输出 `120`，前端/测试拿到的金额变成整数；AI 生成 `Response::json` 时没有考虑浮点类型一致性。
  - 修复：`Response::json` 增加 `JSON_PRESERVE_ZERO_FRACTION`，金额统一保持浮点（`120.0`）。
- **翻车点 2（被测试捕获）**：`FeedbackTest::test_generate_falls_back_when_api_key_is_not_configured` 失败——降级模板里写着「课酬合计 **0.00 元**」。
  - 原因：`FeedbackService::generate` 查询月份课时时 `SELECT id, lesson_date, duration_minutes, topic, note` **漏掉了 `fee` 字段**，导致汇总课酬恒为 0。
  - 修复：SELECT 补上 `fee`，测试断言恢复为 `200.00 元` 并通过。
- **我的处理**：**采纳修复**，两处都是真实 bug，修复后重新回归。
- **证据**：`git log` 中「test: …」与「fix: …」提交；报告图 1/2。

## 第 3 轮：消除 PHP Warning、修正测试自身的问题

- **日期**：2026-12-20
- **提示词摘要**：「PHPUnit 还有 2 个 warning：Undefined array key "user_id"，另外 500 用例返回 401，查明原因并修复」。
- **AI 输出**：
  1. 定位到 `StudentService::castRow` / `LessonService::castRow` 对列表查询未选取的 `user_id` 直接取下标 → 改为 `array_key_exists` 判断后再转换；
  2. 定位到 500 用例之所以返回 401，是因为未登录时不会查库 —— 测试里先写入会话 `uid` 再请求，才真正触发数据库异常路径。
- **我的处理**：**采纳**。自己复查时还发现 `StatsTest` 里有一条恒真断言（`0.0 === 0.0`），主动删除并替换为「最早月份补 0」的有效断言。
- **结果**：`OK (64 tests, 538 assertions)`，无 warning。

## 第 4 轮：真实部署环境探针（第二次翻车：AI 默认了 Apache 环境）

- **日期**：2026-12-20
- **背景**：用 FTP 上传临时探针脚本到香港主机，读取真实环境。
- **翻车点 3（被真实环境捕获）**：探针第一版直接 `Parse error: unexpected '['`——主机**默认 PHP 是 5.2.17**；HTTP 响应头 `Server: Microsoft-IIS/10.0`，说明是 **IIS（Windows）**，AI 之前写的 `public/.htaccess` 重写规则在这里完全不起作用，且 `REQUEST_URI` 在重写后会变成 `/index.php`。
  - 修复（全部由 AI 生成、我核对）：
    1. 新增 `public/web.config`（IIS URL Rewrite）：非静态文件统一重写到 `index.php?__route={R:1}`；
    2. `src/ config/ database/ logs/ tests/` 增加拒绝访问的 `web.config`（CustomResponse 404）；
    3. `Request::fromGlobals()` 支持解析 `__route` 参数，兼容 IIS 重写；
    4. 新增 `tests/Unit/RequestTest.php`（3 条）覆盖标准 URI 与 IIS 场景。
  - 环境侧：需在主机面板把 PHP 版本切换到 8.1（主机支持 5.2~8.1 切换）。
- **结果**：`OK (67 tests, 546 assertions)`；`php scripts/build.php` 产出 `dist/deploy/`（47 个文件）。
- **我的处理**：探针发现后**采纳**修复方案，并删除主机上的全部探针文件。

## 第 5 轮：前端页面与本地走查

- **日期**：2026-12-20
- **提示词摘要**：「写原生 JS 单页前端：登录/注册、看板（内联 SVG 趋势图）、学生、课时、月度反馈；风格干净现代，移动端可用」。
- **AI 输出**：`public/index.html`、`assets/style.css`、`assets/app.js`（约 900 行），无任何外部 CDN 依赖。
- **验证**：本地 `php -S` 启动后用无头浏览器逐页走查：5 个页面渲染正常、无 JS 报错；接口联调（登录 → 学生列表 → 课时分页 → 统计 → 生成模板降级反馈）全部符合契约。
- **备注**：首次走查脚本截图停在登录页，排查发现是脚本用 `fetch` 登录后未刷新页面（前端状态 `state.user` 仍为空），属于**走查脚本**问题而非应用 bug，改为登录后重新导航即正常。

## 第 6 轮：CI/CD 流水线与线上部署（待补记运行结果）

- **日期**：2026-12-20
- **提示词摘要**：「写 GitHub Actions：push/PR 跑 lint→test→build；main 分支通过后根据 Secrets 生成 config.local.php 并用 FTP 部署；再加手动回滚工作流」。
- **AI 输出**：`.github/workflows/ci.yml`、`.github/workflows/rollback.yml`、`scripts/write_config.php`。
- **后续补记**：首次推送后的 Actions 结果、人为制造失败被阻断、修复与回滚演练的真实记录见下方「附：线上 CI 运行记录」。