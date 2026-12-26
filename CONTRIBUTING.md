# Contributing

Reports about platforms are the most useful contribution, also if everything works. For larger changes please open an issue first.

## Development environment

You need Docker with Compose, `openssl` and, for translations, `msgfmt`.

```
docker run --rm -v "$PWD:/app" -w /app composer:2 install --ignore-platform-reqs
bin/test-env up
bin/ls-exec ls7 php /plugin/tests/Support/setup.php
bin/ls-exec ls6 php /plugin/tests/Support/setup.php
```

This starts LimeSurvey 7 with MariaDB and LimeSurvey 6 with PostgreSQL, a proxy with test certificates and a small simulated platform. It uses throwaway passwords. Do not make it reachable from outside.

LimeSurvey 7 is at `http://127.0.0.1:8107` and LimeSurvey 6 at `http://127.0.0.1:8106`. Both send you to addresses ending in `.test`, which only exist inside the environment.

## Checks

```
bin/check                        # coding style, static analysis, known security problems
bin/scan                         # Semgrep and Gitleaks
bin/test unit ls7
bin/test integration ls7
bin/test integration ls6
bin/test integration ls7 --filter testDeepLinking
```

All of them must pass on both versions. Tests must fail without your change. The [test plan](docs/TEST_PLAN.md) lists what to try by hand.

## Layout

| Folder | Content |
| :--- | :--- |
| `Lti1p3Tool.php` | connection to the events of LimeSurvey |
| `src/Protocol` | launches, key sets, registration, deep linking, notices |
| `src/Service` | grade and participant services of the platform |
| `src/Survey` | surveys, participants, waiting results; only `SurveyGateway` touches the models of LimeSurvey |
| `src/Security` | encryption, hashes, keys, allowed addresses |
| `src/Web`, `views` | requests and pages |
| `tests` | unit tests, integration tests, simulated platform |

## Rules

- Never store or log anything that connects a person with an answer of an anonymous survey.
- Never log tokens, names or user IDs.
- Text from a platform is untrusted: check it, limit its length and escape it.
- Every text for people goes through the translation. Add the German text to `locale/de/de.po` and run `bin/build-translations`.
- Update the guides and the changelog together with the code.

## Releases

Change the version in `config.xml` and `CHANGELOG.md`, merge, then push the tag `v<version>`. The workflow tests again, builds the zip file and publishes the release.
