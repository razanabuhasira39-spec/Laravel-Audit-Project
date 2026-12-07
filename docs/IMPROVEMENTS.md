# Improvements

**Date:** 2026-12-07  
**Scope:** Five source-confirmed issues listed in [VALIDATION_REPORT.md](VALIDATION_REPORT.md). This records fixes and focused regression evidence; it is not a repeated audit.

## Before and after

| Issue | Before (source evidence) | After (change and evidence) |
| --- | --- | --- |
| Writer post disclosure | Admin post list and search queried `Post` without `user_id` filtering; verified in the validation report. | Both queries now limit non-admin users to their own posts. `test_writer_post_list_and_search_only_show_their_posts` checks list and search responses against another writer's post. |
| Stored HTML in post content | The post view emitted content with `{!! $post->content !!}`; verified in the validation report. | Blade's escaped `{{ }}` output renders supplied markup as text. `test_post_page_escapes_stored_markup` submits script markup and checks the escaped response. Rich text formatting is therefore displayed as text on this page. |
| Tag page loads all related posts | `Tag::with('posts')->paginate(15)` loaded related post rows to display only their counts. | The controller uses `withCount('posts')` and the view reads `posts_count`. `test_tag_index_counts_posts_without_loading_the_post_collection` verifies the count and absence of a post collection query. |
| Category API loads unused posts | Category detail eager-loaded `posts`, while `CategoryResource` returned only `id`, `name`, and `slug`. | The detail query no longer eager-loads posts. `test_category_api_detail_does_not_query_posts` checks the API response and captured SQL. |
| Post factory guesses foreign keys | `PostFactory` chose user and category IDs with `rand()`, which could reference missing records. | The factory now creates user and category relationships. `test_post_factory_creates_valid_foreign_key_records_without_existing_fixtures` creates a post without pre-existing fixtures and verifies both referenced records. |

## Verification evidence

- Test isolation: `phpunit.xml` sets `APP_ENV=testing`, `DB_CONNECTION=sqlite`, and `DB_DATABASE=:memory:`. The repository `.env` is configured for local development, not selected by this PHPUnit configuration. The baseline and post-change PHPUnit runs used that configuration.
- Baseline: `php vendor/bin/phpunit` passed **50 tests, 150 assertions** before edits.
- Focused regressions: `php vendor/bin/phpunit tests/Feature/ImprovementRegressionTest.php` passed **5 tests, 17 assertions** after edits.
- Full suite after edits: `php vendor/bin/phpunit` passed **55 tests, 167 assertions**.
- `php artisan test` could not launch its child process because Symfony Process reported that the configured Windows working directory did not exist in that subprocess. Direct PHPUnit execution worked and is the source of the results above.
- Pint formatting verification was attempted with `php vendor/bin/pint --test` but Pint could not read the configured Windows workspace path. Formatting status is therefore blocked/unverified.
- No production or staging database was accessed. No push was performed.

## Skill sources applied

- [Laravel OWASP security](../.agents/skills/laravel-owasp-security/SKILL.md): resource access scoping and safe Blade output.
- [Laravel database optimization](../.agents/skills/laravel-database-optimization/SKILL.md): avoid unused eager loads and use aggregate counts.
- [Laravel testing](../.agents/skills/laravel-testing/SKILL.md): isolated feature regression tests and deterministic relationship setup. The installed guide targets Laravel 13 and PHPUnit 12/13; this project uses Laravel 12 and PHPUnit 11, so the tests follow the project's installed APIs.
- [PHP best practices](../.agents/skills/php-best-practices/SKILL.md): minimal query callbacks and framework conventions.

These skill checks were applied to the changed paths after implementation. They do not establish deployment configuration or production behavior.
