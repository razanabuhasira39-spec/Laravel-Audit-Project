# Assignment 4: Laravel Security Audit

## Laravel OWASP Security Audit Report

> No React/Inertia.js detected; this is a Blade application. Laravel OWASP checklist applied.
> Scope: whole codebase at commit `f5663fb`. Production configuration, infrastructure, and live dependency advisories are not observable from this checkout.
> Proof: no security tests were added or run. Independent disproval: not done.

### Confirmed

1. **HIGH — Writers can read other writers' posts and drafts (A01:2025)**
   - Actor and input: an authenticated writer visits `GET /admin/post` or submits a search to `GET /admin/post/search`.
   - Missing control: the admin group correctly limits access to writers/admins (`routes/admin.php:14`), and edit/delete policies check post ownership (`app/Policies/PostPolicy.php:34-46`), but the list and search queries are unscoped. The index policy only checks for the Writer role (`app/Policies/PostPolicy.php:14-17`); `PostController@index` retrieves all posts (`app/Http/Controllers/Admin/PostController.php:32-42`) and `search` likewise searches all posts (`app/Http/Controllers/Admin/PostController.php:169-181`). The README describes writers as managing their own posts.
   - Result: a writer can read other writers' post titles and content, including unpublished drafts, from the admin list/search results. No write access to those posts was established by this path.
   - Fix: scope writer list/search queries to `user_id = auth()->id()` and keep admin access to all posts; add regression coverage for draft visibility.

2. **HIGH — Stored HTML in post content executes on public pages (A05:2025)**
   - Actor and input: a writer with access to `POST /admin/post` submits `content` in a valid post form (`app/Http/Requests/Admin/PostRequest.php`).
   - Missing control: the content is stored and later emitted unescaped by `resources/views/front/post.blade.php:38`.
   - Result: crafted HTML/script can execute in visitors' browsers when viewing that published post, enabling persistent cross-site scripting in the blog's origin.
   - Fix: sanitize rich text with a strict HTML allowlist before storage/rendering, or render it escaped if rich text is not required. Add a regression test for dangerous elements and attributes.

3. **HIGH — Stored HTML in custom pages executes on public pages (A05:2025)**
   - Actor and input: an administrator submits page `content` through the admin page form; page management is behind `can:admin-only` (`routes/admin.php:25-32`).
   - Missing control: page content is rendered unescaped at `resources/views/front/page.blade.php:12` without sanitization.
   - Result: crafted content executes in visitors' browsers when they view the page. This requires a privileged administrator account, but affects every visitor to the page.
   - Fix: apply the same allowlist HTML sanitizer used for post content, or escape the content. Add a regression test.

### Needs validation (no severity)

1. **Production debug mode** — `config/app.php:70` reads `APP_DEBUG` from the environment and defaults to false. Check the deployed environment has `APP_DEBUG=false` and that an error page does not expose a trace.
2. **Production secrets and database privilege** — `.env` is ignored by Git, but this checkout cannot establish the deployed `APP_KEY` is unique or that the production database account is restricted. Check deployment secret management and database grants.
3. **Production HTTPS and cookie flags** — session cookies are HttpOnly and SameSite=Lax (`config/session.php`), while `secure` depends on `SESSION_SECURE_COOKIE`. Verify production serves HTTPS and sets the secure cookie flag (or correctly detects HTTPS).
4. **Route inventory** — `php artisan route:list --json` could not run because the installed dependencies require PHP >= 8.4.1 and the available CLI is PHP 8.0.28. Route declarations were reviewed directly; repeat the generated route inventory using the project's supported PHP runtime and production dependency set.
5. **Dependency advisories** — `composer.lock` and `package-lock.json` are present. `composer audit` and `npm audit` were not run, so current advisory status remains unknown.

### Hardening (no severity)

1. No application security-header middleware or header configuration was found. Add suitable CSP, X-Content-Type-Options, Referrer-Policy, frame protection, and production HSTS headers, accounting for the site's required inline assets.
2. The API CORS configuration allows any origin (`config/cors.php:18-32`). The API routes reviewed are public read-only endpoints and credentials are disabled, so this was not confirmed as an access-control vulnerability. Restrict origins if the API is intended for a known set of clients.
3. Session lifetime defaults to 120 minutes (`config/session.php:34`); consider a shorter idle timeout appropriate to the admin workflow.

