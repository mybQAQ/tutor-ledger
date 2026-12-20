# AI_LOG.md —— Vibe Coding 提示词与迭代记录

- 项目：一堂（YITANG）
- AI 编程工具：豆包（Doubao）AI 编程助手 —— 通过对话完成需求梳理、代码生成与测试编写，本人负责确认方向、提供环境信息、审阅、真机/线上验证与提交记录。
- 记录原则：只记真实发生的迭代；「AI 翻车」必须有测试输出或真实环境证据，并记录如何修复。
- 完整对话过程见提交历史与报告第四章。

---

## 第 1 轮：需求梳理与规格（spec.md）

- **日期**：2026-12-20
- **提示词摘要**：粘贴《实训任务书》与《实训报告模板》全文 +「方向选效率工具，题目是家教课时与课酬台账；帮我整理实现步骤、你能做什么、我需要做什么」。
- **AI 输出**：给出 7 个阶段实施步骤、7 处报告截图清单、分工表与 3 个选题候选；生成 `spec.md`（目标用户、4 个核心闭环 + 1 个亮点、数据模型、接口契约、12 个可验证小任务）。
- **我的处理**：**采纳并修改**——选定「一堂」；根据实际主机（香港免费空间 Freehost：PHP + MySQL + FTP，无 SSH）把 AI 最初建议的 Node/Express + Render 方案改为 **PHP 8.1 + MySQL + 原生前端**，并追加 `/api/setup` 一次性初始化接口（虚拟主机没有 SSH，无法远程执行种子脚本）。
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

## 第 6 轮：CI/CD 流水线与线上部署

- **日期**：2026-12-20
- **提示词摘要**：「写 GitHub Actions：push/PR 跑 lint→test→build；main 分支通过后根据 Secrets 生成 config.local.php 并用 FTP 部署；再加手动回滚工作流」。
- **AI 输出**：`.github/workflows/ci.yml`、`.github/workflows/rollback.yml`、`scripts/write_config.php`。
- **我的处理**：**采纳**。首次推送 `main` 后「① 质量门禁」全绿，「② 自动部署」因未配置 Secrets 失败（预期）；在仓库 Secrets 配置 FTP / DB / SETUP_TOKEN 共 11 项后，PR #1 合并触发首次成功部署。

## 第 7 轮：上线后迭代与线上 MySQL 翻车（PR #1–#7）

- **日期**：2026-12-20
- **背景**：首次部署成功后开始用小 PR 迭代功能，并在真实 MySQL 上暴露了本地 SQLite 掩盖的问题。
- **PR 清单（全部 merged）**：
  - #1 `feat/lesson-keyword-search`：课时关键词搜索 `q`（匹配主题 / 备注 / 学生名）；
  - #2 `feat/lessons-csv-export`：`GET /api/lessons/export` 按筛选条件导出 CSV（防公式注入、UTF-8 BOM、前端按钮）；
  - #3 `feat/change-password`：`POST /api/auth/password` 修改密码 + 侧边栏弹窗（首轮测试因字段名写死 `password` 失败一次，改为 `new_password` 后通过）；
  - #4 `fix/fee-rounding-boundary`：补充课酬四舍五入边界用例，**故意**把 `round(…, PHP_ROUND_HALF_UP)` 改成 `floor` 触发质量门禁失败（run 50597357506 / 50597354603，失败阻断演练），再改回（run 50597480435 / 50597476506 通过）；
  - #5 `fix/mysql-mixed-placeholders`：线上 `GET /api/lessons` 500，日志 `SQLSTATE[HY093] Invalid parameter number: mixed named and positional parameters` → 统一 `bindValue`；
  - #6 `fix/mysql-limit-placeholder`：PR #5 部署后仍 500，SQL 文本里 `LIMIT` 子句漏改 → 改为 `LIMIT ? OFFSET ?`；
  - #7 `fix/search-escape-char`：搜索 `q=分数` 500，日志 `SQLSTATE[42000] 1064 near '\' ESCAPE '\'`（MySQL 把反斜杠当转义符）→ 改用 `ESCAPE '!'`，转义 `!!` `!%` `!_`。
- **AI 翻车点 4（被线上日志捕获）**：本地 SQLite 容忍命名 + 位置占位符混用、也容忍 `ESCAPE '\\'`，导致 72 条测试全绿但线上 500。修复后线上冒烟：列表 `total=19`、搜索 `q=分数 total=3`、`q=% total=0`、CSV 导出 200、反馈降级 `source=template`、`/health` ok。
- **我的处理**：**逐个采纳并经 PR 合并验证**；结论：CI 之外还要用真实数据库做上线冒烟。

## 附：线上 CI 运行记录

