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
<p><a class="button plain" id="go" href="<?= $e($data['redirect']) ?>"><?= $e($t('Continue')) ?></a></p>
<div id="data" hidden data-state="<?= $e($data['state']) ?>" data-secret="<?= $e($data['secret']) ?>" data-target="<?= $e($data['target']) ?>" data-origin="<?= $e($data['origin']) ?>"></div>
<script nonce="<?= $e($nonce) ?>">
(function () {
    var data = document.getElementById('data').dataset, done = false;
    function go() { if (!done) { done = true; window.location.replace(document.getElementById('go').href); } }
    var parent = window.opener || (window.parent !== window ? window.parent : null), target = parent;
    try { if (parent && data.target !== '_parent') { target = parent.frames[data.target] || parent; } } catch (error) { target = parent; }
    if (!target) { go(); return; }
    var id = 'put-' + data.state;
    window.addEventListener('message', function (event) {
        if (event.origin === data.origin && event.data && event.data.message_id === id) { go(); }
    });
    target.postMessage({subject: 'lti.put_data', message_id: id, key: 'lti1p3_' + data.state, value: data.secret}, data.origin);
    window.setTimeout(go, 1500);
}());
</script>
