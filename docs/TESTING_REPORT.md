# Testing Audit Report

**Project:** Laravel 12 / PHPUnit 11  
**Audit date:** 2026-12-07  
**Scope:** Static review of the test suite, its factories, configuration, and relevant route definitions. Audit only; no application code or tests were changed.

## Skill source and applicability

Applied `.agents/skills/laravel-testing/SKILL.md` (Laravel Community, version 1.2.3), especially its guidance on deterministic factory data, HTTP feature tests, exact response assertions, and database isolation. The installed skill targets Laravel 13, PHP 8.3+, and Pest 4/5 or PHPUnit 12/13. This project declares Laravel `^12.0`, PHP `^8.2`, and PHPUnit `^11.5` in `composer.json` lines 7–23; no Pest dependency or `tests/Pest.php` was found. Therefore, PHPUnit-specific review was used and Laravel 13/PHPUnit 12–13-only APIs were not treated as requirements.

## Findings

### TEST-001 — Factory foreign keys use arbitrary IDs

- **Severity:** Medium
- **Evidence:** `database/factories/CategoryFactory.php:24`, `database/factories/PageFactory.php:24`, and `database/factories/PostFactory.php:26–27` assign `user_id` and `category_id` using `rand()` over fixed ID ranges. The corresponding schema uses foreign keys: `database/migrations/2022_12_27_115853_create_categories_table.php:20`; `database/migrations/2022_12_27_115916_create_posts_table.php` defines post foreign keys; `database/migrations/2023_01_07_092440_create_pages_table.php` defines the page user foreign key. Current tests often override these IDs, but a factory used without overrides depends on unrelated records existing at those exact IDs.
- **Impact:** Factory-created records can fail foreign-key constraints or bind to the wrong fixture as test order/data changes. This weakens repeatability and makes factories unsafe as general test setup, contrary to the skill's `factory-define` and `factory-relationships` guidance.
- **Suggested solution:** Build related records through factories/relationship definitions (for example, `User::factory()` and `Category::factory()`), or require explicit valid foreign keys from callers. Avoid random primary-key guesses.
- **Validation status:** Static evidence confirmed. Runtime behavior not tested.

### TEST-002 — Category controller tests exercise the homepage

- **Severity:** Medium
- **Evidence:** `tests/Feature/Front/CategoryControllerTest.php:17` describes the test as returning published posts on the homepage, and line 42 requests `/`. Line 78 also requests `/`. The category endpoint is registered separately as `GET /category/{slug}` in `routes/front.php:15` with name `category.show`. No request to `category.show` appears in `CategoryControllerTest.php`.
- **Impact:** The test class does not verify the category controller's route behavior, category filtering, missing-category response, or category pagination. Homepage behavior is duplicated here instead, leaving the named controller's contract without direct feature coverage.
- **Suggested solution:** Exercise `route('category.show', $category->slug)` in these tests, assert the requested category's published posts and pagination, and add a not-found case if that behavior is part of the controller contract. Keep homepage coverage in `HomeControllerTest.php`.
- **Validation status:** Static evidence confirmed from test and route definitions. Runtime behavior not tested.

## Checks and blocked validation

- **Framework/configuration review:** Completed by reading `composer.json`, `phpunit.xml`, the tests, factories, migrations, and route declarations.
- **Isolation evidence:** Feature tests generally use `RefreshDatabase`; `phpunit.xml:14–19` configures in-memory SQLite and array-backed cache, mail, queue, and session drivers.
- **Test execution:** Not run. The user instructed not to execute unreviewed scripts; the PHPUnit runner was not reviewed or launched. Consequently, pass/fail counts, runtime exceptions, and migration execution status are **blocked / unverified**, not presumed successful.
- **Code/test changes:** None. Only this report was created.
