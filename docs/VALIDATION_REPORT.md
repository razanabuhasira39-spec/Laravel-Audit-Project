# Validation Report

Static source validation of five distinct claims from the existing reports. No tests or application code were run or changed.

| Report claim | Source evidence checked | Validation |
|---|---|---|
| Writer post list/search exposes records without owner scoping (Security) | `routes/admin.php:14-22` places post routes under `auth`/`can:admin-login`; `PostPolicy.php:14-17` allows Writer role; `PostController.php:32-42,169-181` queries `Post` without an ownership filter. | Confirmed in source. Runtime authorization not exercised. |
| Post content is emitted as unescaped HTML (Security) | `PostRequest.php:25-36` validates content as a string but does not sanitize it; `resources/views/front/post.blade.php:38` uses `{!! $post->content !!}`. | Unsafe rendering path confirmed. No payload was run. |
| Tag listing eager-loads all posts for each paginated tag (Database) | `TagController.php:18-22` calls `Tag::with('posts')->paginate(15)`. | Confirmed in source; row counts and impact unmeasured. |
| Category API detail loads posts absent from its resource output (Performance) | `ApiCategoryController.php:21-25` eager-loads `posts`; `CategoryResource.php:17-24` returns only category id, name, and slug. | Unnecessary eager load confirmed in source. No query trace captured. |
| Post factory guesses foreign keys with random IDs (Testing) | `PostFactory.php:25-27` uses `rand(1, 10)` and `rand(1, 5)`; `create_posts_table.php:24-25` declares both as constrained foreign keys. | Confirmed in source; factory execution not tested. |

Validation was limited to the cited repository source. No runtime behavior or production data was checked.
