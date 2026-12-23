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

| Role | Username |
|---|---|
| Office data entry | `de-eyad-1`, `de-elyas-2`, `de-omar-3` |
| Office supervisor | `sp-eyad-1`, `sp-elyas-2`, `sp-omar-3` |
| Operations reviewer | `op-demo` |
| Administrator | `ad-demo` |

A username is the role, the name and the number of the center: 1 Nusantara, 2 Indus, 3 Anatolia. The administrator types the name and the site builds the username. People can change only their own password (at least 10 characters, with letters and numbers).

## Permissions and approval

Forward: data entry -> office supervisor -> operations -> approved and locked.
Back: operations -> office supervisor -> data entry. The supervisor chooses who gets the list, and both see the reason.

- **Who** may do something is in `app/Policies`. **When** it is possible is in `app/Approval/ListWorkflow.php`.
- An office that asks for another office's list or record gets "not found", so it does not learn that it exists. Administrators manage accounts and do not see pilgrims.
- A list with open problems cannot move on. The office corrects each person or takes them off with a reason. A passport listed by two offices does not stop the office from sending its list, but it stops approval.
- Records can be edited only while the list is with the office. After approval data entry asks, the supervisor passes the request on or declines it, and operations agrees or declines. One record can be changed, or the whole list reopened, which then needs the full approval again.
- A passport listed by two offices is settled by operations, the only role that sees both sides. Each office sees its own record and that "another office" listed the passport, without its name or data.
- Another office's new file can never change an approved list. The newcomer waits.
- Every decision is in the `decisions` table: who, their role, when, what and why. The application refuses to change or delete one.

## Notices, messages and dashboards

- Each step tells the people it concerns, with the reason. New notices are shown at login, on the bell and as a small pop-up (open pages ask every 20 seconds).
- Everyone can write to everyone, except across two offices, because offices must not learn about each other.
- Flights: each center sees its own flights and the people on them. Operations sees every center, one after the other. Administrators see none.
- Each role has its own dashboard. The numbers come from `app/Reports/OfficeSummary.php`.

`tests/Feature/PermissionTest.php` sends every action directly to the server as every role. `tests/Feature/ApprovalTest.php` covers the steps, the lock and the disputes. `tests/Feature/CommunicationTest.php` covers notices, messages, passwords and the dashboards.

## Languages

The site is in English and Arabic (right to left). It starts in the browser's language, and the button at the top switches it. The translations are in `lang/ar.json`. A test fails if any text has no Arabic translation.

## Audit log

`/audit` shows every record with each value before and after, its state and the reason for every change. The link on that page downloads the same log as an Excel file. A test fails if any value changes without a recorded reason.

## Performance test

`tests/Performance/load.js` is a [k6](https://k6.io) test: people of all roles open pages at the same time while an office uploads files. Run it only against a copy of the database.

```sh
k6 run -e BASE_URL=http://localhost:8060 -e PASSWORD=<demo password> tests/Performance/load.js
```

Measured on one 8-core Windows laptop, Apache with PHP 8.6, the three real files, `config:cache` and `route:cache` on:

| 95% of requests finish within | Default SQLite settings | Now |
|---|---|---|
| 20 people at once | 1.55 s, 2.1% errors | 0.27 s, no errors |
| 60 people at once | 14.48 s, 1.0% errors | 0.88 s, no errors |

The cause was "database is locked": every page saves its session, and SQLite blocked readers during a write. `config/database.php` now uses WAL, waits up to 5 seconds for a lock and starts transactions as writers. `php artisan serve` handles one request at a time, so do not measure with it.

With WAL, the newest data can be in `database.sqlite-wal`. Copy it together with `database.sqlite`, or stop the site first.
