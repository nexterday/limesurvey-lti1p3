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
<form id="form" method="post" action="<?= $e($data['action']) ?>">
<input type="hidden" name="JWT" value="<?= $e($data['jwt']) ?>">
<button class="button" type="submit"><?= $e($t('Continue')) ?></button>
</form>
<script nonce="<?= $e($nonce) ?>">document.getElementById('form').submit();</script>
