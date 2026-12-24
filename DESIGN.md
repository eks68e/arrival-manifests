# Design note

One idea runs through everything: **what the office sent, what the system thinks, and what a person decided are stored separately.** Every number can be followed back to a line in a file.

## 1. Data model

| Table | Holds | Why it is separate |
|---|---|---|
| `offices`, `groups` | Capacity, flight and arrival time of each group | From operations, so no office file can change them |
| `manifest_imports` | One uploaded file: hash, stage, which one is current | A corrected file replaces the old one, which stays readable |
| `import_records` | One row of a file: the original (`raw`), the clean values, one state | "What arrived" next to "what we made of it" |
| `record_changes`, `record_issues` | Each changed value with old, new and reason; each open question | Nothing changes silently |
| `pilgrims` | The confirmed people. **Passport number is unique in the database** | The same file twice creates nobody twice |
| `decisions` | Who, role, when, what, why. The application only adds rows | The history of approval |
| `change_requests`, `passport_rulings` | Changes after approval; passports claimed by two offices | Both need somebody outside data entry |

Each record has one state: **accepted, fixed, waiting, refused, repeated** or **removed** (by a person, with a reason).

## 2. Approval flow

```
 upload      submit              send               approve
 ------> [Data entry] ----> [Supervisor] ----> [Operations] ----> [Approved, locked]
              ^                  |  ^               |                     |
              +---- return ------+  +--- return ----+                     |
              +------- reopen: supervisor and operations both agree ------+
```

- **Every return needs a reason** and goes through the supervisor, who answers for the office's list.
- **Open problems stop a list.** The office settles its own before the list moves. A passport claimed by two offices does not stop sending, because one office cannot settle it, but it stops approval.
- **After approval** data entry asks, the supervisor supports it and operations agrees. That changes one person, or reopens the list for a full new approval.
- **Two offices, one passport:** operations decides. Each office sees only its own record and that "another office" has the passport.
- Policies decide *who* may act, `ListWorkflow` decides *when*. Tests send every action to the server as every role.

## 3. Decisions where the brief is silent

| Question | Decision | Reason |
|---|---|---|
| Is 03/04/1990 in March or April? | Read it only if other dates in the same file prove the order. Otherwise ask | A guess gives a wrong date that looks right |
| Letter O in a passport number? | Make it a zero only if another row proves the number. Otherwise ask | The passport is the identity |
| 48 people ready for 45 places? | All 48 wait | Choosing who stays behind is not a job for software |
| Expired passport? | Refused. Valid until the arrival day itself is accepted | Rule 3 says "on the day of arrival" |
| Bad mobile number? | Left empty and recorded. The person is not stopped | The mobile is optional |
| Who counts as arriving? | Accepted or fixed people **on an approved list**. Others have their own columns | Buses and rooms need numbers that no longer move |
| A new file for an approved list? | Not accepted until the list is reopened | Otherwise the lock means nothing |
| Does an administrator see pilgrims? | No, only accounts | The work does not need it |
| What if our own code reads a file wrongly? | Separate code reads each file again. One difference cancels the import | A silent mistake costs more than a stopped upload |

**Questions for the business**

1. Must a passport be valid only on arrival, or for some months after it? This could refuse many more people.
2. When a group is too full, who chooses: the office, or operations by adding places?
3. If two offices claim a pilgrim, what is the proof: a contract, a payment, the pilgrim's own word?
4. Until when may an approved list change, and who decides after that?
5. Should operations also see an early count from lists that are not approved yet?
6. How long may we keep passport data after the season, and in which country?

## 4. 300 offices and 1.5 million pilgrims

That is about 5,000 people per office. **Today's version would not hold.** Each upload and correction compares the current lists of *all* offices again, inside the request. On a laptop, a file of 3,000 people takes about 5 seconds, and that time grows with the whole database. In this order I would:

1. **Compare only what is affected:** the uploading office, and the other offices' rows with the same passports, found by index. Work then grows with the file, not with the season.
2. **Import in a queue.** The upload stores the file and answers at once, workers do the rest, and the page shows progress. One job per office at a time, and safe to run twice, because the file's hash is known.
3. **Move from SQLite to PostgreSQL or MySQL.** SQLite allows one writer at a time. The unique passport stays the last guard when two offices upload in the same second.
4. **Save rows in batches and prepare the report totals** when a list changes, instead of counting 1.5 million rows for each visitor.
5. **Keep files in object storage** and split the data by season.
6. **Help the people too.** Operations cannot read 300 lists one by one: sort them by arrival date and number of problems, and give each reviewer their own offices.

The states, the approval steps and the rule "never guess" stay the same.

## 5. Left out, and what comes next

- **Left out:** Excel uploads and JSON from new offices (CSV works without code), e-mail or SMS notices, two-step login, encryption of passport numbers in the database, more than one season, and automatic tests of how pages look.
- **Known limits:** a wrong value that looks normal, such as a birth year one off, cannot be found from the file alone. History is protected by the application, not yet by the database.
- **Next:** point 1 above, then the queue, then encryption and a deletion date for passport data. With real offices I would first watch which problems they send most, and give them a template that prevents those.
