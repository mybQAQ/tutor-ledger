# spec.md —— 课时账本 · 需求规格说明书

> 方向：**效率工具**　产品名：**课时账本（Tutor Ledger）**
> 一句话定位：为兼职家教提供「记学生、记课时、算课酬、出月度反馈」的轻量 Web 台账。
> 编写顺序：先写本规格，再用 AI 编程工具分步实现；每个小任务完成并测试通过后再进入下一个。

## 1. 背景与目标

### 1.1 目标用户与核心痛点

目标用户是像本人一样的**兼职家教 / 小班辅导老师**（手里带 2–5 个学生，按小时收费）。

现状做法是用微信聊天记录 + 备忘录 + Excel 手工记账，存在三个问题：
1. 课时容易漏记、错记，月底按「时薪 × 时长」逐个手算课酬容易出错；
2. 学生多了以后，谁上了几节课、本月一共能收多少钱说不清；
3. 家长想看月度学习反馈时，只能临时回忆翻聊天记录，费时且不专业。

### 1.2 产品目标

- 一个页面完成：**登录 → 管理学生 → 记课时 → 自动算课酬 → 看统计看板 → 生成月度学习反馈**；
- 多账号注册，**每个老师只能看到自己的数据**；
- 小、快、稳：免费虚拟主机（PHP + MySQL）即可部署，手机浏览器也能用。

## 2. 功能需求

### 2.1 核心功能（4 个闭环）

| 序号 | 功能 | 说明 | 类型 |
|---|---|---|---|
| 1 | 账号与登录态 | 注册、登录、退出、获取当前用户；密码 `password_hash` 加密存储；登录后重建会话 ID | 核心功能 |
| 2 | 学生档案管理 | 学生的新增、查看、编辑、删除；按姓名/年级/科目搜索；按状态（在读/暂停/归档）筛选；每名学生一个时薪 | 核心功能 |
| 3 | 课时记录管理 | 录入上课日期、时长（15–480 分钟）、状态（已完成/已预约/已取消）、课堂主题与备注；按学生/月份/状态筛选、分页；**课酬自动计算** | 核心功能 |
| 4 | 数据看板 | 当月已完成课时数、授课时长、课酬合计、在读学生数；各学生课酬占比；近 6 个月课酬趋势（内联 SVG 图表） | 核心功能 |

**课酬计算规则**：`fee = status=completed ? round(hourly_rate × duration_minutes ÷ 60, 2) : 0`。
课酬在保存课时记录时按当时学生的时薪计算并落库；修改课时（时长/状态/学生）时重新计算。

### 2.2 亮点功能（1 个，含 AI 失败兜底）

| 功能 | 说明 |
|---|---|
| **月度学习反馈生成** | 选择学生 + 月份，汇总该月「已完成」课时的次数、时长、主题、备注，优先调用 **DeepSeek 大模型** 生成 150–250 字、给家长看的月度学习反馈；**8 秒超时 / 未配置 Key / 接口报错时自动降级为模板汇总生成**，结果中明确标注来源（`ai` / `template`）并给出降级原因；同一学生同一月份只保留一条（重新生成覆盖）；历史反馈可查看。 |

### 2.3 非功能需求

- **权限控制与数据隔离**：所有业务接口需登录（未登录 401）；资源按 `user_id` 归属校验，越权访问返回 403，资源不存在返回 404。
- **输入校验**：所有写接口在服务端校验（必填、长度、数字范围、日期合法性、枚举值、月份格式），不通过返回 422 + 字段级错误。
- **统一错误处理**：接口统一 JSON 错误结构 `{"error":{"code","message","details?"}}`；页面请求返回统一的 404 / 500 HTML 错误页。
- **安全**：密钥与数据库口令只通过环境变量 / GitHub Secrets 注入，不入库、不进前端；PDO 参数化查询防 SQL 注入；前端输出全部转义防 XSS；Session Cookie 设置 `HttpOnly` + `SameSite=Lax`；`src/ config/ database/ logs/` 目录禁止外部访问。
- **日志**：每次请求记录 `request_id / method / path / status`；未捕获异常记录堆栈摘要；AI 降级记录原因。
- **健康检查**：`GET /health` 返回应用与数据库状态，数据库不可用时返回 503。
- **可部署性**：线上为 Windows IIS + PHP 8.1 + MySQL（香港免费虚拟主机）；本地与测试使用 PHP 8.1 + SQLite（零配置）。

