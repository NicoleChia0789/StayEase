# StayEase 项目文件与语言说明

这份说明按目前仓库里的文件整理，方便讲解和打包作业。

## 代码阅读顺序与分区

为了方便课堂讲解，建议按下面顺序看代码。PHP 档案中的中英双语注释会标出用途；页面显示和表单处理分开说明，方便找到对应功能。

1. `index.php`：从上到下看设定/数据库连接、共用小工具、价格计算、房源资料、表单入口、页面路由与共用页头。
2. `live-modules.php`：先看角色权限和页面资料读取，再按页面区块找顾客资料、房源、预订、价格、付款、收据和评价。
3. `module-actions.php`：先看照片处理辅助函数，再按表单动作找账号、房源、促销、预订、取消退款、日历、付款和评价。
4. 单独页面档案：`home-search.php`、`stays-page.php`、`stay-detail.php` 和 `customer-availability-calendar.php` 负责对应画面的一块内容。
5. 前端资源：`assets/style.css` 管公开页面样式；`assets/modules.css` 管顾客/员工模块样式；`assets/app.js` 管浏览器互动。

代码风格以容易阅读和课堂说明为目标：一个步骤一段、缩进一致、复杂功能旁边附简短中英注释。已有的数据库验证、权限判断和预订/退款规则会继续保留，避免为了缩短代码而影响功能。

## 我们实际用了什么

| 语言/技术 | 在 StayEase 的用途 | 当前项目是否使用 |
|---|---|---|
| HTML | 页面结构与表单；页面由 PHP 模板输出 | 使用 |
| CSS | 颜色、字体、布局、按钮、卡片和手机屏幕样式 | 使用 |
| JavaScript | 菜单、日历互动、表单提示等浏览器端小功能 | 使用 |
| PHP | 页面显示、登录、权限检查、资料验证、预订流程和数据库读写 | 使用 |
| SQL（MariaDB/MySQL） | 建立表格、关联、索引并准备演示数据 | 使用 |
| Gemini API | 员工请求 AI 草拟房源描述；由 PHP 在服务器端发送请求 | 可选外部服务，需要自己的 API key |

最初计划中的 HTML、CSS、JavaScript、PHP 和 MySQL 都有用到。付款是课程演示流程，不会向银行卡或银行账户真实扣款；Gemini 是外部服务，不是本地运行的 AI。

## 主要程序文件

| 文件 | 语言 | 主要负责什么 |
|---|---|---|
| `index.php` | PHP + HTML | 网站入口；处理登录/注册、页面路由、公开搜索、首页、共用页头和顾客草稿入口。 |
| `customer-management.php` | PHP + HTML | 员工的顾客列表、查看顾客资料和顾客账号管理页面。 |
| `live-modules.php` | PHP + HTML | 连接数据库的页面主体：顾客资料、房源、预订、可订日历、促销、价格规则、付款、发票和评价。 |
| `module-actions.php` | PHP | 接收表单，检查输入和权限，再新增或更新房源、预订、付款、评价等记录。 |
| `receipt-pdf.php` | PHP | 登录后生成单笔已付款记录的 PDF 收据；显示交易编号、付款方法、入住时间和退款摘要。 |
| `customer-availability-calendar.php` | PHP + HTML | 顾客预订时显示可订、已订和封锁日期，并协助选择日期。 |
| `home-search.php` | HTML + PHP | 首页的房源搜索表单。 |
| `stays-page.php` | PHP + HTML | 房源搜索结果、筛选条件和房源卡片。 |
| `stay-detail.php` | PHP + HTML | 单一房源的照片、说明、设施、价格和预订入口。 |
| `screens.php` | PHP + HTML | 38 个模块画面的目录及少数报告示例内容。目录里的链接会进入网站目前的页面；每个示例字段是否真实读写数据库，要看对应页面和功能。 |
| `ai-description-service.php` | PHP | 检查照片、调整图片大小，并向 Gemini 请求描述草稿。 |
| `assets/app.js` | JavaScript | 页面的小型互动，例如菜单、日期处理、图片上传和界面提示。 |
| `assets/style.css` | CSS | 网站基础布局、首页和公开页面的样式。 |
| `assets/modules.css` | CSS | 顾客/员工模块、表单、日历、表格和原型目录的样式。 |

