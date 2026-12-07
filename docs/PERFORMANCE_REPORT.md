# Performance Audit Report

**Project:** Laravel 12 / PHP application  
**Audit date:** 2026-12-07  
**Scope:** Static repository review of Laravel request paths, Eloquent loading, list bounds, caching patterns, and frontend entry points. Audit only; no application code or tests changed.

## Method and skill sources

Applied the installed **technical-debt** skill, version **1.1.2**, from `.agents/skills/technical-debt/SKILL.md`, using its performance checks: `perf-n-plus-one`, `perf-missing-pagination`, `perf-bundle-bloat`, and `perf-no-caching`. For Laravel query interpretation, also consulted `.agents/skills/laravel-database-optimization/SKILL.md` (version **1.2.2**) and its `query-eager-loading`, `data-avoid-unbounded`, `cache-remember`, and `debug-explain-analyze` guidance. The latter skill describes Laravel 13; this project declares Laravel `^12.0`, so its general Eloquent/query guidance was used, not version-specific APIs.

Evidence is from checked-in source and manifests only. No scripts, builds, tests, database queries, or benchmarks were executed. Severity describes the statically evidenced issue; performance magnitude depends on production data and traffic unless stated otherwise.

## Findings

### PERF-001 — Unbounded comments on public post detail

- **Skill source / rule:** technical-debt `perf-missing-pagination`; Laravel database optimization `data-avoid-unbounded`
- **Severity / impact:** High / High
- **Effort / priority:** M / P1
- **Evidence:** `app/Http/Controllers/Front/PostController.php:15-17` eager-loads `comments.user` without a limit. `resources/views/front/post.blade.php:104-126` iterates and renders the entire relation. The API has the same exposure at `app/Http/Controllers/Api/ApiPostController.php:23`; `app/Http/Resources/PostResource.php:21` includes all loaded comments for the `posts.show` route.
- **Impact:** A popular post can cause an unbounded comment query, model hydration, HTML/JSON response, and render cost. The comments migration (`database/migrations/2023_05_21_124852_create_comments_table.php:14-19`) has no per-post count limit or application bound.
- **Suggested solution:** Paginate comments independently on the web detail page and expose a bounded/paginated comments contract for API detail. Eager-load user fields needed for each page only. Preserve an explicit maximum page size.
- **Validation status:** **Confirmed statically; runtime magnitude unverified.** No dataset-size or response-time measurement was taken.

### PERF-002 — Shared blog layout loads unbounded reference collections per page

- **Skill source / rule:** technical-debt `perf-missing-pagination`, `perf-no-caching`; Laravel database optimization `data-avoid-unbounded`
- **Severity / impact:** Medium / Medium
- **Effort / priority:** M / P2
- **Evidence:** `app/View/Components/BlogLayout.php:34-37` retrieves every root category and recursively eager-loads all descendants with `get()`. Lines `40-45` retrieve every page and every tag having a published post, also with `get()`. This component renders `resources/views/layouts/blog.blade.php` and is used on public blog pages.
- **Impact:** Category-tree, page, and tag rows are repeatedly fetched and retained for each rendered blog request. As these tables grow, both database work and memory scale with total reference rows rather than a bounded display size.
- **Suggested solution:** Bound navigation data at the product level (e.g. curated/limited navigation), and cache stable shared reference data with explicit invalidation or a short TTL. Keep recursive category depth/data bounded. Confirm actual table growth and request frequency before choosing cache policy.
- **Validation status:** **Confirmed statically; production table sizes and request frequency unverified.**

### PERF-003 — Category API detail unnecessarily hydrates all related posts

- **Skill source / rule:** technical-debt performance checklist (expensive read path review); Laravel database optimization `query-eager-loading`, `data-avoid-unbounded`
- **Severity / impact:** Medium / Medium
- **Effort / priority:** S / P2
- **Evidence:** `app/Http/Controllers/Api/ApiCategoryController.php:21-25` calls `Category::with('posts')` for a single category. `app/Http/Resources/CategoryResource.php:17-24` serializes only the category `id`, `name`, and `slug`; it never serializes posts.
- **Impact:** Every category detail request performs an unnecessary relation query and hydrates every post attached to that category, while adding no response fields. Cost grows with category size.
- **Suggested solution:** Remove the unused eager load. If posts are intended in the API response, expose a separately paginated posts endpoint or bounded relation and serialize it explicitly.
- **Validation status:** **Confirmed statically.** No query trace was captured.

### PERF-004 — Previous/next post accessors execute repeated queries during one render