## 3. 数据模型

```
users (id, username 唯一, password_hash, display_name, created_at)
  │ 1:N
students (id, user_id→users, name, grade, subject, hourly_rate, status, note, created_at, updated_at)
  │ 1:N
lessons (id, user_id→users, student_id→students, lesson_date, duration_minutes, status, fee, topic, note, created_at, updated_at)

feedback_reports (id, user_id→users, student_id→students, month, content, source, created_at, updated_at)
  └─ 唯一约束 (student_id, month)
```

- 外键均 `ON DELETE CASCADE`：删除学生时连带删除其课时与月度反馈。
- 提供两份等价 schema：`database/schema.mysql.sql`（线上）与 `database/schema.sqlite.sql`（本地/测试）。

## 4. 接口契约（统一前缀 `/api`，JSON 请求与响应）

| 方法 | 路径 | 说明 | 成功 | 主要错误 |
|---|---|---|---|---|
| GET | `/health` | 健康检查（含数据库连通） | 200 `{status,db,app,version,time}` | 503 `{status:"degraded",db:"error"}` |
| POST | `/api/auth/register` | 注册并自动登录 | 201 `{user}` | 409 `USERNAME_TAKEN`、422 |
| POST | `/api/auth/login` | 登录 | 200 `{user}` | 401 `INVALID_CREDENTIALS`、422 |
| POST | `/api/auth/logout` | 退出登录 | 200 `{ok:true}` | — |
| GET | `/api/auth/me` | 当前登录用户 | 200 `{user}` | 401 `UNAUTHENTICATED` |
| GET | `/api/students?q=&status=` | 学生列表（搜索/筛选） | 200 `{items}` | 401、422 |
| POST | `/api/students` | 新增学生 | 201 `{student}` | 422 |
| GET | `/api/students/{id}` | 学生详情（含汇总 `summary`） | 200 `{student}` | 403、404 |
| PUT | `/api/students/{id}` | 编辑学生 | 200 `{student}` | 403、404、422 |
| DELETE | `/api/students/{id}` | 删除学生（级联） | 200 `{ok:true}` | 403、404 |
| GET | `/api/lessons?student_id=&month=&status=&page=&per_page=` | 课时列表（分页+筛选） | 200 `{items,total,page,per_page}` | 401、422 |
| POST | `/api/lessons` | 新增课时（自动算课酬） | 201 `{lesson}` | 422（含 `student_id` 不存在/非本人） |
| PUT | `/api/lessons/{id}` | 编辑课时（重算课酬） | 200 `{lesson}` | 403、404、422 |
| DELETE | `/api/lessons/{id}` | 删除课时 | 200 `{ok:true}` | 403、404 |
| GET | `/api/stats/summary?month=YYYY-MM` | 月度统计 + 按学生占比 + 近 6 月趋势 | 200 `{month,lesson_count,total_minutes,total_fee,active_students,by_student,trend}` | 401、422 |
| POST | `/api/feedback/generate` | 生成（或覆盖）月度反馈，body `{student_id, month}` | 200 `{student_id,student_name,month,content,source,fallback_reason,updated_at}` | 403、404、422 `NO_LESSONS` |
| GET | `/api/feedback?student_id=` | 历史反馈列表 | 200 `{items}` | 401 |
| POST | `/api/setup` | 一次性初始化（建表+种子数据），需请求头 `X-Setup-Token` | 200 `{seeded,...}` | 404（未配置或令牌错误） |

**统一错误结构**：`{"error":{"code":"VALIDATION_ERROR","message":"时薪必须在 0 到 9999 之间","details":{"hourly_rate":"时薪必须在 0 到 9999 之间"}}}`

