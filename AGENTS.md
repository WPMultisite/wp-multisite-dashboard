# 文派多站点仪表盘（WP Multisite Dashboard）代理执行契约

- 仓元真源：`wenpai-plugin.json`（`slug=wp-multisite-dashboard` / `channel=wenpai` / `Update URI=https://updates.wenpai.net` / `multisite_profile=M1`）
- 品牌与文档链接：面向用户的在线文档统一指向 `https://wpcy.com/document`，产品主页为 `https://wpmultisite.com/plugins/wp-multisite-dashboard`。
- 单元测试与规范检查：
  - `php tests/run.php`
  - `python3 ~/Projects/wenpai-admin-ui/scripts/wenpai-admin-lint.py --strict --check-surfaces .`
- 工程与安全红线：
  - 单业务 PHP 文件尽量控制在 500 行内；严禁私改 `lib/wenpai-admin-ui/` 与 `lib/wenpai-plugin-core/` 内的 vendor 文件。
  - 严禁在常规后台渲染钩子发起同步外部 HTTP 请求；所有写操作须校验 `manage_network_options` 与 nonce。
  - 作为多站点套件顶级「主控」菜单与双态品牌真源，开源态称「文派多站点 / 多站点 / 多店铺」，绑定薇晓朵账号后自动切换「薇晓朵站群 / 站群 / 店群」；内置 demo seed/reset 命令须保持生产写闸保护。

## UI & Copy Contract

- **平卡 4.0 视觉**：独立页面采用 `wenpai-admin-ui` 4.0 平卡壳（`12px` 圆角、`1px solid var(--wenpai-line)`、零 `box-shadow`、`font-weight: 400`、全部色值与间距走 `--wenpai-*` 变量，自定义内联 SVG 标注 `data-wenpai-art="1"`）。
- **首屏精修、二级页克制**：视觉精修仅限「概览」首屏与主控仪表盘挂件；列表、设置、日志、规则等二级标签页保持原生 4.0 表单与表格，不强加装饰图或状态彩点。
- **双态品牌与干净文案**：开源态统一称「文派多站点 / 多站点 / 多店铺」，绑定薇晓朵账号后自动切换为「薇晓朵站群 / 站群 / 店群」；界面正文禁止出现 `WPMU` 缩写、括号英文后缀与内部交付术语。