### Coverage

- Reviewed: route declarations and middleware, authorization policies/gates, public API resource shaping, CSRF middleware and web forms, login throttling and session regeneration/invalidation, password hashing, mass assignment and request validation, SQL/input patterns, file upload validation, exception configuration, session cookie configuration, Blade output, CORS, lockfile presence, and debug configuration.
- No React/Inertia checks apply. No confirmed issue found in the reviewed CSRF, password hashing, SQL injection, upload validation, or API credential exposure paths.
- Not reviewed: deployed environment values, infrastructure permissions/proxy/CDN headers, production monitoring/alert delivery, live dependency advisory state, or behavior requiring the supported PHP runtime. Automated security proof and independent disproval were not performed.

## Task 4: Validation and Critical Thinking

### Validation performed

- Re-traced the writer post-listing path from `routes/admin.php` through `PostController::__construct()`, `PostPolicy::viewAny()`, and `PostController::index()`. The route group admits authenticated admins and writers, `viewAny` admits users with the Writer role, and `index()` queries `Post::with(...)->latest()->paginate(15)` without an ownership condition. The search action is separately registered in the same group and also queries `Post::query()` without an owner condition. No global Post scope was found in `app/Models/Post.php`. This supports the reported cross-writer read exposure, including drafts; edit/delete ownership checks do not constrain these read paths.
- Re-traced the post-content path from `PostRequest` validation to `PostController::store()` and `update()`, then to the published-post lookup and the unescaped `{!! $post->content !!}` output in `resources/views/front/post.blade.php`. Validation enforces presence and string length, not safe HTML. The route is available to Writer-role users; a published post is required for public execution.
- Re-traced the custom-page path from `PageRequest` through the admin-only page routes and controller to the unescaped `{!! $page->content !!}` output. This confirms the code path, with the important precondition that an administrator must be compromised or malicious.
- Checked the counter-evidence visible in the repository: HTML editing is an intended content feature, so escaping would break formatting; this does not make unrestricted script-capable HTML safe. A sanitizer with a narrow formatting allowlist is the appropriate suggested control. `PostPolicy` ownership checks protect mutations, but do not authorize or scope list/search reads.
- No feature test was executed and no exploit payload was run. The installed CLI is PHP 8.0.28 while `composer.json` requires PHP `^8.2` and the project uses Laravel 12, so runtime proof requires a supported PHP environment. These findings are source-validated, not runtime-verified. Suggested safe regression proofs are isolated tests using two Writer users and synthetic posts, plus stored-content tests asserting dangerous elements/attributes are removed or rendered inert; do not use production or staging data.

### Critical assessment and limits

- **Writer disclosure:** Confirmed by the unscoped read queries. The demonstrated impact is confidentiality loss for post records returned by the list/search pages; this evidence does not establish that writers can edit or delete another writer's records.
- **Post stored XSS:** Confirmed as an unsafe rendering path reachable by a Writer who can submit content and publish a post. Actual script execution depends on the submitted markup, browser behavior, and any security headers supplied by infrastructure; no deployed header policy was available to assess. A restrictive CSP may reduce impact but does not replace sanitization.
- **Page stored XSS:** Confirmed as an unsafe rendering path, but its actor precondition is administrator-level access. It should remain separate from the writer-reachable post issue so the report does not imply equal exploitability.
- **Outside-repository controls:** Debug mode, HTTPS and secure-cookie behavior, response headers, production database privileges, and current dependency advisories remain unknown. Repository defaults or missing application middleware cannot prove the deployed configuration. The report therefore lists these as needs-validation items and does not assign severity.
- **Overall confidence:** High for the identified source paths and missing controls; limited for runtime reachability and deployed mitigations because no supported-runtime execution, test database proof, or production configuration review was performed. Re-run the proposed regression tests and review the deployment controls before treating the audit as fully validated.

### Recommended Commands

```sh
composer audit
npm audit
php artisan route:list --json
```
