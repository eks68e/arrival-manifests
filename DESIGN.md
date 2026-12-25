# Design note

One idea runs through everything: **what the office sent, what the system thinks, and what a person decided are stored separately.** Every number can be followed back to a line in a file.

## 1. Data model

| Table | Holds | Why it is separate |
|---|---|---|
| `offices`, `groups` | Places, flight and arrival time | Safe from office files |
| `manifest_imports` | One uploaded file: hash, stage, is it current | Old files stay readable |
| `import_records` | One row of a file: the original (`raw`), the clean values, one state | Before and after together |
| `record_changes`, `record_issues` | Each changed value with old, new and reason; each open question | Nothing changes silently |
| `pilgrims` | The confirmed people. **Passport number is unique in the database** | Nobody is created twice |
| `decisions` | Who, role, when, what, why. The application only adds rows | The history of approval |
| `change_requests`, `passport_rulings` | Changes after approval; passports claimed by two offices | Both need somebody outside data entry |

**How they connect:** an office has groups and uploaded files. A file has records. A record belongs to one group and has its changes and issues. A confirmed record becomes one pilgrim.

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
- **After approval** data entry asks, the supervisor supports it and operations agrees. That changes one person, or reopens the list for a full new approval. It is possible **until 24 hours before the flight arrives**.
- **Too few places:** data entry asks for more, the supervisor passes it on, operations agrees. The waiting people are then confirmed.
- **Two offices, one passport:** both offices and operations get a notice. Each office sends a request with its proof through its supervisor, and operations decides. Until a request arrives, the pilgrim waits. An office never sees who the other one is.
- Policies decide *who* may act, `ListWorkflow` decides *when*. Tests send every action to the server as every role.

## 3. Decisions where the brief is silent

| Question | Decision | Reason |
|---|---|---|
| Is 03/04/1990 in March or April? | Read it only if other dates in the same file prove the order. Otherwise ask | A guess gives a wrong date that looks right |
| Letter O in a passport number? | Make it a zero only if another row proves the number. Otherwise ask | The passport is the identity |
| 48 people ready for 45 places? | The first 45 in the office's file are confirmed, 3 wait. The office can give a place to somebody else | We have no other rule for who goes first, and 45 people should not wait for 3 |
| How long must a passport be valid? | **Four months after arrival**, stricter than rule 3. Under six months: accepted with a warning | Nobody should be stuck here. The three files give the same result |
| Bad mobile number? | Left empty and recorded. The person is not stopped | The mobile is optional |
| Who counts as arriving? | Only people **on an approved list**. Others have their own columns | Buses and rooms need numbers that no longer move |
| Until when may a list change? | 24 hours before arrival. We do not have departure times | Airport, buses and rooms need a list that stands still |
| New file, approved list? | Not accepted until the list is reopened | Otherwise the lock means nothing |
| Do administrators see pilgrims? | No, only accounts | The work does not need it |
| What if our own code reads a file wrongly? | Separate code reads each file again. One difference cancels the import | A silent mistake costs more than a stopped upload |

**Questions for the business**

1. We refuse a passport that ends within four months after arrival, and warn under six. Is that right for every nationality?
2. If two offices claim a pilgrim, which proof is strongest: a contract, a payment, the pilgrim's own word?
3. Can you send us departure times, so that the 24 hours count from the start of the flight?
4. What happens in the last 24 hours if somebody is ill or misses the flight?
5. The report shows people on lists that are not approved in their own column. May operations already plan with them?
6. How long may we keep passport data after the season, and in which country?
7. If a group is too full, does the Hajj affairs office of that country choose who travels? Today the file order does.

## 4. 300 offices and 1.5 million pilgrims

That is about 5,000 people per office. Two steps are built, because one file of 6,000 people was already slow:

1. **Compare only what is affected (built).** Only the office itself and those that share a passport with it. A test makes random changes and checks that comparing everybody gives the same answer.
2. **Import large files in the background (built).** One file at a time for each office. Small files still finish at once.

| On one laptop | Before | Now |
|---|---|---|
| Answer after uploading 6,000 people | 12.7 s | 0.3 s, finished after 9 s |
| One correction in an office of 200, next to a list of 6,000 | about 2 s | 0.1 s |

**300 offices together would still not hold.** Others can wait some seconds during a large import, and 1.5 million has not been tried. Next, in this order:

3. **Move from SQLite to PostgreSQL.** SQLite allows one writer at a time.
4. **Prepare the report totals** when a list changes.
5. **Keep files in object storage** and split the data by season.
6. **Help the people too.** Sort 300 lists by arrival date and problems, and give each reviewer their own offices.

The states, the approval steps and the rule "never guess" stay the same.

## 5. What I chose, what I left out, and what comes next

**What matters most.** A wrong number sends a bus to the wrong flight, so most of the work went into two things: data that comes out right and can be explained, and an approval that nobody can skip or look into from another office. The reports are plain tables, because the brief asks for right numbers, not styling.

| Left out | Why | When it is needed |
|---|---|---|
| Points 3 to 6 of section 4 | Three offices do not need them | Before many offices upload daily |
| Encryption, two-step login | All people in these files are made up | **Before the first real pilgrim** |
| Excel files, JSON from new offices | Excel can save as CSV | When offices ask for it |
| E-mail and SMS | The site shows a notice for each step | When people open the site rarely |
| More than one season | The brief describes one | Before the second season |
| React and Inertia | Server pages do the job, no build step | When pages must feel like an app |
| PostgreSQL | SQLite needs no server to install | Before many offices write at once |
| Splitting the code into modules | Folders already follow the work | When several teams work on it |
| Packages for roles and login | Four fixed roles, tested on every action | When roles are made in the site |

**Beyond the brief:** Arabic and English for office staff, and new offices without new code.

**Known limits.** A wrong value that looks normal, such as a birth year one off, cannot be found from the file alone; only somebody with the passport sees it. The history of decisions is protected by the application, not yet by the database.

**Next, in this order:** encryption and a deletion date for passport data, then PostgreSQL and the rest of section 4. With real offices I would first watch which mistakes they send most, and give them a template that prevents those.
