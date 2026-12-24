# The two reports

Made from the three files in `data/`, each imported once into an empty database, before anybody corrected or approved anything. CSV can be read here on the page, Excel is easier to filter. Times are Makkah time.

| Report | Files |
|---|---|
| Arrivals per day, office and flight | [CSV](arrivals-report.csv), [Excel](arrivals-report.xlsx) |
| Data quality per office | [CSV](data-quality-report.csv), [Excel](data-quality-report.xlsx) |

| Office | Records | Accepted | Fixed by the system | Waiting for a person | Refused | Repeated row |
|---|---|---|---|---|---|---|
| NHO | 199 | 95 | 69 | 17 | 4 | 14 |
| IHS | 181 | 162 | 3 | 11 | 0 | 5 |
| APO | 187 | 145 | 22 | 17 | 0 | 3 |
| Total | 567 | 402 | 94 | 45 | 4 | 22 |

**Why "Confirmed and approved" is 0:** only a person on an approved list counts as arriving, and a list with open problems cannot be approved. The 496 accepted and fixed people are in the column "Waiting for approval". They move to the first column when operations approves their list.

**Why 3 people of NHO wait for a place:** NHO-G2 has 45 places and 48 people are ready to travel. The first 45 in the file are confirmed. Lines 102, 103 and 104 wait until the office takes somebody off or operations adds places.

To make the files again, run `php artisan migrate --seed` and `php artisan manifests:import` with an empty database, log in as operations and use the download buttons of the two reports.
