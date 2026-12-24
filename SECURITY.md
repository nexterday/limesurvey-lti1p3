# Security

Please report security problems privately through GitHub's [private vulnerability reporting](https://github.com/nexterday/limesurvey-lti1p3/security/advisories/new), not in public issues. This is a hobby project, so there is no promised time for an answer or a fix.

Security fixes go into the latest release only.

## Design

- Every launch needs a valid signature from a key of the platform, a fresh nonce and the browser that started it. A login works once.
- New deployments and platforms with a different address need the approval of an administrator.
- Surveys are closed for platforms until their owner opens them. Copied and imported surveys start closed again.
- Settings that pass on answers or personal data need the matching permission in LimeSurvey.
- Requests go to https addresses only, never follow redirects and never go to loopback addresses, known metadata services of clouds or, unless allowed, the internal network.
- Tickets are bound to one purpose, stored as hash values and expire.
- Keys, tokens and launch data are encrypted.
- Pages use a strict content security policy and can be framed only by the platform that opened them.

Limits are described in [Privacy](docs/privacy.md#where-the-protection-ends).
