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
<?php if ($data['surveys'] === []) : ?>
<p><?= $e($t('No survey is available. A survey appears here after its owner has activated it and opened it for learning platforms in its plugin settings.')) ?></p>
<?php endif; ?>
<form method="post" action="<?= $e($data['action']) ?>">
<input type="hidden" name="ticket" value="<?= $e($data['ticket']) ?>">
<fieldset>
<?php foreach ($data['surveys'] as $index => $survey) : ?>
<label class="choice">
<input type="<?= $data['multiple'] ? 'checkbox' : 'radio' ?>" name="survey[]" value="<?= $e($survey->id) ?>"<?= $index === 0 && !$data['multiple'] ? ' checked' : '' ?>>
<span><strong><?= $e($survey->title) ?></strong><?php if ($survey->anonymous) :
    ?> <span class="soft">(<?= $e($t('anonymous')) ?>)</span><?php
              endif; ?>
    <?php if ($survey->description !== '') :
        ?><br><span class="soft"><?= $e($survey->description) ?></span><?php
    endif; ?></span>
</label>
<?php endforeach; ?>
</fieldset>
<div class="row">
<?php if ($data['surveys'] !== []) : ?>
<button class="button" type="submit"><?= $e($t('Add to the course')) ?></button>
<?php endif; ?>
<button class="button plain" type="submit" name="cancel" value="1"><?= $e($t('Cancel')) ?></button>
</div>
</form>
