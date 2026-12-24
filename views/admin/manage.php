<?php

/**
 * This file is part of the LTI 1.3 tool for LimeSurvey.
 *
 * @author    Nexterday <https://github.com/nexterday>
 * @copyright 2026 Nexterday
 * @license   GPL-3.0-or-later, see the file LICENSE
 */

defined('BASEPATH') || exit;

/** @var Lti1p3Tool $plugin */
$t = static fn (string $text): string => $plugin->gT($text);
$e = static fn (string|int $text): string => CHtml::encode((string) $text);
$open = static fn (string $action, array $fields = []): string => CHtml::beginForm($url([]), 'post', ['class' => 'd-inline'])
    . CHtml::hiddenField('action', $action, ['id' => false])
    . implode('', array_map(static fn (string $name, string $value): string => CHtml::hiddenField($name, $value, ['id' => false]), array_keys($fields), $fields));
$fields = [
    'name' => [$t('Name'), ''],
    'issuer' => [$t('Issuer (platform ID)'), ''],
    'client_id' => [$t('Client ID'), ''],
    'auth_login_url' => [$t('Authentication request address'), 'https://'],
    'auth_token_url' => [$t('Access token address'), 'https://'],
    'jwks_url' => [$t('Public key set address'), 'https://'],
    'auth_audience' => [$t('Audience for access tokens (optional)'), ''],
];
?>
<div class="container-fluid pt-4" id="lti1p3">
<h1 class="h3">LTI 1.3</h1>
<?php foreach (['success' => 'success', 'error' => 'danger'] as $flash => $class) :
    if (App()->user->hasFlash($flash)) : ?>
<div class="alert alert-<?= $class ?>" role="alert"><?= App()->user->getFlash($flash) ?></div>
    <?php endif;
endforeach; ?>
<?php if ($registration !== '') : ?>
<div class="alert alert-info">
<p><strong><?= $t('Registration address') ?></strong></p>
<p><?= $t('Copy this address into the automatic registration of your learning platform. It works once and for 24 hours. Treat it like a password.') ?></p>
<input class="form-control" id="registration-address" type="text" readonly value="<?= $e($registration) ?>" aria-label="<?= $t('Registration address') ?>">
</div>
<?php endif; ?>
<?php if ($edit !== null) : ?>
<h2 class="h4"><?= $edit->id === null ? $t('Add platform') : $e($edit->name) ?></h2>
    <?php $row = $edit->toRow(); ?>
    <?= $open('save', ['platform' => (string) $edit->id]) ?>
    <?php foreach ($fields as $name => [$label, $placeholder]) : ?>
<div class="mb-3"><label class="form-label" for="lti-<?= $name ?>"><?= $label ?></label>
<input class="form-control" id="lti-<?= $name ?>" name="<?= $name ?>" type="text" maxlength="2000" placeholder="<?= $placeholder ?>" value="<?= $e($row[$name]) ?>"></div>
    <?php endforeach; ?>
    <?php if ($edit->id === null) : ?>
<div class="mb-3"><label class="form-label" for="lti-deployments"><?= $t('Deployment IDs, one per line') ?></label>
<textarea class="form-control" id="lti-deployments" name="deployments" rows="2"></textarea></div>
    <?php endif; ?>
<div class="mb-3 form-check"><input class="form-check-input" type="checkbox" id="lti-enabled" name="enabled" value="1"<?= $edit->enabled ? ' checked' : '' ?>>
<label class="form-check-label" for="lti-enabled"><?= $t('Active') ?></label></div>
<button class="btn btn-primary" type="submit"><?= $t('Save') ?></button>
<a class="btn btn-outline-secondary" href="<?= $e($url([])) ?>"><?= $t('Back') ?></a>
</form>
    <?php if ($edit->id !== null) :
        $id = ['platform' => (string) $edit->id]; ?>
        <?= $open('test', $id) ?><button class="btn btn-outline-secondary" type="submit"><?= $t('Test connection') ?></button></form>
<h3 class="h5 mt-4"><?= $t('Deployments') ?></h3>
<p><?= $t('A deployment is one place on the platform where the tool was installed. Only approved deployments can open surveys.') ?></p>
<table class="table"><thead><tr><th><?= $t('Deployment ID') ?></th><th><?= $t('State') ?></th><th><?= $t('Action') ?></th></tr></thead><tbody>
        <?php foreach ($deployments as $deployment) :
            $target = $id + ['deployment' => (string) $deployment['id']]; ?>
<tr><td><code><?= $e($deployment['deployment_id']) ?></code></td>
<td><?= $deployment['enabled'] ? $t('Approved') : '<strong>' . $t('Waiting for approval') . '</strong>' ?></td>
<td><?= $open($deployment['enabled'] ? 'disable_deployment' : 'enable_deployment', $target) ?>
<button class="btn btn-sm btn-outline-secondary" type="submit"><?= $deployment['enabled'] ? $t('Block') : $t('Approve') ?></button></form>
            <?= $open('delete_deployment', $target) ?><button class="btn btn-sm btn-outline-danger" type="submit"><?= $t('Delete') ?></button></form></td></tr>
        <?php endforeach; ?>
</tbody></table>
        <?= $open('add_deployment', $id) ?>
