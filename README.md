# Testorix API

The backend of Testorix: a Laravel service that generates PHPUnit tests from PHP source code. It parses
the code into a syntax tree, finds the paths each method can take, asks Gemini for test methods in
batches, assembles them into one test class, then has a local Qwen model review and repair the result.

The command-line client is published separately on npm:
[testgen-cli](https://www.npmjs.com/package/testgen-cli) ([source](https://github.com/Ahmad-Tayh2/testgen-cli)).

## How a file becomes a test class

```
PHP source
  │
  ├─ 1. Parse      nikic/php-parser → classes, methods, parameters, types, throws, calls;
  │                cached by a hash of the code, so unchanged files are not parsed twice
  ├─ 2. Paths      static analysis, no model: branches, loops, exceptions and early
  │                returns become the scenarios each test must cover
  ├─ 3. Generate   methods sent to Gemini in batches; rate limits and timeouts retried
  │                with exponential backoff; output tokens capped per call
  ├─ 4. Assemble   one PHPUnit class: imports and setUp come from the parsed code,
  │                not from the model, so batches cannot disagree
  ├─ 5. Check      syntax and structure validation
  └─ 6. Review     optional: Qwen 2.5 Coder via Ollama finds missing imports, a wrong
                   namespace or syntax errors; quick fixes applied, up to 2 rounds
```

The code lives in [app/Services/TestGenerator/](app/Services/TestGenerator/); the pipeline entry point
is [FastPipelineOrchestrator.php](app/Services/TestGenerator/FastPipelineOrchestrator.php).

## API

All routes are under `/api`; everything except registration, login and health needs a Sanctum token.

| Area | Routes |
| --- | --- |
| Auth | `POST auth/register`, `POST auth/login`, `GET auth/me`, `POST auth/logout` |
| Files | upload, list, show and delete source files |
| Generation | `POST tests/generate`, `POST tests/generate-from-file`, `GET tests/status/{jobId}`, `GET tests/download/{jobId}` (queued jobs) |
| Fast pipeline | `POST v1/fast-pipeline/generate`, `GET v1/fast-pipeline/status`, `GET v1/fast-pipeline/metrics` |
| Billing | Stripe plans with usage limits, subscribe, cancel, usage analytics, signature-verified webhook |

OpenAPI docs are generated with l5-swagger; example requests are in [docs/API_TESTING.md](docs/API_TESTING.md).

## Run it

Requirements: PHP 8.2+, Composer, Redis (queue), a Gemini API key, and optionally
[Ollama](https://ollama.com) with `qwen2.5-coder:7b-instruct` for the review step.

```bash
composer install
cp .env.example .env && php artisan key:generate   # then set GEMINI_API_KEY
php artisan migrate
php artisan serve                                  # http://localhost:8000
php artisan queue:work                             # in a second terminal
```

To turn on the Qwen review: `ollama pull qwen2.5-coder:7b-instruct`, then set
`TESTGEN_ENABLE_QWEN_VALIDATION=true`.

Try the pipeline on the sample controller without the API:

```bash
php scripts/test_fast_pipeline.php     # uses examples/UserController.php
```

## Design notes

The plan for the fast pipeline, the progress log and an analysis of local-model latency with Ollama
are in [docs/](docs/).

## Status

An experiment from November–December 2025, not deployed. Batches are sent one after another; a
branch that spread work across several models was tried and dropped because of latency.