## 图片与标志

- `assets/stayease-logo-transparent.png`、`assets/stayease-logo.png`、`assets/stayease-logo-new.png`：品牌标志的不同版本；页面主要使用透明底版本。
- `assets/homestay-placeholder.svg`：房源没有可用照片时显示的占位图。
- `uploads/homestays/`：房源照片。页面和数据库会用到这些路径，打包时要保留整个目录。

## 数据库文件

- `database/stayease.sql`：主要建库脚本，创建表和关系并放入基础演示数据。
- `database/upgrade-booking-receipt-review-rules.sql`：给已经建立的旧数据库使用的一次性升级脚本，增加房源入住/退房时间、退款和评价审核记录表。全新安装不要重复导入此升级脚本。
- `database/curate-verified-homestays.sql`：把现有示范房源更新成当前精选房源资料。按照 README 的全新安装步骤，在导入主 SQL 后再导入这份脚本。
- `database/stayease-current-schema-for-erd.sql`：给 ERD / data dictionary 使用的结构参考，不带完整演示资料。它不是用来替代主安装脚本的。
- 其余 `database/*.sql`：过去为已建立数据库准备的单次升级或资料更新脚本。全新安装通常不需要逐一导入；保留在开发档案中可供升级旧数据库时参考。不要把所有升级脚本一起导入新数据库。
- `payment_refund_log`（在主 SQL 中建立）：保存每次退款的金额、原因、员工及时间；原 `payments` 记录继续保留原付款金额和累计退款金额。

## 其他项目文件

- `README.md`：XAMPP 安装步骤、演示账号说明和功能范围。
- `docs/mockup-screen-guide.md`：38 个画面的标题、说明和截图建议。
- `docs/issue-audit.md`：把队友的 16 项问题清单对照目前实现，并单独标注原文件没有说明的 Home Screen 01–04。
- `.gitignore`：说明哪些本机资料不应进入 Git，例如 `.env`。
- `.htaccess`：Apache 的目录访问规则，也会阻止浏览器直接读取 `.env`。
- `.env`：本机数据库或 Gemini 设置。它不应发给队友或放进作业 ZIP；他们可以按自己的电脑设置环境。
- `index.php.txt`：旧的文字示例，不是网站入口，不需要放进提交 ZIP。
- `New folder/`：空的本机文件夹，不属于 Git 追踪文件，也不需要打包。

## 给老师的 ZIP 建议

ZIP 应包含 PHP 文件、`assets/`、`uploads/homestays/`、`database/stayease.sql`、`database/curate-verified-homestays.sql`、`README.md`、`docs/`、`.htaccess` 和 `.gitignore`。不包含 `.git/`、`.env`、`index.php.txt` 或空的 `New folder/`。上传前先按 README 在本机重新导入数据库并打开网站。

要给队友做 ERD，可另附 `stayease-current-schema-for-erd.sql`；若他们要看网站演示资料，再另外给主 SQL 和房源更新脚本。导入前先备份他们自己的数据库，SQL 脚本不会自动把两份数据库合并。

## 代码注释与简单说明

主要 PHP、CSS、JavaScript 和主 SQL 文件已加上简短中英注释，说明文件/区块负责的工作。项目使用 PDO 参数化查询、密码哈希和权限检查；这些部分虽然不如最短写法简单，但用于保护账号和避免错误，保留比较合适。现有代码仍有一些紧凑写法，注释用于帮助课堂讲解；不建议为了看起来简单而删掉验证或安全检查。

## 当前主要颜色

- 页面奶油底色：`#F7F4EB`
- 卡片燕麦色：`#EAE2D3`
- 边线沙色：`#D6CBB7`
- 深文字：`#1E2421`
- 辅助文字：`#63665E`
- 森林绿：`#1B362D`
- 哑光黄铜：`#B59461`
- 柔和青色：`#D8E8E2`
