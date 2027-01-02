# Developer guide

## Where things are

| Part | Place |
| --- | --- |
| Tables | `database/migrations` |
| KDTC departments, funds, timetable, 2027 programmes | `database/seeders/CoreSeeder.php` |
| Sample people (demo only) | `database/seeders/DemoSeeder.php` |
| Routes and who may use them | `routes/web.php` |
| Permission rules | `app/Models/User.php`, list in `config/permissions.php` |
| What each person may see | `app/Services/StateBuilder.php` |
| Analytics totals | `app/Services/ReportBuilder.php` |
| Monthly, quarterly, half-year and yearly financial report | `app/Services/FinancialStatement.php` |
| KDTC quarterly, half-year and annual report | `app/Services/OrganisationReport.php`, `resources/js/pages/OrganisationReport.vue` |
| Library files, signed addresses | `app/Services/FileStorage.php`, limits in `config/kdtc.php` |
| Spiritual growth statements | `config/growth.php` (keep the keys when changing words) |
| Calling discovery: statements, tags, results | `config/calling.php` (keep the keys), `app/Services/CallingScore.php` |
| Growth advice to members, helpers and KDTC | `config/growth_advice.php` |
| Growth analysis for administrators | `app/Services/GrowthAnalysis.php` |
| Growth steps and group averages | `app/Services/Growth.php` |
| Screens | `resources/js/pages`, layout in `resources/js/layouts` |
| Swahili server messages | `lang/sw.json`, `lang/sw/validation.php` |
| Swahili screen text | beside the English: `t('English', 'Kiswahili')` |
| Settings | `config/kdtc.php`, `.env` |

## How it works

`GET /api/state` returns everything the signed-in person may see. Every change is its own route, answers with `{ message, state }`, and the Vue app redraws from that state. Login uses Laravel sessions and CSRF tokens, so the JSON routes are in `routes/web.php`.

Hiding a button in Vue is never the protection: the server checks each request.

## Leadership categories and permissions

An administrator creates categories, ticks their permissions and appoints people at *Leadership and permissions* (`leaderships` table, `LeadershipController`). The permissions are listed in `config/permissions.php`; check one with `$user->may('key')`, and find who has it with `User::allowed('key')`.

Three categories are built in and follow `users.role`: administrator (everything, cannot be edited), treasurer and department leader (editable). KDTC's own categories are stored in `users.leadership_id`, with role `leader`.

- Only administrators appoint leaders, change permissions and setup, see one person's growth self-check, and complete the KDTC report.
- The `members` permission covers ordinary members only. It never reaches a leader's account, because resetting an administrator's password would be a way to take over.
- Whoever has `finance_handle` confirms contributions and pays. Administrators do it only while nobody has it.
- Nobody approves their own expense, except an administrator while nobody else can.
- Leaders and assistants of the Welfare, Building Management, Prayer and Program Coordination departments also manage that department's work (`User::guides`).

## Rules the tests protect

- New members wait for approval and see nothing until then.
- A contribution counts only after someone other than the giver confirms it. Receipt numbers have no gaps.
- The same transaction reference cannot be used twice for one payment method.
- Contributions are voided, never deleted.
- A payment for a pledge is an ordinary contribution with `pledge_id`, recorded by whoever pledged and confirmed by the treasurer. A pledge counts its own confirmed payments, and confirmed contributions to its fund since its date that name no pledge.
- Every expense is posted to an open project, which decides the fund. The treasurer may pay from another fund. A fund cannot go below zero.
- An administrator approves their own expense only while there is no other administrator or treasurer, and the audit list says so.
- A photo appears with a testimony only if the member chose it, their name is shown and an administrator approved that exact photo. A changed photo waits for approval.
- Reports hold totals only, never who gave what.
- Financial reports are on a cash basis and follow the calendar year. Closing balance = opening + confirmed contributions - paid expenses, for each fund.
- The KDTC report joins every part. Leaders write the words; completing it stores its figures, so later corrections do not change what was presented.
- Growth self-check answers belong to the member. The member decides whether administrators see them (`for_leaders`, asked every time, changeable later) and whether the class teacher does (`shared`). Everyone else gets averages of five people or more, which leave out private checks when there are fewer than five of them. Contributions are never part of growth.
- An administrator may set a one-time gift (System setup) that opens a member's full calling result. It is an ordinary contribution with `purpose = calling`, confirmed by the treasurer. Until then the server sends only the first area. Results finished while no gift was set stay open, and an administrator can open one without a gift. Rules: `app/Services/CallingGift.php`. Example people: `app/Services/CallingSample.php`.
- Calling results are seen by the member and administrators; a department leader sees their own department without the experience tags. Single answers are never sent out. Each attempt is kept; leaders see the latest.
- A testimony is public only with the member's consent and an administrator's approval. Editing it sends it back for approval.
- "Prayer team only" requests reach administrators and the Prayer department's leader and assistants.
- Deleting an account removes the person; amounts stay in the accounts without the name.

