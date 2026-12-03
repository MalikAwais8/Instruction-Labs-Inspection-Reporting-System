<?php

declare(strict_types=1);

/**
 * Lightweight test runner (no external dependency).
 *
 * Run with: php tests/run.php   (or: composer test)
 *
 * Every test group is a closure that receives $test, a helper object with
 * assert methods. A group throws to fail; the runner counts results and
 * exits non-zero when anything fails.
 */

require __DIR__ . '/../app/bootstrap.php';

use App\Services\AuthService;
use App\Services\SettingService;
use App\Support\Csrf;
use App\Support\Migrator;
use App\Support\Request;
use App\Support\Router;
use App\Support\Session;
use App\Support\Validator;

final class TestAssertions
{
    public int $assertions = 0;

    public function ok(bool $condition, string $message): void
    {
        $this->assertions++;

        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    public function same($expected, $actual, string $message): void
    {
        $this->assertions++;

        if ($expected !== $actual) {
            throw new RuntimeException(
                $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'
            );
        }
    }

    public function contains(string $needle, string $haystack, string $message): void
    {
        $this->assertions++;

        if (strpos($haystack, $needle) === false) {
            throw new RuntimeException($message . ' (missing "' . $needle . '")');
        }
    }
}

$test = new TestAssertions();
$failures = [];
$groups = 0;

$run = static function (string $name, callable $group) use (&$failures, &$groups, $test): void {
    $groups++;
    $before = $test->assertions;

    try {
        $group($test);
        printf("PASS  %-48s (%d assertions)\n", $name, $test->assertions - $before);
    } catch (\Throwable $e) {
        $failures[] = $name . ': ' . $e->getMessage();
        printf("FAIL  %-48s\n      %s\n", $name, $e->getMessage());
    }
};

// ---------------------------------------------------------------- routing
$run('router matches named routes and parameters', static function (TestAssertions $t): void {
    $router = new Router();
    $router->add([
        'method' => 'GET',
        'path'   => '/login',
        'name'   => 'auth.login.form',
        'action' => ['X', 'y'],
    ]);
    $router->add([
        'method' => 'GET',
        'path'   => '/admin/users/{id:\d+}',
        'name'   => 'admin.users.show',
        'action' => ['X', 'y'],
    ]);

    $match = $router->match('GET', '/login');
    $t->ok($match !== null, 'GET /login should match');
    $t->same('auth.login.form', $match['name'] ?? null, 'named route should resolve');

    $match = $router->match('GET', '/admin/users/42');
    $t->ok($match !== null, 'parameterised route should match');
    $t->same('42', $match['params']['id'] ?? null, 'route parameter should be captured');

    $t->ok($router->match('GET', '/admin/users/abc') === null, 'constraint should reject non-numeric id');

    try {
        $router->match('POST', '/login');
        $t->ok(false, 'expected an HttpException(405)');
    } catch (\App\Support\HttpException $e) {
        $t->same(405, $e->getStatusCode(), 'wrong method should be rejected with 405');
    }
});

$run('router rejects wrong method with 405', static function (TestAssertions $t): void {
    $router = new Router();
    $router->add(['method' => 'GET', 'path' => '/only-get', 'action' => ['X', 'y']]);

    try {
        $router->match('POST', '/only-get');
        $t->ok(false, 'expected an HttpException(405)');
    } catch (\App\Support\HttpException $e) {
        $t->same(405, $e->getStatusCode(), 'status should be 405');
    }
});

$run('route file exposes a valid route table', static function (TestAssertions $t): void {
    $routes = require BASE_PATH . '/routes/web.php';
    $t->ok(is_array($routes), 'routes/web.php must return an array');
    $t->ok(count($routes) > 20, 'route table should not be empty');

    $names = [];

    foreach ($routes as $route) {
        $name = (string) ($route['name'] ?? '');

        if ($name === '') {
            $t->ok(false, 'every route must be named');

            continue;
        }

        if (isset($names[$name])) {
            $t->ok(false, 'duplicate route name: ' . $name);
        }

        $names[$name] = true;

        [$class, $method] = $route['action'];
        $t->ok(class_exists($class), 'controller class missing for ' . $name . ': ' . $class);
        $t->ok(method_exists($class, $method), 'controller method missing for ' . $name . ': ' . $method);

        if (in_array('permission', (array) ($route['middleware'] ?? []), true)) {
            $t->ok(
                !empty($route['permission']) || !empty($route['any_of']),
                'permission middleware requires a permission for ' . $name
            );
        }
    }
});

// ------------------------------------------------------------- validation
$run('validator enforces required, email, max and confirmed', static function (TestAssertions $t): void {
    $v = Validator::make(
        ['email' => 'nope', 'password' => 'secret', 'password_confirmation' => 'different', 'name' => ''],
        [
            'email'              => 'required|email|max:190',
            'password'           => 'required|min:8|confirmed',
            'password_confirmation' => 'required',
            'name'               => 'required|string|max:150',
        ]
    );

    $t->ok($v->fails(), 'invalid payload should fail validation');
    $errors = $v->errors();
    $t->ok(isset($errors['email']), 'email should be reported');
    $t->ok(isset($errors['password']), 'password confirmation should be reported');
    $t->ok(isset($errors['name']), 'required name should be reported');

    $ok = Validator::make(
        ['email' => 'a.user@cust.edu.pk', 'password' => 'secret12', 'password_confirmation' => 'secret12', 'name' => 'A'],
        [
            'email'                 => 'required|email|max:190',
            'password'              => 'required|min:8|confirmed',
            'password_confirmation' => 'required',
            'name'                  => 'required|string|max:150',
        ]
    );

    $t->ok($ok->passes(), 'valid payload should pass');
});

$run('password policy requires length, case, number and symbol', static function (TestAssertions $t): void {
    $t->ok(AuthService::passwordPolicyViolations('Short1!') !== [], 'too short should fail');
    $t->ok(AuthService::passwordPolicyViolations('abcdefg1!') !== [], 'no uppercase letter should fail');
    $t->ok(AuthService::passwordPolicyViolations('ABCDEFG1!') !== [], 'no lowercase letter should fail');
    $t->ok(AuthService::passwordPolicyViolations('Abcdefghi!') !== [], 'no number should fail');
    $t->ok(AuthService::passwordPolicyViolations('Abcdefg1') !== [], 'no special character should fail');
    $t->ok(AuthService::passwordPolicyViolations('Abcdefg1 ') !== [], 'whitespace is not a special character');
    $t->ok(AuthService::passwordPolicyViolations('Abcdef1!') === [], 'an 8-character compliant password should pass');
    $t->ok(AuthService::passwordPolicyViolations('Owner@2026Lab1') === [], 'a longer compliant password should pass');
});

$run('schedule slots are ordered by next calendar date', static function (TestAssertions $t): void {
    $controller = new ReflectionClass(\App\Http\Controllers\Admin\ScheduleController::class);
    $sortOptions = $controller->getMethod('sortWeekdayOptionsByDate');
    $sortOptions->setAccessible(true);
    $sortSlots = $controller->getMethod('sortSlotsByNextDate');
    $sortSlots->setAccessible(true);

    $options = [
        1 => ['value' => 1, 'label' => 'Monday', 'next_date' => '2026-12-07'],
        2 => ['value' => 2, 'label' => 'Tuesday', 'next_date' => '2026-12-01'],
        3 => ['value' => 3, 'label' => 'Wednesday', 'next_date' => '2026-12-02'],
        4 => ['value' => 4, 'label' => 'Thursday', 'next_date' => '2026-12-03'],
        5 => ['value' => 5, 'label' => 'Friday', 'next_date' => '2026-12-04'],
        6 => ['value' => 6, 'label' => 'Saturday', 'next_date' => '2026-12-05'],
        7 => ['value' => 7, 'label' => 'Sunday', 'next_date' => '2026-12-06'],
    ];

    $sortedOptions = $sortOptions->invoke(null, $options);
    $t->same([2, 3, 4, 5, 6, 7, 1], array_keys($sortedOptions), 'weekday choices should follow calendar order');

    $slots = [
        ['id' => 42, 'weekday' => 1, 'slot_no' => 1, 'opens_at' => '09:00:00'],
        ['id' => 43, 'weekday' => 5, 'slot_no' => 2, 'opens_at' => '09:00:00'],
        ['id' => 44, 'weekday' => 2, 'slot_no' => 3, 'opens_at' => '09:00:00'],
    ];

    $sortedSlots = $sortSlots->invoke(null, $slots, $sortedOptions);
    $t->same([44, 43, 42], array_column($sortedSlots, 'id'), 'slots should follow the same date order');
});

$run('each slot closes two days later, capped at Friday', static function (TestAssertions $t): void {
    $timezone = new \DateTimeZone('Asia/Karachi');

    $cases = [
        '2026-12-07 09:00:00' => '2026-12-09 21:00:00', // Monday -> Wednesday
        '2026-12-08 09:00:00' => '2026-12-10 21:00:00', // Tuesday -> Thursday
        '2026-12-09 09:00:00' => '2026-12-11 21:00:00', // Wednesday -> Friday
        '2026-12-10 09:00:00' => '2026-12-11 21:00:00', // Thursday -> Friday (one reserve day)
        '2026-12-11 09:00:00' => '2026-12-11 21:00:00', // Friday -> same day
    ];

    foreach ($cases as $slotDay => $expectedClose) {
        $close = \App\Services\SchedulingService::slotCloseForDate(new \DateTimeImmutable($slotDay, $timezone));
        $t->same($expectedClose, $close->format('Y-m-d H:i:s'), 'close must follow the slot catch-up rule for ' . $slotDay);
        $t->same('Asia/Karachi', $close->getTimezone()->getName(), 'close must keep the schedule timezone');
    }

    $close = \App\Services\SchedulingService::slotCloseForDate(new \DateTimeImmutable('2026-12-10 09:00:00', $timezone));
    $t->same(
        '2026-12-11 16:00:00',
        $close->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        'close must convert to UTC correctly'
    );
});

$run('generation week starts on the Active from weekday', static function (TestAssertions $t): void {
    $tz = new \DateTimeZone('Asia/Karachi');
    $friday = new \DateTimeImmutable('2026-11-20 10:00:00', $tz);
    $schedule = [
        'timezone'    => 'Asia/Karachi',
        'active_from' => '2026-11-20',
        'active_to'   => '2026-11-27',
    ];

    $t->same(5, \App\Services\SchedulingService::weekStartDay($schedule), 'week must start on Friday');
    $t->same(
        1,
        \App\Services\SchedulingService::weekStartDay(['active_from' => '', 'timezone' => 'Asia/Karachi']),
        'a schedule without a start date keeps Monday-first weeks'
    );
    $t->same(
        '2026-11-20',
        \App\Services\SchedulingService::startOfWeek($friday, 5)->format('Y-m-d'),
        'a Friday-first week begins on Friday'
    );
    $t->same(
        '2026-11-16',
        \App\Services\SchedulingService::startOfWeek($friday, 1)->format('Y-m-d'),
        'a Monday-first week begins on Monday'
    );
    $t->same(
        '2026-11-20',
        \App\Services\SchedulingService::generationAnchor($schedule, $friday)->format('Y-m-d'),
        'a future Friday start must anchor on that Friday'
    );

    $week = \App\Services\SchedulingService::startOfWeek($friday, 5);
    $t->ok(
        \App\Services\SchedulingService::weekInActiveRange($week, $schedule),
        'the Friday-to-Thursday week overlaps the active range'
    );
    $t->ok(
        !\App\Services\SchedulingService::weekInActiveRange($week->modify('-7 days'), $schedule),
        'the previous Friday-to-Thursday week is excluded'
    );
    $t->ok(
        \App\Services\SchedulingService::weekInActiveRange($week->modify('+7 days'), $schedule),
        'the next week starting on Active to is included'
    );
    $t->ok(
        \App\Services\SchedulingService::weekInActiveRange($week, ['active_from' => '', 'active_to' => null]),
        'an open-ended schedule must include every week'
    );
});

$run('generation creates a period for every active slot in the week', static function (TestAssertions $t): void {
    $templateId = (int) \App\Support\Database::fetchValue('SELECT template_id FROM inspection_schedules ORDER BY id LIMIT 1');
    $lab = \App\Support\Database::fetchOne('SELECT id FROM labs ORDER BY id LIMIT 1');
    if ($templateId <= 0 || $lab === null) {
        $t->ok(true, 'generation integration check skipped (no template or lab available)');

        return;
    }

    $friday = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Karachi')))
        ->modify('monday this week')
        ->modify('+2 weeks')
        ->modify('+4 days');
    $rollback = new class extends \RuntimeException {
    };

    try {
        \App\Support\Database::transaction(static function () use ($t, $rollback, $templateId, $lab, $friday): void {
            $scheduleId = \App\Support\Database::insert(
                'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, active_to, is_active, created_at, updated_at)
                 VALUES (:name, :template_id, :timezone, \'weekly_fixed\', 1, :active_from, :active_to, 1, NOW(6), NOW(6))',
                [
                    'name'        => 'TEST mid-week generation',
                    'template_id' => $templateId,
                    'timezone'    => 'Asia/Karachi',
                    'active_from' => $friday->format('Y-m-d'),
                    'active_to'   => $friday->format('Y-m-d'),
                ]
            );

            $slotIds = [];
            foreach ([[3, 1, 'Slot 1'], [5, 2, 'Slot 2']] as [$weekday, $slotNo, $label]) {
                $slotIds[] = \App\Support\Database::insert(
                    'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
                     VALUES (:sid, :slot_no, :weekday, :label, \'07:30:00\', \'21:00:00\', 0, 1, NOW(6), NOW(6))',
                    ['sid' => $scheduleId, 'slot_no' => $slotNo, 'weekday' => $weekday, 'label' => $label]
                );
            }
            \App\Support\Database::execute(
                'INSERT INTO schedule_labs (schedule_id, lab_id, is_active, created_at, updated_at)
                 VALUES (:sid, :lab, 1, NOW(6), NOW(6))',
                ['sid' => $scheduleId, 'lab' => (int) $lab['id']]
            );

            $scheduler = new \App\Services\SchedulingService();
            $summary = [];
            $created = $scheduler->generatePeriods($scheduleId, 'current_week', $summary);

            $t->same([], $summary['skipped_past'] ?? [], 'the mid-week window must not be skipped');
            $t->same(2, $created, 'one lab across two slots must create two requirements');

            $periodRows = \App\Support\Database::fetchAll(
                'SELECT slot_id, period_label FROM inspection_periods WHERE schedule_id = :sid',
                ['sid' => $scheduleId]
            );
            $periodSlotIds = array_map('intval', array_column($periodRows, 'slot_id'));
            sort($slotIds);
            sort($periodSlotIds);
            $t->same($slotIds, $periodSlotIds, 'each slot must get its own period');

            $labels = array_values(array_column($periodRows, 'period_label'));
            $t->ok(
                in_array('Slot 2 - ' . $friday->format('Y-m-d'), $labels, true),
                'the Friday slot must use the Active from date'
            );
            $t->ok(
                in_array('Slot 1 - ' . $friday->modify('+5 days')->format('Y-m-d'), $labels, true),
                'the Wednesday slot must fall later in the Friday-start week'
            );

            $againSummary = [];
            $again = $scheduler->generatePeriods($scheduleId, 'current_week', $againSummary);
            $t->same(0, $again, 'regeneration must not duplicate requirements');
            $t->same(
                2,
                (int) \App\Support\Database::fetchValue(
                    'SELECT COUNT(*) FROM inspection_periods WHERE schedule_id = :sid',
                    ['sid' => $scheduleId]
                ),
                'regeneration must not duplicate periods'
            );

            $fridaySlotId = (int) $slotIds[1];
            $oldFridayId = (int) \App\Support\Database::fetchValue(
                'SELECT id FROM inspection_periods WHERE slot_id = :slot AND period_label LIKE :label',
                ['slot' => $fridaySlotId, 'label' => '%' . $friday->format('Y-m-d')]
            );
            \App\Support\Database::execute('UPDATE schedule_slots SET weekday = 6 WHERE id = :id', ['id' => $fridaySlotId]);
            $changedSummary = [];
            $scheduler->generatePeriods($scheduleId, 'current_week', $changedSummary);

            $t->same(
                0,
                (int) \App\Support\Database::fetchValue('SELECT COUNT(*) FROM inspection_periods WHERE id = :id', ['id' => $oldFridayId]),
                'an unsubmitted stale period must be removed on regeneration'
            );
            $t->same(1, $changedSummary['removed'] ?? null, 'the summary must report the removed stale period');
            $t->same(
                2,
                (int) \App\Support\Database::fetchValue(
                    'SELECT COUNT(*) FROM inspection_periods WHERE schedule_id = :sid AND superseded_at IS NULL',
                    ['sid' => $scheduleId]
                ),
                'reconciliation must not disturb the other slot'
            );

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    }
});

$run('generated slots get individual catch-up windows and missed status', static function (TestAssertions $t): void {
    $templateId = (int) \App\Support\Database::fetchValue('SELECT template_id FROM inspection_schedules ORDER BY id LIMIT 1');
    $lab = \App\Support\Database::fetchOne('SELECT id FROM labs ORDER BY id LIMIT 1');
    if ($templateId <= 0 || $lab === null) {
        $t->ok(true, 'slot catch-up integration check skipped (no template or lab available)');

        return;
    }

    $tz = new \DateTimeZone('Asia/Karachi');
    $monday = (new \DateTimeImmutable('now', $tz))->modify('monday this week')->modify('+3 weeks');
    $rollback = new class extends \RuntimeException {
    };

    try {
        \App\Support\Database::transaction(static function () use ($t, $rollback, $templateId, $lab, $monday, $tz): void {
            $scheduleId = \App\Support\Database::insert(
                'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, active_to, is_active, created_at, updated_at)
                 VALUES (:name, :template_id, :timezone, \'weekly_fixed\', 1, :active_from, :active_to, 1, NOW(6), NOW(6))',
                [
                    'name'        => 'TEST slot catch-up windows',
                    'template_id' => $templateId,
                    'timezone'    => 'Asia/Karachi',
                    'active_from' => $monday->format('Y-m-d'),
                    'active_to'   => $monday->modify('+6 days')->format('Y-m-d'),
                ]
            );

            $slotIds = [];
            foreach ([[1, 1, 'Slot 1'], [2, 4, 'Slot 2']] as [$slotNo, $weekday, $label]) {
                $slotIds[$slotNo] = \App\Support\Database::insert(
                    'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
                     VALUES (:sid, :slot_no, :weekday, :label, \'07:30:00\', \'21:00:00\', 0, 1, NOW(6), NOW(6))',
                    ['sid' => $scheduleId, 'slot_no' => $slotNo, 'weekday' => $weekday, 'label' => $label]
                );
            }

            \App\Support\Database::execute(
                'INSERT INTO schedule_labs (schedule_id, lab_id, is_active, created_at, updated_at)
                 VALUES (:sid, :lab, 1, NOW(6), NOW(6))',
                ['sid' => $scheduleId, 'lab' => (int) $lab['id']]
            );

            $scheduler = new \App\Services\SchedulingService();
            $summary = [];
            $scheduler->generatePeriods($scheduleId, 'current_week', $summary);

            $periods = \App\Support\Database::fetchAll(
                'SELECT s.slot_no, p.id, p.opens_at, p.closes_at
                   FROM inspection_periods p
                   JOIN schedule_slots s ON s.id = p.slot_id
                  WHERE p.schedule_id = :sid
                  ORDER BY s.slot_no ASC',
                ['sid' => $scheduleId]
            );
            $t->same(2, count($periods), 'both slots must be generated');

            $utc = new \DateTimeZone('UTC');
            $expected = [
                $monday->modify('+2 days')->setTime(21, 0, 0)->setTimezone($utc)->format('Y-m-d H:i:s'),
                $monday->modify('+4 days')->setTime(21, 0, 0)->setTimezone($utc)->format('Y-m-d H:i:s'),
            ];
            foreach ($periods as $index => $period) {
                $t->same(
                    $expected[$index],
                    substr((string) $period['closes_at'], 0, 19),
                    'slot ' . ($index + 1) . ' must use its own catch-up deadline'
                );
            }

            $firstPeriodId = (int) $periods[0]['id'];
            \App\Support\Database::execute(
                'UPDATE inspection_periods SET due_at = :due, closes_at = :closes WHERE id = :id',
                [
                    'due'    => gmdate('Y-m-d H:i:s', time() - 3600),
                    'closes' => gmdate('Y-m-d H:i:s', time() + 3600),
                    'id'     => $firstPeriodId,
                ]
            );
            \App\Services\SchedulingService::refreshRequirementStatuses();
            $status = \App\Support\Database::fetchValue(
                'SELECT status FROM inspection_requirements WHERE period_id = :id LIMIT 1',
                ['id' => $firstPeriodId]
            );
            $t->same('overdue', (string) $status, 'work past the slot deadline but inside catch-up is overdue');

            \App\Support\Database::execute(
                'UPDATE inspection_periods SET closes_at = :closes WHERE id = :id',
                ['closes' => gmdate('Y-m-d H:i:s', time() - 60), 'id' => $firstPeriodId]
            );
            \App\Services\SchedulingService::refreshRequirementStatuses();
            $status = \App\Support\Database::fetchValue(
                'SELECT status FROM inspection_requirements WHERE period_id = :id LIMIT 1',
                ['id' => $firstPeriodId]
            );
            $t->same('missed', (string) $status, 'work after its slot catch-up window closes is missed, not overdue');

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    }
});

$run('regeneration reconciles stale generated windows', static function (TestAssertions $t): void {
    $template = \App\Support\Database::fetchOne('SELECT id, version, name FROM checklist_templates ORDER BY id LIMIT 1');
    $lab = \App\Support\Database::fetchOne('SELECT id FROM labs ORDER BY id LIMIT 1');
    $user = \App\Support\Database::fetchOne('SELECT id FROM users ORDER BY id LIMIT 1');
    if ($template === null || $lab === null || $user === null) {
        $t->ok(true, 'stale window reconciliation check skipped (no template, lab, or user available)');

        return;
    }

    $friday = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Karachi')))
        ->modify('monday this week')
        ->modify('+3 weeks')
        ->modify('+4 days');
    $rollback = new class extends \RuntimeException {
    };

    try {
        \App\Support\Database::transaction(static function () use ($t, $rollback, $template, $lab, $user, $friday): void {
            $scheduleId = \App\Support\Database::insert(
                'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, active_to, is_active, created_at, updated_at)
                 VALUES (:name, :template_id, :timezone, \'weekly_fixed\', 1, :active_from, :active_to, 1, NOW(6), NOW(6))',
                [
                    'name'        => 'TEST stale window reconciliation',
                    'template_id' => (int) $template['id'],
                    'timezone'    => 'Asia/Karachi',
                    'active_from' => $friday->format('Y-m-d'),
                    'active_to'   => $friday->format('Y-m-d'),
                ]
            );

            $slotId = \App\Support\Database::insert(
                'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
                 VALUES (:sid, 1, 3, \'Slot 1\', \'07:30:00\', \'21:00:00\', 0, 1, NOW(6), NOW(6))',
                ['sid' => $scheduleId]
            );
            \App\Support\Database::execute(
                'INSERT INTO schedule_labs (schedule_id, lab_id, is_active, created_at, updated_at)
                 VALUES (:sid, :lab, 1, NOW(6), NOW(6))',
                ['sid' => $scheduleId, 'lab' => (int) $lab['id']]
            );

            $scheduler = new \App\Services\SchedulingService();
            $scheduler->generatePeriods($scheduleId, 'current_week');

            $stale = \App\Support\Database::fetchOne(
                'SELECT p.id, p.opens_at, r.id AS requirement_id
                   FROM inspection_periods p
                   JOIN inspection_requirements r ON r.period_id = p.id
                  WHERE p.schedule_id = :sid AND p.slot_id = :slot
                  LIMIT 1',
                ['sid' => $scheduleId, 'slot' => $slotId]
            );
            $t->ok($stale !== null, 'the original weekday must generate a period');

            $inspectionId = \App\Support\Database::insert(
                'INSERT INTO inspections (reference_number, requirement_id, period_id, schedule_id, slot_id, block_id, lab_id,
                                           template_id, template_version, template_name_snapshot, inspector_id, inspection_date,
                                           submitted_at, created_at, updated_at)
                 VALUES (:reference, :requirement, :period, :schedule, :slot, :block, :lab, :template, :version, :name,
                         :inspector, :date, NOW(6), NOW(6), NOW(6))',
                [
                    'reference'   => 'TEST-SUPERSEDE-' . bin2hex(random_bytes(4)),
                    'requirement' => (int) $stale['requirement_id'],
                    'period'      => (int) $stale['id'],
                    'schedule'    => $scheduleId,
                    'slot'        => $slotId,
                    'block'       => (int) \App\Support\Database::fetchValue('SELECT block_id FROM labs WHERE id = :id', ['id' => (int) $lab['id']]),
                    'lab'         => (int) $lab['id'],
                    'template'    => (int) $template['id'],
                    'version'     => (int) $template['version'],
                    'name'        => (string) $template['name'],
                    'inspector'   => (int) $user['id'],
                    'date'        => $friday->modify('+5 days')->format('Y-m-d'),
                ]
            );

            \App\Support\Database::execute(
                'UPDATE schedule_slots SET weekday = 4 WHERE id = :id',
                ['id' => $slotId]
            );
            $summary = [];
            $scheduler->generatePeriods($scheduleId, 'current_week', $summary);

            $archived = \App\Support\Database::fetchOne(
                'SELECT superseded_at, superseded_reason FROM inspection_periods WHERE id = :id',
                ['id' => (int) $stale['id']]
            );
            $t->ok(($archived['superseded_at'] ?? null) !== null, 'a stale period with inspections must be archived, not deleted');
            $t->same(1, (int) \App\Support\Database::fetchValue('SELECT COUNT(*) FROM inspections WHERE id = :id', ['id' => $inspectionId]), 'submitted inspections must be preserved');
            $t->same(1, $summary['superseded'] ?? null, 'the summary must report the archived period');

            $newPeriod = \App\Support\Database::fetchOne(
                'SELECT id FROM inspection_periods WHERE schedule_id = :sid AND slot_id = :slot AND superseded_at IS NULL AND id <> :old',
                ['sid' => $scheduleId, 'slot' => $slotId, 'old' => (int) $stale['id']]
            );
            $t->ok($newPeriod !== null, 'the changed weekday must get a new active period');
            $t->same(
                1,
                (int) \App\Support\Database::fetchValue(
                    'SELECT COUNT(*) FROM inspection_periods WHERE schedule_id = :sid AND superseded_at IS NULL',
                    ['sid' => $scheduleId]
                ),
                'the register must see only the current period'
            );

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    }
});

$run('slot edit route and methods are wired', static function (TestAssertions $t): void {
    $routes = require BASE_PATH . '/routes/web.php';
    $route = null;
    foreach ($routes as $candidate) {
        if (($candidate['name'] ?? '') === 'admin.schedules.slots.update') {
            $route = $candidate;

            break;
        }
    }

    $t->ok($route !== null, 'slot update route must exist');
    $t->same('POST', $route['method'] ?? null, 'slot update must be a POST route');
    $t->same(
        '/admin/schedules/{id:\d+}/slots/{slotId:\d+}/update',
        $route['path'] ?? null,
        'slot update path must include both IDs'
    );
    $t->ok(in_array('csrf', (array) ($route['middleware'] ?? []), true), 'slot update must require CSRF');
    $t->same('schedules.manage', $route['permission'] ?? null, 'slot update must require schedules.manage');
    $t->ok(method_exists(\App\Models\ScheduleRepository::class, 'updateSlot'), 'repository must support updateSlot()');
    $t->ok(method_exists(\App\Http\Controllers\Admin\ScheduleController::class, 'updateSlot'), 'controller must support updateSlot()');
});

$run('schedule can target all labs at once', static function (TestAssertions $t): void {
    $view = (string) file_get_contents(BASE_PATH . '/app/Views/admin/schedules/show.php');
    $js = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');

    $t->ok(method_exists(\App\Http\Controllers\Admin\ScheduleController::class, 'addLab'), 'addLab action must exist');
    $t->ok(method_exists(\App\Models\LabRepository::class, 'allSelectable'), 'lab repository must expose all selectable labs');
    $t->ok(method_exists(\App\Models\ScheduleRepository::class, 'findScheduleLabByLab'), 'schedule repository must detect existing lab links');
    $t->ok(str_contains($view, 'name="all_labs"'), 'target labs form must expose the all-labs checkbox');
    $t->ok(str_contains($view, 'data-lab-select'), 'single-lab picker must be toggleable');
    $t->ok(str_contains($js, 'data-target-all-labs'), 'client script must handle the all-labs checkbox');

    $lab = \App\Support\Database::fetchOne('SELECT id FROM labs WHERE deleted_at IS NULL ORDER BY id LIMIT 1');
    $templateId = (int) \App\Support\Database::fetchValue('SELECT template_id FROM inspection_schedules ORDER BY id LIMIT 1');
    if ($lab === null || $templateId <= 0) {
        $t->ok(true, 'bulk lab link check skipped (no lab or template available)');

        return;
    }

    $rollback = new class extends \RuntimeException {
    };

    try {
        \App\Support\Database::transaction(static function () use ($t, $rollback, $lab, $templateId): void {
            $scheduleId = \App\Support\Database::insert(
                'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, is_active, created_at, updated_at)
                 VALUES (:name, :template_id, :tz, \'weekly_fixed\', 1, CURDATE(), 1, NOW(6), NOW(6))',
                ['name' => 'TEST target all labs', 'template_id' => $templateId, 'tz' => 'Asia/Karachi']
            );
            $schedules = new \App\Models\ScheduleRepository();

            $t->ok($schedules->findScheduleLabByLab($scheduleId, (int) $lab['id']) === null, 'new schedule must not already target the lab');
            $schedules->addLab(['schedule_id' => $scheduleId, 'lab_id' => (int) $lab['id'], 'assigned_exec_id' => null]);
            $t->ok($schedules->findScheduleLabByLab($scheduleId, (int) $lab['id']) !== null, 'adding a lab must create a detectable link');
            $schedules->addLab(['schedule_id' => $scheduleId, 'lab_id' => (int) $lab['id'], 'assigned_exec_id' => null]);
            $t->same(
                1,
                (int) \App\Support\Database::fetchValue('SELECT COUNT(*) FROM schedule_labs WHERE schedule_id = :id', ['id' => $scheduleId]),
                're-adding the same lab must not duplicate the link'
            );

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    }
});

$run('timestamps display in the university timezone', static function (TestAssertions $t): void {
    \App\Support\Clock::setTimezone('Asia/Karachi');

    $t->same('07:30', format_datetime('2026-12-01 02:30:00', 'H:i'), 'opening time converts from UTC to local');
    $t->same('21:00', format_datetime('2026-12-01 16:00:00', 'H:i'), 'closing time converts from UTC to local');
    $t->same('2026-12-01 07:30', format_datetime('2026-12-01 02:30:00', 'Y-m-d H:i'), 'date and time convert together');
});

// ------------------------------------------------------------- url helpers
$run('request strips the front controller from the path', static function (TestAssertions $t): void {
    $reflection = new ReflectionClass(Request::class);
    $property = $reflection->getProperty('basePath');
    $property->setAccessible(true);

    $previous = $property->getValue();
    $property->setValue(null, '/inslab/public');
    $previousScript = $_SERVER['SCRIPT_NAME'] ?? null;
    $_SERVER['SCRIPT_NAME'] = '/inslab/public/index.php';

    try {
        $method = $reflection->getMethod('normalizePath');
        $method->setAccessible(true);

        $t->same('/login', $method->invoke(null, '/inslab/public/login'), 'base path should be stripped');
        $t->same('/login', $method->invoke(null, '/inslab/public/index.php/login'), 'index.php should be stripped');
        $t->same('/', $method->invoke(null, '/inslab/public/'), 'the app root should stay /');
    } finally {
        $property->setValue(null, $previous);

        if ($previousScript === null) {
            unset($_SERVER['SCRIPT_NAME']);
        } else {
            $_SERVER['SCRIPT_NAME'] = $previousScript;
        }
    }
});

$run('damage attachments have upload, storage and serve routes', static function (TestAssertions $t): void {
    $routes = require __DIR__ . '/../routes/web.php';

    $store = null;
    $serve = null;
    foreach ($routes as $route) {
        if (($route['name'] ?? null) === 'damage.store') {
            $store = $route;
        }
        if (($route['name'] ?? null) === 'damage.attachment') {
            $serve = $route;
        }
    }

    $t->ok(is_array($store), 'damage.store route must exist');
    $t->same('POST', $store['method'] ?? null, 'damage.store must accept POST');
    $t->ok(is_array($serve), 'damage.attachment route must exist');
    $t->same('GET', $serve['method'] ?? null, 'damage.attachment must accept GET');
    $t->ok(in_array('auth', (array) ($serve['middleware'] ?? []), true), 'attachments must require authentication');

    $controller = (string) file_get_contents(APP_PATH . '/Http/Controllers/DamageController.php');
    $createView = (string) file_get_contents(APP_PATH . '/Views/damage/create.php');
    $migration = (string) file_get_contents(__DIR__ . '/../database/migrations/0014_damage_attachments.php');

    $t->contains('20 * 1024 * 1024', $controller, '20 MB per-file limit must be enforced');
    $t->contains('getimagesize', $controller, 'uploaded files must be decoded as real images');
    $t->contains('move_uploaded_file', $controller, 'uploads must be moved with move_uploaded_file');
    $t->contains('enctype="multipart/form-data"', $createView, 'damage form must accept files');
    $t->contains('name="attachments[]"', $createView, 'damage form must submit multiple attachments');
    $t->contains('accept="image/jpeg,image/png,image/webp"', $createView, 'only allowed image MIME types');
    $t->contains('multiple', $createView, 'file input must allow multiple files');
    $t->contains('ON DELETE CASCADE', $migration, 'attachment rows must cascade with their report');
});

$run('request normalizes single and multiple file uploads', static function (TestAssertions $t): void {
    $previous = $_FILES['attachments'] ?? null;

    $_FILES['attachments'] = [
        'name'     => ['first.jpg', '', 'blocked.txt'],
        'type'     => ['image/jpeg', '', 'text/plain'],
        'tmp_name' => ['/tmp/first.jpg', '', '/tmp/blocked.txt'],
        'error'    => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE, UPLOAD_ERR_INI_SIZE],
        'size'     => [1024, 0, 99],
    ];

    try {
        $request = new Request('POST', '/damage');
        $files = $request->uploads('attachments');

        $t->same(2, count($files), 'empty file slots must be skipped');
        $t->same('first.jpg', $files[0]['name'] ?? null, 'first upload should be kept');
        $t->same(UPLOAD_ERR_OK, $files[0]['error'] ?? null, 'successful upload keeps its status');
        $t->same('blocked.txt', $files[1]['name'] ?? null, 'failed upload is returned for validation');
        $t->same(UPLOAD_ERR_INI_SIZE, $files[1]['error'] ?? null, 'upload error codes must be preserved');

        $_FILES['single'] = [
            'name'     => 'one.png',
            'type'     => 'image/png',
            'tmp_name' => '/tmp/one.png',
            'error'    => UPLOAD_ERR_OK,
            'size'     => 2048,
        ];

        $single = $request->file('single');
        $t->same('one.png', $single['name'] ?? null, 'existing single-file API keeps working');
        unset($_FILES['single']);
    } finally {
        if ($previous === null) {
            unset($_FILES['attachments']);
        } else {
            $_FILES['attachments'] = $previous;
        }
    }
});

$run('slot dropdowns and edit modals escape clipped containers', static function (TestAssertions $t): void {
    $view = (string) file_get_contents(APP_PATH . '/Views/admin/schedules/show.php');
    $javascript = (string) file_get_contents(__DIR__ . '/../public/assets/js/app.js');

    $t->contains('data-dropdown-container="body"', $view, 'slot dropdowns must request body-level menus');
    $t->contains('document.body.appendChild(menu)', $javascript, 'dropdown menus must be moved to the body');
    $t->contains("addEventListener('hidden.bs.dropdown'", $javascript, 'dropdown menus must be restored after hiding');

    $tableClose = strpos($view, '</div>', strpos($view, '<div class="table-responsive">'));
    $modalPosition = strpos($view, 'data-slot-edit-modal');

    $t->ok($tableClose !== false, 'slots table wrapper must exist');
    $t->ok($modalPosition !== false, 'slot edit modals must exist');
    $t->ok($modalPosition > $tableClose, 'slot edit modals must be outside the scrollable table container');
});

// -------------------------------------------------------------- migrations
$run('all migrations are loadable and ordered', static function (TestAssertions $t): void {
    $files = Migrator::files();
    $t->ok(count($files) >= 8, 'expected at least 8 migrations');

    foreach ($files as $file) {
        $t->ok(is_file($file), 'migration file missing: ' . $file);

        $t->ok(
            substr_count((string) file_get_contents($file), 'function down') === 1,
            'migration must implement down(): ' . basename($file)
        );
    }
});

$run('every view template referenced by layouts exists', static function (TestAssertions $t): void {
    $views = [
        'layouts/app',
        'layouts/blank',
        'auth/login',
        'auth/reauth',
        'dashboard/index',
        'dashboard/admin',
        'profile/show',
        'profile/password',
        'errors/not-found',
        'errors/forbidden',
        'errors/generic',
        'errors/csrf',
    ];

    foreach ($views as $view) {
        $file = APP_PATH . '/Views/' . str_replace('.', '/', $view) . '.php';
        $t->ok(is_file($file), 'missing view template: ' . $view);
    }
});

// ------------------------------------------------------------------ config
$run('core configuration is populated', static function (TestAssertions $t): void {
    $t->ok(config('app.name') !== null, 'app.name must be configured');
    $t->ok(config('database.connections.mysql.host') !== null, 'database host must be configured');
    $t->same('cust.edu.pk', config('security.allowed_email_domains')[0] ?? null, 'default e-mail domain');
    $t->ok(count(config('permissions')) > 20, 'permission registry should not be empty');
    $t->same('07:30', config('app.business_hours.opens'), 'university opening time');
    $t->same('21:00', config('app.business_hours.due'), 'university closing time');
});

// --------------------------------------------------------------------- csrf
$run('csrf tokens round-trip through the session', static function (TestAssertions $t): void {
    try {
        Session::start();
    } catch (\Throwable $e) {
        return; // sessions are unavailable in this environment
    }

    $token = Csrf::token();
    $t->ok($token !== '', 'token should not be empty');
    $t->ok(Csrf::verify($token), 'token should verify');
    $t->ok(!Csrf::verify('not-a-token'), 'wrong token should be rejected');

    Csrf::rotate();
    $t->ok(!Csrf::verify($token), 'rotated token should no longer verify');
});

// --------------------------------------------------------------- database
$run('database is reachable and matches the schema', static function (TestAssertions $t): void {
    try {
        $version = \App\Support\Database::version();
    } catch (\Throwable $e) {
        printf("      skipped: %s\n", $e->getMessage());

        return;
    }

    $t->ok($version !== '', 'database version should be reported');

    $tables = \App\Support\Database::fetchAll('SHOW TABLES');
    $t->ok(count($tables) >= 20, 'expected at least 20 tables, found ' . count($tables));

    $users = \App\Support\Database::fetchAll('SELECT id, email, status FROM users LIMIT 1');
    $t->ok(is_array($users), 'users table should be queryable');

    $repeated = \App\Support\Database::fetchOne(
        'SELECT :needle AS first_match, :needle AS second_match',
        ['needle' => 'search-value']
    );
    $t->same('search-value', $repeated['first_match'] ?? null, 'repeated named placeholders should bind');
    $t->same('search-value', $repeated['second_match'] ?? null, 'each repeated placeholder should receive the value');

    $policy = new \App\Services\UserManagementPolicy();
    $scopedExecutives = (new \App\Models\UserRepository())->allActive('it_executive');
    $t->ok($scopedExecutives !== [], 'active user pickers can be scoped to IT Executives');

    foreach ($scopedExecutives as $row) {
        $t->ok(
            $policy->hasRole((int) $row['id'], \App\Services\UserManagementPolicy::EXECUTIVE_ROLE),
            'every scoped picker entry must be an IT Executive'
        );
    }

    $periods = \App\Support\Database::fetchAll('SELECT due_at, closes_at FROM inspection_periods');
    foreach ($periods as $period) {
        $t->ok(
            strtotime((string) $period['closes_at']) >= strtotime((string) $period['due_at']),
            'a catch-up window must end no earlier than its due time'
        );
    }

    $slots = \App\Support\Database::fetchAll('SELECT opens_at, due_at FROM schedule_slots');
    foreach ($slots as $slot) {
        $t->same('07:30:00', substr((string) $slot['opens_at'], 0, 8), 'slots open at the university opening time');
        $t->same('21:00:00', substr((string) $slot['due_at'], 0, 8), 'slots close at the university closing time');
    }

    $t->ok(SettingService::get('general.timezone') !== null, 'timezone setting should be readable');
});

// ------------------------------------------------------- report lifecycle
$run('report lifecycle permissions are registered and granted', static function (TestAssertions $t): void {
    $registry = config('permissions');
    foreach ([
        'reports.view_shared',
        'reports.delete_own',
        'reports.delete_any',
        'reports.generate',
        'reports.export',
    ] as $code) {
        $t->ok(isset($registry[$code]), 'missing report permission: ' . $code);
    }

    try {
        $rows = \App\Support\Database::fetchAll(
            'SELECT r.code AS role_code, p.code AS permission_code
             FROM role_permissions rp
             JOIN roles r ON r.id = rp.role_id
             JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.effect = \'allow\' AND (rp.revoked_at IS NULL OR rp.revoked_at > NOW(6))'
        );
    } catch (\Throwable $e) {
        printf("      skipped: %s\n", $e->getMessage());

        return;
    }

    $granted = [];
    foreach ($rows as $row) {
        $granted[(string) $row['role_code']][(string) $row['permission_code']] = true;
    }

    $grantsByRole = [
        'director_it'     => $granted['director_it'] ?? [],
        'vice_chancellor' => $granted['vice_chancellor'] ?? [],
    ];
    foreach ($grantsByRole as $roleCode => $grants) {
        $t->ok(isset($grants['reports.view_shared']), $roleCode . ' can view shared reports');
        $t->ok(isset($grants['reports.delete_own']), $roleCode . ' can delete their own report history');
        $t->ok(!isset($grants['reports.generate']), $roleCode . ' cannot generate reports by default');
        $t->ok(!isset($grants['reports.export']), $roleCode . ' cannot export reports by default');
    }

    $admin = $granted['system_administrator'] ?? [];
    $t->ok(isset($admin['reports.view_shared']), 'System Administrator can view shared reports');
    $t->ok(isset($admin['reports.delete_own']), 'System Administrator can delete own report history');
    $t->ok(isset($admin['reports.delete_any']), 'System Administrator can delete any report history');
});

$run('deleting a generated report revokes its shares', static function (TestAssertions $t): void {
    try {
        \App\Support\Database::transaction(static function () use ($t): void {
            $ownerId = (int) \App\Support\Database::fetchValue('SELECT id FROM users ORDER BY id ASC LIMIT 1');
            $recipientId = (int) \App\Support\Database::fetchValue(
                'SELECT id FROM users WHERE id <> :owner ORDER BY id ASC LIMIT 1',
                ['owner' => $ownerId]
            );
            $t->ok($ownerId > 0 && $recipientId > 0, 'two users are needed for the share lifecycle test');

            $generationId = \App\Support\Database::insert(
                'INSERT INTO report_generations
                    (report_type, format, filters, filters_hash, title, row_count, summary, generated_by, generated_by_name, generated_at)
                 VALUES
                    (\'weekly\', \'share\', :filters, :hash, :title, 1, :summary, :owner, \'Lifecycle Test\', NOW(6))',
                [
                    'filters' => json_encode(['from' => '2026-01-01', 'to' => '2026-01-31']),
                    'hash'    => str_repeat('a', 64),
                    'title'   => 'Lifecycle Test Report',
                    'summary' => json_encode(['filters' => []]),
                    'owner'   => $ownerId,
                ]
            );

            $shares = new \App\Models\ReportShareRepository();
            $shareId = $shares->create([
                'report_generation_id' => $generationId,
                'report_type'          => 'weekly',
                'title'                => 'Lifecycle Test Report',
                'filters'              => ['from' => '2026-01-01', 'to' => '2026-01-31'],
                'shared_by'            => $ownerId,
                'access_mode'          => 'authenticated',
                'expires_at'           => gmdate('Y-m-d H:i:s', time() + 3600),
                'recipients'           => [$recipientId],
            ]);

            $t->ok($shares->canAccess($shareId, $recipientId), 'the recipient can open the active share');

            $result = (new \App\Services\ReportLifecycleService())->deleteGeneration($generationId, $ownerId, false);
            $t->same(1, $result['shares'], 'deleting the source report hides its linked share');
            $t->ok($shares->find($shareId) === null, 'the deleted share is no longer visible');
            $t->ok(!$shares->canAccess($shareId, $recipientId), 'the recipient loses access immediately');

            $generation = \App\Support\Database::fetchOne(
                'SELECT deleted_at, delete_reason FROM report_generations WHERE id = :id',
                ['id' => $generationId]
            );
            $t->ok($generation !== null && $generation['deleted_at'] !== null, 'generation is soft-deleted, not removed');
            $t->ok(!empty($generation['delete_reason']), 'a deletion reason is recorded');

            throw new \RuntimeException('__report_lifecycle_rollback__');
        });
    } catch (\RuntimeException $e) {
        if ($e->getMessage() !== '__report_lifecycle_rollback__') {
            throw $e;
        }
    }
});

// -------------------------------------------- report share recipient picker
$run('report recipient search and bulk delete routes are registered', static function (TestAssertions $t): void {
    $routes = require BASE_PATH . '/routes/web.php';
    $indexed = [];
    foreach ($routes as $route) {
        $indexed[(string) ($route['name'] ?? '')] = $route;
    }

    $expected = [
        'reports.recipients.search' => [
            'method'     => 'GET',
            'path'       => '/reports/recipients/search',
            'permission' => 'reports.share',
            'action'     => 'recipientSuggestions',
            'csrf'       => false,
        ],
        'reports.generation.bulk_delete' => [
            'method'     => 'POST',
            'path'       => '/reports/generation/bulk-delete',
            'permission' => 'reports.delete_own|reports.delete_any',
            'action'     => 'bulkDeleteGenerations',
            'csrf'       => true,
        ],
        'reports.share.bulk_delete' => [
            'method'     => 'POST',
            'path'       => '/reports/share/bulk-delete',
            'permission' => 'reports.delete_own|reports.delete_any',
            'action'     => 'bulkDeleteShares',
            'csrf'       => true,
        ],
        'reports.share.export_pdf' => [
            'method'     => 'GET',
            'path'       => '/reports/share/{id:\d+}/export/pdf',
            'permission' => 'reports.view_shared',
            'action'     => 'shareExportPdf',
            'csrf'       => false,
        ],
    ];

    foreach ($expected as $name => $wanted) {
        $route = $indexed[$name] ?? null;
        $t->ok($route !== null, 'missing report route: ' . $name);
        if ($route === null) {
            continue;
        }

        $t->same($wanted['method'], (string) ($route['method'] ?? ''), $name . ' method');
        $t->same($wanted['path'], (string) ($route['path'] ?? ''), $name . ' path');
        $t->same($wanted['permission'], (string) ($route['permission'] ?? ''), $name . ' permission');
        $t->same($wanted['action'], (string) ($route['action'][1] ?? ''), $name . ' controller action');
        $t->same(
            $wanted['csrf'],
            in_array('csrf', (array) ($route['middleware'] ?? []), true),
            $name . ' CSRF middleware'
        );
    }
});

$run('shared report PDF export is available to recipients without general export permission', static function (TestAssertions $t): void {
    $routes = require BASE_PATH . '/routes/web.php';
    $indexed = [];
    foreach ($routes as $route) {
        $indexed[(string) ($route['name'] ?? '')] = $route;
    }

    $route = $indexed['reports.share.export_pdf'] ?? null;
    $t->ok($route !== null, 'the share PDF download route must be registered');
    if ($route !== null) {
        $t->same('reports.view_shared', (string) ($route['permission'] ?? ''), 'share PDF export must not require reports.export');
        $t->same('shareExportPdf', (string) ($route['action'][1] ?? ''), 'share PDF export controller action');
    }

    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/ReportController.php');
    $t->contains('public function shareExportPdf()', $controller, 'the controller must expose a share PDF export action');
    $t->contains("\$this->can('reports.view_shared')", $controller, 'share PDF export must require shared-report access');
    $t->contains('$this->accessibleShare($id)', $controller, 'share PDF export must validate the share');
    $t->contains('$this->shareFilters($share)', $controller, 'share PDF export must use frozen filters');
    $t->contains("if (!empty(\$share['revoked_at']))", $controller, 'revoked shares must not be exportable');
    $t->contains("strtotime((string) \$share['expires_at'])", $controller, 'expired shares must not be exportable');

    $shared = (string) file_get_contents(BASE_PATH . '/app/Views/reports/shared.php');
    $t->contains("route('reports.share.export_pdf', ['id' => \$shareId])", $shared, 'the shared view must link to the share-specific PDF route');
    $t->contains('Download PDF', $shared, 'recipients need a clear PDF download action');
    $t->ok(strpos($shared, 'reports.export.pdf') === false, 'shared PDF download must not use the general export route');
    $pdfPosition = strpos($shared, 'Download PDF');
    $csvGate = strpos($shared, '<?php if ($canExportReports): ?>');
    $t->ok(
        $pdfPosition !== false && $csvGate !== false && $pdfPosition < $csvGate,
        'shared PDF download must not be hidden behind reports.export'
    );

    $guidelines = (string) file_get_contents(BASE_PATH . '/app/Views/guides/guidelines.php');
    $t->contains('download that exact view as PDF', $guidelines, 'guidelines must explain recipient PDF export');
});

$run('share recipients follow the role visibility matrix', static function (TestAssertions $t): void {
    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $db = \App\Support\Database::class;
    $userForRole = static function (string $roleCode, ?string $designationSql = null) use ($db, $t): array {
        $sql = 'SELECT u.id, u.full_name
                FROM users u
                JOIN user_roles ur ON ur.user_id = u.id
                JOIN roles r ON r.id = ur.role_id
                WHERE r.code = :role AND u.status = \'active\' AND u.deleted_at IS NULL';
        $params = ['role' => $roleCode];
        if ($designationSql !== null) {
            $sql .= ' AND ' . $designationSql;
        }
        $sql .= ' ORDER BY u.id ASC LIMIT 1';

        $row = $db::fetchOne($sql, $params);
        $t->ok($row !== null, 'no installed user for role ' . $roleCode . ' ' . (string) $designationSql);

        return [
            'id'   => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['full_name'] ?? ''),
        ];
    };

    $admin = $userForRole('system_administrator');
    $manager = $userForRole('manager_it');
    $director = $userForRole('director_it');
    $vc = $userForRole('vice_chancellor');
    $executive = $userForRole('it_executive');

    $service = new \App\Services\ReportRecipientService();
    $ids = static function (int $actor) use ($service): array {
        return $service->allowedIds($actor);
    };

    // Nobody is offered the System Administrator or themselves.
    foreach ([$admin, $manager, $director, $vc, $executive] as $actor) {
        $visible = $ids($actor['id']);
        $t->ok(!in_array($admin['id'], $visible, true), 'system administrator must never be a recipient (actor ' . $actor['id'] . ')');
        $t->ok(!in_array($actor['id'], $visible, true), 'a user must not be offered to themselves');
    }

    // IT Executive -> IT Executives and Manager IT only.
    $execVisible = $ids($executive['id']);
    $t->ok(in_array($manager['id'], $execVisible, true), 'executive can share with Manager IT');
    $t->ok(!in_array($director['id'], $execVisible, true), 'executive cannot share with Director IT');
    $t->ok(!in_array($vc['id'], $execVisible, true), 'executive cannot share with the Vice Chancellor');
    $t->ok(!in_array($admin['id'], $execVisible, true), 'executive cannot share with the System Administrator');

    // Manager IT -> all IT Executives, Director IT and Vice Chancellor.
    $managerVisible = $ids($manager['id']);
    $t->ok(in_array($executive['id'], $managerVisible, true), 'manager can share with IT Executives');
    $t->ok(in_array($director['id'], $managerVisible, true), 'manager can share with Director IT');
    $t->ok(in_array($vc['id'], $managerVisible, true), 'manager can share with the Vice Chancellor');
    $t->ok(!in_array($admin['id'], $managerVisible, true), 'manager cannot share with the System Administrator');

    // Director IT and VC share one role; they see Manager IT and each other.
    foreach ([$director, $vc] as $leader) {
        $leaderVisible = $ids($leader['id']);
        $t->ok(in_array($manager['id'], $leaderVisible, true), 'leadership can share with Manager IT');
        $t->ok(in_array(($leader['id'] === $director['id'] ? $vc : $director)['id'], $leaderVisible, true), 'leadership can share with the other leader');
        $t->ok(!in_array($executive['id'], $leaderVisible, true), 'leadership cannot share with IT Executives');
        $t->ok(!in_array($admin['id'], $leaderVisible, true), 'leadership cannot share with the System Administrator');
    }

    // System Administrator -> every non-administrator role.
    $adminVisible = $ids($admin['id']);
    foreach ([$manager, $director, $vc, $executive] as $recipient) {
        $t->ok(in_array($recipient['id'], $adminVisible, true), 'administrator can share with all non-admin roles');
    }

    // Search filters on name/email and applies the same scope.
    $t->ok(
        in_array($vc['id'], array_map('intval', array_column($service->visible($admin['id'], $vc['name'], 12), 'id')), true),
        'admin search finds the Vice Chancellor by name'
    );
    $t->ok(
        in_array($manager['id'], array_map('intval', array_column($service->visible($executive['id'], $manager['name'], 12), 'id')), true),
        'executive search finds Manager IT by name'
    );
    $t->ok(
        !in_array($admin['id'], array_map('intval', array_column($service->visible($executive['id'], $admin['name'], 12), 'id')), true),
        'search never leaks the System Administrator'
    );
    $t->ok($service->visible($manager['id'], '', 12) !== [], 'an empty service query returns the full allowed set for POST validation');
});

// -------------------------------------------------- report share date defaults
$run('sharing with blank dates uses the report date defaults', static function (TestAssertions $t): void {
    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $db = \App\Support\Database::class;
    $manager = $db::fetchOne(
        "SELECT u.*
         FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'manager_it' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    $t->ok($manager !== null, 'an active Manager IT account is needed for the share date test');
    if ($manager === null) {
        return;
    }

    $managerId = (int) $manager['id'];
    $t->ok(
        \App\Services\PermissionService::has($manager, 'reports.share')
        && \App\Services\PermissionService::has($manager, 'reports.generate'),
        'the Manager IT test account must be allowed to generate and share reports'
    );

    $allowed = (new \App\Services\ReportRecipientService())->allowedIds($managerId);
    $recipientId = (int) ($allowed[0] ?? 0);
    $t->ok($recipientId > 0, 'the Manager IT test account must have an allowed share recipient');
    if ($recipientId <= 0) {
        return;
    }

    $expectedFrom = gmdate('Y-m-d', strtotime('-30 days'));
    $expectedTo = gmdate('Y-m-d');
    $container = \App\Support\Container::class;
    $hadUser = $container::has('auth.user');
    $previousUser = $container::get('auth.user');
    $hadFlash = array_key_exists('_flash', $_SESSION ?? []);
    $previousFlash = $_SESSION['_flash'] ?? null;

    try {
        $container::set('auth.user', \App\Services\AuthService::hydrate($manager));

        $db::transaction(static function () use ($t, $db, $managerId, $recipientId, $expectedFrom, $expectedTo): void {
            $request = new Request('POST', '/reports/share', [], [
                'report_type'   => 'weekly',
                'from'          => '',
                'to'            => '',
                'block_id'      => '',
                'lab_id'        => '',
                'exec_id'       => '',
                'status'        => '',
                'result'        => '',
                'recipients'    => [$recipientId],
                'expires_hours' => '168',
            ]);
            $controller = new \App\Http\Controllers\ReportController();
            $controller->setContext($request);

            $response = $controller->share();
            $t->same(302, $response->status(), 'blank share dates must not cause a server error');

            $generation = $db::fetchOne(
                "SELECT id, filters, format FROM report_generations
                 WHERE generated_by = :uid AND format = 'share'
                 ORDER BY id DESC LIMIT 1",
                ['uid' => $managerId]
            );
            $t->ok($generation !== null, 'a source generation should be recorded for the share');
            if ($generation === null) {
                throw new \RuntimeException('__blank_share_rollback__');
            }

            $filters = json_decode((string) $generation['filters'], true);
            $t->ok(is_array($filters), 'the generation should store its filters as JSON');
            $t->same($expectedFrom, (string) ($filters['from'] ?? ''), 'blank From should default to the report screen window');
            $t->same($expectedTo, (string) ($filters['to'] ?? ''), 'blank To should default to today');

            $share = $db::fetchOne(
                'SELECT id, report_generation_id FROM report_shares
                 WHERE report_generation_id = :gid ORDER BY id DESC LIMIT 1',
                ['gid' => (int) $generation['id']]
            );
            $t->ok($share !== null, 'the share should be linked to the new generation');

            $sharedWith = $db::fetchOne(
                'SELECT user_id FROM report_share_recipients
                 WHERE report_share_id = :sid AND user_id = :uid LIMIT 1',
                ['sid' => (int) ($share['id'] ?? 0), 'uid' => $recipientId]
            );
            $t->ok($sharedWith !== null, 'the share should be delivered to the allowed recipient');

            throw new \RuntimeException('__blank_share_rollback__');
        });
    } catch (\RuntimeException $e) {
        if ($e->getMessage() !== '__blank_share_rollback__') {
            throw $e;
        }
    } finally {
        if ($hadUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }

        if ($hadFlash) {
            $_SESSION['_flash'] = $previousFlash;
        } else {
            unset($_SESSION['_flash']);
        }
    }
});

$run('report generation is scoped to the signed-in IT Executive', static function (TestAssertions $t): void {
    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $db = \App\Support\Database::class;
    $userForRole = static function (string $roleCode) use ($db, $t): ?array {
        $row = $db::fetchOne(
            "SELECT u.* FROM users u
             JOIN user_roles ur ON ur.user_id = u.id
             JOIN roles r ON r.id = ur.role_id
             WHERE r.code = :role AND u.status = 'active' AND u.deleted_at IS NULL
             ORDER BY u.id ASC LIMIT 1",
            ['role' => $roleCode]
        );
        $t->ok($row !== null, 'an active user is needed for role ' . $roleCode);

        return $row;
    };

    $executive = $userForRole('it_executive');
    $manager = $userForRole('manager_it');
    if ($executive === null || $manager === null) {
        return;
    }

    $scope = new \App\Services\ReportScopeService();
    $execId = (int) $executive['id'];
    $managerId = (int) $manager['id'];
    $t->ok($scope->isExecutiveOnly($execId), 'an IT Executive must be self-scoped');
    $t->ok(!$scope->isExecutiveOnly($managerId), 'Manager IT must retain university-wide report data');

    $scoped = $scope->apply(['exec_id' => (string) $managerId, 'from' => '2026-01-01'], $execId);
    $t->same((string) $execId, (string) $scoped['exec_id'], 'a crafted executive filter must be replaced with the actor');
    $t->same('2026-01-01', (string) $scoped['from'], 'other filters must be preserved');

    [$damageClause, $damageParams] = $scope->damageScope($execId, 'd');
    $t->same('d.reported_by = :scope_exec', $damageClause, 'damage reports must be scoped by reporter');
    $t->same($execId, (int) $damageParams['scope_exec'], 'damage scope must use the actor id');

    [$assignmentClause, $assignmentParams] = $scope->assignmentScope($execId, 'r');
    $t->same('r.assigned_exec_id = :scope_exec', $assignmentClause, 'assignments must be scoped by executive');
    $t->same($execId, (int) $assignmentParams['scope_exec'], 'assignment scope must use the actor id');

    $container = \App\Support\Container::class;
    $hadUser = $container::has('auth.user');
    $previousUser = $container::get('auth.user');
    $filterKey = null;

    try {
        $container::set('auth.user', \App\Services\AuthService::hydrate($executive));

        $controller = new \App\Http\Controllers\ReportController();
        $reflection = new ReflectionClass($controller);
        $keyMethod = $reflection->getMethod('filterSessionKey');
        $keyMethod->setAccessible(true);
        $filterKey = (string) $keyMethod->invoke($controller, 'weekly');
        $_SESSION[$filterKey] = [
            'from'    => '2026-01-01',
            'to'      => '2026-01-31',
            'exec_id' => (string) $managerId,
        ];

        $method = $reflection->getMethod('filters');
        $method->setAccessible(true);
        $filters = $method->invoke($controller, 'weekly');

        $t->same((string) $execId, (string) $filters['exec_id'], 'controller filters must enforce executive self-scope');
    } finally {
        if ($filterKey !== null) {
            unset($_SESSION[$filterKey]);
        }
        if ($hadUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }
    }
});

$run('share-view handoff is one-time and bound to its user', static function (TestAssertions $t): void {
    $db = \App\Support\Database::class;
    $executive = $db::fetchOne(
        "SELECT u.* FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'it_executive' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    $manager = $db::fetchOne(
        "SELECT u.* FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'manager_it' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    $t->ok($executive !== null && $manager !== null, 'two users are needed for the share handoff test');
    if ($executive === null || $manager === null) {
        return;
    }

    $container = \App\Support\Container::class;
    $hadUser = $container::has('auth.user');
    $previousUser = $container::get('auth.user');
    $hadHandoffs = array_key_exists('reports.share_view_handoff', $_SESSION ?? []);
    $previousHandoffs = $_SESSION['reports.share_view_handoff'] ?? null;

    try {
        $container::set('auth.user', \App\Services\AuthService::hydrate($executive));
        $controller = new \App\Http\Controllers\ReportController();
        $reflection = new ReflectionClass($controller);
        $create = $reflection->getMethod('shareViewQuery');
        $consume = $reflection->getMethod('consumeShareViewHandoff');
        $create->setAccessible(true);
        $consume->setAccessible(true);

        $query = $create->invoke($controller, 'weekly', ['from' => '2026-01-01', 'to' => '2026-01-31']);
        parse_str((string) $query, $parts);
        $token = (string) ($parts['share_view'] ?? '');
        $t->ok($token !== '', 'the handoff link must carry a token');
        $t->ok(strpos((string) $query, 'from=') === false, 'report filters must not be exposed in the URL');

        $filters = $consume->invoke($controller, $token);
        $t->ok(is_array($filters), 'the owning user can consume the handoff');
        $t->same('2026-01-01', (string) ($filters['from'] ?? ''), 'the handoff must carry the report filters');
        $t->same(null, $consume->invoke($controller, $token), 'the handoff can only be consumed once');

        $query = $create->invoke($controller, 'weekly', ['from' => '2026-02-01', 'to' => '2026-02-28']);
        parse_str((string) $query, $parts);
        $otherToken = (string) ($parts['share_view'] ?? '');
        $container::set('auth.user', \App\Services\AuthService::hydrate($manager));
        $t->same(null, $consume->invoke($controller, $otherToken), 'another user cannot consume the handoff');
    } finally {
        if ($hadUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }

        if ($hadHandoffs) {
            $_SESSION['reports.share_view_handoff'] = $previousHandoffs;
        } else {
            unset($_SESSION['reports.share_view_handoff']);
        }
    }
});

$run('report deletion enforces ownership for bulk actions', static function (TestAssertions $t): void {
    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    try {
        \App\Support\Database::transaction(static function () use ($t): void {
            $ownerId = (int) \App\Support\Database::fetchValue(
                'SELECT u.id FROM users u WHERE u.id > 1 ORDER BY u.id ASC LIMIT 1'
            );
            $otherId = (int) \App\Support\Database::fetchValue(
                'SELECT u.id FROM users u WHERE u.id <> :owner ORDER BY u.id ASC LIMIT 1',
                ['owner' => $ownerId]
            );
            $t->ok($ownerId > 0 && $otherId > 0, 'two users are needed for the ownership test');

            $generationId = \App\Support\Database::insert(
                'INSERT INTO report_generations
                    (report_type, format, filters, filters_hash, title, row_count, summary, generated_by, generated_by_name, generated_at)
                 VALUES
                    (\'weekly\', \'share\', :filters, :hash, :title, 1, :summary, :owner, \'Ownership Test\', NOW(6))',
                [
                    'filters' => '{}',
                    'hash'    => str_repeat('b', 64),
                    'title'   => 'Ownership Test Report',
                    'summary' => '{}',
                    'owner'   => $ownerId,
                ]
            );

            $shares = new \App\Models\ReportShareRepository();
            $shareId = $shares->create([
                'report_generation_id' => $generationId,
                'report_type'          => 'weekly',
                'title'                => 'Ownership Test Report',
                'filters'              => [],
                'shared_by'            => $ownerId,
                'access_mode'          => 'authenticated',
                'expires_at'           => gmdate('Y-m-d H:i:s', time() + 3600),
                'recipients'           => [$otherId],
            ]);

            $lifecycle = new \App\Services\ReportLifecycleService();

            try {
                $lifecycle->deleteGeneration($generationId, $otherId, false);
                $t->ok(false, 'a non-owner must not delete a generated report');
            } catch (\App\Support\HttpException $e) {
                $t->same(403, $e->getStatusCode(), 'non-owner generation deletion is forbidden');
            }
            $t->ok((new \App\Models\ReportGenerationRepository())->findActive($generationId) !== null, 'failed deletion leaves generation active');

            try {
                $lifecycle->deleteShare($shareId, $otherId, false);
                $t->ok(false, 'a non-owner must not delete a share');
            } catch (\App\Support\HttpException $e) {
                $t->same(403, $e->getStatusCode(), 'non-owner share deletion is forbidden');
            }
            $t->ok($shares->find($shareId) !== null, 'failed deletion leaves share active');

            $lifecycle->deleteShare($shareId, $otherId, true);
            $t->ok($shares->find($shareId) === null, 'administrator can delete any share');

            $result = $lifecycle->deleteGeneration($generationId, $otherId, true);
            $t->same(1, $result['generation'], 'administrator can delete any generated report');

            throw new \RuntimeException('__report_bulk_rollback__');
        });
    } catch (\RuntimeException $e) {
        if ($e->getMessage() !== '__report_bulk_rollback__') {
            throw $e;
        }
    }
});

$run('report dates use dd/mm/yyyy with a private calendar picker', static function (TestAssertions $t): void {
    $t->same('2026-10-21', normalize_report_date('21/10/2026'), 'dd/mm/yyyy input must convert to the stored ISO date');
    $t->same('2026-10-21', normalize_report_date('2026-10-21'), 'existing ISO dates must keep working');
    $t->same(null, normalize_report_date('10/21/2026'), 'an ambiguous US-style date must not be accepted');
    $t->same('21/10/2026', report_date_display('2026-10-21'), 'stored dates must display as dd/mm/yyyy');
    $t->same('21/10/2026', report_date_display('21/10/2026'), 'already formatted dates must stay unchanged');

    $field = report_date_field('from', '2026-10-21', 'From');
    $t->contains('value="21/10/2026"', $field, 'the visible text input must show dd/mm/yyyy');
    $t->contains('type="date"', $field, 'a native calendar picker must remain available');
    $t->contains('data-report-date', $field, 'the calendar must be bound to the visible field by script');

    $controller = new \App\Http\Controllers\ReportController();
    $normalize = new ReflectionMethod($controller, 'normalizeFilters');
    $normalize->setAccessible(true);
    $filters = $normalize->invoke($controller, ['from' => '21/10/2026', 'to' => '22/10/2026']);
    $t->same('2026-10-21', $filters['from'], 'report requests must parse dd/mm/yyyy from dates');
    $t->same('2026-10-22', $filters['to'], 'report requests must parse dd/mm/yyyy to dates');

    $summary = new ReflectionMethod($controller, 'filterSummary');
    $summary->setAccessible(true);
    $t->contains(
        '21/10/2026 to 22/10/2026',
        (string) $summary->invoke($controller, ['from' => '2026-10-21', 'to' => '2026-10-22']),
        'filter summaries must use dd/mm/yyyy'
    );

    $t->same('type=weekly', report_export_query('weekly', ['from' => '2026-10-21']), 'export URLs must not carry date filters');
    $t->contains('share_id=7', report_export_query('weekly', ['share_id' => 7]), 'shared exports may identify their snapshot only by id');

    foreach (glob(BASE_PATH . '/app/Views/reports/*.php') ?: [] as $view) {
        $source = (string) file_get_contents($view);
        if (strpos($source, "report_date_field('from'") === false && strpos($source, "report_date_field('to'") === false) {
            continue;
        }
        $t->ok(strpos($source, 'name="from"') === false, basename($view) . ' must not render a raw date input');
        $t->ok(strpos($source, 'method="get" class="row g-2') === false, basename($view) . ' must not submit filters in the URL');
    }
});

$run('report filters are stored per user, not copied between executives', static function (TestAssertions $t): void {
    $executives = \App\Support\Database::fetchAll(
        "SELECT u.* FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'it_executive' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 2"
    );
    $t->ok(count($executives) >= 2, 'two active IT Executives are needed for the filter isolation test');
    if (count($executives) < 2) {
        return;
    }

    $container = \App\Support\Container::class;
    $hadUser = $container::has('auth.user');
    $previousUser = $container::get('auth.user');
    $previousGet = $_GET;
    $keys = [];

    try {
        $controller = new \App\Http\Controllers\ReportController();
        $reflection = new ReflectionClass($controller);
        $keyMethod = $reflection->getMethod('filterSessionKey');
        $keyMethod->setAccessible(true);
        $filtersMethod = $reflection->getMethod('filters');
        $filtersMethod->setAccessible(true);

        $first = \App\Services\AuthService::hydrate($executives[0]);
        $second = \App\Services\AuthService::hydrate($executives[1]);
        $container::set('auth.user', $first);
        $keys[0] = (string) $keyMethod->invoke($controller, 'weekly');
        $keys[1] = (string) $keyMethod->invoke($controller, 'damage');
        $_SESSION[$keys[0]] = ['from' => '2026-09-15', 'to' => '2026-09-20'];
        $_SESSION[$keys[1]] = ['from' => '2026-01-01', 'to' => '2026-01-31'];

        // A stale query string must not override this user's saved filters.
        $_GET = ['from' => '2020-01-01', 'to' => '2020-12-31'];
        $firstFilters = $filtersMethod->invoke($controller, 'weekly');
        $t->same('2026-09-15', (string) $firstFilters['from'], 'the first executive keeps the saved range');
        $t->same('2026-09-20', (string) $firstFilters['to'], 'the first executive keeps the saved end date');

        $damageFilters = $filtersMethod->invoke($controller, 'damage');
        $t->same('2026-01-01', (string) $damageFilters['from'], 'filters are isolated per report type as well as per user');

        // Same browser session, different signed-in executive: no leakage.
        $container::set('auth.user', $second);
        $keys['second_weekly'] = (string) $keyMethod->invoke($controller, 'weekly');
        unset($_SESSION[$keys['second_weekly']]);
        $secondFilters = $filtersMethod->invoke($controller, 'weekly');
        $t->ok((string) $secondFilters['from'] !== '2026-09-15', 'another executive must not see the first executive range');
        $t->ok((string) $secondFilters['to'] !== '2026-09-20', 'another executive must not see the first executive end date');
    } finally {
        foreach ($keys as $key) {
            unset($_SESSION[$key]);
        }
        $_GET = $previousGet;
        if ($hadUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }
    }
});

$run('dashboard badge presets open status-only reports without URL filters', static function (TestAssertions $t): void {
    $sessionBackup = $_SESSION;
    $serverBackup = $_SERVER;
    $getBackup = $_GET;
    $authBackup = \App\Support\Container::get('auth.user');
    $kernelBackup = \App\Support\Container::get('kernel');

    $dispatch = static function (string $uri) {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $uri;
        $_GET = [];

        \App\Support\Container::forget('auth.user');
        $router = new \App\Support\Router();
        $router->load(require BASE_PATH . '/routes/web.php');
        $kernel = new \App\Http\Kernel($router);
        \App\Support\Container::set('kernel', $kernel);

        return $kernel->handle(\App\Support\Request::capture());
    };

    try {
        $_SESSION = [
            'user_id'          => 2,
            'created_at'       => time(),
            'last_activity_at' => time(),
            'reauth_at'        => time(),
        ];

        $preset = $dispatch('/reports/outstanding/overdue');
        $t->same(302, $preset->status(), 'the overdue preset must redirect to the clean outstanding report URL');
        $location = (string) ($preset->headers()['Location'] ?? '');
        $t->contains('/reports/outstanding', $location, 'the preset must land on the outstanding report');
        $t->ok(strpos($location, '?') === false, 'the preset redirect must not carry filter values in the URL');

        $saved = $_SESSION['reports.applied_filters.2.outstanding'] ?? [];
        $t->same('overdue', (string) ($saved['status'] ?? ''), 'the preset must save an overdue-only filter for this user');
        $t->same('', (string) ($saved['block_id'] ?? 'x'), 'the preset must clear any stale block narrowing');
        $t->same('', (string) ($saved['lab_id'] ?? 'x'), 'the preset must clear any stale lab narrowing');

        $report = $dispatch('/reports/outstanding');
        $t->same(200, $report->status(), 'the overdue-only outstanding report must render');
        $body = $report->body();
        $t->contains('>Overdue<', $body, 'the report must contain overdue requirements');
        foreach (['>Missed<', '>Pending<', '>Reinspection Required<'] as $statusBadge) {
            $t->ok(strpos($body, $statusBadge) === false, 'the overdue preset must hide other statuses: ' . $statusBadge);
        }

        $missedPreset = $dispatch('/reports/outstanding/missed');
        $t->same(302, $missedPreset->status(), 'the missed preset must redirect to the clean outstanding report URL');
        $missedLocation = (string) ($missedPreset->headers()['Location'] ?? '');
        $t->ok(strpos($missedLocation, '?') === false, 'the missed preset redirect must not carry filter values in the URL');
        $savedMissed = $_SESSION['reports.applied_filters.2.outstanding'] ?? [];
        $t->same('missed', (string) ($savedMissed['status'] ?? ''), 'the missed preset must save a missed-only filter for this user');

        $missedReport = $dispatch('/reports/outstanding');
        $t->same(200, $missedReport->status(), 'the missed-only outstanding report must render');
        $missedBody = $missedReport->body();
        $t->contains('Missed requirements', $missedBody, 'the missed report must show a specific title');
        $t->contains('>Missed<', $missedBody, 'the missed report must contain missed requirements');
        foreach (['>Overdue<', '>Pending<', '>Reinspection Required<'] as $statusBadge) {
            $t->ok(strpos($missedBody, $statusBadge) === false, 'the missed preset must hide other statuses: ' . $statusBadge);
        }

        $outstandingView = (string) file_get_contents(BASE_PATH . '/app/Views/reports/outstanding.php');
        $t->contains(
            "status_badge((string) \$i['status'])",
            $outstandingView,
            'outstanding status badges must use the shared amber-overdue/red-missed mapping'
        );
    } finally {
        $_SESSION = $sessionBackup;
        $_SERVER = $serverBackup;
        $_GET = $getBackup;
        if ($authBackup !== null) {
            \App\Support\Container::set('auth.user', $authBackup);
        } else {
            \App\Support\Container::forget('auth.user');
        }
        if ($kernelBackup !== null) {
            \App\Support\Container::set('kernel', $kernelBackup);
        } else {
            \App\Support\Container::forget('kernel');
        }
    }
});

$run('IT executive dashboard stays scoped to own work', static function (TestAssertions $t): void {
    $sessionBackup = $_SESSION;
    $serverBackup = $_SERVER;
    $authBackup = \App\Support\Container::get('auth.user');
    $kernelBackup = \App\Support\Container::get('kernel');

    $dispatchDashboard = static function (int $userId): array {
        $_SESSION = [
            'user_id'          => $userId,
            'created_at'       => time(),
            'last_activity_at' => time(),
            'reauth_at'        => time(),
        ];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/dashboard';

        \App\Support\Container::forget('auth.user');
        $router = new Router();
        $router->load(require BASE_PATH . '/routes/web.php');
        $kernel = new \App\Http\Kernel($router);
        \App\Support\Container::set('kernel', $kernel);

        $response = $kernel->handle(Request::capture());

        return [$response->status(), $response->body()];
    };

    try {
        [$status, $body] = $dispatchDashboard(4);
        $t->same(200, $status, 'the IT Executive dashboard must render');
        $t->contains('My open tasks', $body, 'the executive must see only their own task counter');
        $t->ok(strpos($body, 'Requirements by block') === false, 'the executive dashboard must not show organisation-wide block counts');
        $t->ok(strpos($body, 'Open requirements') === false, 'the executive dashboard must not show total requirements');
        $t->ok(strpos($body, 'Open damage in system') === false, 'the executive dashboard must not show system-wide damage');
        foreach ([
            'My account',
            'Needs attention',
            'closed work stays visible but cannot be reopened',
            'My open damage by severity',
        ] as $removedText) {
            $t->ok(strpos($body, $removedText) === false, 'the compact executive dashboard must not show: ' . $removedText);
        }
        $t->contains('My recent inspections', $body, 'the executive dashboard keeps the compact recent list');

        [$status, $body] = $dispatchDashboard(2);
        $t->same(200, $status, 'the Manager IT dashboard must render');
        $t->contains('Requirements by block', $body, 'higher roles keep the organisation-wide block summary');
        $t->contains('dashboard-chart-requirements-by-block', $body, 'the block summary must render as a dashboard chart');
        $t->ok(strpos($body, 'data-chart-table="requirements_by_block"') === false, 'the block summary must not remain as a table below the charts');
        $t->contains('/reports/outstanding/overdue', $body, 'the overdue badge must open the overdue-only report preset');
        $t->ok(strpos($body, 'status=overdue') === false, 'the overdue badge must not carry filter values in the URL');
        $t->ok(strpos($body, 'Department scope · IT Executives and your own work') === false, 'dashboard analytics must not show the department scope message');
        $t->ok(strpos($body, 'My action queue') === false, 'the action queue card must be hidden when it has nothing to do');
        $t->contains('bg-danger text-decoration-none" href="', $body, 'the missed badge must stay visually distinct from the amber overdue badge');
        $t->contains('/reports/outstanding/missed', $body, 'the missed badge must open the missed-only report preset');
    } finally {
        $_SESSION = $sessionBackup;
        $_SERVER = $serverBackup;
        if ($authBackup !== null) {
            \App\Support\Container::set('auth.user', $authBackup);
        } else {
            \App\Support\Container::forget('auth.user');
        }
        if ($kernelBackup !== null) {
            \App\Support\Container::set('kernel', $kernelBackup);
        } else {
            \App\Support\Container::forget('kernel');
        }
    }
});

$run('leadership dashboard stays limited to overview and manager shares', static function (TestAssertions $t): void {
    $controller = (string) file_get_contents(BASE_PATH . '/app/Http\Controllers\DashboardController.php');
    $layout = (string) file_get_contents(BASE_PATH . '/app/Views/layouts/app.php');
    $leadershipView = (string) file_get_contents(BASE_PATH . '/app/Views/dashboard/leadership.php');
    $repository = (string) file_get_contents(BASE_PATH . '/app/Models/ReportShareRepository.php');
    $reportController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/ReportController.php');
    $reportsView = (string) file_get_contents(BASE_PATH . '/app/Views/reports/index.php');
    $profileView = (string) file_get_contents(BASE_PATH . '/app/Views/profile/show.php');

    $t->contains('leadershipDashboard', $controller, 'leadership users need a dedicated dashboard action');
    $t->contains("'scope' => 'leadership'", $controller, 'leadership charts must use their own scope');
    $t->contains('receivedFromCreatorRole', $repository, 'share lookup must be able to narrow shares by creator role');
    $t->contains("rr.code = :role", $repository, 'creator-role lookup must be bound to the requested role');
    $t->contains('paginateReceivedFromCreatorRole', $reportController, 'the leadership report centre must use manager-only shares');
    $t->contains("route('reports.share.export_pdf'", $leadershipView, 'leadership shares must expose a direct PDF download');
    $t->contains("route('reports.share.export_pdf'", $reportsView, 'the report centre must also expose share PDF downloads');
    $t->contains('$leadershipViewer', $layout, 'navigation must be gated by leadership identity');
    $t->contains('>Leadership<', $layout, 'leadership navigation must replace the operational section');
    $t->ok(strpos($profileView, 'identityLabel') === false, 'profile must not receive a special leadership identity label');
    $t->ok(strpos($profileView, 'Level ') === false, 'profile must not render account level badges');

    foreach ([
        "Leadership access: bird's-eye dashboard, reports shared by Manager IT, and your own profile.",
        'Your identity is shown separately from the shared leadership role.',
        'Vice Chancellor · leadership overview',
        "Bird's-eye view",
        'University-wide inspection health across every active block and lab.',
    ] as $needle) {
        $t->ok(strpos($leadershipView, $needle) === false, 'leadership dashboard source must omit ' . $needle);
        $t->ok(strpos($profileView, $needle) === false, 'profile source must omit ' . $needle);
    }

    $vc = \App\Support\Database::fetchOne(
        "SELECT u.id FROM users u
          JOIN user_roles ur ON ur.user_id = u.id
          JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'vice_chancellor'
           AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    $director = \App\Support\Database::fetchOne(
        "SELECT u.id FROM users u
          JOIN user_roles ur ON ur.user_id = u.id
          JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'director_it'
           AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    $t->ok($vc !== null && $director !== null, 'both leadership roles must exist for the profile check');

    $vcId = (int) ($vc['id'] ?? 45);
    $directorId = (int) ($director['id'] ?? 3);
    $t->same('Director IT', leadership_identity_label($directorId), 'Director IT must have a separate profile identity');
    $t->same('Vice Chancellor', leadership_identity_label($vcId), 'VC must have a separate profile identity');

    $sessionBackup = $_SESSION;
    $serverBackup = $_SERVER;
    $authBackup = \App\Support\Container::get('auth.user');
    $kernelBackup = \App\Support\Container::get('kernel');

    $dispatch = static function (int $userId, string $uri): array {
        $_SESSION = [
            'user_id'          => $userId,
            'created_at'       => time(),
            'last_activity_at' => time(),
            'reauth_at'        => time(),
        ];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $uri;

        \App\Support\Container::forget('auth.user');
        $router = new Router();
        $router->load(require BASE_PATH . '/routes/web.php');
        $kernel = new \App\Http\Kernel($router);
        \App\Support\Container::set('kernel', $kernel);
        $response = $kernel->handle(Request::capture());

        return [$response->status(), $response->body()];
    };

    // The lab graph is administrator-controlled. Force its built-in audience
    // for this dashboard check, then restore the exact saved choice below.
    $labVisibilityKey = \App\Services\DashboardChartService::settingKey('requirements_by_lab');
    $labVisibilityBackup = \App\Support\Database::fetchOne(
        'SELECT setting_value, value_type, updated_by, updated_at
           FROM system_settings WHERE setting_key = :key',
        ['key' => $labVisibilityKey]
    );
    SettingService::set($labVisibilityKey, ['enabled' => true, 'mode' => 'all', 'user_ids' => []], 1);
    SettingService::flush();

    try {
        foreach ([$directorId, $vcId] as $userId) {
            [$status, $body] = $dispatch($userId, '/dashboard');
            $t->same(200, $status, 'the leadership dashboard must render for user ' . $userId);
            foreach ([
                'Overview',
                'Dashboard analytics',
                'data-chart-scope="leadership"',
                'Requirements by block',
                'Lab workload',
                'data-chart-table="requirements_by_lab"',
                'Reports shared by Manager IT',
            ] as $needle) {
                $t->contains($needle, $body, 'the leadership dashboard must show ' . $needle);
            }
            foreach ([
                '>Damage Reports<',
                '>My Inspections<',
                '>Administration<',
                '>Checklists<',
                '>Schedules<',
                '>Guidelines<',
                'My action queue',
                'My recent inspections',
                'Open damage',
            ] as $needle) {
                $t->ok(strpos($body, $needle) === false, 'the leadership dashboard must omit ' . $needle);
            }
            foreach ([
                "Leadership access: bird's-eye dashboard, reports shared by Manager IT, and your own profile.",
                'Your identity is shown separately from the shared leadership role.',
                'Vice Chancellor · leadership overview',
                "Bird's-eye view",
                'University-wide inspection health across every active block and lab.',
            ] as $needle) {
                $t->ok(strpos($body, $needle) === false, 'the leadership dashboard must omit explanatory copy ' . $needle);
            }
            foreach (['>Dashboard<', '>Reports<'] as $needle) {
                $t->contains($needle, $body, 'the leadership shell must keep ' . $needle);
            }

            [, $profileBody] = $dispatch($userId, '/profile');
            foreach ([
                'Director IT / Vice Chancellor',
                'Level 30',
                "Leadership access: bird's-eye dashboard, reports shared by Manager IT, and your own profile.",
                'Your identity is shown separately from the shared leadership role.',
            ] as $needle) {
                $t->ok(strpos($profileBody, $needle) === false, 'the profile must omit ' . $needle);
            }
        }

        [, $directorProfile] = $dispatch($directorId, '/profile');
        $t->contains('>Director IT<', $directorProfile, 'Director IT profile must show only Director IT');
        $t->ok(strpos($directorProfile, '>Vice Chancellor<') === false, 'Director IT profile must not show the VC identity');

        [, $vcProfile] = $dispatch($vcId, '/profile');
        $t->contains('>Vice Chancellor<', $vcProfile, 'VC profile must show only Vice Chancellor');
        $t->ok(strpos($vcProfile, '>Director IT<') === false, 'VC profile must not show the Director IT identity');
    } finally {
        $_SESSION = $sessionBackup;
        $_SERVER = $serverBackup;
        if ($authBackup !== null) {
            \App\Support\Container::set('auth.user', $authBackup);
        } else {
            \App\Support\Container::forget('auth.user');
        }
        if ($kernelBackup !== null) {
            \App\Support\Container::set('kernel', $kernelBackup);
        } else {
            \App\Support\Container::forget('kernel');
        }
        if ($labVisibilityBackup === null) {
            \App\Support\Database::execute(
                'DELETE FROM system_settings WHERE setting_key = :key',
                ['key' => $labVisibilityKey]
            );
        } else {
            \App\Support\Database::execute(
                'UPDATE system_settings
                    SET setting_value = :value, value_type = :type, updated_by = :actor, updated_at = :updated
                  WHERE setting_key = :key',
                [
                    'value'   => (string) ($labVisibilityBackup['setting_value'] ?? ''),
                    'type'    => (string) ($labVisibilityBackup['value_type'] ?? 'json'),
                    'actor'   => $labVisibilityBackup['updated_by'] !== null ? (int) $labVisibilityBackup['updated_by'] : null,
                    'updated' => (string) ($labVisibilityBackup['updated_at'] ?? date('Y-m-d H:i:s')),
                    'key'     => $labVisibilityKey,
                ]
            );
        }
        SettingService::flush();
    }
});

$run('guidelines page and clean UI conventions are wired', static function (TestAssertions $t): void {
    $routes = require BASE_PATH . '/routes/web.php';
    $guidelines = null;

    foreach ($routes as $route) {
        if (($route['name'] ?? '') === 'guidelines.index') {
            $guidelines = $route;
            break;
        }
    }

    $t->ok(is_array($guidelines), 'a named guidelines route must exist');
    $t->same('GET', (string) ($guidelines['method'] ?? ''), 'guidelines must be a GET route');
    $t->same('/guidelines', (string) ($guidelines['path'] ?? ''), 'guidelines must use the documented path');
    $t->ok(in_array('auth', (array) ($guidelines['middleware'] ?? []), true), 'guidelines must require authentication');

    $view = (string) file_get_contents(BASE_PATH . '/app/Views/guides/guidelines.php');
    foreach (['id="reports"', 'id="inspections"', 'id="scheduling"', 'id="settings"', 'id="related"'] as $section) {
        $t->contains($section, $view, 'guidelines must include section ' . $section);
    }

    $css = (string) file_get_contents(BASE_PATH . '/public/assets/css/app.css');
    $t->contains('--il-select-arrow', $css, 'selects need a visible dropdown arrow');
    $t->contains('select.form-select', $css, 'the arrow must be applied to every form select');
    $t->contains('scroll-behavior: smooth', $css, 'in-page navigation should scroll smoothly');
    $t->contains('scrollbar-gutter: stable', $css, 'the viewport should not shift when a scrollbar disappears');
    $t->contains('.recipient-results', $css, 'recipient results must be positioned without moving the layout');

    $js = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
    $t->contains("scrollIntoView({ behavior: 'smooth'", $js, 'same-page links should scroll smoothly');

    $reportsView = (string) file_get_contents(BASE_PATH . '/app/Views/reports/index.php');
    $t->ok(strpos($reportsView, 'Only people your role may share with') === false, 'inline recipient guidance must be removed');
    $t->ok(strpos($reportsView, 'Click the × on a name to remove it') === false, 'inline share instructions must be removed');
});

$run('guidelines page visibility is admin-controlled', static function (TestAssertions $t): void {
    $settingsController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/SettingsController.php');
    $settingsView = (string) file_get_contents(BASE_PATH . '/app/Views/admin/settings/index.php');
    $guideController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/GuideController.php');
    $layout = (string) file_get_contents(BASE_PATH . '/app/Views/layouts/app.php');

    $t->contains("'guides.allow_guidelines'", $settingsController, 'the Guidelines setting must be managed by the settings controller');
    $t->contains("'guides.allow_guidelines'  => \$guidelinesEnabled", $settingsController, 'saving guide visibility must persist the Guidelines switch');
    $t->contains('name="guides_allow_guidelines"', $settingsView, 'the settings page must expose a Guidelines switch');
    $t->contains("SettingService::bool('guides.allow_guidelines', false)", $guideController, 'the Guidelines guard must default to hidden');
    $t->contains('if (!$this->isSystemAdministrator() && !$this->guidelinesAllowed())', $guideController, 'the Guidelines route must allow administrators and check the setting for everyone else');
    $t->contains('$isSystemAdmin || $guidelinesAllowed', $layout, 'the sidebar link must follow the same visibility rule');

    try {
        \App\Support\Database::transaction(static function () use ($t): void {
            \App\Support\Database::execute(
                'DELETE FROM system_settings WHERE setting_key = :key',
                ['key' => 'guides.allow_guidelines']
            );
            \App\Services\SettingService::flush();

            $t->ok(
                !\App\Services\SettingService::bool('guides.allow_guidelines', false),
                'Guidelines are hidden by default when no setting has been saved'
            );

            \App\Services\SettingService::set('guides.allow_guidelines', true, 1);
            $t->ok(
                \App\Services\SettingService::bool('guides.allow_guidelines', false),
                'an enabled setting exposes Guidelines to non-admin users'
            );

            \App\Services\SettingService::set('guides.allow_guidelines', false, 1);
            $t->ok(
                !\App\Services\SettingService::bool('guides.allow_guidelines', false),
                'a disabled setting hides Guidelines from non-admin users again'
            );

            throw new \RuntimeException('__guidelines_visibility_rollback__');
        });
    } catch (\RuntimeException $e) {
        if ($e->getMessage() !== '__guidelines_visibility_rollback__') {
            throw $e;
        }
    } finally {
        \App\Services\SettingService::flush();
    }
});

$run('pagination helper keeps page links bounded and filter-free', static function (TestAssertions $t): void {
    $paginator = new \App\Support\Paginator([1, 2, 3], 57, 25, 2);

    $t->same(3, $paginator->lastPage(), 'last page should be calculated from the total');
    $t->same(26, $paginator->from(), 'from should reflect the current offset');
    $t->same(50, $paginator->to(), 'to should not exceed the total');
    $t->same(25, $paginator->offset(), 'offset should be page minus one multiplied by per page');
    $t->ok($paginator->hasPages(), 'a multi-page result should expose pagination');

    $links = $paginator->links();
    $t->same('?page=1', $links[0]['url'], 'the first default link should use the page key');
    $t->same('?page=2', $links[1]['url'], 'the active link should point at the current page');
    $t->same('?page=3', $links[count($links) - 1]['url'], 'the last default link should point at the last page');
    foreach ($links as $link) {
        $t->ok(strpos($link['url'], 'from=') === false, 'pagination links must not carry report filters');
    }

    $custom = $paginator->links('?status=open', 'share_page');
    $t->contains('status=open&share_page=2', $custom[1]['url'], 'a custom page key should preserve an existing query string');

    $html = pagination($paginator, '', 'Report share pages', 'share_page');
    $t->contains('aria-label="Report share pages"', $html, 'the shared control should expose an accessible label');
    $t->contains('share_page=2', $html, 'the shared control should honour custom page keys');
    $t->contains('aria-current="page"', $html, 'the current page should be announced to assistive technology');
    $t->ok(strpos($html, 'Showing') === false, 'the shared control should not duplicate list summary text');
});

$run('long-list screens use shared scroll-safe pagination markup', static function (TestAssertions $t): void {
    $views = [
        'app/Views/admin/users/index.php',
        'app/Views/admin/labs/index.php',
        'app/Views/admin/checklists/index.php',
        'app/Views/admin/blocks/index.php',
        'app/Views/admin/audit/index.php',
        'app/Views/admin/assignments/index.php',
        'app/Views/damage/index.php',
        'app/Views/inspections/index.php',
        'app/Views/admin/inspections/index.php',
        'app/Views/admin/inspection-periods/index.php',
        'app/Views/admin/schedules/index.php',
        'app/Views/admin/roles/index.php',
        'app/Views/reports/index.php',
        'app/Views/reports/weekly.php',
        'app/Views/reports/damage.php',
        'app/Views/reports/block.php',
        'app/Views/reports/lab_history.php',
        'app/Views/reports/compliance.php',
        'app/Views/reports/outstanding.php',
        'app/Views/reports/failures.php',
        'app/Views/reports/quick_assets.php',
        'app/Views/reports/shared.php',
    ];

    foreach ($views as $view) {
        $source = (string) file_get_contents(BASE_PATH . '/' . $view);
        $t->contains('pagination(', $source, $view . ' must render the shared pagination control');
    }

    $reportsIndex = (string) file_get_contents(BASE_PATH . '/app/Views/reports/index.php');
    $t->contains("'share_page'", $reportsIndex, 'shares and generation history must page independently');
    $t->contains("'generation_page'", $reportsIndex, 'shares and generation history must page independently');

    $shared = (string) file_get_contents(BASE_PATH . '/app/Views/reports/shared.php');
    $t->contains("pagination(\$paginator, '', 'Shared report pages')", $shared, 'shared reports must page using only the page key');

    $partial = (string) file_get_contents(BASE_PATH . '/app/Views/partials/pagination.php');
    $t->contains('pagination pagination-sm mb-0 flex-wrap', $partial, 'page links must wrap on narrow screens');
    $t->ok(strpos($partial, 'Showing') === false, 'pagination must not emit its own row counter');

    $css = (string) file_get_contents(BASE_PATH . '/public/assets/css/app.css');
    $t->contains('.app-layout {', $css, 'the application shell must still define the responsive grid');
    $t->contains('min-width: 0;', $css, 'shell and form layers must be allowed to shrink');
    $t->contains('max-width: 100%;', $css, 'shell and form layers must be bounded by the viewport');
    $t->contains('.table-responsive {', $css, 'wide tables must use a bounded scroll wrapper');
    $t->contains('overflow-x: auto;', $css, 'the table wrapper is the only intended horizontal scroll area');
    $t->contains('.report-date-field {', $css, 'report date fields must keep their shrink rules');
    $t->contains('    .report-date-field {' . "\n" . '        min-width: 0;', $css, 'report date fields must shrink at mobile breakpoints');

    $auditDetail = (string) file_get_contents(BASE_PATH . '/app/Views/admin/audit/show.php');
    $t->contains('<div class="table-responsive">', $auditDetail, 'audit change tables must scroll only inside their wrapper');

    $inspectionController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Inspection/InspectionController.php');
    $t->contains('requirementsForUserPaginated(', $inspectionController, 'personal requirements must use the scoped paginated query');
    $t->contains('inspectionsForUserPaginated(', $inspectionController, 'personal history must use the scoped paginated query');
    $t->ok(strpos($inspectionController, "query('uid'") === false, 'personal inspection scope must never come from the URL');

    $damageController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/DamageController.php');
    $t->contains("\$filters['reported_by'] = (int) \$this->userId()", $damageController, 'view-own damage users must be scoped server-side');
});

$run('repository pagination preserves offsets and ownership scope', static function (TestAssertions $t): void {
    $orderedIds = static fn (array $rows): array => array_values(array_map('intval', array_column($rows, 'id')));
    $sortedIds = static function (array $rows) use ($orderedIds): array {
        $ids = $orderedIds($rows);
        sort($ids);

        return $ids;
    };

    $schedules = new \App\Models\ScheduleRepository();
    $allScheduleIds = $orderedIds($schedules->all());
    $schedulePage1 = $schedules->paginate(2, 0);
    $schedulePage2 = $schedules->paginate(2, 2);
    $t->same(count($allScheduleIds), $schedulePage1['total'], 'schedule total must match the unpaginated list');
    $t->same(array_slice($allScheduleIds, 0, 2), $orderedIds($schedulePage1['items']), 'schedule page one must use offset zero');
    $t->same(array_slice($allScheduleIds, 2, 2), $orderedIds($schedulePage2['items']), 'schedule page two must use the second offset');

    $roles = new \App\Models\RoleRepository();
    $allRoleIds = $orderedIds($roles->all());
    $rolePage1 = $roles->paginate(2, 0);
    $rolePage2 = $roles->paginate(2, 2);
    $t->same(count($allRoleIds), $rolePage1['total'], 'role total must match the unpaginated list');
    $t->same(array_slice($allRoleIds, 0, 2), $orderedIds($rolePage1['items']), 'role page one must use offset zero');
    $t->same(array_slice($allRoleIds, 2, 2), $orderedIds($rolePage2['items']), 'role page two must use the second offset');

    $shares = new \App\Models\ReportShareRepository();
    $visibleShares = $shares->all(1000, false, 45);
    $visibleSharePage = $shares->paginate(1000, 0, false, 45);
    $t->same(count($visibleShares), $visibleSharePage['total'], 'share total must count only visible shares');
    $t->same($sortedIds($visibleShares), $sortedIds($visibleSharePage['items']), 'share rows must use the same visibility scope as the count');
    $allShares = $shares->paginate(1000, 0, true, 45);
    $t->ok($allShares['total'] >= $visibleSharePage['total'], 'managers must not see fewer shares than a recipient');

    $generations = new \App\Models\ReportGenerationRepository();
    $ownGenerations = $generations->all(1000, false, 4);
    $ownGenerationPage = $generations->paginate(1000, 0, false, 4);
    $t->same(count($ownGenerations), $ownGenerationPage['total'], 'generation total must count only owned rows');
    $t->same($sortedIds($ownGenerations), $sortedIds($ownGenerationPage['items']), 'generation rows must use the same ownership scope as the count');
    foreach ($ownGenerationPage['items'] as $row) {
        $t->same(4, (int) ($row['generated_by'] ?? 0), 'a non-admin generation page must contain only owned rows');
    }
    $allGenerations = $generations->paginate(1000, 0, true, 4);
    $t->ok($allGenerations['total'] >= $ownGenerationPage['total'], 'delete-any users must not see fewer generations than an owner');

    $damages = new \App\Models\DamageRepository();
    $ownDamage = $damages->paginate(['reported_by' => 4], 1000, 0);
    foreach ($ownDamage['items'] as $row) {
        $t->same(4, (int) ($row['reported_by'] ?? 0), 'a view-own damage page must contain only the current user’s reports');
    }
    $allDamage = $damages->paginate([], 1000, 0);
    $t->ok($allDamage['total'] >= $ownDamage['total'], 'an unrestricted damage list must not be smaller than a scoped list');
});

$run('report detail count queries match the paginated rows', static function (TestAssertions $t): void {
    $controller = new \App\Http\Controllers\ReportController();
    $normalize = new ReflectionMethod($controller, 'normalizeFilters');
    $countQuery = new ReflectionMethod($controller, 'reportCountQuery');
    $dataset = new ReflectionMethod($controller, 'dataset');
    $filters = $normalize->invoke($controller, []);

    foreach (['weekly', 'damage', 'block', 'lab_history', 'compliance', 'outstanding', 'failures', 'quick_assets'] as $type) {
        [$countSql, $params] = $countQuery->invoke($controller, $type, $filters);
        $total = (int) \App\Support\Database::fetchValue($countSql, $params);
        [, $rows, $rowTotal] = $dataset->invoke($controller, $type, $filters);

        $t->same(count($rows), $rowTotal, $type . ' rows must report their own total when unbounded');
        $t->same($total, count($rows), $type . ' count query must match its rows query');
    }

    [, $allWeekly, $weeklyTotal] = $dataset->invoke($controller, 'weekly', $filters);
    [, $pageWeekly, $pageWeeklyTotal] = $dataset->invoke($controller, 'weekly', $filters, 2, 2);
    $t->ok(count($pageWeekly) <= 2, 'a paginated dataset must respect its limit');
    $t->same($weeklyTotal, $pageWeeklyTotal, 'a paginated dataset must report the full count');
});

$run('missed work is visible to its executive but never reopened', static function (TestAssertions $t): void {
    $templateId = (int) \App\Support\Database::fetchValue('SELECT template_id FROM inspection_schedules ORDER BY id LIMIT 1');
    $lab = \App\Support\Database::fetchOne('SELECT id, block_id FROM labs ORDER BY id LIMIT 1');
    if ($templateId <= 0 || $lab === null) {
        $t->ok(true, 'missed dashboard integration check skipped (no template or lab available)');

        return;
    }

    $sessionBackup = $_SESSION;
    $serverBackup = $_SERVER;
    $authBackup = \App\Support\Container::get('auth.user');
    $kernelBackup = \App\Support\Container::get('kernel');
    $rollback = new class extends \RuntimeException {
    };
    $label = 'TEST missed executive requirement ' . substr(md5((string) microtime(true)), 0, 8);

    try {
        \App\Support\Database::transaction(static function () use (
            $t,
            $rollback,
            $templateId,
            $lab,
            $label
        ): void {
            $scheduleId = \App\Support\Database::insert(
                'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, active_to, is_active, created_at, updated_at)
                 VALUES (:name, :template_id, \'Asia/Karachi\', \'weekly_fixed\', 1, CURDATE(), CURDATE(), 1, NOW(6), NOW(6))',
                ['name' => 'TEST missed dashboard', 'template_id' => $templateId]
            );
            $slotId = \App\Support\Database::insert(
                'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
                 VALUES (:sid, 1, 1, \'Missed slot\', \'07:30:00\', \'21:00:00\', 0, 1, NOW(6), NOW(6))',
                ['sid' => $scheduleId]
            );
            $periodId = \App\Support\Database::insert(
                'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
                 VALUES (:sid, :slot, \'TEST-MISSED\', :label, :when, :when, :when, \'closed\', NOW(6), NOW(6))',
                [
                    'sid'   => $scheduleId,
                    'slot'  => $slotId,
                    'label' => $label,
                    'when'  => gmdate('Y-m-d H:i:s', time() - 7200),
                ]
            );
            $requirementId = \App\Support\Database::insert(
                'INSERT INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
                 VALUES (:period, :lab, :block, 4, \'missed\', :when, NOW(6), NOW(6))',
                [
                    'period' => $periodId,
                    'lab'    => (int) $lab['id'],
                    'block'  => (int) $lab['block_id'],
                    'when'   => gmdate('Y-m-d H:i:s', time() - 7200),
                ]
            );

            $repository = new \App\Models\InspectionRepository();
            $openIds = array_map('intval', array_column($repository->requirementsForUser(4, true), 'id'));
            $t->ok(!in_array($requirementId, $openIds, true), 'missed work must not appear in the actionable queue');

            $pagedIds = array_map('intval', array_column($repository->requirementsForUserPaginated(4, true, 1000, 0)['items'], 'id'));
            $t->ok(!in_array($requirementId, $pagedIds, true), 'missed work must never be paginated into the actionable queue');

            $missedIds = array_map('intval', array_column($repository->missedRequirementsForUser(4), 'id'));
            $t->ok(in_array($requirementId, $missedIds, true), 'missed work must be available to the personal missed list');

            $_SESSION = [
                'user_id'          => 4,
                'created_at'       => time(),
                'last_activity_at' => time(),
                'reauth_at'        => time(),
            ];
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/dashboard';

            \App\Support\Container::forget('auth.user');
            $router = new \App\Support\Router();
            $router->load(require BASE_PATH . '/routes/web.php');
            $kernel = new \App\Http\Kernel($router);
            \App\Support\Container::set('kernel', $kernel);
            $response = $kernel->handle(\App\Support\Request::capture());
            $body = $response->body();

            $t->same(200, $response->status(), 'the executive dashboard must still render with missed work');
            $t->contains('My missed requirements', $body, 'the executive must have a dedicated missed section');
            $t->contains($label, $body, 'the executive must see their own missed requirement');
            $t->contains('not available again for reinspection', $body, 'the missed section must explain that reinspection is closed');

            $_SERVER['REQUEST_URI'] = '/inspections';
            \App\Support\Container::forget('auth.user');
            $router = new \App\Support\Router();
            $router->load(require BASE_PATH . '/routes/web.php');
            $kernel = new \App\Http\Kernel($router);
            \App\Support\Container::set('kernel', $kernel);
            $inspectionsResponse = $kernel->handle(\App\Support\Request::capture());
            $inspectionsBody = $inspectionsResponse->body();

            $t->same(200, $inspectionsResponse->status(), 'the executive inspections page must still render with missed work');
            $t->contains('My Missed Requirements', $inspectionsBody, 'the inspections page must show the missed requirements section');
            $t->contains($label, $inspectionsBody, 'the executive must see their missed requirement on the inspections page');
            $t->contains('Not available', $inspectionsBody, 'missed rows on the inspections page must not offer a restart action');

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        $_SESSION = $sessionBackup;
        $_SERVER = $serverBackup;
        if ($authBackup !== null) {
            \App\Support\Container::set('auth.user', $authBackup);
        } else {
            \App\Support\Container::forget('auth.user');
        }
        if ($kernelBackup !== null) {
            \App\Support\Container::set('kernel', $kernelBackup);
        } else {
            \App\Support\Container::forget('kernel');
        }
    }
});

$run('dashboard missed counters ignore deleted or superseded periods', static function (TestAssertions $t): void {
    $templateId = (int) \App\Support\Database::fetchValue('SELECT template_id FROM inspection_schedules ORDER BY id LIMIT 1');
    $lab = \App\Support\Database::fetchOne('SELECT id, block_id FROM labs ORDER BY id LIMIT 1');
    $execId = (int) \App\Support\Database::fetchValue('SELECT id FROM users ORDER BY id LIMIT 1');
    if ($templateId <= 0 || $lab === null || $execId <= 0) {
        $t->ok(true, 'dashboard missed counter check skipped (no schedule template, lab or user available)');

        return;
    }

    $controller = new \App\Http\Controllers\DashboardController();
    $operation = new ReflectionMethod($controller, 'operationStats');
    $operation->setAccessible(true);
    $before = (array) $operation->invoke($controller);
    $rollback = new class extends \RuntimeException {
    };
    $label = 'TEST dashboard missed ' . substr(md5((string) microtime(true)), 0, 8);

    try {
        \App\Support\Database::transaction(static function () use (
            $t,
            $rollback,
            $operation,
            $controller,
            $templateId,
            $lab,
            $execId,
            $label,
            $before
        ): void {
            $scheduleId = \App\Support\Database::insert(
                'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, active_to, is_active, created_at, updated_at)
                 VALUES (:name, :template_id, \'Asia/Karachi\', \'weekly_fixed\', 1, CURDATE(), CURDATE(), 1, NOW(6), NOW(6))',
                ['name' => 'TEST dashboard missed counters', 'template_id' => $templateId]
            );
            $slotId = \App\Support\Database::insert(
                'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
                 VALUES (:sid, 1, 1, \'Dashboard counter slot\', \'07:30:00\', \'21:00:00\', 0, 1, NOW(6), NOW(6))',
                ['sid' => $scheduleId]
            );
            $periodId = \App\Support\Database::insert(
                'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
                 VALUES (:sid, :slot, :cycle, :label, :when, :when, :when, \'closed\', NOW(6), NOW(6))',
                [
                    'sid'   => $scheduleId,
                    'slot'  => $slotId,
                    'cycle' => 'TEST-' . substr(md5($label), 0, 12),
                    'label' => $label,
                    'when'  => gmdate('Y-m-d H:i:s', time() - 7200),
                ]
            );
            $requirementId = \App\Support\Database::insert(
                'INSERT INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
                 VALUES (:period, :lab, :block, :exec, \'missed\', :when, NOW(6), NOW(6))',
                [
                    'period' => $periodId,
                    'lab'    => (int) $lab['id'],
                    'block'  => (int) $lab['block_id'],
                    'exec'   => $execId,
                    'when'   => gmdate('Y-m-d H:i:s', time() - 7200),
                ]
            );

            $during = (array) $operation->invoke($controller);
            $t->same(
                (int) ($before['requirements_missed'] ?? 0) + 1,
                (int) ($during['requirements_missed'] ?? 0),
                'an active missed requirement must still raise the dashboard card'
            );

            $repository = new \App\Models\InspectionRepository();
            $missedIds = array_map('intval', array_column($repository->missedRequirementsForUser($execId), 'id'));
            $t->ok(in_array($requirementId, $missedIds, true), 'the active missed requirement must appear in the missed list');

            // Deleting a period cascades, but a regenerated period is marked
            // superseded and keeps its requirements as history. Both must be
            // hidden from the card just as they are hidden from the missed list.
            \App\Support\Database::execute(
                "UPDATE inspection_periods
                    SET superseded_at = NOW(6), superseded_reason = 'TEST dashboard counter', status = 'closed', updated_at = NOW(6)
                  WHERE id = :id",
                ['id' => $periodId]
            );

            $after = (array) $operation->invoke($controller);
            $t->same(
                (int) ($before['requirements_missed'] ?? 0),
                (int) ($after['requirements_missed'] ?? 0),
                'a missed requirement in a superseded period must not stay on the dashboard card'
            );
            $t->ok(
                (int) ($after['requirements_missed'] ?? 0) === (int) ($before['requirements_missed'] ?? 0),
                'the card count must match the missed list after the period is removed'
            );

            $missedIds = array_map('intval', array_column($repository->missedRequirementsForUser($execId), 'id'));
            $t->ok(!in_array($requirementId, $missedIds, true), 'the superseded period must disappear from the missed list too');

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    }
});

$run('dashboard analytics use the signed-in user scope', static function (TestAssertions $t): void {
    $scopes = new \App\Services\DashboardScopeService();

    $t->same(\App\Services\DashboardScopeService::PERSONAL, $scopes->scopeCode(4), 'an IT Executive gets personal analytics');
    $t->same(\App\Services\DashboardScopeService::DEPARTMENT, $scopes->scopeCode(2), 'Manager IT gets department analytics');
    $t->same(\App\Services\DashboardScopeService::RELATED, $scopes->scopeCode(3), 'Director IT gets related analytics');
    $t->same(\App\Services\DashboardScopeService::SYSTEM, $scopes->scopeCode(1), 'System Administrator gets system analytics');

    [$personalSql, $personalParams] = $scopes->predicate(4, 'requirements', 'r');
    $t->contains('r.assigned_exec_id = :ds_uid', $personalSql, 'personal charts must filter by the signed-in executive');
    $t->same(4, $personalParams['ds_uid'] ?? null, 'the personal scope must use the signed-in user id');

    [$departmentSql] = $scopes->predicate(2, 'requirements', 'r');
    $t->contains("it_executive", $departmentSql, 'department charts must use IT Executive membership');

    [$systemSql, $systemParams] = $scopes->predicate(1, 'inspections', 'i');
    $t->same('1=1', $systemSql, 'system charts must use every row');
    $t->same([], $systemParams, 'system charts need no user parameter');

    [$relatedSql] = $scopes->predicate(3, 'damage', 'd');
    $t->ok(strpos($relatedSql, ':ds_uid') === false, 'related charts must not fall back to a personal id filter');

    $chartsView = (string) file_get_contents(BASE_PATH . '/app/Views/dashboard/charts.php');
    $t->ok(strpos($chartsView, 'scope_label') === false, 'dashboard analytics must not render the scope label');

    $sessionBackup = $_SESSION;
    $serverBackup = $_SERVER;
    $authBackup = \App\Support\Container::get('auth.user');
    $kernelBackup = \App\Support\Container::get('kernel');

    $dispatch = static function (int $userId, string $uri): string {
        $_SESSION = [
            'user_id'          => $userId,
            'created_at'       => time(),
            'last_activity_at' => time(),
            'reauth_at'        => time(),
        ];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $uri;

        \App\Support\Container::forget('auth.user');
        $router = new \App\Support\Router();
        $router->load(require BASE_PATH . '/routes/web.php');
        $kernel = new \App\Http\Kernel($router);
        \App\Support\Container::set('kernel', $kernel);

        return $kernel->handle(\App\Support\Request::capture())->body();
    };

    try {
        $t->contains('data-chart-scope="personal"', $dispatch(4, '/dashboard'), 'the executive dashboard must render personal charts');
        $t->contains('data-chart-scope="department"', $dispatch(2, '/dashboard'), 'the manager dashboard must render department charts');
        $t->contains('data-chart-scope="leadership"', $dispatch(3, '/dashboard'), 'the director dashboard must render leadership overview charts');
        $t->contains('data-chart-scope="system"', $dispatch(1, '/admin'), 'the admin dashboard must render system charts');
    } finally {
        $_SESSION = $sessionBackup;
        $_SERVER = $serverBackup;
        if ($authBackup !== null) {
            \App\Support\Container::set('auth.user', $authBackup);
        } else {
            \App\Support\Container::forget('auth.user');
        }
        if ($kernelBackup !== null) {
            \App\Support\Container::set('kernel', $kernelBackup);
        } else {
            \App\Support\Container::forget('kernel');
        }
    }
});

$run('result chart has only pass and fail and empty charts are hidden', static function (TestAssertions $t): void {
    $controller = new \App\Http\Controllers\DashboardController();
    $method = new ReflectionMethod($controller, 'dashboardCharts');
    $method->setAccessible(true);
    $scopes = new \App\Services\DashboardScopeService();

    // These graphs are administrator-controlled. Use their built-in audiences
    // for this check and restore the exact saved choices before leaving.
    $visibilityBackups = [];
    foreach (['requirements_by_status', 'requirements_by_block', 'submitted_results'] as $chartKey) {
        $visibilityKey = \App\Services\DashboardChartService::settingKey($chartKey);
        $visibilityBackups[$visibilityKey] = \App\Support\Database::fetchOne(
            'SELECT setting_value, value_type, updated_by, updated_at
               FROM system_settings WHERE setting_key = :key',
            ['key' => $visibilityKey]
        );
        SettingService::set($visibilityKey, ['enabled' => true, 'mode' => 'all', 'user_ids' => []], 1);
    }
    SettingService::flush();
    $restoreVisibility = static function () use ($visibilityBackups): void {
        foreach ($visibilityBackups as $visibilityKey => $backup) {
            if ($backup === null) {
                \App\Support\Database::execute(
                    'DELETE FROM system_settings WHERE setting_key = :key',
                    ['key' => $visibilityKey]
                );
                continue;
            }
            \App\Support\Database::execute(
                'UPDATE system_settings
                    SET setting_value = :value, value_type = :type, updated_by = :actor, updated_at = :updated
                  WHERE setting_key = :key',
                [
                    'value'   => (string) ($backup['setting_value'] ?? ''),
                    'type'    => (string) ($backup['value_type'] ?? 'json'),
                    'actor'   => $backup['updated_by'] !== null ? (int) $backup['updated_by'] : null,
                    'updated' => (string) ($backup['updated_at'] ?? date('Y-m-d H:i:s')),
                    'key'     => $visibilityKey,
                ]
            );
        }
        SettingService::flush();
    };

    // A scope with no assignments, inspections or damage reports has zero
    // values everywhere; no canvas should be emitted for it.
    $emptyCharts = $method->invoke($controller, 999999, $scopes);
    $t->same([], $emptyCharts['items'], 'an all-zero dashboard scope must not render any charts');

    $source = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/DashboardController.php');
    $t->contains("i.result IN ('pass','fail')", $source, 'result chart query must ignore non pass/fail results');
    $t->contains("'labels' => ['Pass', 'Fail']", $source, 'result chart must expose only Pass and Fail');
    $t->ok(strpos($source, "'labels' => ['Pass', 'Fail', 'Partial']") === false, 'result chart must not offer a Partial option');

    $operation = new ReflectionMethod($controller, 'operationStats');
    $operation->setAccessible(true);
    $operationStats = $operation->invoke($controller);
    $managerCharts = $method->invoke($controller, 2, $scopes, $operationStats['by_block'] ?? []);
    $chartById = [];
    foreach ($managerCharts['items'] as $item) {
        $chartById[(string) ($item['id'] ?? '')] = $item;
    }

    $statusChart = $chartById['dashboard-chart-requirements'] ?? [];
    $blockChart = $chartById['dashboard-chart-requirements-by-block'] ?? [];
    $t->same('bar', (string) ($statusChart['type'] ?? ''), 'overlapping open/overdue counts must use bars, not pie slices');
    $t->contains('Open includes overdue', (string) ($statusChart['note'] ?? ''), 'the status chart must explain that overdue is a subset of open');
    $t->same(['#2a7fde', '#e0a23a', '#e06a6a'], $statusChart['colors'] ?? [], 'open, overdue and missed must keep distinct chart colors');

    $blockTotals = [];
    foreach ((array) ($blockChart['series'] ?? []) as $series) {
        $blockTotals[(string) ($series['label'] ?? '')] = array_sum(array_map('intval', (array) ($series['values'] ?? [])));
    }
    foreach (['Open' => 0, 'Overdue' => 1, 'Missed' => 2] as $label => $index) {
        $t->same(
            (int) ($blockTotals[$label] ?? -1),
            (int) ($statusChart['values'][$index] ?? -2),
            'status and block charts must agree on ' . $label
        );
    }

    $chartsView = (string) file_get_contents(BASE_PATH . '/app/Views/dashboard/charts.php');
    $t->contains('No chart data is available', $chartsView, 'chart partial must keep its empty-state guard');
    $t->contains("isset(\$chart['series'])", $chartsView, 'chart partial must pass multi-series data to the canvas');

    $chartJs = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
    $t->contains('config.series', $chartJs, 'dashboard charts must render multi-series datasets');

    $template = \App\Support\Database::fetchOne('SELECT id, version, name FROM checklist_templates ORDER BY id LIMIT 1');
    $lab = \App\Support\Database::fetchOne('SELECT id, block_id FROM labs ORDER BY id LIMIT 1');
    if ($template === null || $lab === null) {
        $t->ok(true, 'result chart fixture check skipped (no template or lab available)');
        $restoreVisibility();

        return;
    }

    $rollback = new class extends \RuntimeException {
    };
    $token = substr(md5((string) microtime(true)), 0, 8);

    try {
        \App\Support\Database::transaction(static function () use (
            $t,
            $rollback,
            $controller,
            $method,
            $scopes,
            $template,
            $lab,
            $token
        ): void {
            $userId = (int) \App\Support\Database::insert(
                'INSERT INTO users
                    (uuid, full_name, email, email_normalized, password_hash, status, auth_provider, created_at, updated_at)
                 VALUES
                    (:uuid, :name, :email, :email, :hash, \'active\', \'local\', NOW(6), NOW(6))',
                [
                    'uuid'  => 'test-chart-' . $token,
                    'name'  => 'TEST chart scope',
                    'email' => 'test-chart-' . $token . '@example.invalid',
                    'hash'  => 'not-a-real-password',
                ]
            );
            $scheduleId = (int) \App\Support\Database::insert(
                'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, active_to, is_active, created_at, updated_at)
                 VALUES (:name, :template, \'Asia/Karachi\', \'weekly_fixed\', 1, CURDATE(), CURDATE(), 1, NOW(6), NOW(6))',
                ['name' => 'TEST chart schedule', 'template' => (int) $template['id']]
            );
            $slotId = (int) \App\Support\Database::insert(
                'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
                 VALUES (:schedule, 1, 1, \'Chart slot\', \'07:30:00\', \'21:00:00\', 0, 1, NOW(6), NOW(6))',
                ['schedule' => $scheduleId]
            );
            $periodId = (int) \App\Support\Database::insert(
                'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
                 VALUES (:schedule, :slot, :cycle, :label, :when, :when, :when, \'open\', NOW(6), NOW(6))',
                [
                    'schedule' => $scheduleId,
                    'slot'     => $slotId,
                    'cycle'    => 'TEST-CHART-' . $token,
                    'label'    => 'TEST chart period',
                    'when'     => gmdate('Y-m-d H:i:s'),
                ]
            );

            foreach (['pass', 'fail', 'partial'] as $index => $result) {
                \App\Support\Database::insert(
                    'INSERT INTO inspections
                        (reference_number, period_id, schedule_id, slot_id, block_id, lab_id,
                         template_id, template_version, template_name_snapshot, inspector_id, assigned_exec_id,
                         submission_no, inspection_date, submitted_at, result, status, created_by, created_at, updated_at)
                     VALUES
                        (:reference, :period, :schedule, :slot, :block, :lab,
                         :template, :version, :template_name, :user_id, :user_id,
                         :submission_no, :inspection_date, :submitted_at, :result, \'submitted\', 1, NOW(6), NOW(6))',
                    [
                        'reference'       => 'TEST-CHART-' . strtoupper($result) . '-' . $token,
                        'period'          => $periodId,
                        'schedule'        => $scheduleId,
                        'slot'            => $slotId,
                        'block'           => (int) $lab['block_id'],
                        'lab'             => (int) $lab['id'],
                        'template'        => (int) $template['id'],
                        'version'         => (int) $template['version'],
                        'template_name'   => (string) $template['name'],
                        'user_id'         => $userId,
                        'submission_no'   => $index + 1,
                        'inspection_date' => gmdate('Y-m-d'),
                        'submitted_at'    => gmdate('Y-m-d H:i:s'),
                        'result'          => $result,
                    ]
                );
            }

            $charts = $method->invoke($controller, $userId, $scopes);
            $byId = [];
            foreach ($charts['items'] as $chart) {
                $byId[(string) $chart['id']] = $chart;
            }

            $t->ok(isset($byId['dashboard-chart-results']), 'the result chart must render when pass/fail data exists');
            $t->same(['Pass', 'Fail'], $byId['dashboard-chart-results']['labels'] ?? null, 'result chart labels must be Pass and Fail only');
            $t->same([1, 1], array_values($byId['dashboard-chart-results']['values'] ?? []), 'a partial result must not appear in the result chart');
            $t->same(2, count($byId['dashboard-chart-results']['colors'] ?? []), 'result chart colours must match its two labels');
            $t->ok(!isset($byId['dashboard-chart-requirements']), 'zero requirement values must not render a chart');
            $t->ok(!isset($byId['dashboard-chart-damage']), 'zero damage values must not render a chart');

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    }
    $restoreVisibility();
});

$run('empty result tables are omitted instead of rendered', static function (TestAssertions $t): void {
    $emptyTableViews = [
        ['app/Views/inspections/index.php', '$requirements'],
        ['app/Views/inspections/index.php', '$history'],
        ['app/Views/inspections/index.php', '$allInspections'],
        ['app/Views/inspections/show.php', '$answers'],
        ['app/Views/damage/index.php', '$items'],
        ['app/Views/admin/users/show.php', '$effective'],
        ['app/Views/admin/users/index.php', '$users'],
        ['app/Views/admin/schedules/index.php', '$items'],
        ['app/Views/admin/schedules/show.php', '$slots'],
        ['app/Views/admin/schedules/show.php', '$scheduleLabs'],
        ['app/Views/admin/checklists/index.php', '$templates'],
        ['app/Views/admin/labs/index.php', '$labs'],
        ['app/Views/admin/blocks/index.php', '$blocks'],
        ['app/Views/admin/inspections/index.php', '$requirements'],
        ['app/Views/admin/inspections/index.php', '$items'],
        ['app/Views/admin/inspection-periods/index.php', '$periods'],
        ['app/Views/admin/assignments/index.php', '$assignments'],
        ['app/Views/admin/audit/index.php', '$entries'],
        ['app/Views/reports/weekly.php', '$items'],
        ['app/Views/reports/damage.php', '$items'],
        ['app/Views/reports/compliance.php', '$items'],
        ['app/Views/reports/failures.php', '$items'],
        ['app/Views/reports/outstanding.php', '$items'],
        ['app/Views/reports/quick_assets.php', '$items'],
        ['app/Views/reports/block.php', '$items'],
        ['app/Views/reports/lab_history.php', '$items'],
        ['app/Views/reports/shared.php', '$rows'],
        ['app/Views/reports/index.php', '$shares'],
        ['app/Views/reports/index.php', '$generations'],
    ];

    foreach ($emptyTableViews as [$file, $variable]) {
        $source = (string) file_get_contents(BASE_PATH . '/' . $file);
        $t->contains($variable . ' === []', $source, $file . ' must branch on an empty ' . $variable . ' collection');
    }

    $sessionBackup = $_SESSION;
    $serverBackup = $_SERVER;
    $getBackup = $_GET;
    $authBackup = \App\Support\Container::get('auth.user');
    $kernelBackup = \App\Support\Container::get('kernel');
    $token = substr(md5((string) microtime(true)), 0, 8);

    $dispatch = static function (string $uri, array $query = []) {
        $_GET = $query;
        $_SESSION = [
            'user_id'          => 1,
            'created_at'       => time(),
            'last_activity_at' => time(),
            'reauth_at'        => time(),
        ];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = $uri;

        \App\Support\Container::forget('auth.user');
        $router = new \App\Support\Router();
        $router->load(require BASE_PATH . '/routes/web.php');
        $kernel = new \App\Http\Kernel($router);
        \App\Support\Container::set('kernel', $kernel);

        return $kernel->handle(\App\Support\Request::capture());
    };

    try {
        $usersResponse = $dispatch('/admin/users', ['search' => 'TEST-NO-MATCH-' . $token]);
        $usersBody = $usersResponse->body();
        $t->same(200, $usersResponse->status(), 'an empty filtered user list must still render');
        $t->contains('No accounts match the current filters.', $usersBody, 'the empty user list must show a text message');
        $t->ok(strpos($usersBody, '<table') === false, 'the empty user list must not render a table');

        $auditResponse = $dispatch('/admin/audit-logs', ['search' => 'TEST-NO-MATCH-' . $token]);
        $auditBody = $auditResponse->body();
        $t->same(200, $auditResponse->status(), 'an empty filtered audit list must still render');
        $t->contains('No audit entries match the current filters.', $auditBody, 'the empty audit list must show a text message');
        $t->ok(strpos($auditBody, '<table') === false, 'the empty audit list must not render a table');
    } finally {
        $_GET = $getBackup;
        $_SESSION = $sessionBackup;
        $_SERVER = $serverBackup;
        if ($authBackup !== null) {
            \App\Support\Container::set('auth.user', $authBackup);
        } else {
            \App\Support\Container::forget('auth.user');
        }
        if ($kernelBackup !== null) {
            \App\Support\Container::set('kernel', $kernelBackup);
        } else {
            \App\Support\Container::forget('kernel');
        }
    }
});

$run('inspection register default requirement filter excludes missed', static function (TestAssertions $t): void {
    $view = (string) file_get_contents(BASE_PATH . '/app/Views/admin/inspections/index.php');
    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/InspectionRegisterController.php');

    $t->contains('<option value="">Open</option>', $view, 'the default requirement filter must be labelled Open');
    $t->ok(strpos($view, 'Open/Missed') === false, 'the default filter must not claim to include missed work');
    $t->contains('<option value="missed"', $view, 'missed work must keep its own filter option');
    $t->contains(
        "r.status IN ('pending','overdue','reinspection_required')",
        $controller,
        'the default requirement query must omit missed rows'
    );

    $templateId = (int) \App\Support\Database::fetchValue('SELECT template_id FROM inspection_schedules ORDER BY id LIMIT 1');
    $lab = \App\Support\Database::fetchOne('SELECT id, block_id FROM labs ORDER BY id LIMIT 1');
    if ($templateId <= 0 || $lab === null) {
        $t->ok(true, 'inspection register filter check skipped (no template or lab available)');

        return;
    }

    $sessionBackup = $_SESSION;
    $serverBackup = $_SERVER;
    $getBackup = $_GET;
    $authBackup = \App\Support\Container::get('auth.user');
    $kernelBackup = \App\Support\Container::get('kernel');
    $rollback = new class extends \RuntimeException {
    };
    $token = substr(md5((string) microtime(true)), 0, 8);
    $label = 'TEST register missed requirement ' . $token;

    try {
        \App\Support\Database::transaction(static function () use (
            $t,
            $rollback,
            $templateId,
            $lab,
            $label,
            $token
        ): void {
            $scheduleId = (int) \App\Support\Database::insert(
                'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, active_to, is_active, created_at, updated_at)
                 VALUES (:name, :template, \'Asia/Karachi\', \'weekly_fixed\', 1, CURDATE(), CURDATE(), 1, NOW(6), NOW(6))',
                ['name' => 'TEST register filter schedule', 'template' => $templateId]
            );
            $slotId = (int) \App\Support\Database::insert(
                'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
                 VALUES (:schedule, 1, 1, \'Missed slot\', \'07:30:00\', \'21:00:00\', 0, 1, NOW(6), NOW(6))',
                ['schedule' => $scheduleId]
            );
            $periodId = (int) \App\Support\Database::insert(
                'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
                 VALUES (:schedule, :slot, :cycle, :label, :when, :when, :when, \'closed\', NOW(6), NOW(6))',
                [
                    'schedule' => $scheduleId,
                    'slot'     => $slotId,
                    'cycle'    => 'TR-' . substr($token, 0, 6),
                    'label'    => $label,
                    'when'     => gmdate('Y-m-d H:i:s', time() - 7200),
                ]
            );
            \App\Support\Database::insert(
                'INSERT INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
                 VALUES (:period, :lab, :block, 4, \'missed\', :when, NOW(6), NOW(6))',
                [
                    'period' => $periodId,
                    'lab'    => (int) $lab['id'],
                    'block'  => (int) $lab['block_id'],
                    'when'   => gmdate('Y-m-d H:i:s', time() - 7200),
                ]
            );

            $dispatch = static function (array $query) {
                $_GET = $query;
                $_POST = [];
                $_SESSION = [
                    'user_id'          => 1,
                    'created_at'       => time(),
                    'last_activity_at' => time(),
                    'reauth_at'        => time(),
                ];
                $_SERVER['REQUEST_METHOD'] = 'GET';
                $_SERVER['REQUEST_URI'] = '/admin/inspection-register';

                \App\Support\Container::forget('auth.user');
                $router = new \App\Support\Router();
                $router->load(require BASE_PATH . '/routes/web.php');
                $kernel = new \App\Http\Kernel($router);
                \App\Support\Container::set('kernel', $kernel);

                return $kernel->handle(\App\Support\Request::capture());
            };

            $defaultResponse = $dispatch([]);
            $defaultBody = $defaultResponse->body();
            $t->same(200, $defaultResponse->status(), 'the inspection register must render with the default Open filter');
            $t->ok(strpos($defaultBody, $label) === false, 'missed requirements must not appear under the default Open filter');

            $missedResponse = $dispatch(['req_status' => 'missed']);
            $missedBody = $missedResponse->body();
            $t->same(200, $missedResponse->status(), 'the inspection register must render with the Missed filter');
            $t->contains($label, $missedBody, 'the Missed filter must still show missed requirements');

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        $_GET = $getBackup;
        $_SESSION = $sessionBackup;
        $_SERVER = $serverBackup;
        if ($authBackup !== null) {
            \App\Support\Container::set('auth.user', $authBackup);
        } else {
            \App\Support\Container::forget('auth.user');
        }
        if ($kernelBackup !== null) {
            \App\Support\Container::set('kernel', $kernelBackup);
        } else {
            \App\Support\Container::forget('kernel');
        }
    }
});

$run('tablet and phone navigation opens from a hamburger drawer', static function (TestAssertions $t): void {
    $layout = (string) file_get_contents(BASE_PATH . '/app/Views/layouts/app.php');
    $css = (string) file_get_contents(BASE_PATH . '/public/assets/css/app.css');
    $js = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');

    $asideStart = strpos($layout, '<aside class="app-sidebar" id="app-sidebar">');
    $asideEnd = $asideStart === false ? false : strpos($layout, '</aside>', $asideStart);
    $t->ok($asideStart !== false && $asideEnd !== false, 'the sidebar must have a stable drawer target');
    $sidebarMarkup = $asideStart === false || $asideEnd === false
        ? ''
        : substr($layout, $asideStart, $asideEnd - $asideStart);

    foreach ([
        '>Main<',
        '>Dashboard<',
        '>Inspections<',
        '>My Inspections<',
        '>Damage Reports<',
        '>Reports<',
        '>Schedules<',
        '>Administration<',
        '>Inspection Periods<',
        '>Sign out<',
    ] as $label) {
        $t->contains($label, $sidebarMarkup, 'the drawer must contain the requested navigation label ' . $label);
    }

    $t->contains('data-sidebar-toggle', $layout, 'the app header must expose a hamburger toggle');
    $t->contains('aria-controls="app-sidebar"', $layout, 'the toggle must point at the sidebar drawer');
    $t->contains('aria-expanded="false"', $layout, 'the drawer must start closed');
    $t->contains('data-sidebar-close', $layout, 'the drawer needs a backdrop and close control');

    $t->contains('@media (max-width: 1080px)', $css, 'tablet and phone widths must use the drawer layout');
    $t->contains('grid-template-columns: 1fr;', $css, 'the narrow layout must not reserve a visible sidebar column');
    $t->contains('body.sidebar-open .app-sidebar {', $css, 'the drawer must open only through the body state class');
    $t->contains('transform: translate3d(-102%, 0, 0);', $css, 'the closed drawer must sit off-canvas');
    $t->contains('.sidebar-backdrop {', $css, 'the drawer needs a dismissable backdrop');
    $t->contains('display: inline-flex;', $css, 'the hamburger and close controls must appear at narrow widths');

    $t->contains('function setSidebarOpen(', $js, 'drawer state changes must go through one helper');
    $t->contains("querySelectorAll('[data-sidebar-close]')", $js, 'backdrop and close button must dismiss the drawer');
    $t->contains("event.key === 'Escape'", $js, 'Escape must dismiss the drawer');
    $t->contains("matchMedia('(max-width: 1080px)')", $js, 'the drawer state must track the narrow breakpoint');
});

$run('confirmations use a modal with animated toast feedback', static function (TestAssertions $t): void {
    $js = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
    $layout = (string) file_get_contents(BASE_PATH . '/app/Views/layouts/app.php');
    $css = (string) file_get_contents(BASE_PATH . '/public/assets/css/app.css');

    $t->ok(strpos($js, 'window.confirm') === false, 'browser confirmation dialogs must be removed');
    $t->contains('function confirmAction(', $js, 'confirmations must go through one shared modal helper');
    $t->contains('function showToast(', $js, 'confirmed actions must raise an animated toast');
    $t->contains('function initDashboardCharts(', $js, 'dashboard charts must be initialised from external JavaScript');
    $t->contains("id=\"confirm-action-modal\"", $layout, 'the app shell must provide the confirmation modal');
    $t->contains('id="inslab-toast-stack"', $layout, 'the app shell must provide the toast stack');
    $t->contains('assets/vendor/chartjs/chart.umd.min.js', $layout, 'charts must use the local CSP-safe Chart.js asset');
    $t->contains('@keyframes inslab-toast-in', $css, 'toasts must animate in');
    $t->contains('@keyframes inslab-toast-out', $css, 'toasts must animate out');
    $t->contains('.chart-card {', $css, 'chart cards need their own shrink-safe wrapper');
    $t->contains('.chart-canvas-wrap {', $css, 'chart canvases need a bounded responsive wrapper');
    $t->contains('width: min(24rem, calc(100vw - 2rem));', $css, 'toast stacks must fit narrow screens');
    $t->contains('    .toast-stack {' . "\n" . '        left: 1rem;', $css, 'toast stacks must become full-width on phones');
});

$run('inspection period bulk delete is wired and constraint-safe', static function (TestAssertions $t): void {
    $routes = require BASE_PATH . '/routes/web.php';
    $bulk = null;
    foreach ($routes as $route) {
        if (($route['name'] ?? '') === 'admin.inspection_periods.bulk') {
            $bulk = $route;
            break;
        }
    }

    $t->ok(is_array($bulk), 'the inspection-period bulk route must be registered');
    if (is_array($bulk)) {
        $t->same('POST', (string) ($bulk['method'] ?? ''), 'bulk delete must be a POST route');
        $t->same('/admin/inspection-periods/bulk', (string) ($bulk['path'] ?? ''), 'bulk delete path');
        $t->same('inspection_periods.manage|schedules.manage', (string) ($bulk['permission'] ?? ''), 'bulk delete permission');
        $t->same('bulk', (string) ($bulk['action'][1] ?? ''), 'bulk delete controller action');
        $t->ok(in_array('csrf', (array) ($bulk['middleware'] ?? []), true), 'bulk delete must require CSRF');
    }

    $view = (string) file_get_contents(BASE_PATH . '/app/Views/admin/inspection-periods/index.php');
    $t->contains('id="bulk-form-periods"', $view, 'the period list needs a bulk form');
    $t->contains('data-bulk-form data-bulk-item=".periodChk"', $view, 'the bulk form must use the shared selection helper');
    $t->contains('data-bulk-select-all=".periodChk"', $view, 'select-all must target only the visible page rows');
    $t->contains('name="ids[]"', $view, 'row checkboxes must submit their period ids');
    $t->contains('form="bulk-form-periods"', $view, 'row checkboxes must belong to the bulk form');
    $t->contains('value="delete"', $view, 'normal bulk delete must be offered');
    $t->contains('value="force_delete"', $view, 'administrator bulk force delete must be offered');
    $t->contains('<?php if ($canForceDelete): ?>', $view, 'bulk force delete must be permission-gated');

    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/InspectionPeriodController.php');
    $t->contains('public function bulk()', $controller, 'the controller must expose the bulk action');
    $t->contains('AdminDeletionService::forPeriod($id)', $controller, 'bulk delete must reuse the normal delete safety check');
    $t->contains('AdminForceDeleteService::period($id)', $controller, 'bulk force delete must reuse the transactional force-delete service');
    $t->contains("if (\$action === 'force_delete' && !\$this->canAny(['system.config', 'system.force_delete']))", $controller, 'bulk force delete must require force-delete access');
    $t->contains("'bulk' => true", $controller, 'bulk deletions must be marked in the audit trail');

    $js = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
    $t->contains('[data-bulk-form]', $js, 'the shared bulk helper must handle the new form');
    $t->contains('form.requestSubmit(applyButton)', $js, 'confirmed bulk actions must use requestSubmit');

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $template = \App\Support\Database::fetchOne('SELECT id, name, version FROM checklist_templates ORDER BY id LIMIT 1');
    if ($template === null) {
        $t->ok(true, 'inspection-period bulk delete integration check skipped (no checklist template available)');

        return;
    }

    $authBackup = \App\Support\Container::get('auth.user');
    $sessionBackup = $_SESSION;
    $db = \App\Support\Database::pdo();
    $rollback = new class extends \RuntimeException {
    };
    $token = substr(md5((string) microtime(true)), 0, 8);
    $day = gmdate('Y-m-d', strtotime('+7 days'));
    $closeDay = gmdate('Y-m-d', strtotime('+9 days'));

    try {
        $db->beginTransaction();

        $blockId = \App\Support\Database::insert(
            'INSERT INTO blocks (code, name, is_active, sort_order, created_at, updated_at)
             VALUES (:code, :name, 1, 0, NOW(6), NOW(6))',
            ['code' => 'TBP-' . $token, 'name' => 'TEST bulk-period block ' . $token]
        );
        $labId = \App\Support\Database::insert(
            'INSERT INTO labs (block_id, code, name, is_active, requires_inspection, sort_order, created_at, updated_at)
             VALUES (:block, :code, :name, 1, 1, 0, NOW(6), NOW(6))',
            ['block' => $blockId, 'code' => 'TBL-' . $token, 'name' => 'TEST bulk-period lab']
        );
        $scheduleId = \App\Support\Database::insert(
            'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, is_active, created_at, updated_at)
             VALUES (:name, :template, \'Asia/Karachi\', \'weekly_fixed\', 1, :today, 1, NOW(6), NOW(6))',
            ['name' => 'TEST bulk-period schedule ' . $token, 'template' => (int) $template['id'], 'today' => gmdate('Y-m-d')]
        );
        $slotId = \App\Support\Database::insert(
            'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
             VALUES (:schedule, 1, 1, \'Bulk slot\', \'07:30:00\', \'16:00:00\', 0, 1, NOW(6), NOW(6))',
            ['schedule' => $scheduleId]
        );

        $createPeriod = static function (string $suffix, string $opensAt) use ($scheduleId, $slotId, $day, $closeDay, $token): int {
            return \App\Support\Database::insert(
                'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
                 VALUES (:schedule, :slot, :cycle, :label, :opens, :due, :closes, \'open\', NOW(6), NOW(6))',
                [
                    'schedule' => $scheduleId,
                    'slot'     => $slotId,
                    'cycle'    => 'TB-' . substr($token, 0, 5) . $suffix,
                    'label'    => 'TEST bulk period ' . $suffix,
                    'opens'    => $day . ' ' . $opensAt,
                    'due'      => $day . ' 16:00:00',
                    'closes'   => $closeDay . ' 21:00:00',
                ]
            );
        };
        $safePeriodId = $createPeriod('A', '07:30:00');
        $guardedPeriodId = $createPeriod('B', '08:30:00');

        $requirementId = \App\Support\Database::insert(
            'INSERT INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
             VALUES (:period, :lab, :block, 4, \'pending\', :due, NOW(6), NOW(6))',
            ['period' => $safePeriodId, 'lab' => $labId, 'block' => $blockId, 'due' => $day . ' 16:00:00']
        );
        $inspectionId = \App\Support\Database::insert(
            'INSERT INTO inspections
                (reference_number, period_id, schedule_id, slot_id, block_id, lab_id,
                 template_id, template_version, template_name_snapshot, inspector_id, assigned_exec_id,
                 submission_no, inspection_date, submitted_at, result, status, created_by, created_at, updated_at)
             VALUES
                (:reference, :period, :schedule, :slot, :block, :lab,
                 :template, :version, :template_name, 4, 4,
                 1, :inspection_date, :submitted_at, \'pass\', \'submitted\', 1, NOW(6), NOW(6))',
            [
                'reference'       => 'TEST-BULK-' . $token,
                'period'          => $guardedPeriodId,
                'schedule'        => $scheduleId,
                'slot'            => $slotId,
                'block'           => $blockId,
                'lab'             => $labId,
                'template'        => (int) $template['id'],
                'version'         => (int) $template['version'],
                'template_name'   => (string) $template['name'],
                'inspection_date' => $day,
                'submitted_at'    => gmdate('Y-m-d H:i:s'),
            ]
        );
        \App\Support\Database::insert(
            'INSERT INTO damage_reports
                (reference_number, inspection_id, block_id, lab_id, title, description, severity,
                 status, reported_by, reported_at, created_at, updated_at)
             VALUES
                (:reference, :inspection, :block, :lab, :title, :description, \'medium\',
                 \'reported\', 4, :reported_at, NOW(6), NOW(6))',
            [
                'reference'   => 'TEST-BULK-DAM-' . $token,
                'inspection'  => $inspectionId,
                'block'       => $blockId,
                'lab'         => $labId,
                'title'       => 'TEST bulk damage',
                'description' => 'TEST bulk damage row for bulk force-delete coverage',
                'reported_at' => gmdate('Y-m-d H:i:s'),
            ]
        );

        \App\Support\Container::set('auth.user', [
            'id'         => 1,
            'full_name'  => 'System Administrator',
            'role_codes' => ['system_administrator'],
        ]);

        $controllerObject = new \App\Http\Controllers\Admin\InspectionPeriodController();
        $invoke = static function (string $action, array $ids) use ($controllerObject): void {
            $request = new Request('POST', '/admin/inspection-periods/bulk', [], [
                'bulk_action' => $action,
                'ids'         => $ids,
            ]);
            $controllerObject->setContext($request);
            $controllerObject->bulk();
        };

        $_SESSION['_flash']['new'] = [];
        $invoke('delete', [$safePeriodId, $guardedPeriodId]);
        $t->same(0, (int) \App\Support\Database::fetchValue('SELECT COUNT(*) FROM inspection_periods WHERE id = :id', ['id' => $safePeriodId]), 'periods without inspections must be deleted in bulk');
        $t->same(1, (int) \App\Support\Database::fetchValue('SELECT COUNT(*) FROM inspection_periods WHERE id = :id', ['id' => $guardedPeriodId]), 'normal bulk delete must skip periods with inspections');
        $t->same(0, (int) \App\Support\Database::fetchValue('SELECT COUNT(*) FROM inspection_requirements WHERE id = :id', ['id' => $requirementId]), 'normal bulk delete must cascade generated requirements');
        $normalFlash = (string) ($_SESSION['_flash']['new']['success'] ?? '');
        $t->contains('1 skipped', $normalFlash, 'skipped periods must be reported to the administrator');
        $t->contains('Cannot delete', $normalFlash, 'the normal delete blocker must be explained');

        $_SESSION['_flash']['new'] = [];
        $invoke('force_delete', [$guardedPeriodId]);
        $t->same(0, (int) \App\Support\Database::fetchValue('SELECT COUNT(*) FROM inspection_periods WHERE id = :id', ['id' => $guardedPeriodId]), 'bulk force delete must remove a guarded period');
        $t->same(0, (int) \App\Support\Database::fetchValue('SELECT COUNT(*) FROM inspections WHERE id = :id', ['id' => $inspectionId]), 'bulk force delete must remove linked inspections');
        $forceFlash = (string) ($_SESSION['_flash']['new']['success'] ?? '');
        $t->contains('1 inspection(s)', $forceFlash, 'the force-delete summary must include removed inspections');
        $t->contains('1 linked damage report(s)', $forceFlash, 'the force-delete summary must include removed damage reports');

        $auditRows = \App\Support\Database::fetchAll(
            'SELECT action, changes FROM audit_logs
             WHERE entity_type = \'inspection_period\' AND entity_id IN (:safe, :guarded)
             ORDER BY id',
            ['safe' => (string) $safePeriodId, 'guarded' => (string) $guardedPeriodId]
        );
        $auditActions = array_map(static fn ($row) => (string) ($row['action'] ?? ''), $auditRows);
        $t->ok(in_array('inspection_periods.deleted', $auditActions, true), 'bulk normal delete must write an audit entry');
        $t->ok(in_array('inspection_periods.force_deleted', $auditActions, true), 'bulk force delete must write an audit entry');
        foreach ($auditRows as $row) {
            $changes = json_decode((string) ($row['changes'] ?? ''), true);
            $t->same(true, (bool) ($changes['bulk'] ?? false), 'bulk audit entries must be marked as bulk actions');
        }

        \App\Support\Container::set('auth.user', [
            'id'         => 4,
            'full_name'  => 'Mr. S. Mohib Shah',
            'role_codes' => ['it_executive'],
        ]);
        $denied = false;
        try {
            $invoke('force_delete', [$guardedPeriodId]);
        } catch (\App\Support\HttpException $e) {
            $denied = $e->getStatusCode() === 403;
        }
        $t->ok($denied, 'bulk force delete must reject users without force-delete permission');

        throw $rollback;
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $_SESSION = $sessionBackup;
        if ($authBackup !== null) {
            \App\Support\Container::set('auth.user', $authBackup);
        } else {
            \App\Support\Container::forget('auth.user');
        }
    }
});

$run('login screen uses a compact phone layout', static function (TestAssertions $t): void {
    $css = (string) file_get_contents(BASE_PATH . '/public/assets/css/app.css');
    $start = strpos($css, '@media (max-width: 575.98px)');
    $t->ok($start !== false, 'the small-phone breakpoint must exist');

    if ($start === false) {
        return;
    }

    $phoneCss = substr($css, $start);
    $end = strpos($phoneCss, "\n}");
    $phoneCss = $end === false ? $phoneCss : substr($phoneCss, 0, $end);

    $t->contains(
        "    .brand-message,\n    .inspection-badge {\n        display: none;\n    }",
        $phoneCss,
        'long brand copy and the portal badge must collapse on phones'
    );
    $t->contains('padding: 1.1rem 1rem 1.2rem;', $phoneCss, 'the form panel must use compact phone padding');
    $t->contains('margin-bottom: 0.85rem;', $phoneCss, 'the form header must be tighter on phones');
    $t->contains('padding: 0.75rem 1rem;', $phoneCss, 'the login button must shrink on phones');

    $view = (string) file_get_contents(BASE_PATH . '/app/Views/auth/login.php');
    $t->contains('class="login-container"', $view, 'the login markup must keep the responsive container');
});

$run('assignment edits propagate to open requirements and preserve submissions', static function (TestAssertions $t): void {
    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/AssignmentController.php');
    $updateStart = strpos($controller, 'public function update()');
    $updateEnd = $updateStart === false ? false : strpos($controller, 'public function destroy()', $updateStart);
    $updateSource = $updateStart === false || $updateEnd === false
        ? ''
        : substr($controller, $updateStart, $updateEnd - $updateStart);

    $t->contains("\$this->post('user_id'", $updateSource, 'assignment edits must read the posted executive');
    $t->contains('assertCanManage($actorId, $userId)', $updateSource, 'the new executive must pass the management policy');
    $t->contains("'user_id'        => \$after['user_id']", $updateSource, 'the repository must receive the new executive');
    $t->contains('afterChange(', $updateSource, 'assignment edits must propagate inherited records');

    $serviceSource = (string) file_get_contents(BASE_PATH . '/app/Services/AssignmentService.php');
    $t->contains("r.status IN (\\'pending\\',\\'overdue\\',\\'reinspection_required\\')", $serviceSource, 'only actionable requirements may be reassigned');
    $t->contains('p.closes_at > UTC_TIMESTAMP()', $serviceSource, 'closed windows must never be reopened by reassignment');
    $t->contains("UPDATE inspection_requirements", $serviceSource, 'open requirements must receive the new executive');
    $t->contains('inspection_requirement_reassignments', $serviceSource, 'each change needs a per-requirement history row');
    $t->contains('executiveForLab(', $serviceSource, 'the propagated executive must respect lab-specific precedence');

    $consoleEntry = (string) file_get_contents(BASE_PATH . '/bin/console');
    $t->contains('AssignmentRepairCommand.php', $consoleEntry, 'the repair command must be loadable');
    $t->contains('new AssignmentRepairCommand()', $consoleEntry, 'the repair command must be registered');

    $repairCommand = (string) file_get_contents(BASE_PATH . '/app/Console/Commands/AssignmentRepairCommand.php');
    $t->contains("'assignment'", $repairCommand, 'the repair command must support a single assignment');
    $t->contains("'user'", $repairCommand, 'the repair command must support the replacement executive');

    $template = \App\Support\Database::fetchOne('SELECT id, version, name FROM checklist_templates ORDER BY id LIMIT 1');
    if ($template === null) {
        $t->ok(true, 'assignment propagation integration check skipped (no checklist template available)');

        return;
    }

    $db = \App\Support\Database::pdo();
    $rollback = new class extends \RuntimeException {
    };
    $token = substr(md5((string) microtime(true)), 0, 8);
    $today = gmdate('Y-m-d');
    $day = gmdate('Y-m-d', strtotime('+7 days'));
    $closeDay = gmdate('Y-m-d', strtotime('+9 days'));

    try {
        $db->beginTransaction();

        $blockId = \App\Support\Database::insert(
            'INSERT INTO blocks (code, name, is_active, sort_order, created_at, updated_at)
             VALUES (:code, :name, 1, 0, NOW(6), NOW(6))',
            ['code' => 'TRB-' . $token, 'name' => 'TEST reassignment block ' . $token]
        );
        $labId = \App\Support\Database::insert(
            'INSERT INTO labs (block_id, code, name, is_active, requires_inspection, sort_order, created_at, updated_at)
             VALUES (:block, :code, :name, 1, 1, 0, NOW(6), NOW(6))',
            ['block' => $blockId, 'code' => 'TRL-' . $token, 'name' => 'TEST reassignment lab']
        );
        $lab2Id = \App\Support\Database::insert(
            'INSERT INTO labs (block_id, code, name, is_active, requires_inspection, sort_order, created_at, updated_at)
             VALUES (:block, :code, :name, 1, 1, 1, NOW(6), NOW(6))',
            ['block' => $blockId, 'code' => 'TR2-' . $token, 'name' => 'TEST reassignment lab 2']
        );

        $scheduleId = \App\Support\Database::insert(
            'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, is_active, created_at, updated_at)
             VALUES (:name, :template, \'Asia/Karachi\', \'weekly_fixed\', 1, :today, 1, NOW(6), NOW(6))',
            ['name' => 'TEST reassignment schedule ' . $token, 'template' => (int) $template['id'], 'today' => $today]
        );
        $slotId = \App\Support\Database::insert(
            'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
             VALUES (:schedule, 1, 1, \'Reassignment slot\', \'07:30:00\', \'16:00:00\', 0, 1, NOW(6), NOW(6))',
            ['schedule' => $scheduleId]
        );

        $createPeriod = static function (string $suffix, string $opens) use ($scheduleId, $slotId, $day, $closeDay, $token): int {
            return \App\Support\Database::insert(
                'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
                 VALUES (:schedule, :slot, :cycle, :label, :opens, :due, :closes, \'open\', NOW(6), NOW(6))',
                [
                    'schedule' => $scheduleId,
                    'slot'     => $slotId,
                    'cycle'    => 'TR-' . substr($token, 0, 5) . $suffix,
                    'label'    => 'TEST reassignment window ' . $suffix,
                    'opens'    => $day . ' ' . $opens,
                    'due'      => $day . ' 11:00:00',
                    'closes'   => $closeDay . ' 18:59:59',
                ]
            );
        };
        $pendingPeriodId = $createPeriod('A', '02:30:00');
        $submittedPeriodId = $createPeriod('B', '06:30:00');
        $precedencePeriodId = $createPeriod('C', '10:30:00');

        $createRequirement = static function (int $periodId, int $targetLabId, string $status) use ($blockId, $day): int {
            return \App\Support\Database::insert(
                'INSERT INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
                 VALUES (:period, :lab, :block, 4, :status, :due, NOW(6), NOW(6))',
                [
                    'period' => $periodId,
                    'lab'    => $targetLabId,
                    'block'  => $blockId,
                    'status' => $status,
                    'due'    => $day . ' 11:00:00',
                ]
            );
        };
        $pendingRequirementId = $createRequirement($pendingPeriodId, (int) $labId, 'pending');
        $submittedRequirementId = $createRequirement($submittedPeriodId, (int) $labId, 'submitted');
        $precedenceRequirementId = $createRequirement($precedencePeriodId, (int) $lab2Id, 'pending');

        $inspectionId = \App\Support\Database::insert(
            'INSERT INTO inspections
                (reference_number, requirement_id, period_id, schedule_id, slot_id, block_id, lab_id,
                 template_id, template_version, template_name_snapshot, inspector_id, assigned_exec_id,
                 submission_no, inspection_date, submitted_at, result, failed_count, no_count, na_count,
                 total_count, remarks, status, created_by, created_at, updated_at)
             VALUES
                (:reference, :requirement, :period, :schedule, :slot, :block, :lab,
                 :template, :version, :template_name, 4, 4,
                 1, :inspection_date, :submitted_at, \'pass\', 0, 0, 0,
                 0, NULL, \'submitted\', 2, NOW(6), NOW(6))',
            [
                'reference'      => 'TEST-REASSIGN-' . $token,
                'requirement'    => $submittedRequirementId,
                'period'         => $submittedPeriodId,
                'schedule'       => $scheduleId,
                'slot'           => $slotId,
                'block'          => $blockId,
                'lab'            => $labId,
                'template'       => (int) $template['id'],
                'version'        => (int) $template['version'],
                'template_name'  => (string) $template['name'],
                'inspection_date' => $day,
                'submitted_at'   => gmdate('Y-m-d H:i:s'),
            ]
        );
        \App\Support\Database::execute(
            'UPDATE inspection_requirements SET submitted_inspection_id = :inspection WHERE id = :id',
            ['inspection' => $inspectionId, 'id' => $submittedRequirementId]
        );

        \App\Support\Database::execute(
            'INSERT INTO schedule_labs (schedule_id, lab_id, assigned_exec_id, is_active, created_at, updated_at)
             VALUES (:schedule, :lab, 4, 1, NOW(6), NOW(6))',
            ['schedule' => $scheduleId, 'lab' => $labId]
        );

        $assignments = new \App\Models\AssignmentRepository();
        $service = new \App\Services\AssignmentService($assignments);
        $assignmentId = $assignments->create([
            'user_id'         => 4,
            'assignment_type' => 'lab',
            'lab_id'          => (int) $labId,
            'effective_from'  => $today,
            'effective_to'    => null,
            'is_active'       => 1,
            'note'            => null,
            'assigned_by'     => 2,
        ]);

        $before = $assignments->find($assignmentId);
        $t->ok($before !== null, 'the test assignment must exist');
        $assignments->update($assignmentId, ['user_id' => 50]);
        $after = $assignments->find($assignmentId);
        $service->afterChange($before ?? [], $after ?? [], 2);

        $pending = \App\Support\Database::fetchOne('SELECT assigned_exec_id FROM inspection_requirements WHERE id = :id', ['id' => $pendingRequirementId]);
        $submitted = \App\Support\Database::fetchOne('SELECT assigned_exec_id FROM inspection_requirements WHERE id = :id', ['id' => $submittedRequirementId]);
        $inspection = \App\Support\Database::fetchOne('SELECT inspector_id, assigned_exec_id FROM inspections WHERE id = :id', ['id' => $inspectionId]);
        $target = \App\Support\Database::fetchOne('SELECT assigned_exec_id FROM schedule_labs WHERE schedule_id = :schedule AND lab_id = :lab', [
            'schedule' => $scheduleId,
            'lab'      => $labId,
        ]);

        $t->same(50, (int) ($pending['assigned_exec_id'] ?? 0), 'open requirements must move to the new executive');
        $t->same(4, (int) ($submitted['assigned_exec_id'] ?? 0), 'submitted requirements must keep the original executive');
        $t->same(4, (int) ($inspection['inspector_id'] ?? 0), 'the submitted inspector must never change');
        $t->same(4, (int) ($inspection['assigned_exec_id'] ?? 0), 'the submitted inspection snapshot must never change');
        $t->same(50, (int) ($target['assigned_exec_id'] ?? 0), 'schedule targets must inherit the new assignment');

        $openHistory = \App\Support\Database::fetchAll(
            'SELECT previous_exec_id, new_exec_id, actor_id, actor_name FROM inspection_requirement_reassignments WHERE requirement_id = :id',
            ['id' => $pendingRequirementId]
        );
        $submittedHistory = (int) \App\Support\Database::fetchValue(
            'SELECT COUNT(*) FROM inspection_requirement_reassignments WHERE requirement_id = :id',
            ['id' => $submittedRequirementId]
        );
        $t->same(1, count($openHistory), 'only the changed requirement should get a history row');
        $t->same(4, (int) ($openHistory[0]['previous_exec_id'] ?? 0), 'history must record the previous executive');
        $t->same(50, (int) ($openHistory[0]['new_exec_id'] ?? 0), 'history must record the new executive');
        $t->same(2, (int) ($openHistory[0]['actor_id'] ?? 0), 'history must record who made the change');
        $t->same('Mr. Qamar Zaman', (string) ($openHistory[0]['actor_name'] ?? ''), 'history must snapshot the actor name');
        $t->same(0, $submittedHistory, 'submitted requirements must have no reassignment history');
        $assignmentHistory = $service->historyForAssignment($assignmentId);
        $t->same(1, count($assignmentHistory), 'the assignment history query must return the recorded change');

        // Lab-specific assignments must beat a wider block assignment, and
        // deactivating the specific row must fall back to the block owner.
        $assignments->create([
            'user_id'         => 4,
            'assignment_type' => 'block',
            'block_id'        => (int) $blockId,
            'effective_from'  => $today,
            'effective_to'    => null,
            'is_active'       => 1,
            'note'            => null,
            'assigned_by'     => 2,
        ]);
        $specificId = $assignments->create([
            'user_id'         => 50,
            'assignment_type' => 'lab',
            'lab_id'          => (int) $lab2Id,
            'effective_from'  => $today,
            'effective_to'    => null,
            'is_active'       => 1,
            'note'            => null,
            'assigned_by'     => 2,
        ]);
        $specificBefore = $assignments->find($specificId);
        $service->afterCreate($specificId, 2);
        $specific = \App\Support\Database::fetchOne('SELECT assigned_exec_id FROM inspection_requirements WHERE id = :id', ['id' => $precedenceRequirementId]);
        $t->same(50, (int) ($specific['assigned_exec_id'] ?? 0), 'lab-specific assignments must win over block assignments');

        $assignments->deactivate($specificId);
        $service->afterRemoval($specificBefore ?? [], 2, 'assignment.deactivated');
        $fallback = \App\Support\Database::fetchOne('SELECT assigned_exec_id FROM inspection_requirements WHERE id = :id', ['id' => $precedenceRequirementId]);
        $t->same(4, (int) ($fallback['assigned_exec_id'] ?? 0), 'deactivation must fall back to the next active executive');

        throw $rollback;
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
});

$run('reinspection closes with the slot catch-up window', static function (TestAssertions $t): void {
    $controllerSource = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Inspection/InspectionController.php');
    $repositorySource = (string) file_get_contents(BASE_PATH . '/app/Models/InspectionRepository.php');
    $viewSource = (string) file_get_contents(BASE_PATH . '/app/Views/inspections/show.php');

    $t->contains('reinspection_window_open', $repositorySource, 'inspection lookups must expose the catch-up window flag');
    $t->contains('p.closes_at > UTC_TIMESTAMP()', $controllerSource, 'the reinspection write must re-check the catch-up window');
    $t->contains('$canRequestReinspection', $viewSource, 'the detail page must use the server-computed reinspection decision');
    $t->ok(
        strpos($viewSource, "can('inspections.reinspect') && !\$isSuperseded") === false,
        'the button must not be shown from permission and supersession alone'
    );

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $db = \App\Support\Database::class;
    $row = $db::fetchOne(
        "SELECT i.id, i.requirement_id, r.status AS requirement_status, p.closes_at
         FROM inspections i
         JOIN inspection_periods p ON p.id = i.period_id
         JOIN inspection_requirements r ON r.id = i.requirement_id
         WHERE i.status = 'submitted'
           AND r.status = 'submitted'
           AND p.superseded_at IS NULL
           AND p.closes_at <= UTC_TIMESTAMP()
           AND NOT EXISTS (
               SELECT 1 FROM inspections n
               WHERE n.requirement_id = i.requirement_id
                 AND n.id > i.id
                 AND n.status <> 'void'
           )
         ORDER BY i.id DESC LIMIT 1"
    );
    if ($row === null) {
        printf("      skipped: no submitted inspection in a closed window\n");

        return;
    }

    $manager = $db::fetchOne(
        "SELECT u.* FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'manager_it' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    if ($manager === null) {
        printf("      skipped: no active Manager IT account\n");

        return;
    }
    $t->ok(
        \App\Services\PermissionService::has($manager, 'inspections.reinspect'),
        'the Manager IT test account must be able to request reinspection'
    );

    $container = \App\Support\Container::class;
    $hadUser = $container::has('auth.user');
    $previousUser = $container::get('auth.user');
    $hadFlash = array_key_exists('_flash', $_SESSION ?? []);
    $previousFlash = $_SESSION['_flash'] ?? null;
    $rollback = new \RuntimeException('__reinspection_window_rollback__');

    try {
        $container::set('auth.user', \App\Services\AuthService::hydrate($manager));
        $db::transaction(static function () use ($t, $db, $row, $rollback): void {
            $id = (int) $row['id'];
            $requirementId = (int) $row['requirement_id'];

            $inspection = (new \App\Models\InspectionRepository())->findInspection($id);
            $t->same(0, (int) ($inspection['reinspection_window_open'] ?? -1), 'a closed slot must not offer reinspection');
            $t->ok(!empty($inspection['reinspection_window_closes_at']), 'the close time must be available for the user message');

            $controller = new \App\Http\Controllers\Inspection\InspectionController();
            $controller->setContext(new \App\Support\Request('GET', '/inspections/' . $id), ['id' => (string) $id]);
            $body = $controller->show()->body();
            $t->ok(strpos($body, 'Request Reinspection') === false, 'the detail page must hide the stale reinspection button');
            $t->contains('Reinspection is no longer available', $body, 'the detail page must explain why reinspection closed');

            $controller->setContext(new \App\Support\Request('POST', '/inspections/' . $id . '/reinspect'), ['id' => (string) $id]);
            $controller->requestReinspection();

            $after = $db::fetchOne(
                'SELECT status, reinspection_requested_at FROM inspection_requirements WHERE id = :id',
                ['id' => $requirementId]
            );
            $t->same('submitted', (string) ($after['status'] ?? ''), 'a stale POST must not reopen the requirement');
            $t->ok(empty($after['reinspection_requested_at']), 'a stale POST must not record a reinspection request');

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($hadUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }

        if ($hadFlash) {
            $_SESSION['_flash'] = $previousFlash;
        } else {
            unset($_SESSION['_flash']);
        }
    }
});

$run('form-level confirmations submit the form instead of re-clicking it', static function (TestAssertions $t): void {
    $js = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
    $viewSource = (string) file_get_contents(BASE_PATH . '/app/Views/inspections/show.php');

    $t->contains("element.tagName === 'FORM'", $js, 'confirmed form elements must be recognised');
    $t->contains('element.requestSubmit()', $js, 'a confirmed form must be submitted explicitly');

    $formTag = '';
    if (preg_match('/<form\b[^>]*inspections\.reinspect[^>]*>/s', $viewSource, $match) === 1) {
        $formTag = (string) $match[0];
    }
    $t->ok($formTag !== '', 'the reinspection form must be present');
    $t->ok(strpos($formTag, 'data-confirm') === false, 'the reinspection form must not own the confirmation');

    $buttonTag = '';
    if (preg_match('/<button\b[^>]*>Request Reinspection<\/button>/s', $viewSource, $match) === 1) {
        $buttonTag = (string) $match[0];
    }
    $t->ok($buttonTag !== '', 'the request reinspection button must be present');
    $t->contains(
        'data-confirm="Request reinspection for this requirement?"',
        $buttonTag,
        'the confirmation must belong to the submit button'
    );
});

$run('reinspection reopens a submitted requirement inside an open window', static function (TestAssertions $t): void {
    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $db = \App\Support\Database::class;
    $row = $db::fetchOne(
        "SELECT i.id, i.requirement_id, r.status AS requirement_status, p.closes_at
         FROM inspections i
         JOIN inspection_periods p ON p.id = i.period_id
         JOIN inspection_requirements r ON r.id = i.requirement_id
         WHERE i.status = 'submitted'
           AND r.status = 'submitted'
           AND p.superseded_at IS NULL
           AND p.closes_at > UTC_TIMESTAMP()
           AND NOT EXISTS (
               SELECT 1 FROM inspections n
               WHERE n.requirement_id = i.requirement_id
                 AND n.id > i.id
                 AND n.status <> 'void'
           )
         ORDER BY i.id DESC LIMIT 1"
    );
    if ($row === null) {
        printf("      skipped: no submitted inspection in an open window\n");

        return;
    }

    $manager = $db::fetchOne(
        "SELECT u.* FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'manager_it' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    if ($manager === null) {
        printf("      skipped: no active Manager IT account\n");

        return;
    }

    $container = \App\Support\Container::class;
    $hadUser = $container::has('auth.user');
    $previousUser = $container::get('auth.user');
    $hadFlash = array_key_exists('_flash', $_SESSION ?? []);
    $previousFlash = $_SESSION['_flash'] ?? null;
    $rollback = new \RuntimeException('__reinspection_success_rollback__');

    try {
        $container::set('auth.user', \App\Services\AuthService::hydrate($manager));
        $db::transaction(static function () use ($t, $db, $row, $rollback): void {
            $id = (int) $row['id'];
            $requirementId = (int) $row['requirement_id'];

            $inspection = (new \App\Models\InspectionRepository())->findInspection($id);
            $t->same(1, (int) ($inspection['reinspection_window_open'] ?? -1), 'an open slot must offer reinspection');

            $controller = new \App\Http\Controllers\Inspection\InspectionController();
            $controller->setContext(new \App\Support\Request('POST', '/inspections/' . $id . '/reinspect'), ['id' => (string) $id]);
            $controller->requestReinspection();

            $after = $db::fetchOne(
                'SELECT status, reinspection_requested_at FROM inspection_requirements WHERE id = :id',
                ['id' => $requirementId]
            );
            $t->same('reinspection_required', (string) ($after['status'] ?? ''), 'the requirement must reopen for reinspection');
            $t->ok(!empty($after['reinspection_requested_at']), 'the reinspection request must be timestamped');

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($hadUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }

        if ($hadFlash) {
            $_SESSION['_flash'] = $previousFlash;
        } else {
            unset($_SESSION['_flash']);
        }
    }
});

$run('reinspection replaces the earlier result in pass/fail statistics', static function (TestAssertions $t): void {
    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $template = \App\Support\Database::fetchOne(
        'SELECT t.* FROM checklist_templates t
         WHERE EXISTS (SELECT 1 FROM checklist_items ci WHERE ci.template_id = t.id AND ci.is_active = 1)
         ORDER BY t.id LIMIT 1'
    );
    if ($template === null) {
        $t->ok(true, 'reinspection statistics integration check skipped (no checklist items available)');

        return;
    }

    $items = \App\Support\Database::fetchAll(
        'SELECT * FROM checklist_items WHERE template_id = :id AND is_active = 1 ORDER BY id',
        ['id' => (int) $template['id']]
    );
    $answers = [];
    foreach ($items as $item) {
        $answers[(int) $item['id']] = 'yes';
    }

    $db = \App\Support\Database::pdo();
    $rollback = new class extends \RuntimeException {
    };
    $token = substr(md5((string) microtime(true)), 0, 8);
    $execId = 4;
    $opensAt = gmdate('Y-m-d H:i:s', strtotime('-1 hour'));
    $dueAt = gmdate('Y-m-d H:i:s', strtotime('+1 hour'));
    $closesAt = gmdate('Y-m-d H:i:s', strtotime('+2 days'));

    try {
        $db->beginTransaction();

        $blockId = \App\Support\Database::insert(
            'INSERT INTO blocks (code, name, is_active, sort_order, created_at, updated_at)
             VALUES (:code, :name, 1, 0, NOW(6), NOW(6))',
            ['code' => 'TRB-' . $token, 'name' => 'TEST reinspection block ' . $token]
        );
        $scheduleId = \App\Support\Database::insert(
            'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, is_active, created_at, updated_at)
             VALUES (:name, :template, \'Asia/Karachi\', \'weekly_fixed\', 1, :today, 1, NOW(6), NOW(6))',
            ['name' => 'TEST reinspection schedule ' . $token, 'template' => (int) $template['id'], 'today' => gmdate('Y-m-d')]
        );
        $slotId = \App\Support\Database::insert(
            'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
             VALUES (:schedule, 1, 1, \'Reinspection slot\', \'07:30:00\', \'16:00:00\', 0, 1, NOW(6), NOW(6))',
            ['schedule' => $scheduleId]
        );
        $periodId = \App\Support\Database::insert(
            'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
             VALUES (:schedule, :slot, :cycle, :label, :opens, :due, :closes, \'open\', NOW(6), NOW(6))',
            [
                'schedule' => $scheduleId,
                'slot'     => $slotId,
                'cycle'    => 'TR-' . $token,
                'label'    => 'TEST reinspection period ' . $token,
                'opens'    => $opensAt,
                'due'      => $dueAt,
                'closes'   => $closesAt,
            ]
        );

        // Reproduces the reported case: six submissions, three pass and
        // three fail, each for a different lab in the same slot.
        $submissions = [];
        for ($n = 0; $n < 6; $n++) {
            $labId = \App\Support\Database::insert(
                'INSERT INTO labs (block_id, code, name, is_active, requires_inspection, sort_order, created_at, updated_at)
                 VALUES (:block, :code, :name, 1, 1, 0, NOW(6), NOW(6))',
                ['block' => $blockId, 'code' => 'TRL-' . substr($token, 0, 5) . $n, 'name' => 'TEST reinspection lab ' . $n]
            );
            $requirementId = \App\Support\Database::insert(
                'INSERT INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
                 VALUES (:period, :lab, :block, :exec, \'submitted\', :due, NOW(6), NOW(6))',
                ['period' => $periodId, 'lab' => $labId, 'block' => $blockId, 'exec' => $execId, 'due' => $dueAt]
            );
            $result = $n < 3 ? 'pass' : 'fail';
            $inspectionId = \App\Support\Database::insert(
                'INSERT INTO inspections
                    (reference_number, requirement_id, period_id, schedule_id, slot_id, block_id, lab_id,
                     template_id, template_version, template_name_snapshot, inspector_id, assigned_exec_id,
                     submission_no, inspection_date, submitted_at, result, failed_count, status,
                     created_by, created_at, updated_at)
                 VALUES
                    (:reference, :requirement, :period, :schedule, :slot, :block, :lab,
                     :template, :version, :template_name, :exec, :exec,
                     1, :inspection_date, :submitted_at, :result, :failed, \'submitted\',
                     :exec, NOW(6), NOW(6))',
                [
                    'reference'      => 'TEST-REINSP-' . substr($token, 0, 5) . '-' . $n,
                    'requirement'    => $requirementId,
                    'period'         => $periodId,
                    'schedule'       => $scheduleId,
                    'slot'           => $slotId,
                    'block'          => $blockId,
                    'lab'            => $labId,
                    'template'       => (int) $template['id'],
                    'version'        => (int) $template['version'],
                    'template_name'  => (string) $template['name'],
                    'exec'           => $execId,
                    'inspection_date'=> gmdate('Y-m-d'),
                    'submitted_at'   => gmdate('Y-m-d H:i:s'),
                    'result'         => $result,
                    'failed'         => $result === 'fail' ? 1 : 0,
                ]
            );
            \App\Support\Database::execute(
                'UPDATE inspection_requirements SET submitted_inspection_id = :inspection WHERE id = :id',
                ['inspection' => $inspectionId, 'id' => $requirementId]
            );
            $submissions[] = ['requirement_id' => $requirementId, 'inspection_id' => $inspectionId, 'result' => $result];
        }

        $countResults = static function () use ($periodId): array {
            $counts = ['pass' => 0, 'fail' => 0, 'partial' => 0];
            $rows = \App\Support\Database::fetchAll(
                'SELECT i.result, COUNT(*) AS cnt
                 FROM inspections i
                 WHERE ' . \App\Models\InspectionRepository::currentClause('i') . '
                   AND i.period_id = :period
                 GROUP BY i.result',
                ['period' => $periodId]
            );
            foreach ($rows as $row) {
                $counts[(string) $row['result']] = (int) $row['cnt'];
            }

            return $counts;
        };

        $before = $countResults();
        $t->same(3, $before['pass'], 'the six initial submissions must start with three passes');
        $t->same(3, $before['fail'], 'the six initial submissions must start with three failures');

        $target = $submissions[3];
        \App\Support\Database::execute(
            'UPDATE inspection_requirements SET status = \'reinspection_required\', updated_at = NOW(6) WHERE id = :id',
            ['id' => $target['requirement_id']]
        );
        $service = new \App\Services\InspectionService();
        $newId = $service->submit(
            (int) $target['requirement_id'],
            $execId,
            $answers,
            'Reinspection passed',
            ['id' => $execId, 'full_name' => 'TEST Executive', 'role_codes' => ['it_executive']]
        );

        $newInspection = \App\Support\Database::fetchOne('SELECT * FROM inspections WHERE id = :id', ['id' => $newId]);
        $oldInspection = \App\Support\Database::fetchOne('SELECT * FROM inspections WHERE id = :id', ['id' => $target['inspection_id']]);
        $requirement = \App\Support\Database::fetchOne('SELECT * FROM inspection_requirements WHERE id = :id', ['id' => $target['requirement_id']]);
        $auditRows = (int) \App\Support\Database::fetchValue(
            'SELECT COUNT(*) FROM audit_logs WHERE action = :action AND entity_id = :entity',
            ['action' => 'inspections.reinspection.superseded', 'entity' => (string) $target['inspection_id']]
        );

        $t->same('pass', (string) ($newInspection['result'] ?? ''), 'the reinspection must store its own result');
        $t->same((int) $target['inspection_id'], (int) ($newInspection['reinspection_of_id'] ?? 0), 'the reinspection must link to the row it replaces');
        $t->same(2, (int) ($newInspection['submission_no'] ?? 0), 'the reinspection must be the second submission for that lab');
        $t->same('superseded', (string) ($oldInspection['status'] ?? ''), 'the earlier failed row must be superseded');
        $t->same('fail', (string) ($oldInspection['result'] ?? ''), 'the superseded row must keep its original result');
        $t->same('submitted', (string) ($requirement['status'] ?? ''), 'the requirement must be complete again');
        $t->same((int) $newId, (int) ($requirement['submitted_inspection_id'] ?? 0), 'the requirement must point at the reinspection');
        $t->ok($auditRows >= 1, 'superseding an inspection must write an audit entry');

        $after = $countResults();
        $t->same(4, $after['pass'], 'the passing reinspection must add one pass to the current results');
        $t->same(2, $after['fail'], 'the superseded failure must no longer be counted as a current failure');

        // Older live rows were stored with both results marked submitted and
        // no reinspection link; the effective predicate must still repair the
        // counting without rewriting those rows.
        \App\Support\Database::execute('UPDATE inspections SET status = \'submitted\' WHERE id = :id', ['id' => $target['inspection_id']]);
        \App\Support\Database::execute('UPDATE inspections SET reinspection_of_id = NULL WHERE id = :id', ['id' => $newId]);
        $legacy = $countResults();
        $t->same(4, $legacy['pass'], 'legacy reinspections must still produce four current passes');
        $t->same(2, $legacy['fail'], 'legacy reinspections must still produce two current failures');

        throw $rollback;
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
});

$run('late submissions keep an overdue flag after the requirement is submitted', static function (TestAssertions $t): void {
    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $template = \App\Support\Database::fetchOne(
        'SELECT t.* FROM checklist_templates t
         WHERE EXISTS (SELECT 1 FROM checklist_items ci WHERE ci.template_id = t.id AND ci.is_active = 1)
         ORDER BY t.id LIMIT 1'
    );
    if ($template === null) {
        $t->ok(true, 'late submission integration check skipped (no checklist items available)');

        return;
    }

    $items = \App\Support\Database::fetchAll(
        'SELECT * FROM checklist_items WHERE template_id = :id AND is_active = 1 ORDER BY id',
        ['id' => (int) $template['id']]
    );
    $answers = [];
    foreach ($items as $item) {
        $answers[(int) $item['id']] = 'yes';
    }

    $db = \App\Support\Database::pdo();
    $rollback = new class extends \RuntimeException {
    };
    $token = substr(md5((string) microtime(true)), 0, 8);
    $execId = 4;
    $user = [
        'id'         => $execId,
        'full_name'  => 'TEST Executive',
        'role_codes' => ['it_executive'],
    ];
    $service = new \App\Services\InspectionService();
    $repository = new \App\Models\InspectionRepository();

    try {
        $db->beginTransaction();

        $blockId = \App\Support\Database::insert(
            'INSERT INTO blocks (code, name, is_active, sort_order, created_at, updated_at)
             VALUES (:code, :name, 1, 0, NOW(6), NOW(6))',
            ['code' => 'TOB-' . $token, 'name' => 'TEST overdue block ' . $token]
        );
        $scheduleId = \App\Support\Database::insert(
            'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, is_active, created_at, updated_at)
             VALUES (:name, :template, \'Asia/Karachi\', \'weekly_fixed\', 1, :today, 1, NOW(6), NOW(6))',
            ['name' => 'TEST overdue schedule ' . $token, 'template' => (int) $template['id'], 'today' => gmdate('Y-m-d')]
        );
        $slotId = \App\Support\Database::insert(
            'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
             VALUES (:schedule, 1, 1, \'Overdue slot\', \'07:30:00\', \'16:00:00\', 0, 1, NOW(6), NOW(6))',
            ['schedule' => $scheduleId]
        );

        $cases = [
            'late'    => [
                'opens'  => gmdate('Y-m-d H:i:s', strtotime('-2 hours')),
                'due'    => gmdate('Y-m-d H:i:s', strtotime('-1 hour')),
                'closes' => gmdate('Y-m-d H:i:s', strtotime('+2 days')),
                'status' => 'overdue',
                'expect' => 1,
            ],
            'on_time' => [
                'opens'  => gmdate('Y-m-d H:i:s', strtotime('-1 hour')),
                'due'    => gmdate('Y-m-d H:i:s', strtotime('+1 hour')),
                'closes' => gmdate('Y-m-d H:i:s', strtotime('+2 days')),
                'status' => 'pending',
                'expect' => 0,
            ],
        ];

        $inspections = [];
        foreach ($cases as $name => $case) {
            $periodId = \App\Support\Database::insert(
                'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
                 VALUES (:schedule, :slot, :cycle, :label, :opens, :due, :closes, \'open\', NOW(6), NOW(6))',
                [
                    'schedule' => $scheduleId,
                    'slot'     => $slotId,
                    'cycle'    => 'TOL-' . $token . '-' . $name,
                    'label'    => 'TEST overdue period ' . $name . ' ' . $token,
                    'opens'    => $case['opens'],
                    'due'      => $case['due'],
                    'closes'   => $case['closes'],
                ]
            );
            $labId = \App\Support\Database::insert(
                'INSERT INTO labs (block_id, code, name, is_active, requires_inspection, sort_order, created_at, updated_at)
                 VALUES (:block, :code, :name, 1, 1, 0, NOW(6), NOW(6))',
                [
                    'block' => $blockId,
                    'code'  => 'TOL-' . substr($token, 0, 5) . substr($name, 0, 1),
                    'name'  => 'TEST overdue lab ' . $name,
                ]
            );
            $requirementId = \App\Support\Database::insert(
                'INSERT INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
                 VALUES (:period, :lab, :block, :exec, :status, :due, NOW(6), NOW(6))',
                [
                    'period' => $periodId,
                    'lab'    => $labId,
                    'block'  => $blockId,
                    'exec'   => $execId,
                    'status' => $case['status'],
                    'due'    => $case['due'],
                ]
            );

            $inspectionId = $service->submit((int) $requirementId, $execId, $answers, 'TEST overdue flag ' . $name, $user);
            $row = \App\Support\Database::fetchOne('SELECT * FROM inspections WHERE id = :id', ['id' => $inspectionId]);
            $enriched = $repository->findInspection((int) $inspectionId);

            $t->same('pass', (string) ($row['result'] ?? ''), $name . ' submission must keep its pass result');
            $t->same($case['expect'], (int) ($row['was_overdue'] ?? -1), $name . ' submission must store the expected timeliness');
            $t->same($case['expect'], (int) ($enriched['overdue_flag'] ?? -1), $name . ' submission must expose the overdue flag to the UI');

            $inspections[$name] = (int) $inspectionId;
        }

        // Existing rows have no stored flag. The derived clause must still
        // flag them from their saved due time without rewriting live data.
        \App\Support\Database::execute('UPDATE inspections SET was_overdue = 0 WHERE id = :id', ['id' => $inspections['late']]);
        $derivedLate = $repository->findInspection($inspections['late']);
        $derivedOnTime = $repository->findInspection($inspections['on_time']);

        $t->same(1, (int) ($derivedLate['overdue_flag'] ?? 0), 'a late row must stay flagged when its stored flag is absent');
        $t->same(0, (int) ($derivedOnTime['overdue_flag'] ?? 1), 'an on-time row must not be flagged by the derived clause');

        throw $rollback;
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
});

$run('main inspections screen shows all submitted work to managers', static function (TestAssertions $t): void {
    $controllerSource = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Inspection/InspectionController.php');
    $repositorySource = (string) file_get_contents(BASE_PATH . '/app/Models/InspectionRepository.php');
    $viewSource = (string) file_get_contents(BASE_PATH . '/app/Views/inspections/index.php');

    $t->contains('allSubmittedPaginated(', $controllerSource, 'the main inspections screen must use the shared submitted register query');
    $t->contains('isExecutiveOnly(', $controllerSource, 'the wide view must be denied to personal-scope executives');
    $t->contains('UserVisibilityService', $controllerSource, 'the manager inspector filter must use the shared account-visibility service');
    $t->contains('allowed_inspector_ids', $repositorySource, 'the shared query must cap rows to visible inspectors');
    $t->contains('all_inspections_page', $controllerSource, 'the wide table must page independently');
    $t->contains("i.status IN ('submitted','superseded')", $repositorySource, 'the shared query must include submitted and superseded rows');
    $t->contains('All Submitted Inspections', $viewSource, 'the wide table must appear on the main inspections screen');
    foreach (['from', 'to', 'block_id', 'lab_id', 'exec_id', 'result', 'failed', 'req_status'] as $field) {
        $t->contains('name="' . $field . '"', $viewSource, 'the register-style ' . $field . ' filter must be available');
    }
    $t->contains('r.status = :req_status', $repositorySource, 'the linked requirement status must be filterable');

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $repository = new \App\Models\InspectionRepository();
    $base = $repository->allSubmittedPaginated([], 2, 0);
    $expectedTotal = (int) \App\Support\Database::fetchValue(
        "SELECT COUNT(*) FROM inspections i
         JOIN inspection_periods p ON p.id = i.period_id
         WHERE i.status IN ('submitted','superseded') AND p.superseded_at IS NULL"
    );
    $t->same($expectedTotal, (int) $base['total'], 'the shared query must count every submitted register row');
    $t->ok(count($base['items']) <= 2, 'the shared query must respect its page size');

    if ($base['items'] === []) {
        printf("      skipped: no submitted inspections available for filter checks\n");

        return;
    }

    $first = $base['items'][0];
    $execId = (int) ($first['inspector_id'] ?? 0);
    $byExec = $repository->allSubmittedPaginated(['exec_id' => (string) $execId], 25, 0);
    $t->ok((int) $byExec['total'] >= 1, 'the inspector filter must match at least one submitted row');
    foreach ($byExec['items'] as $item) {
        $t->same($execId, (int) ($item['inspector_id'] ?? 0), 'the inspector filter must be applied server-side');
    }

    $date = (string) ($first['inspection_date'] ?? '');
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
        $byDate = $repository->allSubmittedPaginated(['from' => $date, 'to' => $date], 25, 0);
        $t->ok((int) $byDate['total'] >= 1, 'the date range must include the matching submitted row');
        foreach ($byDate['items'] as $item) {
            $t->same($date, (string) ($item['inspection_date'] ?? ''), 'the date range must be applied server-side');
        }
    }

    $result = (string) ($first['result'] ?? '');
    if (in_array($result, ['pass', 'fail'], true)) {
        $byResult = $repository->allSubmittedPaginated(['result' => $result], 25, 0);
        $t->ok((int) $byResult['total'] >= 1, 'the result filter must include the matching submitted row');
        foreach ($byResult['items'] as $item) {
            $t->same($result, (string) ($item['result'] ?? ''), 'the result filter must be applied server-side');
        }
    }

    $failed = $repository->allSubmittedPaginated(['failed' => '1'], 25, 0);
    foreach ($failed['items'] as $item) {
        $t->ok((int) ($item['failed_count'] ?? 0) > 0, 'the failed filter must only return rows with failures');
    }

    $requirementId = (int) ($first['requirement_id'] ?? 0);
    if ($requirementId > 0) {
        $statusRow = \App\Support\Database::fetchOne(
            'SELECT status FROM inspection_requirements WHERE id = :id',
            ['id' => $requirementId]
        );
        $status = (string) ($statusRow['status'] ?? '');
        if (in_array($status, ['pending', 'overdue', 'missed', 'reinspection_required', 'submitted'], true)) {
            $expectedReqTotal = (int) \App\Support\Database::fetchValue(
                "SELECT COUNT(*) FROM inspections i
                 JOIN inspection_periods p ON p.id = i.period_id
                 LEFT JOIN inspection_requirements r ON r.id = i.requirement_id
                 WHERE i.status IN ('submitted','superseded')
                   AND p.superseded_at IS NULL
                   AND r.status = :status",
                ['status' => $status]
            );
            $byReqStatus = $repository->allSubmittedPaginated(['req_status' => $status], 25, 0);
            $t->same($expectedReqTotal, (int) $byReqStatus['total'], 'the linked requirement status filter must match the register count');
        }
    }

    $manager = \App\Support\Database::fetchOne(
        "SELECT u.* FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'manager_it' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    $executive = \App\Support\Database::fetchOne(
        "SELECT u.* FROM users u
         JOIN user_roles ur ON ur.user_id = u.id
         JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'it_executive' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    if ($manager === null || $executive === null) {
        printf("      skipped: no active manager and executive accounts available\n");

        return;
    }

    $managerId = (int) $manager['id'];
    $executiveId = (int) $executive['id'];
    $executiveOptions = (new \App\Services\UserVisibilityService())->visible($managerId, true);
    foreach ($executiveOptions as $option) {
        $optionId = (int) ($option['id'] ?? 0);
        $t->ok($optionId !== $managerId, 'the inspector picker must exclude the signed-in manager');
        $codes = array_map(
            'strval',
            array_column(\App\Support\Database::fetchAll(
                'SELECT r.code FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = :id',
                ['id' => $optionId]
            ), 'code')
        );
        foreach (['director_it', 'vice_chancellor', 'system_administrator'] as $higherCode) {
            $t->ok(!in_array($higherCode, $codes, true), 'inspector options must not carry higher role ' . $higherCode);
        }
        $t->ok(!(bool) ($option['is_vc'] ?? false), 'the Vice Chancellor must not appear in the manager inspector filter');
    }

    $higherIds = array_map('intval', array_column(\App\Support\Database::fetchAll(
        "SELECT DISTINCT ur.user_id FROM user_roles ur
         JOIN roles r ON r.id = ur.role_id
         WHERE r.code IN ('manager_it','director_it','vice_chancellor','system_administrator')"
    ), 'user_id'));

    $foreign = \App\Support\Database::fetchOne(
        "SELECT i.reference_number, i.inspection_date, i.inspector_id
         FROM inspections i
         JOIN inspection_periods p ON p.id = i.period_id
         WHERE i.status IN ('submitted','superseded')
           AND p.superseded_at IS NULL
           AND i.inspector_id <> :uid
         ORDER BY i.submitted_at DESC LIMIT 1",
        ['uid' => $executiveId]
    );
    if ($foreign === null) {
        printf("      skipped: no submitted inspection from another executive\n");

        return;
    }

    $db = \App\Support\Database::pdo();
    $container = \App\Support\Container::class;
    $hadUser = $container::has('auth.user');
    $previousUser = $container::get('auth.user');
    $getBackup = $_GET;
    $rollback = new \RuntimeException('__manager_inspections_rollback__');

    try {
        $db->beginTransaction();

        $container::set('auth.user', \App\Services\AuthService::hydrate($manager));
        $_GET = [
            'exec_id' => (string) ($foreign['inspector_id'] ?? ''),
            'from'    => (string) ($foreign['inspection_date'] ?? ''),
        ];
        $controller = new \App\Http\Controllers\Inspection\InspectionController();
        $controller->setContext(new \App\Support\Request('GET', '/inspections'), []);
        $managerBody = $controller->index()->body();
        $t->contains('All Submitted Inspections', $managerBody, 'Manager IT must see the university-wide table');
        $t->contains('name="from"', $managerBody, 'the manager table must expose the register filters');
        $t->contains('name="req_status"', $managerBody, 'the manager table must expose the requirement status filter');
        $execSelectStart = strpos($managerBody, 'name="exec_id"');
        $execSelectEnd = $execSelectStart === false ? false : strpos($managerBody, '</select>', $execSelectStart);
        $execSelect = $execSelectStart !== false && $execSelectEnd !== false
            ? substr($managerBody, $execSelectStart, $execSelectEnd - $execSelectStart)
            : '';
        $t->ok($execSelect !== '', 'the manager screen must render the inspector select');
        if ($executiveOptions !== []) {
            $firstOption = (string) ($executiveOptions[0]['id'] ?? '');
            $t->contains('<option value="' . $firstOption . '"', $execSelect, 'an active IT Executive must appear in the inspector filter');
        }
        foreach ($higherIds as $higherId) {
            $t->ok(
                strpos($execSelect, '<option value="' . (string) $higherId . '"') === false,
                'higher authorities must not appear in the manager inspector filter'
            );
        }
        $t->contains((string) $foreign['reference_number'], $managerBody, 'the manager table must include another executive’s inspection');
        $t->contains('Outstanding Inspections', $managerBody, 'the personal outstanding table must remain below the wide table');
        $t->contains('My Inspection History', $managerBody, 'the personal history table must remain below the wide table');

        // Even a delegated view_all grant must not widen an IT Executive's
        // main inspections screen.
        \App\Services\PermissionService::grantToUser(
            1,
            $executiveId,
            'inspections.view_all',
            'TEST executive scope boundary'
        );
        $executiveRow = \App\Support\Database::fetchOne('SELECT * FROM users WHERE id = :id', ['id' => $executiveId]);
        $container::set('auth.user', \App\Services\AuthService::hydrate($executiveRow ?? $executive));
        $_GET = ['exec_id' => (string) ($foreign['inspector_id'] ?? '')];
        $controller = new \App\Http\Controllers\Inspection\InspectionController();
        $controller->setContext(new \App\Support\Request('GET', '/inspections'), []);
        $executiveBody = $controller->index()->body();
        $t->ok(strpos($executiveBody, 'All Submitted Inspections') === false, 'an executive must never see the wide table');
        $t->ok(strpos($executiveBody, (string) $foreign['reference_number']) === false, 'a crafted exec_id must not expose another executive’s inspection');
        $t->contains('Outstanding Inspections', $executiveBody, 'the executive must keep the personal outstanding table');

        throw $rollback;
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        \App\Services\PermissionService::flush();
        if ($hadUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }
        $_GET = $getBackup;
    }
});

$run('dashboard cards are compact and damage severity moved to the register', static function (TestAssertions $t): void {
    $dashboardView = (string) file_get_contents(BASE_PATH . '/app/Views/dashboard/index.php');
    $dashboardController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/DashboardController.php');
    $damageView = (string) file_get_contents(BASE_PATH . '/app/Views/damage/index.php');
    $damageController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/DamageController.php');
    $damageRepository = (string) file_get_contents(BASE_PATH . '/app/Models/DamageRepository.php');

    foreach (['My account', 'Needs attention', 'My open damage by severity'] as $removedText) {
        $t->ok(strpos($dashboardView, $removedText) === false, 'the dashboard view must not render: ' . $removedText);
    }
    $t->ok(strpos($dashboardView, 'closed work stays visible but cannot be reopened') === false, 'the reinspection footnote must be removed');
    $t->ok(strpos($dashboardView, 'col-xl-7') === false, 'the action queue must no longer be constrained by a narrow column');
    $t->ok(strpos($dashboardView, 'col-xl-5') === false, 'the removed side cards must not leave a narrow column');
    $t->contains('inspectionsForUser($uid, 4)', $dashboardController, 'personal recent inspections must be limited to four rows');
    $t->contains("array_slice(\$org['recent_inspections'] ?? [], 0, 4)", $dashboardController, 'organisation recent inspections must be limited to four rows');

    $t->contains('Open damage by severity', $damageView, 'the damage register owns the severity summary');
    $t->contains('$severityTotal > 0', $damageView, 'the severity summary must render only when data exists');
    $t->contains("'status' => 'open'", $damageView, 'severity tiles must link to an open-status filter');
    $t->contains('severitySummary', $damageController, 'the damage controller must provide a scoped severity summary');
    $t->contains("d.status IN ('reported','under_review','in_progress')", $damageRepository, 'the damage filter must support all open statuses');
});

$run('report shares support no expiry and executive area limits', static function (TestAssertions $t): void {
    $view = (string) file_get_contents(BASE_PATH . '/app/Views/reports/index.php');
    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/ReportController.php');
    $assignments = (string) file_get_contents(BASE_PATH . '/app/Models/AssignmentRepository.php');

    $t->contains('Create Secure Share (authenticated)', $view, 'share form heading must reflect optional expiry');
    $t->contains("'0' => 'Never'", $view, 'the share form must offer a no-expiry choice');
    $t->contains('All assigned blocks', $view, 'self-scoped executives must see only assigned blocks');
    $t->contains('All assigned labs', $view, 'self-scoped executives must see only assigned labs');
    $t->contains("\$isExecutiveScoped ? ' (you only)' : ''", $view, 'the executive picker must remain self-only');
    $t->contains("\$expiresInput === 'never' || \$expiresInput === '0'", $controller, 'the share endpoint must accept the no-expiry choice');
    $t->contains('$expiresAt = $expiresHours === 0', $controller, 'no-expiry shares must store a null expiry');
    $t->contains('clampAreaFilters($filters, $this->shareAreaScope())', $controller, 'posted report areas must be clamped to the actor scope');
    $t->contains('public function activeScopes(', $assignments, 'active assignments must be available to report pickers');

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $db = \App\Support\Database::class;
    $manager = $db::fetchOne(
        "SELECT u.* FROM users u
          JOIN user_roles ur ON ur.user_id = u.id
          JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'manager_it' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    $t->ok($manager !== null, 'an active Manager IT account is needed for the share expiry test');
    if ($manager === null) {
        return;
    }

    $allowed = (new \App\Services\ReportRecipientService())->allowedIds((int) $manager['id']);
    $recipientId = (int) ($allowed[0] ?? 0);
    $t->ok($recipientId > 0, 'the Manager IT account needs an allowed share recipient');
    if ($recipientId <= 0) {
        return;
    }

    $container = \App\Support\Container::class;
    $hadUser = $container::has('auth.user');
    $previousUser = $container::get('auth.user');
    $hadFlash = array_key_exists('_flash', $_SESSION ?? []);
    $previousFlash = $_SESSION['_flash'] ?? null;
    $rollback = new \RuntimeException('__no_expiry_rollback__');

    try {
        $container::set('auth.user', \App\Services\AuthService::hydrate($manager));
        $db::transaction(static function () use ($db, $t, $manager, $recipientId, $rollback): void {
            $request = new Request('POST', '/reports/share', [], [
                'report_type'   => 'weekly',
                'from'          => '',
                'to'            => '',
                'block_id'      => '',
                'lab_id'        => '',
                'exec_id'       => '',
                'status'        => '',
                'result'        => '',
                'recipients'    => [$recipientId],
                'expires_hours' => '0',
            ]);
            $controller = new \App\Http\Controllers\ReportController();
            $controller->setContext($request);
            $t->same(302, $controller->share()->status(), 'a no-expiry share should be created without a server error');

            $generation = $db::fetchOne(
                "SELECT id FROM report_generations
                  WHERE generated_by = :uid AND format = 'share'
                  ORDER BY id DESC LIMIT 1",
                ['uid' => (int) $manager['id']]
            );
            $share = $generation === null ? null : $db::fetchOne(
                'SELECT expires_at FROM report_shares WHERE report_generation_id = :gid LIMIT 1',
                ['gid' => (int) $generation['id']]
            );
            $t->ok($share !== null, 'a source generation and share should be recorded');
            $t->ok($share !== null && empty($share['expires_at']), 'a Never share must store no expiry timestamp');

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($hadUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }
        if ($hadFlash) {
            $_SESSION['_flash'] = $previousFlash;
        } else {
            unset($_SESSION['_flash']);
        }
    }

    $executive = $db::fetchOne(
        "SELECT u.* FROM users u
          JOIN user_roles ur ON ur.user_id = u.id
          JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'it_executive' AND u.status = 'active' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    $t->ok($executive !== null, 'an active IT Executive is needed for the area-scope test');
    if ($executive === null) {
        return;
    }

    $executiveId = (int) $executive['id'];
    try {
        $container::set('auth.user', \App\Services\AuthService::hydrate($executive));
        $controller = new \App\Http\Controllers\ReportController();
        $scopeMethod = new \ReflectionMethod($controller, 'shareAreaScope');
        $scopeMethod->setAccessible(true);
        $scope = $scopeMethod->invoke($controller);
        $t->ok((bool) ($scope['restricted'] ?? false), 'an IT Executive report picker must be area restricted');

        $assigned = (new \App\Models\AssignmentRepository())->activeScopes($executiveId);
        foreach ($assigned['block_ids'] as $blockId) {
            $t->ok(in_array($blockId, $scope['block_ids'] ?? [], true), 'assigned block ' . $blockId . ' must remain selectable');
        }
        foreach ($assigned['lab_ids'] as $labId) {
            $t->ok(in_array($labId, $scope['lab_ids'] ?? [], true), 'assigned lab ' . $labId . ' must remain selectable');
        }

        $normalize = new \ReflectionMethod($controller, 'normalizeFilters');
        $normalize->setAccessible(true);
        $filters = $normalize->invoke($controller, [
            'from'     => '',
            'to'       => '',
            'block_id' => '999999',
            'lab_id'   => '999999',
        ]);
        $t->same('', (string) ($filters['block_id'] ?? ''), 'a crafted block id must be cleared for an executive');
        $t->same('', (string) ($filters['lab_id'] ?? ''), 'a crafted lab id must be cleared for an executive');
    } finally {
        if ($hadUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }
    }
});

$run('profile presents identity and roles without a permissions table', static function (TestAssertions $t): void {
    $view = (string) file_get_contents(BASE_PATH . '/app/Views/profile/show.php');
    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/ProfileController.php');

    $t->ok(strpos($view, 'Effective permissions') === false, 'the own profile must not show the effective permissions table');
    $t->ok(strpos($view, '$effective') === false, 'the own profile must no longer receive effective permissions');
    $t->ok(strpos($controller, 'effectivePermissions(') === false, 'the profile controller must stop computing unused permissions');
    $t->contains('profile-avatar', $view, 'the profile needs a clear identity header');
    $t->contains('Account information', $view, 'account information must be presented as a structured overview');
    $t->contains('profile-role-card', $view, 'roles must be shown as readable cards');
    $t->contains("route('profile.password.form')", $view, 'password management must remain reachable from the profile');
});

$run('general account lists follow the role visibility matrix', static function (TestAssertions $t): void {
    $controllerFiles = [
        'app/Http/Controllers/Admin/InspectionRegisterController.php',
        'app/Http/Controllers/Inspection/InspectionController.php',
        'app/Http/Controllers/ReportController.php',
        'app/Http/Controllers/Admin/AssignmentController.php',
        'app/Http/Controllers/Admin/PermissionController.php',
        'app/Http/Controllers/Admin/UserController.php',
    ];
    foreach ($controllerFiles as $file) {
        $t->contains(
            'UserVisibilityService',
            (string) file_get_contents(BASE_PATH . '/' . $file),
            $file . ' must use the shared account-visibility service'
        );
    }
    $t->contains(
        'ReportRecipientService',
        (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/ReportController.php'),
        'report share recipients must keep their separate permission matrix'
    );

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $db = \App\Support\Database::class;
    $userForRole = static function (string $roleCode, ?string $designationSql = null) use ($db, $t): array {
        $sql = 'SELECT u.id, u.full_name
                  FROM users u
                  JOIN user_roles ur ON ur.user_id = u.id
                  JOIN roles r ON r.id = ur.role_id
                 WHERE r.code = :role AND u.status = \'active\' AND u.deleted_at IS NULL';
        $params = ['role' => $roleCode];
        if ($designationSql !== null) {
            $sql .= ' AND ' . $designationSql;
        }
        $sql .= ' ORDER BY u.id ASC LIMIT 1';

        $row = $db::fetchOne($sql, $params);
        $t->ok($row !== null, 'no installed user for visibility matrix role ' . $roleCode . ' ' . (string) $designationSql);

        return [
            'id'   => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['full_name'] ?? ''),
        ];
    };

    $admin = $userForRole('system_administrator');
    $manager = $userForRole('manager_it');
    $director = $userForRole('director_it');
    $vc = $userForRole('vice_chancellor');
    $executive = $userForRole('it_executive');

    $visibility = new \App\Services\UserVisibilityService();
    $allowed = static fn (int $actorId): array => $visibility->allowedIds($actorId, true);

    $adminClass = $visibility->classification($admin['id']) ?? [];
    $vcClass = $visibility->classification($vc['id']) ?? [];
    $directorClass = $visibility->classification($director['id']) ?? [];
    $managerClass = $visibility->classification($manager['id']) ?? [];
    $executiveClass = $visibility->classification($executive['id']) ?? [];

    $t->same('system_administrator', (string) ($adminClass['role'] ?? ''), 'the administrator is classified by highest role');
    $t->ok((bool) ($vcClass['is_vc'] ?? false), 'the Vice Chancellor is detected from the role code');
    $t->ok(!(bool) ($directorClass['is_vc'] ?? false), 'Director IT is not mistaken for the Vice Chancellor');
    $t->same('manager_it', (string) ($managerClass['role'] ?? ''), 'Manager IT is classified by highest role');
    $t->same('it_executive', (string) ($executiveClass['role'] ?? ''), 'IT Executive is classified by highest role');

    $adminIds = $allowed($admin['id']);
    $t->ok(!in_array($admin['id'], $adminIds, true), 'administrator must not see themselves');
    foreach ([$manager, $director, $vc, $executive] as $other) {
        $t->ok(in_array($other['id'], $adminIds, true), 'administrator must see account ' . $other['id']);
    }

    $vcIds = $allowed($vc['id']);
    $t->ok(!in_array($admin['id'], $vcIds, true), 'VC must not see the administrator');
    $t->ok(!in_array($vc['id'], $vcIds, true), 'VC must not see themselves');
    foreach ([$manager, $director, $executive] as $other) {
        $t->ok(in_array($other['id'], $vcIds, true), 'VC must see account ' . $other['id']);
    }

    $directorIds = $allowed($director['id']);
    foreach ([$admin['id'], $director['id'], $vc['id']] as $hiddenId) {
        $t->ok(!in_array($hiddenId, $directorIds, true), 'Director IT must not see account ' . $hiddenId);
    }
    foreach ([$manager, $executive] as $other) {
        $t->ok(in_array($other['id'], $directorIds, true), 'Director IT must see account ' . $other['id']);
    }

    $managerIds = $allowed($manager['id']);
    foreach ([$admin['id'], $director['id'], $vc['id'], $manager['id']] as $hiddenId) {
        $t->ok(!in_array($hiddenId, $managerIds, true), 'Manager IT must not see account ' . $hiddenId);
    }
    $t->ok(in_array($executive['id'], $managerIds, true), 'Manager IT must see IT Executives');

    $executiveIds = $allowed($executive['id']);
    $t->same([$executive['id']], array_values($executiveIds), 'IT Executive visibility is limited to themselves');

    $t->same(0, $visibility->clampId($manager['id'], $admin['id']), 'a crafted admin id must be rejected for Manager IT');
    $t->same(0, $visibility->clampId($director['id'], $vc['id']), 'a crafted VC id must be rejected for Director IT');
    $t->same($executive['id'], $visibility->clampId($executive['id'], $executive['id']), 'an executive may still filter by themselves');

    // Keep the independent share-recipient rule intact.
    $recipients = new \App\Services\ReportRecipientService();
    foreach ([$admin, $manager, $director, $vc, $executive] as $actor) {
        $t->ok(
            !in_array($admin['id'], $recipients->allowedIds($actor['id']), true),
            'report recipients must still exclude the System Administrator for actor ' . $actor['id']
        );
    }
});

$run('guide permissions are registered and enforced', static function (TestAssertions $t): void {
    $registry = (array) config('permissions', []);

    foreach (['guides.view_guidelines', 'guides.view_user_guides', 'settings.guides.manage'] as $code) {
        $t->ok(isset($registry[$code]), 'missing guide permission in registry: ' . $code);
    }
    $t->same('guides', (string) ($registry['guides.view_guidelines']['group'] ?? ''), 'guidelines permission must be grouped with guides');
    $t->same('guides', (string) ($registry['guides.view_user_guides']['group'] ?? ''), 'user-guide permission must be grouped with guides');
    $t->same('administration', (string) ($registry['settings.guides.manage']['group'] ?? ''), 'guide visibility management must be administrative');

    $roleSeeder = (string) file_get_contents(BASE_PATH . '/database/seeders/RoleSeeder.php');
    $settingSeeder = (string) file_get_contents(BASE_PATH . '/database/seeders/SettingSeeder.php');
    foreach (['guides.view_guidelines', 'guides.view_user_guides', 'settings.guides.manage'] as $code) {
        $t->contains("'" . $code . "'", $roleSeeder, 'fresh installs need a default role grant for ' . $code);
    }
    $t->contains("'general.phone_max_digits'", $settingSeeder, 'fresh installs need the phone digit setting');

    $routes = require BASE_PATH . '/routes/web.php';
    $target = null;
    foreach ($routes as $route) {
        if (($route['name'] ?? '') === 'admin.settings.guides.update') {
            $target = $route;
            break;
        }
    }
    $t->ok(is_array($target), 'the guide visibility update route must exist');
    $t->same(
        ['system.config', 'settings.guides.manage'],
        array_values((array) ($target['any_of'] ?? [])),
        'guide visibility updates must accept either administration permission'
    );
    $t->ok(empty($target['permission']), 'guide visibility updates must not require a single permission');

    $guideController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/GuideController.php');
    $t->contains("\$this->can('guides.view_guidelines')", $guideController, 'the guidelines page must enforce its view permission');
    $t->contains("\$this->can('guides.view_user_guides')", $guideController, 'user guide pages must enforce their view permission');
    $t->contains("\$this->can('settings.guides.manage')", $guideController, 'guide administration must accept the dedicated permission');

    $layout = (string) file_get_contents(BASE_PATH . '/app/Views/layouts/app.php');
    $t->contains("\$can('guides.view_guidelines')", $layout, 'sidebar guidelines visibility must respect the permission');
    $t->contains("\$can('guides.view_user_guides')", $layout, 'sidebar user-guide visibility must respect the permission');

    $settingsController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/SettingsController.php');
    $t->contains(
        "canAny(['system.config', 'settings.guides.manage'])",
        $settingsController,
        'guide visibility updates must use the shared permission guard'
    );
});

$run('phone digit limit is dynamic and enforced', static function (TestAssertions $t): void {
    $helpers = (string) file_get_contents(BASE_PATH . '/app/Helpers/functions.php');
    $t->contains("SettingService::int('general.phone_max_digits', 11)", $helpers, 'the phone limit must come from settings');
    $t->contains('return max(1, min(30, $max));', $helpers, 'the configured limit must be allowed up to the column capacity');

    $max = phone_max_digits();
    $t->ok($max >= 1 && $max <= 30, 'the installed phone digit limit must stay within the schema capacity');
    $t->same(null, phone_digits_error(''), 'an empty phone number must remain optional');
    $t->same(null, phone_digits_error(str_repeat('1', $max)), 'a phone number at the configured limit must be accepted');

    $tooLong = phone_digits_error(str_repeat('1', $max + 1));
    $t->ok(
        $tooLong !== null && strpos($tooLong, $max . ' digits') !== false,
        'more than the configured number of digits must be rejected'
    );
    $punctuation = phone_digits_error('0300-1234567');
    $t->ok($punctuation !== null && strpos($punctuation, 'digits only') !== false, 'phone punctuation must be rejected clearly');

    $rule = 'regex:/^\d{0,' . $max . '}$/';
    $rejected = Validator::make(['phone' => str_repeat('1', $max + 1)], ['phone' => $rule], ['phone' => 'Phone number']);
    $accepted = Validator::make(['phone' => str_repeat('1', $max)], ['phone' => $rule], ['phone' => 'Phone number']);
    $t->ok($rejected->fails(), 'shared validation must reject an over-long phone number');
    $t->ok(!$accepted->fails(), 'shared validation must accept the configured phone length');

    $userService = (string) file_get_contents(BASE_PATH . '/app/Services/UserService.php');
    $t->ok(substr_count($userService, 'phone_digits_error(') >= 2, 'account create and update must share phone validation');

    $userController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/UserController.php');
    $t->ok(substr_count($userController, 'phone_max_digits()') >= 2, 'admin create and edit must use the configured limit');
    $profileController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/ProfileController.php');
    $t->contains('phone_max_digits()', $profileController, 'profile updates must use the configured limit');

    foreach (['admin/users/create.php', 'admin/users/edit.php', 'profile/show.php'] as $viewPath) {
        $view = (string) file_get_contents(BASE_PATH . '/app/Views/' . $viewPath);
        $t->contains('maxlength="<?= e((string) phone_max_digits()) ?>"', $view, $viewPath . ' must cap the phone field in the browser');
    }

    $settingsController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/SettingsController.php');
    $t->contains('$maxDigits < 1 || $maxDigits > 30', $settingsController, 'settings validation must accept the full schema range');
    $t->contains('Phone number digit limit must be between 1 and 30.', $settingsController, 'settings validation must reject out-of-range limits');

    $settingsView = (string) file_get_contents(BASE_PATH . '/app/Views/admin/settings/index.php');
    $t->contains(
        'max="<?= $key === \'general.phone_max_digits\' ? \'30\' : \'100000\' ?>"',
        $settingsView,
        'the settings input must allow the full schema range'
    );

    $migration0022 = (string) file_get_contents(BASE_PATH . '/database/migrations/0022_guide_permissions_and_phone_limit.php');
    $t->contains('up to 30 digits', $migration0022, 'fresh installs must describe the limit as configurable');
    $t->ok(strpos($migration0022, 'never more than 11') === false, 'fresh installs must not describe a fixed 11-digit cap');

    $migration0026 = (string) file_get_contents(BASE_PATH . '/database/migrations/0026_dynamic_phone_digit_limit.php');
    $t->contains('UPDATE system_settings', $migration0026, 'the upgrade must rewrite only the setting explanation');
    $t->contains('updated_at = :updated_at', $migration0026, 'the upgrade must preserve the original timestamp');
    $t->contains('up to 30 digits', $migration0026, 'the upgrade must describe the configurable limit');
    $t->ok(strpos($migration0026, 'INSERT INTO system_settings') === false, 'the upgrade must not insert a replacement setting');
    $t->ok(strpos($migration0026, 'DELETE FROM system_settings') === false, 'the upgrade must not delete the existing setting');
});

$run('phone digit setting raises validation to 12 digits', static function (TestAssertions $t): void {
    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $key = 'general.phone_max_digits';
    $columns = 'setting_value, value_type, category, label, description, is_sensitive, updated_by, updated_at';
    $sql = 'SELECT ' . $columns . ' FROM system_settings WHERE setting_key = :key';
    $original = \App\Support\Database::fetchOne($sql, ['key' => $key]);

    if ($original === null) {
        $t->ok(false, 'the phone digit setting must be installed before dynamic validation can be tested');

        return;
    }

    $t->same(
        'Maximum number of digits accepted in a phone number. Increase this limit to accept longer numbers, up to 30 digits.',
        (string) ($original['description'] ?? ''),
        'the installed setting must describe the configurable digit limit'
    );

    try {
        \App\Support\Database::execute(
            'UPDATE system_settings SET setting_value = :value WHERE setting_key = :key',
            ['value' => '12', 'key' => $key]
        );
        SettingService::flush();

        $t->same(12, phone_max_digits(), 'changing the setting must change the enforced digit limit');
        $t->same(null, phone_digits_error(str_repeat('1', 12)), 'a 12-digit phone number must be accepted when the setting is 12');
        $tooLong = phone_digits_error(str_repeat('1', 13));
        $t->ok($tooLong !== null && strpos($tooLong, '12 digits') !== false, 'a 13-digit phone number must still be rejected');

        $rule = 'regex:/^\d{0,' . phone_max_digits() . '}$/';
        $accepted = Validator::make(['phone' => str_repeat('1', 12)], ['phone' => $rule], ['phone' => 'Phone number']);
        $rejected = Validator::make(['phone' => str_repeat('1', 13)], ['phone' => $rule], ['phone' => 'Phone number']);
        $t->ok(!$accepted->fails(), 'shared validation must accept 12 digits when configured');
        $t->ok($rejected->fails(), 'shared validation must reject 13 digits when the setting is 12');
    } finally {
        \App\Support\Database::execute(
            'UPDATE system_settings
                SET setting_value = :value, value_type = :type, category = :category,
                    label = :label, description = :description, is_sensitive = :sensitive,
                    updated_by = :updated_by, updated_at = :updated_at
              WHERE setting_key = :key',
            [
                'value'       => (string) ($original['setting_value'] ?? '11'),
                'type'        => (string) ($original['value_type'] ?? 'int'),
                'category'    => (string) ($original['category'] ?? 'general'),
                'label'       => $original['label'] ?? null,
                'description' => $original['description'] ?? null,
                'sensitive'   => (int) ($original['is_sensitive'] ?? 0),
                'updated_by'  => $original['updated_by'] ?? null,
                'updated_at'  => $original['updated_at'] ?? null,
                'key'         => $key,
            ]
        );
        SettingService::flush();
    }

    $restored = \App\Support\Database::fetchOne($sql, ['key' => $key]);
    $t->same((string) ($original['setting_value'] ?? ''), (string) ($restored['setting_value'] ?? ''), 'the original phone digit setting must be restored');
    $t->same((string) ($original['updated_at'] ?? ''), (string) ($restored['updated_at'] ?? ''), 'the original phone setting timestamp must be restored');
});

$run('temporary password is shown once and copyable', static function (TestAssertions $t): void {
    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/UserController.php');
    $t->contains("Session::flash('temporary_password', \$temporary);", $controller, 'account creation must pass the secret through one-time flash');
    $t->contains("Session::flash('temporary_password', \$result['temporary_password']);", $controller, 'password resets must pass the secret through one-time flash');
    $t->contains("Session::getFlash('temporary_password', '')", $controller, 'the account detail page must consume the one-time flash');
    $t->ok(strpos($controller, "'Temporary password: ' . \$temporary") === false, 'the success toast must not include the generated secret');
    $t->ok(strpos($controller, "'Temporary password: ' . \$result['temporary_password']") === false, 'the reset toast must not include the generated secret');

    $view = (string) file_get_contents(BASE_PATH . '/app/Views/admin/users/show.php');
    $t->contains('id="temporary-password-panel"', $view, 'the one-time credential must have a persistent panel');
    $t->contains('id="temporary_password_value"', $view, 'the temporary password must be rendered in a stable field');
    $t->contains('readonly data-temporary-password', $view, 'the temporary password field must be read-only');
    $t->contains('data-copy-temporary-password', $view, 'the panel must expose a copy control');
    $t->contains('Copy password', $view, 'the copy control must be labelled');

    $js = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
    $t->contains('data-copy-temporary-password', $js, 'the external script must handle the copy control');
    $t->contains("showToast('Temporary password copied.', 'success')", $js, 'copying must confirm through the shared toast');
});

$run('admin management redesign keeps required helpers', static function (TestAssertions $t): void {
    $css = (string) file_get_contents(BASE_PATH . '/public/assets/css/app.css');
    $t->contains('.section-title {', $css, 'the redesigned admin screens need the shared section heading style');

    $rolesIndex = (string) file_get_contents(BASE_PATH . '/app/Views/admin/roles/index.php');
    $t->contains('pagination(', $rolesIndex, 'the role list must keep its pagination helper');
    $t->contains('<div class="table-responsive">', $rolesIndex, 'the role table must scroll inside its own container');
    $t->contains('<div class="section-title">Access control</div>', $rolesIndex, 'the role list must use the new section header');
    $t->ok(strpos($rolesIndex, 'shown separately by account designation') === false, 'the role list must not describe a shared leadership role');
    $t->ok(strpos($rolesIndex, 'badge text-bg-info') === false, 'the role list must not render combined leadership badges');

    $rolesEdit = (string) file_get_contents(BASE_PATH . '/app/Views/admin/roles/edit.php');
    $t->contains('leadership_identity_label($holder)', $rolesEdit, 'role members must use the central leadership label');
    $t->contains('<div class="table-responsive">', $rolesEdit, 'role permission tables must scroll inside their own container');

    $permissions = (string) file_get_contents(BASE_PATH . '/app/Views/admin/permissions/index.php');
    $t->contains('<div class="section-title">Access control</div>', $permissions, 'the permission registry must use the new section header');
    $t->contains("can('permissions.delegate')", $permissions, 'delegation forms must stay permission-gated');

    $usersShow = (string) file_get_contents(BASE_PATH . '/app/Views/admin/users/show.php');
    $t->contains('$effective === []', $usersShow, 'the user detail screen must keep its empty-permission branch');
    $t->contains('<div class="table-responsive">', $usersShow, 'the effective-permission table must scroll inside its own container');
    $t->contains('temporaryPassword', $usersShow, 'the user detail screen must render the one-time credential hook');

    $settingsView = (string) file_get_contents(BASE_PATH . '/app/Views/admin/settings/index.php');
    $t->contains('<div class="section-title">Administration</div>', $settingsView, 'settings must use the new section header');
    $t->contains('Phone limit:', $settingsView, 'settings must surface the configured phone limit');
    $t->contains('name="guides_allow_guidelines"', $settingsView, 'the existing guidelines switch must remain available');
});

$run('leadership labels come from separate built-in roles', static function (TestAssertions $t): void {
    $helper = (string) file_get_contents(BASE_PATH . '/app/Helpers/functions.php');
    $t->contains("return is_vice_chancellor(\$user) ? 'Vice Chancellor' : 'Director IT';", $helper, 'one helper must own the leadership label');

    foreach (['app/Views/profile/show.php', 'app/Views/dashboard/leadership.php'] as $viewPath) {
        $view = (string) file_get_contents(BASE_PATH . '/' . $viewPath);
        $t->ok(strpos($view, 'Director IT / Vice Chancellor') === false, $viewPath . ' must not render a combined leadership identity');
    }
    $dashboardController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/DashboardController.php');
    $t->ok(strpos($dashboardController, "'identity' => leadership_identity_label(\$uid)") === false, 'the leadership dashboard must not receive an identity label');
    $profileController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/ProfileController.php');
    $t->ok(strpos($profileController, "'identityLabel' => leadership_identity_label(\$user)") === false, 'the profile must not receive a special identity label');

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $vc = \App\Support\Database::fetchOne(
        "SELECT u.* FROM users u
          JOIN user_roles ur ON ur.user_id = u.id
          JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'vice_chancellor' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    $director = \App\Support\Database::fetchOne(
        "SELECT u.* FROM users u
          JOIN user_roles ur ON ur.user_id = u.id
          JOIN roles r ON r.id = ur.role_id
         WHERE r.code = 'director_it' AND u.deleted_at IS NULL
         ORDER BY u.id ASC LIMIT 1"
    );
    if ($vc === null || $director === null) {
        printf("      skipped: no installed Director IT and Vice Chancellor pair\n");

        return;
    }

    $t->same('Vice Chancellor', leadership_identity_label((int) $vc['id']), 'the Vice Chancellor must have a single label');
    $t->same('Director IT', leadership_identity_label((int) $director['id']), 'Director IT must have a single label');
});

$run('migration 0022 installed safe defaults', static function (TestAssertions $t): void {
    $path = BASE_PATH . '/database/migrations/0022_guide_permissions_and_phone_limit.php';
    $migration = (string) file_get_contents($path);
    $t->same(1, substr_count($migration, 'function down'), 'the new migration must implement exactly one down method');
    $t->contains('ON DUPLICATE KEY UPDATE note = note', $migration, 'existing permission grants must never be overwritten');
    $t->contains('rp.note = :note', $migration, 'rollback must only remove grants created by this migration');

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $rows = \App\Support\Database::fetchAll(
        "SELECT r.code AS role_code, p.code AS permission_code
           FROM role_permissions rp
           JOIN roles r ON r.id = rp.role_id
           JOIN permissions p ON p.id = rp.permission_id
          WHERE rp.effect = 'allow' AND (rp.revoked_at IS NULL OR rp.revoked_at > NOW(6))
            AND p.code IN ('guides.view_guidelines','guides.view_user_guides','settings.guides.manage')"
    );
    $granted = [];
    foreach ($rows as $row) {
        $granted[(string) $row['role_code']][] = (string) $row['permission_code'];
    }

    $expected = [
        'it_executive'         => ['guides.view_guidelines', 'guides.view_user_guides'],
        'manager_it'           => ['guides.view_guidelines', 'guides.view_user_guides'],
        'director_it'          => ['guides.view_guidelines', 'guides.view_user_guides'],
        'vice_chancellor'      => ['guides.view_guidelines', 'guides.view_user_guides'],
        'system_administrator' => ['guides.view_guidelines', 'guides.view_user_guides', 'settings.guides.manage'],
    ];
    foreach ($expected as $roleCode => $codes) {
        foreach ($codes as $code) {
            $t->ok(in_array($code, $granted[$roleCode] ?? [], true), 'role ' . $roleCode . ' needs grant ' . $code);
        }
    }
    foreach (['it_executive', 'manager_it', 'director_it', 'vice_chancellor'] as $roleCode) {
        $t->ok(!in_array('settings.guides.manage', $granted[$roleCode] ?? [], true), $roleCode . ' must not manage guide visibility');
    }

    $phoneDigits = (int) \App\Support\Database::fetchValue(
        'SELECT setting_value FROM system_settings WHERE setting_key = :key',
        ['key' => 'general.phone_max_digits']
    );
    $t->ok($phoneDigits >= 1 && $phoneDigits <= 30, 'the phone digit setting must stay within the schema capacity');
    $t->same(
        'int',
        (string) \App\Support\Database::fetchValue(
            'SELECT value_type FROM system_settings WHERE setting_key = :key',
            ['key' => 'general.phone_max_digits']
        ),
        'the phone digit setting must be stored as an integer'
    );
});

$run('migration 0023 installs separate leadership roles and Lab wording', static function (TestAssertions $t): void {
    $migration = (string) file_get_contents(BASE_PATH . '/database/migrations/0023_split_vice_chancellor_role_and_lab_wording.php');
    $t->same(1, substr_count($migration, 'function down'), 'the role-split migration must implement exactly one down method');
    $t->contains("'vice_chancellor'", $migration, 'the migration must install the Vice Chancellor role');
    $t->contains('INSERT IGNORE INTO role_permissions', $migration, 'the migration must copy Director IT grants');
    $t->contains('UPDATE IGNORE user_roles ur', $migration, 'the migration must move existing VC accounts without deleting them');
    $t->contains('Created Lab ', $migration, 'the migration must rewrite legacy lab audit wording');

    $sources = [
        'app/Views/profile/show.php' => [
            'identityLabel',
            'Level ',
            'Director IT / Vice Chancellor',
            "Leadership access: bird's-eye dashboard, reports shared by Manager IT, and your own profile.",
            'Your identity is shown separately from the shared leadership role.',
        ],
        'app/Views/dashboard/leadership.php' => [
            'Leadership overview',
            '· leadership overview',
            "Bird's-eye view",
            'University-wide inspection health across every active block and lab.',
        ],
        'app/Views/guides/guidelines.php' => [
            'Director IT/VC',
            'underlying role is shared',
        ],
        'app/Views/admin/roles/index.php' => [
            'shown separately by account designation',
            'badge text-bg-info',
        ],
        'database/seeders/RoleSeeder.php' => [
            'laboratory',
            'Director IT / Vice Chancellor',
        ],
        'database/seeders/ChecklistSeeder.php' => ['laboratory'],
        'config/permissions.php' => ['laboratory'],
        'app/Http/Controllers/Admin/LabController.php' => ['laboratory'],
        'docs/03-schema.md' => ['Laboratories', 'Director IT / Vice Chancellor'],
        'docs/04-permissions.md' => ['View laboratories', 'Director IT/VC', 'Director IT / VC', "bird's-eye charts"],
        'docs/05-routes.md' => ['Director IT/VC'],
        'docs/06-roadmap.md' => ['Director IT / VC'],
        'app/Models/UserRepository.php' => ['Director IT/VC'],
        'app/Models/ReportShareRepository.php' => ['Director IT/VC'],
        'app/Http/Controllers/ReportController.php' => ["Director IT/VC"],
    ];
    foreach ($sources as $path => $needles) {
        $source = (string) file_get_contents(BASE_PATH . '/' . $path);
        foreach ($needles as $needle) {
            $t->ok(strpos($source, $needle) === false, $path . ' must not contain ' . $needle);
        }
    }

    $roleSeeder = (string) file_get_contents(BASE_PATH . '/database/seeders/RoleSeeder.php');
    $t->contains("'vice_chancellor' => [", $roleSeeder, 'fresh installs must create a separate Vice Chancellor role');
    $t->contains("'name'        => 'Vice Chancellor'", $roleSeeder, 'fresh installs must label the Vice Chancellor role');
    $t->contains("'name'        => 'Director IT'", $roleSeeder, 'fresh installs must label the Director IT role');

    $userRepository = (string) file_get_contents(BASE_PATH . '/app/Models/UserRepository.php');
    $t->contains("'manager_it','director_it','vice_chancellor','system_administrator'", $userRepository, 'inspector filters must exclude both leadership roles');

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $roles = \App\Support\Database::fetchAll(
        "SELECT code, name, hierarchy_level, is_system FROM roles WHERE code IN ('director_it','vice_chancellor')"
    );
    $byCode = [];
    foreach ($roles as $role) {
        $byCode[(string) $role['code']] = $role;
    }
    $t->same('Director IT', (string) ($byCode['director_it']['name'] ?? ''), 'Director IT must be its own built-in role');
    $t->same('Vice Chancellor', (string) ($byCode['vice_chancellor']['name'] ?? ''), 'Vice Chancellor must be its own built-in role');
    $t->same(35, (int) ($byCode['vice_chancellor']['hierarchy_level'] ?? 0), 'Vice Chancellor must sit above Director IT');
    $t->same(1, (int) ($byCode['vice_chancellor']['is_system'] ?? 0), 'Vice Chancellor must be a system role');

    $grantsFor = static function (string $roleCode): array {
        $rows = \App\Support\Database::fetchAll(
            "SELECT p.code
               FROM role_permissions rp
               JOIN roles r ON r.id = rp.role_id
               JOIN permissions p ON p.id = rp.permission_id
              WHERE r.code = :role AND rp.effect = 'allow'
                AND (rp.revoked_at IS NULL OR rp.revoked_at > NOW(6))",
            ['role' => $roleCode]
        );
        $codes = array_map('strval', array_column($rows, 'code'));
        sort($codes);

        return $codes;
    };
    $directorGrants = $grantsFor('director_it');
    $vcGrants = $grantsFor('vice_chancellor');
    $t->ok($directorGrants !== [], 'Director IT must keep its permission set');
    $t->same($directorGrants, $vcGrants, 'Vice Chancellor must inherit the Director IT permission set');
    $t->ok(!in_array('reports.generate', $vcGrants, true), 'Vice Chancellor must not gain report generation by default');

    $vcUsers = \App\Support\Database::fetchAll(
        "SELECT ur.user_id
           FROM user_roles ur
           JOIN users u ON u.id = ur.user_id
           JOIN roles r ON r.id = ur.role_id
          WHERE r.code = 'vice_chancellor' AND u.deleted_at IS NULL
            AND (u.designation LIKE '%Vice Chancellor%' OR u.designation LIKE '%VC%')"
    );
    $t->ok(count($vcUsers) >= 1, 'existing Vice Chancellor accounts must move to the new role');
    $stale = (int) \App\Support\Database::fetchValue(
        "SELECT COUNT(*)
           FROM user_roles ur
           JOIN users u ON u.id = ur.user_id
           JOIN roles r ON r.id = ur.role_id
          WHERE r.code = 'director_it'
            AND (u.designation LIKE '%Vice Chancellor%' OR u.designation LIKE '%VC%')"
    );
    $t->same(0, $stale, 'Vice Chancellor accounts must no longer hold the shared Director IT role');

    $labWordingChecks = [
        'roles' => "SELECT COUNT(*) FROM roles WHERE LOWER(name) LIKE '%laboratory%' OR LOWER(description) LIKE '%laboratory%'",
        'permissions' => "SELECT COUNT(*) FROM permissions WHERE LOWER(name) LIKE '%laboratory%' OR LOWER(description) LIKE '%laboratory%'",
        'checklist templates' => "SELECT COUNT(*) FROM checklist_templates WHERE LOWER(name) LIKE '%laboratory%' OR LOWER(description) LIKE '%laboratory%'",
        'checklist items' => "SELECT COUNT(*) FROM checklist_items WHERE LOWER(prompt) LIKE '%laboratory%' OR LOWER(COALESCE(help_text,'')) LIKE '%laboratory%'",
        'audit summaries' => "SELECT COUNT(*) FROM audit_logs WHERE LOWER(summary) LIKE '%laboratory%'",
    ];
    foreach ($labWordingChecks as $label => $sql) {
        $t->same(0, (int) \App\Support\Database::fetchValue($sql), $label . ' must not contain legacy laboratory wording');
    }
});

$run('labs can be configured without multimedia', static function (TestAssertions $t): void {
    $labController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/LabController.php');
    $labForm = (string) file_get_contents(BASE_PATH . '/app/Views/admin/labs/_form.php');
    $inspectionService = (string) file_get_contents(BASE_PATH . '/app/Services/InspectionService.php');
    $quickForm = (string) file_get_contents(BASE_PATH . '/app/Views/inspections/quick_form.php');
    $showView = (string) file_get_contents(BASE_PATH . '/app/Views/inspections/show.php');

    $t->same(
        2,
        substr_count($labController, "'quick_multimedia_count'=> 'required|integer|min:0|max:20'"),
        'create and update must both accept zero multimedia'
    );
    $t->contains('min="0" max="20"', $labForm, 'the lab form must allow a multimedia count of zero');
    $t->contains('$multimediaCount >= 0', $inspectionService, 'an explicit zero must survive quick configuration');

    $quickConfig = new ReflectionMethod(\App\Services\InspectionService::class, 'quickConfig');
    $quickConfig->setAccessible(true);
    $service = new \App\Services\InspectionService();
    $explicitZero = (array) $quickConfig->invoke($service, ['quick_multimedia_count' => 0]);
    $missingValue = (array) $quickConfig->invoke($service, []);
    $t->same(0, (int) ($explicitZero['multimedia_count'] ?? -1), 'an explicit zero must stay zero');
    $t->same(1, (int) ($missingValue['multimedia_count'] ?? -1), 'a missing count must keep the one-unit default');

    $t->contains('if ($multimediaCount > 0)', $quickForm, 'the multimedia grid must only render when configured');
    $t->contains('No multimedia is configured for this lab', $quickForm, 'a PC-only lab must get a clear quick-form message');
    $t->ok(strpos($quickForm, 'data-quick-all-multimedia') !== false, 'configured multimedia must keep its availability shortcut');
    $t->contains('$multimediaTotal === 0', $showView, 'the detail view must detect a PC-only inspection');
    $t->contains('No multimedia is configured for this lab.', $showView, 'a clean quick inspection must not claim unavailable multimedia was checked');
});

$run('dashboard graphs have configurable visibility and a readable lab workload table', static function (TestAssertions $t): void {
    $serviceSource = (string) file_get_contents(BASE_PATH . '/app/Services/DashboardChartService.php');
    $controllerSource = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/DashboardController.php');
    $settingsController = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/SettingsController.php');
    $settingsView = (string) file_get_contents(BASE_PATH . '/app/Views/admin/settings/index.php');
    $chartsView = (string) file_get_contents(BASE_PATH . '/app/Views/dashboard/charts.php');
    $chartJs = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
    $seeder = (string) file_get_contents(BASE_PATH . '/database/seeders/SettingSeeder.php');
    $migration = (string) file_get_contents(BASE_PATH . '/database/migrations/0024_dashboard_chart_visibility.php');
    $currentWeekMigration = (string) file_get_contents(BASE_PATH . '/database/migrations/0025_dashboard_current_week_chart_visibility.php');
    $routes = require BASE_PATH . '/routes/web.php';

    $t->contains("'requirements_by_lab' => [", $serviceSource, 'lab workload must be a managed dashboard graph');
    $t->contains(
        "'manager_it', 'system_administrator', 'director_it', 'vice_chancellor'",
        $serviceSource,
        'lab workload must default to managers, administrators and leadership roles'
    );
    $t->contains("'current_week_overview' => [", $serviceSource, 'the current-week chart must be a managed dashboard graph');
    $t->contains(
        "'it_executive', 'manager_it', 'system_administrator', 'director_it', 'vice_chancellor'",
        $serviceSource,
        'the current-week chart must default to every dashboard role'
    );
    $t->contains("self::SETTING_PREFIX . \$chartKey . self::SETTING_SUFFIX", $serviceSource, 'chart settings must use one key format');
    $t->same(
        ['enabled' => true, 'mode' => 'selected', 'user_ids' => [7]],
        \App\Services\DashboardChartService::normalizeVisibility([
            'enabled'   => '1',
            'mode'      => 'selected',
            'user_ids'  => ['7', 'bad', '7'],
        ]),
        'chart visibility must normalise posted radio and checkbox values'
    );

    $t->contains("'key'    => 'requirements_by_status'", $controllerSource, 'the status chart must have a managed key');
    $t->contains("'key'       => 'current_week_overview'", $controllerSource, 'the current-week chart must have a managed key');
    $t->contains("currentWeekChart('dashboard-chart-current-week', \$userId)", $controllerSource, 'the standard dashboard must receive the scoped current-week chart');
    $t->contains("currentWeekChart('dashboard-chart-leadership-current-week', 0)", $controllerSource, 'the leadership dashboard must receive the estate-wide current-week chart');
    $t->contains("'keepEmpty' => true", $controllerSource, 'a quiet current week must still show its zero counts');
    $t->contains('r.due_at >= :cw_week_start', $controllerSource, 'current-week requirements must be filtered by due date');
    $t->contains('i.submitted_at >= :cw_week_start', $controllerSource, 'current-week results must be filtered by submission date');
    $t->contains('$weekEnd = $weekStart->modify(\'+5 days\')', $controllerSource, 'the current week must end after Friday, before Saturday');
    $t->contains('$weekStart->modify(\'+4 days\')->format(\'d/m/Y\')', $controllerSource, 'the chart label must show Friday as the last working day');
    $t->ok(strpos($controllerSource, 'Requirements use this week’s due dates') === false, 'the current-week chart must not render the explanatory note');
    $t->contains("labWorkloadChart('dashboard-chart-labs')", $controllerSource, 'managers and administrators must receive the lab workload chart');
    $t->contains("'Lab workload · all active labs'", $controllerSource, 'the table must cover every active lab');
    $t->ok(strpos($controllerSource, 'array_slice($labMap, 0, 10') === false, 'the lab workload table must not truncate the lab list');
    $t->contains("'type'     => 'table'", $controllerSource, 'the lab workload must be a server-rendered table');
    $t->contains("'columns'  => [", $controllerSource, 'the lab workload table must define readable columns');
    $t->contains("'rows'     => \$rows", $controllerSource, 'the lab workload table must carry one row per lab');
    $t->contains("'workload'         => \$workload", $controllerSource, 'the workload must be computed once per lab');
    $t->contains("'on_track_percent' =>", $controllerSource, 'each row must carry the on-track share');
    $t->contains("'overdue_percent'  =>", $controllerSource, 'each row must carry the overdue share');
    $t->contains("'missed_percent'   =>", $controllerSource, 'each row must carry the missed share');
    $t->contains('round(100 - $onTrackPercent', $controllerSource, 'mix segments must be normalised to 100%');
    $t->ok(strpos($controllerSource, "['percent'] =") === false, 'the old relative-width percentage must be removed');
    $t->contains('Open includes overdue', $controllerSource, 'the table must explain that overdue is a subset of open');
    $t->ok(strpos($controllerSource, "'horizontal' => true") === false, 'the stacked chart flags must be removed');
    $t->ok(strpos($controllerSource, "['label' => 'On track'") === false, 'on-track chart segments must be replaced by exact counts');

    $t->contains('public function updateCharts()', $settingsController, 'settings must have a dedicated dashboard graph action');
    $t->contains('settings.dashboard_charts.updated', $settingsController, 'graph visibility changes must be audited');
    $t->contains('Dashboard graphs', $settingsView, 'the settings page must expose graph controls');
    $t->contains('name="charts[<?= e((string) $key) ?>][enabled]"', $settingsView, 'each graph must have Enable/Disable radios');
    $t->contains('All eligible users', $settingsView, 'each graph must keep the built-in audience option');
    $t->contains('Selected users', $settingsView, 'each graph must offer a per-user allowlist');
    $t->contains('name="charts[<?= e((string) $key) ?>][user_ids][]"', $settingsView, 'the user picker must post selected account ids');

    $t->contains('data-chart-key="<?= e($chartKey) ?>"', $chartsView, 'canvases must expose their managed chart key');
    $t->contains('data-chart-table="<?= e($chartKey) ?>"', $chartsView, 'server-rendered tables must expose their managed chart key');
    $t->contains('chart-table-viewport', $chartsView, 'the lab workload must use a scrollable table viewport');
    $t->contains('dashboard-workload-table', $chartsView, 'the lab workload must render as a readable table');
    $t->contains('workload-mix-bar', $chartsView, 'each lab row must show a 100% workload mix bar');
    $t->contains('workload-mix-segment--ontrack', $chartsView, 'on-track open work must have its own bar colour');
    $t->contains('workload-mix-segment--overdue', $chartsView, 'overdue work must have its own bar colour');
    $t->contains('workload-mix-segment--missed', $chartsView, 'missed work must have its own bar colour');
    $t->contains('workload-mix-key', $chartsView, 'the bar must print its on-track / overdue / missed percentages');
    $t->contains('workload-open-share', $chartsView, 'the key must state the combined Open share before the split');
    $t->ok(strpos($chartsView, 'workload-bar-fill') === false, 'the old single-colour bar must be removed');
    $t->contains("'text-center'", $chartsView, 'lab count columns must centre their headings and values');
    $t->ok(strpos($chartsView, 'text-end') === false, 'lab count values must not be right aligned');
    $t->contains('$chartIsTable', $chartsView, 'the chart partial must branch between tables and canvases');
    $t->ok(strpos($chartsView, 'chart-scroll-viewport') === false, 'the old canvas scroll viewport must be removed');
    $t->ok(strpos($chartJs, 'config.horizontal') === false, 'the chart script must not read the removed horizontal flag');
    $t->ok(strpos($chartJs, 'config.stacked') === false, 'the chart script must not read the removed stacked flag');
    $t->ok(strpos($chartJs, 'indexAxis:') === false, 'canvas charts must stay vertical');
    $t->ok(strpos($chartJs, 'rows * 34') === false, 'the old per-row canvas sizing must be removed');

    $t->contains('DashboardChartService::definitions()', $seeder, 'fresh installs must seed every managed chart setting');
    $t->contains('INSERT IGNORE INTO system_settings', $migration, 'chart settings must not overwrite administrator choices');
    $t->same(1, substr_count($migration, 'function down'), 'the chart visibility migration must implement exactly one down method');
    $t->contains('INSERT IGNORE INTO system_settings', $currentWeekMigration, 'the new chart setting must not overwrite administrator choices');
    $t->contains("private const CHART_KEY = 'current_week_overview'", $currentWeekMigration, 'the new migration must target the current-week chart');
    $t->same(1, substr_count($currentWeekMigration, 'function down'), 'the current-week migration must implement exactly one down method');

    $chartRoute = null;
    foreach ($routes as $route) {
        if (($route['name'] ?? '') === 'admin.settings.charts.update') {
            $chartRoute = $route;
            break;
        }
    }
    $t->ok(is_array($chartRoute), 'the dashboard graph settings route must exist');
    $t->same('POST', (string) ($chartRoute['method'] ?? ''), 'graph settings must use POST');
    $t->same('/admin/settings/charts', (string) ($chartRoute['path'] ?? ''), 'graph settings must use the documented path');
    $t->same('system.config', (string) ($chartRoute['permission'] ?? ''), 'graph settings must stay administrative');
    foreach (['auth', 'permission', 'csrf', 'reauth'] as $middleware) {
        $t->ok(in_array($middleware, (array) ($chartRoute['middleware'] ?? []), true), 'graph settings must use ' . $middleware);
    }

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $firstUserWithRole = static function (string $code, bool $plainExecutive = false): ?int {
        $extra = $plainExecutive
            ? " AND u.is_system_owner = 0
                AND NOT EXISTS (
                    SELECT 1 FROM user_roles ur2
                    JOIN roles r2 ON r2.id = ur2.role_id
                    WHERE ur2.user_id = u.id
                      AND r2.code IN ('manager_it','director_it','vice_chancellor','system_administrator')
                )"
            : '';
        $row = \App\Support\Database::fetchOne(
            "SELECT u.id FROM users u
               JOIN user_roles ur ON ur.user_id = u.id
               JOIN roles r ON r.id = ur.role_id
              WHERE r.code = :code AND u.deleted_at IS NULL" . $extra . "
              ORDER BY u.id ASC LIMIT 1",
            ['code' => $code]
        );

        return $row === null ? null : (int) ($row['id'] ?? 0);
    };

    $executiveId = $firstUserWithRole('it_executive', true);
    $managerId = $firstUserWithRole('manager_it');
    $adminId = $firstUserWithRole('system_administrator');
    $directorId = $firstUserWithRole('director_it');
    $vcId = $firstUserWithRole('vice_chancellor');

    if ($executiveId === null || $managerId === null || $adminId === null || $directorId === null || $vcId === null) {
        printf("      skipped: role fixtures unavailable\n");

        return;
    }

    $sessionBackup = $_SESSION;
    $serverBackup = $_SERVER;
    $authBackup = \App\Support\Container::get('auth.user');
    $kernelBackup = \App\Support\Container::get('kernel');

    try {
        $_SESSION = [
            'user_id'          => $adminId,
            'created_at'       => time(),
            'last_activity_at' => time(),
            'reauth_at'        => time(),
        ];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/admin/settings';
        \App\Support\Container::forget('auth.user');
        $router = new Router();
        $router->load(require BASE_PATH . '/routes/web.php');
        $kernel = new \App\Http\Kernel($router);
        \App\Support\Container::set('kernel', $kernel);
        $settingsBody = $kernel->handle(Request::capture())->body();

        foreach ([
            'Dashboard graphs',
            'All eligible users',
            'Selected users',
            'name="charts[requirements_by_lab][enabled]"',
            'name="charts[requirements_by_lab][user_ids][]"',
            'name="charts[current_week_overview][enabled]"',
            'name="charts[current_week_overview][user_ids][]"',
        ] as $needle) {
            $t->contains($needle, $settingsBody, 'the settings page must render ' . $needle);
        }
    } finally {
        $_SESSION = $sessionBackup;
        $_SERVER = $serverBackup;
        if ($authBackup !== null) {
            \App\Support\Container::set('auth.user', $authBackup);
        } else {
            \App\Support\Container::forget('auth.user');
        }
        if ($kernelBackup !== null) {
            \App\Support\Container::set('kernel', $kernelBackup);
        } else {
            \App\Support\Container::forget('kernel');
        }
    }

    $visibility = new \App\Services\DashboardChartService();
    $controller = new \App\Http\Controllers\DashboardController();
    $chartsMethod = new ReflectionMethod($controller, 'dashboardCharts');
    $chartsMethod->setAccessible(true);
    $operationMethod = new ReflectionMethod($controller, 'operationStats');
    $operationMethod->setAccessible(true);
    $scopes = new \App\Services\DashboardScopeService();
    $operationStats = (array) $operationMethod->invoke($controller);

    $findChart = static function (array $items, string $id): ?array {
        foreach ($items as $item) {
            if ((string) ($item['id'] ?? '') === $id) {
                return (array) $item;
            }
        }

        return null;
    };

    $settingKey = \App\Services\DashboardChartService::settingKey('requirements_by_lab');
    $currentSettingKey = \App\Services\DashboardChartService::settingKey('current_week_overview');
    $currentRoles = (array) (\App\Services\DashboardChartService::definitions()['current_week_overview']['roles'] ?? []);
    foreach (['it_executive', 'manager_it', 'system_administrator', 'director_it', 'vice_chancellor'] as $role) {
        $t->ok(in_array($role, $currentRoles, true), 'the current-week chart must default for role ' . $role);
    }
    $activeLabCount = (int) \App\Support\Database::fetchValue(
        'SELECT COUNT(*) FROM labs WHERE is_active = 1 AND deleted_at IS NULL'
    );
    $t->ok($activeLabCount > 0, 'the lab workload chart needs at least one active lab fixture');
    $rollback = new class extends \RuntimeException {
    };

    try {
        \App\Support\Database::transaction(static function () use (
            $t,
            $rollback,
            $visibility,
            $controller,
            $chartsMethod,
            $scopes,
            $operationStats,
            $findChart,
            $settingKey,
            $currentSettingKey,
            $activeLabCount,
            $executiveId,
            $managerId,
            $adminId,
            $directorId,
            $vcId
        ): void {
            // A missing row must keep the built-in default audience.
            \App\Support\Database::execute(
                'DELETE FROM system_settings WHERE setting_key = :key',
                ['key' => $settingKey]
            );
            SettingService::flush();
            $t->ok($visibility->isVisible('requirements_by_lab', $managerId), 'lab workload must default to Manager IT');
            $t->ok($visibility->isVisible('requirements_by_lab', $adminId), 'lab workload must default to System Administrator');
            $t->ok(!$visibility->isVisible('requirements_by_lab', $executiveId), 'lab workload must stay off the personal dashboard by default');

            SettingService::set($settingKey, ['enabled' => true, 'mode' => 'all', 'user_ids' => []], 1);
            SettingService::flush();

            foreach ([$managerId, $adminId, $directorId, $vcId] as $userId) {
                $t->ok($visibility->isVisible('requirements_by_lab', $userId), 'enabled lab workload must render for user ' . $userId);
            }
            $t->ok(!$visibility->isVisible('requirements_by_lab', $executiveId), 'all eligible users must not widen the lab audience');
            $t->ok(!$visibility->isVisible('requirements_by_lab', 999999), 'a deleted account must never see a chart');

            foreach ([$managerId, $adminId] as $userId) {
                $charts = (array) $chartsMethod->invoke($controller, $userId, $scopes, (array) ($operationStats['by_block'] ?? []));
                $labChart = $findChart((array) ($charts['items'] ?? []), 'dashboard-chart-labs');
                $t->ok($labChart !== null, 'the lab workload table must render for user ' . $userId);
                if ($labChart !== null) {
                    $t->same('requirements_by_lab', (string) ($labChart['key'] ?? ''), 'the lab table must carry its managed key');
                    $t->same('table', (string) ($labChart['type'] ?? ''), 'the lab workload must be a server-rendered table');
                    $t->contains('all active labs', (string) ($labChart['title'] ?? ''), 'the lab table must cover every active lab');
                    $t->contains('Open includes overdue', (string) ($labChart['note'] ?? ''), 'the table must explain the count relationship');
                    $t->ok(!isset($labChart['series']), 'the lab workload must not fall back to chart series');
                    $labRows = array_values((array) ($labChart['rows'] ?? []));
                    $t->same($activeLabCount, (int) ($labChart['rowCount'] ?? -1), 'the row count must match every active lab');
                    $t->same($activeLabCount, count($labRows), 'no active lab may be truncated from the table');
                    $previousWorkload = PHP_INT_MAX;
                    foreach ($labRows as $row) {
                        $row = (array) $row;
                        foreach ([
                            'label', 'open', 'overdue', 'missed', 'on_track', 'workload',
                            'on_track_percent', 'overdue_percent', 'missed_percent',
                        ] as $field) {
                            $t->ok(array_key_exists($field, $row), 'each lab row must include ' . $field);
                        }
                        $workload = (int) ($row['workload'] ?? 0);
                        $t->same(
                            $workload,
                            (int) ($row['on_track'] ?? 0) + (int) ($row['overdue'] ?? 0) + (int) ($row['missed'] ?? 0),
                            'on-track, overdue and missed must add up to the workload'
                        );
                        $mixTotal = (float) ($row['on_track_percent'] ?? 0)
                            + (float) ($row['overdue_percent'] ?? 0)
                            + (float) ($row['missed_percent'] ?? 0);
                        $t->ok(
                            $workload === 0 || abs($mixTotal - 100.0) < 0.02,
                            'the workload mix segments must add up to 100%'
                        );
                        $t->ok($workload <= $previousWorkload, 'the table must stay ranked by workload');
                        $previousWorkload = $workload;
                    }
                }
            }

            SettingService::set($settingKey, ['enabled' => false, 'mode' => 'all', 'user_ids' => []], 1);
            SettingService::flush();
            $t->ok(!$visibility->isVisible('requirements_by_lab', $managerId), 'a disabled graph must be hidden from every user');
            $disabledCharts = (array) $chartsMethod->invoke($controller, $managerId, $scopes, (array) ($operationStats['by_block'] ?? []));
            $t->ok(
                $findChart((array) ($disabledCharts['items'] ?? []), 'dashboard-chart-labs') === null,
                'a disabled graph must not emit a table'
            );

            SettingService::set($settingKey, ['enabled' => true, 'mode' => 'selected', 'user_ids' => [$executiveId, 999999]], 1);
            SettingService::flush();
            $t->ok($visibility->isVisible('requirements_by_lab', $executiveId), 'a selected user must see the graph');
            $t->ok(!$visibility->isVisible('requirements_by_lab', $managerId), 'selected mode must replace the default audience');
            $t->ok(!$visibility->isVisible('requirements_by_lab', 999999), 'selected mode must not create access for a deleted account');

            \App\Support\Database::execute(
                'DELETE FROM system_settings WHERE setting_key = :key',
                ['key' => $currentSettingKey]
            );
            SettingService::flush();
            foreach ([$executiveId, $managerId, $adminId, $directorId, $vcId] as $userId) {
                $t->ok($visibility->isVisible('current_week_overview', $userId), 'the current-week graph must default for user ' . $userId);
            }
            $t->ok(!$visibility->isVisible('current_week_overview', 999999), 'a deleted account must not see the current-week graph');

            SettingService::set($currentSettingKey, ['enabled' => false, 'mode' => 'all', 'user_ids' => []], 1);
            SettingService::flush();
            $t->ok(!$visibility->isVisible('current_week_overview', $managerId), 'a disabled current-week graph must be hidden from every user');
            $disabledCurrentCharts = (array) $chartsMethod->invoke($controller, $managerId, $scopes, (array) ($operationStats['by_block'] ?? []));
            $t->ok(
                $findChart((array) ($disabledCurrentCharts['items'] ?? []), 'dashboard-chart-current-week') === null,
                'a disabled current-week graph must not emit a chart'
            );

            SettingService::set($currentSettingKey, ['enabled' => true, 'mode' => 'selected', 'user_ids' => [$executiveId]], 1);
            SettingService::flush();
            $t->ok($visibility->isVisible('current_week_overview', $executiveId), 'a selected user must see the current-week graph');
            $t->ok(!$visibility->isVisible('current_week_overview', $managerId), 'selected mode must replace the built-in current-week audience');

            SettingService::set($currentSettingKey, ['enabled' => true, 'mode' => 'all', 'user_ids' => []], 1);
            SettingService::flush();
            $currentCharts = (array) $chartsMethod->invoke($controller, $managerId, $scopes, (array) ($operationStats['by_block'] ?? []));
            $currentChart = $findChart((array) ($currentCharts['items'] ?? []), 'dashboard-chart-current-week');
            $t->ok($currentChart !== null, 'the enabled current-week graph must render even when the week is quiet');
            if ($currentChart !== null) {
                $t->same('current_week_overview', (string) ($currentChart['key'] ?? ''), 'the current-week graph must carry its managed key');
                $t->same('bar', (string) ($currentChart['type'] ?? ''), 'the current-week overview must be one combined bar chart');
                $t->same(['Open', 'Overdue', 'Missed', 'Pass', 'Fail'], array_values((array) ($currentChart['labels'] ?? [])), 'the combined chart must show requirements and results');
                $t->same(5, count((array) ($currentChart['values'] ?? [])), 'each combined metric must have a value');
                $expectedFriday = \App\Services\SchedulingService::startOfWeek(\App\Support\Clock::nowLocal(), 1)
                    ->modify('+4 days')
                    ->format('d/m/Y');
                $t->contains('Current week', (string) ($currentChart['title'] ?? ''), 'the chart title must identify the current week');
                $t->contains($expectedFriday, (string) ($currentChart['title'] ?? ''), 'the chart title must end on Friday');
                $t->ok(trim((string) ($currentChart['note'] ?? '')) === '', 'the current-week chart must not render an explanatory note');
                $t->ok(!empty($currentChart['keepEmpty']), 'zero counts must remain visible for the current week');
            }

            throw $rollback;
        });
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        SettingService::flush();
    }
});

$run('password fields expose show/hide toggles', static function (TestAssertions $t): void {
    $partial = (string) file_get_contents(BASE_PATH . '/app/Views/components/password-field.php');
    $profile = (string) file_get_contents(BASE_PATH . '/app/Views/profile/password.php');
    $createUser = (string) file_get_contents(BASE_PATH . '/app/Views/admin/users/create.php');
    $login = (string) file_get_contents(BASE_PATH . '/app/Views/auth/login.php');
    $reauth = (string) file_get_contents(BASE_PATH . '/app/Views/auth/reauth.php');
    $script = (string) file_get_contents(BASE_PATH . '/public/assets/js/app.js');
    $style = (string) file_get_contents(BASE_PATH . '/public/assets/css/app.css');

    $t->contains('::-ms-reveal', $style, 'Edge/IE native password reveal control must be hidden');
    $t->contains('::-webkit-credentials-auto-fill-button', $style, 'Chromium/Safari native password reveal control must be hidden');
    $t->contains('display: none !important', $style, 'native password controls must be suppressed reliably');
    $t->contains('data-toggle-password="', $partial, 'the password partial must wire each field to the shared toggle script');
    $t->contains('aria-pressed="false"', $partial, 'the password toggle must expose its initial state');
    $t->contains("setAttribute('aria-pressed'", $script, 'the shared script must update the toggle state');
    $t->contains("setAttribute('title'", $script, 'the shared script must update the toggle tooltip');

    foreach ([$profile, $createUser] as $form) {
        $t->contains("View::partial('components.password-field'", $form, 'password inputs must use the shared field partial');
    }

    foreach ([$login, $reauth] as $authView) {
        $t->contains('data-toggle-password="password"', $authView, 'the authentication password field must keep its eye toggle');
        $t->contains('aria-pressed="false"', $authView, 'the authentication toggle must expose its initial state');
    }
});

$run('audit log cleanup is system-administrator-only and audited', static function (TestAssertions $t): void {
    $routes = (string) file_get_contents(BASE_PATH . '/routes/web.php');
    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/AuditController.php');
    $repository = (string) file_get_contents(BASE_PATH . '/app/Models/AuditRepository.php');
    $view = (string) file_get_contents(BASE_PATH . '/app/Views/admin/audit/index.php');
    $permissions = (string) file_get_contents(BASE_PATH . '/config/permissions.php');

    $routePosition = strpos($routes, "'admin.audit.purge'");
    $t->ok($routePosition !== false, 'the audit purge route must be registered');
    $routeBlock = $routePosition === false ? '' : substr($routes, $routePosition, 500);
    $t->contains("'csrf', 'reauth'", $routeBlock, 'audit purge must require CSRF protection and a recent password');
    $t->contains("'permission' => 'audit.view'", $routeBlock, 'audit purge must sit behind the audit-view permission');

    $t->contains('Only a system administrator can purge audit entries.', $controller, 'the controller must reject non-administrators');
    $t->contains('PermissionService::isOwner($user)', $controller, 'the administrator check must include the system owner');
    $t->contains('AuditService::log(', $controller, 'the purge itself must be written to the audit trail');
    $t->contains('audit.purge', $controller, 'the purge must use a dedicated audit action');

    foreach ([
        "'1_week'  => ['days' => 7",
        "'2_weeks' => ['days' => 14",
        "'3_weeks' => ['days' => 21",
        "'4_weeks' => ['days' => 28",
        "'all'     => ['days' => 0",
    ] as $option) {
        $t->contains($option, $controller, 'the purge controller must offer the requested cleanup range: ' . $option);
    }

    $t->contains('if ($days <= 0)', $repository, 'the zero-day option must mean all entries');
    $t->contains('INTERVAL :days DAY', $repository, 'old audit entries must be removed by age');
    $t->contains('if ($canPurge):', $view, 'the cleanup card must be hidden from non-administrators');
    $t->contains('name="range"', $view, 'the cleanup form must submit the selected range');
    $t->contains('data-confirm=', $view, 'the destructive cleanup must ask for confirmation');
    $t->contains('Only system administrators may purge old entries.', $permissions, 'the permission description must match the new cleanup rule');

    $container = \App\Support\Container::class;
    $previousUser = $container::get('auth.user');
    $hadPreviousUser = $container::has('auth.user');

    try {
        $container::set('auth.user', ['id' => 99999999, 'is_system_owner' => 0]);
        $controllerInstance = new \App\Http\Controllers\Admin\AuditController();
        $controllerInstance->setContext(
            new \App\Support\Request('POST', '/admin/audit-logs/purge', [], ['range' => '1_week']),
            []
        );

        $rejected = false;

        try {
            $controllerInstance->purge();
        } catch (\App\Support\HttpException $e) {
            $rejected = $e->getStatusCode() === 403;
        }

        $t->ok($rejected, 'a non-system-administrator must receive HTTP 403 from the purge endpoint');
    } finally {
        if ($hadPreviousUser) {
            $container::set('auth.user', $previousUser);
        } else {
            $container::forget('auth.user');
        }
    }

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $db = \App\Support\Database::pdo();
    $rollback = new class extends \RuntimeException {
    };
    $marker = 'TEST-AUDIT-PURGE-' . substr(md5((string) microtime(true)), 0, 8);
    $countMarker = static function () use ($marker): int {
        return (int) \App\Support\Database::fetchValue(
            'SELECT COUNT(*) FROM audit_logs WHERE actor_name = :marker',
            ['marker' => $marker]
        );
    };

    try {
        $db->beginTransaction();

        foreach ([0, 8, 15, 30] as $ageDays) {
            \App\Support\Database::insert(
                'INSERT INTO audit_logs
                    (actor_id, actor_name, actor_role, action, entity_type, entity_id, entity_label,
                     severity, summary, changes, ip_address, user_agent, request_id, created_at)
                 VALUES
                    (NULL, :marker, :role, :action, :entity, NULL, :label,
                     :severity, :summary, NULL, NULL, NULL, NULL, :created_at)',
                [
                    'marker'    => $marker,
                    'role'      => 'system_administrator',
                    'action'    => 'test.audit_purge',
                    'entity'    => 'security',
                    'label'     => $marker,
                    'severity'  => 'info',
                    'summary'   => 'TEST audit purge fixture',
                    'created_at' => gmdate('Y-m-d H:i:s', time() - ($ageDays * 86400)),
                ]
            );
        }

        $t->same(4, $countMarker(), 'the purge fixture must insert four dated audit entries');
        $deleted = (new \App\Models\AuditRepository())->purge(7);
        $t->ok($deleted >= 3, 'a one-week purge must remove the three aged fixture entries');
        $t->same(1, $countMarker(), 'a recent audit entry must survive a one-week purge');

        throw $rollback;
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
});

$run('app version is managed in settings and shown in the footer', static function (TestAssertions $t): void {
    $service = (string) file_get_contents(BASE_PATH . '/app/Services/SettingService.php');
    $seeder = (string) file_get_contents(BASE_PATH . '/database/seeders/SettingSeeder.php');
    $migration = (string) file_get_contents(BASE_PATH . '/database/migrations/0027_managed_app_version_setting.php');
    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/SettingsController.php');
    $settingsView = (string) file_get_contents(BASE_PATH . '/app/Views/admin/settings/index.php');
    $layout = (string) file_get_contents(BASE_PATH . '/app/Views/layouts/app.php');
    $adminGuide = (string) file_get_contents(BASE_PATH . '/app/Views/guides/admin.php');

    $t->contains('public const APP_VERSION_KEY', $service, 'the version setting must have one canonical key');
    $t->contains('public static function appVersion(): string', $service, 'a single service method must resolve the displayed version');
    $t->contains("Config::get('app.version', '0.1.0')", $service, 'the environment version must remain a fallback');
    $t->contains('SettingService::APP_VERSION_KEY', $seeder, 'fresh installs must seed the managed version');

    $t->contains('ON DUPLICATE KEY UPDATE', $migration, 'the upgrade must be safe to run on an existing installation');
    $t->ok(
        strpos($migration, 'setting_value = VALUES(setting_value)') === false,
        'the upgrade must never overwrite an administrator-chosen version'
    );

    $t->contains("'general.app_version'", $controller, 'the settings controller must accept the version field');
    $t->contains('regex:/^[A-Za-z0-9]', $controller, 'the version field must reject unsafe free-form markup');
    $t->contains("'appVersion'    => SettingService::appVersion()", $controller, 'the settings page must receive the current version');
    $t->contains('Version: <?= e($appVersion) ?>', $settingsView, 'the settings header must show the managed version');
    $t->contains('maxlength="<?= $key === \'general.app_version\' ? \'64\' : \'255\' ?>"', $settingsView, 'the version input must cap length in the browser');
    $t->contains('SettingService::appVersion()', $layout, 'the layout must read the managed version');
    $t->contains('Version <?= e($appVersion) ?>', $layout, 'the footer must display the managed version');
    $t->ok(strpos($layout, "config('app.version', '1.0.0')") === false, 'the footer must not read the environment directly');
    $t->contains('Current version: <?= e(\\App\\Services\\SettingService::appVersion()) ?>', $adminGuide, 'the admin guide must show the managed version');

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $db = \App\Support\Database::pdo();
    $rollback = new class extends \RuntimeException {
    };

    try {
        $db->beginTransaction();

        \App\Services\SettingService::set(\App\Services\SettingService::APP_VERSION_KEY, '9.8.7-test');
        \App\Services\SettingService::flush();
        $t->same('9.8.7-test', \App\Services\SettingService::appVersion(), 'the saved setting must drive the displayed version');

        \App\Services\SettingService::set(\App\Services\SettingService::APP_VERSION_KEY, '');
        \App\Services\SettingService::flush();
        $t->same(
            trim((string) \App\Support\Config::get('app.version', '0.1.0')),
            \App\Services\SettingService::appVersion(),
            'an empty version must fall back to the environment value'
        );

        throw $rollback;
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        \App\Services\SettingService::flush();
    }
});

$run('favicon is linked from every HTML head', static function (TestAssertions $t): void {
    $icon = BASE_PATH . '/public/assets/img/favicon.ico';

    $t->ok(is_file($icon), 'the favicon file must exist in public/assets/img');
    $t->ok(is_file($icon) && filesize($icon) > 0, 'the favicon file must not be empty');

    $templates = [
        'layouts/app.php',
        'layouts/blank.php',
        'errors/forbidden.php',
        'errors/generic.php',
        'errors/not-found.php',
        'errors/csrf.php',
    ];

    foreach ($templates as $template) {
        $view = (string) file_get_contents(BASE_PATH . '/app/Views/' . $template);
        $t->contains('rel="icon" type="image/x-icon"', $view, $template . ' must declare the favicon type');
        $t->contains("asset('assets/img/favicon.ico')", $view, $template . ' must use the shared asset helper');
    }
});

$run('migration 0028 installs split lab assignment support', static function (TestAssertions $t): void {
    $migration = (string) file_get_contents(BASE_PATH . '/database/migrations/0028_split_lab_assignments.php');
    $t->same(1, substr_count($migration, 'function down'), 'the split-lab migration must implement exactly one down method');
    $t->contains('ADD COLUMN pc_start INT NULL AFTER lab_id', $migration, 'lab assignments must gain an explicit PC range');
    $t->contains('uq_requirements_period_lab_assignment', $migration, 'requirements must be unique per period, lab and assignment part');
    $t->contains('fk_requirements_assignment', $migration, 'requirements must keep a safe link to their assignment part');
    $t->contains('LabSplitService::SETTING_KEY', $migration, 'the configurable split threshold must be installed');
    $t->contains("DROP INDEX uq_requirements_period_lab", $migration, 'the old one-requirement-per-lab key must be replaced');

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $columns = static function (string $table): array {
        $names = [];
        foreach (\App\Support\Database::fetchAll('SHOW COLUMNS FROM ' . $table) as $column) {
            $names[] = (string) ($column['Field'] ?? '');
        }

        return $names;
    };

    foreach (['pc_start', 'pc_end'] as $column) {
        $t->ok(in_array($column, $columns('user_assignments'), true), 'user_assignments must expose ' . $column);
        $t->ok(in_array($column, $columns('inspection_requirements'), true), 'inspection_requirements must expose ' . $column);
    }
    $t->ok(in_array('assignment_id', $columns('inspection_requirements'), true), 'inspection_requirements must expose assignment_id');

    $indexNames = array_map(
        static fn (array $index): string => (string) ($index['Key_name'] ?? ''),
        \App\Support\Database::fetchAll('SHOW INDEX FROM inspection_requirements')
    );
    $t->ok(in_array('uq_requirements_period_lab_assignment', $indexNames, true), 'the assignment-aware unique key must exist');
    $t->ok(!in_array('uq_requirements_period_lab', $indexNames, true), 'the old whole-lab unique key must be gone');

    $setting = \App\Support\Database::fetchOne(
        'SELECT setting_value, value_type FROM system_settings WHERE setting_key = :key',
        ['key' => \App\Services\LabSplitService::SETTING_KEY]
    );
    $t->ok($setting !== null, 'the split threshold setting must be installed');
    $t->same('int', (string) ($setting['value_type'] ?? ''), 'the split threshold must be stored as an integer');
    $threshold = (int) ($setting['setting_value'] ?? 0);
    $t->ok($threshold >= 1 && $threshold <= \App\Services\LabSplitService::MAX_PCS, 'the split threshold must stay within 1..200 PCs');
});

$run('split lab ranges must cover every PC exactly once', static function (TestAssertions $t): void {
    $service = new \App\Services\LabSplitService();
    $hasMessage = static function (array $errors, string $needle): bool {
        foreach ($errors as $error) {
            if (strpos($error, $needle) !== false) {
                return true;
            }
        }

        return false;
    };

    $valid = [
        ['user_id' => 5, 'pc_start' => 1, 'pc_end' => 40],
        ['user_id' => 9, 'pc_start' => 41, 'pc_end' => 112],
    ];
    $t->same([], $service->validateSplitRows($valid, 112), 'two consecutive ranges must cover a 112-PC lab');

    $gap = $service->validateSplitRows([
        ['user_id' => 5, 'pc_start' => 1, 'pc_end' => 40],
        ['user_id' => 9, 'pc_start' => 42, 'pc_end' => 112],
    ], 112);
    $t->ok($hasMessage($gap, 'PC 41 is not included'), 'a gap must be reported by the missing PC number');

    $overlap = $service->validateSplitRows([
        ['user_id' => 5, 'pc_start' => 1, 'pc_end' => 60],
        ['user_id' => 9, 'pc_start' => 50, 'pc_end' => 112],
    ], 112);
    $t->ok($hasMessage($overlap, 'PC ranges overlap'), 'overlapping ranges must be rejected');

    $short = $service->validateSplitRows([
        ['user_id' => 5, 'pc_start' => 1, 'pc_end' => 112],
    ], 112);
    $t->ok($hasMessage($short, 'at least two executives'), 'a split needs more than one executive');

    $duplicate = $service->validateSplitRows([
        ['user_id' => 5, 'pc_start' => 1, 'pc_end' => 50],
        ['user_id' => 5, 'pc_start' => 51, 'pc_end' => 112],
    ], 112);
    $t->ok($hasMessage($duplicate, 'only once'), 'one executive must not own two parts of the same split');

    $outside = $service->validateSplitRows([
        ['user_id' => 5, 'pc_start' => 1, 'pc_end' => 40],
        ['user_id' => 9, 'pc_start' => 41, 'pc_end' => 150],
    ], 112);
    $t->ok($hasMessage($outside, 'between 1 and 112'), 'ranges must stay inside the lab PC count');

    $t->same([1, 112], $service->normalizeAssignmentRange(['pc_start' => null, 'pc_end' => null], 112), 'legacy rows must keep representing the whole lab');

    $key = \App\Services\LabSplitService::SETTING_KEY;
    $original = \App\Support\Database::isConnected()
        ? \App\Support\Database::fetchOne('SELECT setting_value FROM system_settings WHERE setting_key = :key', ['key' => $key])
        : null;

    try {
        if ($original !== null) {
            \App\Support\Database::execute(
                'UPDATE system_settings SET setting_value = :value WHERE setting_key = :key',
                ['value' => '100', 'key' => $key]
            );
            \App\Services\SettingService::flush();
        }

        $threshold = $service->threshold();
        $t->same(100, $threshold, 'the configured threshold must be read by the split service');
        $t->ok($service->supportsSplit(['inspection_mode' => 'quick', 'quick_pc_count' => 101]), 'a quick lab above the threshold must be split-eligible');
        $t->ok(!$service->supportsSplit(['inspection_mode' => 'quick', 'quick_pc_count' => 100]), 'a quick lab at the threshold must stay whole');
        $t->ok(!$service->supportsSplit(['inspection_mode' => 'detailed', 'quick_pc_count' => 112]), 'detailed labs must never be split');
        $t->same(200, $service->labPcCount(['quick_pc_count' => 999]), 'the PC count must be capped at the supported maximum');
        $t->same(40, $service->labPcCount(['quick_pc_count' => 0]), 'a missing PC count must fall back to the quick-mode default');
    } finally {
        if ($original !== null) {
            \App\Support\Database::execute(
                'UPDATE system_settings SET setting_value = :value WHERE setting_key = :key',
                ['value' => (string) ($original['setting_value'] ?? \App\Services\LabSplitService::DEFAULT_THRESHOLD), 'key' => $key]
            );
            \App\Services\SettingService::flush();
        }
    }
});

$run('large quick labs can be split from the assignments screen', static function (TestAssertions $t): void {
    $routes = require BASE_PATH . '/routes/web.php';
    $findRoute = static function (array $routes, string $name): ?array {
        foreach ($routes as $route) {
            if (($route['name'] ?? '') === $name) {
                return $route;
            }
        }

        return null;
    };

    $formRoute = $findRoute($routes, 'admin.assignments.split');
    $storeRoute = $findRoute($routes, 'admin.assignments.split.store');
    $t->ok($formRoute !== null, 'the split assignment form route must be registered');
    $t->ok($storeRoute !== null, 'the split assignment submit route must be registered');
    $t->same('GET', (string) ($formRoute['method'] ?? ''), 'the split form must use GET');
    $t->same('POST', (string) ($storeRoute['method'] ?? ''), 'the split form must submit with POST');
    $t->same('/admin/assignments/split', (string) ($formRoute['path'] ?? ''), 'the split form must live under assignments');
    $t->same('splitForm', (string) ($formRoute['action'][1] ?? ''), 'the split form must reach the split controller action');
    $t->same('splitStore', (string) ($storeRoute['action'][1] ?? ''), 'the split submit must reach the split controller action');
    $t->same('assignments.split', (string) ($formRoute['permission'] ?? ''), 'the split form must require the split permission');
    $t->same('assignments.split', (string) ($storeRoute['permission'] ?? ''), 'the split submit must require the split permission');

    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/AssignmentController.php');
    $t->contains('public function splitForm()', $controller, 'the controller must render an eligible-lab split form');
    $t->contains('public function splitStore()', $controller, 'the controller must persist a split assignment');
    $t->contains('validateSplitRows(', $controller, 'the controller must validate complete PC coverage');
    $t->contains('activeLabRowsForRange(', $controller, 'the split must replace overlapping active lab rows');
    $t->contains('afterBulkCreate(', $controller, 'the split must propagate to open requirements');
    $t->contains('assignments.split', $controller, 'the split must be recorded in the audit log');

    $view = (string) file_get_contents(BASE_PATH . '/app/Views/admin/assignments/split.php');
    $t->contains("\$candidate['block_code']", $controller, 'the split form must load the lab block label');
    $t->contains('use ($users, $pcCount)', $view, 'the split row template must receive the lab PC count');
    $t->contains('name="rows[<?= e($key) ?>][user_id]"', $view, 'each split row must group its executive by a positional key');
    $t->contains('name="rows[<?= e($key) ?>][pc_start]"', $view, 'each split row must group its start PC by a positional key');
    $t->contains('name="rows[<?= e($key) ?>][pc_end]"', $view, 'each split row must group its end PC by a positional key');
    $t->ok(strpos($view, 'name="rows[][user_id]"') === false, 'the split form must not append a new row for every field');
    $t->contains('split-row-template', $view, 'the split form must support adding more executives');
    $t->contains('data-pc-count=', $view, 'the split form must expose the lab PC count to its script');
    $t->contains("asset('assets/js/split-assignment.js')", $view, 'the split form must load its script from an allowed external file');
    $t->ok(strpos($view, '<script>') === false, 'the split form must not use an inline script blocked by the CSP');
    $splitJs = (string) file_get_contents(BASE_PATH . '/public/assets/js/split-assignment.js');
    $t->contains('function reindex()', $splitJs, 'the split script must renumber rows after add or remove');
    $t->contains('remove.disabled = list.length <= 2', $splitJs, 'the remove button must be disabled at the two-row minimum');
    $t->contains("route('admin.assignments.split.store')", $view, 'the split form must post to the split route');
    $t->contains('csrf_field()', $view, 'the split form must carry a CSRF token');

    $index = (string) file_get_contents(BASE_PATH . '/app/Views/admin/assignments/index.php');
    $t->contains("route('admin.assignments.split')", $index, 'the register must link to the split form');
    $t->contains('Split large lab', $index, 'the register must label the split action');
    $t->contains("can('assignments.split')", $index, 'the register must hide the split action without permission');

    $create = (string) file_get_contents(BASE_PATH . '/app/Views/admin/assignments/create.php');
    $t->contains("route('admin.assignments.split')", $create, 'the create screen must link to the split form');
    $t->contains('Open split assignment', $create, 'the create screen must offer a split action for eligible labs');
    $t->contains("can('assignments.split')", $create, 'the create screen must hide the split action without permission');
    $t->contains("'splitLabs'", $controller, 'the create action must pass the split-eligible labs to its view');

    $form = (string) file_get_contents(BASE_PATH . '/app/Views/admin/assignments/_form.php');
    $t->contains('name="pc_start"', $form, 'editing a split part must expose its start PC');
    $t->contains('name="pc_end"', $form, 'editing a split part must expose its end PC');

    $scheduling = (string) file_get_contents(BASE_PATH . '/app/Services/SchedulingService.php');
    $t->contains('LabSplitService', $scheduling, 'generation must use the shared split service');
    $t->contains('syncPeriodParts(', $scheduling, 'generation must create one requirement per PC part');
});

$run('split assignment rows keep each executive fields together', static function (TestAssertions $t): void {
    $body = http_build_query([
        'rows' => [
            ['user_id' => '10', 'pc_start' => '1', 'pc_end' => '28'],
            ['user_id' => '11', 'pc_start' => '29', 'pc_end' => '56'],
            ['user_id' => '12', 'pc_start' => '57', 'pc_end' => '84'],
            ['user_id' => '13', 'pc_start' => '85', 'pc_end' => '112'],
        ],
    ]);
    parse_str($body, $parsed);
    $t->same(4, count($parsed['rows']), 'four executives must parse as four rows');
    $t->same('29', (string) ($parsed['rows'][1]['pc_start'] ?? ''), 'row fields must stay paired with their executive');
    $t->same('112', (string) ($parsed['rows'][3]['pc_end'] ?? ''), 'the last row must keep its end PC');

    parse_str('rows[][user_id]=10&rows[][pc_start]=1&rows[][pc_end]=28', $broken);
    $t->same(3, count($broken['rows']), 'the old append syntax must split one row into three entries');

    $splitJs = (string) file_get_contents(BASE_PATH . '/public/assets/js/split-assignment.js');
    $t->contains('function reindex()', $splitJs, 'the split script must renumber rows after add or remove');
    $t->contains('field.name.replace(', $splitJs, 'the split script must rewrite positional field names');
    $t->contains("'rows[' + index + ']'", $splitJs, 'the split script must assign each row a positional key');
    $t->contains("addButton.addEventListener('click'", $splitJs, 'the add button must append a complete row');
    $t->contains("container.addEventListener('click'", $splitJs, 'the remove button must use delegated clicks');
    $t->contains("template.content.cloneNode(true)", $splitJs, 'the add button must clone the complete row template');
});

$run('split lab feature is administrator-gated and delegable', static function (TestAssertions $t): void {
    $registry = (array) config('permissions', []);
    $t->ok(isset($registry['assignments.split']), 'the split permission must be registered');
    $definition = (array) ($registry['assignments.split'] ?? []);
    $t->same('structure', (string) ($definition['group'] ?? ''), 'the split permission must sit with assignments');
    $t->ok(!empty($definition['delegable']), 'a system owner must be able to delegate the split permission');
    $t->ok(empty($definition['owner_only']), 'the split permission must not be owner-only');
    $t->ok(empty($definition['system']), 'the split permission must be a normal capability');

    $migrationPath = BASE_PATH . '/database/migrations/0029_split_lab_permission.php';
    $t->ok(is_file($migrationPath), 'a migration must install the split permission');
    $migration = is_file($migrationPath) ? (string) file_get_contents($migrationPath) : '';
    $t->contains('syncFromRegistry', $migration, 'the migration must project the permission from the registry');
    $t->contains("system_administrator", $migration, 'the migration must grant the split permission to administrators');
    $t->contains('PermissionService::flush()', $migration, 'the migration must clear the permission cache');
    $t->same(1, substr_count($migration, 'function down'), 'the split permission migration must implement exactly one down method');
    $t->contains('role_permissions', $migration, 'the migration must write the default role grant');

    $seeder = (string) file_get_contents(BASE_PATH . '/database/seeders/RoleSeeder.php');
    $t->same(1, substr_count($seeder, "'assignments.split'"), 'only the administrator role must receive split by default');
    $adminBlock = substr($seeder, (int) strpos($seeder, "'system_administrator' => ["));
    $t->ok(strpos($adminBlock, "'assignments.split'") !== false, 'the administrator role must keep the split permission');

    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Admin/AssignmentController.php');
    $t->contains("can('assignments.split') && \$splitLab !== null", $controller, 'the edit form must hide PC ranges without permission');
    $t->contains('$hasRange && !can(\'assignments.split\')', $controller, 'saving a PC range must be blocked without permission');

    $form = (string) file_get_contents(BASE_PATH . '/app/Views/admin/assignments/_form.php');
    $t->contains("can('assignments.split')", $form, 'the edit hint must hide the split link without permission');
});

$run('quick inspections only cover their PC share', static function (TestAssertions $t): void {
    $service = new \App\Services\InspectionService();
    $method = new \ReflectionMethod($service, 'quickConfig');

    $first = $method->invoke($service, [
        'quick_pc_count' => 112, 'quick_pc_columns' => 5, 'quick_multimedia_count' => 3,
        'pc_start' => 1, 'pc_end' => 56,
    ]);
    $t->same(
        ['pc_start' => 1, 'pc_end' => 56, 'pc_count' => 56, 'pc_columns' => 5, 'multimedia_count' => 3],
        $first,
        'the part starting at PC 1 must own its share and the multimedia equipment'
    );

    $second = $method->invoke($service, [
        'quick_pc_count' => 112, 'quick_pc_columns' => 5, 'quick_multimedia_count' => 3,
        'pc_start' => 57, 'pc_end' => 112,
    ]);
    $t->same(57, (int) $second['pc_start'], 'the later part must start at its own first PC');
    $t->same(112, (int) $second['pc_end'], 'the later part must end at its own last PC');
    $t->same(56, (int) $second['pc_count'], 'the later part must count only its own PCs');
    $t->same(0, (int) $second['multimedia_count'], 'multimedia must never be duplicated on a later part');

    $legacy = $method->invoke($service, [
        'quick_pc_count' => 112, 'quick_pc_columns' => 4, 'quick_multimedia_count' => 2,
    ]);
    $t->same(1, (int) $legacy['pc_start'], 'a legacy requirement must still start at PC 1');
    $t->same(112, (int) $legacy['pc_end'], 'a legacy requirement must still cover the whole lab');
    $t->same(2, (int) $legacy['multimedia_count'], 'a legacy requirement must keep its multimedia count');

    $zero = $method->invoke($service, [
        'quick_pc_count' => 112, 'quick_pc_columns' => 4, 'quick_multimedia_count' => 0,
        'pc_start' => 1, 'pc_end' => 112,
    ]);
    $t->same(0, (int) $zero['multimedia_count'], 'an explicit zero multimedia count must survive the config');

    $source = (string) file_get_contents(BASE_PATH . '/app/Services/InspectionService.php');
    $t->contains("for (\$no = \$config['pc_start']; \$no <= \$config['pc_end']; \$no++)", $source, 'quick submission must loop only over the requirement PC range');
    $t->contains("for (\$no = 1; \$no <= \$config['multimedia_count']; \$no++)", $source, 'multimedia must remain numbered from one on the owning part');

    $form = (string) file_get_contents(BASE_PATH . '/app/Views/inspections/quick_form.php');
    $t->contains('if ($multimediaCount > 0)', $form, 'the quick form must hide multimedia when this part owns none');
    $t->contains("asset('assets/js/quick-inspection.js')", $form, 'the quick form must load its behaviour from an external script');
    $t->ok(strpos($form, '<script>') === false, 'the quick form must not use an inline script blocked by the CSP');
    $t->contains('data-quick-pc-total', $form, 'the quick form must expose its PC total to the external script');
    $t->contains('data-quick-all-multimedia', $form, 'quick multimedia controls must keep their bulk selector');
});

$run('split lab requirements follow each PC range and keep submitted work', static function (TestAssertions $t): void {
    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $template = \App\Support\Database::fetchOne('SELECT id, version, name FROM checklist_templates ORDER BY id LIMIT 1');
    $users = \App\Support\Database::fetchAll(
        "SELECT id FROM users WHERE status = 'active' AND deleted_at IS NULL ORDER BY id ASC LIMIT 3"
    );
    if ($template === null || count($users) < 3) {
        printf("      skipped: split integration needs one template and three active users\n");

        return;
    }

    $userA = (int) $users[0]['id'];
    $userB = (int) $users[1]['id'];
    $userC = (int) $users[2]['id'];
    $db = \App\Support\Database::pdo();
    $rollback = new class extends \RuntimeException {
    };
    $token = substr(md5((string) microtime(true)), 0, 8);
    $today = \App\Support\Clock::nowLocal()->format('Y-m-d');
    $due = gmdate('Y-m-d H:i:s', strtotime('+7 days'));

    try {
        $db->beginTransaction();

        $blockId = \App\Support\Database::insert(
            'INSERT INTO blocks (code, name, is_active, sort_order, created_at, updated_at)
             VALUES (:code, :name, 1, 0, NOW(6), NOW(6))',
            ['code' => 'SPB-' . $token, 'name' => 'TEST split block ' . $token]
        );
        $labId = \App\Support\Database::insert(
            'INSERT INTO labs (block_id, code, name, inspection_mode, quick_pc_count, quick_pc_columns,
                quick_multimedia_count, is_active, requires_inspection, sort_order, created_at, updated_at)
             VALUES (:block, :code, :name, \'quick\', 100, 4, 2, 1, 1, 0, NOW(6), NOW(6))',
            ['block' => $blockId, 'code' => 'SPL-' . $token, 'name' => 'TEST split lab']
        );
        $scheduleId = \App\Support\Database::insert(
            'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, is_active, created_at, updated_at)
             VALUES (:name, :template, \'Asia/Karachi\', \'weekly_fixed\', 1, :today, 1, NOW(6), NOW(6))',
            ['name' => 'TEST split schedule ' . $token, 'template' => (int) $template['id'], 'today' => $today]
        );
        $slotId = \App\Support\Database::insert(
            'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
             VALUES (:schedule, 1, 1, \'Split slot\', \'07:30:00\', \'16:00:00\', 0, 1, NOW(6), NOW(6))',
            ['schedule' => $scheduleId]
        );
        $periodId = \App\Support\Database::insert(
            'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
             VALUES (:schedule, :slot, :cycle, :label, NOW(6), :due, DATE_ADD(NOW(6), INTERVAL 9 DAY), \'open\', NOW(6), NOW(6))',
            [
                'schedule' => $scheduleId,
                'slot'     => $slotId,
                'cycle'    => 'SP-' . substr($token, 0, 6),
                'label'    => 'TEST split window ' . $token,
                'due'      => $due,
            ]
        );

        $assignments = new \App\Models\AssignmentRepository();
        $partOne = $assignments->create([
            'user_id'         => $userA,
            'assignment_type' => 'lab',
            'lab_id'          => $labId,
            'pc_start'        => 1,
            'pc_end'          => 40,
            'effective_from'  => $today,
            'effective_to'    => null,
            'is_active'       => 1,
        ]);
        $partTwo = $assignments->create([
            'user_id'         => $userB,
            'assignment_type' => 'lab',
            'lab_id'          => $labId,
            'pc_start'        => 41,
            'pc_end'          => 100,
            'effective_from'  => $today,
            'effective_to'    => null,
            'is_active'       => 1,
        ]);

        $service = new \App\Services\LabSplitService($assignments);
        $created = $service->syncPeriodParts($periodId, $labId, $blockId, $due, $today);
        $t->same(2, $created, 'generation must create one requirement for each PC part');

        $rows = \App\Support\Database::fetchAll(
            'SELECT id, assignment_id, assigned_exec_id, pc_start, pc_end, status
               FROM inspection_requirements
              WHERE period_id = :period AND lab_id = :lab
              ORDER BY pc_start ASC',
            ['period' => $periodId, 'lab' => $labId]
        );
        $t->same(2, count($rows), 'a split lab must hold exactly two requirement shares');
        if (count($rows) === 2) {
            $t->same(1, (int) $rows[0]['pc_start'], 'the first requirement must start at PC 1');
            $t->same(40, (int) $rows[0]['pc_end'], 'the first requirement must end at the split boundary');
            $t->same($partOne, (int) $rows[0]['assignment_id'], 'the first requirement must link to the first assignment');
            $t->same($userA, (int) $rows[0]['assigned_exec_id'], 'the first requirement must belong to the first executive');
            $t->same(41, (int) $rows[1]['pc_start'], 'the second requirement must continue with no gap');
            $t->same(100, (int) $rows[1]['pc_end'], 'the second requirement must cover the rest of the lab');
            $t->same($partTwo, (int) $rows[1]['assignment_id'], 'the second requirement must link to the second assignment');
            $t->same($userB, (int) $rows[1]['assigned_exec_id'], 'the second requirement must belong to the second executive');
        }

        $service->syncPeriodParts($periodId, $labId, $blockId, $due, $today);
        $count = (int) \App\Support\Database::fetchValue(
            'SELECT COUNT(*) FROM inspection_requirements WHERE period_id = :period AND lab_id = :lab',
            ['period' => $periodId, 'lab' => $labId]
        );
        $t->same(2, $count, 'resyncing the same split must not duplicate requirements');

        $submittedId = (int) ($rows[1]['id'] ?? 0);
        \App\Support\Database::execute(
            "UPDATE inspection_requirements SET status = 'submitted', assigned_exec_id = :user WHERE id = :id",
            ['user' => $userB, 'id' => $submittedId]
        );
        $assignments->update($partTwo, ['user_id' => $userC]);
        $service->syncPeriodParts($periodId, $labId, $blockId, $due, $today);
        $submitted = \App\Support\Database::fetchOne(
            'SELECT assigned_exec_id, assignment_id, pc_start, pc_end FROM inspection_requirements WHERE id = :id',
            ['id' => $submittedId]
        );
        $t->same($userB, (int) ($submitted['assigned_exec_id'] ?? 0), 'submitted work must keep its original executive');
        $t->same($partTwo, (int) ($submitted['assignment_id'] ?? 0), 'submitted work must keep its PC part link');

        $assignments->update($partOne, ['user_id' => $userB]);
        $service->syncPeriodParts($periodId, $labId, $blockId, $due, $today);
        $open = \App\Support\Database::fetchOne(
            'SELECT assigned_exec_id, assignment_id, pc_start, pc_end FROM inspection_requirements WHERE id = :id',
            ['id' => (int) ($rows[0]['id'] ?? 0)]
        );
        $t->same($userB, (int) ($open['assigned_exec_id'] ?? 0), 'open work must follow the edited PC-part owner');
        $t->same($partOne, (int) ($open['assignment_id'] ?? 0), 'open work must stay on its own assignment part');
        $t->same(1, (int) ($open['pc_start'] ?? 0), 'open work must keep its PC start');
        $t->same(40, (int) ($open['pc_end'] ?? 0), 'open work must keep its PC end');

        // A requirement generated before the split but still inside its open
        // window must follow the assignment rules active today, not the rules
        // that applied when its period was generated.
        $pastSlotId = \App\Support\Database::insert(
            'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
             VALUES (:schedule, 2, 2, \'Past slot\', \'07:30:00\', \'16:00:00\', 1, 1, NOW(6), NOW(6))',
            ['schedule' => $scheduleId]
        );
        $pastPeriodId = \App\Support\Database::insert(
            'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
             VALUES (:schedule, :slot, :cycle, :label, DATE_SUB(NOW(6), INTERVAL 2 DAY), DATE_SUB(NOW(6), INTERVAL 1 HOUR), DATE_ADD(NOW(6), INTERVAL 1 DAY), \'open\', NOW(6), NOW(6))',
            [
                'schedule' => $scheduleId,
                'slot'     => $pastSlotId,
                'cycle'    => 'SP-PAST-' . substr($token, 0, 6),
                'label'    => 'TEST past split window ' . $token,
            ]
        );
        $legacyId = \App\Support\Database::insert(
            'INSERT INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
             VALUES (:period, :lab, :block, :exec, \'overdue\', DATE_SUB(NOW(6), INTERVAL 1 HOUR), NOW(6), NOW(6))',
            [
                'period' => $pastPeriodId,
                'lab'    => $labId,
                'block'  => $blockId,
                'exec'   => $userB,
            ]
        );
        $service->syncOpenRequirementsForLab([$labId], true);
        $pastRows = \App\Support\Database::fetchAll(
            'SELECT id, assignment_id, assigned_exec_id, pc_start, pc_end
               FROM inspection_requirements
              WHERE period_id = :period AND lab_id = :lab
              ORDER BY pc_start ASC',
            ['period' => $pastPeriodId, 'lab' => $labId]
        );
        $t->same(2, count($pastRows), 'open work generated before the split must gain the missing PC share');
        if (count($pastRows) === 2) {
            $t->same(1, (int) $pastRows[0]['pc_start'], 'the adopted pre-split requirement must start at PC 1');
            $t->same(40, (int) $pastRows[0]['pc_end'], 'the adopted pre-split requirement must end at the boundary');
            $t->same(41, (int) $pastRows[1]['pc_start'], 'the added pre-split share must continue at the boundary');
            $t->same(100, (int) $pastRows[1]['pc_end'], 'the added pre-split share must cover the whole lab');
            $t->same($userB, (int) $pastRows[0]['assigned_exec_id'], 'the first pre-split share must follow today\'s owner');
            $t->same($userC, (int) $pastRows[1]['assigned_exec_id'], 'the second pre-split share must follow today\'s owner');
            $adopted = array_map(static fn (array $row): int => (int) $row['assigned_exec_id'], $pastRows);
            $t->ok(in_array($userB, $adopted, true) && in_array($userC, $adopted, true), 'both split owners must be present');
        }
        $legacyAfter = \App\Support\Database::fetchValue(
            'SELECT COUNT(*) FROM inspection_requirements WHERE id = :id AND pc_start IS NULL',
            ['id' => $legacyId]
        );
        $t->same(0, (int) $legacyAfter, 'the pre-split whole-lab requirement must be adopted into a range');

        throw $rollback;
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
});

$run('reinspection offers the previous inspector and current lab owner', static function (TestAssertions $t): void {
    $controller = (string) file_get_contents(BASE_PATH . '/app/Http/Controllers/Inspection/InspectionController.php');
    $t->contains('ReinspectionService', $controller, 'reinspection must resolve its candidates centrally');
    $t->contains('resolveTarget(', $controller, 'the posted target must be validated against the resolved candidates');
    $t->contains("'target_user_id'", $controller, 'the reinspection form must post the chosen executive');
    $t->contains('assigned_exec_id = :target_exec_id', $controller, 'the chosen executive must become the requirement owner');

    $view = (string) file_get_contents(BASE_PATH . '/app/Views/inspections/show.php');
    $t->contains('name="target_user_id"', $view, 'the show screen must offer the reinspection target choice');
    $t->contains('count($reinspectionCandidates) > 1', $view, 'the screen must only ask when the owners differ');
    $t->contains('Request Reinspection', $view, 'the existing reinspection button must remain');

    if (!\App\Support\Database::isConnected()) {
        printf("      skipped: database unavailable\n");

        return;
    }

    $template = \App\Support\Database::fetchOne('SELECT id, version, name FROM checklist_templates ORDER BY id LIMIT 1');
    $users = \App\Support\Database::fetchAll(
        "SELECT id FROM users WHERE status = 'active' AND deleted_at IS NULL ORDER BY id ASC LIMIT 3"
    );
    if ($template === null || count($users) < 3) {
        printf("      skipped: reinspection integration needs one template and three active users\n");

        return;
    }

    $previous = (int) $users[0]['id'];
    $current = (int) $users[1]['id'];
    $other = (int) $users[2]['id'];
    $db = \App\Support\Database::pdo();
    $rollback = new class extends \RuntimeException {
    };
    $token = substr(md5((string) microtime(true)), 0, 8);
    $today = \App\Support\Clock::nowLocal()->format('Y-m-d');
    $due = gmdate('Y-m-d H:i:s', strtotime('+7 days'));

    try {
        $db->beginTransaction();

        $blockId = \App\Support\Database::insert(
            'INSERT INTO blocks (code, name, is_active, sort_order, created_at, updated_at)
             VALUES (:code, :name, 1, 0, NOW(6), NOW(6))',
            ['code' => 'RIB-' . $token, 'name' => 'TEST reinspection block ' . $token]
        );
        $labId = \App\Support\Database::insert(
            'INSERT INTO labs (block_id, code, name, inspection_mode, quick_pc_count, quick_pc_columns,
                quick_multimedia_count, is_active, requires_inspection, sort_order, created_at, updated_at)
             VALUES (:block, :code, :name, \'quick\', 40, 4, 1, 1, 1, 0, NOW(6), NOW(6))',
            ['block' => $blockId, 'code' => 'RIL-' . $token, 'name' => 'TEST reinspection lab']
        );
        $scheduleId = \App\Support\Database::insert(
            'INSERT INTO inspection_schedules (name, template_id, timezone, cycle_type, generation_weeks, active_from, is_active, created_at, updated_at)
             VALUES (:name, :template, \'Asia/Karachi\', \'weekly_fixed\', 1, :today, 1, NOW(6), NOW(6))',
            ['name' => 'TEST reinspection schedule ' . $token, 'template' => (int) $template['id'], 'today' => $today]
        );
        $slotId = \App\Support\Database::insert(
            'INSERT INTO schedule_slots (schedule_id, slot_no, weekday, label, opens_at, due_at, sort_order, is_active, created_at, updated_at)
             VALUES (:schedule, 1, 1, \'Reinspection slot\', \'07:30:00\', \'16:00:00\', 0, 1, NOW(6), NOW(6))',
            ['schedule' => $scheduleId]
        );
        $periodId = \App\Support\Database::insert(
            'INSERT INTO inspection_periods (schedule_id, slot_id, cycle_key, period_label, opens_at, due_at, closes_at, status, created_at, updated_at)
             VALUES (:schedule, :slot, :cycle, :label, NOW(6), :due, DATE_ADD(NOW(6), INTERVAL 9 DAY), \'open\', NOW(6), NOW(6))',
            [
                'schedule' => $scheduleId,
                'slot'     => $slotId,
                'cycle'    => 'RI-' . substr($token, 0, 6),
                'label'    => 'TEST reinspection window ' . $token,
                'due'      => $due,
            ]
        );

        $assignment = (new \App\Models\AssignmentRepository())->create([
            'user_id'         => $current,
            'assignment_type' => 'lab',
            'lab_id'          => $labId,
            'effective_from'  => $today,
            'effective_to'    => null,
            'is_active'       => 1,
        ]);

        $requirementId = \App\Support\Database::insert(
            'INSERT INTO inspection_requirements (period_id, lab_id, block_id, assigned_exec_id, status, due_at, created_at, updated_at)
             VALUES (:period, :lab, :block, :exec, \'submitted\', :due, NOW(6), NOW(6))',
            [
                'period' => $periodId,
                'lab'    => $labId,
                'block'  => $blockId,
                'exec'   => $previous,
                'due'    => $due,
            ]
        );

        $inspectionId = \App\Support\Database::insert(
            'INSERT INTO inspections
                (reference_number, requirement_id, period_id, schedule_id, slot_id, block_id, lab_id,
                 template_id, template_version, template_name_snapshot, mode, inspector_id, assigned_exec_id,
                 inspection_date, submitted_at, status, created_at, updated_at)
             VALUES
                (:reference, :requirement, :period, :schedule, :slot, :block, :lab,
                 :template, :version, :name, \'quick\', :inspector, :exec,
                 :inspection_date, NOW(6), \'submitted\', NOW(6), NOW(6))',
            [
                'reference'       => 'TEST-RI-' . $token,
                'requirement'     => $requirementId,
                'period'          => $periodId,
                'schedule'        => $scheduleId,
                'slot'            => $slotId,
                'block'           => $blockId,
                'lab'             => $labId,
                'template'        => (int) $template['id'],
                'version'         => (int) $template['version'],
                'name'            => (string) $template['name'],
                'inspector'       => $previous,
                'exec'            => $previous,
                'inspection_date' => $today,
            ]
        );

        $inspection = \App\Support\Database::fetchOne('SELECT * FROM inspections WHERE id = :id', ['id' => $inspectionId]);
        $t->ok($inspection !== null, 'the reinspection fixture inspection must exist');
        if ($inspection === null) {
            throw $rollback;
        }

        $service = new \App\Services\ReinspectionService();
        $candidates = $service->candidates($inspection);
        $candidateIds = array_map(static fn (array $candidate): int => (int) $candidate['id'], $candidates);
        $t->same(2, count($candidates), 'a still-assigned previous inspector and a different current owner must both be offered');
        $t->ok(in_array($previous, $candidateIds, true), 'the previous inspector must remain a candidate');
        $t->ok(in_array($current, $candidateIds, true), 'the current lab assignee must be a candidate');

        $missing = $service->resolveTarget($inspection, 0);
        $t->ok($missing['error'] !== null && $missing['target_id'] === null, 'two candidates must require an explicit choice');

        $invalid = $service->resolveTarget($inspection, $other);
        $t->ok($invalid['error'] !== null, 'an unrelated executive must not receive the reinspection');

        $chosenCurrent = $service->resolveTarget($inspection, $current);
        $t->same($current, (int) ($chosenCurrent['target_id'] ?? 0), 'choosing the current owner must target that executive');
        $chosenPrevious = $service->resolveTarget($inspection, $previous);
        $t->same($previous, (int) ($chosenPrevious['target_id'] ?? 0), 'choosing the previous inspector must target that executive');

        \App\Support\Database::execute("UPDATE users SET status = 'inactive' WHERE id = :id", ['id' => $previous]);
        $activeOnly = $service->candidates($inspection);
        $t->same(1, count($activeOnly), 'an inactive previous inspector must be dropped');
        $t->same($current, (int) ($activeOnly[0]['id'] ?? 0), 'the current lab assignee must be the fallback');

        \App\Support\Database::execute("UPDATE users SET status = 'active' WHERE id = :id", ['id' => $previous]);
        \App\Support\Database::execute(
            'UPDATE user_assignments SET user_id = :user WHERE id = :id',
            ['user' => $previous, 'id' => $assignment]
        );
        \App\Support\Database::execute(
            'UPDATE inspection_requirements SET assigned_exec_id = :user WHERE id = :id',
            ['user' => $previous, 'id' => $requirementId]
        );
        $single = $service->candidates($inspection);
        $t->same(1, count($single), 'a previous inspector who still owns the part must be the only candidate');
        $t->same($previous, (int) ($single[0]['id'] ?? 0), 'the still-assigned previous inspector must be auto-selected');

        throw $rollback;
    } catch (\RuntimeException $e) {
        if ($e !== $rollback) {
            throw $e;
        }
    } finally {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }
});

printf("\n%d group(s), %d assertion(s), %d failure(s)\n", $groups, $test->assertions, count($failures));

if ($failures !== []) {
    echo "\nFailures:\n";
    foreach ($failures as $failure) {
        echo '  - ' . $failure . "\n";
    }

    exit(1);
}

exit(0);
