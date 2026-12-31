# LTI 1.3 tool for LimeSurvey

Opens LimeSurvey surveys from a course in Moodle and other learning platforms.

Teachers choose a survey in their course. Learners open it with one click and need no second login. The grade book can then record who has
taken part. The connection uses LTI 1.3, the common standard for linking learning tools, so the plugin is not tied to one platform.

It is a young project and has not been used by many people yet. [Deutsche Anleitung](docs/de/README.md)

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/figure-1-dark.svg"><img src="docs/images/figure-1-light.svg" width="100%" alt="Figure 1. Five steps between learner, learning platform and LimeSurvey. The learner opens the activity, the learning platform sends a signed message to LimeSurvey, LimeSurvey shows the survey, the learner answers, and the result returns to the grade book of the platform."></picture>

*Figure 1. The learner logs in once, on the learning platform. The result returns to the grade book.*

## Design

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/table-design-dark.svg"><img src="docs/images/table-design-light.svg" width="100%" alt="Design decisions. The plugin follows the open standard only, so it works without code for one platform; each platform still needs a test. No names are stored by default, because surveys rarely need them; reminders by email must be switched on. Results of anonymous surveys are held back, because a single result could reveal a person; the grade book is updated later. Surveys open in a new window, because browsers restrict pages inside other pages; the survey is not part of the course page."></picture>

For an anonymous survey, the platform learns only that somebody took part. Results wait until five people have finished, or another number you
set. **When the survey closes, the remaining results are sent, even for a very small group.** Read [where this protection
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

## Operation

Requires LimeSurvey 6 or 7 and PHP 8.1 or later with curl, json, mbstring, openssl and sodium.

1. Download `Lti1p3Tool-<version>.zip` from the [releases](https://github.com/nexterday/limesurvey-lti1p3/releases). The source archive does not
   work, because a required library is missing there.
2. In LimeSurvey, open **Configuration > Plugins**, choose **Upload & install**, and activate the plugin.
3. [Connect your learning platform](docs/administrators.md).
4. [Open a survey for it](docs/survey-owners.md).

Further reading: [platforms](docs/platforms.md), [use by teachers](docs/teachers.md), [privacy](docs/privacy.md), [changes](CHANGELOG.md),
[contributing](CONTRIBUTING.md). Please report security problems [privately](SECURITY.md).

## Colophon

| Checks on `main` | Current release | LimeSurvey | Licence |
|:--|:--|:--|:--|
| [![Result of the latest checks](https://img.shields.io/github/actions/workflow/status/nexterday/limesurvey-lti1p3/ci.yml?branch=main&style=flat-square&label=&color=57534c)](https://github.com/nexterday/limesurvey-lti1p3/actions/workflows/ci.yml) | [![Latest release](https://img.shields.io/github/v/release/nexterday/limesurvey-lti1p3?include_prereleases&style=flat-square&label=&color=57534c)](https://github.com/nexterday/limesurvey-lti1p3/releases) | 6 and 7 | [GNU GPL v3 or later](LICENSE) |

Copyright (C) 2026 [Nexterday](https://github.com/nexterday), author and maintainer. The plugin comes without any warranty.

This is an independent project. It is not connected with LimeSurvey GmbH, 1EdTech or the makers of the learning platforms named here. LTI is a trademark of 1EdTech Consortium, Inc.
