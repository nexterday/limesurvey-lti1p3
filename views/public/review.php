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
<?php if (!$data['anonymous']) : ?>
<p><strong><?= $e($data['completed'] ? $t('This person has completed the survey.') : $t('This person has not completed the survey.')) ?></strong></p>
<?php endif; ?>
<?php if ($data['anonymous']) : ?>
<p class="note"><?= $e($t('This survey is anonymous. Answers are stored without a link to the person.')) ?></p>
<?php elseif (!$data['show'] && $data['completed']) : ?>
<p class="note"><?= $e($t('The owner of the survey has not opened the answers for the learning platform.')) ?></p>
<?php elseif ($data['answers'] !== []) : ?>
<h2><?= $e($t('Answers')) ?></h2>
<dl class="answers">
    <?php foreach ($data['answers'] as $answer) : ?>
<dt><?= $e($answer['question']) ?></dt><dd><?= $e($answer['answer'] !== '' ? $answer['answer'] : '–') ?></dd>
    <?php endforeach; ?>
</dl>
<?php endif; ?>
<?php if ($data['return'] !== '') : ?>
<p><a class="button plain" href="<?= $e($data['return']) ?>"><?= $e($t('Back to the course')) ?></a></p>
<?php endif; ?>
