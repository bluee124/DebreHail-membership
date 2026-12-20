<?php

namespace ChurchCRM\Plugins\EmployeeAttendance;

use ChurchCRM\Authorization\Scope;
use ChurchCRM\model\ChurchCRM\EventQuery;
use ChurchCRM\model\ChurchCRM\EventTypeQuery;
use ChurchCRM\model\ChurchCRM\GroupQuery;
use ChurchCRM\model\ChurchCRM\Person;
use ChurchCRM\model\ChurchCRM\Person2group2roleP2g2rQuery;
use ChurchCRM\model\ChurchCRM\PersonQuery;
use ChurchCRM\Plugin\AbstractPlugin;
use ChurchCRM\Portal\Permissions\CallbackPortalRule;
use ChurchCRM\Portal\Permissions\PortalRuleGrant;
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Propel;

/**
 * Tracks service attendance for a configured group of people (e.g. clergy and
 * paid staff) across a configured set of event types — not hardcoded to
 * Sunday, so an occasional midweek service counts the same way.
 *
 * Status per person per event: present / sick / away, with a free-text
 * reason. Every row also carries a `state` (pending / approved) and a
 * `source` (admin / self) so a future member-portal self-report can slot in
 * without a schema change: only `approved` rows count toward the monthly
 * report used as the payroll basis.
 */
class EmployeeAttendancePlugin extends AbstractPlugin
{
    public const TABLE = 'plugin_employee_attendance';

    public const STATUS_PRESENT = 'present';
    public const STATUS_SICK = 'sick';
    public const STATUS_AWAY = 'away';
    public const STATUSES = [self::STATUS_PRESENT, self::STATUS_SICK, self::STATUS_AWAY];

    public const SOURCE_ADMIN = 'admin';
    public const SOURCE_SELF = 'self';

    public const STATE_PENDING = 'pending';
    public const STATE_APPROVED = 'approved';

    /** Portal capability: self-check-in / self-reported absence, scoped to the configured employee group. */
    public const SELFCHECKIN = 'plugin.employee-attendance.selfcheckin';

    private static ?EmployeeAttendancePlugin $instance = null;

    public function __construct(string $basePath = '')
    {
        parent::__construct($basePath);
        self::$instance = $this;
    }

    public static function getInstance(): ?EmployeeAttendancePlugin
    {
        return self::$instance;
    }

    public function getId(): string
    {
        return 'employee-attendance';
    }

    public function getName(): string
    {
        return dgettext('employee-attendance', 'Employee Attendance');
    }

    public function getDescription(): string
    {
        return dgettext('employee-attendance', 'Tracks staff/clergy service attendance (present, sick, away, with a reason) as a payroll basis.');
    }

    public function boot(): void
    {
        // No hooks: this plugin keeps its own independent record set rather
        // than reacting to the general congregation check-in flow.
    }

