# Administrators of LimeSurvey

## Before you start

- LimeSurvey must be reachable with **https**. LTI 1.3 does not work without it.
- If LimeSurvey is behind a proxy, set `publicurl` in `application/config/config.php` to its public address.
- The clock of the server must be correct. A difference of more than a minute can stop every launch.
- The platform and LimeSurvey must be able to reach each other over the network.

You need the global permission to change settings.

![The page LTI 1.3](images/administration.png)

## Connect a platform automatically

Platforms with *Dynamic Registration* exchange their settings by themselves, for example Moodle and ILIAS.

1. Open **LTI 1.3** in the main menu of LimeSurvey.
2. Choose **Create registration address** and copy the address. It is shown once, works once and is valid for 24 hours. Treat it like a password.
3. Paste it on the platform. See [platforms](platforms.md).
4. The platform shows a page of LimeSurvey. Check the two addresses on it and confirm.

If the platform names itself with a different address than its settings page has, it stays switched off. Open it under **LTI 1.3**, check every address and tick **Active**. Otherwise anybody with a registration address could connect a server under the name of a known platform.

## Connect a platform by hand

1. Copy the values under **Addresses for the learning platform** to the platform.
2. The platform then shows its own values. In LimeSurvey choose **Add platform** and enter them:

| LimeSurvey | Common names on platforms |
| :--- | :--- |
| Issuer (platform ID) | Platform ID, Issuer |
| Client ID | Client ID |
| Authentication request address | Authentication request URL, OIDC authorization URL |
| Access token address | Access token URL, Token URL |
| Public key set address | Public keyset URL, JWKS URL |
| Deployment IDs | Deployment ID |

3. Save, open the platform again and choose **Test connection**. A few platforms, for example OpenOLAT, create their key only at the first launch. Open an activity once and repeat the test.

## Deployments

A deployment is one place on the platform where the tool was installed. A new one is not accepted by itself: the first launch is refused and the deployment appears as **Waiting for approval**. Approve it on the page of the platform.

## Block direct access to the files (recommended)

Nobody needs to open the files of the plugin in a browser. They contain no secrets and do nothing on their own, but you can block them. Adjust the start of the path if LimeSurvey is in a subfolder.

Apache, in the configuration of the site:

```
<LocationMatch "^/(upload/)?plugins/Lti1p3Tool/">
    Require all denied
</LocationMatch>
```

nginx:

```
location ~ ^/(upload/)?plugins/Lti1p3Tool/ { deny all; }
```

The addresses for the platform start differently and are not affected.

## Platforms in the internal network

LimeSurvey does not send requests to internal addresses, so that nobody can use it to reach your internal systems. If your platform has an internal address (10.x, 172.16.x to 172.31.x, 192.168.x), switch on **Allow learning platforms in the internal network** in the settings of the plugin. This applies to all platforms. LimeSurvey may then send requests into your internal network. Loopback and link-local addresses and known cloud metadata services stay blocked.

If LimeSurvey uses an outgoing proxy, the proxy looks up host names again. Block internal targets on the proxy as well.

## Scheduled task

Results are sent as soon as somebody finishes. The scheduled task repeats failed deliveries, sends held results when an anonymous survey closes and deletes old data. Run it every five minutes with the user of the web server:

```
*/5 * * * * php /path/to/limesurvey/application/commands/console.php plugin cron --interval=5
```

Without it, **Send waiting results now** on the page LTI 1.3 does the delivery by hand, but the held results of closed anonymous surveys are not released.

More commands:

```
php application/commands/console.php plugin index --target=Lti1p3Tool --function=status
php application/commands/console.php plugin index --target=Lti1p3Tool --function=send
```

## Signing key

The plugin creates its key by itself and stores it encrypted. **Replace key** creates a new one. The old public key stays available for seven days so that platforms can change over.

If somebody may have got hold of the key, choose **Replace and withdraw key at once**. Platforms may still accept the old key until they read the key set again. How long that takes depends on the platform.

The data of the plugin is encrypted with the key of LimeSurvey in `application/config/security.php`. **Back up this file together with the database.** If it is lost, connected platforms keep working with a new signing key, but waiting results are lost and learners are no longer recognised: they could take part a second time.

## Update

Upload the new zip file under **Configuration > Plugins**. Platforms, settings and waiting results are kept. Read the [changelog](../CHANGELOG.md) first.

## Remove

Deactivating the plugin keeps all data. **Uninstalling it in LimeSurvey keeps the tables too, including the encrypted keys and the accounts of learners.** To delete them and the settings of the plugin, run this command first, while the plugin is still active:

```
php application/commands/console.php plugin index --target=Lti1p3Tool --function=uninstall --option=confirm
```

Then deactivate and uninstall the plugin at once, without opening its pages. Surveys, participants and answers stay in LimeSurvey.

## When something does not work

The learner sees a short code. **LTI 1.3 > Recent problems** lists refused requests and failed results of the last 14 days with details.

LimeSurvey 6 also writes them to `tmp/runtime/plugin.log`. LimeSurvey 7 does this only if you add a log route in the section `components` of `application/config/config.php`:

```php
'log' => array(
    'routes' => array(
        'plugin' => array(
            'class' => 'CFileLogRoute',
            'levels' => 'info, warning, error',
            'categories' => 'plugin.*',
            'logFile' => 'plugin.log',
        ),
    ),
),
```

| Code | Meaning | What to do |
| :--- | :--- | :--- |
| `unknown_platform` | Issuer or client ID do not match, or the platform is switched off | Compare both values, check **Active** |
| `deployment_not_approved` | New deployment | Approve it on the page of the platform |
| `keyset_unreachable` | LimeSurvey cannot read the keys of the platform. After a failure it waits ten seconds before it tries again | **Test connection**; firewall, internal network, certificate |
| `unknown_key`, `invalid_token` | The signature does not fit | Check the public key set address |
| `wrong_issuer`, `wrong_audience`, `wrong_nonce`, `wrong_version` | The platform sent values for something else | Compare issuer and client ID; the platform must use LTI 1.3 |
| `expired_token` | The launch is too old or in the future | Check the clocks of both servers |
| `expired_login`, `expired_page`, `open_from_course` | The page was open too long, or was reloaded or saved as a bookmark | Open the activity again from the course |
| `invalid_login`, `login_refused`, `unsupported_message` | The platform sent an incomplete or unknown request, or refused the login | Check the login and launch addresses on the platform |
| `browser_mismatch` | The browser blocked the cookie | Open the activity in a new window |
| `survey_not_available` | The survey is not open for this platform | [Survey owners](survey-owners.md) |
| `survey_not_ready` | The survey is not active or has no participant list | Activate the survey |
| `no_survey_chosen` | The activity does not say which survey to open | Choose a survey or set `survey=<number>` |
| `anonymous_launch` | The platform did not say who the learner is | Check the privacy settings of the tool on the platform |
| `mentor`, `no_permission` | The role in the course does not allow this | Check the role |
| `no_links_accepted` | The platform asked for something else than a link | Use the survey list of an activity |
| `expired_registration`, `registration_failed` | The registration address was used or is too old, or the platform refused | Create a new address, see **Recent problems** |
| `server_error` | Unexpected error | See **Recent problems**, then [report it](https://github.com/nexterday/limesurvey-lti1p3/issues/new/choose) |
