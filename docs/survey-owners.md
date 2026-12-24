# Owners of surveys

## Open a survey for learning platforms

1. Open the survey, then the plugin settings (**Plugins** in the menu of the survey) and **Settings for plugin Lti1p3Tool**.
2. Set **Open this survey from learning platforms (LTI 1.3)** to *Yes* and save. This creates a participant list. From then on only people with an access code can take part, not everybody with the address of the survey.
3. Activate the survey.

Teachers of all allowed platforms now find it in their survey list. Give them the number of the survey if their platform has no list.

![Settings of a survey](images/survey-settings.png)

If you copy or import a survey, it starts closed for platforms. Open it again in its own settings.

Points from the survey and answers in the grade book need the permission to read responses. Storing names or attributes needs the permission to update participants.

## Results

| Setting | The platform receives |
| :--- | :--- |
| Full points for taking part | the highest possible points as soon as the survey is completed |
| Points from the survey | the value of your expression, between 0 and the highest possible points |
| Nothing | no result |

For points, use an expression such as `{ASSESSMENT_CURRENT_TOTAL}` or `{sum(Q1.value, Q2.value)}`. If the expression gives no number, no result is sent and the page LTI 1.3 of the administrators says so. Test it before the course starts.

Somebody who is turned away because a quota is full has not completed the survey and gets no result.

## Taking part more than once

**A person can take part** decides whether the same survey can be answered once in every activity or once on the whole platform. **Allow taking part again after completion** opens a new, empty survey after each completion. An unfinished survey continues where the person stopped if saving is allowed in the survey.

## Anonymous surveys

> [!WARNING]
> Decide on anonymity before you activate the survey. Please read this section, small groups need care.

If the survey is anonymous in LimeSurvey:

- the platform receives "has taken part", never points,
- names, email addresses and attributes are never stored in the participant list,
- nobody can open the answers from the grade book, and teachers do not see on the page of the plugin who has completed the survey,
- results wait until the number of people you set (5 by default) has finished. They are then sent together. Teachers who try the survey do not count, and nobody counts twice in one group.

What you should do:

- Switch off **Date stamp** and **Save IP address** in the survey settings. With them, answers can be compared with other logs.
- Do not ask for details that only one person in the course has.
- Do not set the number of people to 1.
- Give few people access to both the participant list and the responses. LimeSurvey shows in the participant list which access codes have completed the survey. Whoever sees a new code appear when a certain person joins, and compares times with new responses, may find out who answered what.
- **When the survey closes, the remaining results are sent even if fewer people took part.** If only two people have answered by then, the grade book shows who they were. Do not use graded participation for very small groups.

## Names, reminders and attributes

By default the participant list contains only access codes. For invitations and reminders from LimeSurvey switch on **Store name and email address**. More details can go into participant attributes, one per line:

```
attribute_1=course_title
attribute_2=groups
attribute_3=custom.semester
```

The attributes must exist in the participant list. Store only what the evaluation needs, and tell the participants in your privacy notice.

## Answers in the grade book

With **Show the answers of a person in the grade book of the platform**, teachers of the course and the person can read the answers there, if the platform supports submission reviews. Tell the participants before you switch this on.

## Move from an LTI 1.1 plugin

People who have already taken part keep their entry if the platform sends the old account data (*LTI 1.1 migration*) and you enter the old consumer key and secret. The secret is stored encrypted and is not shown again. To delete it, empty the consumer key and save. An exported survey file (`.lss`) contains the encrypted secret.
