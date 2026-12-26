# Developer guide

## Where things are

| Part | Place |
| --- | --- |
| Tables | `database/migrations` |
| KDTC departments, funds, timetable, 2027 programmes | `database/seeders/CoreSeeder.php` |
| Sample people (demo only) | `database/seeders/DemoSeeder.php` |
| Routes and who may use them | `routes/web.php` |
| Permission rules | `app/Models/User.php` |
| What each person may see | `app/Services/StateBuilder.php` |
| Screens | `resources/js/pages`, layout in `resources/js/layouts` |
| Swahili server messages | `lang/sw.json`, `lang/sw/validation.php` |
| Swahili screen text | beside the English: `t('English', 'Kiswahili')` |
| Settings | `config/kdtc.php`, `.env` |

## How it works

`GET /api/state` returns everything the signed-in person may see. Every change is its own route, answers with `{ message, state }`, and the Vue app redraws from that state. Login uses Laravel sessions and CSRF tokens, so the JSON routes are in `routes/web.php`.

Hiding a button in Vue is never the protection: the server checks each request.

## Roles

| | Member | Leader | Treasurer | Administrator |
| --- | --- | --- | --- | --- |
| Own profile, contributions, testimonies, prayer | yes | yes | yes | yes |
| Department team, announcements, expense requests | | own department | own department | all |
| Activities and attendance | | own department; all for Program Coordination | | all |
| See all money and reports | | | yes | yes |
| Confirm, record and void contributions; pay expenses | | | yes | only while there is no treasurer |
| Approve expenses | | | only an administrator's request | yes, not their own |
| Members, testimonies, departments, funds, setup | | | | yes |

## Rules the tests protect

- New members wait for approval and see nothing until then.
- A contribution counts only after someone other than the giver confirms it. Receipt numbers have no gaps.
- The same transaction reference cannot be used twice for one payment method.
- Contributions are voided, never deleted.
- Nobody approves their own expense, and a fund cannot go below zero.
- A testimony is public only with the member's consent and an administrator's approval. Editing it sends it back for approval.
- "Prayer team only" requests reach administrators and the Prayer department's leader and assistants.
- Deleting an account removes the person; amounts stay in the accounts without the name.

Run them with `php artisan test`. They use an in-memory SQLite database.

## Suggested next steps

1. **SMS** (for example Africa's Talking): phone verification at sign-up, password reset, reminders. Today an administrator gives a temporary password.
2. **Mobile money**: a payment aggregator with a signed callback that confirms contributions. Today members type the reference and the treasurer checks it.
3. Church partner centres (from March 2027): a `centres` table, with members and activities linked to a centre.
4. Photos on testimonies and announcements.
5. Monthly PDF report for leaders.
