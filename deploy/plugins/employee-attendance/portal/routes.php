<?php

/*
 * Portal routes of the Employee Attendance plugin. ChurchCRM includes this
 * file twice: with $portalArea === 'pages' under
 * /portal/plugins/employee-attendance, and with $portalArea === 'api' under
 * /api/portal/plugins/employee-attendance. Both sit behind the portal
 * session, and every route below names its capability — only a member of
 * the configured employee group ever reaches these.
 *
 * Self-reports always land as `pending` (see EmployeeAttendancePlugin::
 * saveSelfEntry()) — an admin still has to approve them on the staff
 * dashboard before they count toward the monthly payroll report.
 */

use ChurchCRM\dto\SystemConfig;
use ChurchCRM\dto\SystemURLs;
use ChurchCRM\Plugins\EmployeeAttendance\EmployeeAttendancePlugin;
use ChurchCRM\Portal\Auth\PortalContext;
use ChurchCRM\Portal\PortalTwig;
use ChurchCRM\Utils\InputUtils;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

$plugin = EmployeeAttendancePlugin::getInstance();
if ($plugin === null) {
    return;
}

if ($portalArea === 'pages') {
    // GET /self-checkin — the last ~6 weeks of tracked services, most recent
    // first, each with whatever this person has already reported for it.
    $routes->get('/self-checkin', function (Request $request, Response $response) use ($plugin): Response {
        $personId = (int) PortalContext::principal()?->personId;

        $to = (new DateTimeImmutable('today'))->setTime(23, 59, 59);
        $from = $to->modify('-42 days')->setTime(0, 0);

        $events = array_reverse($plugin->getTrackedEvents($from, $to));
        $dateFormat = SystemConfig::getValue('sDateTimeFormat');

        $eventRows = [];
        foreach ($events as $event) {
            $eventRows[] = [
                'id' => (int) $event->getId(),
                'title' => $event->getTitle(),
                'start' => date_format($event->getStart(), $dateFormat),
                'record' => $plugin->getRecordForPersonAndEvent((int) $event->getId(), $personId),
            ];
        }

        $statusLabels = [
            EmployeeAttendancePlugin::STATUS_PRESENT => dgettext('employee-attendance', 'Present'),
            EmployeeAttendancePlugin::STATUS_SICK => dgettext('employee-attendance', 'Sick'),
            EmployeeAttendancePlugin::STATUS_AWAY => dgettext('employee-attendance', 'Away'),
        ];

        return PortalTwig::renderPluginPage($response, 'employee-attendance', 'self-checkin.html.twig', [
            'pageTitle' => dgettext('employee-attendance', 'My Attendance'),
            'events' => $eventRows,
            'statusLabels' => $statusLabels,
            'labels' => [
                'intro' => dgettext('employee-attendance', 'Check in for a service, or report that you were sick or away with a reason. A submission always needs an administrator to approve it before it counts — you can change it any time until it is approved.'),
                'empty' => dgettext('employee-attendance', 'No tracked services in the last six weeks yet.'),
                'approved' => dgettext('employee-attendance', 'Approved'),
                'pending' => dgettext('employee-attendance', 'Waiting for admin approval'),
                'status' => dgettext('employee-attendance', 'Status'),
                'reason' => dgettext('employee-attendance', 'Reason (if sick or away)'),
                'notSet' => gettext('Not set'),
                'save' => gettext('Save'),
            ],
        ], 'employee-attendance-self-checkin');
    }, EmployeeAttendancePlugin::SELFCHECKIN);

    // POST /self-checkin/{eventId} — this person's own report for one event.
    $routes->post('/self-checkin/{eventId:[0-9]+}', function (Request $request, Response $response, array $args) use ($plugin): Response {
        $eventId = (int) $args['eventId'];
        $personId = (int) PortalContext::principal()?->personId;

        if ($plugin->isTrackedEvent($eventId)) {
            $body = (array) $request->getParsedBody();
            $status = InputUtils::sanitizeText((string) ($body['status'] ?? ''));
            $reason = InputUtils::sanitizeText((string) ($body['reason'] ?? ''));

            $plugin->saveSelfEntry($eventId, $personId, $status, $reason);
        }

        return $response
            ->withStatus(302)
            ->withHeader('Location', SystemURLs::getRootPath() . '/portal/plugins/employee-attendance/self-checkin');
    }, EmployeeAttendancePlugin::SELFCHECKIN);
}
