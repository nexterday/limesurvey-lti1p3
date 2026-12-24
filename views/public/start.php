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
<?php if ($data['anonymous']) : ?>
<p class="note"><?= $e($t('This survey is anonymous: your answers are stored without a link to you. Your course only learns that you have taken part.')) ?></p>
<?php endif; ?>
<p><?= $e($t('The survey opens in a new window.')) ?></p>
<p><a class="button" id="open" href="<?= $e($data['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $e($t('Open survey')) ?></a></p>
<script nonce="<?= $e($nonce) ?>">
if (window.top === window.self) { window.location.replace(document.getElementById('open').href); }
</script>
