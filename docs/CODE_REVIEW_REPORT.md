# PHP Code Review Report

## Review basis

- **Skill source:** `.agents/skills/php-best-practices/SKILL.md` (PHP Best Practices v2.2.0); supplemental project instructions: `.agents/skills/php-best-practices/AGENTS.md`.
- **Project:** Laravel 12 (`laravel/framework` `^12.0`), Composer requires PHP `^8.2`.
- **Runtime observed:** CLI PHP 8.0.28. This runtime is below the project's declared minimum.
- **Scope:** Static review of first-party PHP under `app/`, `routes/`, and `database/`, focusing on the skill's type-system and error-handling rules. This is not a security, behavior, or exhaustive style audit.
- **Method:** Read-only source inspection. No application scripts, tests, or Artisan commands were executed. No application code or tests were modified.

## Findings

### BP-001 — Missing strict typing declaration

- **Severity:** Medium (skill category: Type System; skill labels this category critical)
- **Evidence / locations:** The following reviewed PHP files start with `<?php` and proceed to a namespace or code without `declare(strict_types=1);`:
  - `app/Traits/ApiResponse.php:1-3`
  - `app/Traits/SlugCreater.php:1-3`
  - `app/Models/Post.php:1-3`
  - `app/Models/User.php:1-3`
  - `app/Http/Controllers/Admin/PostController.php:1-3`
- **Impact:** Calls into these files use PHP's default scalar coercion behavior for calls originating in those files, which can let unintended scalar values cross typed boundaries without an immediate `TypeError`. This weakens type contracts and makes defects harder to detect.
- **Suggested solution:** Add `declare(strict_types=1);` immediately after the opening PHP tag in first-party PHP files, using a compatible rollout and checking framework callbacks and call sites.
- **Validation status:** Confirmed by source inspection at the cited locations. No runtime validation; PHP CLI version is below the project requirement.

### BP-002 — Untyped public helper API

- **Severity:** Medium (skill category: Type System)
- **Evidence / location:** `app/Traits/SlugCreater.php:11-12` declares `createSlug(Request $request, $model)` without a type for `$model` and without a return type. The return at line 19 is a slug string.
- **Impact:** Callers can pass arbitrary values for the expected model class, and callers/static analysis cannot rely on a declared string result. Invalid class inputs can fail later during the dynamic static call at line 15.
- **Suggested solution:** Type `$model` as a class-string constrained to the relevant Eloquent model type (or replace it with a typed model-specific abstraction), and declare `: string`. Validate/represent the request field explicitly if the helper is intended for multiple request shapes.
- **Validation status:** Confirmed from the method signature and return statement. No behavior check performed.

### BP-003 — Missing return types on authorization policies

- **Severity:** Medium (skill category: Type System)
- **Evidence / locations:** `app/Policies/PostPolicy.php:14-15`, `24-25`, `34-35`, and `44-45`; `app/Policies/CommentPolicy.php:10-11` and `15-16`. Each policy method has no declared return type although its body returns a boolean expression (`getRole(...)` or an ID comparison).
- **Impact:** Authorization method contracts are implicit, so an accidental non-boolean return can propagate into authorization handling and static analysis provides less assurance around access-control decisions.
- **Suggested solution:** Declare `: bool` where the policy only returns a boolean, or use Laravel's authorization `Response` return type where a response is intentionally returned; keep each implementation's contract explicit.
- **Validation status:** Confirmed by static inspection. Authorization behavior was not exercised.

### BP-004 — Missing parameter and return types in Eloquent model APIs

- **Severity:** Low (skill category: Type System)
- **Evidence / locations:** `app/Models/Post.php:26-27` (`scopePublished($query)`), `31-32` (`getNextAttribute()`), `36-37` (`getPreviousAttribute()`), and relationship methods at `46-47`, `51-52`, `56-57`, `64-65`; `app/Models/Category.php:15-16`, `21-22`, `27-28`, `32-33`, `37-38`, `43-44`, and `51-52`; `app/Models/User.php:59-60`, `64-65`, `69-70`, `74-75`, `79-80`, and `84-85`. These methods omit one or both parameter/return declarations.
- **Impact:** The model API gives callers and static analyzers limited information about query-builder parameters, relationship return values, and nullable adjacent-record accessors. This makes refactors more error-prone and can hide type mismatches.
- **Suggested solution:** Add compatible Eloquent relationship return types (`HasMany`, `BelongsTo`, `BelongsToMany`, `MorphMany`, as applicable), type scope builders and parameters, and declare accurate nullable model return types for accessors. Preserve signatures required by framework overrides.
- **Validation status:** Confirmed by signatures at the cited locations. Framework compatibility was not checked dynamically because the installed PHP CLI is incompatible with the project requirement.

## Blocked checks and limitations

- **Runtime/framework checks — Blocked:** `composer.json` requires PHP `^8.2`; the available `php -v` reports PHP 8.0.28. Laravel 12 application bootstrap, Artisan commands, and framework-dependent static checks were not run.
- **Behavioral validation — Not performed:** No tests or application scripts were executed, per the audit-only instruction. The findings above are source-level observations, not claims of runtime failures.
- **Coverage:** Review was targeted to the skill's type-safety rules and selected first-party PHP files. It does not claim that every rule in the 57-rule skill or every PHP file was exhaustively checked.
