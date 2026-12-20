# Decisions and differences from the plan

| Plan | Built | Why |
|---|---|---|
| Slim 4 + Twig + Composer | Own 400-line router/dispatcher, plain PHP templates with `enw_e()` / `enw_rich()` helpers, no Composer packages | The build environment could not reach Packagist. Everything is behind small classes (`App`, `Admin`, `View`), so Slim/Twig can be introduced later without touching the data layer |
| Vue 3 builder | Server-rendered editor (actions as buttons, language tabs, iframe preview refreshed on save) | Smaller, works without JavaScript, fully tested over HTTP. A JS builder can be added on top of the same save endpoint |
| Links stored as `{page: key}` | Stored as the string `page:<key>` | Simpler validation and forms; same meaning |
| New uploads in `public/media/` | `public/assets/img/uploads/` | One image folder, existing image URLs unchanged |
| HTMLPurifier | `DOMDocument` allowlist sanitizer (`Html\Sanitizer`) with 14 tests | No dependency; the inline policy is small. Revisit when the HTML block is added |
| Image variants | Re-encode, resize to 2400 px, EXIF rotation if the extension exists | Variants and `srcset` come next |
| Symfony Mailer | PHP `mail()`; messages stored first | Keep it dependency-free; one class to replace |
| Block designer | Not built | See section 5.4 of the plan |

Repeater and gallery rows keep stable ids (`i1`, `i2`, ...) as in the legacy data, so texts stay attached to the right row when rows are reordered.
