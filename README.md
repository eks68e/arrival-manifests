# Arrival manifests

Imports the pilgrim lists that Hajj offices send, cleans them, and shows what arrived, what the system changed and why.

**Built so far:** Part 1, the import. Login, approval and the reports are not built yet, so run it only on your own computer.

## Run it

Needs PHP 8.4 or newer with the `intl`, `iconv` and `pdo_sqlite` extensions, and Composer.

```
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Open the address it prints and upload the files from `data/`. To import all three at once: `php artisan manifests:import`.

Run the tests with `php artisan test`.

## Where the rules are

| File | What it does |
|---|---|
| `app/Importing/Parsers` | Reads each office's file layout without judging it |
| `app/Importing/RowCleaner.php` | Cleans and checks one row on its own |
| `app/Importing/PassportRepair.php` | Letter O typed for zero, and passport patterns |
| `app/Importing/ListReconciler.php` | Repeated people, two groups, two offices, capacity, final state |
| `app/Importing/ManifestImporter.php` | Runs the steps in one transaction |

## Languages

The site is in English and Arabic (right to left). It starts in the browser's language, and the button at the top switches it. The translations are in `lang/ar.json`. A test fails if any text has no Arabic translation.

## Audit log

`/audit` shows every record with each value before and after, its state and the reason for every change. The link on that page downloads the same log as an Excel file. A test fails if any value changes without a recorded reason.
