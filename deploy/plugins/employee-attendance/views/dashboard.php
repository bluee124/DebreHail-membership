<?php

use ChurchCRM\dto\SystemConfig;
use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Plugins\EmployeeAttendance\EmployeeAttendancePlugin;
use ChurchCRM\Utils\InputUtils;

require SystemURLs::getDocumentRoot() . '/Include/Header.php';

/** @var EmployeeAttendancePlugin $plugin */
/** @var array<int, array{id:int, name:string}> $employees */
/** @var array<int, array{id:int, title:string, start:\DateTimeInterface, records: array}> $events */
/** @var string[] $statuses */
/** @var DateTimeImmutable $from */
/** @var DateTimeImmutable $to */

$statusLabels = [
    EmployeeAttendancePlugin::STATUS_PRESENT => dgettext('employee-attendance', 'Present'),
    EmployeeAttendancePlugin::STATUS_SICK => dgettext('employee-attendance', 'Sick'),
    EmployeeAttendancePlugin::STATUS_AWAY => dgettext('employee-attendance', 'Away'),
];
$dateFormat = SystemConfig::getValue('sDateTimeFormat');
$qs = http_build_query(['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]);
?>

<div class="row mb-3">
    <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="<?= SystemURLs::getRootPath() ?>/people/dashboard"><i class="fa-solid fa-home"></i></a>
                </li>
                <li class="breadcrumb-item active"><?= dgettext('employee-attendance', 'Employee Attendance') ?></li>
            </ol>
        </nav>
        <div>
            <a class="btn btn-outline-secondary btn-sm" href="<?= SystemURLs::getRootPath() ?>/plugins/employee-attendance/settings">
                <i class="fa-solid fa-gear me-1"></i><?= gettext('Settings') ?>
            </a>
            <a class="btn btn-outline-primary btn-sm" href="<?= SystemURLs::getRootPath() ?>/plugins/employee-attendance/report?<?= $qs ?>">
                <i class="fa-solid fa-file-lines me-1"></i><?= dgettext('employee-attendance', 'Monthly Report') ?>
            </a>
        </div>
    </div>
</div>

<?php if (!$plugin->isConfigured()): ?>
<div class="alert alert-warning">
    <?= InputUtils::escapeHTML((string) $plugin->getConfigurationError()) ?>
    <a href="<?= SystemURLs::getRootPath() ?>/plugins/employee-attendance/settings"><?= gettext('Go to settings') ?></a>
</div>
<?php else: ?>

<div class="alert alert-info">
    <?= dgettext('employee-attendance', 'Rows marked "Self-reported — pending" were submitted by the employee in the Member Portal. Saving the form as-is approves everything currently shown; change a status or reason first if it needs correcting.') ?>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="get" class="row g-2 align-items-end">
            <div class="col-auto">
                <label for="from" class="form-label"><?= gettext('From') ?></label>
                <input type="date" id="from" name="from" class="form-control" value="<?= $from->format('Y-m-d') ?>">
            </div>
            <div class="col-auto">
                <label for="to" class="form-label"><?= gettext('To') ?></label>
                <input type="date" id="to" name="to" class="form-control" value="<?= $to->format('Y-m-d') ?>">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-outline-primary"><?= gettext('Show') ?></button>
            </div>
        </form>
    </div>
</div>

<?php if ($employees === []): ?>
<div class="alert alert-info"><?= dgettext('employee-attendance', 'The configured group has no living members yet. Add people to it under Groups.') ?></div>
<?php elseif ($events === []): ?>
<div class="alert alert-info"><?= dgettext('employee-attendance', 'No tracked-type events fall in this date range. Create the service as an event first (Events → Add Recurring Event, or a one-off event for a midweek service), then come back here.') ?></div>
<?php endif; ?>

<?php foreach ($events as $event): ?>
<div class="card mb-3">
    <div class="card-header">
        <h3 class="card-title">
            <?= InputUtils::escapeHTML($event['title']) ?>
            <span class="text-body-secondary fs-5">— <?= InputUtils::escapeHTML(date_format($event['start'], $dateFormat)) ?></span>
        </h3>
    </div>
    <div class="card-body">
        <form method="post" action="<?= SystemURLs::getRootPath() ?>/plugins/employee-attendance/dashboard/<?= $event['id'] ?>?<?= $qs ?>">
            <div class="table-responsive">
                <table class="table table-vcenter">
                    <thead>
                        <tr>
                            <th><?= gettext('Name') ?></th>
                            <th style="width: 220px"><?= gettext('Status') ?></th>
                            <th><?= dgettext('employee-attendance', 'Reason (optional)') ?></th>
                            <th style="width: 160px"><?= dgettext('employee-attendance', 'Source') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employees as $employee): ?>
                        <?php $existing = $event['records'][$employee['id']] ?? null; ?>
                        <tr>
                            <td><?= InputUtils::escapeHTML($employee['name']) ?></td>
                            <td>
                                <select name="status[<?= $employee['id'] ?>]" class="form-select form-select-sm">
                                    <option value=""><?= gettext('Not set') ?></option>
                                    <?php foreach ($statuses as $status): ?>
                                    <option value="<?= $status ?>"<?= ($existing['status'] ?? '') === $status ? ' selected' : '' ?>>
                                        <?= InputUtils::escapeHTML($statusLabels[$status]) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <input type="text" name="reason[<?= $employee['id'] ?>]" class="form-control form-control-sm"
                                       value="<?= InputUtils::escapeAttribute($existing['reason'] ?? '') ?>"
                                       placeholder="<?= InputUtils::escapeAttribute(dgettext('employee-attendance', 'e.g. flu, pre-approved leave')) ?>">
                            </td>
                            <td>
                                <?php if ($existing !== null && $existing['source'] === 'self'): ?>
                                    <?php if ($existing['state'] === 'pending'): ?>
                                    <span class="badge bg-warning text-dark"><?= dgettext('employee-attendance', 'Self-reported — pending') ?></span>
                                    <?php else: ?>
                                    <span class="badge bg-success"><?= dgettext('employee-attendance', 'Self-reported — approved') ?></span>
                                    <?php endif; ?>
                                <?php elseif ($existing !== null): ?>
                                    <span class="badge bg-secondary"><?= dgettext('employee-attendance', 'Admin entry') ?></span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <button type="submit" class="btn btn-primary"><?= gettext('Save') ?></button>
        </form>
    </div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php
require SystemURLs::getDocumentRoot() . '/Include/Footer.php';
