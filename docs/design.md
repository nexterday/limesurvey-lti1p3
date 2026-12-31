# Design

## The way of a survey

<picture><source media="(prefers-color-scheme: dark)" srcset="images/figure-1-dark.svg"><img src="images/figure-1-light.svg" width="100%" alt="Figure 1. Five steps between learner, learning platform and LimeSurvey. The learner opens the activity, the learning platform sends a signed message to LimeSurvey, LimeSurvey shows the survey, the learner answers, and the result returns to the grade book of the platform."></picture>

*The learner logs in once, on the learning platform. The result returns to the grade book.*

The plugin follows the common standard LTI 1.3, so it is not tied to one platform.

## Decisions

<picture><source media="(prefers-color-scheme: dark)" srcset="images/table-design-dark.svg"><img src="images/table-design-light.svg" width="100%" alt="Design decisions. The plugin follows the open standard only, so it works without code for one platform; each platform still needs a test. No names are stored by default, because surveys rarely need them; reminders by email must be switched on. Results of anonymous surveys are held back, because a single result could reveal a person; the grade book is updated later. Surveys open in a new window, because browsers restrict pages inside other pages; the survey is not part of the course page."></picture>

For an anonymous survey, the platform learns only that somebody took part. Results wait until five people have finished, or another number you
set. When the survey closes, the remaining results are sent, even for a very small group. See [where this protection
ends](privacy.md#where-the-protection-ends).