**状态码约定**：401 未登录 / 403 越权 / 404 不存在 / 409 冲突 / 422 校验失败 / 500 服务器异常（仅在调试模式返回具体原因）。

## 5. 小任务清单（12 个，可验证；验收标准即自动化测试或手工验收项）

| 序号 | 可验证小任务 | 验收标准 | 完成情况 |
|---|---|---|---|
| 1 | 项目骨架：自动加载、配置加载（默认←local←.env←环境变量）、统一 JSON 响应与错误处理、404/500 页面 | `lint` 通过；未知接口返回统一 JSON 404；未知页面返回 HTML 404；未捕获异常返回统一 500 | ☑ 完成 |
| 2 | `/health` 健康检查（含数据库连通） | 正常 200 `status=ok`；数据库异常 503 `status=degraded`（HealthTest 2 条） | ☑ 完成 |
| 3 | 双 schema（sqlite/mysql）+ 种子脚本（演示账号 demo + 3 学生 + 示例课时） | 重复执行幂等；`/api/setup` 需正确令牌（SecurityTest） | ☑ 完成 |
| 4 | 认证：注册/登录/退出/me（密码哈希、会话重建、校验、重名 409） | AuthTest 7 条通过；数据库中密码为 `$2y$` 哈希 | ☑ 完成 |
| 5 | 学生档案 CRUD + 搜索 + 状态筛选 | StudentTest 通过；校验失败 422 | ☑ 完成 |
| 6 | 课时记录 CRUD + 筛选 + 分页 + 校验（日期、时长 15–480、状态枚举） | LessonTest 通过 | ☑ 完成 |
| 7 | 课酬计算（时薪×时长÷60，四舍五入到分；取消/预约不计） | FeeCalculatorTest 4 条通过；保存/修改课时自动落库 | ☑ 完成 |
| 8 | 统计看板接口（月度汇总、按学生占比、近 6 月趋势） | StatsTest 5 条通过（含跨月、取消/预约不计、6 个月窗口） | ☑ 完成 |
| 9 | 前端单页应用：登录/注册、看板、学生、课时、月度反馈（内联 SVG 图表，无外部 CDN） | 浏览器走查：5 个页面无 JS 报错，增删改查与筛选可用 | ☑ 完成 |
| 10 | 亮点：月度反馈生成（DeepSeek + 8s 超时 + 失败降级模板 + source 标注 + 历史保存） | FeedbackTest 7 条 + DeepSeekClientTest 6 条 + FeedbackTemplateTest 4 条通过 | ☑ 完成 |
| 11 | 权限隔离与安全加固（越权 403、参数化查询、输出转义、Cookie 属性、目录保护、请求日志） | StudentTest/LessonTest/StatsTest/FeedbackTest 均含越权用例；src/ 等目录线上返回 404 | ☑ 完成 |
| 12 | CI/CD：lint → test → build → FTP 部署；失败阻断；手动回滚工作流；README/RUNBOOK | GitHub Actions 成功运行记录；失败被阻断记录；回滚演练记录 | ☑ 完成（见 README 与报告截图） |

## 6. 测试计划

- **单元测试**（`tests/Unit`）：FeeCalculator（课酬规则）、Input（输入校验）、FeedbackTemplate（模板与提示词）、DeepSeekClient（成功/超时/HTTP 错误/坏 JSON/空内容/无 Key）、Request（标准 URI 与 IIS `__route`）。
- **接口测试**（`tests/Feature`）：Health、Auth、Student、Lesson、Stats、Feedback、Security，使用内存 SQLite + 内存会话在进程内完整走「路由 → 控制器 → 服务 → 数据库 → 统一响应」。
- **手工验收清单**（见 README「手工验收清单」）：注册登录、学生/课时增删改查、看板数字、生成反馈与降级、404 页面、越权访问。

运行方式：`php phpunit.phar --configuration phpunit.xml --testdox`（CI 中同样执行）。

## 7. 里程碑

1. 规格与骨架（任务 1–3）→ 2. 后端核心（4–8）→ 3. 前端页面（9）→ 4. 亮点与加固（10–11）→ 5. CI/CD 与上线（12）→ 6. 报告、截图与演示。