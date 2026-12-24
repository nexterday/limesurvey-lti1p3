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
<p role="status"><?= $e($t('One moment please.')) ?></p>
<form id="form" method="post" action="<?= $e($data['action']) ?>" data-state="<?= $e($data['state']) ?>" data-target="<?= $e($data['target']) ?>" data-origin="<?= $e($data['origin']) ?>">
<input type="hidden" name="state" value="<?= $e($data['state']) ?>">
<input type="hidden" name="id_token" value="<?= $e($data['jwt']) ?>">
<input type="hidden" name="lti_storage_asked" value="1">
<input type="hidden" name="lti_storage_value" id="value" value="">
<button class="button plain" type="submit"><?= $e($t('Continue')) ?></button>
</form>
<script nonce="<?= $e($nonce) ?>">
(function () {
    var form = document.getElementById('form'), data = form.dataset, done = false;
    function send() { if (!done) { done = true; form.submit(); } }
    var parent = window.opener || (window.parent !== window ? window.parent : null), target = parent;
    try { if (parent && data.target !== '_parent') { target = parent.frames[data.target] || parent; } } catch (error) { target = parent; }
    if (!target) { send(); return; }
    var id = 'get-' + data.state;
    window.addEventListener('message', function (event) {
        if (event.origin === data.origin && event.data && event.data.message_id === id) {
            document.getElementById('value').value = typeof event.data.value === 'string' ? event.data.value : '';
            send();
        }
    });
    target.postMessage({subject: 'lti.get_data', message_id: id, key: 'lti1p3_' + data.state}, data.origin);
    window.setTimeout(send, 3000);
}());
</script>
