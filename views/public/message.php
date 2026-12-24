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
<p><?= $e($data['text']) ?></p>
<?php if (($data['return'] ?? '') !== '') : ?>
<p><a class="button" href="<?= $e($data['return']) ?>"><?= $e($t('Back to the course')) ?></a></p>
<?php endif; ?>
<?php if (isset($data['code'])) : ?>
<p class="soft"><?= $e($t('Code for support:')) ?> <?= $e($data['code']) ?></p>
<?php endif; ?>
