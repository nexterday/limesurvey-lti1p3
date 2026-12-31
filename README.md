# LTI 1.3 tool for LimeSurvey

Opens LimeSurvey surveys from a course in Moodle and other learning platforms.

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/overview-dark.svg"><img src="docs/images/overview-light.svg" width="100%" alt="Two ways to use a survey in a course. With only a link to the survey, the grade book does not know whether Ada, Ben and Cem took part. With this plugin, learners open the survey with one click, and the grade book shows that Ada and Cem took part."></picture>

Teachers choose a survey in their course. Learners open it with one click and need no second login. The grade book can then record who has
taken part. The connection uses LTI 1.3, the common standard for linking learning tools.

Two programs are involved. **The plugin is installed in LimeSurvey.** In Moodle nothing is installed: an administrator connects LimeSurvey there
as an *External tool*.

It is a young project and has not been used by many people yet. [Deutsche Anleitung](docs/de/README.md)

## What happens when ...

Four cases. The grade book of the course is on the left, LimeSurvey is on the right. A filled block is a result that waits. The names are
examples.

### ... a learner opens a survey?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-open-dark.svg"><img src="docs/images/scene-open-light.svg" width="100%" alt="Three steps. Ada clicks the survey in the course. It opens in LimeSurvey without a second login. When Ada has finished, the grade book shows that Ada took part."></picture>

**Learner:** clicks and answers. **Teacher:** adds the activity once and switches on grading. More: [Add a survey to your
course](docs/teachers.md#add-a-survey-to-your-course).

### ... Moodle does not answer?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-outage-dark.svg"><img src="docs/images/scene-outage-light.svg" width="100%" alt="Three steps. Ada finishes the survey while Moodle does not answer. LimeSurvey keeps the result, encrypted, and tries again. Moodle is back, and the result arrives in the grade book."></picture>

**Learner:** nothing to do. **Administrator of LimeSurvey:** sets up the scheduled task once. It repeats failed deliveries, at first after a
minute, later less often. More: [Scheduled task](docs/administrators.md#scheduled-task).

### ... the survey is anonymous?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-anonymous-dark.svg"><img src="docs/images/scene-anonymous-light.svg" width="100%" alt="Three steps in an anonymous survey. Four people have finished, and their results wait in LimeSurvey. The fifth person finishes. All five results are sent together, in random order."></picture>

**Owner of the survey:** decides on anonymity before the survey starts. Five people is the default, another number can be set. Teachers cannot end
the waiting. More: [Anonymous surveys](docs/survey-owners.md#anonymous-surveys).

### ... only two people take part in it?

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/scene-small-dark.svg"><img src="docs/images/scene-small-light.svg" width="100%" alt="Three steps in an anonymous survey with very few people. Two people have finished, and their results wait. The survey closes. Both results are sent, and the grade book shows that it was Ada and Cem."></picture>

**When the survey closes, the remaining results are sent, even for a very small group.** The answers stay without a name, but the grade book shows
who took part. **Owner of the survey:** no graded participation for very small groups. Read [where the protection
ends](docs/privacy.md#where-the-protection-ends) before you promise anonymity.

## Learning platforms

A platform counts as tested when a learner completed a survey in a real course and the result reached the grade book.

| Tested platform | Registration | Open points |
|:--|:--|:--|
| Moodle 4.5, 5.3 | automatic | none |
| ILIAS 11.8 | automatic | Survey list and teacher page not tested |
| OpenOLAT 19.1.6 | by hand | [Do not load participants](docs/platforms.md#openolat) |

Other platforms with LTI 1.3 should work but have not been tested. [Reports](https://github.com/nexterday/limesurvey-lti1p3/issues/new/choose)
are welcome, also about failures. The plugin has not been certified by 1EdTech.

Learners need an account on the platform. Platforms that hide who the learner is cannot be used. See the
[supported parts of the standard](docs/standards.md).

## Evidence

Version 1.0.2 passes 57 unit tests. It also passes 74 integration tests, each on LimeSurvey 7 with MariaDB and LimeSurvey 6 with PostgreSQL. A
result sent while Moodle did not answer was kept and sent again.

In a trial of version 1.0.1 with Moodle 5.3, 20 learners answered two surveys. All 40 results reached the grade book.

Not tested: MySQL, and hundreds of learners at the same time. The [test plan](docs/TEST_PLAN.md) describes how to repeat the tests.

## Set it up

Requires LimeSurvey 6 or 7 and PHP 8.1 or later with curl, json, mbstring, openssl and sodium. Both systems need https.

1. **Download.** Take `Lti1p3Tool-<version>.zip` from the [releases](https://github.com/nexterday/limesurvey-lti1p3/releases). The source archive
   does not work, because a required library is missing there.
2. **Install, in LimeSurvey.** Open **Configuration > Plugins**, choose **Upload & install**, and activate the plugin.
3. **Connect, in both systems.** Create a registration address in LimeSurvey and paste it in Moodle.
   [Step by step](docs/administrators.md#connect-a-platform-automatically)
4. **Open a survey, in LimeSurvey.** Its owner sets it to *Yes* for learning platforms. From then on only people with an access code can take part.
   [Step by step](docs/survey-owners.md#open-a-survey-for-learning-platforms)
5. **Add it to a course, in Moodle.** The teacher adds the activity and picks the survey.

## Read more

| You want to | Page |
|:--|:--|
| Use a survey in your course | [Teachers](docs/teachers.md) |
| Prepare a survey, set points or reminders | [Owners of surveys](docs/survey-owners.md) |
| Connect a platform or solve a problem | [Administrators](docs/administrators.md), [platforms](docs/platforms.md) |
| Check stored and sent data | [Privacy](docs/privacy.md) |
| Know how it works and why | [Design](docs/design.md), [supported parts of the standard](docs/standards.md) |

See also the [changes](CHANGELOG.md) and [contributing](CONTRIBUTING.md). Please report security problems [privately](SECURITY.md).

## Colophon

| Checks on `main` | Current release | LimeSurvey | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/limesurvey-lti1p3/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/limesurvey-lti1p3/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/limesurvey-lti1p3?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/limesurvey-lti1p3/releases) | 6 and 7 | [GNU GPL v3 or later](LICENSE) |

Copyright (C) 2026 [Nexterday](https://github.com/nexterday), author and maintainer. The plugin comes without any warranty.

This is an independent project. It is not connected with LimeSurvey GmbH, 1EdTech or the makers of the learning platforms named here. LTI is a trademark of 1EdTech Consortium, Inc.
