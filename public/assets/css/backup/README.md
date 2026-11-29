# Original login / register design (backup)

Copies of the first design, saved before the landing-style redesign (2026-11-24):

- `login.php`, `register.php` (this folder)
- `public/assets/css/backup/login.css`, `register.css`

The originals are also still in place at `app/Views/auth/login.php` and `register.php`.

## To switch back to the original design

In `app/Controllers/Auth.php`, change:

    private const THEME = 'landing';

to:

    private const THEME = 'original';

## New design files

- `app/Views/auth/login_landing.php`, `register_landing.php`
- `app/Views/auth/_landing_head.php`, `_landing_brand.php` (shared parts)
- `public/assets/css/auth_landing.css`
