# Database Optimization Audit Report

**Project:** Laravel 12 application (`laravel/framework` `^12.0`, PHP `^8.2`)
**Audit date:** 2026-12-07
**Scope:** Static review of application query usage and migration definitions, guided by the installed `laravel-database-optimization` skill. No application code or tests were changed.

## Skill source and applicability

- `.agents/skills/laravel-database-optimization/SKILL.md`, version 1.2.2, MIT, author `agent-skills`.
- `.agents/skills/laravel-database-optimization/AGENTS.md` and the specific rules cited below.
- The skill documents Laravel 13 / PHP 8.3+; this project declares Laravel 12 / PHP 8.2+. General query, indexing, and large dataset principles were applied. Laravel 13-specific API guidance was not treated as proof of a defect in this Laravel 12 project.

## Findings

### DB-001 — Eager loading every post for each paginated tag

- **Severity:** High
- **Location:** `app/Http/Controllers/Admin/TagController.php:20`
- **Skill rule:** `data-avoid-unbounded` and `query-select-columns`
- **Evidence:** `Tag::with('posts')->paginate(15)` paginates tag records but eager loads the complete `posts` relationship for all tags on the current page. There is no constraint, aggregate, or related-post pagination in this query.
- **Impact:** A page of tags with many posts can hydrate a large number of Post models and transfer their full selected columns, increasing database work, memory use, and response time as associations grow.
- **Suggested solution:** If the view only displays a count, replace the relationship load with `withCount('posts')`. If it displays examples, eager load only required columns and a deliberately bounded set of related posts, or provide a separate paginated post view.
- **Validation status:** Static evidence confirmed. Runtime row counts, rendered view usage, and memory/query impact were not measured.

### DB-002 — Newsletter job materializes all subscriber emails

- **Severity:** Medium
- **Location:** `app/Jobs/NewsLetterWeekly.php:38,43-44`
- **Skill rule:** `data-avoid-unbounded` and `data-chunk-by-id`
- **Evidence:** `User::select('email')->where('news_letter', true)->pluck('email')` materializes every matching address as a collection, which is then traversed in a `foreach`.
- **Impact:** Job memory grows with subscriber count. A sufficiently large audience can cause high memory use or worker exhaustion; a long single job also delays queue throughput.
- **Suggested solution:** Process subscribers in bounded ID chunks / lazy iteration and dispatch bounded mail batches or per-recipient jobs. Preserve deterministic progress and avoid loading the full audience in one collection.
- **Validation status:** Static evidence confirmed. Subscriber volume, queue configuration, and worker memory limits were not available/queried.

### DB-003 — Post search uses leading-wildcard substring predicates

- **Severity:** Medium
- **Location:** `app/Http/Controllers/Admin/PostController.php:175-177`
- **Skill rule:** `index-full-text` and `debug-explain-analyze`
- **Evidence:** Search applies `LIKE "%{$searchedText}%"` to both `title` and `content`; the post migration declares no full-text index (`database/migrations/2022_12_27_115916_create_posts_table.php:18-26`).
- **Impact:** Conventional B-tree indexes generally cannot seek efficiently for a pattern beginning with `%`; the paginated result query may scan many post rows as the table grows. Pagination limits returned rows but does not establish that matching work is bounded.
- **Suggested solution:** Choose search semantics and database driver first. For token-based search, consider a driver-appropriate full-text index/query and a migration compatible with the production database. If true substring matching is required, evaluate a suitable search backend/index. Confirm with representative `EXPLAIN` plans and data.
- **Validation status:** Query and migration evidence confirmed. A full scan is a likely risk, not a measured plan; no database connection or execution plan was inspected.

### DB-004 — No demonstrated index for common published-post listing order

- **Severity:** Medium (needs workload and plan confirmation)
- **Location:** `app/Http/Controllers/Front/HomeController.php:14-16`; schema `database/migrations/2022_12_27_115916_create_posts_table.php:18-26`
- **Skill rule:** `index-composite-indexes` and `debug-explain-analyze`
- **Evidence:** The home listing filters through `published()` (`status = true`) and orders by latest timestamp. The create-post migration defines unique `slug` and foreign keys but no explicit composite index covering `status` and the listing order column. The category listing similarly filters by category and published state (`app/Http/Controllers/Front/CategoryController.php:15-16`).
- **Impact:** Depending on table size, selectivity, engine, and existing deployed indexes, these listing paths may sort or scan more rows than necessary.
- **Suggested solution:** Inspect live schema and representative query plans first. If plans and workload justify it, benchmark a composite index aligned with each dominant predicate/order (for example, a published timestamp listing and a category/published listing). Account for write cost and migration safety before adding indexes.
- **Validation status:** Migration source inspected; deployed schema, existing indexes, data distribution, and query plans were not accessible. This is a candidate for measurement, not a confirmed missing-runtime-index defect.

### DB-005 — Reverse pivot lookup may lack a purpose-built index

- **Severity:** Low (needs workload and plan confirmation)
- **Location:** `database/migrations/2023_01_09_192602_create_post_tag_table.php:18-22`
- **Skill rule:** `index-composite-indexes`
- **Evidence:** The migration creates `unique(['post_id', 'tag_id'])`, whose leading column is `post_id`. Tag-to-post relationships are queried via `Tag::posts()` in `app/Models/Tag.php:14-17` and used in the front tag listing. The migration does not explicitly define the reverse `(tag_id, post_id)` index.
- **Impact:** Pivot lookups beginning with `tag_id` may not benefit from the existing unique index's leftmost prefix, depending on database engine and the constraints/indexes it created. The exact impact depends on the deployed schema and data volume.
- **Suggested solution:** Check actual pivot indexes and inspect the tag listing query plan. If lookup cost warrants it, add a reverse composite index beginning with `tag_id`, using a production-safe migration.
- **Validation status:** Migration and relationship usage inspected. No deployed index catalog or query plan was examined; no performance defect is asserted without that evidence.

## Positive observations

- `HomeController` eager loads the category and user relations for post listings (`app/Http/Controllers/Front/HomeController.php:14-16`).
- The post administration listing uses `withCount` for comments and tags (`app/Http/Controllers/Admin/PostController.php:40-46`).
- Post create/update operations group related database writes in transactions (`app/Http/Controllers/Admin/PostController.php:76-77,124-127`).
- Schema migrations define foreign keys on the primary application relations, unique slugs, and a unique `(post_id, tag_id)` pivot pair.

## Validation and blocked checks

- **Completed:** Static source inspection of the skill references, query-bearing application code, and database migration definitions; exact locations are listed above.
- **Not run:** Tests, Artisan commands, Composer scripts, benchmarks, or any unreviewed project script, per audit scope.
- **Blocked / unavailable:** No live database schema, production database engine/version, representative data volumes, query logs, or `EXPLAIN` / `EXPLAIN ANALYZE` plans were inspected. Therefore index effectiveness, query latency, subscriber scale, and production impact remain unverified. Recommendations involving full-text or composite indexes require validation against the deployed database and workload.
- **Change boundary:** Only this report was added. Application code and tests were not modified.