| 场景 | 运行 | 结果 |
|---|---|---|
| 首次推送 `main`（未配 Secrets） | 50596322780 | 质量门禁成功、部署失败（预期） |
| PR #1 合并后首次成功部署 | 50598315337 | 两个作业全绿 |
| PR #4 故意写错 `floor`（失败演练） | 50597357506（pull_request）/ 50597354603（push） | ① 失败、② 被 needs 跳过 |
| PR #4 改回 `HALF_UP` | 50597480435 / 50597476506 | ① 通过、artifact 上传成功 |
| PR #2 合并后最终部署 | 50599903299 | ① 质量门禁 12s + ② 自动部署 19s 全绿 |
| PR #8 文档同步合并后部署 | 50601524224 | ① 质量门禁 + ② 自动部署全绿 |

## 第 8 轮：更名为「一堂」与「纸感手账 / 账簿台」UI 换肤（PR #9）

- **日期**：2026-12-20
- **提示词摘要**：「帮我取个贴合主题的名字，再推荐一种 UI 设计，现在这个 UI 风格太 AI 了」→ 选定名字「一堂」与「纸感手账 / 账簿台」风格。
- **AI 输出**：
  - 更名：`config/config.example.php` 的 `app.name`、`/health` 的 `app` 字段、404 / 500 页标题、页面 `<title>` 与品牌、登录页与侧边栏品牌、种子脚本前缀、3 处测试断言以及 README / spec / AI_LOG 同步为「一堂」；仓库名 `tutor-ledger` 与线上 URL 不变。
  - 换肤：重写 `public/assets/style.css`（纸底 `#f6f1e7`、纸卡 `#fffdf8`、墨字 `#1c1b18`、墨绿 `#2f5d50` 主操作、朱砂 `#c4452d` 金额与印章、宋体标题、等宽数字、账页双线表头与虚线行）；登录页改为「账本封面」（朱砂方印「堂」+ `NO. 年月` 编号 + 下划线纸页表单）；看板改为「月结单」（大号朱砂金额 + 四栏指标 + 墨色折线趋势图 + 朱砂 / 墨绿横条）；空状态以朱砂印章字替代 emoji；导航图标改细线风格；404 / 500 页同步换色。
- **我的处理**：**采纳**。只改展示层与品牌文案，接口、路由与数据库未动；`node --check` 语法检查、lint 与 PHPUnit（72 tests / 634 assertions）回归通过，逐页走查后经 PR #9 合并并自动部署。

## 第 9 轮：多端适配——桌面 / 平板 / 手机三端体验（PR #10）

- **日期**：2026-12-20
- **提示词摘要**：「适配一下不同客户端的体验，并且给我列出表格可以汇报和演示，包含刚才提到的功能、用到的技术等」。
- **AI 输出**：
  - 断点体系：桌面（≥1024px）保持侧栏 + 账页表格；平板（761–1023px）侧栏收窄到 196px、留白收紧；平板竖屏（≤900px）表格改为卡片式账页；手机（≤760px）启用顶部栏 + 左侧抽屉导航；小屏手机（≤380px）再压缩字号与留白。
  - 手机端导航：顶部栏含菜单按钮、品牌印章 +「一堂」、右侧头像按钮；点击后从左侧滑出抽屉（导航四项 + 用户信息 + 修改密码 + 退出登录），带半透明遮罩、`aria-expanded` 状态、`body` 滚动锁定；点导航项 / 遮罩 / Esc 关闭，视口回到 >760px 自动复位。
  - 表格卡片化：学生与课时表格的每个单元格加 `data-label`，在 ≤900px 隐藏表头、每行变为一张小账页（左侧字段名、右侧值），无需横向滚动。
  - 触控与移动端细节：输入框与登录表单在手机上统一 16px 字号（避免 iOS 聚焦自动放大）；按钮触控高度 ≥38px；弹窗改为底部贴齐、按钮等宽、最大高度 92dvh；筛选栏在手机上改为全宽搜索 + 双列筛选 + 双列按钮；登录页封面在手机上收成顶部小封面（朱砂印章 + 品牌），不再整块隐藏；支持 `viewport-fit=cover`、`env(safe-area-inset-*)` 刘海/底部安全区、`@media (hover: none)` 去除触屏无效 hover 与 `prefers-reduced-motion` 降级动画。
  - 键盘可达性：全局 Esc 优先关闭抽屉、其次关闭弹窗；弹窗关闭按钮补 `aria-label`，导航补 `aria-current="page"`。
- **我的处理**：**采纳**。仅改 `public/index.html`、`public/assets/style.css`、`public/assets/app.js` 与文档，接口、路由、数据库未动。无头 Edge 在 1440 / 820 / 390 / 360 四个视口走查登录、注册、看板、学生、课时、反馈、抽屉、弹窗：无 JS 报错，页面 `scrollWidth == clientWidth` 无横向溢出，抽屉开合与 Esc 关弹窗通过；lint、`node --check` 与 PHPUnit（72 tests / 634 assertions）回归通过。