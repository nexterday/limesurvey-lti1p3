<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

defined('BASEPATH') || exit;

$survey = $data['survey'];
$outbox = $data['outbox'];
$button = static function (string $action, string $label, bool $main = false, string $target = '') use ($data, $e): void {
    ?>
<form method="post" action="<?= $e($data['action']) ?>"<?= $target !== '' ? ' target="' . $e($target) . '"' : '' ?>>
<input type="hidden" name="ticket" value="<?= $e($data['ticket']) ?>">
<button class="button<?= $main ? '' : ' plain' ?>" type="submit" name="action" value="<?= $e($action) ?>"><?= $e($label) ?></button>
</form>
    <?php
};
?>
<?php if ($data['notice'] !== '') :
    ?><p class="note" role="status"><?= $e($data['notice']) ?></p><?php
endif; ?>
<?php if ($data['problem'] !== '') :
    ?><p class="bad" role="alert"><?= $e($data['problem']) ?></p><?php
endif; ?>
<?php if (!$survey->isReady()) : ?>
<p class="bad"><?= $e($t('Learners cannot open this survey yet. Its owner has to activate it in LimeSurvey and create a participant list.')) ?></p>
<?php endif; ?>
<p class="soft"><?= $e($t('This page is only visible to teachers. Learners go directly to the survey.')) ?></p>
<dl>
<dt><?= $e($t('Participants')) ?></dt><dd><?= $e($data['progress']['total']) ?></dd>
<dt><?= $e($t('Completed')) ?></dt><dd><?= $e($data['group'] === 1 ? $data['progress']['completed'] : ($data['progress']['completed'] === 0 ? sprintf($t('fewer than %d'), $data['group']) : sprintf($t('at least %d'), $data['progress']['completed']))) ?></dd>
<?php if ($data['recorded'] !== null) :
    ?><dt><?= $e($t('Results in the grade book')) ?></dt><dd><?= $e($data['recorded']) ?></dd><?php
endif; ?>
<?php if ($outbox['waiting'] > 0) :
    ?><dt><?= $e($t('Results waiting')) ?></dt><dd><?= $e($outbox['waiting']) ?></dd><?php
endif; ?>
<?php if ($outbox['failed'] > 0) :
    ?><dt><?= $e($t('Results not accepted by the platform')) ?></dt><dd><?= $e($outbox['failed']) ?></dd><?php
endif; ?>
</dl>
<?php if ($survey->anonymous) : ?>
<p class="note"><?= $e($t('This survey is anonymous. Answers are stored without a link to the person.')) ?>
    <?= $e(sprintf($t('Results are sent in groups of at least %d people, or when the survey closes.'), $survey->options->anonymousGroup)) ?></p>
<?php endif; ?>
<?php if (!$data['canGrade'] && $survey->options->gradeFor($survey->anonymous) !== 'none') : ?>
<p class="note"><?= $e($t('This activity does not accept results. Switch on grading for the activity if you want to see who has completed the survey.')) ?></p>
<?php endif; ?>
<div class="row">
<?php
if ($data['canParticipate']) {
    $button('participate', $t('Take part myself'), true, '_blank');
}
if ($data['canLoad']) {
    $button('load', $t('Load participants from the course'));
}
if ($outbox['failed'] > 0 || $outbox['waiting'] > 0) {
    $button('retry', $t('Send results again'));
}
?>
</div>
