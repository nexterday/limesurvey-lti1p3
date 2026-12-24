# Supported parts of the standard

| Specification | Support |
| :--- | :--- |
| LTI 1.3 Core, OpenID Connect third-party login | Yes. RS256, RS384, RS512, ES256, ES384; keys from the key set of the platform |
| LTI Security Framework, access tokens with `private_key_jwt` | Yes |
| Deep Linking 2.0 | Yes. One or several surveys, grade item, dates, new window |
| Assignment and Grade Services 2.0 | Yes. Scores, creation of a missing grade item, reading results |
| Names and Role Provisioning Services 2.0 | Yes. Paging, filter by activity |
| Course Groups Service | Reading group names for attributes |
| Dynamic Registration 1.0 | Yes |
| Submission Review | Yes |
| Platform storage (`lti.put_data`, `lti.get_data`) for browsers without third-party cookies | Yes |
| Platform Notification Service | Subscribes to and accepts `LtiContextCopyNotice`; a copied activity works without further steps |
| Migration from LTI 1.1 | Yes, with signature check |
| Roles | Learner, Instructor and its sub-roles, Administrator, Mentor (without access to the survey) |

Not included, because surveys have no use for it: Proctoring, Asset Processor, End User License Agreement messages, Data Privacy Launch.

Not supported: LTI 1.0 and 1.1 launches, launches without a user ID, key pairs copied by hand instead of a key set address.

The plugin has not been certified by 1EdTech.
