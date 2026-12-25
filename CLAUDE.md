# Notes for whoever works on this code

A Laravel 13 site (PHP 8.4 or newer, SQLite, Blade, own CSS, no build step). `README.md` says how to run it, `DESIGN.md` why it is built this way.

## Rules

- **Never guess.** A value that can be read in two ways stays empty and becomes a question. Every changed value is noted with its reason.
- **Who** may do something is in `app/Policies`, **when** in `app/Approval/ListWorkflow.php`. Another office gets 404, the wrong role 403.
- `app/Checking` checks the import with its own code. Never use code of `app/Importing` there, also when it looks repeated.
- `decisions` and `status_changes` take new rows only. The database refuses anything else.
- Every text on a page goes through `__()` and needs its Arabic in `lang/ar.json`.
- Every `<script>` needs `nonce="{{ $nonce }}"`, otherwise the browser does not run it.
- Files of offices are written and read through `app/Support/PrivateFiles.php`, never put real pilgrims in the project.
- On SQLite, do not use `->change()` in a migration: it builds the table again and loses its triggers.

## Before a commit

```sh
php artisan test
vendor/bin/phpstan analyse --memory-limit=1G
vendor/bin/pint
```