    /**
     * Creates the plugin's own table on first activation. Safe to run again
     * on every activation (IF NOT EXISTS) — e.g. after a disable/re-enable.
     */
    public function activate(): void
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
            `id` INT NOT NULL AUTO_INCREMENT,
            `event_id` INT NOT NULL,
            `person_id` INT NOT NULL,
            `status` VARCHAR(10) NOT NULL,
            `reason` TEXT NULL,
            `source` VARCHAR(10) NOT NULL DEFAULT \'' . self::SOURCE_ADMIN . '\',
            `state` VARCHAR(10) NOT NULL DEFAULT \'' . self::STATE_APPROVED . '\',
            `recorded_by` INT NULL,
            `recorded_at` DATETIME NOT NULL,
            `approved_by` INT NULL,
            `approved_at` DATETIME NULL,
            PRIMARY KEY (`id`),
            UNIQUE KEY `event_person` (`event_id`, `person_id`),
            KEY `person_idx` (`person_id`),
            KEY `state_idx` (`state`)
        ) ENGINE=InnoDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;';

        Propel::getConnection()->exec($sql);

        parent::activate();
    }

    public function uninstall(): void
    {
        // Keep the data on disk even if the plugin is removed from the admin
        // UI — payroll history should never silently disappear. An admin who
        // really wants it gone can drop the table by hand.
        parent::uninstall();
    }

    public function isConfigured(): bool
    {
        return $this->getEmployeeGroupId() !== null && $this->getTrackedEventTypeIds() !== [];
    }

    public function getConfigurationError(): ?string
    {
        if ($this->getEmployeeGroupId() === null) {
            return dgettext('employee-attendance', 'Choose which group counts as "employees" on the settings page.');
        }
        if ($this->getTrackedEventTypeIds() === []) {
            return dgettext('employee-attendance', 'Choose at least one event type to track on the settings page.');
        }

        return null;
    }

    public function getSettingsUrl(): ?string
    {
        return 'plugins/employee-attendance/settings';
    }

    public function getMenuItems(): array
    {
        return [
            [
                'parent' => 'admin',
                'label' => dgettext('employee-attendance', 'Employee Attendance'),
                'url' => 'plugins/employee-attendance/dashboard',
                'icon' => 'fa-solid fa-user-clock',
                'permission' => 'bAdmin',
            ],
        ];
    }

    /**
     * Grants {@see self::SELFCHECKIN} on the configured employee group's scope
     * to every living person who is a member of that group — evaluated live,
     * so adding or removing someone from the group takes effect immediately.
     */
    public function getPortalRules(): array
    {
        return [
            new CallbackPortalRule('plugin.employee-attendance.group-members', function (Person $person): array {
                $groupId = $this->getEmployeeGroupId();
                if ($groupId === null) {
                    return [];
                }

                $isMember = Person2group2roleP2g2rQuery::create()
                    ->filterByGroupId($groupId)
                    ->filterByPersonId((int) $person->getId())
                    ->count() > 0;

                if (!$isMember) {
                    return [];
                }

                return [new PortalRuleGrant(self::SELFCHECKIN, Scope::group($groupId), dgettext('employee-attendance', 'Member of the employee attendance group'))];
            }),
        ];
    }

    public function getPortalNavItems(): array
    {
        return [
            [
                'id' => 'employee-attendance-self-checkin',
                'label' => dgettext('employee-attendance', 'My Attendance'),
                'url' => '/portal/plugins/employee-attendance/self-checkin',
                'icon' => 'fa-solid fa-user-check',
                'capability' => self::SELFCHECKIN,
            ],
        ];
    }

    // =========================================================================
    // Settings: which group is "employees", which event types count
    // =========================================================================

    public function getEmployeeGroupId(): ?int
    {
        $value = $this->getConfigValue('employeeGroupId');

        return $value === '' ? null : (int) $value;
    }

    public function setEmployeeGroupId(int $groupId): void
    {
        $this->setConfigValue('employeeGroupId', (string) $groupId);
    }

    /** @return int[] */
    public function getTrackedEventTypeIds(): array
    {
        $value = $this->getConfigValue('trackedEventTypeIds');
        if ($value === '') {
            return [];
        }

        return array_values(array_filter(array_map('intval', explode(',', $value))));
    }

    /** @param int[] $eventTypeIds */
    public function setTrackedEventTypeIds(array $eventTypeIds): void
    {
        $this->setConfigValue('trackedEventTypeIds', implode(',', array_map('intval', $eventTypeIds)));
    }

    /**
     * Every active group, for the settings page's picker.
     *
     * @return \ChurchCRM\model\ChurchCRM\Group[]|\Propel\Runtime\Collection\ObjectCollection
     */
    public function getAllGroups()
    {
        return GroupQuery::create()->filterByActive(true)->orderByName()->find();
    }

    /**
     * Every active event type, for the settings page's picker.
     *
     * @return \ChurchCRM\model\ChurchCRM\EventType[]|\Propel\Runtime\Collection\ObjectCollection
     */
    public function getAllEventTypes()
    {
        return EventTypeQuery::create()->filterByActive(true)->orderByName()->find();
    }

    // =========================================================================
    // Data the dashboard and report pages read
    // =========================================================================

    /**
     * The configured "employees" — id + full name, alphabetical. An
     * unconfigured plugin (no group chosen yet) returns an empty list rather
     * than throwing, so the dashboard can show a friendly prompt instead.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function getEmployees(): array
    {
        $groupId = $this->getEmployeeGroupId();
        if ($groupId === null) {
            return [];
        }

        $memberships = Person2group2roleP2g2rQuery::create()
            ->filterByGroupId($groupId)
            ->find();

        $people = [];
        foreach ($memberships as $membership) {
            $person = PersonQuery::create()->findOneById($membership->getPersonId());
            if ($person === null || !$person->isLiving()) {
                continue;
            }
            $people[] = ['id' => (int) $person->getId(), 'name' => $person->getFullName()];
        }

        usort($people, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $people;
    }

    /**
     * Qualifying events (any of the tracked event types, any weekday) whose
     * start falls within [$from, $to], earliest first.
     *
     * @return \ChurchCRM\model\ChurchCRM\Event[]
     */
    public function getTrackedEvents(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $typeIds = $this->getTrackedEventTypeIds();
        if ($typeIds === []) {
            return [];
        }

        return iterator_to_array(EventQuery::create()
            ->filterByType($typeIds, Criteria::IN)
            ->filterByInActive(1, Criteria::NOT_EQUAL)
            ->filterByStart($from, Criteria::GREATER_EQUAL)
            ->filterByStart($to, Criteria::LESS_EQUAL)
            ->orderByStart()
            ->find(), false);
    }

    /**
     * Existing rows for one event, keyed by person id, for pre-filling the form
     * and for showing the admin which rows are a member's self-report still
     * waiting on approval.
     *
     * @return array<int, array{status: string, reason: string, state: string, source: string}>
     */
    public function getRecordsForEvent(int $eventId): array
    {
        $rows = Propel::getConnection()->prepare(
            'SELECT person_id, status, reason, state, source FROM `' . self::TABLE . '` WHERE event_id = :eventId'
        );
        $rows->bindValue(':eventId', $eventId, \PDO::PARAM_INT);
        $rows->execute();

        $result = [];
        foreach ($rows->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $result[(int) $row['person_id']] = [
                'status' => (string) $row['status'],
                'reason' => (string) ($row['reason'] ?? ''),
                'state' => (string) $row['state'],
                'source' => (string) $row['source'],
            ];
        }

        return $result;
    }

    /**
     * One person's existing row for one event, for pre-filling their own
     * self-check-in form. Null when they have not reported anything yet.
     *
     * @return array{status: string, reason: string, state: string, source: string}|null
     */
    public function getRecordForPersonAndEvent(int $eventId, int $personId): ?array
    {
        $stmt = Propel::getConnection()->prepare(
            'SELECT status, reason, state, source FROM `' . self::TABLE . '` WHERE event_id = :eventId AND person_id = :personId'
        );
        $stmt->bindValue(':eventId', $eventId, \PDO::PARAM_INT);
        $stmt->bindValue(':personId', $personId, \PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        return [
            'status' => (string) $row['status'],
            'reason' => (string) ($row['reason'] ?? ''),
            'state' => (string) $row['state'],
            'source' => (string) $row['source'],
        ];
    }

    /**
     * True when $eventId is one of the currently tracked event types (and not
     * inactive) — guards the self-check-in POST route against an arbitrary
     * event id, since that route has no admin behind it to catch a mistake.
     */
    public function isTrackedEvent(int $eventId): bool
    {
        $typeIds = $this->getTrackedEventTypeIds();
        if ($typeIds === []) {
            return false;
        }

        return EventQuery::create()
            ->filterById($eventId)
            ->filterByType($typeIds, Criteria::IN)
            ->filterByInActive(1, Criteria::NOT_EQUAL)
            ->count() > 0;
    }

    /**
     * A member's own self-check-in or self-reported absence. Always lands as
     * `pending`, source `self`, with any previous approval cleared — even a
     * correction to an already-approved row must be re-reviewed before it
     * counts again, so a member can never put money on their own say-so.
     */
    public function saveSelfEntry(int $eventId, int $personId, string $status, string $reason): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            return;
        }

        $now = date('Y-m-d H:i:s');
        $stmt = Propel::getConnection()->prepare(
            'INSERT INTO `' . self::TABLE . '`
                (event_id, person_id, status, reason, source, state, recorded_by, recorded_at, approved_by, approved_at)
             VALUES (:eventId, :personId, :status, :reason, :source, :state, :recordedBy, :recordedAt, NULL, NULL)
             ON DUPLICATE KEY UPDATE
                status = VALUES(status),
                reason = VALUES(reason),
                source = VALUES(source),
                state = VALUES(state),
                recorded_by = VALUES(recorded_by),
                recorded_at = VALUES(recorded_at),
                approved_by = NULL,
                approved_at = NULL'
        );
        $stmt->bindValue(':eventId', $eventId, \PDO::PARAM_INT);
        $stmt->bindValue(':personId', $personId, \PDO::PARAM_INT);
        $stmt->bindValue(':status', $status);
        $stmt->bindValue(':reason', $reason);
        $stmt->bindValue(':source', self::SOURCE_SELF);
        $stmt->bindValue(':state', self::STATE_PENDING);
        $stmt->bindValue(':recordedBy', $personId, \PDO::PARAM_INT);
        $stmt->bindValue(':recordedAt', $now);
        $stmt->execute();
    }

    /**
     * Saves one admin's entries for one event in a single pass. Entered by an
     * administrator, so every row is recorded already-approved — there is
     * nothing to review for this source (member self-report is a later,
     * separate path that lands as `pending`).
     *
     * @param array<int, array{status: string, reason: string}> $entries keyed by person id
     */
    public function saveAdminEntries(int $eventId, array $entries, int $recordedByPersonId): void
    {
        $now = date('Y-m-d H:i:s');
        $con = Propel::getConnection();

        $stmt = $con->prepare(
            'INSERT INTO `' . self::TABLE . '`
                (event_id, person_id, status, reason, source, state, recorded_by, recorded_at, approved_by, approved_at)
             VALUES (:eventId, :personId, :status, :reason, :source, :state, :recordedBy, :recordedAt, :approvedBy, :approvedAt)
             ON DUPLICATE KEY UPDATE
                status = VALUES(status),
                reason = VALUES(reason),
                source = VALUES(source),
                state = VALUES(state),
                recorded_by = VALUES(recorded_by),
                recorded_at = VALUES(recorded_at),
                approved_by = VALUES(approved_by),
                approved_at = VALUES(approved_at)'
        );

        foreach ($entries as $personId => $entry) {
            $status = $entry['status'] ?? '';
            if (!in_array($status, self::STATUSES, true)) {
                continue; // nothing chosen for this person this time — leave any existing row untouched
            }
            $stmt->bindValue(':eventId', $eventId, \PDO::PARAM_INT);
            $stmt->bindValue(':personId', (int) $personId, \PDO::PARAM_INT);
            $stmt->bindValue(':status', $status);
            $stmt->bindValue(':reason', (string) ($entry['reason'] ?? ''));
            $stmt->bindValue(':source', self::SOURCE_ADMIN);
            $stmt->bindValue(':state', self::STATE_APPROVED);
            $stmt->bindValue(':recordedBy', $recordedByPersonId, \PDO::PARAM_INT);
            $stmt->bindValue(':recordedAt', $now);
            $stmt->bindValue(':approvedBy', $recordedByPersonId, \PDO::PARAM_INT);
            $stmt->bindValue(':approvedAt', $now);
            $stmt->execute();
        }
    }

    /**
     * Per-employee counts of approved present/sick/away rows among the
     * tracked events whose start falls in [$from, $to] — the payroll basis.
     *
     * @return array<int, array{name: string, present: int, sick: int, away: int, reasons: string[]}>
     */
    public function getMonthlySummary(\DateTimeInterface $from, \DateTimeInterface $to): array
    {
        $events = $this->getTrackedEvents($from, $to);
        $eventIds = array_map(static fn ($e) => (int) $e->getId(), $events);

        $summary = [];
        foreach ($this->getEmployees() as $employee) {
            $summary[$employee['id']] = [
                'name' => $employee['name'],
                'present' => 0,
                'sick' => 0,
                'away' => 0,
                'reasons' => [],
            ];
        }

        if ($eventIds === []) {
            return $summary;
        }

        $placeholders = implode(',', array_fill(0, count($eventIds), '?'));
        $stmt = Propel::getConnection()->prepare(
            'SELECT person_id, status, reason FROM `' . self::TABLE . "`
             WHERE state = ? AND event_id IN ($placeholders)"
        );
        $stmt->execute(array_merge([self::STATE_APPROVED], $eventIds));

        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $personId = (int) $row['person_id'];
            if (!isset($summary[$personId])) {
                continue; // no longer in the employee group, but history is kept
            }
            $status = (string) $row['status'];
            if (in_array($status, self::STATUSES, true)) {
                $summary[$personId][$status]++;
            }
            $reason = trim((string) ($row['reason'] ?? ''));
            if ($reason !== '') {
                $summary[$personId]['reasons'][] = $reason;
            }
        }

        return $summary;
    }
}
