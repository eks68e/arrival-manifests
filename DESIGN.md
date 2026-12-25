# Design note

One idea runs through everything: **what the office sent, what the system thinks, and what a person decided are stored separately.** Every number can be followed back to a line in a file.

## 1. Data model

| Table | Holds |
|---|---|
| `offices`, `groups` | Places, flight and arrival time, safe from office files |
| `manifest_imports` | One uploaded file: hash, stage, is it current. Old files stay readable |
| `import_records` | One row of a file: the original (`raw`), the clean values, one state |
| `record_changes`, `record_issues` | Each changed value with old, new and reason; each open question |
| `pilgrims` | The confirmed people. **The passport number is unique in the database** |
| `decisions` | Who, role, when, what, why. **The database refuses to change or delete a row** |
| `change_requests`, `passport_rulings` | Changes after approval; passports claimed by two offices |

An office has groups and files, a file has records, and a confirmed record becomes one pilgrim. Each record has one state: **accepted, fixed, waiting, refused, repeated** or **removed** (by a person, with a reason).

## 2. Approval flow

```
 upload      submit              send               approve
 ------> [Data entry] ----> [Supervisor] ----> [Operations] ----> [Approved, locked]
              ^                  |  ^               |                     |
              +---- return ------+  +--- return ----+                     |
              +------- reopen: supervisor and operations both agree ------+
```

- **Every return needs a reason** and goes through the supervisor, who answers for the list.
- **Open problems stop a list** before it leaves the office. A passport claimed by two offices stops only the approval, because one office cannot settle it.
- **After approval** data entry asks, the supervisor supports it and operations agrees. That changes one person or reopens the list, **until 24 hours before the flight arrives**. More places in a group are asked for in the same way.
- **Two offices, one passport:** each office sends its proof through its supervisor, and operations decides. Until then the pilgrim waits. An office never sees who the other one is.
- Policies decide *who* may act, `ListWorkflow` decides *when*. Tests send every action to the server as every role.

## 3. Decisions where the brief is silent

| Question | Decision | Reason |
|---|---|---|
| Is 03/04/1990 in March or April? | Read only if other dates in the file prove the order. Otherwise ask | A guess looks right and is wrong |
| Letter O in a passport number? | A zero only if another row proves it. Otherwise ask | The passport is the identity |
| 48 people ready for 45 places? | The first 45 in the file are confirmed, 3 wait. The office can change that | 45 people should not wait for 3 |
| How long must a passport be valid? | **Four months after arrival**, stricter than rule 3. Under six: a warning | Nobody should be stuck here. Same result for the three files |
| Bad mobile number? | Left empty and recorded | It is optional |
| Who counts as arriving? | Only people **on an approved list**. Others have their own columns | Buses and rooms need fixed numbers |
| Until when may a list change? | 24 hours before arrival | We have no departure times |
| New file, approved list? | Refused until the list is reopened | Otherwise the lock means nothing |
| Do administrators see pilgrims? | No, only accounts | The work does not need it |
| What if our code reads a file wrongly? | Separate code reads it again. One difference cancels the import | A silent mistake costs more |

**Questions for the business:** (1) Is four months right for every nationality? (2) If two offices claim a pilgrim, which proof is strongest: contract, payment or the pilgrim's word? (3) What happens in the last 24 hours if somebody falls ill? (4) How long may we keep passport data, and in which country?

## 4. 300 offices and 1.5 million pilgrims

That is about 5,000 people per office. The first two steps are built, because one file of 6,000 was already slow. **Without the others, 300 offices together would not hold**, and 1.5 million pilgrims has not been tried.

1. **Compare only what is affected (built):** the office and those that share a passport with it. A test makes random changes and checks that comparing everybody gives the same answer. A correction in an office of 200, next to a list of 6,000, went from 2 s to 0.1 s.
2. **Import large files in the background (built).** For 6,000 people the answer comes in 0.3 to 3 s instead of 13, and the import ends after 9 to 15 s.
3. **Move from SQLite to PostgreSQL.** SQLite allows one writer at a time, so others can wait some seconds during a large import.
4. **Prepare the report totals** when a list changes (counting all offices together, instead of one by one, is built), keep files in object storage and split the data by season.
5. **Help the people too:** sort 300 lists by arrival date and problems, and give each reviewer their own offices.

## 5. What I chose, what I left out, and what comes next

A wrong number sends a bus to the wrong flight, so most of the work went into data that can be explained and an approval that nobody can skip.

| Left out | Why | When it is needed |
|---|---|---|
| Two-step login, encrypted database | All people here are made up. Stored files are encrypted already | **Before the first real pilgrim** |
| Points 3 to 5 above | Three offices do not need them | Before many offices upload daily |
| Excel files, e-mail, a second season | CSV and notices in the site are enough for one season | When offices ask for it |
| React, modules, packages for roles | Server pages and four fixed roles do the job | When several teams work on it |

**Beyond the brief:** Arabic and English, and new offices without new code. **Known limits:** a wrong value that looks normal, such as a birth year one off, cannot be found from the file alone.

**Next:** encrypted passport data with a deletion date, then PostgreSQL. Then a template for offices that prevents the mistakes they send most.
