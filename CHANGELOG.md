# Changelog

This project follows [Semantic Versioning](https://semver.org).

## 1.0.2 - 2026-12-26

- **Send waiting results now** sends every waiting result at once. After an outage it left out those whose next attempt was planned for later, and said "Sent: 0"
- The test environment waits until both LimeSurvey installations answer
- Test plan

## 1.0.1 - 2026-12-24

- Author, copyright and licence are stated in every source file and in the README. No change in behaviour

## 1.0.0 - 2026-12-24

First release.

- Launch of surveys with LTI 1.3, including browsers without third-party cookies
- Survey list for teachers (Deep Linking 2.0)
- Results for the grade book (Assignment and Grade Services 2.0), repeated after an outage
- Participants from the course (Names and Role Provisioning Services 2.0) with group names
- Automatic registration, submission review, notices about copied courses, move from LTI 1.1
- Protection of anonymous surveys: results are held until enough people have finished
- LimeSurvey 6 and 7, MariaDB and PostgreSQL, English and German
- Tested with Moodle 4.5 and 5.3, ILIAS 11.8 and OpenOLAT 19.1.6
