# Learning platforms

Two ways lead to a connection: automatically with a registration address, or by hand. Both are described for LimeSurvey in the guide for [administrators](administrators.md).

How an activity finds its survey, in this order:

1. The teacher picks it in the survey list (*Deep Linking* or *content selection*).
2. The activity has the custom parameter `survey=<number of the survey>`.
3. The activity uses the address for a manual link from the settings of the survey.

Set activities to open in a **new window**.

## Moodle

Tested with Moodle 4.5 and 5.3.

1. LimeSurvey: **LTI 1.3 > Create registration address**, copy the address.
2. Moodle: **Site administration > Plugins > Activity modules > External tool > Manage tools**. Paste the address as **Tool URL** and choose **Add LTI Advantage**.
3. Confirm the page of LimeSurvey and close it.
4. Moodle shows the tool as *Pending*. Choose **Activate**.
5. In the settings of the tool, check that *Services* allow grades and, if you want to load participants, names and roles. Set the default launch container to **New window**.
6. In a course: add the activity, choose **Select content** and pick a survey.

If LimeSurvey runs on an internal address or an unusual port, allow it in Moodle under **Security > HTTP security**.

## ILIAS

Tested with ILIAS 11.8.

1. LimeSurvey: **LTI 1.3 > Create registration address**, copy the address.
2. ILIAS: add an **LTI Consumer** object and choose **Create Own Settings for Tool with Dynamic Registration**. Paste the address. In the field for parameters you can enter `survey=<number>`.
3. Confirm the page of LimeSurvey.
4. Set the object online and let it open in a new window. Learners open it with **Show Content**.

ILIAS does not switch on content selection by itself; it has not been tested with this plugin. In new windows ILIAS sends no return address, so the last page of the survey has no link back to the course. Learners close the window.

## OpenOLAT

Tested with OpenOLAT 19.1.6. LTI 1.3 must be switched on in the administration.

1. Create the tool in the administration under external tools with LTI 1.3. Copy the addresses from the page **LTI 1.3** in LimeSurvey.
2. LimeSurvey: **Add platform**, enter the values of OpenOLAT and the deployment ID.
3. In the course editor insert an **LTI page**. On **Page content** choose the tool as *LTI version*, add the attribute `survey` with the number of the survey, choose **Open in new window** and switch on **Transfer score**. Publish the course.

**Test connection** reports no usable key until the first launch, because OpenOLAT creates its key at that moment.

**Do not use "Load participants from the course" with OpenOLAT 19.1.6.** Its member list names people with a different ID than its launches. They would be entered twice, and reminders could reach people who have already answered.

## Other platforms

Register the tool by hand if the platform offers no automatic registration. Typical settings:

| Setting | Value |
| :--- | :--- |
| Target link, launch and redirect address | Launch and redirect address |
| OpenID Connect login initiation | Login address |
| Public key | Public key set (address), not a copied key |
| Deep linking / content selection | Deep linking address |
| Services | Assignment and Grade Services, Names and Role Provisioning Services |
| Privacy | The user ID is required. Name and email only if a survey needs them |

Please [tell us](https://github.com/nexterday/limesurvey-lti1p3/issues/new/choose) how it went, so that others know.
