# Laravel AI SDK — Laravel 8–11 兼容分支指南（含 MCP 全家桶）

本分支（`compat/laravel-8-11`）基于官方 [`laravel/ai`](https://github.com/laravel/ai) 改造，在**保持 `Laravel\Ai\*` 命名空间与官方 API 完全一致**的前提下，将运行环境兼容范围扩展到 **PHP 8.1+ 与 Laravel 8.77–13.x**，并配套提供完整兼容分支 [`carlin-rj/mcp`](https://github.com/carlin-rj/mcp/tree/compat/laravel-8-11)（`compat/laravel-8-11`）；未来项目升级到 Laravel 12/13 时可零代码改造一键切回官方包。

---

## 一、支持矩阵

| Laravel 版本 | 最低小版本要求 | PHP 版本要求 | 兼容状态 | 验证详情 |
| :--- | :--- | :--- | :--- | :--- |
| **Laravel 8** | `>= 8.77` | `>= 8.1` | ✅ 已验证 | 实测 `v8.83.29`（PHP 8.1.32，含 Flysystem v1）：AI Compat **27/27** + MCP Compat **4/4** + MCP 独立 **4/4** |
| **Laravel 9** | `>= 9.0` | `>= 8.1` | ✅ 已验证 | 实测 `v9.52.24`（PHP 8.1.32）：AI Compat **27/27** + MCP Compat **4/4** |
| **Laravel 10** | `>= 10.25` | `>= 8.1` | ✅ 已验证 | 实测 `v10.50.5`（PHP 8.1.32）：AI Compat **27/27** + MCP Compat **4/4**；上游扫描 **3,379 passed** |
| **Laravel 11** | `>= 11.0` | `>= 8.2` | ✅ 已验证 | 实测 `v11.57.2`（PHP 8.2.28 / 8.4.19）：AI Compat **27/27** + MCP Compat **4/4** + 上游全量 **3,414 passed, 0 failed** |
| **Laravel 12 / 13** | `>= 12.0` | `>= 8.3` | ✅ 原生旁路 | 优先加载框架原生类，兼容层自动旁路 |

---

## 二、团队项目安装方式

### 1. 标准安装（含 MCP 全家桶：`carlin-rj/ai` + `carlin-rj/mcp`）

在业务项目的 `composer.json` 中同时配置两个 fork 仓库（如果不使用 MCP，只配置 `carlin-rj/ai` 即可）：

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/carlin-rj/ai.git"
        },
        {
            "type": "vcs",
            "url": "https://github.com/carlin-rj/mcp.git"
        }
    ],
    "require": {
        "laravel/ai": "dev-compat/laravel-8-11",
        "laravel/mcp": "dev-compat/laravel-8-11"
    }
}
```

然后执行：

```bash
composer require laravel/ai:dev-compat/laravel-8-11 laravel/mcp:dev-compat/laravel-8-11
php artisan vendor:publish --provider="Laravel\Ai\AiServiceProvider"
php artisan migrate
```

> 建议：团队打稳定版本 tag（如 `v1.4.3-compat.1` / `v1.3.0-compat.1`）后，可将版本约束固定为精确 tag，避免意外拉取分支最新提交。

### 2. 未来升级到 Laravel 12/13 时切回官方

业务代码无需任何修改：删掉 `repositories` 中的两个 fork 配置，执行：

```bash
composer require laravel/ai:^1.4 laravel/mcp:^1.3
```

---

## 三、全量兼容层实现细节

1. **`illuminate/json-schema` / `InteractsWithData` / `Sleep` / `Once` / `Queueable` 惰性兜底**
   - 位于 `compat/`，通过 `compat/autoload.php` 非前置（`prepend: false`）注册；若框架已自带原生类（Laravel 11/12/13 或官方包），兼容层自动旁路。
   - `compat/Illuminate/JsonSchema/Rules/CompatValidationRule` & `CompatImplicitValidationRule`：让 `JsonSchema::rules()` 返回的自定义规则在 Laravel 8–9（`Rule`/`ImplicitRule`）与 Laravel 10+（`ValidationRule`）上都能直接传给 `Validator::make()`，并自动为 L8–L10 注册 `'list'` 校验规则。
   - `compat/Illuminate/Foundation/Queue/Queueable.php`：完整组合 `Dispatchable`、`InteractsWithQueue`、`Illuminate\Bus\Queueable`、`SerializesModels` 四个 Trait，使所有 `Job::dispatch()` 与 `->queue()` 在 L8–L10 完全对齐；`HasQueuedResponseCallbacks` 同步兼容 L8–L10 缺少 `PendingDispatch::getJob()` 的情况。
   - `once()` 全局函数 Polyfill（基于 `WeakMap` + 调用点指纹），修复 L8–L10 无参调用 `AudioResponse::store()` / `GeneratedImage::store()`。
2. **流式输出、实时广播（`AnonymousEvent` + `Broadcast::on()`）与错误重试**
   - `StreamableAgentResponse` / `VercelDataProtocol` / `AgentUserInteractionProtocol` 统一走 `Compat\Http\StreamResponder`。
   - 为 L8–L10 补齐了完整 `Illuminate\Broadcasting\AnonymousEvent` 与 `CompatBroadcastManager`（支持 `Broadcast::on()` / `private()` / `presence()`，包含对延迟加载 `BroadcastServiceProvider` 的容器升级），让业务代码和 `Event::assertDispatched(AnonymousEvent::class)` 在 L8–L13 行为一致。
   - `HandlesFailoverErrors` 兼容 Laravel 8 `retry()` 单参 sleep 回调与 `Http::fake()` 失败响应抛出，`RememberConversation` 在 L8–L10 提供词边界截断等价实现（替代 `Str::limit(..., preserveWords: true)`）。
   - `CompatBootstrapper` 提供类作用域严格单调的 `Str::uuid7()`（规避 `Macroable::__callStatic` 闭包重绑导致静态变量重置的陷阱）、`Str::ulid()`、`Str::{chopStart,chopEnd,squish}`、`Stringable::{value,toString}`、`Arr::{join,map,mapWithKeys,some,every,from}`、`PendingRequest::{throw,withQueryParameters,maxRedirects,connectTimeout}`，以及 PHP 8.1 下 `UntrustedUrl` 的 `FILTER_FLAG_GLOBAL_RANGE` 与 `::ffff:0:0/96` 等价 SSRF 拦截。
3. **向量数据库完整语法（PostgreSQL `pgvector` + MariaDB 11.7+）**
   - `Compat\Database\VectorMacros` 注册 `Blueprint::vector()`、`Blueprint::vectorIndex()`（支持 PostgreSQL `hnsw`/`ivfflat` 与 MariaDB `vector index`）及 `whereVectorSimilarTo()`（支持 PostgreSQL `<=>` 与 MariaDB `VEC_DISTANCE_COSINE`）。
   - L8–L9 下通过 `CompatPostgresConnection` / `CompatPostgresBuilder` 让 `Schema::ensureVectorExtensionExists()` 也能在 PostgreSQL 连接上直接原生调用；L10–L11 通过 `Schema\Builder` 宏提供支持。
4. **Config 与 CLI 命令行兼容性**
   - `config/ai.php` Embedding 缓存 store 默认回退 `env('CACHE_STORE', env('CACHE_DRIVER', 'file'))`，避免 L8–L10 无 `cache` 表导致报错。
   - `laravel/prompts` 移至 `suggest`，L8/L9 缺少时 `make:agent` 与 `agent:chat` 自动回退为 Symfony Console 原生交互。
5. **MCP 全家桶（`carlin-rj/mcp`）**
   - 配套 [`carlin-rj/mcp`](https://github.com/carlin-rj/mcp/tree/compat/laravel-8-11) 分支适配了 PHP 8.1+（修复 `CallTool` / `ResolvesPrompts` 的 `fn (): never => throw` 与 `AuthServerDiscovery` 的 `FILTER_FLAG_GLOBAL_RANGE`）、Laravel 8 Symfony 5 命令定义、`InteractsWithData`、`Uri` Polyfill 与相同守卫规则的 `JsonSchema` 自动加载，可与 `carlin-rj/ai` 无缝共存。

---

## 四、同步上游维护流程

```bash
# 1. 拉取官方最新代码并合并到 compat 分支
git fetch upstream --tags
git checkout compat/laravel-8-11
git merge upstream/1.x

# 2. 若上游新增了 PHP 8.2+ 语法，先执行 Rector 降级预览
php vendor/bin/rector process --config=tools/rector-downgrade.php --dry-run

# 3. 执行 PHP 8.1 全量语法检查
/opt/homebrew/opt/php@8.1/bin/php tools/lint-php81.php /opt/homebrew/opt/php@8.1/bin/php

# 4. 推送后由 .github/workflows/compat-tests.yml 自动执行 L8-L13 全矩阵回归
git push origin compat/laravel-8-11
```