- **Skill source / rule:** technical-debt `perf-n-plus-one` (repeated relation-like reads); Laravel database optimization `query-eager-loading`
- **Severity / impact:** Medium / Medium
- **Effort / priority:** S / P2
- **Evidence:** `app/Models/Post.php:31-39` implements `next` and `previous` as query-building accessors that run `first()` on every access. `resources/views/front/post.blade.php:135-140` accesses `previous` up to three times; lines `149-153` accesses `next` up to three times.
- **Impact:** A post detail response can run up to six neighbor lookups in addition to the primary post and comment queries. This is a fixed repeated-query cost per request rather than a list-size N+1, and the template repeats it even when the result is unchanged.
- **Suggested solution:** Resolve each neighbor once in the controller (or introduce a query-backed relationship strategy) and pass the result to the view. Ensure neighbor selection semantics are intentional, then verify query counts on the detail route.
- **Validation status:** **Confirmed statically; runtime query count not captured.**

## Checklist results

| Check | Result | Evidence / reason |
|---|---|---|
| N+1 / repeated query patterns on list endpoints | **PASS (static review)** | Main public list (`app/Http/Controllers/Front/HomeController.php:12-17`) eager-loads category and user before paginating; category and tag list queries use the `publishedPosts()` scopes which eager-load user/category (`app/Models/Category.php:27-30`, `app/Models/Tag.php:17-20`) and paginate. API post index eager-loads user/category/tags and paginates (`app/Http/Controllers/Api/ApiPostController.php:14-18`). Runtime query-count behavior was not measured. Detail-route repeat/unbounded cases are findings PERF-001 and PERF-004. |
| List endpoints return unbounded result sets | **FAIL** | Findings PERF-001 and PERF-002. Other inspected primary post/category/tag/API index listings have pagination. |
| Frontend initial bundle under ~200 KB gzip | **BLOCKED** | `package.json` defines a Vite build, but no build was run. Compressed output size cannot be established from source alone. |
| Route-level frontend splitting | **PASS (configuration evidence)** | `vite.config.mjs:7-14` defines separate app/blog/admin entries; `resources/views/layouts/blog.blade.php:14`, `resources/views/admin/layouts/admin.blade.php:11`, and `resources/views/layouts/app.blade.php:14` each load only their corresponding CSS/JS entry pair. This verifies entry-point separation, not resulting chunk size or network behavior. |
| Expensive read-path caching | **BLOCKED / needs measurement** | No cache usage appears in the inspected `BlogLayout` shared reads. Static review establishes repeated shared reads (PERF-002), but no production traffic, query timing, or DB load is available to prove which paths warrant caching or define safe invalidation. |

## Blocked checks and validation limits

- Frontend gzip budget and generated chunks: blocked because the Vite build was not executed.
- SQL query plans, index use, live row counts, and real request query counts: blocked because no database connection or SQL/benchmark tooling was used.
- Cache benefit and safe TTL/invalidation: blocked pending production read frequency, data-change patterns, and latency measurements.
- No project scripts or tests were executed, and no runtime performance claim is made.

## Prioritized performance debt ledger

| # | Issue ID | Item | Exact location(s) | Effort | Impact | Priority | Status |
|---:|---|---|---|:---:|:---:|:---:|---|
| 1 | PERF-001 | Unbounded post comments in web and API detail | `app/Http/Controllers/Front/PostController.php:15-17`; `resources/views/front/post.blade.php:104-126`; `app/Http/Controllers/Api/ApiPostController.php:23`; `app/Http/Resources/PostResource.php:21` | M | HIGH | P1 | Confirmed statically |
| 2 | PERF-002 | Unbounded shared categories/pages/tags reads on blog requests | `app/View/Components/BlogLayout.php:34-45` | M | MEDIUM | P2 | Confirmed statically |
| 3 | PERF-003 | Unused eager-loaded posts on category API detail | `app/Http/Controllers/Api/ApiCategoryController.php:21-25`; `app/Http/Resources/CategoryResource.php:17-24` | S | MEDIUM | P2 | Confirmed statically |
| 4 | PERF-004 | Repeated previous/next lookups on post detail | `app/Models/Post.php:31-39`; `resources/views/front/post.blade.php:135-153` | S | MEDIUM | P2 | Confirmed statically |

## Audit totals

- **Findings:** 4 (1 High severity, 3 Medium severity)
- **Checklist:** 2 PASS, 1 FAIL, 2 BLOCKED (entry-point splitting passes only at configuration level)
- **Top fixes:** bound comments first because both web and API responses grow with comments; then remove the unused category relation load; then eliminate repeated neighbor queries. Bound/cache shared navigation after confirming scale and invalidation needs.

