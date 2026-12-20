<?php

use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Utils\InputUtils;

require SystemURLs::getDocumentRoot() . '/Include/Header.php';

/** @var array<int, array{name:string, present:int, sick:int, away:int, reasons:string[]}> $summary */
/** @var DateTimeImmutable $from */
/** @var DateTimeImmutable $to */

$qs = http_build_query(['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]);
?>

<div class="row mb-3">
    <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0">
                <li class="breadcrumb-item">
                    <a href="<?= SystemURLs::getRootPath() ?>/people/dashboard"><i class="fa-solid fa-home"></i></a>
                </li>
                <li class="breadcrumb-item">
                    <a href="<?= SystemURLs::getRootPath() ?>/plugins/employee-attendance/dashboard"><?= dgettext('employee-attendance', 'Employee Attendance') ?></a>
                </li>
                <li class="breadcrumb-item active"><?= gettext('Monthly Report') ?></li>
            </ol>
        </nav>
        <a class="btn btn-outline-primary btn-sm" href="<?= SystemURLs::getRootPath() ?>/plugins/employee-attendance/report?<?= $qs ?>&format=csv">
            <i class="fa-solid fa-download me-1"></i><?= gettext('Export CSV') ?>
        </a>
    </div>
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

<div class="alert alert-info">
    <?= dgettext('employee-attendance', 'Only entries an administrator has approved count here. This is the raw attendance basis for payroll — calculating any pay deduction itself still happens outside ChurchCRM.') ?>
</div>

<div class="card">
    <div class="card-body">
        <?php if ($summary === []): ?>
        <p class="text-body-secondary"><?= dgettext('employee-attendance', 'No employees configured, or no approved entries in this date range yet.') ?></p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-vcenter">
                <thead>
                    <tr>
                        <th><?= gettext('Name') ?></th>
                        <th class="text-center"><?= dgettext('employee-attendance', 'Present') ?></th>
                        <th class="text-center"><?= dgettext('employee-attendance', 'Sick') ?></th>
                        <th class="text-center"><?= dgettext('employee-attendance', 'Away') ?></th>
                        <th><?= dgettext('employee-attendance', 'Reasons noted') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($summary as $row): ?>
                    <tr>
                        <td><?= InputUtils::escapeHTML($row['name']) ?></td>
                        <td class="text-center"><?= (int) $row['present'] ?></td>
                        <td class="text-center <?= $row['sick'] > 1 ? 'text-danger fw-bold' : '' ?>"><?= (int) $row['sick'] ?></td>
                        <td class="text-center"><?= (int) $row['away'] ?></td>
                        <td class="small text-body-secondary"><?= InputUtils::escapeHTML(implode('; ', $row['reasons'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
require SystemURLs::getDocumentRoot() . '/Include/Footer.php';
