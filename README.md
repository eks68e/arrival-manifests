# Arrival manifests

Imports the pilgrim lists that Hajj offices send, cleans them, and shows what arrived, what the system changed and why.

**Built so far:** Part 1, the import, and Part 2, people, permissions and approval. The reports are not built yet.

## Run it

Needs PHP 8.4 or newer with the `intl`, `iconv` and `pdo_sqlite` extensions, and Composer.

```
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Open the address it prints and log in. Upload the files from `data/` as the data entry person of each office, or import all three at once: `php artisan manifests:import`.

## Logins

`php artisan migrate --seed` creates these demo accounts. They all use the password `manifest-demo-2027`. They are never created when `APP_ENV=production`.

| Role | Email |
|---|---|
| Office data entry | `nho-entry@example.test`, `ihs-entry@example.test`, `apo-entry@example.test` |
| Office supervisor | `nho-supervisor@example.test`, `ihs-supervisor@example.test`, `apo-supervisor@example.test` |
| Operations reviewer | `operations@example.test` |
| Administrator | `admin@example.test` |

Run the tests with `php artisan test`.

## Where the rules are

| File | What it does |
|---|---|
| `app/Importing/Parsers` | Reads each office's file layout without judging it |
| `app/Importing/RowCleaner.php` | Cleans and checks one row on its own |
| `app/Importing/PassportRepair.php` | Letter O typed for zero, and passport patterns |
| `app/Importing/ListReconciler.php` | Repeated people, two groups, two offices, capacity, final state |
| `app/Importing/ManifestImporter.php` | Runs the steps in one transaction |

## Permissions and approval

A list moves: with the office -> office supervisor -> operations -> approved and locked. Either reviewer can return it to the office with a reason.

- **Who** may do something is in `app/Policies`. **When** it is possible is in `app/Approval/ListWorkflow.php`.
- An office that asks for another office's list or record gets "not found", so it does not learn that it exists. Administrators manage accounts and do not see pilgrims.
- A list with open problems cannot move on. The office corrects each person or takes them off with a reason. A passport listed by two offices does not stop the office from sending its list, but it stops approval.
- Records can be edited only while the list is with the office. After approval the supervisor asks for a change and operations agrees or declines. One record can be changed, or the whole list reopened, which then needs the full approval again.
- A passport listed by two offices is settled by operations, the only role that sees both sides. Each office sees its own record and that "another office" listed the passport, without its name or data.
- Another office's new file can never change an approved list. The newcomer waits.
- Every decision is in the `decisions` table: who, their role, when, what and why. The application refuses to change or delete one.

`tests/Feature/PermissionTest.php` sends every action directly to the server as every role. `tests/Feature/ApprovalTest.php` covers the steps, the lock and the disputes.

## Languages

The site is in English and Arabic (right to left). It starts in the browser's language, and the button at the top switches it. The translations are in `lang/ar.json`. A test fails if any text has no Arabic translation.

## Audit log

`/audit` shows every record with each value before and after, its state and the reason for every change. The link on that page downloads the same log as an Excel file. A test fails if any value changes without a recorded reason.
