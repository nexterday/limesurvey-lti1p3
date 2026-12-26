# Test plan

Tester: ______  Date: ______  Version: ______  LimeSurvey: ______  Platform: ______  Browser: ______

## Setup

- Docker with 4 GB of memory, PHP 8.1 or later and Composer
- For the cases on a real platform: a Moodle 4.5 or later with https that reaches LimeSurvey and is reached by it

```bash
composer install
bin/test-env up
docker compose -f tests/env/compose.yaml exec -T -w /var/www/html/plugins/Lti1p3Tool ls7 php tests/Support/setup.php
```

`up` starts LimeSurvey 7 with MariaDB (port 8107), LimeSurvey 6 with PostgreSQL (port 8106) and a small platform for the automatic
tests. The third command switches the plugin on and prints the numbers of two surveys. The administrator is `admin` with the password
from `tests/env/compose.yaml`. `bin/test-env down` removes everything.

If both servers have an internal address, switch on **Allow learning platforms in the internal network** in the settings of the
plugin, and allow the address in Moodle under **Security > HTTP security**.

## Test data

| What | Value |
| :--- | :--- |
| Survey "LTI test open" | one question for a group, one for points, not anonymous |
| Survey "LTI test anonymous" | the same questions, anonymous, results in groups of 5 |
| Course | one teacher, at least 20 learners, one of them named "O'Neil & Söhne" |

## Automatic tests

| What | Command | Passed when |
| :--- | :--- | :--- |
| Unit tests | `bin/test unit` | `OK` |
| Integration, LimeSurvey 7 | `bin/test integration ls7` | `OK`, about 2 minutes |
| Integration, LimeSurvey 6 | `bin/test integration ls6` | `OK`, about 2 minutes |
| One test | `bin/test integration ls7 --filter AfterAnOutage` | `OK` |
| Style and types | `bin/check` | no errors |

## Short round

- [ ] TP-01 Install the zip under **Configuration > Plugins** and activate it. **LTI 1.3** appears in the main menu.
- [ ] TP-02 **Create registration address**, paste it in Moodle as tool URL, **Add LTI Advantage**. The page of LimeSurvey shows both
  addresses of Moodle. After **Connect** the tool waits in Moodle for activation.
- [ ] TP-03 As a teacher add the activity and choose **Select content**. Only surveys that their owner has opened are listed. Pick
  "LTI test open".
- [ ] TP-04 As a learner open the activity. The survey starts without a second login.
- [ ] TP-05 Complete it. The grade book shows full points.
- [ ] TP-06 Open it again: "You have already completed this survey".
- [ ] TP-07 As the teacher open the activity: numbers of participants and results, no answers and no names.
- [ ] TP-08 The participant list in LimeSurvey holds access codes, and no names or email addresses.

## Administrators

- [ ] TP-10 A registration address works once. The second attempt is refused.
- [ ] TP-11 Add a platform by hand and choose **Test connection**. A wrong key set address is named.
- [ ] TP-12 A launch from a new deployment is refused and waits for approval. After approval it works.
- [ ] TP-13 Switch a platform off. Launches are refused, and results wait.
- [ ] TP-14 **Replace key**, then launch: works at once. **Replace and withdraw key at once**, then load participants from the course:
  works after Moodle has read the key set again.
- [ ] TP-15 A user of LimeSurvey without the permission to change settings does not see the page.

## Owners of surveys

- [ ] TP-20 A copied survey is closed for platforms until its owner opens it.
- [ ] TP-21 Allow a second participation. After completing, the learner gets an empty survey.
- [ ] TP-22 Points from an expression, for example `{Q1.value}` with a maximum of 10. The answer 7 gives 7 of 10.
- [ ] TP-23 An expression that gives a text: no result is sent, and the page **LTI 1.3** says so.
- [ ] TP-24 A survey with an end date in the past: the learner reads that it has ended.

## Teachers

- [ ] TP-30 **Load participants from the course**: learners who have not opened the survey are added, nobody twice.
- [ ] TP-31 Copy the course in Moodle. The copied activity starts with an empty list, and the plugin shows a notice.
- [ ] TP-32 **Take part myself** does not count as a result of a learner.

## Anonymous surveys

- [ ] TP-40 Four learners complete the survey: no result in the grade book, "held back: 4".
- [ ] TP-41 The fifth completes it: five results at once.
- [ ] TP-42 Close the survey with two results held back and run the scheduled task: they are sent.
- [ ] TP-43 A teacher completes it as well. The teacher does not count for the group.

## Failures

- [ ] TP-50 Moodle does not answer when a learner completes the survey. The learner sees the thank-you page after about 5 seconds, and
  the result waits.
- [ ] TP-51 Moodle is back: **Send waiting results now** sends it at once, "Sent: 1, failed: 0". The scheduled task does the same
  within its next runs.
- [ ] TP-52 Open the launch address of the browser history again: refused with an explanation, no second participation.
- [ ] TP-53 The clock of the platform is five minutes wrong: the launch is refused, and the page says why.
- [ ] TP-54 A browser that blocks cookies in frames: the survey opens in a new window and works.

## Real test

A course in Moodle with 60 learners.

1. Connect both systems by registration address, without any setting done in the database.
2. The teacher adds both surveys with **Select content**.
3. 20 learners complete both surveys, four at a time, each with an own browser session.
4. The last one submits while Moodle does not answer.
5. The teacher loads the participants. The administrator sends the waiting result.
6. Goal: every completed survey has exactly one result, no participant exists twice, no name in the anonymous survey, and a launch
   takes less than 10 seconds.

## Figures

| Version | LimeSurvey | Platform | Learners | Results | Launch |
| :--- | :--- | :--- | :--- | :--- | :--- |
| 1.0.1 | 7.15.1, MariaDB | Moodle 5.3 | 20, both surveys | 20 of 20 and 20 of 20 | 0.5 to 7 seconds on a busy laptop |

After loading the course list: 63 participants, nobody twice, no names stored.

## Tracing a problem

- **LTI 1.3 > Recent problems** names refused launches with their reason.
- The learner's page shows a short text. Moodle's own page before it often shows a wrong client ID or address.
- "Results waiting": the line below names the last error. "Results not accepted": the platform refused the result, often because the
  activity has no grade.
- "Address not allowed": an internal address, see Setup.
- A report needs the version of LimeSurvey, the plugin and the platform, the text of the problem, and the step. No tokens, no names.
