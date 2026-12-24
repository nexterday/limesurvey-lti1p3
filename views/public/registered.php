<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

defined('BASEPATH') || exit;
?>
<p><?= $e($t('The platform is connected.')) ?></p>
<?php if (!$data['enabled']) : ?>
<p class="bad"><?= $e($t('The platform uses a different address than its settings page. For safety it stays switched off until an administrator of LimeSurvey checks it on the page LTI 1.3 and switches it on.')) ?></p>
<?php endif; ?>
<?php if (!$data['deployment']) : ?>
<p class="note"><?= $e($t('The platform did not send a deployment ID. After the first launch, approve the deployment in LimeSurvey on the page LTI 1.3.')) ?></p>
<?php endif; ?>
<p><button class="button" id="close" type="button" data-origin="<?= $e($data['origin']) ?>"><?= $e($t('Close')) ?></button></p>
<script nonce="<?= $e($nonce) ?>">
document.getElementById('close').addEventListener('click', function () {
    (window.opener || window.parent).postMessage({subject: 'org.imsglobal.lti.close'}, this.dataset.origin);
});
</script>
