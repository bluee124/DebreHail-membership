<?php

use ChurchCRM\Authentication\AuthenticationManager;
use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Plugins\EmployeeAttendance\EmployeeAttendancePlugin;
use ChurchCRM\Slim\Middleware\Request\Auth\AdminRoleAuthMiddleware;
use ChurchCRM\Utils\InputUtils;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Views\PhpRenderer;

$plugin = EmployeeAttendancePlugin::getInstance();
if ($plugin === null) {
    return;
}

/** A `Y-m-d` from the query string, or the given default when absent/unparsable. */
$parseDateOrDefault = static function (?string $value, DateTimeImmutable $default): DateTimeImmutable {
    if ($value === null || $value === '') {
        return $default;
    }
    $parsed = DateTimeImmutable::createFromFormat('Y-m-d', $value);

    return $parsed !== false ? $parsed : $default;
};

$renderSummaryCsv = static function (Response $response, array $summary, DateTimeImmutable $from, DateTimeImmutable $to): Response {
    $lines = [];
    $lines[] = implode(',', [
        dgettext('employee-attendance', 'Name'),
        dgettext('employee-attendance', 'Present'),
        dgettext('employee-attendance', 'Sick'),
        dgettext('employee-attendance', 'Away'),
    ]);
    foreach ($summary as $row) {
        $lines[] = implode(',', [
            '"' . str_replace('"', '""', $row['name']) . '"',
            $row['present'],
            $row['sick'],
            $row['away'],
        ]);
    }

    $response->getBody()->write(implode("\r\n", $lines));
    $filename = 'employee-attendance-' . $from->format('Y-m-d') . '-to-' . $to->format('Y-m-d') . '.csv';

    return $response
        ->withHeader('Content-Type', 'text/csv; charset=utf-8')
        ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"');
};

// GET /plugins/employee-attendance/settings — pick the employee group and tracked event types
$app->get('/employee-attendance/settings', function (Request $request, Response $response) use ($plugin): Response {
    $renderer = new PhpRenderer(__DIR__ . '/../views/');

    return $renderer->render($response, 'settings.php', [
        'sRootPath' => SystemURLs::getRootPath(),
        'sPageTitle' => dgettext('employee-attendance', 'Employee Attendance — Settings'),
        'groups' => $plugin->getAllGroups(),
        'eventTypes' => $plugin->getAllEventTypes(),
        'selectedGroupId' => $plugin->getEmployeeGroupId(),
        'selectedTypeIds' => $plugin->getTrackedEventTypeIds(),
    ]);
})->add(AdminRoleAuthMiddleware::class);

// POST /plugins/employee-attendance/settings — save them
$app->post('/employee-attendance/settings', function (Request $request, Response $response) use ($plugin): Response {
    $body = (array) $request->getParsedBody();

    $groupId = (int) ($body['groupId'] ?? 0);
    if ($groupId > 0) {
        $plugin->setEmployeeGroupId($groupId);
    }

    $typeIds = array_map('intval', (array) ($body['eventTypeIds'] ?? []));
    $plugin->setTrackedEventTypeIds($typeIds);

    return $response->withStatus(302)->withHeader(
        'Location',
        SystemURLs::getRootPath() . '/plugins/employee-attendance/settings?saved=1'
    );
})->add(AdminRoleAuthMiddleware::class);

// GET /plugins/employee-attendance/dashboard — this month's (or a chosen range's) events to mark
$app->get('/employee-attendance/dashboard', function (Request $request, Response $response) use ($plugin, $parseDateOrDefault): Response {
    $params = $request->getQueryParams();

    $from = $parseDateOrDefault($params['from'] ?? null, (new DateTimeImmutable('first day of this month'))->setTime(0, 0));
    $to = $parseDateOrDefault($params['to'] ?? null, (new DateTimeImmutable('last day of this month'))->setTime(23, 59, 59));

    $employees = $plugin->getEmployees();
    $events = $plugin->getTrackedEvents($from, $to);

    $eventRows = [];
    foreach ($events as $event) {
        $eventRows[] = [
            'id' => (int) $event->getId(),
            'title' => $event->getTitle(),
            'start' => $event->getStart(),
            'records' => $plugin->getRecordsForEvent((int) $event->getId()),
        ];
    }

    $renderer = new PhpRenderer(__DIR__ . '/../views/');

    return $renderer->render($response, 'dashboard.php', [
        'sRootPath' => SystemURLs::getRootPath(),
        'sPageTitle' => dgettext('employee-attendance', 'Employee Attendance'),
        'plugin' => $plugin,
        'employees' => $employees,
        'events' => $eventRows,
        'statuses' => EmployeeAttendancePlugin::STATUSES,
        'from' => $from,
        'to' => $to,
    ]);
})->add(AdminRoleAuthMiddleware::class);

// POST /plugins/employee-attendance/dashboard/{eventId} — save one event's entries
$app->post('/employee-attendance/dashboard/{eventId:[0-9]+}', function (Request $request, Response $response, array $args) use ($plugin): Response {
    $eventId = (int) $args['eventId'];
    $body = (array) $request->getParsedBody();
    $statusByPerson = (array) ($body['status'] ?? []);
    $reasonByPerson = (array) ($body['reason'] ?? []);

    $entries = [];
    foreach ($statusByPerson as $personId => $status) {
        $entries[(int) $personId] = [
            'status' => InputUtils::sanitizeText((string) $status),
            'reason' => InputUtils::sanitizeText((string) ($reasonByPerson[$personId] ?? '')),
        ];
    }

    $recordedByPersonId = (int) AuthenticationManager::getCurrentUser()->getPersonId();
    $plugin->saveAdminEntries($eventId, $entries, $recordedByPersonId);

    $redirectParams = array_intersect_key($request->getQueryParams(), ['from' => true, 'to' => true]);
    $query = $redirectParams === [] ? '' : ('?' . http_build_query($redirectParams));

    return $response->withStatus(302)->withHeader(
        'Location',
        SystemURLs::getRootPath() . '/plugins/employee-attendance/dashboard' . $query
    );
})->add(AdminRoleAuthMiddleware::class);

// GET /plugins/employee-attendance/report — the monthly summary used as the payroll basis
$app->get('/employee-attendance/report', function (Request $request, Response $response) use ($plugin, $parseDateOrDefault, $renderSummaryCsv): Response {
    $params = $request->getQueryParams();

    $from = $parseDateOrDefault($params['from'] ?? null, (new DateTimeImmutable('first day of this month'))->setTime(0, 0));
    $to = $parseDateOrDefault($params['to'] ?? null, (new DateTimeImmutable('last day of this month'))->setTime(23, 59, 59));

    $summary = $plugin->getMonthlySummary($from, $to);

    if (($params['format'] ?? '') === 'csv') {
        return $renderSummaryCsv($response, $summary, $from, $to);
    }

    $renderer = new PhpRenderer(__DIR__ . '/../views/');

    return $renderer->render($response, 'report.php', [
        'sRootPath' => SystemURLs::getRootPath(),
        'sPageTitle' => dgettext('employee-attendance', 'Employee Attendance — Monthly Report'),
        'summary' => $summary,
        'from' => $from,
        'to' => $to,
    ]);
})->add(AdminRoleAuthMiddleware::class);
