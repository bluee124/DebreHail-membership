<?php

use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Utils\InputUtils;

require SystemURLs::getDocumentRoot() . '/Include/Header.php';

/** @var \ChurchCRM\model\ChurchCRM\Group[] $groups */
/** @var \ChurchCRM\model\ChurchCRM\EventType[] $eventTypes */
/** @var int|null $selectedGroupId */
/** @var int[] $selectedTypeIds */
?>

<div class="row mb-3">
    <div class="col-12">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="<?= SystemURLs::getRootPath() ?>/people/dashboard"><i class="fa-solid fa-home"></i></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= SystemURLs::getRootPath() ?>/plugins/employee-attendance/dashboard"><?= dgettext('employee-attendance', 'Employee Attendance') ?></a>
                </li>
                <li class="breadcrumb-item active"><?= gettext('Settings') ?></li>
            </ol>
        </nav>
    </div>
</div>

<?php if (($_GET['saved'] ?? '') === '1'): ?>
<div class="alert alert-success"><?= gettext('Settings saved.') ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h3 class="card-title"><?= dgettext('employee-attendance', 'Who counts as staff, and which services count') ?></h3>
    </div>
    <div class="card-body">
        <form method="post" action="<?= SystemURLs::getRootPath() ?>/plugins/employee-attendance/settings">
            <div class="mb-4">
                <label for="groupId" class="form-label"><?= dgettext('employee-attendance', 'Which group is "employees"?') ?></label>
                <select name="groupId" id="groupId" class="form-select" required>
                    <option value=""><?= gettext('Choose a group') ?>…</option>
                    <?php foreach ($groups as $group): ?>
                    <option value="<?= (int) $group->getId() ?>"<?= $selectedGroupId === (int) $group->getId() ? ' selected' : '' ?>>
                        <?= InputUtils::escapeHTML($group->getName()) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
                <small class="form-text text-body-secondary">
                    <?= dgettext('employee-attendance', 'Create a group (e.g. "Staff") under Groups and add every priest, deacon and paid staff member to it, then pick it here.') ?>
                </small>
            </div>

            <div class="mb-4">
                <label class="form-label"><?= dgettext('employee-attendance', 'Which event types count as a tracked service?') ?></label>
                <div class="form-text text-body-secondary mb-2">
                    <?= dgettext('employee-attendance', 'Check every event type that should count — not just Sunday. An occasional weekday or Saturday service counts the same way as long as its event type is checked here.') ?>
                </div>
                <?php foreach ($eventTypes as $eventType): ?>
                <label class="form-check">
                    <input class="form-check-input" type="checkbox" name="eventTypeIds[]"
                           value="<?= (int) $eventType->getId() ?>"
                           <?= in_array((int) $eventType->getId(), $selectedTypeIds, true) ? 'checked' : '' ?>>
                    <span class="form-check-label"><?= InputUtils::escapeHTML($eventType->getName()) ?></span>
                </label>
                <?php endforeach; ?>
            </div>

            <button type="submit" class="btn btn-primary"><?= gettext('Save') ?></button>
        </form>
    </div>
</div>

<?php
require SystemURLs::getDocumentRoot() . '/Include/Footer.php';
