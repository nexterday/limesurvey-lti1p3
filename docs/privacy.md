# Privacy

This page describes what the plugin stores and sends. It is not legal advice.

## Data the platform sends at every launch

User ID, role, course, activity, language and the addresses of its services. Depending on its settings also name and email address. Automatic registration asks for name and email address, because some surveys need them. You can switch this off on the platform if none of yours do.

## Data the plugin stores

| Data | Purpose | Deleted |
| :--- | :--- | :--- |
| Platforms: addresses, client ID, deployment IDs | connection | when the platform is deleted |
| Signing keys, encrypted | signing requests | after replacement and a waiting time |
| Login attempts, only as hash values | protection against forged launches | unusable after minutes, deleted by the scheduled task |
| Tickets for teacher pages, with the content of the launch, encrypted | teacher page, survey list. Without name and email address, unless the survey stores them | unusable after one hour, deleted by the scheduled task |
| Recent problems, encrypted: time, amount, kind and technical details, no names or user IDs | troubleshooting | after 14 days |
| One entry per participant: random ID, keyed hash of the account, access code, user ID and service addresses (encrypted) | recognising people, sending results | with the survey; see below for anonymous surveys |
| Waiting results, encrypted | delivery | after the platform has accepted them |

Name, email address and attributes go into the participant list of LimeSurvey only if the owner of the survey has switched that on.

Encryption uses keys derived from `application/config/security.php`, with a new nonce for every value. A copy of the database alone is not enough to read this data. Whoever has both the database and that file can read it.

## Data the plugin sends to the platform

- "Completed" or points, if the survey is set up that way
- title and description of surveys that may be listed
- answers, only on the review page, only for surveys that are not anonymous and only if their owner allows it

The plugin contacts only the connected platforms. It sends no usage data to anybody.

## Anonymous surveys

LimeSurvey stores the answers of an anonymous survey without the access code. The plugin adds these measures:

- It never stores which answer belongs to whom, not even a response number.
- Only "has taken part" is sent.
- Results are held until the set number of different people has finished, then sent together in random order.
- The pages of the plugin never show the state of a single person, and teachers cannot end the waiting time.
- Participants get random numbers, so that their order cannot be compared with the order of the answers.
- Teachers cannot load the course list into the participant list.
- After delivery the user ID is deleted from the entry. For people who did not finish it is deleted once the survey has closed. A keyed hash remains, so that nobody takes part twice.

### Where the protection ends

- **Few participants.** When the survey closes, the remaining results are sent, even if fewer people took part than the group needs.
- **The answers themselves.** Free text, rare combinations or a date stamp can point to a person.
- **Access to participant list and responses in LimeSurvey.** The participant list shows which access codes have completed the survey. Somebody who sees a new code appear when a certain person joins, and compares times with new responses, may be able to connect them.
- **Full access to the server.** Somebody who can read the database, `security.php`, log files, backups or the internals of the database, and compares times, may be able to connect a person with answers. Web server logs contain access codes and times. Keep them short.
- **Several accounts.** Somebody who controls several accounts on the platform can fill a group with them.
- **Changed settings.** Owners of the survey can lower the number of people or close the survey.

Do not describe a survey as "completely anonymous" to participants. "Your answers are stored without a link to your name" is correct.

## Rights of participants

Participants can be deleted in the participant list of LimeSurvey. The entry of the plugin is removed when the person opens the survey again or when the survey is deleted. Answers of anonymous surveys cannot be assigned, so they cannot be deleted for a single person.
