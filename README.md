# LTI 1.3 tool for LimeSurvey

Open LimeSurvey surveys from any learning platform that supports LTI 1.3.

This plugin turns a LimeSurvey installation into an LTI 1.3 tool. Teachers choose a survey in their course, learners open it without a second login, and the platform can record who has completed it. The plugin follows the open standards of 1EdTech and contains no code for one particular platform.

[![CI](https://github.com/nexterday/limesurvey-lti1p3/actions/workflows/ci.yml/badge.svg)](https://github.com/nexterday/limesurvey-lti1p3/actions/workflows/ci.yml)
[![Licence: GPL v3 or later](https://img.shields.io/badge/licence-GPL--3.0--or--later-blue)](LICENSE)

- **LimeSurvey:** 6 and 7
- **PHP:** 8.1 or later, with the extensions curl, json, mbstring, openssl and sodium
- **Database:** MariaDB and PostgreSQL. MySQL should work but has not been tested
- **Languages:** English, German
- **State:** first release, not yet used in production by many people

[Deutsche Anleitung](docs/de/README.md)

## Learning platforms

A platform is listed as tested only after a real course on it opened a survey, a learner completed it and the result arrived in the grade book.

| Platform | Tested version | Registration | Notes |
| :--- | :--- | :--- | :--- |
| Moodle | 4.5 and 5.3 | automatic | Survey list, results, participant list and teacher page tested |
| ILIAS | 11.8 | automatic | Results tested. Survey list and teacher page not tested |
| OpenOLAT | 19.1.6 | by hand | Results and teacher page tested. See the [note on participants](docs/platforms.md#openolat) |

Other platforms with LTI 1.3, for example Canvas, Blackboard, Brightspace, Sakai or Open edX, should work but have not been tested. [Reports are welcome](https://github.com/nexterday/limesurvey-lti1p3/issues/new/choose), also about failures. The plugin has not been certified by 1EdTech.

## What it does

- **One click from the course.** Learners reach the survey signed in, with their own access code. By default they can take part once in every activity.
- **Survey list for teachers.** Teachers pick a survey inside their platform. Only surveys that their owner has opened are listed.
- **Results for the grade book.** Full points for taking part, points calculated from the answers, or nothing.
- **Anonymous surveys stay anonymous.** The platform learns only that somebody took part. Results wait until several people have finished and are then sent together. [How this works, and where it ends](docs/privacy.md#anonymous-surveys)
- **Participants from the course.** Teachers can load the course list, for example for reminders from LimeSurvey.
- **Little personal data.** Names and email addresses are not stored with the survey unless its owner switches that on.

![Settings of a survey](docs/images/survey-settings.png)

## Installation

1. Download `Lti1p3Tool-<version>.zip` from the [releases](https://github.com/nexterday/limesurvey-lti1p3/releases). Do not use the source archive, it does not contain the required library.
2. In LimeSurvey open **Configuration > Plugins**, choose **Upload & install** and select the file.
3. Activate the plugin. A new entry **LTI 1.3** appears in the main menu.
4. Connect your learning platform: [Administrators](docs/administrators.md).
5. Open a survey for the platform: [Survey owners](docs/survey-owners.md).

## Guides

| For | Guide |
| :--- | :--- |
| Administrators of LimeSurvey | [Set up, scheduled task, update, removal](docs/administrators.md) |
| Administrators of a platform | [Moodle, ILIAS, OpenOLAT and others](docs/platforms.md) |
| Owners of surveys | [Open a survey, results, anonymity](docs/survey-owners.md) |
| Teachers | [Use a survey in a course](docs/teachers.md) |
| Data protection officers | [Stored data and limits](docs/privacy.md) |
| Technical readers | [Supported parts of the standard](docs/standards.md) |
| Developers | [Contributing](CONTRIBUTING.md) |

## Limits

- Surveys always open in a new window or tab, not inside the course page.
- Learners need an account on the platform. Platforms that hide who the learner is cannot be used.
- Parts of the standard that do not fit surveys, such as proctoring, are not included. See the [full list](docs/standards.md).

## Quality

| What | How much (version 1.0.2) |
| :--- | :--- |
| Unit tests | 57 tests with 556 checks |
| Integration tests | 74 tests with 495 checks, each on LimeSurvey 7 with MariaDB and LimeSurvey 6 with PostgreSQL |
| Trial on a real platform | version 1.0.1 with Moodle 5.3: 20 learners, two surveys, all 40 results in the grade book |
| Outage | a result submitted while Moodle did not answer was kept and sent again |

Not tested: MySQL, platforms other than the three above, and use by hundreds of learners at the same time. These numbers do not replace a trial on your own servers. The [test plan](docs/TEST_PLAN.md) says how to repeat the tests.

## Security

Please report security problems [privately](SECURITY.md).

## Author and licence

Copyright (C) 2026 [Nexterday](https://github.com/nexterday), author and maintainer.

GNU General Public License, version 3 or later. See [LICENSE](LICENSE). The plugin comes without any warranty.

This is an independent project. It is not connected with LimeSurvey GmbH, 1EdTech or the makers of the learning platforms named here. LTI is a trademark of 1EdTech Consortium, Inc.