<label for="lti-deployment"><?= $t('Deployment ID') ?></label>
<input id="lti-deployment" name="deployment_id" type="text" maxlength="255" required>
<button class="btn btn-sm btn-outline-secondary" type="submit"><?= $t('Add') ?></button></form>
<h3 class="h5 mt-4"><?= $t('Delete platform') ?></h3>
<p><?= $t('Surveys can no longer be opened from this platform and waiting results are lost. Participants and answers in LimeSurvey stay.') ?></p>
        <?= $open('delete', $id) ?>
<label><input type="checkbox" required> <?= $t('I understand') ?></label>
<button class="btn btn-sm btn-danger" type="submit"><?= $t('Delete platform') ?></button></form>
    <?php endif; ?>
<?php else : ?>
<p>
<a class="btn btn-primary" href="<?= $e($url(['new' => '1'])) ?>"><?= $t('Add platform') ?></a>
    <?= $open('registration') ?><button class="btn btn-outline-secondary" type="submit"><?= $t('Create registration address') ?></button></form>
</p>
<table class="table"><thead><tr><th><?= $t('Name') ?></th><th><?= $t('Issuer (platform ID)') ?></th><th><?= $t('Deployments') ?></th><th><?= $t('State') ?></th></tr></thead><tbody>
    <?php foreach ($platforms as $entry) :
        $platform = $entry['platform']; ?>
<tr><td><a href="<?= $e($url(['platform' => (string) $platform->id])) ?>"><?= $e($platform->name) ?></a></td><td><?= $e($platform->issuer) ?></td>
<td><?= $e($entry['total']) ?><?php if ($entry['pending'] > 0) :
    ?> <span class="badge bg-warning text-dark"><?= $e($entry['pending']) ?> <?= $t('waiting for approval') ?></span><?php
    endif; ?></td>
<td><?= $platform->enabled ? $t('Active') : $t('Switched off') ?></td></tr>
    <?php endforeach; ?>
    <?php if ($platforms === []) :
        ?><tr><td colspan="4"><?= $t('No platform is connected yet.') ?></td></tr><?php
    endif; ?>
</tbody></table>
<h2 class="h4 mt-4"><?= $t('Addresses for the learning platform') ?></h2>
<table class="table"><tbody>
    <?php foreach ($addresses as $label => $address) : ?>
<tr><th scope="row"><?= $e($label) ?></th><td><code><?= $e($address) ?></code></td></tr>
    <?php endforeach; ?>
</tbody></table>
    <?php if (!str_starts_with((string) reset($addresses), 'https://')) :
        ?><p class="alert alert-danger"><?= $t('LTI 1.3 needs https. Set the public address of LimeSurvey (publicurl) to an https address.') ?></p><?php
    endif; ?>
<h2 class="h4 mt-4"><?= $t('Results') ?></h2>
<p><?= $t('Waiting') ?>: <?= $e($outbox['waiting']) ?> · <?= $t('Held back for anonymity') ?>: <?= $e($outbox['held']) ?> · <?= $t('Not accepted') ?>: <?= $e($outbox['failed']) ?></p>
    <?= $open('send') ?><button class="btn btn-outline-secondary" type="submit"><?= $t('Send waiting results now') ?></button></form>
    <?php if ($errors !== []) : ?>
<table class="table"><thead><tr><th scope="col"><?= $t('Last error of results') ?></th><th scope="col"><?= $t('Results') ?></th></tr></thead><tbody>
        <?php foreach ($errors as $message => $amount) : ?>
<tr><td><?= $e($message) ?></td><td><?= $e($amount) ?></td></tr>
        <?php endforeach; ?>
</tbody></table>
    <?php endif; ?>
<h2 class="h4 mt-4"><?= $t('Recent problems') ?></h2>
    <?php if ($problems === []) : ?>
<p><?= $t('No problems were recorded in the last 14 days.') ?></p>
    <?php else : ?>
<p><?= $t('Refused requests and failed results of the last 14 days. Requests can also come from strangers.') ?></p>
<table class="table"><thead><tr><th scope="col"><?= $t('Last time') ?></th><th scope="col"><?= $t('Amount') ?></th><th scope="col"><?= $t('Problem') ?></th></tr></thead><tbody>
        <?php foreach ($problems as $problem) : ?>
<tr><td><?= $e(date('Y-m-d H:i', $problem['time'])) ?></td><td><?= $e($problem['amount']) ?></td><td><?= $e($problem['message']) ?></td></tr>
        <?php endforeach; ?>
</tbody></table>
        <?= $open('forget_problems') ?><button class="btn btn-outline-secondary" type="submit"><?= $t('Empty list') ?></button></form>
    <?php endif; ?>
<h2 class="h4 mt-4"><?= $t('Signing key') ?></h2>
<p><?= $t('A replaced key stays public for seven days, so that platforms can change over. If the key may have become known to others, withdraw it at once instead. Launches can then fail for a short time.') ?></p>
    <?= $open('rotate') ?><button class="btn btn-outline-secondary" type="submit"><?= $t('Replace key') ?></button></form>
    <?= $open('withdraw') ?><button class="btn btn-outline-danger" type="submit"><?= $t('Replace and withdraw key at once') ?></button></form>
<?php endif; ?>
</div>
