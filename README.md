<p align="center"><img src="/art/logo.svg" alt="Laravel AI SDK Package Logo"></p>

<p align="center">
<a href="https://github.com/carlin-rj/ai/actions/workflows/compat-tests.yml"><img src="https://github.com/carlin-rj/ai/actions/workflows/compat-tests.yml/badge.svg?branch=compat%2Flaravel-8-11" alt="Compat Tests"></a>
<a href="https://packagist.org/packages/carlin/laravel-ai"><img src="https://img.shields.io/packagist/dt/carlin/laravel-ai" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/carlin/laravel-ai"><img src="https://img.shields.io/packagist/v/carlin/laravel-ai" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/carlin/laravel-ai"><img src="https://img.shields.io/packagist/l/carlin/laravel-ai" alt="License"></a>
</p>

## Introduction

`carlin/laravel-ai` is a drop-in compatibility fork of [`laravel/ai`](https://github.com/laravel/ai) supporting **PHP 8.1+** and **Laravel 8.77+, 9.x, 10.x, 11.x, 12.x, and 13.x**, while keeping identical `Laravel\Ai\*` namespaces and declaring `"replace": { "laravel/ai": "self.version" }`.

The Laravel AI SDK provides a unified, expressive API for interacting with AI providers such as OpenAI, Anthropic, Gemini, and more. With the AI SDK, you can build intelligent agents with tools and structured output, generate images, synthesize and transcribe audio, create vector embeddings, and much more — all using a consistent, Laravel-friendly interface.

## Laravel 8–13 Compatibility & Installation

```bash
composer require carlin/laravel-ai

# Optional: if using MCP client/server tools on Laravel 8-13
composer require carlin/laravel-mcp
```

- Preserves the exact `Laravel\Ai\*` namespaces, service provider, config, and Artisan commands so upgrading back to official `laravel/ai` on Laravel 12/13 requires zero code changes.
- See [COMPAT.md](COMPAT.md) for the full compatibility matrix, database vector polyfills, and architecture details.

## Documentation

Documentation for the Laravel AI SDK can be found on the [Laravel website](https://laravel.com/docs/ai-sdk).

## Contributing

Thank you for considering contributing to Laravel! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

Please review [our security policy](https://github.com/laravel/ai/security/policy) on how to report security vulnerabilities.

## License

The Laravel AI SDK is open-sourced software licensed under the [MIT license](LICENSE.md).