- The calendar is filled from the weekly sessions twelve months ahead, topped up once a day. A removed session stays removed; other events can be moved, last several days, or have only a month.
- Certificates: `User::setWeeks` gives a graduate one (`Certificates::sync`), numbered `KDTC/year/PDJ/001`. `CertificatePdf` draws it over `resources/certificate/template.signed`, the design with the signatures, which is encrypted (AES-256-GCM) because the code is public; the key is the `CERTIFICATE_KEY` setting. Without it the design has empty signature lines. Administrators send it by email (see Email sender below) or WhatsApp (a `wa.me` link with the member's own address `/cheti/{token}`).
- `HomeGroups::run` makes the group of a region at `group_from` members and fills it (User::booted, daily); `users.group_by_region` = false after leaving. Guardians: `HomeGroupController::guard`, administrators only.
- Phones ring for notices too: `Notice::send` wakes `WebPush`, `public/sw.js` asks `/api/chat/waiting` and shows only the kind (`notices.event`). First steps: `FirstSteps.vue`.
- Home page: `NextEvent`, `FirstSteps`, `ToDo` (reads the numbers of `menu.js`; words per page in `ToDo.vue`), tiles, classes. Call and WhatsApp: `Reach.vue`.
- `absences`: a member will miss an event or a class lesson (`AbsenceController`); read by whoever takes attendance and the teacher of the lesson, shown on the attendance list.
- `pre_tests`: one test before a class (`ClassTest::pre*`, `study_classes.pre_open`). `Improvement` compares it with `test_results.first`, never with the best mark.
- Home groups may have a region and district, no fixed `weekday` (then `home_group_plans`: propose, come, choose) and a chat kept in step by `Chat::home`.
- Reading the Bible (`BibleRead.vue`, `Support/BibleText`, `config/bible.php` versions, `public/bible/{version}/{book}.json`). A block is `[kind, [verse|0, text], …]`; `h` and `d` are headings. Only openly licensed or public-domain texts; keep `LICENSES.txt` and the notice on the page. A new version needs its files, a line in the config and the owner's permission.
- One-to-one discipleship (`MentorController`, `mentorships`, `mentor_meetings`): one running mentor per person, no circles. Prayer points go only to the two of them, never to the office.
- Home groups (`HomeGroupController`): one group per person. The house and the names go only to its people; whoever has the permission `groups` manages all.
- Test of a class (`ClassTest`, `TestController`, `config/tests.php`): a bank of questions per lesson, own ones in `study_classes.test`. Each try draws `test_each` questions of every lesson into `test_results.sheet`, first those not asked the time before. Unlimited tries until `test_pass` percent. The browser never gets the right answers before the person has passed. To graduate a student needs both the lessons (`graduate_weeks`) and the test; only weeks entered by hand for someone who was never in a class need no test.
- Serving roster (`DutyController`, `duties`): the kinds of duties are the list `duties` in `config/choices.php`. `Reminders` runs once a day from `Daily`.
- Shared links: `/darasa/{id}`, `/maktaba`, `/maktaba/{series}`, `/maktaba/somo/{item}`. `ShareController` gives WhatsApp and Facebook the name and picture; `router.js` sends the person to the public page, where `PublicClasses.vue` opens the class or marks the teaching. Buttons: `ShareLink.vue`. Closed classes and class-only items are never named.
- The public page lists running classes, their weeks and the library (`PublicClassController`): names and pictures only. File and YouTube addresses are never sent to visitors. The notes of an open lesson are public at `/somo/{id}` (`Lesson.vue`), unless `class_weeks.notes_private`. Someone who registers from a class joins it when approved (`users.wants_class_id`).
- A class week is not open yet, open (`activated_at`) or ended (`ended_at`: closed on its day or later). A class with `is_open` false is shown to visitors as ended.
- Terms and privacy policy: `resources/legal/*.txt` is the text that comes with the system; the administrator's own text is in `settings` (`legal`). `## ` begins a heading and `- ` a list item (`LegalText.vue`). Public contacts are in `settings` (`contact`), see `SiteController`. When a feature changes what is collected, who sees it or which service is used, change the privacy policy too.
- Partner churches apply at `/partner` without an account (`PartnerController`). Approving an application creates the centre.
- Bible reading (`BibleReading`, `config/bible.php`): chapters are numbered 1 to 1189. A calendar shares out what was unread on the day it began, Old and New Testament together. `bible_reads` holds what the member says they read. Setting the calendar again moves `started_on`; `first_on` keeps the first day. Reports need the permission `bible`.
- Words the administrator may change: `config/front.php` (public page), `config/about.php` (registration questions, read through `App\Support\About`), `resources/legal` (policies, salvation, prayer). Their own words are in `settings`; the files are the starting point. Always read questions with `About::questions()`, never the config.
- Required fields: `app.css` draws the red star from the field's own `required`; put the label directly before the field.
- Public page menu: `SiteNav.vue` has five tabs (GROUPS); each opens its section ids, and one that is not on the page is hidden.
- About page `/about`: `config/info.php` or the `info` setting (`InfoController`, `InfoSettings.vue`); founder photo in the `founder_photo` setting.
- Leaders on the public page: `leaders` table, `LeaderController`, `LeaderSettings.vue`, `PublicLeaders.vue`. Appointing someone makes their row (`Leader::of`), and they fill it in on the profile page (`MyPublicProfile.vue`). Public = `agreed` (the leader) and `shown` (the administrator) and still a leader.
- Partner churches on the public page: columns of `centres`, `PartnerPageController`, `PublicPartners.vue`, `PartnerProfiles.vue`. Shown only when `on_public_page` is true.
- Pictures: `crop()` in `picture.js` opens `CropBox.vue`, where the person drags and enlarges; logos use `fit()` and are never cut.
- Online meetings: `App\Services\Meetings` decides when a link leaves the server (at its time, or to whoever leads it). `MeetingLink.vue` counts down and asks again at the time; `MeetingBar.vue` is on every member page.
- Requests at `/partner`: `purpose` partner (approval makes a centre) or training (one topic, no centre); `/partner?topic=2` opens on a topic of the About page.
- Classes follow the clock: `ClassClock::tick()` runs in the first request of each minute, opens weeks at their day and time, and ends a class the day after its last week. `phase()` (PHP and `store.js`) says soon, live or held.
- Programmes on the public page: `ProgrammeController`, `PublicProgrammes.vue`; pictures in `programme_pictures`. Signing up is `activities/{id}/going`; a visitor's choice waits in `users.wants_activity_id` until approval. Words are edited in `ProgrammeEditor.vue` (public page and Website and policies), `PUT programmes/{kind}/{id}`, with `## ` and `- ` marks. `activities.study_class_id` links a special programme to its class; Read more then scrolls to `#class-{id}`.
- Places: `public/places/<region>.json` holds district, ward and street (see its README.txt). `PlaceFields.vue` lets someone write a name that is missing, so the server checks only that the fields are filled.
- Registration has three steps: account, about you, and salvation (the meaning first, then the question). The salvation answer has its own rules in `AuthController` and only the member gives it.
- Member details: the questions are in `config/about.php`, the answers in `member_details` (one column each). The screens (`AboutFields.vue`, `AboutList.vue`), the checks (`MemberDetail::rules`), the figures and the Excel file read that list. Only the member, administrators and those who may manage members see them.
- Library look: `LibraryShelf.vue` serves both the public page and the app (chosen series, other series, single teachings); names and signs in `resources/js/media.js`; actions in `MoreMenu.vue`.
- Library series (`media_series`): a teaching in parts. An item has `series_id` and `part`, or neither when it stands alone; one part may have several items (video, audio, notes). Class materials are never in a series. The choice is made while uploading (`SeriesFields.vue`, `SeriesController::place`).
- Public numbers (`NumberController`, `config/numbers.php`): counted from the records each time. A device adds one visit, once a year, with a cookie. The administrator can hide numbers, set the smallest one shown, and add true figures from before the system.
- Landing movement: `resources/js/motion.js` lists which groups move, `resources/css/motion.css` how; off for people who asked for less motion. The tent scene is `TentScene.vue`.
- The menu: `resources/js/menu.js` holds every page once, in its group (leadership groups have `lead`); `SideMenu.vue` draws it; signs in `menuIcons.js`. A new page must be added to a group and given a sign.
- Landing layout: `resources/js/fit.js` `columns()` picks the cards per row on a computer so the last row is full; on a phone long lists swipe. `AppModal wide` uses the width of a computer.
- Notices: `Notice::send(ids, en, sw, page, event)` puts a message in the app. `event` is a key of `config/notices.php`, which lists the groups that may also get it by email. The administrator's choices are in `settings` (`emails`); `users.email_rule` (always, never) and `users.wants_email` (the member's own choice) come on top. `App\Services\Emails` gathers the notices of one request and sends them after the answer, one email for each person, up to the daily limit. Every email has a row in `emails`; failed ones are tried again with the next email or by the administrator. To add an event: one entry in the config and one `Notice::send`.
- Attendance (`AttendanceController`): members put themselves on the list by saying they will attend an event or by enrolling in a class. The office operator (permission `attendance`) only ticks who came, from the day itself on. Each tick is saved alone.
- Testimonies are 30 to 120 words (`config/kdtc.php` `testimony_words`), and every card on the public page has the same shape.
- Classes stand as covers with their number of lessons (`ClassCard.vue`), on the public page and in `/app/classes`; the lessons of one open at a time (`/app/classes?class=5`). `StudyClass::cover()` gives its own picture (`programme_pictures`, `class-{id}`), that of its programme, or that of its first lesson.
- A class has a name and words in both languages (`name`, `name_en`, `about`, `about_en`); show them with `named()` in `i18n.js` and `StudyClass::english()`.
- `PosterView.vue`: whoever teaches a class looks at its pictures in both languages and downloads them (folder `large` of each set; `GET classes/{class}/posters/{lang}` makes one zip).
- Pictures of the ten weeks: `public/weeks/{sw,en}-N.jpg` with the topic written on them, used while a week keeps its usual topic and has no picture of its own (`ClassWeek::pictures`).
- Ready classes (`config/series.php`, migration 000058, `study_classes.ready`): Wito, Kerygma, Mifumo, Karama and Baraka, ten lessons each with topic, scripture and a short description in both languages, and posters in `public/weeks/{key}/{sw,en}-N.jpg` (0 is the cover; `large/` is 1280 × 720). A lesson stores only what KDTC changed (`class_weeks.title`, `verse`, `about`); the rest comes from `ClassWeek::usual`, which reads the file with what administrators changed in System setup, Teaching on top (`Support/Series.php`, setting `series`, `LessonPlan.vue`; the journey's topics stay in `lessons`). A changed topic loses its poster, because the topic is written on it.
- Graduating follows one rule in every class: `StudyClass::needed()` (setting `graduate_weeks`, 7, or all lessons of a shorter class). The journey keeps its day in `users.completed_on` and gives a certificate; any other class writes `class_graduates` (`ClassProgress::settle`). Every class gives a certificate of the same design in its own colour, with its name written on it (`config/certificates.php`, `CertificatePdf::look`, `Certificates::award`); `resources/certificate/{key}.signed` holds the signatures, sealed with the same key. Nobody graduates before the last lesson opens or the class ends, unless they took them all. `ClassSteps.vue` shows it.
- Schedule of a class (`ClassSchedule.vue`, `StudyClass::dayOf`): first day, time, `every` days and `minutes`; a change sets the days of all lessons again except those already taught (`ClassWeek::isTaught`), and tells the students. The time plan of a lesson comes from KDTC's facilitator guides (`config/agenda.php`, `Support/Agenda.php`, full or short form); it goes to administrators, teachers and enrolled students, not to visitors.
- A class without dates starts on `StudyClass::LATER` (2099-01-01): nothing opens, counts or is announced, and the pages say "to be announced" (`undated()` in `i18n.js`). Choosing the first day moves all lessons and tells those who joined.
- Numbers of the landing page: `config/numbers.php`, `NumberController`, `NumberSettings.vue` in System setup, Other settings. `saved` counts people whose follow-up ended with them receiving Jesus.
- Kinds of classes (`study_classes.kind`): `journey` is Safari ya Kugundua Kusudi, always ten weeks, attendance in `lesson_progress`, leads to graduation. `training` and `programme` are filled from the areas of training or a special programme (`classes/sources`, `ClassForm.vue`), have their own `lessons` and `every` (days between), attendance in `class_attendance`, and never graduate anyone. Read attendance through `ClassProgress::taken()` or `marks()`.
- Classes: ten weeks with a day, topic and teacher each (`class_weeks`). Only administrators change a class, its weeks, notes, materials, pictures and students; whoever teaches it sees all of it and changes nothing. A week opens by itself on its day; until then the server sends students only the topic, teacher and day. Members enrol themselves, say which classes they took, and an administrator or the office operator confirms. Seven of ten are enough to graduate (`kdtc.graduate_weeks`), once the last week opens or the class ends: `User::setWeeks`. Materials added inside a class (`resources.for_class`) are not in the library and open only for its students.
- Library files are private. The browser uploads straight to the storage with a signed address, and only signed-in active members are sent to a file, for four hours at a time. `php artisan kdtc:storage-check` tests the storage.

- Two things that must not be mixed: the leadership category (`leaderships`, `users.role`) is the role in the system, the title at KDTC (`users.office_key`, a key of the list `offices` in `config/choices.php`, `User::title()`) is who the person is. Signatures use `title(true)`, which never says Administrator.
- A person may keep their signature (`own_signatures`, encrypted; `Controller::signature`, `SignInput.vue`). Only its owner sees and uses it, and agreeing is asked at every signing.
- Sizes: `.kpis` boxes are one size everywhere, `--figure` is the size of all figures, and the block "Inside the app" in `app.css` sets headings and controls. Do not give a page its own.
- Words in `t()` must be read while the page is drawn: a list in the script that holds `t()` is a `computed` or a function, never a plain constant, or it stays in the old language after a switch.
- Papers that are signed: `App\Services\Papers` (statement, accounting, analytics, comparison, calling, giftings, receipt). A new one needs a line in `may`, `places`, `find`, its name in the route, and `<SignBox>`.
- One calendar: `App\Services\Calendar` joins `activities`, each planned on its own date, and the lessons of classes (`class_weeks`, never copied). "This week" on the public page is read from it. "Repeat on another day" makes a new event whose `topic` (event-5 or class-7) lends its words and pictures; "every week until" makes one event for each week, joined by `series`. Weekly sessions (`weekly_sessions`, `WeeklySchedule`) are no longer set on any page and stay only behind past days.
- Signing before a download: `App\Services\Papers` with `SignBox.vue` and `Signatures.vue` for the financial report, accounting, analytics and the comparison of a class. A signature is kept with a stamp of the figures; other figures, and it no longer shows. The KDTC report has its own signers (`report_signatures`).
- Accounting: `App\Services\Accounting` works out the income statement, cash flow and balance sheet from contributions, paid expenses, accounts, property (`assets`) and `debts`; nothing is entered twice. It is on a cash basis with depreciation. An expense of the kind `property` is capitalised. What was there before recording began is shown apart (`entered`). The rows are the same for the page, Word and Excel. `Accounts::sums()` counts loans with the transfers.
- Dates: every page with dated records uses `DateRange.vue` with `resources/js/dates.js` (weeks begin on Monday; the value is `{ unit, off, from, to }`). Long lists are filtered on the server with `Controller::within()`, short ones on the page with `inside()`. `FinancialStatement::between()` makes the financial report of any two dates.
- Pages of leaders: `LeadTiles.vue` holds the large buttons (six at most, in the order of its list, by permission; shown on `Overview.vue` for administrators and on `Dashboard.vue` for other leaders). `PartTabs.vue` splits a long page into parts, `RowActions.vue` and `MoreMenu.vue` keep a row to one button and three dots. `?new=1` on members, finance, activities, expenses and tasks opens the form at once.
- Advanced analytics (`App\Services\Analytics`, `AnalyticsPanel.vue`, shown on its own page and inside the admin's `Overview.vue`): one section at a time, each compared with the same length of time before it. `Analytics::open($user)` decides the sections: readers of the KDTC report see all, other leaders what they look after and their own team, members only `mine`. Charts: `LineChart`, `TrendCard`, `HeatTable`, `SortTable`, `ColumnChart`, `BarList`.
- Light and dark: `public/theme.js` sets `data-bs-theme` before the first paint (own choice, otherwise the device). Colours are names in `resources/css/app.css` (`--c-*` surfaces, `--t-*` words, `--g-*` charts, `--k-ink` words on gold); use them instead of fixed colours. Printing is always light.
- All records (`config/records.php`, `App\Services\Records`, `Records.vue`): correct, suspend, delete and put back. Add a kind by adding it to the config. A deleted row goes, encrypted, to `deleted_records` with every row its foreign keys would take along; restrict keys stop the deletion. Models with `CanBeSuspended` hide suspended rows everywhere. The history (`audit_entries`) and private answers are not in the list on purpose.
- Department reports (`department_reports`, `DepartmentReportController`): a leader writes for their own department and sends it; only sent ones are in the KDTC report. When that report is completed they can no longer change.

Run them with `php artisan test`. They use an in-memory SQLite database.

## Suggested next steps

1. **Mobile money**: a payment aggregator with a signed callback that confirms contributions. It needs a contract with a provider first. Today members type the reference and the treasurer checks it.
2. Move photos from the `photos` table to file storage when there are more than about 2,000.
3. Copy the library files (videos, audio, documents) to a second storage. The daily backup holds the database only.

## Word documents

`GET /export/kdtc-report.docx` and `GET /export/statement.docx` (both `can:see-finance`) build Word files on the server. `app/Documents/DocxWriter.php` writes the file itself (PHP's zip extension only, no package); `app/Documents/ReportDocument.php` decides what goes in. A section added to `ReportBody.vue` must be added there too, and to `config/report.php`, which lists the parts.

Signing: `report_signatures` holds who must sign and the drawn PNG. A report must be completed first (its figures and words then stay the same); each person signs from their own account (`SignPad.vue`, `/app/sign-reports`). `PeriodReport::isSigned()` guards every way of sharing. Reopening removes the signatures and closes shared copies until it is signed again.

Sharing: `report_shares` holds which member reads which report and which parts. `App\Support\ReportParts::only` removes everything else on the server, and every amount of money when the finances are not chosen; the screen, the PDF and the Word file all use its answer. Members read at `/app/shared-reports/{id}` after logging in. PDFs come from the browser's print window.

## Library pictures

`resources/js/posters.js` writes a title on one of the scenes in `public/art/scenes` (1280 x 720 JPEG) and guesses the scene from the words. `PictureStudio.vue` (⋮ menu of an item or a series) shows the picture in both languages, downloads it, changes it, or takes one's own. It saves to `PUT /api/library/{id}/poster` or `/api/library/series/{id}/poster`: `thumb` (Kiswahili), `thumb_en`, and `poster` (scene and words, so that it can be changed later). The English picture is served with `?l=en`. A new item without a picture gets one from its title (`MaterialForm.vue`), except YouTube videos, which keep their own. Migration 000042 puts the first pictures in `database/posters` on the items KDTC had on 27 December 2026.

## Recent actions

`GET /api/audit` (administrators) reads `audit_entries` forty at a time, by kind and words. `AuditEntry::kind()` decides the kind from the English action, so a new action may need a word there, and its Kiswahili in `lang/sw.json`. `ActionList.vue` puts them under days and folds repeats into one line.

## Accounts (bank, mobile money, cash)

`accounts` holds where the money is; funds say what it is for. A confirmed contribution has `account_id` (received into), a paid expense has `account_id` (paid from), and `account_moves` are transfers, which are neither income nor spending. `App\Services\Accounts` works everything out from these rows: balance = `opening_balance` + everything dated on or after `opening_on`. `Accounts::place()` decides the account and the method of a payment; while there are no accounts only the method is asked. Administrators add and change accounts, whoever has `finance_handle` moves money and confirms, `finance_see` reads. Members get only `pay_to` (name, number, holder), never a balance.

## Answers that were missing before

- Declining a member, a contribution or a testimony needs a reason (`declined_reason`), which the person reads. A declined person has the status `declined`, sees `AskAgain.vue`, and returns to `pending`.
- `User::mayConfirm()`: nobody confirms their own gift; when the giver is the only one who handles money, an administrator does it.
- Follow-ups and tasks given to nobody can be given later (`PUT /api/care/{id}`, `PUT /api/tasks/{id}`). A money request can be withdrawn while it waits.


## Email sender, SMS and codes

- `App\Services\Mailer` sends through what the administrator chose (`settings.mail`): `way` is `smtp` (any company; Symfony's `EsmtpTransport`) or `brevo` (their web address, for hosting that blocks email ports). The password or key is encrypted. With SMTP each person is one message; with Brevo the same words go in one call (`sendsMany()`).
- `App\Services\Sms` sends through Beem, NextSMS or Africa's Talking (`settings.sms`, `way`), with a limit for a day; another company is one line in `WAYS` and one method. `App\Services\SmsNotices` decides who gets a notice by SMS (`config/notices.php`: `sms` = ticked at the start, `quiet` = says only the kind of notice). The words of a code are never kept.
- `App\Services\Codes`: six digits, hashed in `codes`, for fifteen minutes and five tries. `/forgot` uses them for a new password (by SMS when connected, otherwise by email) and always gives the same answer, so nobody learns who is a member. `users.phone_checked` is the number the person showed to be theirs.

## Work done once a day

`App\Services\Daily`: reminders before a pledge is due, last month's totals in the first week of a month, and the backup. The first visit of a day starts it after its answer was sent (`ClassClock::tick`). On your own server you may also put `php artisan kdtc:daily` on the timer, once a night; running it twice does no harm.

## Backups

`App\Services\Backups` writes every table to one compressed file, encrypted with a key made from `APP_KEY` (or `APP_SECRET`), puts it in the private storage (`backups/`, or `storage/app/private/backups` when there is no storage), reads it back and counts the rows. Kept: fourteen days, and the first of each month for six months. Library files are not inside.

- See if the newest can be read: `php artisan kdtc:restore --check`
- Put everything back: `php artisan kdtc:restore` (the newest) or `php artisan kdtc:restore /path/to/file.kdtc` (downloaded). The code must be the same version or newer, `php artisan migrate` must have run, and `APP_KEY` must be the one the backup was made with. All or nothing.
- A new table is included by itself. Tables that need no copy are in `Backups::SKIP`.

Try a restore on a test database every three months.

## Leaders of centres, and the guide

`centres.leader_id` is a member who sees `/app/my-centre` (`CentreController`): the people, classes and figures of that centre only; administrators see every centre. The user guide is `resources/js/guide.js`, in both languages; when a button's name changes, change it there too.

## Lists and rules set by the administrator

System setup (`Setup.vue`, five parts) changes three things, all in `settings`:

- **Lists** people choose from: `config/choices.php` is the start, `App\Support\Choices` adds the administrator's changes. In forms use `Choices::open($list, $current)`; to show a key use `Choices::word()` (PHP) or `word()` / `choices()` (`labels.js`). Keys are stored in records, so what is in use, or came with the system, is switched off and never removed. A new list: one entry in the config, and those functions.
- **Rules** (numbers): `config/operating.php`, read with `Operating::get()` (PHP) or `rule()` (`labels.js`). When the weeks needed to graduate go down, those who have enough graduate at once; when they go up, graduates stay graduates.
- **The ten weeks**: the `lessons` table. A week whose topic was changed (`own_topic`) no longer shows the ready picture, which has the old topic on it.

## Chat

- Rules (who may write to whom, who leads, unread, notices): `app/Services/Chat.php`. Every method of `ChatController` first calls `Chat::place()`, which answers 404 for anyone who is not in the conversation, administrators too. Groups, reports and rules: `ChatGroupController`. Tables: migration 000048. Starting rules: `config/chat.php`, changed on the page "Chat groups and safety" (`settings` `chat`). Kinds of groups and reasons for reports are lists in `config/choices.php`; sizes are in `config/operating.php`.
- Live connection: `realtime/server.js` (Node, package `ws`) listens on `PORT`, passes pages on to Apache (`APP_PORT`, only this machine) and keeps `/ws` open. It asks Laravel who the visitor is (`GET /api/chat/session` with the visitor's cookie) and gets events from `App\Services\Realtime` on `REALTIME_PORT` with `REALTIME_KEY`, which `docker/start.sh` makes at each start. Events: `message`, `read`, `delivered`, `conversation`, `presence`, `typing`, `hello`. One copy of the app only: with two instances, events must go through something they share, such as Redis.
- Without `REALTIME_URL` (for example `php artisan serve`), the browser asks `GET /api/chat/changes?since=` every four seconds while a chat is open. The same call fills the gap after a lost connection.
- In the browser: `resources/js/chat.js` holds the connection and the messages; screens are `pages/Chat.vue`, `pages/ChatAdmin.vue` and `components/chat`. A message is shown at once with a `client_id`; the same `client_id` twice is one message.
- Files go to the private storage under `chat/`, by signed addresses. Pictures are made smaller in the browser, which also removes where they were taken. Deleting a message deletes its file, unless a report about it is open.
- Alerts on phones: `App\Services\WebPush` sends an empty push signed with VAPID keys (`settings` `webpush`, made the first time); `public/sw.js` then asks `GET /api/chat/waiting` who wrote. Unread private messages become a notice and an email after some minutes (`Chat::remind`, called by `ClassClock`).
- Link previews (`LinkPreview`) never visit private addresses and use the address that was checked.
- JSON answers are compressed in `SecurityHeaders::finish`, so that the browser does not wait for emails and previews that are made after the answer.

## Where members log in

- `LoginRecord` writes a row at each login and registration, and once a day (or when the place changes) for someone who stayed logged in. The address is not stored. Rows are deleted after 90 days (`Daily`). Members see their own on the profile; administrators see all on `/app/logins`.
- `PlaceOfAddress` reads the DB-IP City Lite files (npm `@ip-location-db/dbip-city-mmdb`, CC BY 4.0: keep the link to db-ip.com on the page). Update the package a few times a year.
- `realtime/server.js` finds the visitor's own address (`CF-Connecting-IP` on Render) and gives Laravel that one only, so `$request->ip()` and the limits for each address are right. On another host, check that function first.
- The phone's own place (`POST my-place`) is asked for by `PlaceAsk.vue` and accepted only with `users.place_agreed_at`, never for members under 18. It is rounded to two decimals; `NearestTown` finds the town in `resources/places/towns.tsv` (GeoNames, CC BY 4.0). Stopping it deletes what was given.

## Short journey of salvation

`resources/js/safari.js` has every word, in English and Kiswahili: openings for each `saved` answer, the four stops, common questions and the words that find them. `SafariCourse.vue` shows one stop at a time, at `/safari` for anyone and `/app/safari` for members. There is no AI in it. Progress and the one-line reflection stay in the browser. What reaches the server: "I have prayed this" (`PUT about/salvation`, as in the profile), a question (`POST public/safari/question`, a visitor gives a name and phone), "Yes, I would like to be saved" (`POST public/safari/yes`, from members and visitors), and that the last stop was reached (`POST public/safari/finished`, table `journey_ends`; a visitor is only counted). An administrator changes the words on `/app/safari/words`; only changed texts are kept (`settings` `safari`) and `course()` puts them over the original.

**Salvation report.** Every request is a `follow_ups` row with reason `salvation`. A visitor has no `user_id` but `guest_name` and `guest_phone`, so read `FollowUp::name()` and `phone()`, and leave out empty `user_id`s in queries. Finishing one needs a `result` (`FollowUp::RESULTS`); "received Jesus" also sets the member's own answer to saved. `App\Services\SalvationReport` counts it all, without names, for the part `salvation` of the KDTC report and the section `salvation` of the advanced analytics (`SalvationStatus.vue`, `AnalyticsDocument::status`).

## The budget

`BudgetController` and `Budget.vue`. Each year has one `budget_years` row (the main amount; empty means the sum of the departments), one `budget_plans` row for each department (what it asks for, item by item, `draft`, `sent` or `returned`) and `budgets.amount` (what it is given, which every report reads). Whoever may ask for a department's money writes its plan; administrators and whoever handles the money share the main amount, never more than it; only an administrator approves, and then nothing changes until it is opened again. Going over a budget warns on the Expenses page (`state.department_budgets`) but does not stop a request. Projects keep their own budget, which is not for one year.

## Events and gallery

`GalleryController`, `components/gallery`; `/gallery` for visitors and `/app/gallery` inside. An `albums` row belongs to one event of the calendar or to none, and is `draft`, `members` or `public`. Whoever manages the department's events prepares it; only `may('gallery')` (administrators, or a category given it) puts it on the website, and from then on only they change it. The browser makes two copies of each picture (1800 and 560 pixels, `copies()` in `pictures.js`), which removes the place it was taken, and sends both straight to the storage under `gallery/`. `AlbumPhoto::address` signs an address that stays the same for half a day.

## Audio and documents stay inside KDTC

Library and class files are listened to and read in the app, with no download for anyone. `LibraryController::file` sends a document only to a request with the header `X-KDTC-Reader` (`Reader.vue`), passing it on from the storage itself; audio goes to an audio player only, never to a page of its own. `resources/js/reading.js` shows PDF (pdf.js), Word (docx-preview), PowerPoint (@aiden0z/pptx-renderer), Excel and text; what it cannot show is not in `kdtc.uploads`, so it cannot be uploaded. `public/pdf` holds two pdf.js helpers for scanned pages: copy them again from `node_modules/pdfjs-dist/wasm` when pdf.js is updated. The reader blocks selecting and copying, writes the reader's name, number and the time across every page, and covers the pages when the window loses focus or a screenshot key is pressed. This stops ordinary downloading and copying. It cannot stop screenshots on a phone, recording, or someone skilled who reads what the browser received. Files sent in a chat are not included.

## The records behind a figure

Cards, bars, chart points and table numbers open the records they were counted from. `App\Services\Sources` gives them (`GET source/{kind}?from&to&by[..]`): `KINDS` says which section of the analytics a kind belongs to, who sees the names and which page keeps the records. The answer has `figure`, which must be the same number as on the page, so a change in `Analytics`, `SalvationReport`, `ReportBuilder` or `FinancialStatement` needs the same change here.

In the pages, `src(kind, by, from, to)` from `resources/js/source.js` describes a source, or gives null when the person may not open it (`me.can.sources`), and then the figure is plain. `TrendCard`, `KpiBox`, `BarList` rows, `SortTable` columns, `HeatTable`, `SeeNumber` and the `series` of `LineChart` and `ColumnChart` take it; `SourceView.vue` is the window. Averages pass `mean`, because an average is not the sum of its records.

## The test site

Changes go to the branch `test` first. Render builds it as the service `kdtc-test` (https://kdtc-test.onrender.com), with `TEST_SITE=true`: a gold bar says it is the test site and search engines are told to leave it out. It has its own copy of the database and of the file storage (Neon branch `test-site`), so nothing done there reaches the real site. When the change is approved, merge `test` into `main`; Render then builds the real site.

Never give the test site the `DATABASE_URL` or storage keys of the real one.
