# Laravel AI SDK — Laravel 8–11 兼容分支指南

本分支（`compat/laravel-8-11`）基于官方 [`laravel/ai`](https://github.com/laravel/ai) 改造，在**保持 `Laravel\Ai\*` 命名空间与官方 API 完全一致**的前提下，将运行环境兼容范围扩展到 **PHP 8.1+ 与 Laravel 8.77–13.x**，供团队老项目直接接入；未来项目升级到 Laravel 12/13 时可零代码改造一键切回官方包。

---

## 一、支持矩阵

| Laravel 版本 | 最低小版本要求 | PHP 版本要求 | 兼容状态 | 说明 |
| :--- | :--- | :--- | :--- | :--- |
| **Laravel 8** | `>= 8.77` | `>= 8.1` | ✅ 已验证 | 使用 `compat/` 提供的 `JsonSchema`、`InteractsWithData`、`Sleep`、HTTP 宏与具名广播事件 |
| **Laravel 9** | `>= 9.0` | `>= 8.1` | ✅ 已验证 | 使用 `compat/` 提供的 `JsonSchema`、`InteractsWithData`、`Sleep`、HTTP 查询宏与具名广播事件 |
| **Laravel 10** | `>= 10.25` | `>= 8.1` | ✅ 已验证 | `10.25+` 避开 `laravel/prompts` 冲突区间；自动补齐 `Str::uuid7` 等方法 |
| **Laravel 11** | `>= 11.0` | `>= 8.2` | ✅ 已验证 | 自动补齐 `JsonSchema`、`days()`、`RequestException::$truncateExceptionsAt` 容错等 |
| **Laravel 12 / 13** | `>= 12.0` | `>= 8.3` | ✅ 原生旁路 | 优先加载框架原生类，兼容层自动旁路 |

---

## 二、团队项目安装方式

### 1. 在业务项目的 `composer.json` 中添加 VCS 仓库

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/carlin-rj/ai.git"
        }
    ],
    "require": {
        "laravel/ai": "dev-compat/laravel-8-11"
    }
}
```

然后执行：

```bash
composer require laravel/ai:dev-compat/laravel-8-11
php artisan vendor:publish --provider="Laravel\Ai\AiServiceProvider"
php artisan migrate
```

> 建议：团队打稳定版本 tag（如 `v1.4.3-compat.1`）后，可将约束改为 `"laravel/ai": "^1.4.3-compat"` 或精确 tag，避免意外拉取分支最新提交。

### 2. 未来升级到 Laravel 12/13 时如何切回官方

业务代码无需任何修改：只需删掉 `repositories` 中的 fork 配置，执行：

```bash
composer require laravel/ai:^1.4
```

---

## 三、兼容层实现细节与注意事项

1. **`illuminate/json-schema` / `InteractsWithData` / `Sleep` 惰性兜底**
   - 位于 `compat/Illuminate/`，通过 `compat/autoload.php` 非前置（`prepend: false`）注册。
   - 若项目已存在官方类（Laravel 12/13 或单独安装了官方包），兼容层不会覆盖或注入冲突类。
2. **结构化输出与工具定义**
   - `HasStructuredOutput`、`ObjectSchema`、`Tool::schema(JsonSchema $schema)`、`SchemaNormalizer`（含 `AnyOfType`）在 Laravel 8–11 下与官方行为一致。
3. **流式输出与实时广播**
   - `StreamableAgentResponse` 与 `VercelDataProtocol` / `AgentUserInteractionProtocol` 统一走 `Compat\Http\StreamResponder`，兼容 L8–L13 的流式输出。
   - `StreamEvent::broadcast()` 在 L11+ 走原生 `Broadcast::on()`；在 L8–L10 自动降级为 `Compat\Broadcasting\StreamEventBroadcast` / `StreamEventBroadcastNow`（实现 `ShouldBroadcast` / `ShouldBroadcastNow`，保持频道、事件名与 payload 格式一致）。
4. **队列与 `Queueable`**
   - 当 `Illuminate\Foundation\Queue\Queueable` 不存在（L8–L10）时，`compat/autoload.php` 自动将 `Illuminate\Bus\Queueable` 设为别名。
5. **向量数据库（pgvector）**
   - `Blueprint::vector()`、`whereVectorSimilarTo()` 在 L8–L11 下通过 `Compat\Database\VectorMacros` 自动注册（目前仅支持 PostgreSQL + `pgvector`）。
   - `Schema::ensureVectorExtensionExists()` 在 L10–L11 可直接调用；**Laravel 8 / 9 的 `Schema\Builder` 不支持 Macroable**，迁移中请改用 `Laravel\Ai\Compat\Database\VectorMacros::ensureVectorExtensionExists()` 或直接执行 `DB::statement('CREATE EXTENSION IF NOT EXISTS vector')`。
6. **Artisan 命令与 `laravel/prompts`**
   - `laravel/prompts` 已移至 `suggest`；L8/L9 未安装时，`make:agent` 与 `agent:chat` 自动回退为 Symfony Console 原生交互。
7. **`laravel/mcp` 可选依赖说明**
   - `laravel/mcp ^1.0` 要求 PHP `^8.2` 与 `illuminate/json-schema ^12.41`，因此 **Laravel 8–10 或 PHP 8.1 项目不可启用 MCP 工具集成**；其余 Agents / Tools / Structured Output / Streaming / Broadcasting / Embeddings / Reranking / Audio / Image / Transcription / Files / Stores / Classification / Fakes 全家桶功能均可正常使用。

---

## 四、同步上游 `laravel/ai` 的维护流程

```bash
# 1. 拉取官方最新代码并合并到 compat 分支
git fetch upstream --tags
git checkout compat/laravel-8-11
git merge upstream/1.x

# 2. 如果上游新增了 PHP 8.2/8.3 语法，先用 Rector 降级（按需预览 --dry-run）
php vendor/bin/rector process --config=tools/rector-downgrade.php --dry-run

# 3. 执行 PHP 8.1 全量语法检查
/opt/homebrew/opt/php@8.1/bin/php tools/lint-php81.php

# 4. 推送后由 .github/workflows/compat-tests.yml 自动跑完 L8-L13 全矩阵回归
git push origin compat/laravel-8-11
```
