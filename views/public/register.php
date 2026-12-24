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
<p><?= $e($t('This platform wants to open surveys of this LimeSurvey installation. Continue only if you recognise both addresses.')) ?></p>
<dl>
<dt><?= $e($t('Platform')) ?></dt><dd><?= $e($data['issuer']) ?></dd>
<dt><?= $e($t('Server')) ?></dt><dd><?= $e($data['server']) ?></dd>
</dl>
<form method="post" action="<?= $e($data['action']) ?>">
<input type="hidden" name="ticket" value="<?= $e($data['ticket']) ?>">
<input type="hidden" name="openid_configuration" value="<?= $e($data['configuration']) ?>">
<input type="hidden" name="registration_token" value="<?= $e($data['token']) ?>">
<div class="row"><button class="button" type="submit"><?= $e($t('Connect')) ?></button></div>
</form>
