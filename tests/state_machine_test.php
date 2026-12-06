<?php

declare(strict_types=1);

/**
 * State pattern transition tables + Strategy types, tested directly (no server).
 * Every state answers every action: either the next status or a refusal
 * (HttpException 409 INVALID_STATUS_CHANGE). Reads like the diagram you would
 * draw in the defense.
 *
 * Usage:  php tests/state_machine_test.php      (needs the seeded database for the type checks)
 */

require __DIR__ . '/../app/bootstrap.php';

use App\Core\HttpException;
use App\Domain\UserFactory;
use App\Patterns\State\Petition\PetitionState;
use App\Patterns\State\Reservation\ReservationState;
use App\Patterns\Strategy\ReservationType\ReservationTypes;

$passed = 0;
$failed = 0;
function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS  ' : '  FAIL  ') . $label . ($ok || $detail === '' ? '' : "  -> $detail") . "\n";
}
/** Runs $fn; returns its value, or 'DENY' when the State refuses the move. */
function attempt(callable $fn): mixed
{
    try {
        return $fn();
    } catch (HttpException $e) {
        return $e->errorCode() === 'INVALID_STATUS_CHANGE' ? 'DENY' : 'ERROR ' . $e->errorCode();
    }
}

echo "[Reservation states]  approve / reject / cancel / complete / isActive\n";
$reservationTable = [
    'PENDING'     => ['APPROVED', 'REJECTED', 'CANCELLED', 'DENY', true],
    'APPROVED'    => ['DENY', 'DENY', 'CANCELLED', 'COMPLETED', true],
    'REJECTED'    => ['DENY', 'DENY', 'DENY', 'DENY', false],
    'COMPLETED'   => ['DENY', 'DENY', 'DENY', 'DENY', false],
    'CANCELLED'   => ['DENY', 'DENY', 'DENY', 'DENY', false],
    'OVERWRITTEN' => ['DENY', 'DENY', 'DENY', 'DENY', false],
];
foreach ($reservationTable as $status => $want) {
    $s = ReservationState::for($status);
    $got = [
        attempt(fn () => $s->approve()), attempt(fn () => $s->reject()),
        attempt(fn () => $s->cancel()), attempt(fn () => $s->complete()), $s->isActive(),
    ];
    check(str_pad($status, 12) . ' -> ' . json_encode($got), $got === $want && $s->name() === $status, json_encode($want));
}

echo "\n[Petition states]  signs? / reachThreshold / dropBelow / open / claim / confirmClaim / schedule / close / cancel\n";
$petitionTable = [
    'OPEN'              => [true, 'THRESHOLD_REACHED', 'OPEN', 'DENY', 'DENY', 'DENY', 'DENY', 'DENY', 'CANCELLED'],
    'THRESHOLD_REACHED' => [true, 'THRESHOLD_REACHED', 'OPEN', 'OPENED', 'DENY', 'DENY', 'DENY', 'DENY', 'CANCELLED'],
    'OPENED'            => [false, 'DENY', 'OPENED', 'DENY', 'OPENED', 'FACULTY_ASSIGNED', 'DENY', 'DENY', 'CANCELLED'],
    'FACULTY_ASSIGNED'  => [false, 'DENY', 'FACULTY_ASSIGNED', 'DENY', 'DENY', 'DENY', 'SCHEDULED', 'DENY', 'CANCELLED'],
    'SCHEDULED'         => [false, 'DENY', 'SCHEDULED', 'DENY', 'DENY', 'DENY', 'DENY', 'CLOSED', 'DENY'],
    'CLOSED'            => [false, 'DENY', 'CLOSED', 'DENY', 'DENY', 'DENY', 'DENY', 'DENY', 'DENY'],
    'CANCELLED'         => [false, 'DENY', 'CANCELLED', 'DENY', 'DENY', 'DENY', 'DENY', 'DENY', 'DENY'],
];
foreach ($petitionTable as $status => $want) {
    $s = PetitionState::for($status);
    $got = [
        $s->acceptsSignatures(), attempt(fn () => $s->reachThreshold()), attempt(fn () => $s->dropBelowThreshold()),
        attempt(fn () => $s->open()), attempt(fn () => $s->claim()), attempt(fn () => $s->confirmClaim()),
        attempt(fn () => $s->schedule()), attempt(fn () => $s->close()), attempt(fn () => $s->cancel()),
    ];
    check(str_pad($status, 17) . ' -> ' . json_encode($got), $got === $want && $s->name() === $status, json_encode($want));
}

echo "\n[Unknown statuses are a programming error, not a user error]\n";
foreach ([fn () => ReservationState::for('NOPE'), fn () => PetitionState::for('NOPE')] as $i => $fn) {
    try { $fn(); $ok = false; } catch (LogicException) { $ok = true; }
    check(($i === 0 ? 'Reservation' : 'Petition') . 'State::for(\'NOPE\') throws LogicException', $ok);
}

echo "\n[Strategy: reservation types]  checks run / needs approval (faculty, mayor) under the admin switch\n";
$faculty = UserFactory::fromId(4);
$mayor = UserFactory::fromId(6);
// Class types check room + teacher + section; a defense also needs the teacher free; a review
// session needs the section free (+ the teacher when a faculty member books it); org = room only.
$expectChecks = ['MAKEUP' => 3, 'SPECIAL' => 3, 'DEFENSE' => 2, 'REVIEW' => 3, 'ORG' => 1];
$approvalOn = ['MAKEUP' => false, 'SPECIAL' => true, 'DEFENSE' => true, 'REVIEW' => false, 'ORG' => true];
foreach (ReservationTypes::all() as $t) {
    $type = ReservationTypes::for($t['code']);
    $checks = array_map(static fn ($c) => $c->name(), $type->checks($faculty));
    check(sprintf('%-8s %-28s checks: %s', $t['code'], $t['label'], implode(', ', $checks)),
        $type->code() === $t['code'] && count($checks) === $expectChecks[$t['code']] && $checks[0] === 'ROOM');
    check(sprintf('%-8s faculty needs approval = %s, mayor always waits', $t['code'], $approvalOn[$t['code']] ? 'yes' : 'no'),
        $type->needsApproval($faculty) === $approvalOn[$t['code']] && $type->needsApproval($mayor) === true);
}
$mayorReview = array_map(static fn ($c) => $c->name(), ReservationTypes::for('REVIEW')->checks($mayor));
check('REVIEW booked by the mayor checks: ' . implode(', ', $mayorReview), $mayorReview === ['ROOM', 'SECTION']);

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
