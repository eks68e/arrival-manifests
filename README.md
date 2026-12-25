# JedX: arrival manifests

Imports the pilgrim lists that Hajj offices send, cleans them, and shows what arrived, what the system changed and why.

**What is here:** Part 1, the import, Part 2, people, permissions and approval, and Part 3, the two reports.

The data model, the decisions and what changes at a larger size are in [`DESIGN.md`](DESIGN.md).

## Run it

**In the browser, with nothing to install:**

[![Open in GitHub Codespaces](https://github.com/codespaces/badge.svg)](https://codespaces.new/eks68e/arrival-manifests)

Press the button, then **Create codespace**, and wait a few minutes the first time. The site opens in a new tab with the three office files already imported. If it does not, open the **Ports** tab and the address next to 8000. It uses the free Codespaces hours of your own GitHub account; stop it at https://github.com/codespaces when you finish.

**On your computer, with one command.** Needs PHP 8.4 or newer with the `intl`, `iconv` and `pdo_sqlite` extensions, and Composer.

```
git clone https://github.com/eks68e/arrival-manifests.git
cd arrival-manifests
composer start
```

This also imports the three files. Open the address it prints and log in. To upload the files yourself, empty the site first: `php artisan migrate:fresh --seed`.

**Or step by step**, which starts empty:

```
composer install
cp .env.example .env
php artisan key:generate
php -r "touch('database/database.sqlite');"
php artisan migrate --seed
php artisan serve
```

Open the address it prints and log in. Upload the files from `data/` as the data entry person of each office, or import all three at once: `php artisan manifests:import`.

## Logins

`php artisan migrate --seed` creates these demo accounts. They all use the password `123456789a`. They are never created when `APP_ENV=production`.

| Role | Username |
|---|---|
| Office data entry | `de-eyad-1`, `de-elyas-2`, `de-omar-3` |
| Office supervisor | `sp-eyad-1`, `sp-elyas-2`, `sp-omar-3` |
| Operations reviewer | `op-demo` |
| Administrator | `ad-demo` |

A username is the role, the name and the number of the center: 1 Nusantara, 2 Indus, 3 Anatolia. The administrator types the name and the site builds the username. People can change only their own password (at least 10 characters, with letters and numbers).

Somebody who forgot the password sends their name, job title and center number from the login page. The site never says whether such an account exists. An administrator sees the request, checks who it is outside the site, and sets a new password, which logs out every open session of that account.

## Reports

Ready copies made from the three files are in [`reports/`](reports/README.md).

Data entry, supervisors and operations open both from the menu. An office gets only its own numbers, administrators get none. Each page downloads as CSV or Excel.

- **Arrivals**, by Makkah day, office and flight. Only a person who is accepted or fixed **on an approved list** counts as arriving. The other columns are people on a list that is not approved, people waiting for a decision, and refused people. Repeated and removed rows are left out, and the page says how many. Operations gets a card for each office that opens its flights, and all offices together day by day. The page can be narrowed by office, days, airport, flight and state (`app/Reports/ArrivalsFilter.php`). Its indicators (nearest flight, places taken, busiest day, full flights) and the downloads follow the filters. The numbers come from `app/Reports/ArrivalsReport.php`.
- **Data quality**, for the current file of each office: its state on arrival and now, every kind of change with an example and its row numbers, and why each person waits or was refused. The people can be narrowed by office, flight, state, problem and search, and each choice says how many people it shows (`app/Reports/QualityPeople.php`). Its indicators follow the chosen office. Its downloads always hold everything. The numbers come from `app/Reports/QualityReport.php`.

Pages about all offices count them together, so the number of queries stays the same with 3 offices or 300. The data quality download reads the rows in portions of about 5,000. `tests/Feature/ManyOfficesTest.php` fails if a page starts to ask once per office.

## A new office, without new code

1. Operations adds the office (Offices).
2. Operations adds its groups, one by one or from a file with the columns of `groups.csv` (Groups). Without groups an office cannot upload.
3. An administrator adds its data entry person and its supervisor (Users).
4. Data entry uploads the raw file. The site finds the separator, the line with the titles and what each column holds, by its title and by its values, and shows this with examples. **Nothing is imported until the person confirms the columns**, because one wrong column would spoil every pilgrim. The next file with the same titles is read without asking.

After that the file passes the same rules as the others. The code is in `app/Importing/LayoutGuesser.php` and `app/Importing/Parsers/LayoutParser.php`. The first three offices keep their own parsers.

Try it with the made-up office in `samples/`: `office-d-groups.csv` (code `MHO`), `office-d-manifest.csv` with 200 people, and `office-d-expected.csv`, the right answer for every line. `tests/Feature/NewOfficeTest.php` compares all 200.

Not covered: Excel files (save as CSV), JSON from a new office, and names split over two columns.

## Permissions and approval

Forward: data entry -> office supervisor -> operations -> approved and locked.
Back: operations -> office supervisor -> data entry. The supervisor chooses who gets the list, and both see the reason.

- **Who** may do something is in `app/Policies`. **When** it is possible is in `app/Approval/ListWorkflow.php`.
- An office that asks for another office's list or record gets "not found", so it does not learn that it exists. Administrators manage accounts and do not see pilgrims.
- A list with open problems cannot move on. The office corrects each person or takes them off with a reason. A passport listed by two offices does not stop the office from sending its list, but it stops approval.
- A person the system refused cannot be corrected or taken off directly. Data entry sends a request with the right values, the supervisor agrees (the change is made at once) or declines, and the answer goes back to data entry. A list cannot be sent to operations while such a request is unanswered, and a new file closes the requests about the old one.
- Records can be edited only while the list is with the office. After approval data entry asks, the supervisor passes the request on or declines it, and operations agrees or declines. One record can be changed, or the whole list reopened, which then needs the full approval again.
- When more people are ready than a group has places, the first ones in the office's file are confirmed and the others wait (`ListReconciler::fillGroupsInFileOrder`). If somebody who waits should go first, the office asks the Hajj affairs office of their country and takes another person off. The next in the file then gets the place. The list cannot move on while somebody still waits.
- More places in a group take the same three people at any stage of the list, because groups belong to operations: data entry asks on the page of the flight, the supervisor passes it on or declines, and operations agrees or declines. The page of the flight shows these three steps. The people who waited only for a place are then confirmed at once. A request can only add places, because taking them away could leave confirmed people without one.
- One more person needs no new file. Data entry opens the flight and adds the person (`app/Approval/PersonAdder.php`). While the list is with the office this happens at once and the supervisor gets a notice; on an approved list it is a request that the supervisor passes on and operations answers. The values pass the rules of a file, but a bad one is sent back at once. A full flight takes nobody, because the new person would only wait for a place and stop the whole list. A new file replaces people added by hand, so the site asks first.
- **A pilgrim on the lists of two offices** (`app/Approval/DisputeWatch.php`, `PilgrimClaims.php`, `DisputeDesk.php`): both offices and operations get a notice. Data entry of each office checks the details and sends a request with the reason and, if there is one, a document. The supervisor passes it on, and operations compares both sides and decides. The pilgrim waits until then, and operations can only choose an office whose request has arrived. Each office sees its own record and that "another office" listed the passport, without its name, data or request.
- **An approved list can be changed until 24 hours before the flight arrives**, in Makkah time. After that nobody can ask, pass on or agree, and operations cannot take a person off it. Later flights of the same list stay open. We know when a flight arrives, not when it leaves.
- Another office's new file can never change an approved list. The newcomer waits.
- Every decision is in the `decisions` table: who, their role, when, what and why. The application and the database both refuse to change or delete one.

### A wrong file

Data entry can delete the current file while the list is with the office, from "Lists and upload" or from the list itself. A reason is required. If the file replaced an earlier one, the earlier list can come back with the work done on it. The people of a deleted file count nowhere, but the file, who deleted it and why stay in the history (`app/Importing/FileRemover.php`, tested in `tests/Feature/DeleteFileTest.php`).

### Large files

A file over 200 KB (about 1,500 people) is imported in the background: the person sees a waiting page, can go on working and gets a notice at the end. Nothing extra has to be started. Each large file starts its own worker (`app/Importing/UploadQueue.php`), and if none comes within 20 seconds the waiting page offers a button that does the work at once. On a server with permanent `php artisan queue:work` processes, set `QUEUE_START_WORKER=false`. The size is `IMPORT_AT_ONCE_BYTES`.

After pulling this version over an older one, run `php artisan migrate`.

## Notices, messages and dashboards

- Each step tells the people it concerns, with the reason. New notices are shown at login, on the bell and as a small pop-up (open pages ask every 20 seconds).
- Everyone can write to everyone, except across two offices, because offices must not learn about each other.
- Flights: each flight is a card that opens its details. Each center sees its own flights and the people on them. Operations sees every center, one after the other. Administrators see none.
- Visitors see a start page without any pilgrim data (`resources/views/welcome.blade.php`).
- The page of one pilgrim marks the value that is wrong, shows what the file said under each field, checks dates while typing and lists the changes before saving. The server checks everything again. "Previous" and "Next" go through the people who wait.
- Each role has its own first page. The performance numbers on it (ready to travel, places taken, right the first time, time from upload to approval) come from `app/Reports/Indicators.php`. The first three leave out repeated rows and people taken off the list, and only operations sees the offices side by side. The arrivals on it can be narrowed by state, day and office, and every number is added up from the table below it (`resources/views/parts/arrivals-panel.blade.php`). The numbers come from `app/Reports/OfficeSummary.php`.

`tests/Feature/PermissionTest.php` sends every action directly to the server as every role. `tests/Feature/ApprovalTest.php` covers the steps, the lock and the disputes. `tests/Feature/CommunicationTest.php` covers notices, messages, passwords and the dashboards. `tests/Feature/WorkPagesTest.php` covers the start page, the filters and the performance numbers.

## Languages

The site is in English and Arabic (right to left). It starts in the browser's language, and the button at the top switches it. The translations are in `lang/ar.json`. A test fails if any text has no Arabic translation.

## Audit log

`/audit` opens with the records that were corrected or wait for a person, and only those values, before and after, with the reason. The filters show the other records and the format changes. Every value of every record is on the record's own page and in the Excel file that the page downloads. A test fails if any value changes without a recorded reason.

## Checks

```sh
php artisan test                                # the tests
vendor/bin/phpstan analyse --memory-limit=1G    # types (Larastan, level 6)
vendor/bin/pint --test                          # code style
composer audit                                  # packages with known security holes
```

`.github/workflows/checks.yml` runs all four on GitHub for every push.

Behind the normal checks there is a second line of defence, tested in `tests/Feature/SafeguardTest.php`:

- **Sensitive fields are not mass assignable:** a person's role and office, the stage of a list and the state of a record are each set in one place only.
- **The database refuses unknown values** for roles, stages, states, sex and more, and a group without places. SQLite cannot add a `CHECK` to an existing table, so triggers do it there.
- **Two people at the same moment** cannot give an office two current lists, two large files on their way, or two people at one place of a list. The database has a rule for each.
- **The history takes new rows only.** Triggers refuse to change or delete a row of `decisions` and `status_changes`.
- **One person can upload 10 files a minute.** After 30 wrong logins an address has to wait, whichever accounts it tried.
- **Uploaded files and documents are encrypted** with `APP_KEY` (`app/Support/PrivateFiles.php`), so keep that key with every backup. The values in the database are not encrypted, because names and passports are searched there.
- **The browser runs only our own scripts** (`app/Http/Middleware/ProtectPages.php`), and a new password logs out every other session.
- **Logins, imports and approvals are logged** with a number for the request, the person and the office, and never with a name or a passport.
- **Repeated queries and misspelt fields stop the page while developing.** A field that may not be set raises an error in production too, instead of being dropped silently.

## Regression tests

| When | Command | What it runs |
|---|---|---|
| Unit: one function changed | `composer regression:unit` | reading and cleaning rules on their own, without a database (about 1 second) |
| Partial: one part changed | `composer regression:import`, `:approval`, `:access` or `:reports` | everything that touches that part |
| Complete: before a commit | `composer regression:complete` | all tests |


`tests/Feature/RegressionTest.php` compares every value of the 567 records in the three files with `tests/fixtures/expected-records.json`. If a change to the code moves one value, it fails and names the row, the old value and the new one. When the new result is meant, write it down again and read the difference in git:

```sh
UPDATE_EXPECTED=1 php artisan test --filter=RegressionTest
```

## The passport rule

A passport must be valid for at least four months after the day of arrival (`Group::PASSPORT_MONTHS`). An arrival on 24 April 2027 needs 24 August 2027 or later. Otherwise the person is refused, and data entry can ask the supervisor to enter a new passport.

From four months to less than six (`Group::PASSPORT_WARNING_MONTHS`) the person is accepted with a warning, on the pages of the person, the list, the flight and the data quality report. The warning is worked out from the date and is not an open problem, so it never stops a list.

The four months are stricter than the brief, which asks for the day of arrival. In the three files they change no result: the four refused passports had already expired before arrival.

To change the rule, change the number in `Group` and in `app/Checking/SecondCheck.php`, which checks it with its own code. After that, `php artisan manifests:apply-passport-rule` checks the lists that are already in the database. It leaves approved lists alone and names them.

## Second check of every file

After an import and before it is final, `app/Checking/SecondCheck.php` reads the file again with separate code and compares it with what was saved. **One difference stops the import and nothing is saved.** It asks:

- Is every line of the file either a person or listed as "not a person", once?
- Does every saved value say the same as its cell?
- Is every change noted, and does every missing value have a reason?
- Does everyone who is confirmed keep the rules: all values there, passport valid for four months after arrival, no group overfull, the places given to the first in the file, nobody counted twice?

It uses no code of `app/Importing`, because the same mistake twice would look like an agreement. A nationality it cannot recognise is counted as "cannot be told" and shown, not passed as right. It cannot find a wrong value that the office itself wrote and that looks normal, such as a birth date that is one year off.

`php artisan manifests:check` does the same for the current lists at any time and changes nothing. `tests/Feature/SecondCheckTest.php` plants 24 kinds of mistakes, and each one must be found.

## Accuracy test

`tests/Feature/AccuracyTest.php` makes files with a random layout (order and language of the columns, separator, date format, encoding) and plants 20 kinds of mistakes. `tests/Support/RandomFile.php` knows the right answer for each line and uses no code of the application. The same test holds strange values, such as the name "???" or an expiry in 2099.

Import time, second check included: 6,000 people 7.3 s (12.7 s before rows were saved in batches). A correction takes 0.1 s in an office of 200 people and 1.5 s in one of 6,000, because an office is always compared as a whole. One Excel file of the audit log holds 6,000 people at most.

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

Open each page once before measuring on Windows. The first visit prepares a page and saves it, and when 20 people do that in the same second, Windows refuses some of them (`rename(): Access is denied`). In two runs 26 and 37 of about 2,000 requests failed in the first two seconds and none after that. `view:cache` does not help on Windows, because Laravel saves the page under a path with `\` and looks for it under one with `/`.

The cause was "database is locked": every page saves its session, and SQLite blocked readers during a write. `config/database.php` now uses WAL, waits up to 20 seconds for a lock and starts transactions as writers. `php artisan serve` handles one request at a time, so do not measure with it.

With WAL, the newest data can be in `database.sqlite-wal`. Copy it together with `database.sqlite`, or stop the site first.
